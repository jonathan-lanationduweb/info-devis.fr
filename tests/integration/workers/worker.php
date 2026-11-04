<?php
/**
 * Processus enfant de la suite de tests des données (LOT5). Exécute UNE action
 * métier via les vrais handlers (qui terminent le processus par wp_send_json /
 * redirection), ce qui permet de tester la concurrence réelle (plusieurs
 * processus en parallèle). Local uniquement. Usage interne : voir data-suite.php.
 *
 *   php worker.php <tâche> <json des paramètres>
 */
define('WP_USE_THEMES', false);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_HOST']      = 'info-devis.local';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'data-suite-worker';
require __DIR__ . '/../../../wp-load.php';
if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) { exit(2); }

$task = $argv[1] ?? '';
$p    = json_decode((string) base64_decode($argv[2] ?? ''), true) ?: []; // base64 : sûr pour la ligne de commande Windows
if (!empty($p['sleep'])) { usleep((int) $p['sleep'] * 1000); }
if (!empty($p['user'])) { wp_set_current_user((int) $p['user']); }
if (!empty($p['ip'])) { $_SERVER['REMOTE_ADDR'] = (string) $p['ip']; }

// Aucun e-mail réel depuis les workers (le journal des e-mails n'est pas l'objet du test).
add_filter('pre_wp_mail', '__return_true');

// SIRET simulé : entreprise active pour tout SIRET commençant par 8, fermée pour 7, API en panne pour 6.
add_filter('pre_http_request', static function ($pre, $args, $url) {
    if (!str_contains($url, 'recherche-entreprises')) {
        return $pre;
    }
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $siret = (string) ($q['q'] ?? '');
    if (str_starts_with($siret, '6')) {
        return new WP_Error('http_request_failed', 'panne simulée');
    }
    $etat = str_starts_with($siret, '7') ? 'C' : 'A';
    $body = ['results' => [['siren' => substr($siret, 0, 9), 'nom_complet' => 'ENTREPRISE TEST ' . $siret, 'etat_administratif' => $etat, 'siege' => ['siret' => $siret, 'etat_administratif' => $etat]]]];
    return ['response' => ['code' => 200, 'message' => 'OK'], 'body' => wp_json_encode($body), 'headers' => [], 'cookies' => []];
}, 10, 3);

switch ($task) {
    case 'register_artisan':
        $_POST = [
            'idc_register_nonce' => wp_create_nonce('idc_register'), 'role' => 'artisan',
            'first_name' => 'Data', 'last_name' => 'Test', 'email' => $p['email'], 'phone' => '0601020304', 'password' => 'MotDePasseTest-2026',
            'consent_privacy' => '1', 'company_name' => $p['company'] ?? 'Entreprise Test', 'siret' => $p['siret'] ?? '', 'ville' => 'Paris', 'code_postal' => '75001',
        ];
        add_filter('wp_redirect', static function ($loc) { echo "REDIRECT " . $loc . "\n"; exit; });
        idc_handle_register();
        break;

    case 'devis':
        $_POST = [
            'idc_devis_nonce_front' => wp_create_nonce('idc_devis_form'), 'idc_ajax' => '1',
            'categories' => (array) ($p['categories'] ?? []), 'description' => 'Projet de test automatisé, description suffisante.',
            'urgency' => 'normal', 'budget' => 'non_defini', 'first_name' => 'Client', 'last_name' => 'Test',
            'email' => $p['email'], 'phone' => '0601020304', 'ville' => 'Paris', 'code_postal' => $p['cp'] ?? '75001', 'consent_privacy' => '1',
        ];
        InfoDevisFront::handle_devis_v2();
        break;

    case 'rdv':
        $_POST = ['idc_rdv_nonce' => wp_create_nonce('idc_rdv_create'), 'artisan' => (int) $p['fiche'], 'date_rdv' => (string) $p['slot'],
            'consent_engagement' => '1', 'adresse' => '1 rue de Test', 'code_postal' => '75001', 'ville' => 'Paris', 'description' => 'RDV de test'];
        do_action('wp_ajax_idc_rdv_creer');
        break;

    case 'avis':
        $_POST = ['idc_avis_nonce_front' => wp_create_nonce('idc_avis_form'), 'idc_artisan' => (int) $p['fiche'], 'idc_note' => 5,
            'idc_comment' => 'Travail très soigné, délais respectés, je recommande cet artisan.'];
        add_filter('wp_redirect', static function ($loc) { echo "REDIRECT " . $loc . "\n"; exit; });
        do_action('admin_post_idc_submit_avis');
        break;

    case 'sign':
        $_POST = ['idc_sign_nonce' => wp_create_nonce('idc_devis_sign'), 'demande_id' => (int) $p['demande'],
            'signature_data' => 'data:image/png;base64,' . base64_encode(random_bytes(64))];
        do_action('wp_ajax_idc_devis_sign');
        break;

    case 'lead':
        $_POST = ['idc_lead_nonce' => wp_create_nonce('idc_lead_respond'), 'lead_id' => (int) $p['demande'], 'status' => (string) $p['status']];
        do_action('admin_post_idc_lead_respond');
        break;

    case 'automations':
        if (!empty($p['slow'])) { // ralentit chaque tâche (lecture des réglages) pour tenir le verrou le temps du test
            add_filter('option_idc_automation_settings', static function ($v) use ($p) { usleep((int) $p['slow'] * 1000); return $v; });
        }
        $r = idc_automations_run_all();
        echo json_encode(['ran' => $r !== []]);
        break;

    default:
        echo "tâche inconnue\n";
        exit(1);
}
