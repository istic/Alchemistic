<?php

/**
 * Plugin Name: Alchemistic site access
 * Plugin URI: https://github.com/istic/Alchemistic/tree/main/contrib/wordpress
 * Description: Lets Alchemistic see and set what people can do on each site on the network.
 *
 * Goes in wp-content/mu-plugins. Needs ALCHEMISTIC_API_SECRET in wp-config.php.
 * Works with OpenID Connect Generic.
 *
 * Maintained as contrib/wordpress/alchemistic-access.php in
 * https://github.com/istic/Alchemistic, so make changes there and copy them to
 * WordPress. Setup is explained in that repository's docs/oauth-clients.md:
 * https://github.com/istic/Alchemistic/blob/main/docs/oauth-clients.md#wordpress-ludoistic
 *
 * People are identified by "sub", their Alchemistic user id, which the sign-in
 * plugin saves against their account.
 */
if (! defined('ABSPATH') || ! is_multisite()) {
    return;
}

const ALCHEMISTIC_SUBJECT_KEY = 'openid-connect-generic-subject-identity';

add_action('rest_api_init', function (): void {
    if (! is_main_site()) {
        return;
    }

    $routes = [
        '/sites' => ['GET' => 'alchemistic_list_sites'],
        '/users/(?P<sub>\d+)/roles' => ['GET' => 'alchemistic_show_roles', 'POST' => 'alchemistic_set_role'],
        '/users/(?P<sub>\d+)/logout' => ['POST' => 'alchemistic_end_sessions'],
    ];

    foreach ($routes as $route => $methods) {
        foreach ($methods as $method => $callback) {
            register_rest_route('alchemistic/v1', $route, [
                'methods' => $method,
                'callback' => $callback,
                'permission_callback' => 'alchemistic_check_secret',
            ]);
        }
    }
});

/** Keep every answer, including refusals, out of caches. */
add_filter('rest_post_dispatch', function (WP_REST_Response $response, WP_REST_Server $server, WP_REST_Request $request): WP_REST_Response {
    if (str_starts_with($request->get_route(), '/alchemistic/v1')) {
        $response->header('Cache-Control', 'no-store');
    }

    return $response;
}, 10, 3);

function alchemistic_check_secret(WP_REST_Request $request): bool|WP_Error
{
    $secret = defined('ALCHEMISTIC_API_SECRET') ? (string) ALCHEMISTIC_API_SECRET : '';

    if ($secret !== '' && hash_equals($secret, (string) $request->get_header('X-Alchemistic-Secret'))) {
        return true;
    }

    return new WP_Error('alchemistic_unauthorised', 'The secret is missing or wrong.', ['status' => 401]);
}

function alchemistic_list_sites(): array
{
    $sites = get_sites(['number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0]);

    return array_map(fn (WP_Site $site): array => [
        'id' => (int) $site->blog_id,
        'name' => html_entity_decode((string) get_blog_option((int) $site->blog_id, 'blogname'), ENT_QUOTES),
        'url' => get_home_url((int) $site->blog_id, '/'),
    ], $sites);
}

function alchemistic_show_roles(WP_REST_Request $request): array|WP_Error
{
    $user = alchemistic_find_user($request['sub'], $request['email']);

    return is_wp_error($user) ? $user : alchemistic_roles_response($user);
}

function alchemistic_set_role(WP_REST_Request $request): array|WP_Error
{
    $siteId = (int) $request['site'];
    $role = $request['role'];
    $site = get_site($siteId);

    if ($role !== null && ! alchemistic_role_exists($role)) {
        return new WP_Error('alchemistic_unknown_role', 'WordPress has no such role.', ['status' => 400]);
    }

    if (! $site || $site->archived || $site->deleted || $site->spam) {
        return new WP_Error('alchemistic_unknown_site', 'That site no longer exists.', ['status' => 404]);
    }

    $user = alchemistic_find_user($request['sub'], $request['email']);

    if (is_wp_error($user)) {
        return $user;
    }

    if ($role === null) {
        if ($user) {
            remove_user_from_blog($user->ID, $siteId);
        }

        return alchemistic_roles_response($user);
    }

    $user ??= alchemistic_create_user($request);

    if (is_wp_error($user)) {
        return $user;
    }

    update_user_meta($user->ID, ALCHEMISTIC_SUBJECT_KEY, $request['sub']);

    $added = add_user_to_blog($siteId, $user->ID, $role);

    // Alchemistic's link opens My Sites on the main site, which turns away anyone not on it.
    if ($added === true && ! is_user_member_of_blog($user->ID, get_main_site_id())) {
        $added = add_user_to_blog(get_main_site_id(), $user->ID, 'subscriber');
    }

    return is_wp_error($added) ? alchemistic_refusal($added) : alchemistic_roles_response($user);
}

function alchemistic_end_sessions(WP_REST_Request $request): array|WP_Error
{
    $user = alchemistic_find_user($request['sub'], null);

    if ($user instanceof WP_User) {
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
    }

    return ['ended' => $user instanceof WP_User];
}

/**
 * Find someone's account by "sub", then by email address if one is given.
 * Only an address that Alchemistic has verified should be given.
 */
function alchemistic_find_user(string $sub, ?string $email): WP_User|WP_Error|null
{
    global $wpdb;

    // Older versions of the sign-in plugin put a site's prefix before the key.
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND meta_value = %s",
        '%'.$wpdb->esc_like(ALCHEMISTIC_SUBJECT_KEY),
        $sub,
    ));

    foreach ($rows as $row) {
        $user = $row->meta_value === $sub ? get_user_by('id', $row->user_id) : false;

        if ($user) {
            return $user;
        }
    }

    $user = $email ? get_user_by('email', $email) : false;

    if (! $user) {
        return null;
    }

    // The database treats some different addresses as equal, such as josé@ and jose@.
    if (strtolower($user->user_email) !== strtolower($email)) {
        return new WP_Error('alchemistic_similar_email', 'WordPress already has an account with a very similar email address.', ['status' => 409]);
    }

    if (alchemistic_is_linked($user)) {
        return new WP_Error('alchemistic_conflict', 'Their email address belongs to a WordPress account that is linked to someone else.', ['status' => 409]);
    }

    return $user;
}

/** Whether an account already belongs to someone in Alchemistic. */
function alchemistic_is_linked(WP_User $user): bool
{
    foreach (get_user_meta($user->ID) as $key => $values) {
        if (str_ends_with($key, ALCHEMISTIC_SUBJECT_KEY) && array_filter($values, fn ($value) => $value !== '')) {
            return true;
        }
    }

    return false;
}

/** Create an account the way the sign-in plugin would, so that it is ready when they first sign in. */
function alchemistic_create_user(WP_REST_Request $request): WP_User|WP_Error
{
    if (! is_email($request['email'])) {
        return new WP_Error('alchemistic_no_email', 'WordPress needs a valid email address to create their account.', ['status' => 400]);
    }

    $wanted = sanitize_user((string) $request['username'], true) ?: 'user-'.$request['sub'];
    $username = $wanted;

    for ($count = 2; username_exists($username); $count++) {
        $username = $wanted.$count;
    }

    $id = wp_insert_user([
        'user_login' => $username,
        'user_pass' => wp_generate_password(32, true, true),
        'user_email' => $request['email'],
        'display_name' => $request['name'] ?: $username,
        'nickname' => $request['name'] ?: $username,
        'role' => 'subscriber',
    ]);

    return is_wp_error($id) ? alchemistic_refusal($id) : get_user_by('id', $id);
}

function alchemistic_role_exists(mixed $role): bool
{
    return is_string($role) && wp_roles()->is_role($role);
}

/** WordPress's own errors have no status, which would make them look like a broken server. */
function alchemistic_refusal(WP_Error $error): WP_Error
{
    return new WP_Error('alchemistic_refused', wp_strip_all_tags($error->get_error_message()), ['status' => 409]);
}

/** @return array{roles: object} Each site's id and the role they have there. */
function alchemistic_roles_response(?WP_User $user): array
{
    $roles = [];

    foreach ($user ? get_blogs_of_user($user->ID) : [] as $site) {
        $role = array_values((new WP_User($user->ID, '', $site->userblog_id))->roles)[0] ?? null;

        if ($role !== null) {
            $roles[$site->userblog_id] = $role;
        }
    }

    return ['roles' => (object) $roles];
}
