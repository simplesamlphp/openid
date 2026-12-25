<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose\Factories;

use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\EcdsaSignature;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\Cose\CoseVectors;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(CoseSign1Factory::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(Cose::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1::class)]
#[UsesClass(CoseSign1Verifier::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(EcdsaSignature::class)]
#[UsesClass(HeaderParameterEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(TagEnum::class)]
#[UsesClass(TaggedValue::class)]
#[UsesClass(TextString::class)]
final class CoseSign1FactoryTest extends TestCase
{
    private Cose $cose;


    protected function setUp(): void
    {
        $this->cose = new Cose();
    }


    private function p256Key(): JwkDecorator
    {
        return new JwkDecorator(new JWK([...CoseVectors::P256_KEY, 'd' => CoseVectors::P256_PRIVATE]));
    }


    /**
     * @param int<1,2> $length
     */
    private function chain(int $length): CertificateChain
    {
        $caKey = CertificateBuilder::ecKey();
        $leafKey = CertificateBuilder::ecKey();
        $ders = [
            CertificateBuilder::certificate('CN=Signer', $leafKey, 'CN=CA', $caKey),
            CertificateBuilder::certificate('CN=CA', $caKey, 'CN=CA', $caKey, CertificateBuilder::caExtensions()),
        ];

        return (new CertificateFactory(new Helpers()))->chainFromDer(array_slice($ders, 0, $length));
    }


    /**
     * What is sent has to come back out of the verifier, read from its octets.
     */
    private function sendAndVerify(CoseSign1 $message, JwkDecorator $key, string $externalAad = ''): CoseSign1
    {
        $received = $this->cose->coseSign1Factory()->fromCbor($message->toCborValue()->toCbor());
        /** @var array<string,mixed> $jwk */
        $jwk = $key->jwk()->toPublic()->all();
        $this->cose->coseSign1Verifier()->verify(
            $received,
            $this->cose->coseKeyFactory()->fromPublicJwk($jwk),
            $externalAad,
        );

        $this->assertSame($message->isTagged(), $received->isTagged());
        $this->assertSame($message->getPayload(), $received->getPayload());

        return $received;
    }


    public function testKeepsThePrivateKeyOutOfTheTraceOfARefusal(): void
    {
        $ignoreArguments = ini_set('zend.exception_ignore_args', '0');
        $arguments = [];

        try {
            $this->cose->coseSign1Factory()->sign(CoseVectors::PAYLOAD, new JwkDecorator(new JWK([
                ...CoseVectors::P256_KEY,
                'y' => CoseVectors::P256_KEY['x'],
                'd' => CoseVectors::P256_PRIVATE,
            ])));
            $this->fail('The key was taken.');
        } catch (CoseException $coseException) {
            foreach ($coseException->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'SimpleSAML\OpenID\Cose\\')) {
                    $arguments[$frame['function']] = print_r($frame['args'] ?? [], true);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string)$ignoreArguments);
        }

        $this->assertStringContainsString(CoseVectors::PAYLOAD, $arguments['sign'] ?? '');
        $this->assertStringContainsString('SensitiveParameterValue', $arguments['fromPrivateJwk'] ?? '');
        $this->assertStringNotContainsString(CoseVectors::P256_PRIVATE, implode('', $arguments));
    }


    #[TestWith(['P-256', CoseAlgorithmEnum::ES256])]
    #[TestWith(['P-384', CoseAlgorithmEnum::ES384])]
    #[TestWith(['P-521', CoseAlgorithmEnum::ES512])]
    public function testSignsWithTheAlgorithmOfTheCurve(string $curve, CoseAlgorithmEnum $algorithm): void
    {
        $key = new JwkDecorator(JWKFactory::createECKey($curve));
        $message = $this->cose->coseSign1Factory()->sign('payload', $key);
        $received = $this->sendAndVerify($message, $key);

        $this->assertSame($algorithm, $received->getAlgorithm());
        $this->assertCount(1, $received->getProtectedHeader());
        $this->assertCount(0, $received->getUnprotectedHeader());
        $this->assertFalse($received->isTagged());
    }


    /**
     * Ed25519 gives one signature for one message and key, so the one sodium makes itself has to be the same.
     */
    #[RequiresPhpExtension('sodium')]
    public function testSignsWithEdDsa(): void
    {
        $key = new JwkDecorator(new JWK([...CoseVectors::ED25519_KEY, 'd' => CoseVectors::ED25519_PRIVATE]));
        $message = $this->cose->coseSign1Factory()->sign(CoseVectors::PAYLOAD, $key, isTagged: true);

        $this->assertSame(CoseAlgorithmEnum::EdDSA, $this->sendAndVerify($message, $key)->getAlgorithm());
        $this->assertSame(
            bin2hex(sodium_crypto_sign_detached(
                $message->getSignatureInput(),
                sodium_crypto_sign_secretkey(
                    sodium_crypto_sign_seed_keypair((new Helpers())->base64Url()->decode(CoseVectors::ED25519_PRIVATE)),
                ),
            )),
            bin2hex($message->getSignature()),
        );
    }


    public function testNeedsSodiumForEdDsa(): void
    {
        if (extension_loaded('sodium')) {
            $this->markTestSkipped('For a PHP without the "sodium" extension.');
        }

        $key = new JwkDecorator(new JWK([...CoseVectors::ED25519_KEY, 'd' => CoseVectors::ED25519_PRIVATE]));

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('sodium');

        $this->cose->coseSign1Factory()->sign(CoseVectors::PAYLOAD, $key);
    }


    public function testPutsTheKeyIdentifierAndTheExternalDataWhereTheyBelong(): void
    {
        $message = $this->cose->coseSign1Factory()->sign(
            'payload',
            $this->p256Key(),
            keyId: '11',
            externalAad: 'aad',
            isTagged: true,
        );
        $received = $this->sendAndVerify($message, $this->p256Key(), 'aad');

        $this->assertSame('11', $received->getKeyId());
        $this->assertSame('a104423131', bin2hex($received->getUnprotectedHeader()->toCbor()));
        $this->assertTrue($received->isTagged());

        $this->expectException(CoseException::class);

        $this->sendAndVerify($message, $this->p256Key());
    }


    /**
     * RFC 9360 section 2: one certificate is a byte string, and more are an array of them.
     */
    #[TestWith([1, ByteString::class])]
    #[TestWith([2, ArrayValue::class])]
    public function testPutsTheCertificatesInTheUnprotectedHeader(int $length, string $expectedType): void
    {
        /** @var int<1,2> $length */
        $chain = $this->chain($length);
        $message = $this->cose->coseSign1Factory()->sign('payload', $this->p256Key(), $chain, false);
        $received = $this->sendAndVerify($message, $this->p256Key());

        $this->assertSame($expectedType, get_debug_type($received->getUnprotectedHeader()->get(33)));
        $this->assertSame(
            array_map(static fn(Certificate $certificate): string => $certificate->getDer(), $chain->getCertificates()),
            $received->getX5chain(),
        );
        $this->assertNull($received->getX5t());
    }


    public function testPutsTheCertificateHashInTheProtectedHeader(): void
    {
        $chain = $this->chain(2);
        $message = $this->cose->coseSign1Factory()->sign('payload', $this->p256Key(), $chain);
        $received = $this->sendAndVerify($message, $this->p256Key());

        $this->assertSame(
            'a2' . '0126' . '1822' . '82' . '2f' . '5820' . hash('sha256', $chain->getLeaf()->getDer()),
            bin2hex($received->getProtectedHeader()->toCbor()),
        );
    }


    /**
     * No longer a chain than can be read again.
     */
    public function testPutsTenCertificatesInAMessageAndNoMore(): void
    {
        $chain = fn(int $length): CertificateChain => new CertificateChain(
            ...array_fill(0, $length, $this->chain(1)->getLeaf()),
        );
        $message = $this->cose->coseSign1Factory()->sign('payload', $this->p256Key(), $chain(10));

        $this->assertCount(10, $this->sendAndVerify($message, $this->p256Key())->getX5chain() ?? []);

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('more than 10 certificates');

        $this->cose->coseSign1Factory()->sign('payload', $this->p256Key(), $chain(11));
    }


    /**
     * web-token would sign with the private key whatever the public one says.
     */
    public function testDoesNotSignWithAKeyWhosePartsDoNotBelongTogether(): void
    {
        $other = JWKFactory::createECKey('P-256');
        $key = new JwkDecorator(
            new JWK([...CoseVectors::P256_KEY, 'd' => $other->get('d')]),
        );

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('not the one of its private key');

        $this->cose->coseSign1Factory()->sign('payload', $key);
    }


    public function testDoesNotSignWithAPublicKey(): void
    {
        $this->expectException(CoseException::class);

        $this->cose->coseSign1Factory()->sign('payload', new JwkDecorator(new JWK(CoseVectors::P256_KEY)));
    }


    public function testReadsAMessage(): void
    {
        $message = $this->cose->coseSign1Factory()->fromCbor(CoseVectors::bytes(CoseVectors::ES256));

        $this->assertTrue($message->isTagged());
        $this->assertSame(CoseVectors::PAYLOAD, $message->getPayload());
        $this->assertSame(CoseAlgorithmEnum::ES256, $message->getAlgorithm());
        $this->assertSame('11', $message->getKeyId());
        $this->assertSame(strtolower(CoseVectors::ES256), bin2hex($message->toCborValue()->toCbor()));
    }


    /**
     * RFC 9052 section 3 has a header without parameters sent as an empty byte string, and lets it come as an empty
     * map.
     */
    #[TestWith(['8440a04040'])]
    #[TestWith(['8441a0a04040'])]
    public function testReadsAnEmptyProtectedHeaderInBothForms(string $hex): void
    {
        $message = $this->cose->coseSign1Factory()->fromCbor(CoseVectors::bytes($hex));

        $this->assertCount(0, $message->getProtectedHeader());
        $this->assertSame($hex, bin2hex($message->toCborValue()->toCbor()));
    }


    /**
     * @return iterable<string,array{string, string}>
     */
    public static function refusedMessageProvider(): iterable
    {
        yield 'nothing' => ['', 'CBOR'];
        yield 'more than the message' => ['8440a0404000', 'CBOR'];
        yield 'sign-fail-01, another tag' => ['d903e68440a04040', 'CBOR'];
        yield 'the tag twice' => ['d2d28440a04040', 'four values'];
        yield 'no array' => ['a0', 'four values'];
        yield 'three values' => ['8340a040', 'four values'];
        yield 'five values' => ['8540a0404040', 'four values'];
        yield 'a protected header outside a byte string' => ['84a0a04040', 'protected header'];
        yield 'an unprotected header in a byte string' => ['8440404040', 'unprotected header'];
        yield 'a detached payload' => ['8440a0f640', 'payload'];
        yield 'a payload in text' => ['8440a06040', 'payload'];
        yield 'a signature in text' => ['8440a04060', 'signature'];
        yield 'a protected header which is no map' => ['84418' . '0a04040', 'not a map'];
        yield 'a protected header with a label twice' => ['8445a201260126a04040', 'protected header'];
        yield 'an unprotected header with a label twice' => ['8440a2012601264040', 'CBOR'];
        yield 'a protected header and more' => ['8442a000a04040', 'protected header'];
        yield 'a label in both headers' => ['8443a10126a101264040', 'both'];
    }


    #[DataProvider('refusedMessageProvider')]
    public function testRefusesWhatIsNoMessage(string $hex, string $expectedMessage): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->cose->coseSign1Factory()->fromCbor(CoseVectors::bytes($hex));
    }


    /**
     * The protected header is decoded on its own, and still from the limits of the whole message: five items and the
     * three in the header.
     */
    public function testHoldsTheProtectedHeaderToTheLimitsOfTheMessage(): void
    {
        $bytes = CoseVectors::bytes('8443a10126a04040');
        $read = static fn(int $maxItems): CoseSign1 =>
        (new Cose(new DecodingLimits(maxItems: $maxItems)))->coseSign1Factory()->fromCbor($bytes);

        $this->assertSame(CoseAlgorithmEnum::ES256, $read(8)->getAlgorithm());

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('more than 7 data items');

        $read(7);
    }
}
