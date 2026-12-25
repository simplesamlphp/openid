<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\SdJwt;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\SdJwtDisclosureType;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\SdJwt\Disclosure;

#[CoversClass(Disclosure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Base64Url::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Json::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Type::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(Helpers\Hash::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(HashAlgorithmsEnum::class)]
final class DisclosureTest extends TestCase
{
    protected Helpers $helpers;

    protected string $salt;

    protected string $value;

    protected string $name;

    protected array $path;

    protected HashAlgorithmsEnum $selectiveDisclosureAlgorithm;


    protected function setUp(): void
    {
        $this->helpers = new Helpers();
        $this->salt = 'salt';
        $this->value = 'value';
        $this->name = 'name';
        $this->path = ['path'];
        $this->selectiveDisclosureAlgorithm = HashAlgorithmsEnum::SHA_256;
    }


    protected function sut(
        ?Helpers $helpers = null,
        ?string $salt = null,
        mixed $value = null,
        false|null|string $name = null,
        ?array $path = null,
        ?HashAlgorithmsEnum $selectiveDisclosureAlgorithm = null,
    ): Disclosure {
        $helpers ??= $this->helpers;
        $salt ??= $this->salt;
        $value ??= $this->value;
        $name = $name === false ? null : $name ?? $this->name;
        $path ??= $this->path;
        $selectiveDisclosureAlgorithm ??= $this->selectiveDisclosureAlgorithm;

        return new Disclosure(
            $helpers,
            $salt,
            $value,
            $name,
            $path,
            $selectiveDisclosureAlgorithm,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(Disclosure::class, $this->sut());
    }


    public function testThrowsForInvalidName(): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('forbidden name');

        $this->sut(
            name: ClaimsEnum::_Sd->value,
        );
    }


    public function testThrowsForEmptyNameAndPath(): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('name and path');

        $this->sut(
            name: false,
            path: [],
        );
    }


    public function testCanGetCommonProperties(): void
    {
        $sut = $this->sut();

        $this->assertSame($this->salt, $sut->getSalt());
        $this->assertSame($this->value, $sut->getValue());
        $this->assertSame($this->name, $sut->getName());
        $this->assertSame($this->path, $sut->getPath());
    }


    public function testHasProperSerialization(): void
    {
        $this->assertSame(
            [$this->salt, $this->name, $this->value],
            $this->sut()->jsonSerialize(),
        );

        $this->assertSame(
            [$this->salt, $this->value],
            $this->sut(name: false)->jsonSerialize(),
        );
    }


    public function testHasProperType(): void
    {
        $this->assertSame(
            SdJwtDisclosureType::ObjectProperty,
            $this->sut()->getType(),
        );

        $this->assertSame(
            SdJwtDisclosureType::ArrayElement,
            $this->sut(name: false)->getType(),
        );
    }


    public function testCanGetEncoded(): void
    {
        $this->assertNotEmpty($this->sut()->getEncoded());
    }


    public function testCanGetDigest(): void
    {
        $this->assertNotEmpty($this->sut()->getDigest());
    }


    public function testCanGetDigestRepresentation(): void
    {
        $this->assertNotEmpty($this->sut(
            name: false,
        )->getDigestRepresentation());

        $this->assertNotEmpty($this->sut()->getDigestRepresentation());
    }


    public function testComputesTheDigestWithTheAlgorithmAskedFor(): void
    {
        $sut = $this->sut();
        $digestWith = static fn(string $algorithm): string => rtrim(
            strtr(base64_encode(hash($algorithm, $sut->getEncoded(), true)), '+/', '-_'),
            '=',
        );

        $this->assertSame($digestWith('sha256'), $sut->getDigest());
        $this->assertSame($digestWith('sha512'), $sut->getDigest(HashAlgorithmsEnum::SHA_512));
        $this->assertSame($digestWith('sha512'), $sut->getDigestRepresentation(HashAlgorithmsEnum::SHA_512));
        $this->assertSame(
            ['...' => $digestWith('sha384')],
            $this->sutWithoutName($sut->getEncoded())->getDigestRepresentation(HashAlgorithmsEnum::SHA_384),
        );
        // The one it was built with is still the default.
        $this->assertSame($digestWith('sha256'), $sut->getDigest());
    }


    /**
     * A disclosure of an array element, whose digest is made to be that of the given encoding.
     */
    protected function sutWithoutName(string $encoded): Disclosure
    {
        return new class ($this->helpers, $this->salt, $this->value, $encoded) extends Disclosure {
            public function __construct(Helpers $helpers, string $salt, mixed $value, string $encoded)
            {
                parent::__construct($helpers, $salt, $value, null, ['path']);
                $this->encoded = $encoded;
            }
        };
    }


    public function testKeepsTheEncodingItWasReceivedIn(): void
    {
        $encoded = rtrim(strtr(base64_encode('[ "salt" , "name" , "v\u0061lue" ]'), '+/', '-_'), '=');

        $sut = new Disclosure($this->helpers, 'salt', 'value', 'name', encoded: $encoded);

        $this->assertSame($encoded, $sut->getEncoded());
        $this->assertNotSame($this->sut()->getEncoded(), $sut->getEncoded());
        $this->assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $encoded, true)), '+/', '-_'), '='),
            $sut->getDigest(),
        );
    }


    /**
     * A float without a fraction, and an object as a \stdClass, are encoded as something else than they are here.
     */
    #[DataProvider('valuesWithAnEncoding')]
    public function testTakesTheEncodingOfItsValue(mixed $value, string $json): void
    {
        $encoded = $this->helpers->base64Url()->encode('["salt", "name", ' . $json . ']');

        $sut = new Disclosure($this->helpers, 'salt', $value, 'name', encoded: $encoded);

        $this->assertSame($value, $sut->getValue());
        $this->assertSame($encoded, $sut->getEncoded());
    }


    public static function valuesWithAnEncoding(): \Iterator
    {
        yield 'an object as an array' => [['key' => 'value'], '{"key":"value"}'];
        yield 'an object with a name like an index, as an array' => [['value'], '{"0":"value"}'];
        yield 'an object' => [(object)['0' => 'value'], '{"0":"value"}'];
        yield 'an empty object' => [new \stdClass(), '{}'];
        yield 'an object with its members in another order' => [
            (object)['a' => [1, (object)['c' => null]], 'b' => 2],
            '{"b":2,"a":[1,{"c":null}]}',
        ];
        yield 'a number written as a float' => [1.0, '1.0'];
        yield 'the same written as an integer' => [1.0, '1'];
        yield 'an object with a number written as a float' => [(object)['a' => [1.0, 2.5]], '{"a":[1.0,2.50]}'];
    }


    public function testRefusesAnEncodingForAValueWhichHasNone(): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('another salt, name or value');

        new Disclosure(
            $this->helpers,
            'salt',
            "\xff",
            'name',
            encoded: $this->helpers->base64Url()->encode('["salt","name","value"]'),
        );
    }


    #[DataProvider('encodingsOfAnotherValue')]
    public function testRefusesTheEncodingOfAnotherValue(mixed $value, string $json): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('another salt, name or value');

        new Disclosure(
            $this->helpers,
            'salt',
            $value,
            'name',
            encoded: $this->helpers->base64Url()->encode('["salt", "name", ' . $json . ']'),
        );
    }


    public static function encodingsOfAnotherValue(): \Iterator
    {
        yield 'an array for an object' => [(object)['0' => 'value'], '["value"]'];
        yield 'an empty array for an empty object' => [new \stdClass(), '[]'];
        yield 'an object for a string' => [(object)['a' => 'b'], '"b"'];
        yield 'a member more' => [(object)['a' => 'b'], '{"a":"b","c":"d"}'];
        yield 'a member less' => [(object)['a' => 'b', 'c' => 'd'], '{"a":"b"}'];
        yield 'another member' => [(object)['a' => null], '{"b":null}'];
        yield 'another value in it' => [(object)['a' => ['b']], '{"a":["c"]}'];
        yield 'the elements in another order' => [(object)['a' => ['b', 'c']], '{"a":["c","b"]}'];
        yield 'a string for a number' => [(object)['a' => 1], '{"a":"1"}'];
        yield 'another number' => [(object)['a' => 1.0], '{"a":1.5}'];
        yield 'a name which only looks the same as an object' => [["\u{FFFD}\0a" => 1], '{"\u0000a":1}'];
        yield 'two names which are one as an object' => [["\u{FFFD}\0a" => 2], '{"\u0000a":1,"\ufffd\u0000a":2}'];
    }


    #[DataProvider('encodingsOfAnotherDisclosure')]
    public function testRefusesAnEncodingOfAnotherDisclosure(string $json): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage('another salt, name or value');

        new Disclosure($this->helpers, 'salt', 'value', 'name', encoded: $this->helpers->base64Url()->encode($json));
    }


    public static function encodingsOfAnotherDisclosure(): \Iterator
    {
        yield 'salt' => ['["pepper","name","value"]'];
        yield 'name' => ['["salt","iss","value"]'];
        yield 'value' => ['["salt","name","other"]'];
        yield 'no name' => ['["salt","value"]'];
    }


    #[DataProvider('encodingsOfNoDisclosure')]
    public function testRefusesAnEncodingWhichIsNone(string $encoded, string $message): void
    {
        $this->expectException(SdJwtException::class);
        $this->expectExceptionMessage($message);

        new Disclosure($this->helpers, 'salt', 'value', 'name', encoded: $encoded);
    }


    public static function encodingsOfNoDisclosure(): \Iterator
    {
        yield 'nothing' => ['', 'not base64url encoded'];
        yield 'another alphabet' => ['WyJz+/', 'not base64url encoded'];
        yield 'not JSON' => ['WyJz', 'Unable to decode'];
        // {"0":"salt","1":"name","2":"value"}
        yield 'an object' => ['eyIwIjoic2FsdCIsIjEiOiJuYW1lIiwiMiI6InZhbHVlIn0', 'not a JSON array'];
    }
}
