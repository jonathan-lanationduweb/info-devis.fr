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
