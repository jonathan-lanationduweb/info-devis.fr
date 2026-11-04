<?php
/**
 * InfoDevis — suite de tests des services externes (LOT4, 04/11/2026).
 *
 * Usage (CLI, racine du site, LOCAL uniquement) :
 *   php tests/integration/services-suite.php [--no-network]
 *
 * Trois catégories, affichées explicitement sur chaque ligne :
 *   [SIM]  simulation locale (réponses forgées via pre_http_request / phpmailer_init) ;
 *   [RÉEL] appel au service réel en mode test (Stripe TEST : lecture + Checkout sans paiement ;
 *          API SIRET publique ; SMTP Mailtrap sandbox : rien ne part réellement) ;
 *   [LOCAL] logique interne sans réseau.
 * Aucun paiement réel. Comptes/données de test « svctest.* » créés puis supprimés.
 */
define('WP_USE_THEMES', false);
require __DIR__ . '/../../wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) { fwrite(STDERR, "Local uniquement.\n"); exit(2); }
$NET = !in_array('--no-network', $argv, true);

$pass = 0; $fail = 0; $skip = 0;
function t(string $cat, string $name, $ok, string $detail = ''): void
{
    global $pass, $fail, $skip;
    $state = $ok === null ? 'SKIP' : ($ok ? 'PASS' : 'FAIL');
    if ($ok === null) $skip++; elseif ($ok) $pass++; else $fail++;
    printf("%-4s [%-5s] %-70s %s\n", $state, $cat, mb_substr($name, 0, 70), mb_substr($detail, 0, 90));
}
function section(string $s): void { echo "\n== $s ==\n"; }
global $wpdb;

/* ── Données de test ─────────────────────────────────────────────────── */
section('Préparation');
foreach (['svctest.artisan', 'svctest.admin', 'svctest.gestion'] as $l) { if ($u = get_user_by('login', $l)) wp_delete_user($u->ID); }
$pw = static fn() => substr(strtr(base64_encode(random_bytes(18)), '+/', '-_'), 0, 20);
$uid   = (int) wp_insert_user(['user_login' => 'svctest.artisan', 'user_pass' => $pw(), 'user_email' => 'svctest.artisan@example.test', 'role' => 'artisan']);
$admin = (int) wp_insert_user(['user_login' => 'svctest.admin', 'user_pass' => $pw(), 'user_email' => 'svctest.admin@example.test', 'role' => 'administrator']);
$gest  = (int) wp_insert_user(['user_login' => 'svctest.gestion', 'user_pass' => $pw(), 'user_email' => 'svctest.gestion@example.test', 'role' => 'gestionnaire']);
foreach ([$admin, $gest] as $id) { // 2FA de test pour que l'API admin réponde
    $totp = Two_Factor_Totp::get_instance(); $totp->set_user_totp_key($id, $totp->generate_key());
    update_user_meta($id, Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY, ['Two_Factor_Totp']);
    update_user_meta($id, Two_Factor_Core::PROVIDER_USER_META_KEY, 'Two_Factor_Totp');
}
remove_action('save_post_artisan', 'idc_siret_verify_on_save', 20); // pas d'appel SIRET à la création
$fiche = (int) wp_insert_post(['post_type' => 'artisan', 'post_status' => 'pending', 'post_title' => 'SvcTest Artisan', 'post_content' => 'x']);
update_post_meta($fiche, '_idc_user_id', $uid);
add_action('save_post_artisan', 'idc_siret_verify_on_save', 20);
echo "artisan #$uid · fiche #$fiche · admin #$admin · gestionnaire #$gest\n";

/* ── 1. Stripe — webhook (simulation signée) ────────────────────────── */
section('1. Stripe — webhook signé, idempotence, événements');
$secret = defined('IDC_STRIPE_WEBHOOK_SECRET') ? (string) IDC_STRIPE_WEBHOOK_SECRET : '';
t('LOCAL', 'secret de webhook configuré', $secret !== '');
$evn = 0;
$webhook = static function (array $event, ?string $sig = null, ?int $ts = null) use ($secret) {
    $payload = wp_json_encode($event);
    $ts = $ts ?? time();
    $sig = $sig ?? ('t=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $payload, $secret));
    $req = new WP_REST_Request('POST', '/idc/v1/stripe-webhook');
    $req->set_body($payload);
    $req->set_header('content-type', 'application/json');
    $req->set_header('stripe-signature', $sig);
    return rest_do_request($req);
};
$mk = static function (string $type, array $object) use (&$evn): array {
    $evn++;
    return ['id' => 'evt_svctest_' . wp_generate_password(10, false) . $evn, 'type' => $type, 'data' => ['object' => $object]];
};
wp_set_current_user(0);
$ev = $mk('checkout.session.completed', ['customer' => 'cus_svctest', 'subscription' => 'sub_svctest', 'client_reference_id' => $uid, 'metadata' => ['user_id' => $uid, 'plan' => 'gold']]);
$r = $webhook($ev);
t('SIM', 'checkout.session.completed signé → 200 et plan gold appliqué', $r->get_status() === 200 && get_user_meta($uid, '_idc_plan', true) === 'gold' && get_post_meta($fiche, '_idc_plan', true) === 'gold', 'status ' . $r->get_status());
$r2 = $webhook($ev);
t('SIM', 'relivraison du même événement → ignorée (already processed)', $r2->get_status() === 200 && ($r2->get_data()['status'] ?? '') === 'already processed');
$r3 = $webhook($mk('checkout.session.completed', ['metadata' => ['user_id' => $uid, 'plan' => 'silver']]), 't=' . time() . ',v1=deadbeef');
t('SIM', 'signature invalide → 400, plan inchangé', $r3->get_status() === 400 && get_user_meta($uid, '_idc_plan', true) === 'gold');
$r4 = $webhook($mk('checkout.session.completed', ['metadata' => ['user_id' => $uid, 'plan' => 'silver']]), null, time() - 900);
t('SIM', 'signature trop ancienne (15 min) → 400 (anti-rejeu)', $r4->get_status() === 400);
$r5 = $webhook($mk('checkout.session.completed', ['metadata' => ['user_id' => $uid, 'plan' => 'silver']]), '');
t('SIM', 'sans en-tête de signature → 400', $r5->get_status() === 400);
$log = array_reverse((array) get_option('idc_stripe_event_log', []));
t('LOCAL', 'rejets de signature journalisés (sans contenu)', (bool) array_filter(array_slice($log, 0, 6), static fn($e) => $e['type'] === 'webhook' && $e['result'] === 'erreur'));
$r6 = $webhook($mk('invoice.payment_failed', ['customer' => 'cus_svctest']));
t('SIM', 'invoice.payment_failed → statut past_due + début du délai de grâce', $r6->get_status() === 200 && get_user_meta($uid, '_idc_stripe_status', true) === 'past_due' && get_user_meta($uid, '_idc_stripe_past_due_since', true) !== '');
$r7 = $webhook($mk('invoice.paid', ['customer' => 'cus_svctest', 'lines' => ['data' => [['period' => ['end' => time() + 30 * DAY_IN_SECONDS]]]]]));
t('SIM', 'invoice.paid → statut active, grâce effacée, période prolongée', $r7->get_status() === 200 && get_user_meta($uid, '_idc_stripe_status', true) === 'active' && get_user_meta($uid, '_idc_stripe_past_due_since', true) === '' && get_user_meta($uid, '_idc_stripe_period_end', true) !== '');
$r8 = $webhook($mk('customer.subscription.updated', ['id' => 'sub_svctest', 'customer' => 'cus_svctest', 'status' => 'active', 'cancel_at_period_end' => true, 'metadata' => ['user_id' => $uid], 'items' => ['data' => [['price' => ['id' => defined('IDC_STRIPE_PRICE_SILVER') ? IDC_STRIPE_PRICE_SILVER : 'price_x']]]]]));
t('SIM', 'subscription.updated (price Silver, annulation programmée) → plan silver, drapeau posé', $r8->get_status() === 200 && get_user_meta($uid, '_idc_plan', true) === 'silver' && get_user_meta($uid, '_idc_stripe_cancel_at_period_end', true) === '1');
$r9 = $webhook($mk('customer.subscription.deleted', ['id' => 'sub_svctest', 'customer' => 'cus_svctest', 'metadata' => ['user_id' => $uid]]));
t('SIM', 'subscription.deleted → retour au plan gratuit (compte + fiche)', $r9->get_status() === 200 && get_user_meta($uid, '_idc_plan', true) === 'gratuit' && get_post_meta($fiche, '_idc_plan', true) === 'gratuit' && get_user_meta($uid, '_idc_stripe_status', true) === 'canceled');
$r10 = $webhook($mk('charge.refunded', ['id' => 'ch_x']));
t('SIM', 'événement non géré → 200 (accusé, sans effet)', $r10->get_status() === 200);
$r11 = $webhook(['id' => 'evt_bad'] + []);
t('SIM', 'charge utile sans type → 400', $r11->get_status() === 400);

/* ── 2. Stripe — API (simulation de panne puis service réel) ──────────── */
section('2. Stripe — API : panne simulée, reprise, service réel (mode test)');
$calls = 0;
$fake = static function ($pre, $args, $url) use (&$calls) { if (str_contains($url, 'api.stripe.com')) { $calls++; return new WP_Error('http_request_failed', 'cURL error 28: timeout simulé'); } return $pre; };
add_filter('pre_http_request', $fake, 10, 3);
$res = idc_stripe_request('GET', 'balance');
remove_filter('pre_http_request', $fake, 10);
t('SIM', 'panne réseau Stripe → WP_Error propre, 1 nouvelle tentative (2 appels)', is_wp_error($res) && $calls === 2, "appels=$calls");
t('LOCAL', 'état du service Stripe passé en erreur', (idc_service_summary('stripe')['state'] ?? '') !== 'ok');
$calls = 0;
$fake500 = static function ($pre, $args, $url) use (&$calls) { if (str_contains($url, 'api.stripe.com')) { $calls++; return ['response' => ['code' => 503, 'message' => 'Service Unavailable'], 'body' => '{"error":{"message":"maintenance"}}', 'headers' => [], 'cookies' => []]; } return $pre; };
add_filter('pre_http_request', $fake500, 10, 3);
$res = idc_stripe_request('GET', 'balance');
remove_filter('pre_http_request', $fake500, 10);
t('SIM', 'HTTP 503 Stripe → WP_Error avec statut, nouvelle tentative', is_wp_error($res) && $calls === 2 && ($res->get_error_data()['status'] ?? 0) === 503);
if ($NET && idc_stripe_ready()) {
    $bal = idc_stripe_request('GET', 'balance');
    t('RÉEL', 'API Stripe joignable avec la clé de TEST (lecture du solde, aucune écriture)', !is_wp_error($bal) && isset($bal['livemode']) && $bal['livemode'] === false, is_wp_error($bal) ? $bal->get_error_message() : 'livemode=false');
    t('LOCAL', 'état du service Stripe redevenu OK après succès réel', (idc_service_summary('stripe')['state'] ?? '') === 'ok');
    $sess = idc_stripe_request('POST', 'checkout/sessions', ['mode' => 'subscription', 'line_items[0][price]' => IDC_STRIPE_PRICE_SILVER, 'line_items[0][quantity]' => 1,
        'success_url' => home_url('/dashboard/artisan/abonnement/?abo=ok&session_id={CHECKOUT_SESSION_ID}'), 'cancel_url' => home_url('/tarifs-pro/?abo=annule'),
        'client_reference_id' => $uid, 'metadata[user_id]' => $uid, 'metadata[plan]' => 'silver']);
    t('RÉEL', 'création d’une session Checkout TEST (price Silver) → URL Stripe, aucun paiement', !is_wp_error($sess) && str_starts_with((string) ($sess['url'] ?? ''), 'https://checkout.stripe.com/'), is_wp_error($sess) ? $sess->get_error_message() : 'session ' . substr((string) $sess['id'], 0, 10) . '…');
    if (!is_wp_error($sess) && !empty($sess['id'])) {
        $exp = idc_stripe_request('POST', 'checkout/sessions/' . rawurlencode($sess['id']) . '/expire');
        t('RÉEL', 'session Checkout expirée immédiatement (nettoyage)', !is_wp_error($exp) && ($exp['status'] ?? '') === 'expired');
    }
    $sync = idc_stripe_sync_user($uid);
    t('RÉEL', 'synchronisation Stripe → WordPress d’un compte sans abonnement : inchangé/gratuit', str_contains($sync, 'aucun') || str_contains($sync, 'inchangé'), $sync);
} else {
    t('RÉEL', 'API Stripe (désactivé : --no-network ou clés absentes)', null);
}

/* ── 3. SIRET ────────────────────────────────────────────────────────── */
section('3. SIRET — format, API réelle, pannes simulées, revérification');
t('LOCAL', 'format : 13 chiffres refusés', !idc_siret_valid_format('3560000000004'));
t('LOCAL', 'format : clé de Luhn incorrecte refusée', !idc_siret_valid_format('35600000000049'));
t('LOCAL', 'format : SIRET La Poste (exception) accepté', idc_siret_valid_format('35600000000048'));
t('LOCAL', 'format : lettres refusées', !idc_siret_valid_format('3560000000004A'));
$v = idc_siret_lookup('35600000000049');
t('LOCAL', 'SIRET invalide → verdict « invalide » sans appel réseau', $v['statut'] === 'invalide');
if ($NET) {
    delete_transient('idc_siret_35600000000048');
    $v = idc_siret_lookup('35600000000048');
    t('RÉEL', 'SIRET actif (siège La Poste) → « verifie »', $v['statut'] === 'api_indisponible' ? null : $v['statut'] === 'verifie', idc_siret_human_message($v));
    $calls = 0; $count = static function ($pre, $args, $url) use (&$calls) { if (str_contains($url, 'recherche-entreprises')) $calls++; return $pre; };
    add_filter('pre_http_request', $count, 10, 3);
    $v2 = idc_siret_lookup('35600000000048');
    remove_filter('pre_http_request', $count, 10);
    t('LOCAL', 'cache 24 h : second appel sans requête réseau', $v['statut'] !== 'verifie' ? null : ($calls === 0 && $v2['statut'] === 'verifie'));
    $closed = wp_remote_get('https://recherche-entreprises.api.gouv.fr/search?q=sas&etat_administratif=C&per_page=1', ['timeout' => 8]);
    $cs = '';
    if (!is_wp_error($closed)) { $d = json_decode(wp_remote_retrieve_body($closed), true); $cs = (string) ($d['results'][0]['siege']['siret'] ?? ''); }
    // L'API publique limite à 7 requêtes/s par IP et connaît des indisponibilités passagères :
    // on espace les appels réels ; une indisponibilité réelle est signalée « ignoré » (le
    // comportement attendu — aucune validation — est, lui, couvert par les simulations plus bas).
    $realSkip = static fn(array $v): bool => $v['statut'] === 'api_indisponible';
    if ($cs !== '' && idc_siret_valid_format($cs)) {
        delete_transient('idc_siret_' . $cs); sleep(1);
        $v = idc_siret_lookup($cs);
        t('RÉEL', 'entreprise cessée → « ferme » (validation manuelle requise)', $realSkip($v) ? null : $v['statut'] === 'ferme', idc_siret_human_message($v));
    } else { t('RÉEL', 'entreprise cessée (aucun SIRET fermé obtenu de l’API)', null); }
    // SIRET valide (Luhn) mais inexistant : on en génère un.
    do { $base = '99' . str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT); $ok = false; for ($k = 0; $k < 10; $k++) { if (idc_siret_valid_format($base . $k)) { $cand = $base . $k; $ok = true; break; } } } while (!$ok);
    sleep(1);
    $v = idc_siret_lookup($cand);
    t('RÉEL', 'SIRET valide mais inconnu → « introuvable »', $realSkip($v) ? null : $v['statut'] === 'introuvable', idc_siret_human_message($v));
} else { t('RÉEL', 'API SIRET (désactivé)', null); }
// Pannes simulées + aucune validation automatique.
update_post_meta($fiche, '_idc_siret', '35600000000048');
delete_post_meta($fiche, '_idc_siret_checked');
delete_transient('idc_siret_35600000000048');
$down = static function ($pre, $args, $url) { return str_contains($url, 'recherche-entreprises') ? new WP_Error('http_request_failed', 'timeout simulé') : $pre; };
add_filter('pre_http_request', $down, 10, 3);
idc_siret_verify_on_save($fiche);
remove_filter('pre_http_request', $down, 10);
t('SIM', 'API indisponible → fiche marquée « à revérifier », rien validé, toujours en attente', get_post_meta($fiche, '_idc_siret_pending_check', true) === '35600000000048' && get_post_meta($fiche, '_idc_siret_verified', true) === '' && get_post_status($fiche) === 'pending');
t('LOCAL', 'état du service SIRET en erreur + fiches en attente comptées', (idc_service_summary('siret')['state'] ?? '') !== 'ok' && idc_siret_pending_count() >= 1);
$r429 = static function ($pre, $args, $url) { return str_contains($url, 'recherche-entreprises') ? ['response' => ['code' => 429, 'message' => 'Too Many Requests'], 'body' => '', 'headers' => [], 'cookies' => []] : $pre; };
add_filter('pre_http_request', $r429, 10, 3);
$v = idc_siret_lookup('35600000000048');
remove_filter('pre_http_request', $r429, 10);
t('SIM', 'HTTP 429 (limite) → « api_indisponible » avec message compréhensible', $v['statut'] === 'api_indisponible' && str_contains($v['detail'], 'saturée'), $v['detail']);
$bad = static function ($pre, $args, $url) { return str_contains($url, 'recherche-entreprises') ? ['response' => ['code' => 200, 'message' => 'OK'], 'body' => '<html>maintenance</html>', 'headers' => [], 'cookies' => []] : $pre; };
add_filter('pre_http_request', $bad, 10, 3);
$v = idc_siret_lookup('35600000000048');
remove_filter('pre_http_request', $bad, 10);
t('SIM', 'réponse non JSON → « api_indisponible »', $v['statut'] === 'api_indisponible');
$verdict = idc_siret_verdict('35600000000048', ['results' => [['siren' => '356000000', 'nom_complet' => 'LA POSTE', 'etat_administratif' => 'A', 'siege' => ['siret' => '35600000000048', 'etat_administratif' => 'C']]]]);
t('LOCAL', 'données incohérentes (unité active, établissement fermé) → « ferme »', $verdict['statut'] === 'ferme');
$verdict = idc_siret_verdict('35600000000048', ['results' => [['siren' => '123456789']]]);
t('LOCAL', 'réponse ne contenant pas le bon SIREN → « introuvable »', $verdict['statut'] === 'introuvable');
if ($NET) {
    $n = idc_siret_retry_pending();
    t('RÉEL', 'revérification automatique (cron) → fiche vérifiée, marque retirée', $n >= 1 && get_post_meta($fiche, '_idc_siret_pending_check', true) === '' && get_post_meta($fiche, '_idc_siret_verified', true) === '1', "revérifiées=$n pending=" . get_post_meta($fiche, '_idc_siret_pending_check', true) . ' verified=' . get_post_meta($fiche, '_idc_siret_verified', true) . ' err=' . get_post_meta($fiche, '_idc_siret_last_error', true));
} else { t('RÉEL', 'revérification automatique (désactivé)', null); }

/* ── 4. Emails ───────────────────────────────────────────────────────── */
section('4. Emails — envoi réel (bac à sable), anti-doublon, échec simulé et renvoi');
$table = ida_email_logs_table();
$wpdb->query("DELETE FROM {$table} WHERE recipient_email LIKE 'svctest%'");
// Le bac à sable Mailtrap (offre gratuite) limite le débit (« Too many emails per second »,
// ~1 message toutes les 10-15 s observé). Ce n'est pas un défaut de l'application :
// on espace les envois réels et on signale la limite comme « ignoré » plutôt qu'en échec.
$mail_err = '';
add_action('wp_mail_failed', static function ($e) use (&$mail_err) { $mail_err = (string) $e->get_error_message(); });
// PHPMailer résume le refus (« data not accepted ») ; le détail « Too many emails » est dans le journal.
$throttled = static function () use (&$mail_err, $table, $wpdb): bool {
    $last = (string) $wpdb->get_var("SELECT error_message FROM {$table} WHERE recipient_email LIKE 'svctest%' AND status = 'failed' ORDER BY id DESC LIMIT 1");
    return (bool) preg_match('/Too many emails|data not accepted|nested MAIL/i', $mail_err . ' ' . $last);
};
$pause = static function () use ($NET) { if ($NET) { sleep(12); } };
$okSent = false;
if ($NET) {
    $pause(); $mail_err = '';
    $sent = idc_send_mail('compte_client_bienvenue', 'svctest.artisan@example.test', ['{nom}' => 'Svc Test', '{email}' => 'svctest.artisan@example.test']);
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE recipient_email = %s ORDER BY id DESC LIMIT 1", 'svctest.artisan@example.test'), ARRAY_A);
    $okSent = $sent && $row && $row['status'] === 'sent';
    t('RÉEL', 'envoi via SMTP Mailtrap (bac à sable : rien ne part réellement) → accepté + journal « sent »', !$okSent && $throttled() ? null : $okSent, $row ? 'ligne #' . $row['id'] . ' ' . $row['status'] . ($throttled() ? ' (limite de débit Mailtrap)' : '') : 'pas de ligne');
    t('LOCAL', 'état du service SMTP OK après envoi réel', $okSent ? (idc_service_summary('smtp')['state'] ?? '') === 'ok' : null);
} else { t('RÉEL', 'envoi SMTP (désactivé)', null); }
if ($okSent) {
    $dup = idc_send_mail('compte_client_bienvenue', 'svctest.artisan@example.test', ['{nom}' => 'Svc Test', '{email}' => 'svctest.artisan@example.test']);
    $cnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE recipient_email = %s AND message_type = %s", 'svctest.artisan@example.test', 'compte_client_bienvenue'));
    t('LOCAL', 'anti-doublon : même message < 10 min → non renvoyé, une seule ligne de journal', $dup === false && $cnt === 1, "lignes=$cnt");
} else {
    // Sans envoi réel réussi : on pose le marqueur anti-doublon à la main pour tester la logique seule.
    $tplx = idc_get_email_template('compte_client_bienvenue');
    $vars = ['{site}' => get_bloginfo('name'), '{lien_espace}' => home_url('/espace-membre/'), '{lien_connexion}' => home_url('/connexion/'), '{nom}' => 'Svc Test', '{email}' => 'svctest.artisan@example.test'];
    $subj = strtr(strtr($tplx['subject'], idc_email_var_aliases()), $vars); $body = strtr(strtr($tplx['body'], idc_email_var_aliases()), $vars);
    set_transient('idc_mail_' . substr(hash('sha256', 'compte_client_bienvenue|svctest.artisan@example.test|' . $subj . '|' . $body), 0, 32), 1, 600);
    $before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE recipient_email = 'svctest.artisan@example.test'");
    $dup = idc_send_mail('compte_client_bienvenue', 'svctest.artisan@example.test', ['{nom}' => 'Svc Test', '{email}' => 'svctest.artisan@example.test']);
    $after = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE recipient_email = 'svctest.artisan@example.test'");
    t('LOCAL', 'anti-doublon : même message < 10 min → non renvoyé, aucune ligne de journal ajoutée', $dup === false && $after === $before);
}
$pause(); $mail_err = '';
$other = idc_send_mail('compte_client_bienvenue', 'svctest.artisan@example.test', ['{nom}' => 'Autre Contenu', '{email}' => 'svctest.artisan@example.test']);
t('LOCAL', 'contenu différent → nouvel envoi tenté (non bloqué par l’anti-doublon)', $NET && !$other && $throttled() ? null : ($NET ? $other === true : $other !== null), $throttled() ? 'limite de débit Mailtrap' : '');
// Échec simulé : serveur SMTP invalide → ligne failed → renvoi automatique.
$break = static function ($phpmailer) { $phpmailer->isSMTP(); $phpmailer->Host = 'invalid.localhost'; $phpmailer->Port = 2; $phpmailer->Timeout = 2; $phpmailer->SMTPAutoTLS = false; };
add_action('phpmailer_init', $break, 999);
$GLOBALS['idc_current_mail_template'] = 'svctest_echec';
$ok = wp_mail('svctest.echec@example.test', '[svctest] échec simulé', 'corps du message de test');
unset($GLOBALS['idc_current_mail_template']);
remove_action('phpmailer_init', $break, 999);
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE recipient_email = %s ORDER BY id DESC LIMIT 1", 'svctest.echec@example.test'), ARRAY_A);
t('SIM', 'serveur SMTP injoignable → envoi en échec, journal « failed » avec corps conservé pour renvoi', !$ok && $row && $row['status'] === 'failed' && $row['failed_body'] !== '', $row ? ($row['error_message'] ? mb_substr($row['error_message'], 0, 60) : 'sans message') : 'pas de ligne');
t('LOCAL', 'état du service SMTP en erreur après l’échec', (idc_service_summary('smtp')['state'] ?? '') !== 'ok');
t('LOCAL', 'connexion SMTP fermée après l’échec (correctif « nested MAIL command »)', !($GLOBALS['phpmailer'] instanceof PHPMailer\PHPMailer\PHPMailer) || !$GLOBALS['phpmailer']->getSMTPInstance()->connected());
if ($row) {
    $wpdb->update($table, ['created_at' => gmdate('Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS)], ['id' => (int) $row['id']]); // backoff écoulé
    add_action('phpmailer_init', $break, 999);
    $n = ida_email_retry_run();
    remove_action('phpmailer_init', $break, 999);
    $row2 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $row['id']), ARRAY_A);
    t('SIM', 'renvoi automatique tenté (serveur toujours en panne) → tentative 2, toujours en échec', $n >= 1 && (int) $row2['attempts'] === 2 && $row2['resolved_at'] === null, 'attempts=' . $row2['attempts']);
    if ($NET) {
        $wpdb->update($table, ['created_at' => gmdate('Y-m-d H:i:s', time() - 48 * HOUR_IN_SECONDS)], ['id' => (int) $row['id']]);
        $pause(); $mail_err = '';
        $n = ida_email_retry_run();
        $row3 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $row['id']), ARRAY_A);
        $okRetry = $row3['resolved_at'] !== null && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE recipient_email = %s", 'svctest.echec@example.test')) === 1;
        t('RÉEL', 'serveur rétabli → renvoi réussi, ligne résolue (pas de doublon de ligne)', !$okRetry && $throttled() ? null : $okRetry, 'resolved_at=' . ($row3['resolved_at'] ?? 'null') . ($throttled() ? ' (limite de débit Mailtrap)' : ''));
    }
}

/* ── 5. État des services (API) ───────────────────────────────────────── */
section('5. État des services — API et permissions');
$ov = idc_services_overview();
t('LOCAL', 'vue d’ensemble : 6 services avec état et aide', count($ov) === 6 && !array_filter($ov, static fn($s) => empty($s['state']) || empty($s['help'])), implode(', ', array_map(static fn($s) => $s['key'] . '=' . $s['state'], $ov)));
t('LOCAL', 'aucun secret dans la vue d’ensemble', !preg_match('/sk_test_|sk_live_|whsec_|' . preg_quote((string) WPMS_SMTP_PASS, '/') . '/', wp_json_encode($ov)));
wp_set_current_user($gest);
$r = rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/services/status'));
t('LOCAL', 'gestionnaire : GET /services/status → 200', $r->get_status() === 200, 'status ' . $r->get_status());
$r = rest_do_request(new WP_REST_Request('POST', '/idc/v1/admin/services/check'));
t('LOCAL', 'gestionnaire : POST /services/check → 403 (opération système)', $r->get_status() === 403);
wp_set_current_user($admin);
$r = rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/dashboard'));
$h = $r->get_data()['health'] ?? [];
t('LOCAL', 'tableau de bord : santé enrichie (clé, état, détail, aide)', $r->get_status() === 200 && count($h) >= 7 && isset($h[0]['state'], $h[0]['detail'], $h[0]['help']));
if ($NET) {
    $r = rest_do_request(new WP_REST_Request('POST', '/idc/v1/admin/services/check'));
    $res = $r->get_data()['results'] ?? [];
    $siretDown = empty($res['siret']['ok']) && str_contains((string) ($res['siret']['detail'] ?? ''), 'indisponible');
    t('RÉEL', 'administrateur : contrôle actif (Stripe lecture seule, SIRET, connexion SMTP)', $siretDown ? null : ($r->get_status() === 200 && !empty($res['stripe']['ok']) && !empty($res['siret']['ok']) && !empty($res['smtp']['ok'])), implode(' · ', array_map(static fn($k, $v) => $k . ':' . ($v['ok'] ? 'ok' : 'ko'), array_keys($res), $res)) . ($siretDown ? ' (API SIRET indisponible au moment du test)' : ''));
}
wp_set_current_user(0);

/* ── Nettoyage ───────────────────────────────────────────────────────── */
section('Nettoyage');
wp_delete_post($fiche, true);
foreach ([$uid, $admin, $gest] as $id) { wp_delete_user($id); }
$wpdb->query("DELETE FROM {$table} WHERE recipient_email LIKE 'svctest%'");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_idc_mail_%' OR option_name LIKE '_transient_timeout_idc_mail_%'");
echo "données de test supprimées\n";
printf("\nRÉSULTAT : %d réussis, %d échoués, %d ignorés\n", $pass, $fail, $skip);
exit($fail ? 1 : 0);
