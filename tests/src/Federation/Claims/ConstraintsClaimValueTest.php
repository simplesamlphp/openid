<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation\Claims;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Federation\Claims\ConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\Claims\NamingConstraintsClaimValue;

#[CoversClass(ConstraintsClaimValue::class)]
#[UsesClass(NamingConstraintsClaimValue::class)]
final class ConstraintsClaimValueTest extends TestCase
{
    public function testCanGetWhatItWasBuiltFrom(): void
    {
        $namingConstraints = new NamingConstraintsClaimValue(['.example.com']);
        $sut = new ConstraintsClaimValue(2, $namingConstraints, ['openid_provider']);

        $this->assertSame(2, $sut->getMaxPathLength());
        $this->assertSame($namingConstraints, $sut->getNamingConstraints());
        $this->assertSame(['openid_provider'], $sut->getAllowedEntityTypes());
        $this->assertSame(
            '{"max_path_length":2,"naming_constraints":{"permitted":[".example.com"]},' .
            '"allowed_entity_types":["openid_provider"]}',
            json_encode($sut),
        );
    }


    public function testSerializesOnlyWhatIsConstrained(): void
    {
        $this->assertSame('{}', json_encode(new ConstraintsClaimValue()));
        $this->assertSame(
            '{"max_path_length":0,"naming_constraints":{},"allowed_entity_types":[]}',
            json_encode(new ConstraintsClaimValue(0, new NamingConstraintsClaimValue(), [])),
        );
    }


    public function testAllowsEverythingItDoesNotConstrain(): void
    {
        $sut = new ConstraintsClaimValue();

        $this->assertTrue($sut->allowsPathLength(100));
        $this->assertTrue($sut->allowsEntityIdentifier('https://192.0.2.1/'));
        $this->assertTrue($sut->allowsEntityType(EntityTypesEnum::OpenIdProvider));
    }


    public function testConstrainsThePathLength(): void
    {
        $this->assertTrue((new ConstraintsClaimValue(1))->allowsPathLength(0));
        $this->assertTrue((new ConstraintsClaimValue(1))->allowsPathLength(1));
        $this->assertFalse((new ConstraintsClaimValue(1))->allowsPathLength(2));
        $this->assertTrue((new ConstraintsClaimValue(0))->allowsPathLength(0));
        $this->assertFalse((new ConstraintsClaimValue(0))->allowsPathLength(1));
    }


    public function testConstrainsEntityIdentifiers(): void
    {
        $sut = new ConstraintsClaimValue(namingConstraints: new NamingConstraintsClaimValue(['.example.com']));

        $this->assertTrue($sut->allowsEntityIdentifier('https://host.example.com/'));
        $this->assertFalse($sut->allowsEntityIdentifier('https://host.example.org/'));
    }


    public function testConstrainsEntityTypes(): void
    {
        $sut = new ConstraintsClaimValue(allowedEntityTypes: ['openid_provider']);

        $this->assertTrue($sut->allowsEntityType(EntityTypesEnum::OpenIdProvider));
        $this->assertFalse($sut->allowsEntityType(EntityTypesEnum::OpenIdRelyingParty));
        $this->assertTrue($sut->allowsEntityType(EntityTypesEnum::FederationEntity));
    }


    public function testComparesEntityTypesAsTheyAreWritten(): void
    {
        $sut = new ConstraintsClaimValue(allowedEntityTypes: ['1', 'openid_provider']);

        $this->assertTrue($sut->allowsEntityType('1'));
        $this->assertFalse($sut->allowsEntityType('01'));
        $this->assertFalse($sut->allowsEntityType('1.0'));
        $this->assertFalse($sut->allowsEntityType('0'));
        $this->assertFalse($sut->allowsEntityType('OpenID_Provider'));
    }


    public function testAnEmptyListOfEntityTypesAllowsOnlyTheFederationEntity(): void
    {
        $sut = new ConstraintsClaimValue(allowedEntityTypes: []);

        $this->assertFalse($sut->allowsEntityType(EntityTypesEnum::OpenIdProvider));
        $this->assertTrue($sut->allowsEntityType(EntityTypesEnum::FederationEntity));
    }


    public function testRefusesANegativePathLength(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('max_path_length');

        new ConstraintsClaimValue(-1);
    }


    public function testRefusesTheFederationEntityAsAnAllowedType(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('federation_entity');

        new ConstraintsClaimValue(allowedEntityTypes: ['openid_provider', 'federation_entity']);
    }
}
