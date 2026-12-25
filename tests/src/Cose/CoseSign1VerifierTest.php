<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\EcdsaSignature;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPrivateKey;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPublicKey;

#[CoversClass(CoseSign1Verifier::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(Cose::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(EcdsaSignature::class)]
#[UsesClass(HeaderParameterEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(TagEnum::class)]
#[UsesClass(TaggedValue::class)]
#[UsesClass(TextString::class)]
final class CoseSign1VerifierTest extends TestCase
{
    private const ORDER_P521 = '01fffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffa' .
    '51868783bf2f966b7fcc0148f709a5d03bb5c9b8899c47aebb6fb71e91386409';


    /**
     * @param array<string,string> $jwk
     * @param list<int|string> $processedLabels
     */
    private function verify(CoseSign1 $message, array $jwk, string $externalAad = '', array $processedLabels = []): void
    {
        $cose = new Cose();
        $cose->coseSign1Verifier()->verify(
            $message,
            $cose->coseKeyFactory()->fromPublicJwk($jwk),
            $externalAad,
            $processedLabels,
        );
    }


    private function read(string $hex): CoseSign1
    {
        return (new Cose())->coseSign1Factory()->fromCbor(CoseVectors::bytes($hex));
    }


    /**
     * A message signed with the P-256 example key, so that its headers can be anything.
     *
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $protected Without the algorithm.
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $unprotected
     */
    private function signed(array $protected, array $unprotected = []): CoseSign1
    {
        $header = static function (array $parameters): MapValue {
            $entries = [];

            /** @var \SimpleSAML\OpenID\Cbor\Values\CborValueInterface $value */
            foreach ($parameters as $label => $value) {
                $entries[] = new MapEntry($label, $value);
            }

            return new MapValue(...$entries);
        };
        $protectedHeader = ProtectedHeader::fromParameters($header([1 => new IntegerValue(-7)] + $protected));

        return new CoseSign1(
            $protectedHeader,
            $header($unprotected),
            CoseVectors::PAYLOAD,
            $this->sign(CoseSign1::encodeSignatureInput($protectedHeader->getBytes(), CoseVectors::PAYLOAD, '')),
        );
    }


    /**
     * The signature of the P-256 example key, by OpenSSL itself.
     */
    private function sign(string $input): string
    {
        $pem = ECPrivateKey::create(
            (new Helpers())->base64Url()->decode(CoseVectors::P256_PRIVATE),
            '1.2.840.10045.3.1.7',
        )->toPEM()->string();
        $der = '';
        $this->assertTrue(openssl_sign($input, $der, $pem, OPENSSL_ALGO_SHA256));
        $this->assertIsString($der);
        $rOctets = ord($der[3]);
        $signature = '';

        foreach ([substr($der, 4, $rOctets), substr($der, 6 + $rOctets)] as $integer) {
            $signature .= str_pad(ltrim($integer, "\0"), 32, "\0", STR_PAD_LEFT);
        }

        return $signature;
    }


    /**
     * @return iterable<string,array{string, array<string,string>, string}>
     */
    public static function validMessageProvider(): iterable
    {
        yield 'ES256' => [CoseVectors::ES256, CoseVectors::P256_KEY, ''];
        yield 'ES384' => [CoseVectors::ES384, CoseVectors::P384_KEY, ''];
        yield 'ES512' => [CoseVectors::ES512, CoseVectors::P521_KEY, ''];
        yield 'no tag' => [CoseVectors::UNTAGGED, CoseVectors::P256_KEY, ''];
        yield 'external data' => [
            CoseVectors::EXTERNAL_AAD,
            CoseVectors::P256_KEY,
            CoseVectors::bytes(CoseVectors::EXTERNAL_AAD_HEX),
        ];
    }


    /**
     * @param array<string,string> $jwk
     */
    #[DataProvider('validMessageProvider')]
    public function testVerifiesTheExamples(string $hex, array $jwk, string $externalAad): void
    {
        $this->expectNotToPerformAssertions();

        $this->verify($this->read($hex), $jwk, $externalAad);
    }


    #[RequiresPhpExtension('sodium')]
    public function testVerifiesAnEdDsaSignatureOf64OctetsOnly(): void
    {
        $message = $this->read(CoseVectors::EDDSA);
        $this->verify($message, CoseVectors::ED25519_KEY);

        $signature = $message->getSignature();
        $changed = $signature;
        $changed[0] = chr(ord($changed[0]) ^ 1);

        foreach ([$changed, substr($signature, 0, 63), $signature . "\0", ''] as $other) {
            $this->assertStringContainsString('does not verify', $this->failure(
                fn() => $this->verify($this->withSignature($message, $other), CoseVectors::ED25519_KEY),
            ));
        }
    }


    public function testNeedsSodiumForEdDsa(): void
    {
        if (extension_loaded('sodium')) {
            $this->markTestSkipped('For a PHP without the "sodium" extension.');
        }

        $this->assertStringContainsString('sodium', $this->failure(
            fn() => $this->verify($this->read(CoseVectors::EDDSA), CoseVectors::ED25519_KEY),
        ));
    }


    /**
     * @return iterable<string,array{string, string, string}>
     */
    public static function invalidMessageProvider(): iterable
    {
        $tail = 'A10442313154' . bin2hex(CoseVectors::PAYLOAD) . '5840' . CoseVectors::SIGNATURE;
        $otherPayload = str_replace(
            bin2hex(CoseVectors::PAYLOAD),
            bin2hex('This is the content/'),
            $tail,
        );

        yield 'sign-fail-02, another payload' => ['D28443A10126' . $otherPayload, '', 'does not verify'];
        yield 'sign-fail-03, an unknown algorithm' => ['D28445A1013903E6' . $tail, '', 'not supported'];
        yield 'sign-fail-04, an unknown algorithm in text' => [
            'D2844AA10167756E6B6E6F776E' . $tail,
            '',
            'not supported',
        ];
        yield 'sign-fail-06, a protected parameter more' => ['D28445A201260300' . $tail, '', 'does not verify'];
        yield 'sign-fail-07, a protected parameter less' => [
            str_replace('45A201260300', '43A10126', CoseVectors::ES256),
            '',
            'does not verify',
        ];
        yield 'sign-pass-01, an unprotected algorithm' => [
            CoseVectors::UNPROTECTED_ALGORITHM,
            '',
            'names no algorithm',
        ];
        yield 'the same with an empty protected header' => [
            str_replace('D28441A0', 'D28440', CoseVectors::UNPROTECTED_ALGORITHM),
            '',
            'names no algorithm',
        ];
        yield 'sign-pass-02 without its external data' => [CoseVectors::EXTERNAL_AAD, '', 'does not verify'];
        yield 'external data nobody signed' => [CoseVectors::ES256, 'aad', 'does not verify'];
        yield 'ecdsa-sig-04, ES512 with P-256' => [CoseVectors::ES512_WITH_P256, '', 'P-256 key'];
        yield 'EdDSA with P-256' => [CoseVectors::EDDSA, '', 'P-256 key'];
    }


    #[DataProvider('invalidMessageProvider')]
    public function testRefusesOtherMessages(string $hex, string $externalAad, string $expectedMessage): void
    {
        $this->assertStringContainsString($expectedMessage, $this->failure(
            fn() => $this->verify($this->read($hex), CoseVectors::P256_KEY, $externalAad),
        ));
    }


    public function testRefusesAnotherSignatureAndLeavesNoOpenSslErrorBehind(): void
    {
        $message = $this->read(CoseVectors::ES256);
        $signature = $message->getSignature();

        while (openssl_error_string() !== false) {
            // From another test.
        }

        foreach (
            [
                'another' => strrev($signature),
                'the integers the other way round' => substr($signature, 32) . substr($signature, 0, 32),
                'one octet less' => substr($signature, 0, 63),
                'one octet more' => $signature . "\0",
                'none' => '',
                'zeros' => str_repeat("\0", 64),
                'integers over the order' => str_repeat("\xff", 64),
                'DER' => (new EcdsaSignature($signature, 32))->toDer(),
            ] as $name => $other
        ) {
            $this->assertStringContainsString('does not verify', $this->failure(
                fn() => $this->verify($this->withSignature($message, $other), CoseVectors::P256_KEY),
            ), $name);
            $this->assertFalse(openssl_error_string(), $name);
        }
    }


    /**
     * The label 1 is in two octets here, where the library itself would write one. The signature is over the header as
     * it came, so it verifies, and with the header written anew it does not.
     */
    public function testVerifiesOverTheProtectedHeaderAsItCame(): void
    {
        $header = "\xa1\x18\x01\x26";
        $signature = $this->sign(CoseSign1::encodeSignatureInput($header, CoseVectors::PAYLOAD, ''));
        $message = static fn(string $header): string => bin2hex((new ArrayValue(
            new ByteString($header),
            new MapValue(),
            new ByteString(CoseVectors::PAYLOAD),
            new ByteString($signature),
        ))->toCbor());

        $this->verify($this->read($message($header)), CoseVectors::P256_KEY);

        $this->assertStringContainsString('does not verify', $this->failure(
            fn() => $this->verify($this->read($message("\xa1\x01\x26")), CoseVectors::P256_KEY),
        ));
    }


    /**
     * For this signature, a sequence cut off inside its first integer, openssl_verify() returns -1, which is true as
     * a boolean. No signature gets there in this form, since the verifier writes the sequence itself.
     */
    public function testTakesAnErrorOfOpenSslForARefusal(): void
    {
        $verifier = new class (new Helpers()) extends CoseSign1Verifier {
            public function isVerified(string $signature, string $publicKeyPem): bool
            {
                return $this->verifyWithOpenSsl('data', $signature, $publicKeyPem, OPENSSL_ALGO_SHA256);
            }
        };
        $decode = (new Helpers())->base64Url()->decode(...);
        $pem = ECPublicKey::create(
            "\x04" . $decode(CoseVectors::P256_KEY['x']) . $decode(CoseVectors::P256_KEY['y']),
            '1.2.840.10045.3.1.7',
        )->publicKeyInfo()->toPEM()->string();

        $this->assertFalse($verifier->isVerified("\x30\x02\x02", $pem));
        $this->assertFalse(openssl_error_string());
    }


    public function testHonoursWhatTheKeyIsRestrictedTo(): void
    {
        $cose = new Cose();
        $key = $cose->coseKeyFactory()->fromPublicJwk(CoseVectors::P256_KEY);
        $signOnly = new CoseKey($key->getCurve(), $key->getX(), $key->getY(), null, [1]);

        $this->assertStringContainsString('restricted', $this->failure(
            fn() => $cose->coseSign1Verifier()->verify($this->read(CoseVectors::ES256), $signOnly),
        ));
    }


    /**
     * A P-521 signature whose DER sequence has exactly 128 octets, which web-token's own conversion writes with a
     * length OpenSSL refuses. One comes up too seldom to wait for, so the key is computed for a chosen s: with the
     * nonce k, r the x coordinate of k times the generator, and e the digest, the private key is (s * k - e) / r.
     */
    public function testVerifiesASignatureWhoseSequenceHas128Octets(): void
    {
        $order = gmp_init(self::ORDER_P521, 16);
        $header = ProtectedHeader::fromParameters(new MapValue(new MapEntry(1, new IntegerValue(-36))));
        $input = CoseSign1::encodeSignatureInput($header->getBytes(), CoseVectors::PAYLOAD, '');
        $digest = gmp_import(hash('sha512', $input, true));

        for ($nonce = 2; strlen($r = ltrim($this->p521Point(gmp_init($nonce))[0], "\0")) !== 66; ++$nonce) {
            // Until r has all of its octets.
        }

        $s = str_repeat("\x11", 58);
        $privateKey = gmp_mod(
            gmp_mul(gmp_sub(gmp_mul(gmp_import($s), $nonce), $digest), gmp_invert(gmp_import($r), $order)),
            $order,
        );
        [$x, $y] = $this->p521Point($privateKey);
        $signature = $r . str_pad($s, 66, "\0", STR_PAD_LEFT);

        $this->assertSame('308180', bin2hex(substr((new EcdsaSignature($signature, 66))->toDer(), 0, 3)));

        (new Cose())->coseSign1Verifier()->verify(
            new CoseSign1($header, new MapValue(), CoseVectors::PAYLOAD, $signature),
            new CoseKey(CurveEnum::P521, $x, $y),
        );
    }


    public function testTakesACriticalParameterSomeoneProcesses(): void
    {
        $algorithmOnly = $this->signed([2 => new ArrayValue(new IntegerValue(1))]);
        $message = $this->signed([
            2 => new ArrayValue(new IntegerValue(1), new TextString('some')),
            'some' => new IntegerValue(1),
        ]);

        $this->verify($algorithmOnly, CoseVectors::P256_KEY);
        $this->verify($message, CoseVectors::P256_KEY, '', ['some']);

        foreach ([[], ['other'], [1]] as $processedLabels) {
            $this->assertStringContainsString('critical', $this->failure(
                fn() => $this->verify($message, CoseVectors::P256_KEY, '', $processedLabels),
            ));
        }
    }


    /**
     * RFC 9052 section 3.1: senders may leave it out of "crit", taking it that everyone understands it.
     */
    public function testRefusesACountersignatureNobodyProcesses(): void
    {
        $countersignature = [7 => new BooleanValue(false)];

        foreach ([$this->signed($countersignature), $this->signed([], $countersignature)] as $message) {
            $this->assertStringContainsString('countersignature', $this->failure(
                fn() => $this->verify($message, CoseVectors::P256_KEY),
            ));

            $this->verify($message, CoseVectors::P256_KEY, '', [7]);
        }
    }


    /**
     * The certificates are the caller's to validate, so a sender who insists on them is not to be told they were
     * looked at. The certificate hash is checked here.
     */
    public function testLeavesACriticalCertificateChainToTheCaller(): void
    {
        $leaf = new ByteString('leaf');
        $x5t = new ArrayValue(new IntegerValue(-16), new ByteString(hash('sha256', 'leaf', true)));
        $chainOnly = $this->signed([2 => new ArrayValue(new IntegerValue(33)), 33 => $leaf]);
        $both = $this->signed([
            2 => new ArrayValue(new IntegerValue(34), new IntegerValue(33)),
            33 => $leaf,
            34 => $x5t,
        ]);
        $hashOnly = $this->signed([2 => new ArrayValue(new IntegerValue(34)), 34 => $x5t], [33 => $leaf]);

        $this->verify($hashOnly, CoseVectors::P256_KEY);

        foreach ([$chainOnly, $both] as $message) {
            $this->verify($message, CoseVectors::P256_KEY, '', [33]);
            $this->assertStringContainsString('critical', $this->failure(
                fn() => $this->verify($message, CoseVectors::P256_KEY),
            ));
        }
    }


    /**
     * An integer label and its text are two labels.
     */
    public function testDoesNotTakeAnIntegerLabelForItsText(): void
    {
        $message = $this->signed([2 => new ArrayValue(new IntegerValue(70)), 70 => new IntegerValue(1)]);

        $this->verify($message, CoseVectors::P256_KEY, '', [70]);
        $this->assertStringContainsString('critical', $this->failure(
            fn() => $this->verify($message, CoseVectors::P256_KEY, '', ['70']),
        ));
    }


    public function testRefusesParametersOfTheWrongType(): void
    {
        foreach ([4 => new TextString('11'), 33 => new BooleanValue(false)] as $label => $value) {
            foreach ([$this->signed([$label => $value]), $this->signed([], [$label => $value])] as $message) {
                $this->failure(fn() => $this->verify($message, CoseVectors::P256_KEY));
            }
        }
    }


    public function testChecksTheCertificateHash(): void
    {
        $x5t = static fn(int $algorithm, string $hash): ArrayValue => new ArrayValue(
            new IntegerValue($algorithm),
            new ByteString($hash),
        );
        $hash = hash('sha256', 'leaf', true);
        $leaf = new ByteString('leaf');
        $chain = new ArrayValue($leaf, new ByteString('issuer'));

        $this->verify($this->signed([34 => $x5t(-16, $hash)], [33 => $leaf]), CoseVectors::P256_KEY);
        $this->verify($this->signed([34 => $x5t(-16, $hash), 33 => $chain]), CoseVectors::P256_KEY);

        foreach (
            [
                'not protected' => $this->signed([], [34 => $x5t(-16, $hash), 33 => $leaf]),
                'no "x5chain"' => $this->signed([34 => $x5t(-16, $hash)]),
                'not SHA-256' => $this->signed([34 => $x5t(-44, $hash)], [33 => $leaf]),
                'not the hash' => $this->signed([34 => $x5t(-16, hash('sha256', 'issuer', true))], [33 => $chain]),
                'first certificate' => $this->signed([34 => $x5t(-16, substr($hash, 0, 31))], [33 => $leaf]),
            ] as $expectedMessage => $message
        ) {
            $this->assertStringContainsString($expectedMessage, $this->failure(
                fn() => $this->verify($message, CoseVectors::P256_KEY),
            ));
        }
    }


    private function withSignature(CoseSign1 $message, string $signature): CoseSign1
    {
        return new CoseSign1(
            ProtectedHeader::fromParameters($message->getProtectedHeader()),
            $message->getUnprotectedHeader(),
            $message->getPayload(),
            $signature,
        );
    }


    /**
     * @return array{string, string}
     */
    private function p521Point(\GMP $scalar): array
    {
        $pem = ECPrivateKey::create(
            str_pad(gmp_export($scalar), 66, "\0", STR_PAD_LEFT),
            '1.3.132.0.35',
        )->toPEM()->string();
        $key = openssl_pkey_get_private($pem);
        $this->assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        /** @var array{x: string, y: string} $point */
        $point = $details['ec'];

        return [str_pad($point['x'], 66, "\0", STR_PAD_LEFT), str_pad($point['y'], 66, "\0", STR_PAD_LEFT)];
    }


    private function failure(callable $call): string
    {
        try {
            $call();
        } catch (CoseException $coseException) {
            return $coseException->getMessage();
        }

        $this->fail('No CoseException was thrown.');
    }
}
