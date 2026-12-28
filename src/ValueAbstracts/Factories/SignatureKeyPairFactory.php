<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\ValueAbstracts\Factories;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\PublicKeyUseEnum;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\ValueAbstracts\KeyPair;
use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPair;
use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPairConfig;

/**
 * @see \SimpleSAML\Test\OpenID\ValueAbstracts\Factories\SignatureKeyPairFactoryTest
 */
class SignatureKeyPairFactory
{
    public function __construct(
        protected readonly Jwk $jwk = new Jwk(),
    ) {
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromConfig(
        #[\SensitiveParameter]
        SignatureKeyPairConfig $signatureKeyPairConfig,
        HashAlgorithmsEnum $jwkThumbprintHashAlgo = HashAlgorithmsEnum::SHA_256,
    ): SignatureKeyPair {
        $publicKeyJwkDecorator = $this->jwk->jwkDecoratorFactory()->fromPkcs1Or8Key(
            $signatureKeyPairConfig->getKeyPairConfig()->getPublicKeyString(),
            additionalData: [
                ClaimsEnum::Use->value => PublicKeyUseEnum::Signature->value,
                ClaimsEnum::Alg->value => $signatureKeyPairConfig->getSignatureAlgorithm()->value,
            ],
        );

        $keyId = $signatureKeyPairConfig->getKeyPairConfig()->getKeyId() ??
        $publicKeyJwkDecorator->jwk()->thumbprint($jwkThumbprintHashAlgo->phpName());

        $publicKeyJwkDecorator->addAdditionalData(ClaimsEnum::Kid->value, $keyId);

        // The password is read after the key, since an implementation can get both at once, and once only, since it can
        // ask for it.
        $privateKey = $signatureKeyPairConfig->getKeyPairConfig()->getPrivateKeyString();
        $privateKeyPassword = $signatureKeyPairConfig->getKeyPairConfig()->getPrivateKeyPassword();

        return new SignatureKeyPair(
            $signatureKeyPairConfig->getSignatureAlgorithm(),
            new KeyPair(
                $this->jwk->jwkDecoratorFactory()->fromPkcs1Or8Key(
                    $privateKey,
                    $privateKeyPassword,
                ),
                $publicKeyJwkDecorator,
                $keyId,
                $privateKeyPassword,
            ),
        );
    }
}
