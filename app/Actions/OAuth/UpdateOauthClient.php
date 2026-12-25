<?php

namespace App\Actions\OAuth;

use App\Models\Permission;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;

class UpdateOauthClient
{
    /**
     * Replace a client's return addresses and the permission people need to sign in to it.
     *
     * Addresses the client already has are always accepted, so that one added
     * under older rules doesn't block other changes.
     *
     * @param  string[]  $redirectUris
     * @param  string|null  $requiredPermission  Null lets everyone in.
     *
     * @throws ValidationException
     */
    public function update(Client $client, array $redirectUris, ?string $requiredPermission): void
    {
        $redirectUris = array_values(array_unique($redirectUris));

        Validator::make([
            'redirect_uris' => $redirectUris,
            'required_permission' => $requiredPermission,
        ], [
            'redirect_uris' => ['required', 'array'],
            'redirect_uris.*' => Rule::forEach(fn (?string $address) => in_array($address, $client->redirect_uris, true) ? [] : ['required', 'string', 'url:https']),
            'required_permission' => $requiredPermission === null ? [] : ['required', 'string', Rule::exists(Permission::class, 'name')],
        ], [
            'redirect_uris.required' => 'The client needs at least one return address.',
            'redirect_uris.*' => '[:input] is not an https:// address.',
            'required_permission.required' => 'Choose a permission, or none to let everyone in.',
            'required_permission.exists' => 'Permission [:input] not found.',
        ])->validate();

        $client->redirect_uris = $redirectUris;
        $client->required_permission = $requiredPermission;
        $client->save();
    }
}
