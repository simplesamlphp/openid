<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\MetadataPolicyOperatorsEnum;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Federation\MetadataPolicyApplicator;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\JsonValue;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(MetadataPolicyApplicator::class)]
#[UsesClass(MetadataPolicyOperatorsEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Arr::class)]
#[UsesClass(ValueFormatter::class)]
#[UsesClass(JsonValue::class)]
final class MetadataPolicyApplicatorTest extends TestCase
{
    protected Helpers $helpers;

    protected array $metadataPolicySample = [
        'grant_types' => [
            'default' => [
                0 => 'authorization_code',
            ],
            'superset_of' => [
                0 => 'authorization_code',
            ],
            'subset_of' => [
                0 => 'authorization_code',
            ],
        ],
        'token_endpoint_auth_method' => [
            'one_of' => [
                0 => 'self_signed_tls_client_auth',
            ],
            'essential' => true,
        ],
        'token_endpoint_auth_signing_alg' => [
            'one_of' => [
                0 => 'PS256',
                1 => 'ES256',
            ],
        ],
        'subject_type' => [
            'value' => 'pairwise',
        ],
        'contacts' => [
            'add' => [
                0 => 'helpdesk@federation.example.org',
                1 => 'helpdesk@org.example.org',
            ],
        ],
    ];

    protected array $metadataSample = [
        'redirect_uris' => [
            0 => 'https://rp.example.org/callback',
        ],
        'response_types' => [
            0 => 'code',
        ],
        'token_endpoint_auth_method' => 'self_signed_tls_client_auth',
        'sector_identifier_uri' => 'https://org.example.org/sector-ids.json',
        'policy_uri' => 'https://org.example.org/policy.html',
        'contacts' => [
            0 => 'rp_admins@rp.example.org',
        ],
    ];


    protected function setUp(): void
    {
        $this->helpers = new Helpers();
    }


    protected function sut(
        ?Helpers $helpers = null,
    ): MetadataPolicyApplicator {
        $helpers ??= $this->helpers;

        return new MetadataPolicyApplicator($helpers);
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(MetadataPolicyApplicator::class, $this->sut());
    }


    public function testCanApplyBasicMetadataPolicy(): void
    {
        $expectedResolvedMetadata = [
            'redirect_uris' => [
                0 => 'https://rp.example.org/callback',
            ],
            'response_types' => [
                0 => 'code',
            ],
            'token_endpoint_auth_method' => 'self_signed_tls_client_auth',
            'sector_identifier_uri' => 'https://org.example.org/sector-ids.json',
            'policy_uri' => 'https://org.example.org/policy.html',
            'contacts' => [
                0 => 'rp_admins@rp.example.org',
                1 => 'helpdesk@federation.example.org',
                2 => 'helpdesk@org.example.org',
            ],
            'grant_types' => [
                0 => 'authorization_code',
            ],
            'subject_type' => 'pairwise',
        ];

        $resolvedMetadata = $this->sut()->for(
            $this->metadataPolicySample,
            $this->metadataSample,
        );

        $this->assertSame($expectedResolvedMetadata, $resolvedMetadata);
    }


    public function testCanHandleScopeClaims(): void
    {
        $metadataPolicy = [
            'scope' => [
                'superset_of' => [
                    0 => 'openid',
                ],
                'add' => [
                    0 => 'email',
                ],
            ],
        ];

        $metadata = [
            'scope' => 'openid profile',
        ];

        $this->assertSame(
            ['scope' => 'openid profile email'],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanUnsetMetadataValue(): void
    {
        $metadataPolicy = [
            'scope' => [
                'value' => null,
            ],
        ];

        $metadata = [
            'scope' => 'openid profile',
        ];

        $this->assertSame(
            [],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    /**
     * The entity writes the list, and a superior only the policy. So the time this takes must not grow with the square
     * of the length: it took minutes for as many values as fit in an Entity Configuration.
     */
    public function testAppliesAPolicyToALongListInLinearTime(): void
    {
        $contacts = array_map(static fn(int $number): string => 'contact ' . $number, range(1, 20000));
        $operations = ['add' => ['another'], 'subset_of' => [...$contacts, 'another'], 'superset_of' => $contacts];

        $startedAt = hrtime(true);
        $metadata = $this->sut()->for(['contacts' => $operations], ['contacts' => $contacts]);
        $seconds = (hrtime(true) - $startedAt) / 1e9;

        $this->assertSame(['contacts' => [...$contacts, 'another']], $metadata);
        $this->assertLessThan(5, $seconds);
    }


    public function testAddDoesNotBringBackWhatValueRemoves(): void
    {
        foreach (['scope' => 'openid profile', 'contacts' => ['a@example.org']] as $name => $value) {
            $this->assertSame([], $this->sut()->for([$name => ['value' => null, 'add' => []]], [$name => $value]));
        }
    }


    public function testCanAddNonExistingMetadataValue(): void
    {
        $metadataPolicy = [
            'scope' => [
                'add' => 'openid',
            ],
        ];

        $metadata = [];

        $this->assertSame(
            ['scope' => 'openid'],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    /**
     * OpenID Federation 1.0 section 6.1.3.1.8: the operators process "scope" as an array of strings, and the resulting
     * metadata parameter is a space-separated string.
     *
     * @param array<string,mixed> $operations
     * @param array<string,mixed> $metadata
     */
    #[DataProvider('scopeProvider')]
    public function testScopeStaysAString(array $operations, array $metadata, string $expected): void
    {
        $this->assertSame(['scope' => $expected], $this->sut()->for(['scope' => $operations], $metadata));
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, array<string,mixed>, string}>
     */
    public static function scopeProvider(): \Iterator
    {
        yield 'value' => [['value' => ['openid', 'email']], [], 'openid email'];
        yield 'add, no scope' => [['add' => ['openid', 'email']], [], 'openid email'];
        yield 'add, an empty scope' => [['add' => ['openid', 'email']], ['scope' => ''], 'openid email'];
        yield 'add, spaces' => [['add' => ['email']], ['scope' => ' openid  profile '], 'openid profile email'];
        yield 'default, no scope' => [['default' => ['openid', 'email']], [], 'openid email'];
        yield 'default, a string' => [['default' => 'openid email'], [], 'openid email'];
        yield 'default, a scope' => [['default' => ['openid', 'email']], ['scope' => 'profile'], 'profile'];
        yield 'default and subset_of' => [
            ['default' => ['openid', 'email'], 'subset_of' => ['openid', 'profile']],
            [],
            'openid',
        ];
        yield 'add, subset_of and essential' => [
            ['add' => ['openid'], 'subset_of' => ['openid', 'profile'], 'essential' => true],
            [],
            'openid',
        ];
    }


    /**
     * @param array<string,mixed> $operations
     */
    #[DataProvider('unusableScopeProvider')]
    public function testRefusesAScopeWhichCanNotBeAString(array $operations): void
    {
        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('Metadata parameter scope can not have the value');

        $this->sut()->for(['scope' => $operations], []);
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>}>
     */
    public static function unusableScopeProvider(): \Iterator
    {
        yield 'an empty one' => [['add' => ['openid', '', 'email']]];
        yield 'a number' => [['default' => ['openid', 123]]];
        yield 'one with a tab' => [['add' => ['openid', "email\tprofile"]]];
        yield 'an object' => [['default' => ['first' => 'openid']]];
        yield 'a number, not in an array' => [['default' => 42]];
        yield 'a string with an empty one' => [['value' => 'openid  email']];
        yield 'two in one' => [['value' => ['openid email']]];
    }


    public function testAScopeIsReturnedAsItIsChecked(): void
    {
        $this->assertSame(
            ['scope' => 'openid email'],
            $this->sut()->for(
                ['scope' => ['one_of' => [['openid', 'email']]]],
                ['scope' => ' openid   email '],
            ),
        );
    }


    public function testAScopeOfWhichNothingIsLeftStaysEmpty(): void
    {
        $this->assertSame(
            ['scope' => ''],
            $this->sut()->for(['scope' => ['subset_of' => ['openid']]], ['scope' => 'offline_access']),
        );
    }


    public function testANumberIsOneOfTheListedHoweverItIsWritten(): void
    {
        $this->assertSame(
            ['default_max_age' => 3600],
            $this->sut()->for(['default_max_age' => ['one_of' => [60.0, 3600.0]]], ['default_max_age' => 3600]),
        );
    }


    public function testHasEmptyParameterOnNonExistingParameterForSubsetOf(): void
    {
        $metadataPolicy = [
            'scope' => [
                'subset_of' => ['openid'],
            ],
        ];
        $metadata = [];

        $this->assertSame(
            [],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testHasEmptyParameterOnNonExistingParameterForSupersetOf(): void
    {
        $metadataPolicy = [
            'scope' => [
                'superset_of' => ['openid'],
            ],
        ];
        $metadata = [];

        $this->assertSame(
            [],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testHasEmptyParameterOnNonEssentialParameter(): void
    {
        $metadataPolicy = [
            'scope' => [
                'essential' => false,
            ],
        ];
        $metadata = [];

        $this->assertSame(
            [],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleValueRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'value' => '1',
            ],
        ];
        $metadata = [
            'something' => '2',
        ];

        $this->assertSame(
            ['something' => '1'],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleAddRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'add' => ['2'],
            ],
        ];
        $metadata = [
            'something' => ['1'],
        ];

        $this->assertSame(
            ['something' => ['1', '2']],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleDefaultRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'default' => '1',
            ],
        ];
        $metadata = [];

        $this->assertSame(
            ['something' => '1'],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleOneOfRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'one_of' => ['1', '2'],
            ],
        ];
        $metadata = [
            'something' => '1',
        ];

        $this->assertSame(
            ['something' => '1'],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleOneOfBreakRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'one_of' => ['1'],
            ],
        ];
        $metadata = [
            'something' => '2',
        ];

        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('one of');

        $this->sut()->for($metadataPolicy, $metadata);
    }


    public function testCanHandleSubsetOfRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'subset_of' => ['1', '2'],
            ],
        ];
        $metadata = [
            'something' => ['1'],
        ];

        $this->assertSame(
            ['something' => ['1']],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleSubsetOfBreakRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'subset_of' => ['1'],
            ],
        ];
        $metadata = [
            'something' => ['1', '2'],
        ];

        $this->assertSame(
            ['something' => ['1']],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleSupersetOfRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'superset_of' => ['1'],
            ],
        ];
        $metadata = [
            'something' => ['1', '2'],
        ];

        $this->assertSame(
            ['something' => ['1', '2']],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleSupersetOfBreakRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'superset_of' => ['1', '2'],
            ],
        ];
        $metadata = [
            'something' => ['1'],
        ];

        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('superset of');

        $this->sut()->for($metadataPolicy, $metadata);
    }


    public function testCanHandleEssentialRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'essential' => true,
            ],
        ];
        $metadata = [
            'something' => ['1', '2'],
        ];

        $this->assertSame(
            ['something' => ['1', '2']],
            $this->sut()->for($metadataPolicy, $metadata),
        );
    }


    public function testCanHandleEssentialBreakRule(): void
    {
        $metadataPolicy = [
            'something' => [
                'essential' => true,
            ],
        ];
        $metadata = [];


        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('essential');

        $this->sut()->for($metadataPolicy, $metadata);
    }
}
