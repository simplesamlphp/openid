<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\ValueAbstracts\Factories;

use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPairBag;
use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPairConfigBag;

/**
 * @see \SimpleSAML\Test\OpenID\ValueAbstracts\Factories\SignatureKeyPairBagFactoryTest
 */
class SignatureKeyPairBagFactory
{
    public function __construct(
        protected readonly SignatureKeyPairFactory $signatureKeyPairFactory = new SignatureKeyPairFactory(),
    ) {
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromConfig(
        #[\SensitiveParameter]
        SignatureKeyPairConfigBag $signatureKeyPairConfigBag,
    ): SignatureKeyPairBag {
        $signatureKeyPairs = [];

        // Not array_map(), whose frame in a trace would have the configurations, and the passwords in them.
        foreach ($signatureKeyPairConfigBag->getAll() as $signatureKeyPairConfig) {
            $signatureKeyPairs[] = $this->signatureKeyPairFactory->fromConfig($signatureKeyPairConfig);
        }

        return new SignatureKeyPairBag(...$signatureKeyPairs);
    }
}
