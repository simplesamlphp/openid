<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * A string of octets read from its start to its end, for Decoder.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\ByteReaderTest
 */
class ByteReader
{
    protected int $offset = 0;


    public function __construct(
        protected readonly string $bytes,
    ) {
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException When fewer are left, or the length is negative.
     */
    public function read(int $length): string
    {
        if ($length < 0 || $length > $this->getRemaining()) {
            throw new CborException('The CBOR data ends inside a data item.');
        }

        $bytes = substr($this->bytes, $this->offset, $length);
        $this->offset += $length;

        return $bytes;
    }


    public function getOffset(): int
    {
        return $this->offset;
    }


    /**
     * What was read since the reader was at the given offset.
     */
    public function getReadSince(int $offset): string
    {
        return substr($this->bytes, $offset, $this->offset - $offset);
    }


    public function getRemaining(): int
    {
        return strlen($this->bytes) - $this->offset;
    }
}
