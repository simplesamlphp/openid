<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation\Claims;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Federation\Claims\NamingConstraintsClaimValue;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(NamingConstraintsClaimValue::class)]
#[UsesClass(ValueFormatter::class)]
final class NamingConstraintsClaimValueTest extends TestCase
{
    public function testCanGetWhatItWasBuiltFrom(): void
    {
        $sut = new NamingConstraintsClaimValue(['.example.com', 'example.org'], ['east.example.com']);

        $this->assertSame(['.example.com', 'example.org'], $sut->getPermitted());
        $this->assertSame(['east.example.com'], $sut->getExcluded());
        $this->assertSame(
            '{"permitted":[".example.com","example.org"],"excluded":["east.example.com"]}',
            json_encode($sut),
        );
    }


    public function testTellsNoPermittedMemberFromAnEmptyOne(): void
    {
        $this->assertNull((new NamingConstraintsClaimValue())->getPermitted());
        $this->assertSame('{}', json_encode(new NamingConstraintsClaimValue()));
        $this->assertSame([], (new NamingConstraintsClaimValue([]))->getPermitted());
        $this->assertSame('{"permitted":[]}', json_encode(new NamingConstraintsClaimValue([])));
    }


    /**
     * @return \Iterator<string, array{?list<string>, list<string>, string}>
     */
    public static function satisfiedProvider(): \Iterator
    {
        yield 'no constraint' => [null, [], 'https://example.com/'];
        yield 'one label below a permitted domain' => [['.example.com'], [], 'https://host.example.com'];
        yield 'two labels below a permitted domain' => [['.example.com'], [], 'https://my.host.example.com/'];
        yield 'a permitted host' => [['host.example.com'], [], 'https://host.example.com/path'];
        yield 'the second of the permitted names' => [['.example.org', '.example.com'], [], 'https://a.example.com'];
        yield 'a host in another case' => [['.Example.com'], [], 'https://HOST.EXAMPLE.COM/'];
        yield 'a host with a port' => [['host.example.com'], [], 'https://host.example.com:8443/path'];
        yield 'a host with an empty port' => [['host.example.com'], [], 'https://host.example.com:/path'];
        yield 'a host with a dot at its end' => [['.example.com'], [], 'https://host.example.com./'];
        yield 'a constraint with a dot at its end' => [['.example.com.'], [], 'https://host.example.com/'];
        yield 'permitted, and next to an excluded host' => [
            ['.example.com'],
            ['east.example.com'],
            'https://west.example.com/',
        ];
        yield 'below an excluded host, which is not a domain' => [
            ['.example.com'],
            ['east.example.com'],
            'https://a.east.example.com/',
        ];
        yield 'the name of an excluded domain itself' => [null, ['.example.com'], 'https://example.com/'];
        yield 'a permitted name in the path only matters as a path' => [
            null,
            ['.example.com'],
            'https://example.org/a.example.com',
        ];
        yield 'below a top-level domain' => [['.org'], ['.com'], 'https://example.org/'];
        yield 'an internationalized name in its ASCII form' => [
            ['.xn--bcher-kva.example'],
            [],
            'https://a.xn--bcher-kva.example/',
        ];
        yield 'a label of 63 characters' => [['.example.com'], [], 'https://' . str_repeat('a', 63) . '.example.com/'];
        yield 'a name which only starts like an address' => [['.example.com'], [], 'https://10.example.com'];
        yield 'the http scheme' => [['.example.com'], [], 'http://host.example.com/'];
    }


    /**
     * @param ?list<string> $permitted
     * @param list<string> $excluded
     */
    #[DataProvider('satisfiedProvider')]
    public function testIsSatisfiedBy(?array $permitted, array $excluded, string $entityIdentifier): void
    {
        $this->assertTrue((new NamingConstraintsClaimValue($permitted, $excluded))->isSatisfiedBy($entityIdentifier));
    }


    /**
     * @return \Iterator<string, array{?list<string>, list<string>, string}>
     */
    public static function notSatisfiedProvider(): \Iterator
    {
        yield 'the name of a permitted domain itself' => [['.example.com'], [], 'https://example.com/'];
        yield 'below a permitted host' => [['host.example.com'], [], 'https://a.host.example.com/'];
        yield 'a name which only ends in the letters of a permitted one' => [
            ['.example.com'],
            [],
            'https://notexample.com/',
        ];
        yield 'a permitted name with something after it' => [
            ['host.example.com'],
            [],
            'https://host.example.com.evil.org/',
        ];
        yield 'nothing is permitted' => [[], [], 'https://host.example.com/'];
        yield 'excluded and permitted' => [
            ['.example.com'],
            ['east.example.com'],
            'https://east.example.com/',
        ];
        yield 'excluded, in another case' => [null, ['east.example.com'], 'https://EAST.example.com/'];
        yield 'excluded, with a dot at its end' => [null, ['east.example.com'], 'https://east.example.com./'];
        yield 'excluded, with a port' => [null, ['east.example.com'], 'https://east.example.com:8443/'];
        yield 'excluded, with an empty port' => [null, ['east.example.com'], 'https://east.example.com:'];
        yield 'below an excluded domain' => [null, ['.example.com'], 'https://a.b.example.com/'];

        // What is not a domain name can not be compared with one, and must not get past an exclusion for it.
        yield 'an IPv4 address' => [null, ['.example.com'], 'https://192.0.2.1/'];
        yield 'an IPv4 address as one number' => [null, ['.example.com'], 'https://3221225985/'];
        yield 'an IPv4 address in hexadecimal' => [null, ['.example.com'], 'https://0xc0.0x00.0x02.0x01/'];
        yield 'an IPv6 address' => [null, ['.example.com'], 'https://[2001:db8::1]/'];
        yield 'a host of a single label, which a resolver may complete' => [
            null,
            ['.example.com'],
            'https://east/',
        ];
        yield 'a host of a single label with a dot at its end' => [null, ['.example.com'], 'https://east./'];
        yield 'a label with an underscore' => [null, ['.example.com'], 'https://my_host.example.org/'];
        yield 'a label which starts with a hyphen' => [null, ['.example.com'], 'https://-a.example.org/'];
        yield 'a label which ends with a hyphen' => [null, ['.example.com'], 'https://a-.example.org/'];
        yield 'a label of 64 characters' => [
            null,
            ['.example.com'],
            'https://' . str_repeat('a', 64) . '.example.org/',
        ];
        yield 'a name of 254 characters' => [
            null,
            ['.example.com'],
            'https://' . str_repeat('a.', 126) . 'aa/',
        ];
        yield 'a percent-encoded host' => [null, ['east.example.com'], 'https://%65ast.example.com/'];
        yield 'user information' => [['.example.com'], [], 'https://host.example.com@evil.org/'];
        yield 'user information before a permitted host' => [['.example.com'], [], 'https://a@host.example.com/'];
        yield 'a backslash after a permitted host' => [['.example.com'], [], 'https://host.example.com\@evil.org/'];
        yield 'a host with an empty label' => [['.example.com'], [], 'https://host..example.com/'];
        yield 'a host with two dots at its end' => [null, ['east.example.com'], 'https://east.example.com../'];
        yield 'a host with a line feed at its end' => [['host.example.com'], [], "https://host.example.com\n"];
        yield 'another scheme' => [['.example.com'], [], 'urn:host.example.com'];
        yield 'no scheme' => [['.example.com'], [], 'host.example.com'];
        yield 'an empty string' => [['.example.com'], [], ''];
    }


    /**
     * @param ?list<string> $permitted
     * @param list<string> $excluded
     */
    #[DataProvider('notSatisfiedProvider')]
    public function testIsNotSatisfiedBy(?array $permitted, array $excluded, string $entityIdentifier): void
    {
        $this->assertFalse((new NamingConstraintsClaimValue($permitted, $excluded))->isSatisfiedBy($entityIdentifier));
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function invalidConstraintProvider(): \Iterator
    {
        yield 'an empty string' => [''];
        yield 'a period' => ['.'];
        yield 'two leading periods' => ['..example.com'];
        yield 'a URL' => ['https://example.com'];
        yield 'a host with a port' => ['example.com:443'];
        yield 'a wildcard' => ['*.example.com'];
        yield 'an IPv4 address' => ['192.0.2.1'];
        yield 'a host of a single label' => ['localhost'];
        yield 'an underscore' => ['my_host.example.com'];
        yield 'a space' => ['example .com'];
        yield 'a line feed at the end' => ["example.com\n"];
    }


    #[DataProvider('invalidConstraintProvider')]
    public function testRefusesAConstraintWhichIsNotADomainName(string $constraint): void
    {
        foreach ([[[$constraint], []], [null, [$constraint]]] as [$permitted, $excluded]) {
            try {
                new NamingConstraintsClaimValue($permitted, $excluded);
                $this->fail('The constraint was accepted.');
            } catch (InvalidValueException $invalidValueException) {
                $this->assertStringContainsString(
                    'is not a fully qualified domain name',
                    $invalidValueException->getMessage(),
                );
            }
        }
    }
}
