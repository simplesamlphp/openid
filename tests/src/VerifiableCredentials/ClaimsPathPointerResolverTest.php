<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\VerifiableCredentials\ClaimsPathPointerResolver;
use stdClass;

#[CoversClass(ClaimsPathPointerResolver::class)]
#[UsesClass(Helpers\Arr::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(TextString::class)]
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


    private function text(string ...$texts): ArrayValue
    {
        return new ArrayValue(...array_map(
            static fn(string $text): TextString => new TextString($text),
            array_values($texts),
        ));
    }


    private function mdoc(): MapValue
    {
        return new MapValue(
            new MapEntry('org.example', new MapValue(
                new MapEntry('name', new TextString('Arthur Dent')),
                new MapEntry('0', new TextString('zero')),
                new MapEntry('nationalities', $this->text('British', 'Betelgeusian')),
                new MapEntry('degrees', new ArrayValue(
                    new MapValue(new MapEntry('type', new TextString('BSc'))),
                    new MapValue(new MapEntry('university', new TextString('Betelgeuse'))),
                    new MapValue(new MapEntry('type', new TextString('MSc'))),
                )),
                // The text "1", the integer 1 and the integer -1 are three keys.
                new MapEntry('keys', new MapValue(
                    new MapEntry('1', new TextString('text')),
                    new MapEntry(1, new TextString('integer')),
                    new MapEntry(-1, new TextString('negative')),
                )),
                new MapEntry('lists', new ArrayValue($this->text('a', 'b'), $this->text('c'))),
                new MapEntry('maps', new ArrayValue(
                    new MapValue(new MapEntry(0, new TextString('a'))),
                    new MapValue(new MapEntry(0, new TextString('b'))),
                )),
                new MapEntry('mixed', new ArrayValue(
                    $this->text('a'),
                    new MapValue(new MapEntry(0, new TextString('b'))),
                )),
                new MapEntry('empty', new ArrayValue()),
            )),
            new MapEntry('org.example.other', new MapValue(new MapEntry('name', new TextString('Dent Arthur Dent')))),
        );
    }


    /**
     * @param mixed[] $path
     * @param list<list<string|int>> $locations
     * @param list<string> $texts
     */
    #[DataProvider('pathsIntoAnMdoc')]
    public function testSelectsInAnMdoc(array $path, array $locations, array $texts): void
    {
        $this->assertSame($locations, $this->sut()->locationsForMdoc($this->mdoc(), $path));
        $this->assertSame($texts, array_map(
            static fn(CborValueInterface $value): string => $value instanceof TextString ? $value->getValue() : '-',
            $this->sut()->forMdoc($this->mdoc(), $path),
        ));
    }


    public static function pathsIntoAnMdoc(): \Iterator
    {
        $start = static fn(string|int ...$path): array => ['org.example', ...$path];

        yield 'a data element' => [['org.example', 'name'], [['org.example', 'name']], ['Arthur Dent']];
        yield 'one of another namespace' => [
            ['org.example.other', 'name'],
            [['org.example.other', 'name']],
            ['Dent Arthur Dent'],
        ];
        yield 'one with digits for an identifier' => [['org.example', '0'], [$start('0')], ['zero']];
        yield 'the whole value' => [$start('nationalities'), [$start('nationalities')], ['-']];
        yield 'an element' => [$start('nationalities', 1), [$start('nationalities', 1)], ['Betelgeusian']];
        yield 'every element' => [
            [...$start('nationalities'), null],
            [$start('nationalities', 0), $start('nationalities', 1)],
            ['British', 'Betelgeusian'],
        ];
        yield 'a member of every element which has it' => [
            [...$start('degrees'), null, 'type'],
            [$start('degrees', 0, 'type'), $start('degrees', 2, 'type')],
            ['BSc', 'MSc'],
        ];
        yield 'a key in text' => [$start('keys', '1'), [$start('keys', '1')], ['text']];
        yield 'a key which is an integer' => [$start('keys', 1), [$start('keys', 1)], ['integer']];
        yield 'a key which is a negative integer' => [$start('keys', -1), [$start('keys', -1)], ['negative']];
        yield 'the second of every list which has one' => [
            [...$start('lists'), null, 1],
            [$start('lists', 0, 1)],
            ['b'],
        ];
        yield 'every element of every list' => [
            [...$start('lists'), null, null],
            [$start('lists', 0, 0), $start('lists', 0, 1), $start('lists', 1, 0)],
            ['a', 'b', 'c'],
        ];
        yield 'an integer key of every map' => [
            [...$start('maps'), null, 0],
            [$start('maps', 0, 0), $start('maps', 1, 0)],
            ['a', 'b'],
        ];
    }


    /**
     * @param mixed[] $path
     */
    #[DataProvider('pathsWhichSelectNothingInAnMdoc')]
    public function testRefusesAPathWhichSelectsNothingInAnMdoc(array $path, string $message): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage($message);

        $this->sut()->forMdoc($this->mdoc(), $path);
    }


    public static function pathsWhichSelectNothingInAnMdoc(): \Iterator
    {
        $noFit = 'does not fit what';
        $nothing = 'No elements selected';

        yield 'a namespace alone' => [['org.example'], 'has to start with a namespace'];
        yield 'another namespace' => [['org.example.third', 'name'], 'does not have the data element'];
        yield 'another data element' => [['org.example', 'surname'], 'does not have the data element'];
        yield 'an index in a map' => [['org.example', 'keys', 0], $nothing];
        yield 'every element of a map' => [['org.example', 'keys', null], $noFit];
        yield 'a key in a list' => [['org.example', 'nationalities', '0'], $noFit];
        yield 'an index past the end' => [['org.example', 'nationalities', 2], $nothing];
        yield 'an index from the end' => [['org.example', 'nationalities', -1], $noFit];
        yield 'every element of an empty list' => [['org.example', 'empty', null], $nothing];
        yield 'a key in a text' => [['org.example', 'name', 'first'], $noFit];
        yield 'an index in a text' => [['org.example', 'name', 0], $noFit];
        yield 'every element of a text' => [['org.example', 'name', null], $noFit];
        yield 'an integer for a list and a map' => [['org.example', 'mixed', null, 0], 'does not fit all'];
        yield 'a key for a list and a map' => [['org.example', 'mixed', null, '0'], 'does not fit all'];
        yield 'every element of a list and a map' => [['org.example', 'mixed', null, null], 'does not fit all'];
    }


    public function testTakesAPathWhichCouldSelectInAnMdoc(): void
    {
        // The key of a map can be empty.
        $path = ['org.example', 'name', null, 'a', '', 0, -1];

        $this->assertSame($path, $this->sut()->enforcePathForMdoc($path));
    }


    /**
     * @param mixed[] $path
     */
    #[DataProvider('pathsForNoMdoc')]
    public function testRefusesAPathWhichCanNotSelectInAnMdoc(array $path, string $message): void
    {
        $this->expectException(ClaimsPathPointerException::class);
        $this->expectExceptionMessage($message);

        $this->sut()->enforcePathForMdoc($path);
    }


    public static function pathsForNoMdoc(): \Iterator
    {
        yield 'nothing' => [[], 'has to start with a namespace'];
        yield 'a namespace alone' => [['org.example'], 'has to start with a namespace'];
        yield 'a number for the namespace' => [[0, 'name'], 'has to start with a namespace'];
        yield 'a number for the data element' => [['org.example', 0], 'has to start with a namespace'];
        yield 'every data element' => [['org.example', null], 'has to start with a namespace'];
        yield 'an empty namespace' => [['', 'name'], 'has to start with a namespace'];
        yield 'an empty data element' => [['org.example', ''], 'has to start with a namespace'];
        yield 'a namespace which is not UTF-8' => [["\xff", 'name'], 'not UTF-8'];
        yield 'a key which is not UTF-8' => [['org.example', 'name', "\xff"], 'not UTF-8'];
        yield 'not a list' => [[1 => 'org.example', 0 => 'name'], 'has to start with a namespace'];
        yield 'a fraction' => [['org.example', 'name', 1.5], 'must be string, integer, or null'];
        yield 'a boolean' => [['org.example', 'name', true], 'must be string, integer, or null'];
        yield 'a list in the path' => [['org.example', 'name', ['a']], 'must be string, integer, or null'];
    }
}
