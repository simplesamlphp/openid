<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jws;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Core;
use SimpleSAML\OpenID\Core\IdToken;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\OpenIdException;
use SimpleSAML\OpenID\Jar;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jws;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\OAuth2;
use SimpleSAML\OpenID\OAuth2\Factories\JwtAccessTokenFactory;
use SimpleSAML\OpenID\VerifiableCredentials;

/**
 * A claim has the JSON type its specification gives it. Another one isn't cast: a nonce of true is not the nonce "1".
 */
#[CoversNothing]
final class ClaimTypesTest extends TestCase
{
    private const LOGOUT_EVENT = 'http://schemas.openid.net/event/backchannel-logout';


    private static ?string $key = null;


    /**
     * @param array<non-empty-string,mixed> $claims
     */
    private function build(ParsedJwsFactory $factory, array $claims): ParsedJws
    {
        if (is_null(self::$key)) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$key = $pem;
        }

        // Built as another kind of token, so that no factory makes a claim right.
        $token = (new Jws())->parsedJwsFactory()->fromData(
            (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key(self::$key),
            SignatureAlgorithmEnum::RS256,
            [
                'client_id' => 'client',
                'iss' => 'https://issuer.example.org/',
                'sub' => 'subject',
                'aud' => 'audience',
                'jti' => 'id',
                'iat' => time(),
                'exp' => time() + 60,
                'events' => [self::LOGOUT_EVENT => (object)[]],
                ...$claims,
            ],
            ['kid' => 'key', 'typ' => $factory instanceof JwtAccessTokenFactory ? 'at+jwt' : 'openid4vci-proof+jwt'],
        )->getToken();

        return $factory->fromToken($token);
    }


    /**
     * @return array<string,\SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory>
     */
    private static function factories(): array
    {
        return [
            'ID Token' => (new Core())->idTokenFactory(),
            'Logout Token' => (new Core())->logoutTokenFactory(),
            'Request Object' => (new Jar())->requestObjectFactory(),
            'key proof' => (new VerifiableCredentials())->openId4VciProofFactory(),
            'access token' => (new OAuth2())->jwtAccessTokenFactory(),
        ];
    }


    /**
     * @return \Iterator<string, array{non-empty-string, array<non-empty-string,mixed>, array<non-empty-string,mixed>}>
     */
    public static function wrongTypeProvider(): \Iterator
    {
        $audience = ['aud' => ['audience', 'other']];

        foreach (array_keys(self::factories()) as $token) {
            yield $token . ', a number in the audience' => [$token, $audience, ['aud' => ['audience', 1]]];
            yield $token . ', an object for the audience' => [$token, $audience, ['aud' => ['name' => 'audience']]];
            yield $token . ', an object like a list for the audience' => [
                $token,
                $audience,
                ['aud' => (object)['audience']],
            ];
        }

        foreach (['nonce', 'acr', 'azp', 'at_hash', 'c_hash'] as $claim) {
            yield 'ID Token, true for ' . $claim => ['ID Token', [$claim => '1'], [$claim => true]];
        }

        yield 'ID Token, a number in amr' => ['ID Token', ['amr' => ['1']], ['amr' => [1]]];
        yield 'ID Token, an object for amr' => ['ID Token', ['amr' => ['pwd']], ['amr' => ['name' => 'pwd']]];
        yield 'ID Token, an object like a list for amr' => [
            'ID Token',
            ['amr' => ['pwd']],
            ['amr' => (object)['pwd']],
        ];
        yield 'ID Token, a string for auth_time' => ['ID Token', ['auth_time' => 1], ['auth_time' => '1']];
        yield 'ID Token, an auth_time out of range' => ['ID Token', ['auth_time' => 1.5], ['auth_time' => 1e100]];

        foreach (['amr', 'groups', 'roles', 'entitlements'] as $claim) {
            yield 'access token, an object like a list for ' . $claim => [
                'access token',
                [$claim => ['value']],
                [$claim => (object)['value']],
            ];
        }

        yield 'Logout Token, true for sid' => ['Logout Token', ['sid' => '1'], ['sid' => true]];
        yield 'key proof, a number for nonce' => ['key proof', ['nonce' => '1'], ['nonce' => 1]];
        yield 'Request Object, a number for client_id' => [
            'Request Object',
            ['client_id' => '42'],
            ['client_id' => 42],
        ];

        // The names of the members make no difference.
        $event = ['events' => [self::LOGOUT_EVENT => (object)['value']]];
        $wrongEvents = ['null' => null, 'true' => true, 'an array' => [1], 'an empty array' => []];

        yield 'Logout Token, another event' => [
            'Logout Token',
            $event,
            ['events' => ['https://example.org/event' => (object)[]]],
        ];

        foreach ($wrongEvents as $name => $value) {
            yield 'Logout Token, ' . $name . ' for the event' => [
                'Logout Token',
                $event,
                ['events' => [self::LOGOUT_EVENT => $value]],
            ];
        }
    }


    /**
     * @param non-empty-string $token
     * @param array<non-empty-string,mixed> $rightClaims
     * @param array<non-empty-string,mixed> $wrongClaims
     */
    #[DataProvider('wrongTypeProvider')]
    public function testRefusesAClaimOfAnotherType(string $token, array $rightClaims, array $wrongClaims): void
    {
        $factory = self::factories()[$token];
        // It is the type which makes the difference.
        $this->build($factory, $rightClaims);

        $this->expectException(OpenIdException::class);

        // Not every token has its audience checked when it is built.
        $this->build($factory, $wrongClaims)->getAudience();
    }


    public function testThePayloadOfALogoutTokenMakesAnotherOne(): void
    {
        $factory = (new Core())->logoutTokenFactory();

        // The second one is an object too, with the name "0". The third one has a name no PHP object can have.
        foreach ([[], ['value'], ["\0name" => 'value']] as $event) {
            $claims = [
                'sid' => 'session',
                'events' => [self::LOGOUT_EVENT => array_is_list($event) ? (object)$event : $event],
            ];
            $payload = $this->build($factory, $claims)->getPayload();
            $this->assertSame([self::LOGOUT_EVENT => $event], $payload['events'] ?? null);

            $other = $factory->fromData(
                (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key((string)self::$key),
                SignatureAlgorithmEnum::RS256,
                $payload,
                ['kid' => 'key'],
            );

            $this->assertSame($payload, $other->getPayload());
            $this->assertSame($payload, $factory->fromToken($other->getToken())->getPayload());
        }

        // The events can be an object, with an array in it all the same.
        $events = (object)[self::LOGOUT_EVENT => []];
        $payload = $this->build($factory, ['sid' => 'session', 'events' => [self::LOGOUT_EVENT => (object)[]]])
            ->getPayload();
        $logoutToken = $factory->fromData(
            (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key((string)self::$key),
            SignatureAlgorithmEnum::RS256,
            [...$payload, 'events' => $events],
            ['kid' => 'key'],
        );
        $this->assertSame([self::LOGOUT_EVENT => []], $logoutToken->getEvents());
        $this->assertSame([], $events->{self::LOGOUT_EVENT});
    }


    public function testTheKeyOfASelfIssuedIdTokenIsAnyPublicKey(): void
    {
        $key = [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => 'f83OJ3D2xF1Bg8vub9tLe1gHMzV76e8Tus9uPHvRVEU',
            'y' => 'x_FEzRu9m36HLN_tue659LNpXW6pCyStikYjKIWI5a0',
            'key_ops' => ['verify'],
            'x5c' => ['MA=='],
        ];
        // RFC 7517 section 4: a member which is not understood is ignored.
        $idToken = $this->build((new Core())->idTokenFactory(), ['sub_jwk' => [...$key, 'key_source' => 'device']]);

        $this->assertInstanceOf(IdToken::class, $idToken);
        $this->assertSame($key, $idToken->getSubJwk());

        foreach (['key_ops', 'x5c'] as $member) {
            try {
                $this->build((new Core())->idTokenFactory(), ['sub_jwk' => [$member => (object)$key[$member]] + $key]);
                $this->fail('An object was taken for a list.');
            } catch (OpenIdException $openIdException) {
                $this->assertStringContainsString('sub_jwk.' . $member, $openIdException->getMessage());
            }
        }

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('JWK carries members which are not part of a public EC key');

        $this->build((new Core())->idTokenFactory(), ['sub_jwk' => [...$key, 'd' => 'secret']]);
    }
}
