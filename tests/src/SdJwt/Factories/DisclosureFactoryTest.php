<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\SdJwt\Factories;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\SdJwtDisclosureType;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory;

#[\PHPUnit\Framework\Attributes\CoversClass(DisclosureFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\SimpleSAML\OpenID\SdJwt\Disclosure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Base64Url::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Json::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Hash::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Type::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(HashAlgorithmsEnum::class)]
final class DisclosureFactoryTest extends TestCase
{
    protected MockObject $helpersMock;


    protected function setUp(): void
    {
        $this->helpersMock = $this->createMock(Helpers::class);
        $this->helpersMock->method('random')->willReturn($this->createStub(Helpers\Random::class));
    }


    protected function sut(): DisclosureFactory
    {
        return new DisclosureFactory($this->helpersMock);
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(DisclosureFactory::class, $this->sut());
    }


    public function testCanBuild(): void
    {
        $this->assertInstanceOf(
            \SimpleSAML\OpenID\SdJwt\Disclosure::class,
            $this->sut()->build('value', 'name'),
        );
    }


    public function testCanBuildDecoy(): void
    {
        $this->assertInstanceOf(
            \SimpleSAML\OpenID\SdJwt\Disclosure::class,
            $this->sut()->buildDecoy(SdJwtDisclosureType::ArrayElement, []),
        );
    }


    public function testCanBuildAnObjectPropertyFromItsEncodedForm(): void
    {
        // The example of RFC 9901, section 4.2.3, whose JSON has a space after each comma.
        $encoded = 'WyJfMjZiYzRMVC1hYzZxMktJNmNCVzVlcyIsICJmYW1pbHlfbmFtZSIsICJNw7ZiaXVzIl0';

        $disclosure = (new DisclosureFactory(new Helpers()))->fromEncoded($encoded);

        $this->assertSame('_26bc4LT-ac6q2KI6cBW5es', $disclosure->getSalt());
        $this->assertSame('family_name', $disclosure->getName());
        $this->assertSame('Möbius', $disclosure->getValue());
        $this->assertSame([], $disclosure->getPath());
        $this->assertSame($encoded, $disclosure->getEncoded());
        $this->assertSame('X9yH0Ajrdm1Oij4tWso9UzzKJvPoDxwmuEcO3XAdRC0', $disclosure->getDigest());
    }


    public function testCanBuildAnArrayElementFromItsEncodedForm(): void
    {
        $helpers = new Helpers();
        $encoded = $helpers->base64Url()->encode('["salt", {"a": 1}]');
        $factory = new DisclosureFactory($helpers);

        $disclosure = $factory->fromEncoded($encoded);

        $this->assertNull($disclosure->getName());
        $this->assertSame(['a' => 1], $disclosure->getValue());
        $this->assertSame(SdJwtDisclosureType::ArrayElement, $disclosure->getType());
        $this->assertSame($encoded, $disclosure->getEncoded());

        $disclosure = $factory->fromEncoded($encoded, ['roles'], HashAlgorithmsEnum::SHA_512);

        $this->assertSame(['roles'], $disclosure->getPath());
        $this->assertSame($disclosure->getDigest(HashAlgorithmsEnum::SHA_512), $disclosure->getDigest());
    }


    #[DataProvider('encodedFormsOfNoDisclosure')]
    public function testRefusesAnEncodedFormOfNoDisclosure(string $encoded): void
    {
        $this->expectException(SdJwtException::class);

        (new DisclosureFactory(new Helpers()))->fromEncoded($encoded);
    }


    public static function encodedFormsOfNoDisclosure(): \Iterator
    {
        $encode = static fn(string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        yield 'nothing' => [''];
        yield 'white space, which PHP skips' => [$encode('["salt","name","value"]') . "\n"];
        yield 'padding' => [base64_encode('["salt","name",1]')];
        yield 'one character too many' => [$encode('["s",123]') . 'X'];
        yield 'not JSON' => [$encode('["salt",')];
        yield 'a string' => [$encode('"salt"')];
        yield 'an object with the names of a list' => [$encode('{"0":"salt","1":"name","2":"value"}')];
        yield 'an empty array' => [$encode('[]')];
        yield 'a salt alone' => [$encode('["salt"]')];
        yield 'four elements' => [$encode('["salt","name","value","more"]')];
        yield 'a salt which is a number' => [$encode('[1,"name","value"]')];
        yield 'a name which is a number' => [$encode('["salt",1,"value"]')];
        yield 'a name which is null' => [$encode('["salt",null,"value"]')];
        yield 'a forbidden name' => [$encode('["salt","_sd","value"]')];
    }
}
