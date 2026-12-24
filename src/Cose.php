<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID;

use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;

/**
 * Entry point for the COSE tools (RFC 9052 and RFC 9053): COSE_Sign1 messages, signed and verified with ES256, ES384,
 * ES512 and EdDSA with Ed25519, and the public COSE_Key of each.
 *
 * @see \SimpleSAML\Test\OpenID\CoseTest
 */
class Cose
{
    protected ?Helpers $helpers = null;

    protected ?Decoder $cborDecoder = null;

    protected ?CoseKeyFactory $coseKeyFactory = null;

    protected ?CoseSign1Factory $coseSign1Factory = null;

    protected ?CoseSign1Verifier $coseSign1Verifier = null;


    public function __construct(
        protected readonly DecodingLimits $decodingLimits = new DecodingLimits(),
    ) {
    }


    public function helpers(): Helpers
    {
        return $this->helpers ??= new Helpers();
    }


    public function cborDecoder(): Decoder
    {
        return $this->cborDecoder ??= new Decoder($this->decodingLimits);
    }


    public function coseKeyFactory(): CoseKeyFactory
    {
        return $this->coseKeyFactory ??= new CoseKeyFactory($this->helpers());
    }


    public function coseSign1Factory(): CoseSign1Factory
    {
        return $this->coseSign1Factory ??= new CoseSign1Factory(
            $this->cborDecoder(),
            $this->coseKeyFactory(),
            $this->helpers(),
        );
    }


    public function coseSign1Verifier(): CoseSign1Verifier
    {
        return $this->coseSign1Verifier ??= new CoseSign1Verifier($this->helpers());
    }
}
