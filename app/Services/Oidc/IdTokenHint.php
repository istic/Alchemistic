<?php

namespace App\Services\Oidc;

use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use Throwable;

/**
 * An id_token that an app sends back to say who it wants to log out.
 */
class IdTokenHint
{
    private function __construct(public readonly string $userId, public readonly string $clientId) {}

    /**
     * Read an id_token we issued. Its age doesn't matter, because people log
     * out long after the token has expired.
     */
    public static function parse(mixed $token): ?self
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $idToken = (new Parser(new JoseEncoder))->parse($token);
        } catch (Throwable) {
            return null;
        }

        $isOurs = $idToken instanceof UnencryptedToken && (new Validator)->validate(
            $idToken,
            new SignedWith(new Sha256, InMemory::plainText(OidcKey::publicKeyPem())),
            new IssuedBy(config('app.url')),
        );

        $userId = $isOurs ? $idToken->claims()->get('sub') : null;
        $clientId = $isOurs ? ($idToken->claims()->get('aud')[0] ?? null) : null;

        return $userId && $clientId ? new self($userId, $clientId) : null;
    }
}
