<?php

/**
 * Plugin Name: Ludoistic login relay
 * Plugin URI: https://github.com/istic/Alchemistic/tree/main/contrib/wordpress
 * Description: Lets every site on the network sign in and out with the main site's return address, so Alchemistic only needs to know one.
 *
 * Goes in wp-content/mu-plugins. Works with OpenID Connect Generic.
 *
 * Maintained as contrib/wordpress/ludoistic-login-relay.php in
 * https://github.com/istic/Alchemistic, so make changes there and copy them to
 * WordPress. Setup is explained in that repository's docs/oauth-clients.md:
 * https://github.com/istic/Alchemistic/blob/main/docs/oauth-clients.md#wordpress-ludoistic
 *
 * Alchemistic sends everyone back to the main site. The main site looks up
 * which site the sign-in started on and passes the person on to it, where the
 * plugin finishes and checks the sign-in as usual.
 * Logging out comes back the same way.
 */
if (! defined('ABSPATH') || ! is_multisite()) {
    return;
}

/** Give Alchemistic the main site's return address, whichever site this is. */
add_filter('openid-connect-generic-redirect-uri', function (): string {
    return get_admin_url(get_main_site_id(), 'admin-ajax.php?action=openid-connect-authorize');
});

/** Remember which site a sign-in started on. */
add_filter('openid-connect-generic-new-state-value', function (array $stateValue): array {
    if (! is_main_site()) {
        set_site_transient('ludoistic_login_'.array_key_first($stateValue), get_current_blog_id(), HOUR_IN_SECONDS);
    }

    return $stateValue;
});

/**
 * Let people stay signed in on a site with its own domain.
 *
 * WordPress ties its cookies to the network's domain, which browsers refuse
 * anywhere else, so on other domains even password sign-in fails.
 */
add_action('muplugins_loaded', function (): void {
    $networkDomain = get_network()->cookie_domain;
    $siteDomain = get_site()->domain;

    if (! defined('COOKIE_DOMAIN') && $siteDomain !== $networkDomain && ! str_ends_with($siteDomain, '.'.$networkDomain)) {
        define('COOKIE_DOMAIN', false);
    }
});

/** Pass the person on, before the plugin handles the request at priority 10. */
function ludoistic_relay_login(): void
{
    $state = $_GET['state'] ?? '';

    if (! is_main_site() || ! is_string($state) || ! preg_match('/^[a-f0-9]{32}$/', $state)) {
        return;
    }

    $siteId = (int) get_site_transient('ludoistic_login_'.$state);

    if (! $siteId || ! get_site($siteId)) {
        return;
    }

    delete_site_transient('ludoistic_login_'.$state);
    nocache_headers();
    wp_redirect(add_query_arg(urlencode_deep(wp_unslash($_GET)), get_admin_url($siteId, 'admin-ajax.php')));
    exit;
}
add_action('wp_ajax_openid-connect-authorize', 'ludoistic_relay_login', 1);
add_action('wp_ajax_nopriv_openid-connect-authorize', 'ludoistic_relay_login', 1);

/** Come back from logging out by way of the main site too, after the plugin sets the address at priority 99. */
add_filter('logout_redirect', function (string $url): string {
    if (is_main_site() || ! str_contains($url, 'post_logout_redirect_uri=')) {
        return $url;
    }

    $returnAddress = get_admin_url(get_main_site_id(), 'admin-ajax.php?action=ludoistic-logged-out&site='.get_current_blog_id());

    return add_query_arg('post_logout_redirect_uri', rawurlencode($returnAddress), $url);
}, 100);

/** Pass someone who has logged out on to the front page of the site they left. */
function ludoistic_relay_logout(): void
{
    $siteId = $_GET['site'] ?? '';
    $siteId = is_string($siteId) && ctype_digit($siteId) && get_site((int) $siteId) ? (int) $siteId : get_main_site_id();

    nocache_headers();
    wp_redirect(get_home_url($siteId, '/'));
    exit;
}
add_action('wp_ajax_ludoistic-logged-out', 'ludoistic_relay_logout');
add_action('wp_ajax_nopriv_ludoistic-logged-out', 'ludoistic_relay_logout');
