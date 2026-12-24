<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use Countable;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;

/**
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\ArrayValueTest
 */
class ArrayValue implements CborValueInterface, Countable
{
    /**
     * @var list<\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>
     */
    protected readonly array $values;


    public function __construct(CborValueInterface ...$values)
    {
        $this->values = array_values($values);
    }


    /**
     * @return list<\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>
     */
    public function getValues(): array
    {
        return $this->values;
    }


    public function get(int $index): ?CborValueInterface
    {
        return $this->values[$index] ?? null;
    }


    public function count(): int
    {
        return count($this->values);
    }


    public function toCbor(): string
    {
        $encoded = MajorTypeEnum::Array->encodeHead(count($this->values));

        foreach ($this->values as $value) {
            $encoded .= $value->toCbor();
        }

        return $encoded;
    }
}
