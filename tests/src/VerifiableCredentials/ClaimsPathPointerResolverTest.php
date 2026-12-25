<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\VerifiableCredentials\ClaimsPathPointerResolver;
use stdClass;

#[CoversClass(ClaimsPathPointerResolver::class)]
#[UsesClass(Helpers\Arr::class)]
final class ClaimsPathPointerResolverTest extends TestCase
{
    protected MockObject $helpersMock;

    // From https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html#name-claims-path-pointer-example
    protected array $jsonDataSample = [
        'name' => 'Arthur Dent',
        'address' => [
            'street_address' => '42 Market Street',
            'locality' => 'Milliways',
            'postal_code' => '12345',
        ],
        'degrees' => [
            [
                'type' => 'Bachelor of Science',
                'university' => 'University of Betelgeuse',
            ],
            [
                'type' => 'Master of Science',
                'university' => 'University of Betelgeuse',
            ],
        ],
        'nationalities' => ['British', 'Betelgeusian'],
    ];


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(ClaimsPathPointerResolver::class, $this->sut());
    }


    protected function sut(
        ?Helpers $helpers = null,
    ): ClaimsPathPointerResolver {
        $helpers ??= $this->helpersMock;

        return new ClaimsPathPointerResolver($helpers);
    }


    protected function setUp(): void
    {
        $this->helpersMock = $this->createMock(Helpers::class);
        $this->helpersMock->method('arr')->willReturn(new Helpers\Arr());
    }


    public function testCanResolveForJsonBased(): void
    {
        $sut = $this->sut();

        $this->assertSame(
            ['Arthur Dent'],
            $sut->forJsonBased($this->jsonDataSample, ['name']),
        );

        $this->assertSame(
            [
                [
                    'street_address' => '42 Market Street',
                    'locality' => 'Milliways',
                    'postal_code' => '12345',
                ],
            ],
            $sut->forJsonBased($this->jsonDataSample, ['address']),
        );

        $this->assertSame(
            ['42 Market Street'],
            $sut->forJsonBased($this->jsonDataSample, ['address', 'street_address']),
        );

        $this->assertSame(
            ['Bachelor of Science', 'Master of Science'],
            $sut->forJsonBased($this->jsonDataSample, ['degrees', null, 'type']),
        );

        $this->assertSame(
            ['Betelgeusian'],
            $sut->forJsonBased($this->jsonDataSample, ['nationalities', 1]),
        );
    }


    public function testThrowsForInvalidPathComponent(): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage('Path component');

        $this->sut()->forJsonBased($this->jsonDataSample, [false]);
    }


    public function testThrowsForNonObjectInStringPathComponent(): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage('Expected object');

        $this->sut()->forJsonBased($this->jsonDataSample, ['nationalities', 'invalid']);
    }


    public function testThrowsForNonArrayInNullPathComponent(): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage('Expected array');

        $this->sut()->forJsonBased($this->jsonDataSample, ['address', null]);
    }


    public function testThrowsForNonArrayInIntegerPathComponent(): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage('Expected array');

        $this->sut()->forJsonBased($this->jsonDataSample, ['address', 0]);
    }


    public function testThrowsForEmptySelection(): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage('No elements');

        $this->sut()->forJsonBased($this->jsonDataSample, ['invalid']);
    }


    /**
     * @param non-empty-array<mixed> $path
     * @param list<list<string|int>> $locations
     */
    #[DataProvider('locationsOfPaths')]
    public function testTellsWhereTheSelectedElementsAre(array $path, array $locations): void
    {
        $this->assertSame($locations, $this->sut()->locationsForJsonBased($this->jsonDataSample, $path));
        $this->assertCount(count($locations), $this->sut()->forJsonBased($this->jsonDataSample, $path));
    }


    public static function locationsOfPaths(): \Iterator
    {
        yield 'a member' => [['address', 'locality'], [['address', 'locality']]];
        yield 'an element' => [['nationalities', 1], [['nationalities', 1]]];
        yield 'every element' => [['nationalities', null], [['nationalities', 0], ['nationalities', 1]]];
        // Their values are equal.
        yield 'a member of every element' => [
            ['degrees', null, 'university'],
            [['degrees', 0, 'university'], ['degrees', 1, 'university']],
        ];
    }


    public function testKeepsTheIndexOfAnElementWhenAnotherHasNoSuchMember(): void
    {
        $data = ['degrees' => [['type' => 'BSc'], ['university' => 'Betelgeuse'], ['type' => null]]];

        $this->assertSame(
            [['degrees', 0, 'type'], ['degrees', 2, 'type']],
            $this->sut()->locationsForJsonBased($data, ['degrees', null, 'type']),
        );
        $this->assertSame(['BSc', null], $this->sut()->forJsonBased($data, ['degrees', null, 'type']));
    }


    public function testTellsAnObjectFromAnArray(): void
    {
        $sut = $this->sut();
        $data = (object)['address' => (object)['0' => ['Paris', 'Lyon'], '1' => new stdClass()], 'empty' => []];

        $this->assertSame([['Paris', 'Lyon']], $sut->forJsonBased($data, ['address', '0']));
        $this->assertSame([['address', '0', 1]], $sut->locationsForJsonBased($data, ['address', '0', 1]));
        $this->assertSame([['empty']], $sut->locationsForJsonBased($data, ['empty']));

        foreach (
            [
                [['address', 0], 'Expected array'],
                [['address', null], 'Expected array'],
                [['address', '1', null], 'Expected array'],
                [['address', '0', '1'], 'Expected object'],
                [['address', '1', 'x'], 'No elements'],
                [['empty', null], 'No elements'],
                [['empty', 'x'], 'Expected object'],
                [['address', '0', 2], 'No elements'],
                [['address', '0', 0, 'x'], 'Expected object'],
                [['address', '0', -1], 'Path component'],
            ] as [$path, $message]
        ) {
            try {
                $sut->locationsForJsonBased($data, $path);
                $this->fail('Resolved: ' . json_encode($path, JSON_THROW_ON_ERROR));
            } catch (ClaimsPathPointerException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }
}
