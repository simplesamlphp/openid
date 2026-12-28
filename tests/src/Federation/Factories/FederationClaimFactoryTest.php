<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation\Factories;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Federation\Claims\ConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\Claims\NamingConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkIssuersClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkIssuersClaimValue;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkOwnersClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkOwnersClaimValue;
use SimpleSAML\OpenID\Federation\Claims\TrustMarksClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarksClaimValue;
use SimpleSAML\OpenID\Federation\Factories\FederationClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\ValueAbstracts\JwksClaim;
use stdClass;

#[CoversClass(FederationClaimFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(ClaimFactory::class)]
#[UsesClass(JwksClaim::class)]
#[UsesClass(ConstraintsClaimValue::class)]
#[UsesClass(NamingConstraintsClaimValue::class)]
#[UsesClass(TrustMarksClaimValue::class)]
#[UsesClass(TrustMarksClaimBag::class)]
#[UsesClass(TrustMarkOwnersClaimValue::class)]
#[UsesClass(TrustMarkOwnersClaimBag::class)]
#[UsesClass(TrustMarkIssuersClaimBag::class)]
#[UsesClass(TrustMarkIssuersClaimValue::class)]
#[UsesClass(ValueFormatter::class)]
final class FederationClaimFactoryTest extends TestCase
{
    protected Helpers $helpers;

    protected ClaimFactory $claimFactory;

    protected array $jwksArraySample = [
        'keys' => [
            [
                'alg' => 'RS256',
                'use' => 'sig',
                'kty' => 'RSA',
                // phpcs:ignore
                'n' => 'pJgG9F_lwc2cFEC1l6q0fjJYxKPbtVGqJpDggDpDR8MgfbH0jUZP_RvhJGpl_09Bp-PfibLiwxchHZlrCx-fHQyGMaBRivUfq_p12ECEXMaFUcasCP6cyNrDfa5Uchumau4WeC21nYI1NMawiMiWFcHpLCQ7Ul8NMaCM_dkeruhm_xG0ZCqfwu30jOyCsnZdE0izJwPTfBRLpLyivu8eHpwjoIzmwqo8H-ZsbqR0vdRu20-MNS78ppTxwK3QmJhU6VO2r730F6WH9xJd_XUDuVeM4_6Z6WVDXw3kQF-jlpfcssPP303nbqVmfFZSUgS8buToErpMqevMIKREShsjMQ',
                'e' => 'AQAB',
                'kid' => 'F4VFObNusj3PHmrHxpqh4GNiuFHlfh-2s6xMJ95fLYA',
            ],
        ],
    ];


    protected function setUp(): void
    {
        $this->helpers = new Helpers();
        $this->claimFactory = new ClaimFactory($this->helpers);
    }


    public function sut(
        ?Helpers $helpers = null,
        ?ClaimFactory $claimFactory = null,
    ): FederationClaimFactory {
        $helpers ??= $this->helpers;
        $claimFactory ??= $this->claimFactory;

        return new FederationClaimFactory(
            $helpers,
            $claimFactory,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(FederationClaimFactory::class, $this->sut());
    }


    public function testCanBuildTrustMarksClaimValue(): void
    {
        $this->assertInstanceOf(TrustMarksClaimValue::class, $this->sut()->buildTrustMarksClaimValue(
            'trustMarkType',
            'trustMark',
        ));
    }


    public function testCanBuildTrustMarksClaimValueFrom(): void
    {
        $trustMarksClaimData = [
            ClaimsEnum::TrustMarkType->value => 'trustMarkType',
            ClaimsEnum::TrustMark->value => 'trustMark',
            'something' => 'else',
        ];

        $this->assertInstanceOf(
            TrustMarksClaimValue::class,
            $this->sut()->buildTrustMarksClaimValueFrom($trustMarksClaimData),
        );
    }


    public function testCanBuildTrustMarksClaimBag(): void
    {
        $this->assertInstanceOf(
            TrustMarksClaimBag::class,
            $this->sut()->buildTrustMarksClaimBag(),
        );
    }


    public function testCanBuildTrustMarkOwnersClaimValue(): void
    {
        $this->assertInstanceOf(TrustMarkOwnersClaimValue::class, $this->sut()->buildTrustMarkOwnersClaimValue(
            'trustMarkType',
            'subject',
            $this->jwksArraySample,
        ));
    }


    public function testCanBuildTrustMarkOwnersClaimBagFrom(): void
    {
        $trustMarkOwnersClaimData = [
            'trustMarkType' => [
                ClaimsEnum::Sub->value => 'subject',
                ClaimsEnum::Jwks->value => $this->jwksArraySample,
                'organization_name' => 'Owner',
                ClaimsEnum::TrustMarkType->value => 'anotherType',
            ],
        ];

        $trustMarkOwnersClaimBag = $this->sut()->buildTrustMarkOwnersClaimBagFrom($trustMarkOwnersClaimData);

        $this->assertInstanceOf(TrustMarkOwnersClaimBag::class, $trustMarkOwnersClaimBag);
        $this->assertSame(
            ['organization_name' => 'Owner'],
            $trustMarkOwnersClaimBag->get('trustMarkType')?->getOtherClaims(),
        );
        $this->assertSame(
            'trustMarkType',
            $trustMarkOwnersClaimBag->get('trustMarkType')->jsonSerialize()[ClaimsEnum::TrustMarkType->value] ?? null,
        );
    }


    public function testCanBuildTrustMarkIssuersClaimBagFrom(): void
    {
        $trustMarkIssuersClaimData = [
            'trustMarkType' => ['https://issuer1.org', 'https://issuer2.org'],
        ];

        $this->assertInstanceOf(
            TrustMarkIssuersClaimBag::class,
            $this->sut()->buildTrustMarkIssuersClaimBagFrom($trustMarkIssuersClaimData),
        );
    }


    public function testCanBuildConstraintsClaimValueFrom(): void
    {
        // The example of section 6.2.
        $constraints = [
            'max_path_length' => 2,
            'naming_constraints' => [
                'permitted' => ['.example.com'],
                'excluded' => ['east.example.com'],
            ],
            'allowed_entity_types' => ['openid_provider', 'openid_relying_party'],
        ];

        $constraintsClaimValue = $this->sut()->buildConstraintsClaimValueFrom(
            [...$constraints, 'something_else' => null],
        );

        $this->assertSame(json_encode($constraints), json_encode($constraintsClaimValue));
        $this->assertSame(2, $constraintsClaimValue->getMaxPathLength());
        $this->assertSame(['.example.com'], $constraintsClaimValue->getNamingConstraints()?->getPermitted());
        $this->assertSame(['east.example.com'], $constraintsClaimValue->getNamingConstraints()?->getExcluded());
    }


    public function testCanBuildConstraintsClaimValueFromObjects(): void
    {
        $json = '{"max_path_length":0,"naming_constraints":{"permitted":[]},"allowed_entity_types":[]}';

        $this->assertSame(
            $json,
            json_encode($this->sut()->buildConstraintsClaimValueFrom(json_decode($json))),
        );
        $this->assertSame(
            '{"naming_constraints":{}}',
            json_encode($this->sut()->buildConstraintsClaimValueFrom((object)['naming_constraints' => new stdClass()])),
        );
    }


    public function testConstraintsAreOptional(): void
    {
        $constraintsClaimValue = $this->sut()->buildConstraintsClaimValueFrom(new stdClass());

        $this->assertNull($constraintsClaimValue->getMaxPathLength());
        $this->assertNull($constraintsClaimValue->getNamingConstraints());
        $this->assertNull($constraintsClaimValue->getAllowedEntityTypes());
        $this->assertNull($this->sut()->buildNamingConstraintsClaimValueFrom(new stdClass())->getPermitted());
    }


    /**
     * @return \Iterator<string, array{mixed, string}>
     */
    public static function invalidConstraintsProvider(): \Iterator
    {
        yield 'a string' => ['max_path_length', 'constraints is not a JSON object'];
        yield 'an array' => [['max_path_length'], 'constraints is not a JSON object'];
        yield 'an empty array' => [[], 'constraints is not a JSON object'];
        yield 'a path length as a string' => [['max_path_length' => '1'], 'max_path_length'];
        yield 'a path length as a float' => [['max_path_length' => 1.0], 'max_path_length'];
        yield 'a path length as null' => [['max_path_length' => null], 'max_path_length'];
        yield 'a negative path length' => [['max_path_length' => -1], 'max_path_length'];
        yield 'entity types as a string' => [['allowed_entity_types' => 'openid_provider'], 'allowed_entity_types'];
        yield 'entity types as null' => [['allowed_entity_types' => null], 'allowed_entity_types'];
        yield 'entity types as an object' => [
            ['allowed_entity_types' => ['a' => 'openid_provider']],
            'allowed_entity_types',
        ];
        yield 'entity types as an empty object' => [
            (object)['allowed_entity_types' => new stdClass()],
            'allowed_entity_types',
        ];
        yield 'permitted names as an empty object' => [
            (object)['naming_constraints' => (object)['permitted' => new stdClass()]],
            'permitted',
        ];
        yield 'an entity type which is not a string' => [['allowed_entity_types' => [1]], 'allowed_entity_types'];
        yield 'the federation entity type' => [
            ['allowed_entity_types' => ['federation_entity']],
            'federation_entity',
        ];
        yield 'naming constraints as an array' => [
            ['naming_constraints' => ['.example.com']],
            'naming_constraints is not a JSON object',
        ];
        yield 'naming constraints as null' => [
            ['naming_constraints' => null],
            'naming_constraints is not a JSON object',
        ];
        yield 'permitted names as a string' => [
            ['naming_constraints' => ['permitted' => '.example.com']],
            'permitted',
        ];
        yield 'permitted names as null' => [['naming_constraints' => ['permitted' => null]], 'permitted'];
        yield 'excluded names as null' => [['naming_constraints' => ['excluded' => null]], 'excluded'];
        yield 'an excluded name which is not a string' => [
            ['naming_constraints' => ['excluded' => [1]]],
            'excluded',
        ];
        yield 'an excluded name which is not a domain name' => [
            ['naming_constraints' => ['excluded' => ['https://example.com']]],
            'is not a fully qualified domain name',
        ];
    }


    #[DataProvider('invalidConstraintsProvider')]
    public function testRefusesInvalidConstraints(mixed $constraints, string $message): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($message);

        $this->sut()->buildConstraintsClaimValueFrom($constraints);
    }
}
