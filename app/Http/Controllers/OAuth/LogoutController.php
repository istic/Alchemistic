<?php

namespace App\Http\Controllers\OAuth;

use App\Livewire\Actions\Logout;
use App\Services\Oidc\IdTokenHint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

/**
 * Lets an app log someone out of Alchemistic (OpenID Connect RP-Initiated Logout).
 */
class LogoutController
{
    public function show(Request $request, Logout $logout): RedirectResponse|View
    {
        $hint = IdTokenHint::parse($request->query('id_token_hint'));
        $clientId = $hint->clientId ?? $request->query('client_id');

        abort_if($request->filled('client_id') && $request->query('client_id') !== $clientId, 400, 'client_id does not match id_token_hint.');

        if ($request->user() && $hint?->userId !== (string) $request->user()->getKey()) {
            return view('oauth.logout', [
                'fields' => array_filter([
                    'client_id' => $clientId,
                    'post_logout_redirect_uri' => $request->query('post_logout_redirect_uri'),
                    'state' => $request->query('state'),
                ], is_string(...)),
            ]);
        }

        return $this->finish($request, $logout, $clientId);
    }

    public function confirm(Request $request, Logout $logout): RedirectResponse|View
    {
        return $this->finish($request, $logout, $request->input('client_id'));
    }

    private function finish(Request $request, Logout $logout, mixed $clientId): RedirectResponse|View
    {
        if ($request->user()) {
            $logout();
        }

        $address = $this->returnAddress($clientId, $request->input('post_logout_redirect_uri'));

        if ($address === null) {
            return view('oauth.logged-out');
        }

        $state = $request->input('state');

        if (is_string($state) && $state !== '') {
            $address .= (str_contains($address, '?') ? '&' : '?').http_build_query(['state' => $state]);
        }

        return redirect()->away($address);
    }

    /**
     * The address to return to, if it's on a domain the app has registered.
     */
    private function returnAddress(mixed $clientId, mixed $address): ?string
    {
        if (! is_string($address) || ! Str::isUuid($clientId)) {
            return null;
        }

        $client = Passport::client()->newQuery()->find($clientId);
        $origin = $this->origin($address);

        if (! $client instanceof Client || $client->revoked || $origin === null) {
            return null;
        }

        return in_array($origin, array_map($this->origin(...), $client->redirect_uris), true) ? $address : null;
    }

    /**
     * The scheme, domain and port, or null for anything a browser might read differently.
     */
    private function origin(string $address): ?string
    {
        $parts = preg_match('/[\s\\\\#[:cntrl:]]/', $address) ? false : parse_url($address);

        if (! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return strtolower("{$parts['scheme']}://{$parts['host']}").(isset($parts['port']) ? ":{$parts['port']}" : '');
    }
}
