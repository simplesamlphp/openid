<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Codebooks;

enum ClientAuthenticationMethodsEnum: string
{
    case ClientSecretBasic = 'client_secret_basic';

    case ClientSecretPost = 'client_secret_post';

    case ClientSecretJwt = 'client_secret_jwt';

    case PrivateKeyJwt = 'private_key_jwt';

    // draft-ietf-oauth-attestation-based-client-auth-07 section 13.4
    case AttestJwtClientAuth = 'attest_jwt_client_auth';

    case None = 'none';


    public function isNone(): bool
    {
        return $this === self::None;
    }


    public function isNotNone(): bool
    {
        return !$this->isNone();
    }
}
