<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation;
use SimpleSAML\OpenID\Federation\Claims\ConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\Claims\NamingConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jwk\JwkDecorator;

/**
 * The constraints of OpenID Federation 1.0 section 6.2, on Trust Chains of signed Entity Statements: a leaf, two
 * Intermediates and a Trust Anchor, as in the example of section 6.2.1.
 */
#[CoversNothing]
final class TrustChainConstraintsTest extends TestCase
{
    private const LEAF = 'https://leaf.example.com/';

    private const INTERMEDIATE_1 = 'https://i1.example.com/';

    private const INTERMEDIATE_2 = 'https://i2.example.org/';

    private const TRUST_ANCHOR = 'https://ta.example.net/';


    private static ?JwkDecorator $key = null;


    private function key(): JwkDecorator
    {
        if (!self::$key instanceof JwkDecorator) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$key = (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key($pem, null, ['kid' => 'key-1']);
        }

        return self::$key;
    }


    /**
     * One key signs for every Entity: who issued what is not what is tested here.
     *
     * @param array<non-empty-string,mixed> $claims
     */
    private function statement(string $issuer, string $subject, array $claims = []): string
    {
        return (new Federation())->entityStatementFactory()->fromData(
            $this->key(),
            SignatureAlgorithmEnum::RS256,
            [
                'iss' => $issuer,
                'sub' => $subject,
                'iat' => time(),
                'exp' => time() + 3600,
                'jwks' => ['keys' => [$this->key()->jwk()->toPublic()->all()]],
                ...$claims,
            ],
            ['kid' => 'key-1'],
        )->getToken();
    }


    /**
     * @param array<non-empty-string,mixed> $constraints Constraints by the Entity which sets them.
     * @param array<non-empty-string,array<non-empty-string,mixed>> $claims Other claims, in the same way.
     */
    private function chain(array $constraints, array $claims = []): TrustChain
    {
        foreach ($constraints as $entity => $value) {
            $claims[$entity]['constraints'] = $value;
        }

        return (new Federation())->trustChainFactory()->fromTokens(
            $this->statement(self::LEAF, self::LEAF, [
                'metadata' => [
                    'openid_relying_party' => ['client_name' => 'Leaf'],
                    'openid_provider' => ['issuer' => self::LEAF],
                    'federation_entity' => ['organization_name' => 'Leaf'],
                ],
                'authority_hints' => [self::INTERMEDIATE_1],
            ]),
            $this->statement(self::INTERMEDIATE_1, self::LEAF, [
                'metadata' => ['openid_relying_party' => ['client_name' => 'Leaf, says I1']],
                ...($claims['I1'] ?? []),
            ]),
            $this->statement(self::INTERMEDIATE_2, self::INTERMEDIATE_1, $claims['I2'] ?? []),
            $this->statement(self::TRUST_ANCHOR, self::INTERMEDIATE_2, $claims['TA'] ?? []),
            $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR),
        );
    }


    /**
     * @return \Iterator<string, array{array<non-empty-string,mixed>}>
     */
    public static function fulfilledProvider(): \Iterator
    {
        yield 'no constraints' => [[]];

        // Section 6.2.1: "the Trust Chain fulfills the constraints if, for instance"
        yield 'TA allows 2 Intermediates' => [['TA' => ['max_path_length' => 2]]];
        yield 'TA allows 3 Intermediates' => [['TA' => ['max_path_length' => 3]]];
        yield 'TA allows 2 and I2 allows 1' => [
            ['TA' => ['max_path_length' => 2], 'I2' => ['max_path_length' => 1]],
        ];
        yield 'I1 allows none' => [['I1' => ['max_path_length' => 0]]];

        yield 'TA permits every name below it, its own is not constrained' => [
            ['TA' => ['naming_constraints' => ['permitted' => ['.example.com', 'i2.example.org']]]],
        ];
        yield 'I2 permits the names below it, its own is not constrained' => [
            ['I2' => ['naming_constraints' => ['permitted' => ['.example.com'], 'excluded' => ['.example.org']]]],
        ];
        yield 'parameters which are not known' => [['TA' => ['something_else' => ['permitted' => []]]]];
        yield 'constraints as they are written from their value' => [
            ['TA' => new ConstraintsClaimValue(2, new NamingConstraintsClaimValue())],
        ];
        yield 'an empty object' => [['TA' => new \stdClass()]];
        yield 'a member name which is no PHP property' => [
            ['TA' => ['max_path_length' => 2, 'something_else' => ["\0name" => 1]]],
        ];
    }


    /**
     * @param array<non-empty-string,mixed> $constraints
     */
    #[DataProvider('fulfilledProvider')]
    public function testResolvesAChainWhichFulfillsTheConstraints(array $constraints): void
    {
        $this->assertSame(5, $this->chain($constraints)->getResolvedLength());
    }


    /**
     * @return \Iterator<string, array{array<non-empty-string,mixed>, string}>
     */
    public static function notFulfilledProvider(): \Iterator
    {
        // Section 6.2.1: "The Trust Chain does not fulfill the constraints if, for instance, the TA sets the
        // max_path_length to 1."
        yield 'TA allows 1 Intermediate' => [
            ['TA' => ['max_path_length' => 1]],
            '2 Intermediate Entities below "https://ta.example.net/", which allows at most 1',
        ];
        yield 'TA allows 1 Intermediate, next to a member name which is no PHP property' => [
            ['TA' => ['max_path_length' => 1, 'something_else' => ["\0name" => 1]]],
            'below "https://ta.example.net/", which allows at most 1',
        ];
        yield 'I2 allows none' => [
            ['I2' => ['max_path_length' => 0]],
            '1 Intermediate Entities below "https://i2.example.org/", which allows at most 0',
        ];
        yield 'I2 allows fewer than TA' => [
            ['TA' => ['max_path_length' => 5], 'I2' => ['max_path_length' => 0]],
            'below "https://i2.example.org/"',
        ];
        yield 'TA does not permit the name of its subject' => [
            ['TA' => ['naming_constraints' => ['permitted' => ['.example.com']]]],
            '"https://i2.example.org/" is not allowed by the naming constraints of "https://ta.example.net/"',
        ];
        yield 'TA excludes the name of the Entity below its subject' => [
            ['TA' => ['naming_constraints' => ['excluded' => ['i1.example.com']]]],
            '"https://i1.example.com/" is not allowed by the naming constraints of "https://ta.example.net/"',
        ];
        yield 'TA excludes the name of the leaf' => [
            ['TA' => ['naming_constraints' => ['excluded' => ['leaf.example.com']]]],
            '"https://leaf.example.com/" is not allowed by the naming constraints of "https://ta.example.net/"',
        ];
        yield 'I1 excludes the name of the leaf' => [
            ['I1' => ['naming_constraints' => ['excluded' => ['.example.com']]]],
            '"https://leaf.example.com/" is not allowed by the naming constraints of "https://i1.example.com/"',
        ];
        yield 'I2 permits what TA excludes' => [
            [
                'TA' => ['naming_constraints' => ['excluded' => ['leaf.example.com']]],
                'I2' => ['naming_constraints' => ['permitted' => ['.example.com']]],
            ],
            'by the naming constraints of "https://ta.example.net/"',
        ];
    }


    /**
     * @param array<non-empty-string,mixed> $constraints
     */
    #[DataProvider('notFulfilledProvider')]
    public function testRefusesAChainWhichDoesNotFulfillTheConstraints(array $constraints, string $message): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage($message);

        $this->chain($constraints);
    }


    /**
     * @return \Iterator<string, array{array<non-empty-string,mixed>, bool, bool}>
     */
    public static function entityTypesProvider(): \Iterator
    {
        yield 'no constraint' => [[], true, true];
        yield 'I1 allows both' => [
            ['I1' => ['allowed_entity_types' => ['openid_provider', 'openid_relying_party']]],
            true,
            true,
        ];
        yield 'I1 allows one' => [['I1' => ['allowed_entity_types' => ['openid_relying_party']]], true, false];
        yield 'TA allows one' => [['TA' => ['allowed_entity_types' => ['openid_relying_party']]], true, false];
        yield 'each allows another' => [
            [
                'TA' => ['allowed_entity_types' => ['openid_relying_party']],
                'I2' => ['allowed_entity_types' => ['openid_provider']],
            ],
            false,
            false,
        ];
        yield 'I2 allows only the Federation Entity' => [['I2' => ['allowed_entity_types' => []]], false, false];
    }


    /**
     * @param array<non-empty-string,mixed> $constraints
     */
    #[DataProvider('entityTypesProvider')]
    public function testRemovesTheMetadataOfAnEntityTypeWhichIsNotAllowed(
        array $constraints,
        bool $isRelyingParty,
        bool $isProvider,
    ): void {
        $chain = $this->chain($constraints);

        $this->assertSame(
            $isRelyingParty ? ['client_name' => 'Leaf, says I1'] : null,
            $chain->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty),
        );
        $this->assertSame(
            $isProvider ? ['issuer' => self::LEAF] : null,
            $chain->getResolvedMetadata(EntityTypesEnum::OpenIdProvider),
        );
        $this->assertSame(
            ['organization_name' => 'Leaf'],
            $chain->getResolvedMetadata(EntityTypesEnum::FederationEntity),
        );
    }


    /**
     * @return \Iterator<string, array{mixed, string}>
     */
    public static function invalidConstraintsProvider(): \Iterator
    {
        yield 'a path length as a string' => [['max_path_length' => '2'], 'max_path_length'];
        yield 'an empty array' => [[], 'constraints is not a JSON object'];
        yield 'naming constraints as an empty array' => [
            ['naming_constraints' => []],
            'naming_constraints is not a JSON object',
        ];
        yield 'entity types as an empty object' => [
            ['allowed_entity_types' => new \stdClass()],
            'allowed_entity_types',
        ];
        yield 'entity types as an object with a number for a name' => [
            ['allowed_entity_types' => (object)['0' => 'openid_provider']],
            'allowed_entity_types',
        ];
        yield 'the same, next to a member name which is no PHP property' => [
            ['allowed_entity_types' => (object)['0' => 'openid_provider'], 'something_else' => ["\0name" => 1]],
            'allowed_entity_types',
        ];
    }


    #[DataProvider('invalidConstraintsProvider')]
    public function testRefusesAStatementWithInvalidConstraints(mixed $constraints, string $message): void
    {
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage($message);

        $this->chain(['TA' => $constraints]);
    }


    public function testAPolicyErrorCountsAlsoForAnEntityTypeWhichIsNotAllowed(): void
    {
        $policy = static fn(string $name): array => [
            'metadata_policy' => ['openid_provider' => ['issuer' => ['value' => $name]]],
        ];
        $chain = $this->chain(
            ['TA' => ['allowed_entity_types' => ['openid_relying_party']]],
            ['I2' => $policy('https://a.example.com/'), 'TA' => $policy('https://b.example.com/')],
        );

        // Section 6.1.4: "If a policy error [...] is encountered during the metadata policy resolution or its
        // application, the Trust Chain MUST be considered invalid." So there is no metadata for any type.
        foreach ([EntityTypesEnum::OpenIdRelyingParty, EntityTypesEnum::OpenIdProvider] as $entityType) {
            try {
                $chain->getResolvedMetadata($entityType);
                $this->fail('There is metadata in an invalid Trust Chain: ' . $entityType->value);
            } catch (MetadataPolicyException $metadataPolicyException) {
                $this->assertStringContainsString('Different operator values', $metadataPolicyException->getMessage());
            }
        }
    }


    public function testAPolicyErrorCountsAlsoForAnEntityTypeWhichIsNotKnown(): void
    {
        $policy = static fn(string $name): array => [
            'metadata_policy' => ['x_wallet' => ['name' => ['value' => $name]]],
        ];
        $chain = $this->chain([], ['I2' => $policy('a'), 'TA' => $policy('b')]);

        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('Different operator values');

        $chain->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty);
    }


    public function testAPolicyTheMetadataOfOneEntityTypeDoesNotMeetCountsForTheOthers(): void
    {
        $policy = ['openid_provider' => ['issuer' => ['one_of' => ['https://a.example.com/']]]];
        $chain = $this->chain([], ['TA' => ['metadata_policy' => $policy]]);

        $this->expectException(MetadataPolicyException::class);
        $this->expectExceptionMessage('is not one of');

        $chain->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty);
    }


    public function testRefusesConstraintsInAnEntityConfiguration(): void
    {
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Constraints claim encountered in configuration statement');

        $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR, ['constraints' => ['max_path_length' => 1]]);
    }
}
