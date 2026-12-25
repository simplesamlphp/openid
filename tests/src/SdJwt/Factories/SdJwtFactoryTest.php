<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\SdJwt\Factories;

use Jose\Component\Signature\JWS;
use Jose\Component\Signature\Signature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\SdJwt\Disclosure;
use SimpleSAML\OpenID\SdJwt\DisclosureBag;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory;
use SimpleSAML\OpenID\SdJwt\Factories\SdJwtFactory;
use SimpleSAML\OpenID\SdJwt\SdJwt;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;

#[CoversClass(SdJwtFactory::class)]
#[UsesClass(ParsedJwsFactory::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(SdJwt::class)]
#[UsesClass(Disclosure::class)]
#[UsesClass(DisclosureBag::class)]
#[UsesClass(HashAlgorithmsEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Arr::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Hash::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(Helpers\Random::class)]
#[UsesClass(DisclosureFactory::class)]
final class SdJwtFactoryTest extends TestCase
{
    protected MockObject $jwsDecoratorBuilderMock;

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

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Factories\ClaimFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $claimFactoryMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $disclosureFactoryMock;

    protected array $sampleHeader = [
        'alg' => 'ES256',
        'typ' => 'example+sd-jwt',
        'kid' => 'F4VFObNusj3PHmrHxpqh4GNiuFHlfh-2s6xMJ95fLYA',
    ];

    protected array $expiredPayload = [
        'iat' => 1734009487,
        'nbf' => 1734009487,
        'exp' => 1734009487,
        'iss' => 'https://08-dap.localhost.markoivancic.from.hr/openid/entities/ALeaf/',

    ];

    protected array $validPayload;


    protected function setUp(): void
    {
        $jwsMock = $this->createMock(JWS::class);
        $jwsMock->method('getPayload')
            ->willReturn('json-payload-string'); // Just so we have non-empty value.
        $jwsMock->method('getSignature')->willReturn($this->createStub(Signature::class));

        $jwsDecoratorMock = $this->createMock(JwsDecorator::class);
        $jwsDecoratorMock->method('jws')->willReturn($jwsMock);

        $this->jwsDecoratorBuilderMock = $this->createMock(JwsDecoratorBuilder::class);
        $this->jwsDecoratorBuilderMock->method('fromToken')->willReturn($jwsDecoratorMock);

        $this->jwsVerifierDecoratorMock = $this->createStub(JwsVerifierDecorator::class);
        $this->jwksDecoratorFactoryMock = $this->createStub(JwksDecoratorFactory::class);
        $this->jwsSerializerManagerDecoratorMock = $this->createStub(JwsSerializerManagerDecorator::class);
        $this->dateIntervalDecoratorMock = $this->createStub(DateIntervalDecorator::class);

        $this->helpersMock = $this->createMock(Helpers::class);
        $this->helpersMock->method('json')->willReturn($this->createStub(Helpers\Json::class));
        $typeHelperMock = $this->createMock(Helpers\Type::class);
        $this->helpersMock->method('type')->willReturn($typeHelperMock);

        $typeHelperMock->method('ensureNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('enforceNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('ensureInt')->willReturnArgument(0);
        $typeHelperMock->method('enforceNumericDate')->willReturnArgument(0);

        $this->claimFactoryMock = $this->createStub(ClaimFactory::class);

        $this->validPayload = $this->expiredPayload;
        $this->validPayload['exp'] = time() + 3600;

        $this->disclosureFactoryMock = $this->createStub(DisclosureFactory::class);
    }


    protected function sut(
        ?JwsDecoratorBuilder $jwsDecoratorBuilder = null,
        ?JwsVerifierDecorator $jwsVerifierDecorator = null,
        ?JwksDecoratorFactory $jwksDecoratorFactory = null,
        ?JwsSerializerManagerDecorator $jwsSerializerManagerDecorator = null,
        ?DateIntervalDecorator $dateIntervalDecorator = null,
        ?Helpers $helpers = null,
        ?ClaimFactory $claimFactory = null,
        ?DisclosureFactory $disclosureFactory = null,
    ): SdJwtFactory {
        $jwsDecoratorBuilder ??= $this->jwsDecoratorBuilderMock;
        $jwsVerifierDecorator ??= $this->jwsVerifierDecoratorMock;
        $jwksDecoratorFactory ??= $this->jwksDecoratorFactoryMock;
        $jwsSerializerManagerDecorator ??= $this->jwsSerializerManagerDecoratorMock;
        $dateIntervalDecorator ??= $this->dateIntervalDecoratorMock;
        $helpers ??= $this->helpersMock;
        $claimFactory ??= $this->claimFactoryMock;
        $disclosureFactory ??= $this->disclosureFactoryMock;

        return new SdJwtFactory(
            $jwsDecoratorBuilder,
            $jwsVerifierDecorator,
            $jwksDecoratorFactory,
            $jwsSerializerManagerDecorator,
            $dateIntervalDecorator,
            $helpers,
            $claimFactory,
            $disclosureFactory,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(SdJwtFactory::class, $this->sut());
    }


    public function testCanBuildFromData(): void
    {
        $this->assertInstanceOf(
            SdJwt::class,
            $this->sut()->fromData(
                $this->createStub(\SimpleSAML\OpenID\Jwk\JwkDecorator::class),
                SignatureAlgorithmEnum::ES256,
                $this->validPayload,
                $this->sampleHeader,
                $this->createStub(\SimpleSAML\OpenID\SdJwt\DisclosureBag::class),
            ),
        );
    }


    public function testCanUpdatePayloadWithDisclosures(): void
    {
        // ["_26bc4LT-ac6q2KI6cBW5es","family_name","Möbius"]
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $disclosure = $disclosureFactory->build(
            value: 'Möbius',
            name: 'family_name',
            salt: '_26bc4LT-ac6q2KI6cBW5es',
        );

        $disclosureBag = new DisclosureBag($disclosure);

        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);

        $payload = [
            'given_name' => 'John',
        ];

        $payload = $sut->updatePayloadWithDisclosures(
            $payload,
            $disclosureBag,
            HashAlgorithmsEnum::SHA_256,
        );

        $this->assertArrayHasKey(ClaimsEnum::_SdAlg->value, $payload);
        $this->assertArrayHasKey(ClaimsEnum::_Sd->value, $payload);
        $this->assertNotEmpty($payload[ClaimsEnum::_Sd->value]);
        $this->assertContains('TZjouOTrBKEwUNjNDs9yeMzBoQn8FFLPaJjRRmAtwrM', $payload[ClaimsEnum::_Sd->value]);
    }


    /**
     * A token has one _sd_alg for all its disclosures, whichever algorithm each was built with.
     */
    public function testComputesEachDigestWithTheAlgorithmItNames(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $property = $disclosureFactory->build(value: 'Möbius', name: 'family_name');
        $element = $disclosureFactory->build(value: 'FR', path: ['nationalities']);

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            [],
            new DisclosureBag($property, $element),
            HashAlgorithmsEnum::SHA_512,
        );

        $digestOf = static fn(Disclosure $disclosure): string => rtrim(
            strtr(base64_encode(hash('sha512', $disclosure->getEncoded(), true)), '+/', '-_'),
            '=',
        );

        $this->assertSame('sha-512', $payload[ClaimsEnum::_SdAlg->value]);
        $this->assertContains($digestOf($property), $payload[ClaimsEnum::_Sd->value]);
        $this->assertContains(['...' => $digestOf($element)], $payload['nationalities']);
    }


    public function testRefusesAnArrayElementWithoutThePathOfItsArray(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $received = $disclosureFactory->fromEncoded($helpers->base64Url()->encode('["salt","FR"]'));

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('path of its array');

        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['vct' => 'type'],
            new DisclosureBag($received),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    public function testKeepsAnObjectWhoseMembersAreNamedLikeIndexes(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['kept' => ['a', 'b'], 'plain' => ['0' => ['q' => 'r']], 'places' => [[]]],
            new DisclosureBag(
                $disclosureFactory->build(value: 'Paris', name: 'city', path: ['address', '0', '0']),
                $disclosureFactory->build(value: 'FR', name: 'country', path: ['address', '0', '0']),
                $disclosureFactory->build(value: 'Lyon', name: 'city', path: ['address', '0', '1']),
                $disclosureFactory->build(value: 'admin', path: ['roles', '0']),
                $disclosureFactory->build(value: 'Rome', name: 'city', path: ['places', 0]),
                $disclosureFactory->build(value: 'x', name: 'y', path: ['plain', '0']),
                $disclosureFactory->build(value: 'z', name: 'y', path: ["\0nul", "\0nul"]),
            ),
            HashAlgorithmsEnum::SHA_256,
        );

        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        // Each list of digests, with its decoys, down to its brackets.
        $json = preg_replace('~\[(?:(?:"[\w-]{43}"|\{"\.\.\.":"[\w-]{43}"\}),?)+\]~', '[]', $json);

        $this->assertSame(
            '{"kept":["a","b"],"plain":{"0":{"q":"r","_sd":[]}},"places":[{"_sd":[]}],"_sd_alg":"sha-256",' .
            '"address":{"0":{"0":{"_sd":[]},"1":{"_sd":[]}}},"roles":{"0":[]},' .
            '"\u0000nul":{"\u0000nul":{"_sd":[]}}}',
            $json,
        );
    }


    #[DataProvider('payloadsWithoutTheElement')]
    public function testRefusesAPathOverAnArrayElementWhichThePayloadDoesNotHave(
        array $payload,
        bool $isArray = true,
    ): void {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('has the array element 1');

        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            $payload,
            // The digests of the first two, and their decoys, are elements as well.
            new DisclosureBag(
                ...$isArray ? [
                    $disclosureFactory->build(value: 'FR', path: ['places']),
                    $disclosureFactory->build(value: 'HR', path: ['places']),
                ] : [],
                ...[$disclosureFactory->build(value: 'Paris', name: 'city', path: ['places', 1])],
            ),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    public static function payloadsWithoutTheElement(): \Iterator
    {
        yield 'no array' => [[]];
        yield 'fewer elements' => [['places' => [[]]]];
        yield 'an object with a member of that name' => [['places' => ['0' => [], '2' => [], '1' => []]], false];
        yield 'an object made one' => [['places' => (object)['0' => [], '1' => []]], false];
        yield 'a string' => [['places' => 'Paris'], false];
        yield 'the digest of another disclosure' => [['places' => [[], ['...' => 'digest']]]];
        yield 'the digest of another, as an object' => [['places' => [[], (object)['...' => 'digest']]]];
    }


    #[DataProvider('valuesWhichAreNoArray')]
    public function testRefusesAnArrayElementWhereThePayloadHasNoArray(mixed $value): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('"place.codes", does not lead to an array');

        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['place' => ['codes' => $value]],
            new DisclosureBag($disclosureFactory->build(value: 'FR', path: ['place', 'codes'])),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    public static function valuesWhichAreNoArray(): \Iterator
    {
        yield 'an object' => [(object)['a' => 1]];
        yield 'an object with names like indexes' => [(object)['0' => 'a']];
        yield 'an empty object' => [new \stdClass()];
        yield 'an object as an array' => [['a' => 1]];
        yield 'a string' => ['FR'];
    }


    /**
     * @param array<string,mixed> $payload
     * @param array<string|int> $path
     */
    #[DataProvider('pathsToANull')]
    public function testDoesNotReplaceANull(array $payload, ?string $name, array $path, string $place): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('leads to a null in the payload, at "' . $place . '"');

        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            $payload,
            new DisclosureBag($disclosureFactory->build(value: 'FR', name: $name, path: $path)),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    public static function pathsToANull(): \Iterator
    {
        yield 'in place of the array' => [['place' => ['codes' => null]], null, ['place', 'codes'], 'place.codes'];
        yield 'on the way to the array' => [['place' => null], null, ['place', 'codes'], 'place'];
        yield 'in an object' => [['place' => (object)['codes' => null]], null, ['place', 'codes'], 'place.codes'];
        yield 'in place of the object' => [['place' => null], 'country', ['place'], 'place'];
        yield 'in place of the element' => [['places' => [[], null]], 'country', ['places', 1], 'places.1'];
        yield 'in place of the digests' => [['place' => ['_sd' => null]], 'country', ['place'], 'place._sd'];
        yield 'in place of the digests of the payload' => [['_sd' => null], 'country', [], '_sd'];
        yield 'by a path with keys of its own' => [['place' => null], null, [3 => 'place', 7 => 'codes'], 'place'];
    }


    /**
     * @param array<string|int> $path
     */
    #[DataProvider('pathsToNoClaim')]
    public function testRefusesAPathWhichLeadsToNoClaim(?string $name, array $path, string $message): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage($message);

        // PHP takes the name "0" for an index, so this payload is a list to it.
        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['0' => ['kept' => 'x']],
            new DisclosureBag($disclosureFactory->build(value: 'FR', name: $name, path: $path)),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    public static function pathsToNoClaim(): \Iterator
    {
        yield 'an element of the payload' => ['country', [0], 'starts with an array element'];
        yield 'an array in one' => [null, [0, 'codes'], 'starts with an array element'];
        yield 'a member of the digests' => ['country', ['place', '_sd'], 'leads into "_sd", "_sd_alg" or "..."'];
        yield 'an element of the digests' => [null, ['_sd'], 'leads into "_sd", "_sd_alg" or "..."'];
        yield 'inside a digest' => ['country', ['places', '...'], 'leads into "_sd", "_sd_alg" or "..."'];
        yield 'a member of the algorithm' => ['country', ['_sd_alg'], 'leads into "_sd", "_sd_alg" or "..."'];
        yield 'an element of the algorithm' => [null, ['_sd_alg'], 'leads into "_sd", "_sd_alg" or "..."'];
        yield 'an algorithm further down' => ['country', ['a', '_sd_alg'], 'leads into "_sd", "_sd_alg" or "..."'];
    }


    /**
     * @param array<string,mixed> $payload
     * @param array<string|int> $path
     */
    #[DataProvider('pathsOverNoObject')]
    public function testRefusesAPathOverWhatIsNoObject(
        array $payload,
        ?string $name,
        array $path,
        string $place,
    ): void {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        try {
            $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
                $payload,
                new DisclosureBag($disclosureFactory->build(value: 'FR', name: $name, path: $path)),
                HashAlgorithmsEnum::SHA_256,
            );
            $this->fail('The path was taken.');
        } catch (SdJwtException $sdJwtException) {
            $this->assertStringContainsString(
                'leads over "' . $place . '", which is not an object',
                $sdJwtException->getMessage(),
            );
            // What the payload has is about someone.
            $this->assertStringNotContainsString('Paris', $sdJwtException->getMessage());
        }
    }


    public static function pathsOverNoObject(): \Iterator
    {
        $digest = ['...' => 'digest'];

        yield 'a member of a string' => [['place' => 'Paris'], 'country', ['place'], 'place'];
        yield 'an array in a string' => [['place' => 'Paris'], null, ['place', 'codes'], 'place'];
        yield 'a member further down' => [['place' => ['city' => 'Paris']], 'a', ['place', 'city', 'b'], 'place.city'];
        yield 'a member of false' => [['place' => false], 'country', ['place'], 'place'];
        yield 'a member of an array with a digest' => [['places' => ['Paris', $digest]], 'city', ['places'], 'places'];
        yield 'a digest by name' => [['places' => [$digest]], 'city', ['places', '0'], 'places'];
        yield 'a digest which is an object' => [['places' => [(object)$digest]], 'city', ['places'], 'places'];
        yield 'an array in an array with a digest' => [['places' => [$digest]], null, ['places', 'a'], 'places'];
    }


    #[DataProvider('valuesWhichAreNoArray')]
    public function testRefusesDigestsWhichAreNoArray(mixed $value): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('"place._sd", does not lead to an array');

        $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['place' => ['_sd' => $value]],
            new DisclosureBag($disclosureFactory->build(value: 'FR', name: 'country', path: ['place'])),
            HashAlgorithmsEnum::SHA_256,
        );
    }


    /**
     * @param array<string,mixed> $payload
     * @param list<array{?string,array<string|int>}> $disclosures Name and path of each.
     */
    #[DataProvider('claimsWhichAreThereAlready')]
    public function testRefusesAClaimWhichIsThereAlready(array $payload, array $disclosures, string $claim): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);
        $disclosures = array_map(
            static fn(array $disclosure): Disclosure =>
                $disclosureFactory->build(value: 'FR', name: $disclosure[0], path: $disclosure[1]),
            $disclosures,
        );

        foreach ([$disclosures, array_reverse($disclosures)] as $bag) {
            try {
                $sut->updatePayloadWithDisclosures($payload, new DisclosureBag(...$bag), HashAlgorithmsEnum::SHA_256);
                $this->fail('The claim was taken.');
            } catch (SdJwtException $sdJwtException) {
                $this->assertStringContainsString(
                    'The claim "' . $claim . '" of a disclosure is there already',
                    $sdJwtException->getMessage(),
                );
            }
        }
    }


    public static function claimsWhichAreThereAlready(): \Iterator
    {
        yield 'in the payload' => [['city' => 'Paris'], [['city', []]], 'city'];
        yield 'in the payload, as a null' => [['city' => null], [['city', []]], 'city'];
        yield 'in an object' => [['place' => ['city' => 'Paris']], [['city', ['place']]], 'place.city'];
        yield 'in a \stdClass' => [['place' => (object)['city' => null]], [['city', ['place']]], 'place.city'];
        yield 'in an element' => [['places' => [['city' => 'Paris']]], [['city', ['places', 0]]], 'places.0.city'];
        yield 'by a name like an index' => [['place' => ['Paris']], [['0', ['place']]], 'place.0'];
        yield 'on the path of a member' => [[], [['place', []], ['city', ['place']]], 'place'];
        yield 'on the path of an element' => [[], [['places', []], [null, ['places']]], 'places'];
        yield 'further up a path' => [[], [['b', ['a']], ['e', ['a', 'b', 'c', 'd']]], 'a.b'];
        yield 'on a path with keys of its own' => [[], [['b', [3 => 'a']], ['c', ['x' => 'a', 'y' => 'b']]], 'a.b'];
        yield 'in another disclosure' => [[], [['city', ['place']], ['city', ['place']]], 'place.city'];
    }


    /**
     * The same name elsewhere, a name like an index beside an index, and a name which another only starts with.
     */
    public function testTakesClaimsWhichAreNotThereYet(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['city' => 'Paris', 'place' => (object)['country' => 'FR'], 'places' => [['country' => 'FR'], []]],
            new DisclosureBag(
                $disclosureFactory->build(value: 'Paris', name: 'city', path: ['place']),
                $disclosureFactory->build(value: 'Paris', name: 'city', path: ['places', 0]),
                $disclosureFactory->build(value: 'Paris', name: 'city', path: ['places', 1]),
                $disclosureFactory->build(value: 'Paris', name: '0', path: ['places', 0]),
                $disclosureFactory->build(value: 'Paris', name: 'pla'),
                $disclosureFactory->build(value: 'Paris', name: 'place.city'),
                $disclosureFactory->build(value: 'Paris', name: 'ci', path: ['a']),
                $disclosureFactory->build(value: 'Paris', name: 'a', path: ['a']),
            ),
            HashAlgorithmsEnum::SHA_256,
        );

        $this->assertSame(['city', 'place', 'places', '_sd_alg', '_sd', 'a'], array_keys($payload));
        $this->assertSame(['country', '_sd'], array_keys($payload['place']));
    }


    /**
     * @param array{?string,array<string|int>} $one Name and path.
     * @param array{?string,array<string|int>} $other
     */
    #[DataProvider('pathsWhichDisagree')]
    public function testRefusesPathsWhichHaveAnArrayWhereAnotherHasAnObject(
        array $payload,
        array $one,
        array $other,
        string $place,
    ): void {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);
        $disclosures = array_map(
            static fn(array $disclosure): Disclosure =>
                $disclosureFactory->build(value: 'FR', name: $disclosure[0], path: $disclosure[1]),
            [$one, $other],
        );

        foreach ([$disclosures, array_reverse($disclosures)] as $bag) {
            try {
                $sut->updatePayloadWithDisclosures($payload, new DisclosureBag(...$bag), HashAlgorithmsEnum::SHA_256);
                $this->fail('The paths were taken.');
            } catch (SdJwtException $sdJwtException) {
                $this->assertStringContainsString(
                    'have "' . $place . '" both as an array and as an object',
                    $sdJwtException->getMessage(),
                );
            }
        }
    }


    public static function pathsWhichDisagree(): \Iterator
    {
        yield 'an element and a member' => [[], [null, ['a']], ['city', ['a']], 'a'];
        yield 'by a path with keys of its own' => [[], [null, ['k' => 'a']], ['city', ['value' => 'a']], 'a'];
        yield 'an element and an object in it' => [[], [null, ['a']], ['city', ['a', '0']], 'a'];
        yield 'an index and a name' => [
            ['places' => [['kept' => 'x']]],
            ['city', ['places', 0]],
            ['country', ['places', '0']],
            'places',
        ];
    }


    /**
     * An element of an array, a member of another element, and members of the objects around them.
     */
    public function testTakesPathsWhichAgree(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['places' => [['kept' => 'x']]],
            new DisclosureBag(
                $disclosureFactory->build(value: 'FR', path: ['places']),
                $disclosureFactory->build(value: 'Paris', name: 'city', path: ['places', 0]),
                $disclosureFactory->build(value: 'Ada', name: 'name'),
                $disclosureFactory->build(value: 'a', name: 'b', path: ['0']),
            ),
            HashAlgorithmsEnum::SHA_256,
        );

        $this->assertIsArray($payload['places']);
        $this->assertTrue(array_is_list($payload['places']));
        $this->assertIsArray($payload['places'][0]);
        $this->assertSame(['kept', '_sd'], array_keys($payload['places'][0]));
        $this->assertIsArray($payload['places'][1]);
        $this->assertSame(['...'], array_keys($payload['places'][1]));
        $this->assertArrayHasKey('_sd', $payload);
        $this->assertArrayHasKey('0', $payload);
    }


    public function testTakesThePayloadItReturned(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);
        $payload = ['places' => (object)['0' => (object)['kept' => 'x']]];
        $disclosures = [
            $disclosureFactory->build(value: 'Paris', name: 'city', path: ['places', '0']),
            $disclosureFactory->build(value: 'FR', name: 'country', path: ['places', '0']),
        ];
        $updated = $payload;

        foreach ($disclosures as $disclosure) {
            $updated = $sut->updatePayloadWithDisclosures(
                $updated,
                new DisclosureBag($disclosure),
                HashAlgorithmsEnum::SHA_256,
            );
        }

        $this->assertEquals(['places' => (object)['0' => (object)['kept' => 'x']]], $payload);

        $place = json_decode(json_encode($updated, JSON_THROW_ON_ERROR))->places->{'0'};
        $this->assertSame('x', $place->kept);

        foreach ($disclosures as $disclosure) {
            $this->assertContains($disclosure->getDigest(), $place->_sd);
        }
    }


    /**
     * @param array<string|int> $path
     */
    #[DataProvider('disclosuresOfEachType')]
    public function testRefusesADisclosureWhoseDigestThePayloadHas(?string $name, array $path): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);
        $bag = new DisclosureBag($disclosureFactory->build(value: 'FR', name: $name, path: $path));
        $payload = $sut->updatePayloadWithDisclosures([], $bag, HashAlgorithmsEnum::SHA_256);
        // As decoded again, with the objects as \stdClass.
        $decoded = get_object_vars(json_decode(json_encode($payload, JSON_THROW_ON_ERROR)));

        foreach ([$payload, $decoded] as $withDigest) {
            try {
                $sut->updatePayloadWithDisclosures($withDigest, $bag, HashAlgorithmsEnum::SHA_256);
                $this->fail('The disclosure was taken again.');
            } catch (SdJwtException $sdJwtException) {
                $this->assertStringContainsString(
                    'has the digest of a disclosure already',
                    $sdJwtException->getMessage(),
                );
            }
        }
    }


    public static function disclosuresOfEachType(): \Iterator
    {
        yield 'a claim' => ['country', []];
        yield 'a member' => ['country', ['place']];
        yield 'an element' => [null, ['countries']];
    }


    /**
     * The digests the payload has already are of the algorithm it names.
     */
    public function testRefusesAnotherAlgorithmThanThePayloadNames(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $sut = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory);
        $payload = $sut->updatePayloadWithDisclosures(
            [],
            new DisclosureBag($disclosureFactory->build(value: 'Paris', name: 'city')),
            HashAlgorithmsEnum::SHA_512,
        );
        $bag = new DisclosureBag($disclosureFactory->build(value: 'FR', name: 'country'));

        $this->assertSame(
            'sha-512',
            $sut->updatePayloadWithDisclosures($payload, $bag, HashAlgorithmsEnum::SHA_512)['_sd_alg'],
        );

        foreach ([$payload, ['_sd_alg' => null]] as $withAnother) {
            try {
                $sut->updatePayloadWithDisclosures($withAnother, $bag, HashAlgorithmsEnum::SHA_256);
                $this->fail('The algorithm was replaced.');
            } catch (SdJwtException $sdJwtException) {
                $this->assertStringContainsString('names another hash algorithm', $sdJwtException->getMessage());
            }
        }
    }


    /**
     * PHP has the payload as a list if its claims are named like indexes.
     */
    public function testTakesThePayloadForAnObject(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['0' => ['...' => 'kept']],
            new DisclosureBag($disclosureFactory->build(value: 'FR', name: 'country')),
            HashAlgorithmsEnum::SHA_256,
        );

        $this->assertContains(['...' => 'kept'], $payload);
        $this->assertArrayHasKey('_sd', $payload);
    }


    public function testWritesIntoNothingElseWhichSharesAnArray(): void
    {
        $helpers = new Helpers();
        $disclosureFactory = new DisclosureFactory($helpers);
        $shared = [['kept' => 'x']];

        $payload = $this->sut(helpers: $helpers, disclosureFactory: $disclosureFactory)->updatePayloadWithDisclosures(
            ['named' => &$shared, 'plain' => &$shared],
            new DisclosureBag($disclosureFactory->build(value: 'Paris', name: 'city', path: ['named', '0'])),
            HashAlgorithmsEnum::SHA_256,
        );

        $this->assertSame([['kept' => 'x']], $shared);
        $this->assertSame([['kept' => 'x']], $payload['plain']);
        $this->assertInstanceOf(\stdClass::class, $payload['named']);
    }
}
