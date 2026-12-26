<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use DateTimeImmutable;
use Jose\Component\Core\JWK;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\Test\OpenID\Cose\CoseVectors;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;

/**
 * An issuer of mdoc credentials for the tests, whose certificate is valid from an hour ago for a day.
 */
final readonly class MdocBuilder
{
    public const DOC_TYPE = 'org.example.document.1';

    public const NAME_SPACE = 'org.example.document.1.elements';

    /**
     * A random value of the shortest length taken.
     */
    public const RANDOM = 'sixteen octets..';


    public VerifiableCredentials $tools;

    public JwkDecorator $signingKey;

    public CertificateChain $x5chain;


    public function __construct(
        public PrivateKeyInfo $signerKey,
        string $notBefore = '-1 hour',
        string $notAfter = '+1 day',
    ) {
        $this->tools = new VerifiableCredentials();
        $this->signingKey = new JwkDecorator(new JWK(CertificateBuilder::privateJwk($signerKey)));
        $this->x5chain = $this->tools->certificateFactory()->chainFromDer([
            CertificateBuilder::certificate(
                'CN=Signer',
                $signerKey,
                'CN=IACA',
                CertificateBuilder::ecKey(),
                CertificateBuilder::leafExtensions(),
                $notBefore,
                $notAfter,
            ),
        ]);
    }


    public static function map(CborValueInterface ...$values): MapValue
    {
        $entries = [];

        foreach ($values as $key => $value) {
            $entries[] = new MapEntry($key, $value);
        }

        return new MapValue(...$entries);
    }


    /**
     * The map with another value under the key, or without the key when null is given.
     */
    public static function with(MapValue $map, int|string $key, ?CborValueInterface $value): MapValue
    {
        $entries = array_values(array_filter(
            $map->getEntries(),
            static fn(MapEntry $entry): bool => $entry->getKey() !== $key,
        ));

        if ($value instanceof CborValueInterface) {
            $entries[] = new MapEntry($key, $value);
        }

        return new MapValue(...$entries);
    }


    public static function dataElements(): MapValue
    {
        return new MapValue(new MapEntry(self::NAME_SPACE, self::map(
            family_name: new TextString('Đurić'),
            age_over_18: new BooleanValue(true),
        )));
    }


    public function deviceKey(): CoseKey
    {
        return $this->tools->cose()->coseKeyFactory()->fromHolderJwk(CoseVectors::P256_KEY);
    }


    /**
     * The map of the mdoc, with a payload of the signer's choice in place of the mobile security object, and signed
     * anew.
     */
    public function resign(IssuerSigned $issuerSigned, CborValueInterface $payload): MapValue
    {
        return self::with(
            $issuerSigned->toCborValue(),
            'issuerAuth',
            $this->tools->cose()->coseSign1Factory()->sign(
                $payload->toCbor(),
                $this->signingKey,
                $this->x5chain,
                false,
            )->toCborValue(),
        );
    }


    /**
     * From the start of this minute for an hour.
     */
    public static function validityInfo(): ValidityInfo
    {
        $now = new DateTimeImmutable('@' . (intdiv(time(), 60) * 60));

        return ValidityInfo::fromDateTimes($now, $now, $now->modify('+1 hour'));
    }


    public function issue(
        ?MapValue $dataElements = null,
        ?ValidityInfo $validityInfo = null,
        DigestAlgorithmEnum $digestAlgorithm = DigestAlgorithmEnum::Sha256,
        ?CertificateChain $x5chain = null,
        ?CoseKey $deviceKey = null,
        string $docType = self::DOC_TYPE,
    ): IssuerSigned {
        return $this->tools->issuerSignedFactory()->fromData(
            $this->signingKey,
            $x5chain ?? $this->x5chain,
            $docType,
            $dataElements ?? self::dataElements(),
            $deviceKey ?? $this->deviceKey(),
            $validityInfo ?? self::validityInfo(),
            $digestAlgorithm,
        );
    }
}
