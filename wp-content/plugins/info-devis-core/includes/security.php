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

/* ── Cookies d'authentification : HttpOnly + Secure (HTTPS) + SameSite=Lax ──
 * LOT2 (03/11/2026). WordPress pose HttpOnly et Secure (si HTTPS) mais pas
 * SameSite : on reprend la pose des cookies pour l'ajouter (protection CSRF
 * complémentaire aux nonces). La déconnexion (effacement) reste gérée par WP.
 */
function idc_set_cookie_samesite(string $name, string $value, int $expire, string $path, bool $secure): void
{
    setcookie($name, $value, [
        'expires'  => $expire,
        'path'     => $path,
        'domain'   => COOKIE_DOMAIN ?: '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
add_action('set_auth_cookie', static function (string $auth_cookie, int $expire, int $expiration, int $user_id, string $scheme): void {
    $secure = ($scheme === 'secure_auth');
    $name   = $secure ? SECURE_AUTH_COOKIE : AUTH_COOKIE;
    idc_set_cookie_samesite($name, $auth_cookie, $expire, PLUGINS_COOKIE_PATH, $secure);
    idc_set_cookie_samesite($name, $auth_cookie, $expire, ADMIN_COOKIE_PATH, $secure);
}, 10, 5);
add_action('set_logged_in_cookie', static function (string $logged_in_cookie, int $expire, int $expiration, int $user_id, string $scheme, string $token): void {
    $secure = is_ssl();
    idc_set_cookie_samesite(LOGGED_IN_COOKIE, $logged_in_cookie, $expire, COOKIEPATH, $secure);
    if (COOKIEPATH !== SITECOOKIEPATH) {
        idc_set_cookie_samesite(LOGGED_IN_COOKIE, $logged_in_cookie, $expire, SITECOOKIEPATH, $secure);
    }
}, 10, 6);
// WordPress ne repose pas ses propres cookies (sinon ils écraseraient les nôtres sans SameSite),
// sauf lors de la déconnexion (wp_clear_auth_cookie : scheme vide) où l'effacement natif est conservé.
add_filter('send_auth_cookies', static function (bool $send, int $expire, int $expiration, int $user_id, string $scheme): bool {
    return $scheme === '' ? $send : false;
}, 10, 5);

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
/* ── LOT3 (04/11/2026) : erreurs PHP jamais affichées aux visiteurs ───────
 * WordPress ne force display_errors=0 que pour AJAX/REST/XML-RPC quand WP_DEBUG
 * est faux ; sur une page classique, le php.ini du serveur s'applique (WAMP :
 * display_errors=On) et une simple notice révèle chemins et versions.
 */
if (!defined('WP_DEBUG') || !WP_DEBUG) {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
}

/* ── LOT3 : médiathèque REST — les justificatifs KYC n'y apparaissent jamais ──
 * /wp-json/wp/v2/media liste les médias « inherit » sans parent lisible ; les
 * documents privés (marqués _idc_private_document) en sont exclus, pour tout
 * le monde (l'équipe les consulte par le visualiseur contrôlé idc_document_view).
 */
add_filter('rest_attachment_query', static function (array $args): array {
    $args['meta_query'] = array_merge((array) ($args['meta_query'] ?? []), [[
        'key'     => '_idc_private_document',
        'compare' => 'NOT EXISTS',
    ]]);
    return $args;
});
add_filter('rest_prepare_attachment', static function ($response, $post) {
    if (get_post_meta($post->ID, '_idc_private_document', true)) {
        return new WP_Error('rest_forbidden', 'Document privé.', ['status' => 403]);
    }
    return $response;
}, 10, 2);

/* ── LOT3 : CSP en mode rapport (préparation d'une politique stricte) ────────
 * La CSP active reste minimale (frame-ancestors / base-uri / object-src) ; une
 * politique complète est émise en Report-Only pour mesurer, sans rien casser,
 * ce que bloquerait son activation (LOT15 : passage en mode strict après tests).
 */
add_action('send_headers', static function (): void {
    if (headers_sent()) {
        return;
    }
    header("Content-Security-Policy-Report-Only: default-src 'self'; script-src 'self' 'unsafe-inline' https://www.googletagmanager.com https://js.stripe.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self' https://www.google-analytics.com https://api.stripe.com; frame-src https://js.stripe.com https://checkout.stripe.com; form-action 'self' https://checkout.stripe.com; frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
}, 20);

// Endpoints REST d'utilisateurs fermés aux visiteurs non connectés.
add_filter('rest_endpoints', static function (array $endpoints): array {
    if (!is_user_logged_in()) {
        unset($endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $endpoints;
});
