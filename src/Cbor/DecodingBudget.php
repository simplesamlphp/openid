<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * What is left of DecodingLimits. One budget covers everything decoded with it, so a message whose parts are CBOR
 * inside byte strings, such as a COSE_Sign1 with its protected header and its payload, is held to the limits on
 * octets, data items and tags as a whole rather than each part on its own: pass the same budget to every
 * Decoder::decode() call for the message. The depth is not used up, and starts again at 1 with each call.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\DecodingBudgetTest
 */
class DecodingBudget
{
    protected int $bytes = 0;

    protected int $items = 0;

    protected int $tags = 0;


    public function __construct(
        protected readonly DecodingLimits $limits,
    ) {
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function spendBytes(int $count): void
    {
        if ($count < 0) {
            throw new CborException('A number of octets is never negative.');
        }

        // Compared before it is added, so that no count can overflow the sum.
        if ($count > $this->limits->maxBytes - $this->bytes) {
            throw new CborException(sprintf('The CBOR data takes more than %d octets.', $this->limits->maxBytes));
        }

        $this->bytes += $count;
    }


    /**
     * One data item at the given depth.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function spendItem(int $depth): void
    {
        if ($depth > $this->limits->maxDepth) {
            throw new CborException(sprintf('The CBOR data nests deeper than %d levels.', $this->limits->maxDepth));
        }

        if (++$this->items > $this->limits->maxItems) {
            throw new CborException(sprintf('The CBOR data has more than %d data items.', $this->limits->maxItems));
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function spendTag(): void
    {
        if (++$this->tags > $this->limits->maxTags) {
            throw new CborException(sprintf('The CBOR data has more than %d tags.', $this->limits->maxTags));
        }
    }
}
