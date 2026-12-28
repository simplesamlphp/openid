<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\SdJwtVc;

use Jose\Component\Signature\JWS;
use Jose\Component\Signature\Signature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\SdJwtVcException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\SdJwt\Disclosure;
use SimpleSAML\OpenID\SdJwt\DisclosureBag;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory;
use SimpleSAML\OpenID\SdJwt\KbJwt;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\VerifiableCredentials\SdJwtVc\SdJwtVc;

#[CoversClass(SdJwtVc::class)]
#[UsesClass(Disclosure::class)]
#[UsesClass(DisclosureBag::class)]
#[UsesClass(DisclosureFactory::class)]
#[UsesClass(HashAlgorithmsEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Arr::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Hash::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(ValueFormatter::class)]
final class SdJwtVcTest extends TestCase
{
    protected MockObject $signatureMock;

    protected MockObject $jwsDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Jws\JwsVerifierDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwsVerifierDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwksDecoratorFactoryMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwsSerializerManagerDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $dateIntervalDecoratorMock;

    protected MockObject $helpersMock;

    protected MockObject $jsonHelperMock;

    protected MockObject $arrHelperMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Factories\ClaimFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $claimFactoryMock;

    protected array $expiredPayload = [
        "_sd" => [
            "09vKrJMOlyTWM0sjpu_pdOBVBQ2M1y3KhpH515nXkpY",
            "2rsjGbaC0ky8mT0pJrPioWTq0_daw1sX76poUlgCwbI",
            "EkO8dhW0dHEJbvUHlE_VCeuC9uRELOieLZhh7XbUTtA",
            "IlDzIKeiZdDwpqpK6ZfbyphFvz5FgnWa-sN6wqQXCiw",
            "JzYjH4svliH0R3PyEMfeZu6Jt69u5qehZo7F7EPYlSE",
            "PorFbpKuVu6xymJagvkFsFXAbRoc2JGlAUA2BA4o7cI",
            "TGf4oLbgwd5JQaHyKVQZU9UdGE0w5rtDsrZzfUaomLo",
            "jdrTE8YcbY4EifugihiAe_BPekxJQZICeiUQwY9QqxI",
            "jsu9yVulwQQlhFlM_3JlzMaSFzglhQG0DpfayQwLUK4",
        ],
        "iss" => "https://example.com/issuer",
        "iat" => 1683000000,
        "exp" => 1883000000,
        "vct" => "https://credentials.example.com/identity_credential",
        "_sd_alg" => "sha-256",
        "cnf" => [
            "jwk" => [
                "kty" => "EC",
                "crv" => "P-256",
                "x" => "TCAER19Zvu3OHF4j4W4vfSVoHIP1ILilDls7vCeGemc",
                "y" => "ZxjiWWbZMQGHVWKVQ4hbSIirsVfuecCE6t4jT9F2HZQ",
            ],
        ],
    ];

    protected array $sampleHeader = [
        'alg' => 'ES256',
        'typ' => 'dc+sd-jwt',
        'kid' => 'F4VFObNusj3PHmrHxpqh4GNiuFHlfh-2s6xMJ95fLYA',
    ];

    protected array $validPayload;

    protected MockObject $disclosureBagMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\SdJwt\KbJwt
     */
    protected \PHPUnit\Framework\MockObject\Stub $kbJwtMock;


    protected function setUp(): void
    {
        $this->signatureMock = $this->createMock(Signature::class);

        $jwsMock = $this->createMock(JWS::class);
        $jwsMock->method('getPayload')
            ->willReturn('json-payload-string'); // Just so we have non-empty value.
        $jwsMock->method('getSignature')->willReturn($this->signatureMock);

        $this->jwsDecoratorMock = $this->createMock(JwsDecorator::class);
        $this->jwsDecoratorMock->method('jws')->willReturn($jwsMock);

        $this->jwsVerifierDecoratorMock = $this->createStub(JwsVerifierDecorator::class);
        $this->jwksDecoratorFactoryMock = $this->createStub(JwksDecoratorFactory::class);
        $this->jwsSerializerManagerDecoratorMock = $this->createStub(JwsSerializerManagerDecorator::class);
        $this->dateIntervalDecoratorMock = $this->createStub(DateIntervalDecorator::class);

        $this->helpersMock = $this->createMock(Helpers::class);
        $this->jsonHelperMock = $this->createMock(Helpers\Json::class);
        $this->helpersMock->method('json')->willReturn($this->jsonHelperMock);
        $typeHelperMock = $this->createMock(Helpers\Type::class);
        $this->helpersMock->method('type')->willReturn($typeHelperMock);
        $this->arrHelperMock = $this->createMock(Helpers\Arr::class);
        $this->helpersMock->method('arr')->willReturn($this->arrHelperMock);

        $typeHelperMock->method('ensureNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('enforceNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('ensureInt')->willReturnArgument(0);
        $typeHelperMock->method('enforceNumericDate')->willReturnArgument(0);
        $typeHelperMock->method('ensureArray')->willReturnArgument(0);

        $this->claimFactoryMock = $this->createStub(ClaimFactory::class);

        $this->validPayload = $this->expiredPayload;
        $this->validPayload['exp'] = time() + 3600;

        $this->disclosureBagMock = $this->createMock(DisclosureBag::class);
        $this->kbJwtMock = $this->createStub(KbJwt::class);
    }


    protected function sut(
        ?JwsDecorator $jwsDecorator = null,
        ?JwsVerifierDecorator $jwsVerifierDecorator = null,
        ?JwksDecoratorFactory $jwksDecoratorFactory = null,
        ?JwsSerializerManagerDecorator $jwsSerializerManagerDecorator = null,
        ?DateIntervalDecorator $dateIntervalDecorator = null,
        ?Helpers $helpers = null,
        ?ClaimFactory $claimFactory = null,
        DisclosureBag|false|null $disclosureBag = null,
        KbJwt|false|null $kbJwt = null,
    ): SdJwtVc {
        $jwsDecorator ??= $this->jwsDecoratorMock;
        $jwsVerifierDecorator ??= $this->jwsVerifierDecoratorMock;
        $jwksDecoratorFactory ??= $this->jwksDecoratorFactoryMock;
        $jwsSerializerManagerDecorator ??= $this->jwsSerializerManagerDecoratorMock;
        $dateIntervalDecorator ??= $this->dateIntervalDecoratorMock;
        $helpers ??= $this->helpersMock;
        $claimFactory ??= $this->claimFactoryMock;
        $disclosureBag = $disclosureBag === false ? null : $disclosureBag ?? $this->disclosureBagMock;
        $kbJwt = $kbJwt === false ? null : $kbJwt ?? $this->kbJwtMock;

        return new SdJwtVc(
            $jwsDecorator,
            $jwsVerifierDecorator,
            $jwksDecoratorFactory,
            $jwsSerializerManagerDecorator,
            $dateIntervalDecorator,
            $helpers,
            $claimFactory,
            $disclosureBag,
            $kbJwt,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->assertInstanceOf(
            SdJwtVc::class,
            $this->sut(),
        );
    }


    public function testCanCreateInstanceWithoutDisclosureBag(): void
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->assertInstanceOf(
            SdJwtVc::class,
            $this->sut(disclosureBag: false),
        );
    }


    public function testThrowsOnInvalidTypeHeader(): void
    {
        $this->sampleHeader['typ'] = 'invalid-type';
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Type');
        $this->sut();
    }


    /**
     * @param mixed[] $payload Added to the valid one.
     */
    protected function sutWithRealHelpers(array $payload, Disclosure ...$disclosures): SdJwtVc
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn([...$this->validPayload, ...$payload]);

        $helpersMock = $this->createMock(Helpers::class);
        $helpersMock->method('json')->willReturn($this->jsonHelperMock);
        $helpersMock->method('type')->willReturn(new Helpers\Type());
        $helpersMock->method('arr')->willReturn(new Helpers\Arr());

        return $this->sut(helpers: $helpersMock, disclosureBag: new DisclosureBag(...$disclosures));
    }


    #[DataProvider('nonDisclosableClaims')]
    public function testRefusesADisclosureOfATopLevelClaimWhichCanNotBeDisclosed(string $name): void
    {
        $disclosure = new Disclosure(new Helpers(), 'salt', 'value', $name);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('not selectively disclosable: ' . $name);

        $this->sutWithRealHelpers(['_sd' => ['decoy', $disclosure->getDigest()]], $disclosure);
    }


    public static function nonDisclosableClaims(): \Iterator
    {
        foreach (['iss', 'nbf', 'exp', 'cnf', 'vct', 'vct#integrity', 'status'] as $name) {
            yield $name => [$name];
        }
    }


    /**
     * The digest is that of the received encoding with the algorithm the token names, whatever the disclosure's own is,
     * and without one in the token it is SHA-256.
     */
    public function testRecognizesTheDigestOfAReceivedDisclosure(): void
    {
        $encoded = (new Helpers())->base64Url()->encode('[ "salt", "vct#integrity", "sha256-x" ]');
        $disclosure = (new DisclosureFactory(new Helpers()))->fromEncoded($encoded);
        $digestWith = static fn(string $algorithm): string => rtrim(
            strtr(base64_encode(hash($algorithm, $encoded, true)), '+/', '-_'),
            '=',
        );

        try {
            $this->sutWithRealHelpers(['_sd_alg' => 'sha-384', '_sd' => [$digestWith('sha384')]], $disclosure);
            $this->fail('Took a disclosure of vct#integrity.');
        } catch (JwsException $jwsException) {
            $this->assertStringContainsString('vct#integrity', $jwsException->getMessage());
        }

        $this->setUp();
        unset($this->validPayload['_sd_alg']);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('vct#integrity');

        $this->sutWithRealHelpers(['_sd' => [$digestWith('sha256')]], new Disclosure(
            new Helpers(),
            'salt',
            'sha256-x',
            'vct#integrity',
            selectiveDisclosureAlgorithm: HashAlgorithmsEnum::SHA_512,
            encoded: $encoded,
        ));
    }


    /**
     * The bag is one its holder can add to.
     */
    public function testRefusesToSendADisclosureAddedLaterWhichCanNotBeDisclosed(): void
    {
        $name = new Disclosure(new Helpers(), 'salt', 'Möbius', 'family_name');
        $status = new Disclosure(new Helpers(), 'salt2', 'valid', 'status');
        $sut = $this->sutWithRealHelpers(['_sd' => [$name->getDigest(), $status->getDigest()]], $name);

        $this->assertStringEndsWith('~' . $name->getEncoded() . '~', $sut->getToken());

        $sut->getDisclosureBag()?->add($status);

        $this->expectException(SdJwtVcException::class);
        $this->expectExceptionMessage('not selectively disclosable: status');

        $sut->getToken();
    }


    public function testTakesADisclosureOfANestedClaimWithTheSameName(): void
    {
        $status = new Disclosure(new Helpers(), 'salt', 'resident', 'status', ['address']);
        $name = new Disclosure(new Helpers(), 'salt2', 'Möbius', 'family_name');

        $this->assertInstanceOf(SdJwtVc::class, $this->sutWithRealHelpers([
            '_sd' => [$name->getDigest()],
            'address' => ['_sd' => [$status->getDigest()]],
        ], $status, $name));
    }


    /**
     * @param mixed[] $payload
     */
    #[DataProvider('digestsInNonDisclosableClaims')]
    public function testRefusesADigestInAClaimWhichCanNotBeDisclosed(array $payload, string $name): void
    {
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('not selectively disclosable: ' . $name);

        $this->sutWithRealHelpers($payload, new Disclosure(new Helpers(), 'salt', 'Möbius', 'family_name'));
    }


    public static function digestsInNonDisclosableClaims(): \Iterator
    {
        yield 'a member' => [['cnf' => ['_sd' => ['digest'], 'kid' => 'key']], 'cnf'];
        yield 'a member further down' => [['cnf' => ['jwk' => ['kty' => 'EC', '_sd' => ['digest']]]], 'cnf'];
        yield 'an element' => [['status' => ['lists' => [1, ['...' => 'digest']]]], 'status'];
    }


    public function testThrowsOnSdClaimWhenNoDisclosures(): void
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->arrHelperMock->method('containsKey')->willReturn(true);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('_Sd');
        $this->sut();
    }
}
