<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * Reads CBOR (RFC 8949) sent by anyone, within DecodingLimits, and gives nothing back for data it does not take
 * whole.
 *
 * Refused as not well-formed or not valid: data that ends early or goes on after its one data item, the reserved
 * additional information values 28 to 30, a map with a key twice, and text that is not UTF-8.
 *
 * Refused although CBOR has it, because nothing this library reads uses it: indefinite lengths, floating-point
 * numbers, simple values other than false, true and null, integers PHP has no int for, map keys other than integers
 * and text strings, and any tag but
 * - 0, a date and time, and 1004, a date, whose text has to be one;
 * - 18, a COSE_Sign1, given as a TaggedValue with whatever is in it, which is not checked to be one;
 * - 24, an embedded data item, whose byte string is decoded as well, under the same rules and the same budget. The
 *   octets it came in are kept, since digests and signatures are computed over them.
 *
 * Not refused: an integer, a length or a tag number in a longer form than it needs, and map keys in any order. RFC
 * 8949 section 4.2 leaves it to a protocol whether its decoders check for deterministic encoding. Two spellings of
 * one key are still the same key.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\DecoderTest
 */
class Decoder
{
    public function __construct(
        protected readonly DecodingLimits $limits = new DecodingLimits(),
    ) {
    }


    /**
     * A budget of this decoder's limits, to share among several decode() calls for the parts of one message.
     */
    public function newBudget(): DecodingBudget
    {
        return new DecodingBudget($this->limits);
    }


    /**
     * The one data item the octets encode.
     *
     * @param ?\SimpleSAML\OpenID\Cbor\DecodingBudget $budget What this call may use, and takes from; a budget of its
     * own when null. The limits of the budget given are the ones that hold, also where another decoder made it.
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function decode(string $bytes, ?DecodingBudget $budget = null): CborValueInterface
    {
        return $this->decodeWhole($bytes, $budget ?? $this->newBudget(), 1);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeWhole(string $bytes, DecodingBudget $budget, int $depth): CborValueInterface
    {
        $budget->spendBytes(strlen($bytes));

        $reader = new ByteReader($bytes);
        $value = $this->decodeItem($reader, $budget, $depth);

        if ($reader->getRemaining() !== 0) {
            throw new CborException('The CBOR data goes on after its data item.');
        }

        return $value;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeItem(ByteReader $reader, DecodingBudget $budget, int $depth): CborValueInterface
    {
        $budget->spendItem($depth);

        $offset = $reader->getOffset();
        $initialByte = ord($reader->read(1));
        $majorType = MajorTypeEnum::from($initialByte >> 5);
        $additionalInformation = $initialByte & 0x1f;

        if ($majorType === MajorTypeEnum::SimpleOrFloat) {
            return $this->decodeSimpleValue($additionalInformation);
        }

        $argument = $this->readArgument($reader, $additionalInformation);

        return match ($majorType) {
            MajorTypeEnum::UnsignedInteger => new IntegerValue($argument),
            // The value is -1 minus the argument, which is the argument's complement.
            MajorTypeEnum::NegativeInteger => new IntegerValue(~$argument),
            MajorTypeEnum::ByteString => new ByteString($reader->read($argument)),
            MajorTypeEnum::TextString => new TextString($reader->read($argument)),
            MajorTypeEnum::Array => $this->decodeArray($reader, $budget, $depth, $argument),
            MajorTypeEnum::Map => $this->decodeMap($reader, $budget, $depth, $argument),
            MajorTypeEnum::Tag => $this->decodeTag($reader, $budget, $depth, $argument, $offset),
        };
    }


    /**
     * The argument of a data item (RFC 8949 section 3): the additional information itself below 24, and for 24 to
     * 27 the unsigned integer in the 1, 2, 4 or 8 octets after the initial one.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function readArgument(ByteReader $reader, int $additionalInformation): int
    {
        if ($additionalInformation < 24) {
            return $additionalInformation;
        }

        if ($additionalInformation === 31) {
            throw new CborException('CBOR data items of indefinite length are not supported.');
        }

        if ($additionalInformation > 27) {
            throw new CborException('The CBOR data uses a reserved additional information value.');
        }

        $octets = ltrim($reader->read(1 << ($additionalInformation - 24)), "\0");
        $octetCount = strlen($octets);

        // More octets than an int has on a PHP with 32 bits only.
        if ($octetCount > PHP_INT_SIZE || ($octetCount === PHP_INT_SIZE && ord($octets[0]) > 0x7f)) {
            throw new CborException('The CBOR data has an integer or a length PHP has no int for.');
        }

        $argument = 0;

        foreach (str_split($octets) as $octet) {
            $argument = ($argument << 8) | ord($octet);
        }

        return $argument;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeSimpleValue(int $additionalInformation): CborValueInterface
    {
        return match ($additionalInformation) {
            20 => new BooleanValue(false),
            21 => new BooleanValue(true),
            22 => new NullValue(),
            default => throw new CborException(
                'CBOR floating-point numbers, and simple values other than false, true and null, are not supported.',
            ),
        };
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeArray(ByteReader $reader, DecodingBudget $budget, int $depth, int $count): ArrayValue
    {
        $values = [];

        for ($index = 0; $index < $count; ++$index) {
            $values[] = $this->decodeItem($reader, $budget, $depth + 1);
        }

        return new ArrayValue(...$values);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeMap(ByteReader $reader, DecodingBudget $budget, int $depth, int $count): MapValue
    {
        $entries = [];

        for ($index = 0; $index < $count; ++$index) {
            $key = $this->decodeItem($reader, $budget, $depth + 1);

            if (!$key instanceof IntegerValue && !$key instanceof TextString) {
                throw new CborException('CBOR map keys other than integers and text strings are not supported.');
            }

            $entries[] = new MapEntry($key->getValue(), $this->decodeItem($reader, $budget, $depth + 1));
        }

        return new MapValue(...$entries);
    }


    /**
     * @param int $offset Where the tag starts.
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function decodeTag(
        ByteReader $reader,
        DecodingBudget $budget,
        int $depth,
        int $tag,
        int $offset,
    ): CborValueInterface {
        $budget->spendTag();

        // Told apart before the content is read, so that no work is done for a tag which is refused anyway.
        $supportedTag = TagEnum::tryFrom($tag) ?? throw new CborException('The CBOR data has a tag not supported.');
        $content = $this->decodeItem($reader, $budget, $depth + 1);

        if ($supportedTag === TagEnum::EmbeddedCbor) {
            if (!$content instanceof ByteString) {
                throw new CborException('An embedded CBOR data item (tag 24) is not in a byte string.');
            }

            return EmbeddedCbor::fromReceived(
                $this->decodeWhole($content->getValue(), $budget, $depth + 2),
                $content->getValue(),
                $reader->getReadSince($offset),
            );
        }

        return match ($supportedTag) {
            TagEnum::DateTime => new DateTimeValue($this->getTagText($content)),
            TagEnum::FullDate => new FullDate($this->getTagText($content)),
            TagEnum::CoseSign1 => new TaggedValue($supportedTag, $content),
        };
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected function getTagText(CborValueInterface $content): string
    {
        if (!$content instanceof TextString) {
            throw new CborException('A CBOR date (tag 0 or 1004) is not a text string.');
        }

        return $content->getValue();
    }
}
