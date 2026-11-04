<?php
/**
 * InfoDevis Admin — API « sécurité » (LOT2, 03/11/2026).
 *  - POST /admin/sessions/revoke-others : déconnecte toutes les autres sessions du compte courant.
 *  - GET  /admin/security/log           : journal des événements sensibles (administrateurs).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** POST /sessions/revoke-others */
function ida_rest_sessions_revoke_others(): array
{
    $uid = get_current_user_id();
    $manager = WP_Session_Tokens::get_instance($uid);
    $token   = wp_get_session_token();
    $before  = count($manager->get_all());
    $manager->destroy_others($token);
    if (function_exists('idc_security_log')) {
        idc_security_log('sessions_revoked', wp_get_current_user()->user_login, max(0, $before - 1) . ' session(s) fermée(s)');
    }
    return ['ok' => true, 'closed' => max(0, $before - 1)];
}

/** GET /security/log?limit=100 */
function ida_rest_security_log(WP_REST_Request $req): array
{
    $limit = max(1, min(300, (int) ($req->get_param('limit') ?: 100)));
    $rows  = function_exists('idc_security_log_read') ? idc_security_log_read($limit) : [];
    $labels = [
        'login_ok' => 'Connexion réussie', 'login_failed' => 'Échec de connexion', 'login_locked' => 'Blocage (tentatives)',
        'logout' => 'Déconnexion', 'mfa_ok' => '2FA validée', 'mfa_failed' => '2FA refusée',
        'register_blocked' => 'Inscription bloquée (quota)', 'user_registered' => 'Compte créé',
        'lostpassword_requested' => 'Mot de passe oublié', 'lostpassword_blocked' => 'Mot de passe oublié bloqué (quota)',
        'role_changed' => 'Rôle modifié', 'user_deleted' => 'Compte supprimé', 'sessions_revoked' => 'Sessions fermées',
        'backup_created' => 'Sauvegarde créée', 'backup_downloaded' => 'Sauvegarde téléchargée', 'backup_deleted' => 'Sauvegarde supprimée',
        'stripe_webhook_rejected' => 'Webhook Stripe rejeté (signature)', 'services_checked' => 'Contrôle des services externes',
    ];
    return [
        'rows' => array_map(static fn($e) => [
            'date'    => wp_date('Y-m-d H:i:s', (int) ($e['t'] ?? 0)),
            'event'   => (string) ($e['e'] ?? ''),
            'label'   => $labels[$e['e'] ?? ''] ?? (string) ($e['e'] ?? ''),
            'subject' => (string) ($e['s'] ?? ''),
            'ip'      => (string) ($e['ip'] ?? ''),
            'user_id' => (int) ($e['u'] ?? 0),
            'detail'  => (string) ($e['d'] ?? ''),
        ], $rows),
    ];
}

/* ── LOT4 : état des services externes ─────────────────────────────────── */

/** GET /services/status — états mémorisés (aucun appel sortant), jamais de secret. */
function ida_rest_services_status(): array
{
    return [
        'services'   => function_exists('idc_services_overview') ? idc_services_overview() : [],
        'stripe_log' => array_slice(array_reverse((array) get_option('idc_stripe_event_log', [])), 0, 10),
        'checked_at' => current_time('mysql'),
    ];
}

/**
 * POST /services/check — contrôles ACTIFS (appels sortants réels, bornés) :
 * Stripe (lecture du solde en lecture seule), SIRET (SIRET de référence de La Poste),
 * SMTP (ouverture de connexion TCP, sans envoi). Réservé aux administrateurs.
 */
function ida_rest_services_check(): array
{
    $results = [];

    // Stripe : GET /v1/balance = lecture seule, aucune écriture ni paiement.
    if (function_exists('idc_stripe_ready') && idc_stripe_ready()) {
        $r = idc_stripe_request('GET', 'balance');
        $results['stripe'] = is_wp_error($r)
            ? ['ok' => false, 'detail' => $r->get_error_message()]
            : ['ok' => true, 'detail' => 'API Stripe joignable (' . ($r['livemode'] ?? false ? 'LIVE' : 'TEST') . ')'];
    } else {
        $results['stripe'] = ['ok' => false, 'detail' => 'Clés absentes'];
    }

    // SIRET : requête réelle sur un SIRET public stable (siège de La Poste).
    if (function_exists('idc_siret_lookup')) {
        delete_transient('idc_siret_35600000000048');
        $v = idc_siret_lookup('35600000000048');
        $results['siret'] = ['ok' => in_array($v['statut'], ['verifie', 'ferme', 'introuvable'], true), 'detail' => idc_siret_human_message($v)];
    }

    // SMTP : connexion TCP seulement (3 s), sans envoi ni authentification.
    $host = defined('WPMS_SMTP_HOST') ? (string) WPMS_SMTP_HOST : '';
    $port = defined('WPMS_SMTP_PORT') ? (int) WPMS_SMTP_PORT : 25;
    if ($host !== '') {
        $errno = 0; $errstr = '';
        $fp = @fsockopen($host, $port, $errno, $errstr, 3);
        if ($fp) {
            $banner = trim((string) fgets($fp, 256));
            fclose($fp);
            $results['smtp'] = ['ok' => str_starts_with($banner, '220'), 'detail' => 'Connexion ' . $host . ':' . $port . ' OK' . ($banner ? ' (' . mb_substr($banner, 0, 60) . ')' : '')];
            if (function_exists('idc_service_record')) { idc_service_record('smtp', str_starts_with($banner, '220'), 'test de connexion'); }
        } else {
            $results['smtp'] = ['ok' => false, 'detail' => 'Injoignable (' . $host . ':' . $port . ') : ' . ($errstr ?: 'errno ' . $errno)];
            if (function_exists('idc_service_record')) { idc_service_record('smtp', false, 'connexion impossible'); }
        }
    } else {
        $results['smtp'] = ['ok' => false, 'detail' => 'Non configuré'];
    }

    if (function_exists('idc_security_log')) {
        idc_security_log('services_checked', wp_get_current_user()->user_login, implode(', ', array_map(static fn($k, $r) => $k . ':' . ($r['ok'] ? 'ok' : 'ko'), array_keys($results), $results)));
    }
    return ['results' => $results, 'services' => function_exists('idc_services_overview') ? idc_services_overview() : []];
}

/* Journal : opérations de sauvegarde (routes existantes de rest-settings.php, sans les modifier). */
add_filter('rest_request_after_callbacks', static function ($response, $handler, WP_REST_Request $request) {
    if (!function_exists('idc_security_log') || !str_starts_with($request->get_route(), '/idc/v1/admin/backups')) {
        return $response;
    }
    $ok = !($response instanceof WP_Error) && (!($response instanceof WP_REST_Response) || $response->get_status() < 400);
    $map = ['POST' => 'backup_created', 'GET' => str_ends_with($request->get_route(), '/download') ? 'backup_downloaded' : '', 'DELETE' => 'backup_deleted'];
    $event = $map[$request->get_method()] ?? '';
    if ($event !== '' && $ok) {
        idc_security_log($event, (string) ($request->get_param('file') ?? ''), 'par ' . wp_get_current_user()->user_login);
    }
    return $response;
}, 10, 3);
