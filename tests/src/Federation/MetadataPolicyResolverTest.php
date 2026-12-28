<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Codebooks\MetadataPolicyOperatorsEnum;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Federation\MetadataPolicyResolver;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\JsonValue;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(MetadataPolicyResolver::class)]
#[UsesClass(MetadataPolicyOperatorsEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Arr::class)]
#[UsesClass(ValueFormatter::class)]
#[UsesClass(JsonValue::class)]
final class MetadataPolicyResolverTest extends TestCase
{
    protected Helpers $helpers;

    protected array $trustAnchorMetadataPolicySample = [
        'openid_relying_party' => [
            'grant_types' => [
                'default' => ['authorization_code',],
                'subset_of' => ['authorization_code', 'refresh_token',],
                'superset_of' => ['authorization_code'],
            ],
            'token_endpoint_auth_method' => [
                'one_of' => ['private_key_jwt', 'self_signed_tls_client_auth',],
                'essential' => true,
            ],
            'token_endpoint_auth_signing_alg' => [
                'one_of' => ['PS256', 'ES256',],
            ],
            'subject_type' => [
                'value' => 'pairwise',
            ],
            'contacts' => [
                'add' => ['helpdesk@federation.example.org'],
            ],
        ],
    ];

    protected array $intermediateMetadataPolicySample = [
        'openid_relying_party' => [
            'grant_types' => [
                'subset_of' => ['authorization_code',],
            ],
            'token_endpoint_auth_method' => [
                'one_of' => ['self_signed_tls_client_auth'],
            ],
            'contacts' => [
                'add' => ['helpdesk@org.example.org'],
            ],
            'subject_type' => [
                'value' => 'pairwise',
            ],
        ],
    ];


    protected function setUp(): void
    {
        $this->helpers = new Helpers();
    }


    protected function sut(
        ?Helpers $helpers = null,
    ): MetadataPolicyResolver {
        $helpers ??= $this->helpers;

        return new MetadataPolicyResolver($helpers);
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(MetadataPolicyResolver::class, $this->sut());
    }


    public function testForHappyFlow(): void
    {
        $metadataPolicy = $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $this->trustAnchorMetadataPolicySample,
                $this->intermediateMetadataPolicySample,
            ],
        );

        $this->assertNotEmpty($metadataPolicy);
    }


    public function testReturnsEmptyArrayIfEntityTypeNotPresent(): void
    {
        $this->assertEmpty(
            $this->sut()->for(
                EntityTypesEnum::FederationEntity,
                [
                    $this->trustAnchorMetadataPolicySample,
                    $this->intermediateMetadataPolicySample,
                ],
            ),
        );
    }


    public function testThrowsInCaseOfDifferentValueOperatorValue(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('Different');

        $intermediateMetadataPolicy = $this->intermediateMetadataPolicySample;
        $intermediateMetadataPolicy['openid_relying_party']['subject_type']['value'] = 'different';

        $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $this->trustAnchorMetadataPolicySample,
                $intermediateMetadataPolicy,
            ],
        );
    }


    /**
     * OpenID Federation 1.0 section 6.1.3.1.7: the logical disjunction of the two values.
     */
    public function testKeepsWhatASuperiorMadeEssential(): void
    {
        $this->assertTrue(
            $this->trustAnchorMetadataPolicySample['openid_relying_party']['token_endpoint_auth_method']['essential'],
        );

        $intermediateMetadataPolicy = $this->intermediateMetadataPolicySample;
        $intermediateMetadataPolicy['openid_relying_party']['token_endpoint_auth_method']['essential'] = false;

        $metadataPolicy = $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $this->trustAnchorMetadataPolicySample,
                $intermediateMetadataPolicy,
            ],
        );

        $this->assertTrue($metadataPolicy['token_endpoint_auth_method']['essential']);
    }


    public function testSetsEssentialOperatorValueInCaseOfCurrentFalseValue(): void
    {
        $trustAnchorMetadataPolicy = $this->trustAnchorMetadataPolicySample;
        $trustAnchorMetadataPolicy['openid_relying_party']['token_endpoint_auth_method']['essential'] = false;

        $intermediateMetadataPolicy = $this->intermediateMetadataPolicySample;
        $intermediateMetadataPolicy['openid_relying_party']['token_endpoint_auth_method']['essential'] = true;

        $metadataPolicy = $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $trustAnchorMetadataPolicy,
                $intermediateMetadataPolicy,
            ],
        );

        $this->assertTrue($metadataPolicy['token_endpoint_auth_method']['essential']);
    }


    public function testThrowsForUnsupportedCriticalOperator(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('critical');

        $trustAnchorMetadataPolicy = $this->trustAnchorMetadataPolicySample;
        $trustAnchorMetadataPolicy['openid_relying_party']['some_parameter']['critical_operator'] = true;


        $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $trustAnchorMetadataPolicy,
            ],
            ['critical_operator'],
        );
    }


    /**
     * Section 3.1.3 has the statement, and the Trust Chain, be invalid, whichever policies there are.
     */
    public function testThrowsForUnsupportedCriticalOperatorNoPolicyUses(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('operator(s) encountered: ["regexp"]');

        $this->sut()->for(EntityTypesEnum::OpenIdRelyingParty, [], ['regexp', 'regexp']);
    }


    /**
     * Section 6.1.3.2: "Implementations MUST ignore additional operators that are not understood, unless the operator
     * name is included in the metadata_policy_crit".
     */
    /**
     * A resolver which knows an operator, but leaves an entity type with it to the resolver of the library.
     */
    public function testThrowsForACriticalOperatorItCanNotApply(): void
    {
        $sut = new class ($this->helpers) extends MetadataPolicyResolver {
            public function ensureSupportedCriticalOperators(array $criticalMetadataPolicyOperators): void
            {
            }
        };
        $policy = ['openid_provider' => ['issuer' => ['regexp' => '^https:', 'essential' => true]]];

        $this->assertSame(
            ['issuer' => ['essential' => true]],
            $sut->for(EntityTypesEnum::OpenIdProvider, [$policy], ['other']),
        );

        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('can not be applied encountered: ["regexp"]');

        $sut->for(EntityTypesEnum::OpenIdProvider, [$policy], ['other', 'regexp']);
    }


    public function testIgnoresAnOperatorItDoesNotKnowNextToOnesItDoes(): void
    {
        $metadataPolicy = $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                ['openid_relying_party' => [
                    'contacts' => ['subset_of' => ['a', 'b'], 'regexp' => '^a$'],
                    'client_uri' => ['regexp' => '^https:'],
                ]],
                ['openid_relying_party' => ['contacts' => ['regexp' => '^b$', 'add' => ['a']]]],
            ],
        );

        $this->assertEquals(['contacts' => ['subset_of' => ['a', 'b'], 'add' => ['a']]], $metadataPolicy);
    }


    /**
     * "1" and 1 are not the same JSON value.
     */
    public function testThrowsForAValueWhichIsOneOfTheListedInAnotherTypeOnly(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('is not one of');

        $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [['openid_relying_party' => ['default_max_age' => ['value' => '1', 'one_of' => [1, 2]]]]],
        );
    }


    /**
     * 3600 and 3600.0 are the same JSON number, and the members of a JSON object are in no order.
     */
    public function testTakesJsonValuesForTheSameHoweverTheyAreWritten(): void
    {
        $policies = json_decode(
            '[{"max_age": {"value": 3600, "one_of": [3600.0, 60]}, "x": {"subset_of": [{"a": 1, "b": 2}, 3]}},' .
            '{"max_age": {"value": 3600.0, "one_of": [3600]}, "x": {"subset_of": [{"b": 2, "a": 1}]}}]',
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $policy = $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            array_map(static fn(array $policy): array => ['openid_relying_party' => $policy], $policies),
        );

        $this->assertEquals(
            ['max_age' => ['value' => 3600, 'one_of' => [3600]], 'x' => ['subset_of' => [['a' => 1, 'b' => 2]]]],
            $policy,
        );
    }


    public function testMergesTheListsOfSuperiorAndSubordinate(): void
    {
        $this->assertSame(
            ['contacts' => ['add' => ['b', 'a'], 'superset_of' => ['b', 'a']]],
            $this->sut()->for(EntityTypesEnum::OpenIdRelyingParty, [
                ['openid_relying_party' => ['contacts' => ['add' => ['a'], 'superset_of' => ['a']]]],
                ['openid_relying_party' => ['contacts' => ['add' => ['b'], 'superset_of' => ['b', 'a']]]],
            ]),
        );
    }


    public function testChecksTheMergedPolicyOfAParameter(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('Operator add, value ["c"] is not subset of ["a","b"]');

        $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                ['openid_relying_party' => ['contacts' => ['subset_of' => ['a', 'b']], 'scope' => ['add' => ['a']]]],
                ['openid_relying_party' => ['scope' => ['add' => ['b']], 'contacts' => ['add' => ['c']]]],
            ],
        );
    }


    public function testThrowsForEmptyIntersectionForOneOf(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('intersection');

        $intermediateMetadataPolicy = $this->intermediateMetadataPolicySample;
        $intermediateMetadataPolicy['openid_relying_party']['token_endpoint_auth_method']['one_of'] = ['invalid'];

        $this->sut()->for(
            EntityTypesEnum::OpenIdRelyingParty,
            [
                $this->trustAnchorMetadataPolicySample,
                $intermediateMetadataPolicy,
            ],
        );
    }


    public function testCanEnsureFormat(): void
    {
        $this->assertSame(
            $this->intermediateMetadataPolicySample,
            $this->sut()->ensureFormat($this->intermediateMetadataPolicySample),
        );
    }


    public function testEnsureFormatThrowsOnNonStringForEntityTypeKey(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('entity type');

        $policy = ['a'];
        $this->sut()->ensureFormat($policy);
    }


    public function testEnsureFormatThrowsOnNonSArrayForEntityTypeValue(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('entity type');

        $policy = ['a' => 'b'];
        $this->sut()->ensureFormat($policy);
    }


    public function testEnsureFormatThrowsOnNonStringForParameterKey(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('parameter');

        $policy = ['a' => ['b']];
        $this->sut()->ensureFormat($policy);
    }


    public function testEnsureFormatThrowsOnNonStringForParameterValue(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('parameter');

        $policy = ['a' => ['b' => 'c']];
        $this->sut()->ensureFormat($policy);
    }


    public function testEnsureFormatThrowsOnNonStringForOperatorKey(): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('operator');

        $policy = ['a' => ['b' => ['c']]];
        $this->sut()->ensureFormat($policy);
    }
}
