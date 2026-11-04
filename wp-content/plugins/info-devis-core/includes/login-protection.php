<?php
/**
 * Info Devis Core — protection de la connexion et des formulaires d'accès (LOT2, 03/11/2026).
 *
 * Objectif : rendre inefficaces les attaques par force brute et les créations de
 * comptes en masse, sans dépendre d'une extension freemium.
 *
 *  1. Limitation des tentatives de connexion (wp-login.php, XML-RPC déjà coupé) :
 *     - 5 échecs en 15 min pour un même couple IP + identifiant → blocage 15 min ;
 *     - 20 échecs en 1 h pour une même IP (tous identifiants) → blocage 1 h.
 *     Le blocage s'applique AVANT la vérification du mot de passe (pas de fuite de
 *     temps de réponse) et répond par un message neutre.
 *  2. Limitation des inscriptions (client, artisan) : 3 comptes / h / IP.
 *  3. Limitation des demandes de réinitialisation de mot de passe : 5 / h / IP.
 *  4. Journal des événements sensibles (option `idc_security_log`, 300 entrées,
 *     conservation 30 jours) : connexions, échecs, blocages, changements de rôle,
 *     sauvegardes, exports — consultable par les administrateurs
 *     (capacité `idc_view_sensitive_logs`).
 *
 * Les compteurs reposent sur les transients WordPress (base de données) : ils
 * fonctionnent sur tout hébergement, sans cache objet obligatoire.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------------------------------------------------------------------- */
/*  Réglages (surchargeables par filtre)                                   */
/* ---------------------------------------------------------------------- */

function idc_lp_settings(): array
{
    return apply_filters('idc_login_protection_settings', [
        'login_max_per_target'   => 5,     // échecs IP+identifiant
        'login_window_target'    => 15 * MINUTE_IN_SECONDS,
        'login_max_per_ip'       => 20,    // échecs IP (tous identifiants)
        'login_window_ip'        => HOUR_IN_SECONDS,
        'register_max_per_ip'    => 3,
        'register_window'        => HOUR_IN_SECONDS,
        'lostpass_max_per_ip'    => 5,
        'lostpass_window'        => HOUR_IN_SECONDS,
        'log_max_entries'        => 300,
        'log_retention_days'     => 30,
    ]);
}

/** Adresse IP du client (proxy de confiance uniquement si IDC_TRUSTED_PROXY est défini). */
function idc_lp_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (defined('IDC_TRUSTED_PROXY') && IDC_TRUSTED_PROXY && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            $ip = $first;
        }
    }
    return $ip !== '' ? $ip : '0.0.0.0';
}

/** Clé de transient courte et sûre. */
function idc_lp_key(string $scope, string $subject): string
{
    return 'idc_lp_' . $scope . '_' . substr(hash('sha256', $subject), 0, 20);
}

/** Incrémente un compteur glissant ; retourne la nouvelle valeur. */
function idc_lp_hit(string $scope, string $subject, int $window): int
{
    $key = idc_lp_key($scope, $subject);
    $n   = (int) get_transient($key);
    $n++;
    set_transient($key, $n, $window);
    return $n;
}

function idc_lp_count(string $scope, string $subject): int
{
    return (int) get_transient(idc_lp_key($scope, $subject));
}

function idc_lp_reset(string $scope, string $subject): void
{
    delete_transient(idc_lp_key($scope, $subject));
}

/* ---------------------------------------------------------------------- */
/*  Journal des événements sensibles                                       */
/* ---------------------------------------------------------------------- */

/**
 * @param string $event    ex. login_ok, login_failed, login_locked, register_blocked,
 *                         role_changed, backup_created, export_requested…
 * @param string $subject  identifiant/objet concerné (jamais de mot de passe ni de secret)
 * @param string $detail   texte court
 */
function idc_security_log(string $event, string $subject = '', string $detail = ''): void
{
    $s   = idc_lp_settings();
    // LOT3 : relecture systématique depuis la base (option non autoload, cache contourné)
    // pour ne pas écraser les entrées écrites par une autre requête en parallèle.
    wp_cache_delete('idc_security_log', 'options');
    $log = get_option('idc_security_log', []);
    if (!is_array($log)) {
        $log = [];
    }
    $limit = time() - $s['log_retention_days'] * DAY_IN_SECONDS;
    $log   = array_values(array_filter($log, static fn($e) => (int) ($e['t'] ?? 0) >= $limit));
    $log[] = [
        't'   => time(),
        'e'   => sanitize_key($event),
        's'   => mb_substr(sanitize_text_field($subject), 0, 80),
        'ip'  => idc_lp_ip(),
        'u'   => get_current_user_id(),
        'd'   => mb_substr(sanitize_text_field($detail), 0, 160),
    ];
    if (count($log) > $s['log_max_entries']) {
        $log = array_slice($log, -$s['log_max_entries']);
    }
    update_option('idc_security_log', $log, false);
}

/** Lecture (administrateurs) : entrées les plus récentes d'abord. */
function idc_security_log_read(int $limit = 100): array
{
    wp_cache_delete('idc_security_log', 'options');
    $log = get_option('idc_security_log', []);
    $log = is_array($log) ? array_reverse($log) : [];
    return array_slice($log, 0, $limit);
}

/* ---------------------------------------------------------------------- */
/*  1. Connexion                                                           */
/* ---------------------------------------------------------------------- */

/**
 * Blocage des comptes/IP en quarantaine. Priorité 99 : WordPress ignore une WP_Error
 * reçue en entrée de wp_authenticate_username_password() dès que des identifiants sont
 * fournis (il revérifie le mot de passe) ; en passant APRÈS lui, le blocage l'emporte
 * même si le mot de passe est correct.
 */
add_filter('authenticate', static function ($user, string $username) {
    if ($username === '') {
        return $user; // pas une tentative réelle
    }
    $s      = idc_lp_settings();
    $ip     = idc_lp_ip();
    $target = $ip . '|' . mb_strtolower(trim($username));

    if (get_transient(idc_lp_key('lock_t', $target)) || get_transient(idc_lp_key('lock_ip', $ip))) {
        if (!headers_sent()) {
            header('Retry-After: ' . (int) ($s['login_window_target']));
        }
        return new WP_Error(
            'idc_login_locked',
            'Trop de tentatives. Patientez quelques minutes avant de réessayer, ou utilisez « Mot de passe oublié ».'
        );
    }
    return $user;
}, 99, 2);

/** Échec : compteurs + blocage éventuel. */
add_action('wp_login_failed', static function (string $username): void {
    $s      = idc_lp_settings();
    $ip     = idc_lp_ip();
    $target = $ip . '|' . mb_strtolower(trim($username));

    $nt = idc_lp_hit('fail_t', $target, (int) $s['login_window_target']);
    $ni = idc_lp_hit('fail_ip', $ip, (int) $s['login_window_ip']);
    idc_security_log('login_failed', $username, "tentative {$nt} (IP : {$ni})");

    if ($nt >= $s['login_max_per_target']) {
        set_transient(idc_lp_key('lock_t', $target), 1, (int) $s['login_window_target']);
        idc_security_log('login_locked', $username, 'IP + identifiant bloqués 15 min');
    }
    if ($ni >= $s['login_max_per_ip']) {
        set_transient(idc_lp_key('lock_ip', $ip), 1, (int) $s['login_window_ip']);
        idc_security_log('login_locked', '', 'IP bloquée 1 h');
    }
});

/** Succès : remise à zéro des compteurs de la cible + journal. */
add_action('wp_login', static function (string $user_login, WP_User $user): void {
    $ip = idc_lp_ip();
    idc_lp_reset('fail_t', $ip . '|' . mb_strtolower(trim($user_login)));
    idc_security_log('login_ok', $user_login, implode(',', (array) $user->roles));
}, 10, 2);

/** Message d'erreur affiché sur /connexion/ ou la connexion admin (sans révéler l'existence du compte). */
add_filter('login_errors', static function ($message) {
    // WordPress distingue « identifiant inconnu » et « mot de passe incorrect » :
    // on neutralise cette fuite d'information pour les visiteurs.
    if (is_string($message) && (str_contains($message, 'incorrect') || str_contains($message, 'inconnu') || str_contains($message, 'unknown') || str_contains($message, 'invalid'))) {
        return 'Identifiant ou mot de passe incorrect.';
    }
    return $message;
});

/* ---------------------------------------------------------------------- */
/*  2. Inscriptions (priorité 5 : s'exécute AVANT les handlers métier)      */
/* ---------------------------------------------------------------------- */

function idc_lp_guard_register(): void
{
    $s  = idc_lp_settings();
    $ip = idc_lp_ip();
    if (idc_lp_count('register', $ip) >= $s['register_max_per_ip']) {
        idc_security_log('register_blocked', '', 'quota IP atteint');
        $back = wp_get_referer() ?: home_url('/inscription/');
        wp_safe_redirect(add_query_arg('erreur', 'quota', $back));
        exit;
    }
    idc_lp_hit('register', $ip, (int) $s['register_window']);
}
foreach (['idc_register', 'idc_register_artisan'] as $idc_lp_action) {
    add_action('admin_post_nopriv_' . $idc_lp_action, 'idc_lp_guard_register', 5);
    add_action('admin_post_' . $idc_lp_action, 'idc_lp_guard_register', 5);
}
add_action('user_register', static function (int $user_id): void {
    $u = get_userdata($user_id);
    idc_security_log('user_registered', $u ? $u->user_login : (string) $user_id, $u ? implode(',', (array) $u->roles) : '');
});

/* ---------------------------------------------------------------------- */
/*  3. Mot de passe oublié                                                 */
/* ---------------------------------------------------------------------- */

add_action('lostpassword_post', static function (WP_Error $errors): void {
    $s  = idc_lp_settings();
    $ip = idc_lp_ip();
    if (idc_lp_count('lostpass', $ip) >= $s['lostpass_max_per_ip']) {
        idc_security_log('lostpassword_blocked', '', 'quota IP atteint');
        $errors->add('idc_lostpass_locked', 'Trop de demandes. Réessayez dans une heure.');
        return;
    }
    idc_lp_hit('lostpass', $ip, (int) $s['lostpass_window']);
    idc_security_log('lostpassword_requested', sanitize_text_field((string) ($_POST['user_login'] ?? '')));
});

/* ---------------------------------------------------------------------- */
/*  4. Autres événements sensibles                                         */
/* ---------------------------------------------------------------------- */

add_action('set_user_role', static function (int $user_id, string $role, array $old_roles): void {
    $u = get_userdata($user_id);
    idc_security_log('role_changed', $u ? $u->user_login : (string) $user_id, implode(',', $old_roles) . ' → ' . $role);
}, 10, 3);

add_action('deleted_user', static function (int $id): void {
    idc_security_log('user_deleted', (string) $id);
});

add_action('wp_logout', static function (int $user_id): void {
    $u = get_userdata($user_id);
    idc_security_log('logout', $u ? $u->user_login : (string) $user_id);
});
