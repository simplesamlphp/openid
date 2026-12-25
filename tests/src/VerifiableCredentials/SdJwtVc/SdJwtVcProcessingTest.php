<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\SdJwtVc;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\SdJwt\Disclosure;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\SdJwtVc\SdJwtVc;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;
use stdClass;

/**
 * What a holder or a verifier reads from an issued credential, by the steps of RFC 9901, section 7.1, which are written
 * here anew so that the library isn't checked with its own code.
 */
#[CoversNothing]
final class SdJwtVcProcessingTest extends TestCase
{
    protected VerifiableCredentials $verifiableCredentials;


    protected function setUp(): void
    {
        $this->verifiableCredentials = new VerifiableCredentials(
            supportedAlgorithms: new SupportedAlgorithms(new SignatureAlgorithmBag(SignatureAlgorithmEnum::ES256)),
        );
    }


    /**
     * @param array<non-empty-string,mixed> $payload
     */
    protected function issue(
        array $payload,
        HashAlgorithmsEnum $hashAlgorithm,
        Disclosure ...$disclosures,
    ): SdJwtVc {
        return $this->verifiableCredentials->sdJwtVcFactory()->fromData(
            (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key(CertificateBuilder::ecKey()->toPEM()->string()),
            SignatureAlgorithmEnum::ES256,
            ['vct' => 'urn:example:vct', ...$payload],
            [],
            $this->verifiableCredentials->disclosureBagFactory()->build(...$disclosures),
            hashAlgorithmsEnum: $hashAlgorithm,
        );
    }


    /**
     * @return array{\stdClass, int} The payload, and the number of disclosures which had a digest in it.
     */
    protected function process(string $token): array
    {
        $parts = explode('~', $token);
        $this->assertSame('', array_pop($parts), 'No key binding.');
        $payload = $this->decode(explode('.', (string)array_shift($parts))[1]);
        $this->assertInstanceOf(stdClass::class, $payload);

        $algorithm = str_replace('sha-', 'sha', $payload->_sd_alg ?? 'sha-256');
        $disclosures = [];

        foreach ($parts as $part) {
            $disclosures[rtrim(strtr(base64_encode(hash($algorithm, $part, true)), '+/', '-_'), '=')] =
            $this->decode($part);
        }

        $used = 0;
        $payload = $this->disclose($payload, $disclosures, $used);
        $this->assertInstanceOf(stdClass::class, $payload);
        unset($payload->_sd_alg);

        return [$payload, $used];
    }


    protected function decode(string $encoded): mixed
    {
        return json_decode((string)base64_decode(strtr($encoded, '-_', '+/'), true), false, 512, JSON_THROW_ON_ERROR);
    }


    /**
     * @param array<string,mixed> $disclosures
     */
    protected function disclose(mixed $value, array $disclosures, int &$used): mixed
    {
        if ($value instanceof stdClass) {
            foreach ($value->_sd ?? [] as $digest) {
                if (isset($disclosures[$digest])) {
                    $this->assertCount(3, $disclosures[$digest]);
                    [, $name, $disclosed] = $disclosures[$digest];
                    $this->assertObjectNotHasProperty($name, $value);
                    $value->{$name} = $disclosed;
                    ++$used;
                }
            }

            unset($value->_sd);

            foreach (get_object_vars($value) as $name => $member) {
                $value->{$name} = $this->disclose($member, $disclosures, $used);
            }

            return $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        $elements = [];

        foreach ($value as $element) {
            if ($element instanceof stdClass && isset($element->{'...'})) {
                $this->assertCount(1, get_object_vars($element));

                if (!isset($disclosures[$element->{'...'}])) {
                    continue;
                }

                $this->assertCount(2, $disclosures[$element->{'...'}]);
                $element = $disclosures[$element->{'...'}][1];
                ++$used;
            }

            $elements[] = $this->disclose($element, $disclosures, $used);
        }

        return $elements;
    }


    public static function hashAlgorithms(): \Iterator
    {
        yield 'SHA-256' => [HashAlgorithmsEnum::SHA_256];
        yield 'SHA-512' => [HashAlgorithmsEnum::SHA_512];
    }


    #[DataProvider('hashAlgorithms')]
    public function testEveryDisclosureIsFoundWhereItBelongs(HashAlgorithmsEnum $hashAlgorithm): void
    {
        $factory = $this->verifiableCredentials->disclosureFactory();
        // As received: with spaces, and built for another algorithm than the token's.
        $received = $this->verifiableCredentials->helpers()->base64Url()->encode(
            '[ "salt" , "family_name" , "M\u00f6bius" ]',
        );

        $credential = $this->issue(
            ['cnf' => ['kid' => 'key'], 'address' => ['country' => 'FR']],
            $hashAlgorithm,
            $factory->fromEncoded($received, [], HashAlgorithmsEnum::SHA_384),
            $factory->build('resident', 'status', path: ['address']),
            $factory->build('Paris', 'city', path: ['places', '0']),
            $factory->build('FR', path: ['nationalities']),
            $factory->build('HR', path: ['nationalities']),
        );

        [$payload, $used] = $this->process($credential->getToken());

        $this->assertSame(5, $used);
        $this->assertEquals((object)[
            'vct' => 'urn:example:vct',
            'cnf' => (object)['kid' => 'key'],
            'address' => (object)['country' => 'FR', 'status' => 'resident'],
            'places' => (object)['0' => (object)['city' => 'Paris']],
            'nationalities' => ['FR', 'HR'],
            'family_name' => 'Möbius',
        ], $payload);
        $this->assertStringContainsString('~' . $received . '~', $credential->getToken());
    }


    public function testASubsetIsSentInTheBytesTheIssuerSigned(): void
    {
        $factory = $this->verifiableCredentials->disclosureFactory();
        $received = $this->verifiableCredentials->helpers()->base64Url()->encode('[ "salt", "family_name", "x" ]');
        $credential = $this->issue(
            [],
            HashAlgorithmsEnum::SHA_256,
            $factory->fromEncoded($received),
            $factory->build('Ana', 'given_name'),
        );

        // The same salt, name and value, encoded as this library does it.
        [$payload, $used] = $this->process($credential->getToken(
            disclosureBag: $this->verifiableCredentials->disclosureBagFactory()->build(
                $factory->build('x', 'family_name', 'salt'),
            ),
        ));

        $this->assertSame(1, $used);
        $this->assertEquals((object)['vct' => 'urn:example:vct', 'family_name' => 'x'], $payload);
    }


    /**
     * The algorithm is asked for only once there is a disclosure with the name of a reserved claim.
     */
    public function testRefusesAnUnsupportedHashAlgorithmWhenItIsNeeded(): void
    {
        $credential = $this->issue(['_sd_alg' => 'md5'], HashAlgorithmsEnum::SHA_256);
        $this->assertStringEndsWith('~', $credential->getToken());

        $credential->getDisclosureBag()?->add(
            $this->verifiableCredentials->disclosureFactory()->build('resident', 'status', path: ['address']),
        );

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Unsupported selective disclosure hash algorithm');

        $credential->getToken();
    }


    /**
     * @param array<non-empty-string,mixed> $payload
     * @param array<non-empty-string|int> $path
     */
    #[DataProvider('disclosuresOfReservedClaims')]
    public function testDoesNotIssueWithAReservedClaimDisclosed(array $payload, ?string $name, array $path): void
    {
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('not selectively disclosable');

        $this->issue(
            $payload,
            HashAlgorithmsEnum::SHA_512,
            $this->verifiableCredentials->disclosureFactory()->build('value', $name, path: $path),
        );
    }


    public static function disclosuresOfReservedClaims(): \Iterator
    {
        yield 'the whole claim' => [[], 'vct#integrity', []];
        yield 'a member of it' => [['cnf' => ['kid' => 'key']], 'jkt', ['cnf']];
        yield 'an element in it' => [[], null, ['status', 'list']];
    }
}
