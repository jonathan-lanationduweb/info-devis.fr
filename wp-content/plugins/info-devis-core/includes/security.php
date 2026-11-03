<?php
/**
 * Info Devis Core — durcissement de session.
 *
 * Durée de session limitée à 1 heure : l'utilisateur connecté est
 * automatiquement déconnecté au bout d'une heure (y compris « se souvenir de
 * moi »), ce qui réduit la fenêtre d'exploitation d'un cookie volé.
 */

if (!defined('ABSPATH')) {
    exit;
}

const IDC_SESSION_TTL = HOUR_IN_SECONDS; // 3600 s = 1 h

/** Durée de validité du cookie d'authentification. */
add_filter('auth_cookie_expiration', static function (int $length, int $user_id, bool $remember): int {
    return IDC_SESSION_TTL;
}, 10, 3);

/* ── En-têtes de sécurité HTTP (front + admin) ─────────────────────────── */
function idc_send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    // Protections de base appliquées PARTOUT (front, SPA admin, wp-admin).
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), camera=(), microphone=(), interest-cohort=()');
    // CSP minimale et sûre : verrouille le cadrage, la base et les plugins,
    // SANS restreindre scripts/styles/images (pas de casse de rendu ni des CDN
    // Stripe/Google Fonts). Une CSP complète (script-src/style-src) devra être
    // ajoutée et testée page par page au déploiement (cf. plan de production).
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    // COOP et HSTS ne sont pertinents qu'en HTTPS (production).
    if (is_ssl()) {
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
add_action('send_headers', 'idc_send_security_headers');   // front + endpoints publics
add_action('admin_init', 'idc_send_security_headers', 0);  // wp-admin (headers pas encore envoyés)

/* ── Masquer la version de WordPress (réduction de surface) ────────────── */
remove_action('wp_head', 'wp_generator');
add_filter('the_generator', '__return_empty_string');

/* ── Désactiver XML-RPC et les pingbacks (vecteurs d'attaque classiques) ── */
add_filter('xmlrpc_enabled', '__return_false');
add_filter('wp_headers', static function (array $headers): array {
    unset($headers['X-Pingback']);
    return $headers;
});
// Correctif LOT1 (03/11/2026) : `xmlrpc_enabled=false` ne coupe que les méthodes
// authentifiées ; system.listMethods répondait encore. Aucune méthode n'est exposée
// (le site n'utilise ni Jetpack ni client XML-RPC). Doublé d'un refus Apache dans .htaccess.
add_filter('xmlrpc_methods', '__return_empty_array');

/* ── Bloquer l'énumération des utilisateurs ────────────────────────────── */
// Correctif LOT1 (03/11/2026) : l'ancienne garde (template_redirect + !is_author())
// était devancée par la redirection canonique de WordPress, qui transformait
// ?author=1 en /author/<login>/ et révélait l'identifiant de l'administrateur.
// 1) ?author=N / ?author_name=… : traité dès parse_request (avant redirect_canonical).
add_action('parse_request', static function (): void {
    if (is_admin() || wp_doing_ajax() || is_user_logged_in()) {
        return;
    }
    if (isset($_GET['author']) || isset($_GET['author_name'])) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
});
// 2) Archives d'auteur (/author/<login>/) : aucune archive publique — les
//    identifiants de connexion n'ont pas à être devinables depuis le front.
add_action('template_redirect', static function (): void {
    if (is_author() && !is_user_logged_in()) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 0);
// 3) Sitemap Yoast : pas de sitemap des auteurs (il listait /author/<login>/).
add_filter('wpseo_sitemap_exclude_author', '__return_empty_array');
add_filter('wpseo_sitemap_index_links', static function (array $links): array {
    return array_values(array_filter($links, static fn($l) => !str_contains((string) ($l['loc'] ?? ''), 'author-sitemap')));
});
// Endpoints REST d'utilisateurs fermés aux visiteurs non connectés.
add_filter('rest_endpoints', static function (array $endpoints): array {
    if (!is_user_logged_in()) {
        unset($endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $endpoints;
});
