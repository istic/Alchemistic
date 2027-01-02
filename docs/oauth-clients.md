# Configuring a client to use Alchemistic as an OIDC provider

Alchemistic acts as an OpenID Connect provider for **first-party Istic
services only** — there is no self-service client registration, and only the
Authorization Code + PKCE grant (plus the refresh tokens it issues) is
supported. See `docs/superpowers/specs/2026-07-23-oauth-provider-design.md`
for the full design rationale.

## 1. Register the client

Clients are registered manually via Artisan on the Alchemistic server — there
is no admin UI or API for this.

```bash
php artisan passport:client
```

- Answer `no` to "Would you like to make this client confidential?" for an
  SPA, mobile app, or any client that can't safely keep a secret (this
  enables PKCE). Answer `yes` for a confidential server-side app and store
  the generated **Client Secret** securely — it is only shown once.
- Give the real redirect URI(s) for the consuming app when prompted (e.g.
  `https://example.istichosting.co.uk/auth/callback`). Multiple URIs can be
  comma-separated.
- Decline the device authorization flow prompt (not supported here).

Do **not** pass a `user:` owner to `ClientRepository` when creating the
client — that's what makes Passport treat it as first-party, which is what
lets it skip the consent screen (`App\Models\Passport\Client::skipsAuthorization()`).
The plain `passport:client` command above never sets an owner, so this is
automatic.

Note the **Client ID** printed at the end; the consuming app needs it.

To change the client later, or see its current settings, use `oauth:client`:

```bash
php artisan oauth:client <client-id> --add-redirect=https://example.com/callback
php artisan oauth:client <client-id> --remove-redirect=https://example.com/callback
php artisan oauth:client <client-id> --permission=helpdesk
```

`--permission` limits who can sign in. Anyone without that permission sees a
"You don't have access" page and never reaches the client. Admins always get
in. `--permission=none` lets everyone in, which is the default. The check
happens at sign-in, so it doesn't end sessions or tokens that already exist.
Services listed in `config/access.php` are the exception: taking away their
permission in Alchemistic signs the person out of them too.

## 2. Endpoints

| Endpoint | URL |
|---|---|
| Issuer | `https://alchemistic.example/` (i.e. `config('app.url')`) |
| Discovery document | `GET /.well-known/openid-configuration` |
| Authorization | `GET /oauth/authorize` |
| Token | `POST /oauth/token` |
| UserInfo | `GET` or `POST /oauth/userinfo` |
| JWKS | `GET /oauth/jwks` |

Most OIDC client libraries only need the discovery URL and the client
ID/secret — point the library's issuer/discovery config at
`/.well-known/openid-configuration` and it will resolve the rest.

## 3. Authorization request

Redirect the user to `/oauth/authorize` with:

| Parameter | Value |
|---|---|
| `client_id` | the Client ID from step 1 |
| `redirect_uri` | one of the client's registered redirect URIs |
| `response_type` | `code` |
| `scope` | `openid` at minimum; add `profile` and/or `email` as needed |
| `state` | random, per-request, checked on return |
| `code_challenge` | S256 hash of a random `code_verifier`, base64url-encoded, no padding |
| `code_challenge_method` | `S256` |
| `nonce` | optional; if supplied it's echoed back verbatim in the `id_token` |

Because the client is first-party, the user goes straight from login to the
redirect — there is no consent screen to click through.

## 4. Token exchange

```bash
curl -X POST https://alchemistic.example/oauth/token \
  -d grant_type=authorization_code \
  -d client_id=<client-id> \
  -d client_secret=<client-secret> \  # confidential clients only
  -d redirect_uri=<redirect-uri> \
  -d code=<code-from-redirect> \
  -d code_verifier=<original-code-verifier>
```

Response:

```json
{
  "access_token": "...",
  "refresh_token": "...",
  "id_token": "...",
  "expires_in": 31536000
}
```

`id_token` is only present if `openid` was in the requested scope.

Refresh tokens are single-use: exchange one via `grant_type=refresh_token` +
`refresh_token=<token>`, and the old refresh token is revoked as soon as the
new pair is issued.

## 5. Claims

Both the `id_token` and `/oauth/userinfo` (called with the access token as a
Bearer token, requires the `openid` scope) return:

- `sub` — Alchemistic user id
- `name`, `email`, `email_verified`
- `preferred_username` — their username, which is their name in plain letters
  unless they chose another, for clients that create accounts. It can contain
  spaces and can change, so identify people by `sub`
- `permissions` — array of permission names (`$user->permissions()->pluck('name')`)
- `nonce` — only on the `id_token`, only if one was supplied at step 3

## 6. Verifying the id_token

The `id_token` is signed RS256. Fetch the public key either from
`/oauth/jwks` (standard JWKS format, keyed by `kid`) or via the discovery
document's `jwks_uri`. Any standard OIDC/JWT library can verify the
signature and decode the claims from this without further Alchemistic-specific
code.

## 7. Logging out

To log someone out of Alchemistic as well as your app, end your own session,
then send their browser to `/oauth/logout` (`end_session_endpoint` in the
discovery document) with:

- `id_token_hint` — the `id_token` you were given. It can have expired. Without
  it, or if someone else is logged in, Alchemistic asks before logging out
- `post_logout_redirect_uri` — where to send them afterwards. It must have the
  same scheme, domain and port as one of the client's redirect URIs, or they
  stay on an Alchemistic page that says they're logged out
- `state` — optional, added to that address when they return
- `client_id` — only needed without an `id_token_hint`

Other apps they're signed in to keep their own sessions.

## Grant types explicitly not supported

`client_credentials`, `password`, and `device_code` are all rejected by the
token endpoint (`unsupported_grant_type`), even though some are technically
wired up inside Passport/League's `AuthorizationServer`. If a client needs
machine-to-machine access rather than user SSO, this isn't the right
integration — talk to the Alchemistic maintainers.

## WordPress (Ludoistic)

Ludoistic's WordPress multisite signs people in with the
[OpenID Connect Generic](https://wordpress.org/plugins/daggerhart-openid-connect-generic/)
plugin. Alchemistic decides who can sign in, with the `ludoistic` permission.
Admins can also see and set what each person can do on each site, from
Alchemistic's Users page (step 5). WordPress keeps those roles, so they can be
changed there too.

1. Register a confidential client (step 1) called `Ludoistic`, with
   `https://ludoistic.com/wp-admin/admin-ajax.php?action=openid-connect-authorize`
   as its redirect URI, then limit it:

   ```bash
   php artisan oauth:client <client-id> --permission=ludoistic
   ```

   This is the only return address needed. The relay in the next step covers
   every other site, including ones with their own domain.

2. Copy [`ludoistic-login-relay.php`](../contrib/wordpress/ludoistic-login-relay.php)
   into WordPress's `wp-content/mu-plugins` folder, creating the folder if it
   isn't there. It loads by itself, with nothing to activate. It passes people
   back to the site they started on, for logging out too, and makes sign-in cookies work on sites
   with their own domain. Without it, only ludoistic.com can sign people in.

   If `wp-config.php` sets `COOKIE_DOMAIN`, remove that line, because it
   overrides the relay.

3. In WordPress's `wp-config.php`, above the "stop editing" line, add these
   settings, which apply to every site:

   ```php
   define( 'OIDC_CLIENT_ID', '<client-id>' );
   define( 'OIDC_CLIENT_SECRET', '<client-secret>' );
   define( 'OIDC_CLIENT_SCOPE', 'openid profile email' );
   define( 'OIDC_ISSUER', 'https://alchemistic.example' );
   define( 'OIDC_ENDPOINT_LOGIN_URL', 'https://alchemistic.example/oauth/authorize' );
   define( 'OIDC_ENDPOINT_TOKEN_URL', 'https://alchemistic.example/oauth/token' );
   define( 'OIDC_ENDPOINT_USERINFO_URL', 'https://alchemistic.example/oauth/userinfo' );
   define( 'OIDC_ENDPOINT_JWKS_URL', 'https://alchemistic.example/oauth/jwks' );
   define( 'OIDC_ENDPOINT_LOGOUT_URL', 'https://alchemistic.example/oauth/logout' );
   define( 'OIDC_LINK_EXISTING_USERS', 1 );
   define( 'OIDC_REDIRECT_USER_BACK', 1 );
   ```

   `OIDC_ISSUER` must match `issuer` in the discovery document exactly.

   To skip WordPress's own login page, also set `OIDC_LOGIN_TYPE` to `'auto'`.
   Nobody can use a WordPress password while that's set, so change it to
   `'button'` if Alchemistic is ever unavailable.

4. Install the plugin for the whole network:

   ```bash
   wp plugin install daggerhart-openid-connect-generic --activate-network
   ```

5. To manage site roles from Alchemistic, copy
   [`alchemistic-access.php`](../contrib/wordpress/alchemistic-access.php) into
   `wp-content/mu-plugins` as well. Generate a secret with
   `openssl rand -hex 32`, and add it to `wp-config.php`:

   ```php
   define( 'ALCHEMISTIC_API_SECRET', '<secret>' );
   ```

   Then set `LUDOISTIC_API_SECRET` to the same value in Alchemistic's
   environment. Nothing about site roles appears in Alchemistic until that's
   set. Anyone with the secret can make themselves an administrator of any
   site, so treat it like a password.

Taking away `ludoistic` ends their WordPress sessions but keeps their roles, in
case they get it back. If they have a WordPress password or application password
it still works, so remove those in WordPress too.

Giving someone a role creates their WordPress account if they don't have one,
so they can be set up before they first sign in. It also adds them to the main
site as a Subscriber. Network admins can do everything on every site whatever
their roles say, and can only be changed in WordPress.

Alchemistic's own Ludoistic links go to `wp-login.php?force_redirect=1`, which
starts the sign-in straight away whatever `OIDC_LOGIN_TYPE` is, so people who are
logged in to Alchemistic arrive at My Sites on the main site. The address is
`services.ludoistic.login_url` in `config/services.php`. Someone new is added to
the main site by signing in this way. Someone who first signed in on another site
isn't, and sees an error with their sites listed under it until they're given a
role on the main site.

An existing WordPress account is linked the first time its owner signs in, if
it has the same email address and Alchemistic has verified that address. After
that people are recognised by `sub`, so changing the address in Alchemistic
doesn't affect sign-in, but WordPress keeps the old address. Someone new
becomes a Subscriber on the first site they sign in to, and has to be given a
role on any others. Until then, those sites sign them in but show an error
in place of the dashboard.
