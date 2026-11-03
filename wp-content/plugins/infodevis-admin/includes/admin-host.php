<?php
/**
 * InfoDevis Admin — séparation d'hôte « site public / administration » (LOT2, 03/11/2026).
 *
 * Cible : https://info-devis.fr (public) et https://admin.info-devis.fr (administration),
 * servis par LE MÊME WordPress (un seul code, une seule base, un seul jeu de comptes).
 *
 * Activation : définir IDA_ADMIN_HOST dans wp-config.php (ex. 'admin.info-devis.fr').
 * Tant que la constante est absente, rien ne change (l'admin reste sous /infodevis-admin/).
 *
 * Comportement quand IDA_ADMIN_HOST est défini :
 *  - Sur l'hôte admin : seules les zones d'administration sont servies
 *    (/infodevis-admin/, /wp-admin/, /wp-login.php, /wp-json/, /wp-cron.php, assets).
 *    Toute autre URL renvoie vers le site public. En-tête X-Robots-Tag: noindex.
 *    Les URL générées (REST, wp-admin, connexion, déconnexion, application) pointent
 *    sur l'hôte admin, pour rester en même origine (nonces et cookies conservés,
 *    aucun CORS).
 *  - Sur l'hôte public : /infodevis-admin/ redirige vers l'hôte admin ; les écrans
 *    /wp-admin/ (hors admin-ajax.php / admin-post.php) ne sont plus servis (404).
 *    wp-login.php reste disponible : les clients et artisans s'y connectent via
 *    /connexion/.
 *  - Cookies : WordPress pose ses cookies sur l'hôte courant (COOKIE_DOMAIN non
 *    défini) → la session de l'équipe sur l'hôte admin est isolée du site public.
 *
 * Prérequis hébergement : voir docs/securite/lot2-securisation-acces.md (vhost /
 * ServerAlias vers le même répertoire, certificat TLS pour le sous-domaine).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Hôte d'administration configuré (vide = fonctionnalité inactive). */
function ida_admin_host(): string
{
    return defined('IDA_ADMIN_HOST') ? strtolower(trim((string) IDA_ADMIN_HOST)) : '';
}

/** Hôte de la requête courante (sans port). */
function ida_request_host(): string
{
    $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return preg_replace('/:\d+$/', '', $h) ?? $h;
}

/** Hôte du site public (depuis WP_HOME / home_url). */
function ida_public_host(): string
{
    return strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
}

function ida_is_admin_host(): bool
{
    $admin = ida_admin_host();
    return $admin !== '' && ida_request_host() === $admin;
}

/** Remplace l'hôte d'une URL par l'hôte admin (schéma conservé). */
function ida_to_admin_host(string $url): string
{
    $admin = ida_admin_host();
    if ($admin === '' || $url === '') {
        return $url;
    }
    $parts = wp_parse_url($url);
    if (empty($parts['host'])) {
        return $url;
    }
    return preg_replace('#^(https?://)' . preg_quote($parts['host'], '#') . '#i', '$1' . $admin, $url, 1) ?? $url;
}

/** Chemin de requête relatif à l'installation. */
function ida_request_path(): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $base = rtrim((string) parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    return $path === '' ? '/' : $path;
}

/** Zones autorisées sur l'hôte admin. */
function ida_admin_host_allowed_path(string $path): bool
{
    $allowed = [
        '/' . IDA_APP_SLUG,
        '/wp-admin',
        '/wp-login.php',
        '/wp-json',
        '/wp-cron.php',
        '/wp-content',
        '/wp-includes',
        '/index.php',       // ?rest_route=…
        '/favicon.ico',
        '/robots.txt',
    ];
    foreach ($allowed as $prefix) {
        if ($path === $prefix || str_starts_with($path, $prefix . '/') || str_starts_with($path, $prefix . '?')) {
            return true;
        }
    }
    return false;
}

if (ida_admin_host() !== '') {

    /* ── URL générées : rester sur l'hôte admin quand on y est ───────────── */
    add_filter('rest_url', static fn($url) => ida_is_admin_host() ? ida_to_admin_host((string) $url) : $url, 20);
    add_filter('admin_url', static fn($url) => ida_is_admin_host() ? ida_to_admin_host((string) $url) : $url, 20);
    add_filter('login_url', static fn($url) => ida_is_admin_host() ? ida_to_admin_host((string) $url) : $url, 20);
    add_filter('logout_url', static fn($url) => ida_is_admin_host() ? ida_to_admin_host((string) $url) : $url, 20);
    add_filter('lostpassword_url', static fn($url) => ida_is_admin_host() ? ida_to_admin_host((string) $url) : $url, 20);
    add_filter('ida_app_url', static fn($url) => ida_to_admin_host((string) $url)); // l'app vit toujours sur l'hôte admin

    /* ── Hôte admin : périmètre restreint + noindex ──────────────────────── */
    add_action('init', static function (): void {
        if (!ida_is_admin_host()) {
            return;
        }
        if (!headers_sent()) {
            header('X-Robots-Tag: noindex, nofollow, noarchive');
        }
        $path = ida_request_path();
        if ($path === '/' || $path === '') {
            wp_safe_redirect(ida_app_url('/dashboard'));
            exit;
        }
        if (!ida_admin_host_allowed_path($path)) {
            // Contenu public demandé sur l'hôte admin → renvoyé sur le site public.
            wp_redirect(home_url($path), 302);
            exit;
        }
    }, 0);

    /* ── Hôte public : plus d'administration ─────────────────────────────── */
    add_action('init', static function (): void {
        if (ida_is_admin_host() || wp_doing_cron() || wp_doing_ajax()) {
            return;
        }
        $path = ida_request_path();
        if ($path === '/' . IDA_APP_SLUG || str_starts_with($path, '/' . IDA_APP_SLUG . '/')) {
            wp_redirect(ida_to_admin_host(home_url($path)), 302);
            exit;
        }
        if (str_starts_with($path, '/wp-admin/') && !preg_match('#^/wp-admin/(admin-ajax|admin-post)\.php$#', $path)) {
            status_header(404);
            nocache_headers();
            wp_die('Page introuvable.', 'Introuvable', ['response' => 404]);
        }
    }, 0);

    /* ── robots.txt de l'hôte admin ──────────────────────────────────────── */
    add_filter('robots_txt', static function ($output) {
        return ida_is_admin_host() ? "User-agent: *\nDisallow: /\n" : $output;
    }, 20);
}
