<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\RequestObject;

use SimpleSAML\OpenID\Codebooks\ParamsEnum;
use SimpleSAML\OpenID\Exceptions\RequestObjectException;
use SimpleSAML\OpenID\Jws\ParsedJws;

/**
 * What the Request Objects of all specifications have in common.
 *
 * @see \SimpleSAML\Test\OpenID\RequestObject\NestedRequestObjectTest
 */
abstract class AbstractRequestObject extends ParsedJws
{
    /**
     * OpenID Connect Core 1.0 section 6.1 and RFC 9101 section 4: the parameters "request" and "request_uri" "MUST NOT
     * be included in Request Objects".
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\RequestObjectException
     */
    protected function validateForbiddenRequestObjectParams(): void
    {
        foreach ([ParamsEnum::Request, ParamsEnum::RequestUri] as $param) {
            if ($this->hasPayloadClaim($param->value)) {
                throw new RequestObjectException(
                    sprintf('Request Object must not contain %s.', $param->value),
                );
            }
        }
    }
}
