<?php
/**
 * Info Devis Core — état des services externes et appels HTTP résilients (LOT4, 04/11/2026).
 *
 * Un seul endroit pour :
 *  - appeler un service externe avec délai d'attente borné et UNE nouvelle tentative
 *    sur erreur réseau / 5xx / 429 (idc_remote_request) ;
 *  - mémoriser l'état de chaque service (dernier succès, dernière erreur, échecs
 *    consécutifs) sans jamais stocker de secret (idc_service_record / idc_services_status) ;
 *  - alimenter l'écran « État du système » et l'API /admin/services/status.
 *
 * Services suivis : stripe (API), stripe_webhook (réception), siret (API gouv),
 * smtp (envoi d'emails), cron (automatisations).
 */

if (!defined('ABSPATH')) {
    exit;
}

const IDC_SERVICES_OPTION = 'idc_services_status';

/** Lecture de l'état (toujours depuis la base : plusieurs requêtes écrivent en parallèle). */
function idc_services_status(): array
{
    wp_cache_delete(IDC_SERVICES_OPTION, 'options');
    $s = get_option(IDC_SERVICES_OPTION, []);
    return is_array($s) ? $s : [];
}

/**
 * Enregistre le résultat d'un appel.
 * @param string $service stripe | stripe_webhook | siret | smtp | cron
 * @param bool   $ok
 * @param string $detail  texte court, SANS secret ni donnée personnelle
 */
function idc_service_record(string $service, bool $ok, string $detail = ''): void
{
    $all = idc_services_status();
    $cur = $all[$service] ?? ['ok_count' => 0, 'ko_count' => 0, 'consecutive_failures' => 0];
    $now = current_time('mysql');
    $cur['last_check'] = $now;
    if ($ok) {
        $cur['last_ok']   = $now;
        $cur['ok_count']  = (int) ($cur['ok_count'] ?? 0) + 1;
        $cur['consecutive_failures'] = 0;
        $cur['last_detail'] = mb_substr(sanitize_text_field($detail), 0, 160);
    } else {
        $cur['last_error']    = $now;
        $cur['last_error_detail'] = mb_substr(sanitize_text_field($detail), 0, 160);
        $cur['ko_count']      = (int) ($cur['ko_count'] ?? 0) + 1;
        $cur['consecutive_failures'] = (int) ($cur['consecutive_failures'] ?? 0) + 1;
    }
    $all[$service] = $cur;
    update_option(IDC_SERVICES_OPTION, $all, false);
}

/**
 * Appel HTTP sortant résilient : délai borné, une nouvelle tentative après
 * 1 s sur erreur réseau, réponse 5xx ou 429 (jamais sur 4xx « normal »).
 * Retourne la réponse WordPress (array) ou WP_Error.
 */
function idc_remote_request(string $url, array $args = [], int $retries = 1)
{
    $args = array_merge(['timeout' => 10], $args);
    $attempt = 0;
    do {
        $r = wp_remote_request($url, $args);
        $code = is_wp_error($r) ? 0 : (int) wp_remote_retrieve_response_code($r);
        $retryable = is_wp_error($r) || $code >= 500 || $code === 429;
        if (!$retryable || $attempt >= $retries) {
            return $r;
        }
        $attempt++;
        sleep(1);
    } while (true);
}

/** Résumé humain d'un service pour l'interface (jamais de secret). */
function idc_service_summary(string $service): array
{
    $s = idc_services_status()[$service] ?? [];
    $last_ok  = $s['last_ok'] ?? '';
    $last_err = $s['last_error'] ?? '';
    $failures = (int) ($s['consecutive_failures'] ?? 0);
    $state = 'inconnu';
    if ($last_ok && (!$last_err || strtotime($last_ok) >= strtotime($last_err))) {
        $state = 'ok';
    } elseif ($last_err) {
        $state = $failures >= 3 ? 'erreur' : 'attention';
    }
    return [
        'state'      => $state,          // ok | attention | erreur | inconnu
        'last_ok'    => $last_ok,
        'last_error' => $last_err,
        'error'      => (string) ($s['last_error_detail'] ?? ''),
        'detail'     => (string) ($s['last_detail'] ?? ''),
        'failures'   => $failures,
        'ok_count'   => (int) ($s['ok_count'] ?? 0),
        'ko_count'   => (int) ($s['ko_count'] ?? 0),
    ];
}

/* ── SMTP : état alimenté par les hooks d'envoi ────────────────────────── */
add_action('wp_mail_succeeded', static function (array $mail = []): void {
    idc_service_record('smtp', true, 'envoi réussi');
}, 5);
add_action('wp_mail_failed', static function (WP_Error $e): void {
    idc_service_record('smtp', false, (string) $e->get_error_message());
}, 5);

/* ── Cron : dernière exécution des automatisations ──────────────────────── */
add_action('idc_automations_cron', static function (): void {
    idc_service_record('cron', true, 'automatisations exécutées');
}, 99);

/**
 * État consolidé pour l'écran « État du système » / l'API.
 * Chaque entrée : key, label, state (ok|attention|erreur|inconnu|off), detail, help.
 */
function idc_services_overview(): array
{
    $out = [];

    // Stripe (API).
    $ready = function_exists('idc_stripe_ready') && idc_stripe_ready();
    $mode  = $ready && str_starts_with((string) IDC_STRIPE_SECRET, 'sk_test_') ? 'TEST' : ($ready ? 'LIVE' : '—');
    $st    = idc_service_summary('stripe');
    $out[] = [
        'key' => 'stripe', 'label' => 'Stripe (abonnements)',
        'state' => !$ready ? 'off' : $st['state'],
        'detail' => !$ready ? 'Clés absentes' : ('Mode ' . $mode . ' · dernière réponse OK : ' . ($st['last_ok'] ?: 'jamais') . ($st['error'] ? ' · dernière erreur : ' . $st['error'] : '') . ' · dernière synchronisation : ' . (get_option('idc_stripe_last_sync') ?: 'jamais')),
        'help' => 'Vérifier les clés dans la configuration, le webhook dans le tableau de bord Stripe, puis lancer « Synchroniser » dans Abonnements.',
    ];
    // Webhook Stripe (réception).
    $wh = idc_service_summary('stripe_webhook');
    $out[] = [
        'key' => 'stripe_webhook', 'label' => 'Webhook Stripe',
        'state' => !(defined('IDC_STRIPE_WEBHOOK_SECRET') && IDC_STRIPE_WEBHOOK_SECRET !== '') ? 'off' : ($wh['last_ok'] || $wh['last_error'] ? $wh['state'] : 'inconnu'),
        'detail' => (defined('IDC_STRIPE_WEBHOOK_SECRET') && IDC_STRIPE_WEBHOOK_SECRET !== '') ? ('Dernier événement valide : ' . ($wh['last_ok'] ?: 'aucun reçu') . ($wh['error'] ? ' · dernier rejet : ' . $wh['error'] : '')) : 'Secret de webhook absent',
        'help' => 'En local, Stripe ne peut pas joindre le site : la synchronisation horaire et la confirmation au retour prennent le relais. En production, vérifier l’URL /wp-json/idc/v1/stripe-webhook et le secret.',
    ];
    // SIRET.
    $si = idc_service_summary('siret');
    $out[] = [
        'key' => 'siret', 'label' => 'Vérification SIRET (API gouv)',
        'state' => $si['state'],
        'detail' => 'Dernière réponse OK : ' . ($si['last_ok'] ?: 'jamais') . ($si['error'] ? ' · dernière erreur : ' . $si['error'] : '') . ' · fiches en attente de vérification : ' . (function_exists('idc_siret_pending_count') ? idc_siret_pending_count() : '?'),
        'help' => 'Service public gratuit, parfois indisponible : les fiches concernées restent en attente et sont revérifiées automatiquement toutes les heures. Jamais de validation sans réponse de l’API.',
    ];
    // SMTP.
    $sm = idc_service_summary('smtp');
    $host = defined('WPMS_SMTP_HOST') ? (string) WPMS_SMTP_HOST : '';
    $out[] = [
        'key' => 'smtp', 'label' => 'Envoi des emails (SMTP)',
        'state' => $host === '' ? 'off' : $sm['state'],
        'detail' => ($host ? 'Serveur : ' . $host . (str_contains($host, 'mailtrap') ? ' (bac à sable : rien ne part réellement)' : '') : 'Non configuré') . ' · dernier envoi OK : ' . ($sm['last_ok'] ?: 'jamais') . ($sm['error'] ? ' · dernière erreur : ' . $sm['error'] : ''),
        'help' => 'Vérifier les identifiants SMTP (configuration), envoyer un email de test depuis Communication → Emails, consulter les journaux pour les échecs et leurs renvois automatiques.',
    ];
    // Cron.
    $cr   = idc_service_summary('cron');
    $last = (string) get_option('idc_automation_last_run', '');
    $age  = $last ? (current_time('timestamp') - strtotime($last)) : null;
    $out[] = [
        'key' => 'cron', 'label' => 'Automatisations (tâches planifiées)',
        'state' => $age === null ? 'inconnu' : ($age > 3 * HOUR_IN_SECONDS ? 'erreur' : ($age > 90 * MINUTE_IN_SECONDS ? 'attention' : 'ok')),
        'detail' => 'Dernière exécution : ' . ($last ?: 'jamais') . ($age !== null ? ' (il y a ' . human_time_diff(strtotime($last), current_time('timestamp')) . ')' : '') . ' · prochaine prévue : ' . (($n = wp_next_scheduled('idc_automations_cron')) ? wp_date('Y-m-d H:i', $n) : 'non planifiée'),
        'help' => 'En local, le cron WordPress ne tourne qu’avec du trafic. En production, un cron système doit appeler wp-cron.php toutes les 5 minutes (DISABLE_WP_CRON=true).',
    ];
    // Base de données.
    global $wpdb;
    $db_ok = (bool) $wpdb->get_var('SELECT 1');
    $out[] = ['key' => 'db', 'label' => 'Base de données', 'state' => $db_ok ? 'ok' : 'erreur', 'detail' => 'MySQL ' . $wpdb->db_version(), 'help' => 'Vérifier le service MySQL et les identifiants de wp-config.php.'];

    return $out;
}
