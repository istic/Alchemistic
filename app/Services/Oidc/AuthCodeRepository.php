<?php

namespace App\Services\Oidc;

use App\Exceptions\ClientAccessDenied;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\AuthCodeRepository as PassportAuthCodeRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;

/**
 * Stashes the `nonce` query parameter from the /oauth/authorize request
 * against the newly-minted auth code's identifier, so it can be retrieved
 * and echoed back into the id_token once the code is redeemed at /oauth/token
 * (see AuthCodeIdDecrypter and NonceStore).
 *
 * Also turns away people who lack the permission a client needs. Every sign-in
 * has to pass through here to get a code, whatever its request looks like.
 */
class AuthCodeRepository extends PassportAuthCodeRepository
{
    public function __construct(private readonly Request $request) {}

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $this->ensureUserMayUseClient($authCodeEntity);

        parent::persistNewAuthCode($authCodeEntity);

        $nonce = $this->request->query('nonce');

        if (is_string($nonce) && $nonce !== '') {
            NonceStore::put($authCodeEntity->getIdentifier(), $nonce);
        }
    }

    private function ensureUserMayUseClient(AuthCodeEntityInterface $authCodeEntity): void
    {
        $client = Passport::client()->newQuery()->findOrFail($authCodeEntity->getClient()->getIdentifier());

        if ($client->required_permission === null) {
            return;
        }

        $user = User::query()->findOrFail($authCodeEntity->getUserIdentifier());

        if (! $user->hasPermission($client->required_permission)) {
            throw new ClientAccessDenied($client->name);
        }
    }
}
