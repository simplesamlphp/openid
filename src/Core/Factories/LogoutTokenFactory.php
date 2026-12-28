<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Core\Factories;

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Core\LogoutToken;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;

class LogoutTokenFactory extends ParsedJwsFactory
{
    public function fromToken(string $token): LogoutToken
    {
        return new LogoutToken(
            $this->jwsDecoratorBuilder->fromToken($token),
            $this->jwsVerifierDecorator,
            $this->jwksDecoratorFactory,
            $this->jwsSerializerManagerDecorator,
            $this->timestampValidationLeeway,
            $this->helpers,
            $this->claimFactory,
        );
    }


    /**
     * @param array<non-empty-string,mixed> $payload The one of another Logout Token can be given as it is.
     * @param array<non-empty-string,mixed> $header
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromData(
        JwkDecorator $signingKey,
        SignatureAlgorithmEnum $signatureAlgorithm,
        array $payload,
        array $header,
    ): LogoutToken {
        $events = $payload[ClaimsEnum::Events->value] ?? null;
        $events = $events instanceof \stdClass ? (array)$events : $events;

        $event = is_array($events) ? $events[LogoutToken::EVENT] ?? null : null;

        // The event is a JSON object, and mostly an empty one. In the payload of a token it is an array, which would be
        // one in JSON too if it is a list.
        if (is_array($events) && is_array($event) && array_is_list($event)) {
            $payload[ClaimsEnum::Events->value] = [...$events, LogoutToken::EVENT => (object)$event];
        }

        return new LogoutToken(
            $this->jwsDecoratorBuilder->fromData(
                $signingKey,
                $signatureAlgorithm,
                $payload,
                $header,
            ),
            $this->jwsVerifierDecorator,
            $this->jwksDecoratorFactory,
            $this->jwsSerializerManagerDecorator,
            $this->timestampValidationLeeway,
            $this->helpers,
            $this->claimFactory,
        );
    }
}
