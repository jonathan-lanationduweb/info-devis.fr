<?php
/**
 * InfoDevis — suite de tests de fiabilité des données (LOT5, 04/11/2026).
 *
 * Usage (CLI, racine du site, LOCAL uniquement) : php tests/integration/data-suite.php
 *
 * Couvre : comptes (création, lien fiche unique, suppression), demandes (référence
 * unique, double soumission simultanée, duplication), attribution des artisans,
 * rendez-vous (double réservation simultanée, transitions), avis (double dépôt
 * simultané, note recalculée), vérification SIRET (simulée), synchronisation Stripe
 * (simulée), notifications, permissions, statuts de demande, signature, automatisations
 * concurrentes, sauvegarde vérifiée, contrôle de cohérence.
 * Les cas « simultanés » lancent de VRAIS processus PHP parallèles (workers/worker.php).
 * Données fictives « datatest.* », nettoyées en fin de suite.
 */
define('WP_USE_THEMES', false);
require __DIR__ . '/../../wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) { fwrite(STDERR, "Local uniquement.\n"); exit(2); }
global $wpdb;
add_filter('pre_wp_mail', '__return_true'); // aucun e-mail réel depuis la suite

$pass = 0; $fail = 0; $skip = 0;
function t(string $cat, string $name, $ok, string $detail = ''): void
{
    global $pass, $fail, $skip;
    $state = $ok === null ? 'SKIP' : ($ok ? 'PASS' : 'FAIL');
    if ($ok === null) $skip++; elseif ($ok) $pass++; else $fail++;
    printf("%-4s [%-6s] %-72s %s\n", $state, $cat, mb_substr($name, 0, 72), mb_substr($detail, 0, 80));
}
function section(string $s): void { echo "\n== $s ==\n"; }

/** Lance N workers en parallèle, retourne leurs sorties. */
function workers(array $jobs): array
{
    $php = PHP_BINARY; $procs = []; $pipes = [];
    foreach ($jobs as $i => [$task, $params]) {
        // Paramètres en base64 : escapeshellarg() sous Windows altère les guillemets du JSON.
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . '/workers/worker.php') . ' ' . escapeshellarg($task) . ' ' . base64_encode(wp_json_encode($params));
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $out = [];
    foreach ($procs as $i => $proc) {
        $out[$i] = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
        fclose($pipes[$i][1]); fclose($pipes[$i][2]); proc_close($proc);
    }
    wp_cache_flush(); // les workers ont écrit en base : le cache objet de ce processus est périmé
    return $out;
}
/** SIRET fictif à clé de Luhn valide (préfixe de 13 chiffres). */
function siret_valid(string $prefix13): string
{
    for ($k = 0; $k < 10; $k++) {
        if (idc_siret_valid_format($prefix13 . $k)) { return $prefix13 . $k; }
    }
    return $prefix13 . '0';
}
function mk_user(string $login, string $role): int
{
    if ($u = get_user_by('login', $login)) { wp_delete_user($u->ID); }
    return (int) wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(20), 'user_email' => $login . '@example.test', 'role' => $role, 'display_name' => ucfirst(str_replace('datatest.', '', $login))]);
}
function mk_fiche(int $uid, string $title, string $cp = '75001', array $extra = []): int
{
    remove_action('save_post_artisan', 'idc_siret_verify_on_save', 20);
    $id = (int) wp_insert_post(['post_type' => 'artisan', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Fiche de test']);
    add_action('save_post_artisan', 'idc_siret_verify_on_save', 20);
    foreach (['_idc_user_id' => $uid, '_idc_plan' => 'gratuit', '_idc_verification_status' => 'validated', '_idc_badge_level' => 'verified', '_idc_code_postal' => $cp, '_idc_ville' => 'Paris', '_idc_siret_verified' => '1'] + $extra as $k => $v) {
        update_post_meta($id, $k, $v);
    }
    return $id;
}
function cleanup(): void
{
    global $wpdb;
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'DataTest%' OR post_title LIKE 'RDV % DataTest%' OR post_title LIKE 'Avis de %DataTest%' OR post_title LIKE 'Entreprise DataTest%'") as $id) { wp_delete_post((int) $id, true); }
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} p WHERE post_type IN ('demande_devis','rdv','avis','artisan') AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key IN ('_idc_contact_email') AND m.meta_value LIKE 'datatest%')") as $id) { wp_delete_post((int) $id, true); }
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'datatest%' OR user_email LIKE 'datatest%'") as $uid) { wp_delete_user((int) $uid); }
    $wpdb->query("DELETE FROM {$wpdb->prefix}idc_notifications WHERE user_id NOT IN (SELECT ID FROM {$wpdb->users})");
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_idc_devis_rl_%' OR option_name LIKE '_transient_timeout_idc_devis_rl_%' OR option_name LIKE '_transient_idc_mail_%' OR option_name LIKE '_transient_timeout_idc_mail_%'");
}

/* ── Préparation ─────────────────────────────────────────────────────── */
section('Préparation');
cleanup();
$baseline = idc_integrity_check(false); // anomalies préexistantes (données réelles), à exclure des comparaisons
$baseline_codes = array_map(static fn($a) => $a['code'] . ':' . $a['count'], $baseline);
$client  = mk_user('datatest.client', 'client');
$client2 = mk_user('datatest.client2', 'client');
$art1    = mk_user('datatest.artisan1', 'artisan');
$art2    = mk_user('datatest.artisan2', 'artisan');
$art3    = mk_user('datatest.artisan3', 'artisan');
$admin   = mk_user('datatest.admin', 'administrator');
$gest    = mk_user('datatest.gestion', 'gestionnaire');
foreach ([$admin, $gest] as $id) {
    $totp = Two_Factor_Totp::get_instance(); $totp->set_user_totp_key($id, $totp->generate_key());
    update_user_meta($id, Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY, ['Two_Factor_Totp']);
    update_user_meta($id, Two_Factor_Core::PROVIDER_USER_META_KEY, 'Two_Factor_Totp');
}
$metier = get_terms(['taxonomy' => 'metier', 'hide_empty' => false, 'number' => 1, 'parent' => 0]);
$metier = $metier && !is_wp_error($metier) ? $metier[0] : null;
$f1 = mk_fiche($art1, 'DataTest Fiche Un', '75001', ['_idc_plan' => 'gold']);
$f2 = mk_fiche($art2, 'DataTest Fiche Deux', '75002');
$f3 = mk_fiche($art3, 'DataTest Fiche Trois (non validée)', '75003', ['_idc_verification_status' => 'pending']);
wp_update_post(['ID' => $f3, 'post_status' => 'pending']);
foreach ([$f1, $f2, $f3] as $f) { wp_set_object_terms($f, [(int) $metier->term_id], 'metier'); }
update_post_meta($f1, '_idc_availability', wp_json_encode(['mon' => [['08:00', '18:00']], 'tue' => [['08:00', '18:00']], 'wed' => [['08:00', '18:00']], 'thu' => [['08:00', '18:00']], 'fri' => [['08:00', '18:00']], 'sat' => [], 'sun' => []]));
update_option('idc_automation_settings', array_merge((array) get_option('idc_automation_settings', []), ['artisan_auto_publish' => 1]));
echo "client #$client · artisans #$art1/#$art2/#$art3 · fiches #$f1/#$f2/#$f3 · métier « {$metier->name} » · base InnoDB : ", (int) $wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND engine = 'InnoDB'"), "/", (int) $wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"), " tables\n";

/* ── 1. Comptes ──────────────────────────────────────────────────────── */
section('1. Comptes : création artisan (inscription réelle), lien fiche unique, SIRET à l’inscription');
t('LOCAL', 'toutes les tables de la base en InnoDB (transactions, verrous de ligne)', (int) $wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND engine <> 'InnoDB'") === 0);
$S_OK = siret_valid('8123456780001'); $S_FERME = siret_valid('7123456780001'); $S_PANNE = siret_valid('6123456780001');
$out = workers([['register_artisan', ['email' => 'datatest.inscrit@example.test', 'siret' => $S_OK, 'company' => 'Entreprise DataTest Inscrite']]]);
$u = get_user_by('email', 'datatest.inscrit@example.test');
$fi = $u ? (int) ($wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_idc_user_id' AND meta_value = %s", (string) $u->ID))) : 0;
t('RÉEL', 'inscription artisan → compte (rôle artisan) + fiche liée créés', $u && in_array('artisan', (array) $u->roles, true) && $fi > 0, $u ? 'compte #' . $u->ID . ' fiche #' . $fi : trim($out[0]));
t('SIM', 'SIRET vérifié dès l’inscription (API simulée active) → fiche vérifiée et publiée automatiquement', $fi && get_post_meta($fi, '_idc_siret_verified', true) === '1' && get_post_status($fi) === 'publish' && get_post_meta($fi, '_idc_verification_status', true) === 'validated', $fi ? 'statut ' . get_post_status($fi) . ' · vérif ' . get_post_meta($fi, '_idc_verification_status', true) : '');
$out = workers([['register_artisan', ['email' => 'datatest.ferme@example.test', 'siret' => $S_FERME, 'company' => 'Entreprise DataTest Fermée']]]);
$u2 = get_user_by('email', 'datatest.ferme@example.test');
$fi2 = $u2 ? (int) $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_idc_user_id' AND meta_value = %s", (string) $u2->ID)) : 0;
t('SIM', 'SIRET d’entreprise fermée → fiche reste en attente, non publiée, SIRET non vérifié', $fi2 && get_post_status($fi2) === 'pending' && get_post_meta($fi2, '_idc_siret_verified', true) === '0');
$out = workers([['register_artisan', ['email' => 'datatest.panne@example.test', 'siret' => $S_PANNE, 'company' => 'Entreprise DataTest Panne']]]);
$u3 = get_user_by('email', 'datatest.panne@example.test');
$fi3 = $u3 ? (int) $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_idc_user_id' AND meta_value = %s", (string) $u3->ID)) : 0;
t('SIM', 'API SIRET en panne à l’inscription → aucune validation, fiche marquée à revérifier', $fi3 && get_post_status($fi3) === 'pending' && get_post_meta($fi3, '_idc_siret_pending_check', true) === $S_PANNE && get_post_meta($fi3, '_idc_siret_verified', true) === '');
t('LOCAL', 'inscription avec un e-mail déjà utilisé → refusée (pas de doublon de compte)', count(get_users(['search' => 'datatest.inscrit@example.test', 'search_columns' => ['user_email']])) === 1 && str_contains(workers([['register_artisan', ['email' => 'datatest.inscrit@example.test', 'siret' => $S_OK]]])[0], 'inscription=email'));
wp_set_current_user($admin);
$r = rest_do_request((new WP_REST_Request('POST', '/idc/v1/admin/item/artisan/' . $f2))->set_body_params([]));
$req = new WP_REST_Request('POST', '/idc/v1/admin/item/artisan/' . $f2); $req->set_header('content-type', 'application/json'); $req->set_body(wp_json_encode(['metas' => ['user_id' => (string) $art1]]));
$r = rest_do_request($req);
t('LOCAL', 'back-office : lier un compte déjà lié à une autre fiche → 409, lien inchangé', $r->get_status() === 409 && (int) get_post_meta($f2, '_idc_user_id', true) === $art2, 'status ' . $r->get_status());
wp_set_current_user(0);

/* ── 2. Demandes ─────────────────────────────────────────────────────── */
section('2. Demandes : référence unique, double soumission simultanée, attribution, duplication');
$ref1 = idc_demande_new_reference(); $ref2 = idc_demande_new_reference();
t('LOCAL', 'générateur de référence : format DVaammjj-XXXX et unicité vérifiée en base', preg_match('/^DV\d{6}-[A-Z0-9]{4}$/', $ref1) && $ref1 !== $ref2);
$out = workers([['devis', ['email' => 'datatest.client@example.test', 'categories' => [$metier->slug], 'ip' => '10.0.0.11']]]);
$d1 = (int) $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_idc_contact_email' AND meta_value = %s ORDER BY post_id DESC LIMIT 1", 'datatest.client@example.test'));
$notif = array_map('intval', (array) get_post_meta($d1, '_idc_artisans_notifies', true));
t('RÉEL', 'demande de devis (handler réel) → créée, rattachée au compte client, statut « sent »', $d1 && (int) get_post_meta($d1, '_idc_client_user_id', true) === $client && get_post_meta($d1, '_idc_status', true) === 'sent', $d1 ? 'demande #' . $d1 . ' ' . get_post_meta($d1, '_idc_reference', true) : trim($out[0]));
t('LOCAL', 'attribution : artisans notifiés = fiches publiées du métier (sans doublon, fiche non validée exclue)', $notif && count($notif) === count(array_unique($notif)) && in_array($f1, $notif, true) && !in_array($f3, $notif, true), 'notifiés : ' . implode(',', $notif));
t('LOCAL', 'classement : la fiche Gold est notifiée en premier', ($notif[0] ?? 0) === $f1);
$before = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_idc_contact_email' AND meta_value = %s", 'datatest.client2@example.test'));
$out = workers([
    ['devis', ['email' => 'datatest.client2@example.test', 'categories' => [$metier->slug], 'ip' => '10.0.0.12']],
    ['devis', ['email' => 'datatest.client2@example.test', 'categories' => [$metier->slug], 'ip' => '10.0.0.12']],
    ['devis', ['email' => 'datatest.client2@example.test', 'categories' => [$metier->slug], 'ip' => '10.0.0.12']],
]);
$after = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_idc_contact_email' AND meta_value = %s", 'datatest.client2@example.test'));
t('RÉEL', '3 soumissions SIMULTANÉES depuis la même IP (3 processus) → une seule demande créée', $after - $before === 1, 'créées : ' . ($after - $before) . ' · refus : ' . substr_count(implode('', $out), 'patienter'));
$dups = $wpdb->get_var("SELECT COUNT(*) FROM (SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_idc_reference' GROUP BY meta_value HAVING COUNT(*) > 1) x");
t('LOCAL', 'aucune référence de demande en double en base', (int) $dups === 0);
wp_set_current_user($admin);
$req = new WP_REST_Request('POST', '/idc/v1/admin/item/demande/' . $d1 . '/action'); $req->set_header('content-type', 'application/json'); $req->set_body(wp_json_encode(['action' => 'duplicate']));
$r = rest_do_request($req); $dup = (int) ($r->get_data()['id'] ?? 0);
t('LOCAL', 'duplication back-office → nouvelle référence, statut « pending », sans artisans notifiés ni réponses', $dup && get_post_meta($dup, '_idc_reference', true) !== get_post_meta($d1, '_idc_reference', true) && get_post_meta($dup, '_idc_status', true) === 'pending' && get_post_meta($dup, '_idc_artisans_notifies', true) === '' && get_post_meta($dup, '_idc_client_user_id', true) === '');
wp_set_current_user(0);

/* ── 3. Attribution / réponses des artisans ──────────────────────────── */
section('3. Réponses des artisans (leads) : un seul statut par artisan, fiche non validée exclue, demande close');
$out = workers([['lead', ['user' => $art1, 'demande' => $d1, 'status' => 'accepted']]]);
t('RÉEL', 'artisan notifié accepte → statut « accepted », réponse enregistrée une fois', get_post_meta($d1, '_idc_status', true) === 'accepted' && get_post_meta($d1, '_idc_lead_status_' . $f1, true) === 'accepted', trim($out[0]));
$out = workers([['lead', ['user' => $art1, 'demande' => $d1, 'status' => 'accepted']], ['lead', ['user' => $art1, 'demande' => $d1, 'status' => 'accepted']]]);
$nkeys = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $d1, '_idc_lead_status_' . $f1));
t('RÉEL', 'même artisan répond deux fois simultanément → une seule réponse stockée, statut inchangé', $nkeys === 1 && get_post_meta($d1, '_idc_status', true) === 'accepted');
$out = workers([['lead', ['user' => $art3, 'demande' => $d1, 'status' => 'accepted']]]);
t('RÉEL', 'artisan à la fiche NON validée → refusé, aucune réponse enregistrée', str_contains($out[0], 'valid') && get_post_meta($d1, '_idc_lead_status_' . $f3, true) === '', trim($out[0]));
$d_other = (int) wp_insert_post(['post_type' => 'demande_devis', 'post_status' => 'publish', 'post_title' => 'DataTest Demande hors zone', 'post_content' => 'x']);
foreach (['_idc_reference' => idc_demande_new_reference(), '_idc_status' => 'sent', '_idc_contact_email' => 'datatest.client@example.test', '_idc_code_postal' => '13001', '_idc_artisans_notifies' => [$f2]] as $k => $v) { update_post_meta($d_other, $k, $v); }
wp_set_object_terms($d_other, [(int) $metier->term_id], 'metier');
$out = workers([['lead', ['user' => $art1, 'demande' => $d_other, 'status' => 'accepted']]]);
t('RÉEL', 'artisan NON notifié (plafond / zone) → « demande ne vous est pas adressée »', str_contains($out[0], 'adress') && get_post_meta($d_other, '_idc_lead_status_' . $f1, true) === '', trim($out[0]));
idc_demande_set_status($d_other, 'cancelled', ['source' => 'admin']);
$out = workers([['lead', ['user' => $art2, 'demande' => $d_other, 'status' => 'accepted']]]);
t('RÉEL', 'demande annulée → plus aucune réponse possible', str_contains($out[0], 'close'));

/* ── 4. Statuts de demande ───────────────────────────────────────────── */
section('4. Statuts de demande : transitions métier, invariants, journal');
$d2 = (int) wp_insert_post(['post_type' => 'demande_devis', 'post_status' => 'publish', 'post_title' => 'DataTest Demande statuts', 'post_content' => 'x']);
update_post_meta($d2, '_idc_reference', idc_demande_new_reference()); update_post_meta($d2, '_idc_status', 'pending'); update_post_meta($d2, '_idc_client_user_id', $client);
t('LOCAL', 'parcours : pending → completed interdit (409)', is_wp_error(idc_demande_set_status($d2, 'completed', ['source' => 'front'])));
t('LOCAL', 'parcours : pending → sent → accepted → in_progress → completed autorisé', !is_wp_error(idc_demande_set_status($d2, 'sent', ['source' => 'front'])) && !is_wp_error(idc_demande_set_status($d2, 'accepted', ['source' => 'front'])) && !is_wp_error(idc_demande_set_status($d2, 'in_progress', ['source' => 'front'])) && !is_wp_error(idc_demande_set_status($d2, 'completed', ['source' => 'front'])));
t('LOCAL', 'terminée → en attente interdit même pour l’admin (invariant)', is_wp_error(idc_demande_set_status($d2, 'pending', ['source' => 'admin'])));
t('LOCAL', 'statut inconnu → 400', is_wp_error($e = idc_demande_set_status($d2, 'foo')) && $e->get_error_data()['status'] === 400);
update_post_meta($d1, '_idc_signed_at', current_time('mysql'));
t('LOCAL', 'demande signée → retour à « accepted/sent » interdit même pour l’admin', is_wp_error(idc_demande_set_status($d1, 'sent', ['source' => 'admin'])));
delete_post_meta($d1, '_idc_signed_at');
wp_set_current_user($admin);
$req = new WP_REST_Request('POST', '/idc/v1/admin/item/demande/' . $d2 . '/action'); $req->set_header('content-type', 'application/json'); $req->set_body(wp_json_encode(['action' => 'demande_status', 'value' => 'pending']));
$r = rest_do_request($req);
t('LOCAL', 'Kanban back-office passe par la voie officielle (refus 409 journalisé)', $r->get_status() === 409);
wp_set_current_user(0);
$log = array_reverse((array) get_option('idc_automation_log', []));
t('LOCAL', 'chaque changement de statut est journalisé (demande_statut)', (bool) array_filter(array_slice($log, 0, 15), static fn($e) => $e['task'] === 'demande_statut'));

/* ── 5. Rendez-vous ──────────────────────────────────────────────────── */
section('5. Rendez-vous : double réservation simultanée, doublon même client, transitions');
$slots = idc_rdv_slots($f1, 14);
$day = array_key_first($slots); $slot = $day ? $day . ' ' . $slots[$day][0] : '';
t('LOCAL', 'des créneaux réservables existent pour la fiche de test', $slot !== '', $slot);
$out = workers([['rdv', ['user' => $client, 'fiche' => $f1, 'slot' => $slot]], ['rdv', ['user' => $client2, 'fiche' => $f1, 'slot' => $slot]], ['rdv', ['user' => $client, 'fiche' => $f1, 'slot' => $slot]]]);
$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} a JOIN {$wpdb->postmeta} d ON d.post_id = a.post_id AND d.meta_key = '_idc_date_rdv' AND d.meta_value = %s WHERE a.meta_key = '_idc_artisan_post_id' AND a.meta_value = %s", $slot, (string) $f1));
t('RÉEL', '3 réservations SIMULTANÉES du même créneau (2 clients, 3 processus) → un seul RDV créé', $n === 1, 'RDV créés : ' . $n . ' · refus 409 : ' . substr_count(implode('', $out), 'réservé'));
$rdv = (int) $wpdb->get_var($wpdb->prepare("SELECT a.post_id FROM {$wpdb->postmeta} a JOIN {$wpdb->postmeta} d ON d.post_id = a.post_id AND d.meta_key = '_idc_date_rdv' AND d.meta_value = %s WHERE a.meta_key = '_idc_artisan_post_id' AND a.meta_value = %s LIMIT 1", $slot, (string) $f1));
t('LOCAL', 'créneau pris → absent des créneaux proposés ensuite', !in_array(substr($slot, 11), idc_rdv_slots($f1, 14)[$day] ?? [], true));
t('LOCAL', 'transition propose → confirme OK ; confirme → propose refusée ; annule → confirme refusée', $rdv && idc_rdv_set_status($rdv, 'confirme') === true && is_wp_error(idc_rdv_set_status($rdv, 'propose')) && idc_rdv_set_status($rdv, 'annule') === true && is_wp_error(idc_rdv_set_status($rdv, 'confirme')));
$art_user_notifs = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_notifications WHERE user_id = %d AND type = 'rdv_demande'", $art1));
t('LOCAL', 'notification interne « nouvelle demande de RDV » créée une seule fois pour l’artisan', $art_user_notifs === 1, 'notifs=' . $art_user_notifs);

/* ── 6. Avis ─────────────────────────────────────────────────────────── */
section('6. Avis : double dépôt simultané, rattachement, note recalculée');
$out = workers([['avis', ['user' => $client, 'fiche' => $f1]], ['avis', ['user' => $client, 'fiche' => $f1]]]);
$avis = get_posts(['post_type' => 'avis', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_query' => [['key' => '_idc_client_user_id', 'value' => (string) $client], ['key' => '_idc_artisan_post_id', 'value' => (string) $f1]]]);
t('RÉEL', '2 dépôts SIMULTANÉS du même client sur le même artisan → un seul avis', count($avis) === 1, 'avis : ' . count($avis) . ' · doublon : ' . substr_count(implode('', $out), 'doublon'));
t('LOCAL', 'avis rattaché au bon client et à la bonne fiche, auteur WordPress = client', $avis && (int) get_post_field('post_author', $avis[0]) === $client && (int) get_post_meta($avis[0], '_idc_artisan_post_id', true) === $f1);
t('LOCAL', 'relation réelle (RDV) → publication automatique, note de la fiche recalculée (1 avis, 5.00)', $avis && get_post_meta($avis[0], '_idc_status', true) === 'approved' && get_post_meta($f1, '_idc_rating_count', true) === '1' && get_post_meta($f1, '_idc_rating_avg', true) === '5.00');
$out = workers([['avis', ['user' => $client, 'fiche' => $f1]]]);
t('RÉEL', 'nouveau dépôt plus tard → refusé « doublon »', str_contains($out[0], 'doublon'));
idc_avis_set_status((int) $avis[0], 'hidden', ['source' => 'admin']);
t('LOCAL', 'avis masqué → note de la fiche recalculée à 0', get_post_meta($f1, '_idc_rating_count', true) === '0');

/* ── 7. Signature ────────────────────────────────────────────────────── */
section('7. Signature : une seule par demande (verrou + index unique), statut en cours');
$ds = (int) wp_insert_post(['post_type' => 'demande_devis', 'post_status' => 'publish', 'post_title' => 'DataTest Demande à signer', 'post_content' => 'x']);
foreach (['_idc_reference' => idc_demande_new_reference(), '_idc_status' => 'accepted', '_idc_client_user_id' => $client, '_idc_contact_email' => 'datatest.client@example.test', '_idc_lead_status_' . $f1 => 'accepted'] as $k => $v) { update_post_meta($ds, $k, $v); }
$out = workers([['sign', ['user' => $client, 'demande' => $ds]], ['sign', ['user' => $client, 'demande' => $ds]], ['sign', ['user' => $client, 'demande' => $ds]]]);
$nsig = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_signatures WHERE demande_id = %d", $ds));
t('RÉEL', '3 signatures SIMULTANÉES → une seule enregistrée, les autres 409', $nsig === 1 && substr_count(implode('', $out), '"success":true') === 1, 'signatures : ' . $nsig);
t('LOCAL', 'index unique en base sur demande_id', (int) $wpdb->get_var("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '{$wpdb->prefix}idc_signatures' AND non_unique = 0 AND column_name = 'demande_id'") >= 1);
t('LOCAL', 'demande passée « in_progress » et horodatage de signature posé', get_post_meta($ds, '_idc_status', true) === 'in_progress' && get_post_meta($ds, '_idc_signed_at', true) !== '');
t('LOCAL', 'notification « devis signé » créée une seule fois pour l’artisan ayant accepté', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_notifications WHERE user_id = %d AND type = 'devis_signe'", $art1)) === 1);

/* ── 8. Stripe (simulé) ──────────────────────────────────────────────── */
section('8. Abonnements : Stripe source de vérité (API simulée)');
$stripe_stub = static function ($pre, $args, $url) { return str_contains($url, 'api.stripe.com') ? ['response' => ['code' => 200, 'message' => 'OK'], 'body' => '{"object":"list","data":[]}', 'headers' => [], 'cookies' => []] : $pre; };
add_filter('pre_http_request', $stripe_stub, 5, 3);
update_post_meta($f2, '_idc_plan', 'silver'); // plan payant sur la fiche, aucun client Stripe sur le compte
if (idc_stripe_ready()) {
    idc_stripe_sync_all();
    t('SIM', 'fiche en plan Silver sans client Stripe → synchronisation : compte et fiche repassent « gratuit »', get_post_meta($f2, '_idc_plan', true) === 'gratuit' && get_user_meta($art2, '_idc_plan', true) === 'gratuit');
    update_user_meta($art2, '_idc_stripe_customer_id', 'cus_datatest'); update_user_meta($art2, '_idc_stripe_subscription_id', 'sub_datatest'); update_user_meta($art2, '_idc_stripe_status', 'active');
    idc_stripe_set_plan($art2, 'gold', []);
    idc_stripe_sync_all(); // Stripe (simulé) ne connaît aucun abonnement → résiliation effective
    t('SIM', 'résiliation côté Stripe (aucun abonnement trouvé) → plan gratuit, statut « canceled », fiche alignée', get_user_meta($art2, '_idc_plan', true) === 'gratuit' && get_user_meta($art2, '_idc_stripe_status', true) === 'canceled' && get_post_meta($f2, '_idc_plan', true) === 'gratuit');
} else { t('SIM', 'Stripe non configuré', null); }
remove_filter('pre_http_request', $stripe_stub, 5);
update_user_meta($art1, '_idc_plan', 'gold'); update_post_meta($f1, '_idc_plan', 'silver');
$res = idc_integrity_check(true);
t('LOCAL', 'contrôle de cohérence : fiche ≠ compte → fiche alignée sur le compte (valeur écrite par Stripe)', get_post_meta($f1, '_idc_plan', true) === 'gold' || get_post_meta($f1, '_idc_plan', true) === 'gratuit', 'fiche=' . get_post_meta($f1, '_idc_plan', true));
wp_set_current_user($admin);
$req = new WP_REST_Request('POST', '/idc/v1/admin/item/artisan/' . $f1); $req->set_header('content-type', 'application/json'); $req->set_body(wp_json_encode(['metas' => ['plan' => 'silver']]));
update_user_meta($art1, '_idc_stripe_subscription_id', 'sub_x'); update_user_meta($art1, '_idc_stripe_status', 'active');
$r = rest_do_request($req);
t('LOCAL', 'plan verrouillé par un abonnement Stripe actif → modification manuelle refusée (409)', $r->get_status() === 409, 'status ' . $r->get_status());
delete_user_meta($art1, '_idc_stripe_subscription_id'); delete_user_meta($art1, '_idc_stripe_status');
wp_set_current_user(0);

/* ── 9. Permissions ──────────────────────────────────────────────────── */
section('9. Permissions sur les nouvelles routes');
wp_set_current_user($gest);
t('LOCAL', 'gestionnaire : GET /integrity → 403', rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/integrity'))->get_status() === 403);
t('LOCAL', 'gestionnaire : POST /integrity/repair → 403', rest_do_request(new WP_REST_Request('POST', '/idc/v1/admin/integrity/repair'))->get_status() === 403);
wp_set_current_user($admin);
$r = rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/integrity'));
t('LOCAL', 'administrateur : GET /integrity → 200 avec total et liste', $r->get_status() === 200 && isset($r->get_data()['total'], $r->get_data()['anomalies']));
$r = rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/dashboard'));
$h = array_values(array_filter($r->get_data()['health'] ?? [], static fn($x) => ($x['key'] ?? '') === 'data'));
t('LOCAL', 'tableau de bord : ligne « Cohérence des données » présente', (bool) $h, $h ? $h[0]['detail'] : '');
wp_set_current_user(0);
t('LOCAL', 'visiteur : GET /integrity → 401', rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/integrity'))->get_status() === 401);

/* ── 10. Suppressions de comptes ─────────────────────────────────────── */
section('10. Suppressions autorisées : aucune référence orpheline');
$nb_notif_client = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_notifications WHERE user_id = %d", $client));
wp_delete_user($client);
t('LOCAL', 'suppression d’un client → notifications supprimées, liens client retirés des RDV/avis/demandes', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_notifications WHERE user_id = %d", $client)) === 0 && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_idc_client_user_id' AND meta_value = %s", (string) $client)) === 0, 'notifs avant : ' . $nb_notif_client);
t('LOCAL', 'la signature (preuve contractuelle) est conservée', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}idc_signatures WHERE demande_id = %d", $ds)) === 1);
wp_delete_user($art2);
t('LOCAL', 'suppression d’un artisan → fiche dissociée et dépubliée (plus de leads), SIRET conservé', get_post_meta($f2, '_idc_user_id', true) === '' && get_post_status($f2) === 'draft' && get_post_meta($f2, '_idc_user_deleted_at', true) !== '');
t('LOCAL', 'journal : suppression de compte tracée', (bool) array_filter(array_slice(array_reverse((array) get_option('idc_automation_log', [])), 0, 10), static fn($e) => $e['task'] === 'compte_supprime'));
$new = idc_integrity_check(false);
$new_codes = array_map(static fn($a) => $a['code'] . ':' . $a['count'], $new);
// Les anomalies préexistantes (données réelles) peuvent avoir été réparées en cours de route ;
// ce qui compte : aucune anomalie NOUVELLE créée par le scénario.
$base_by_code = []; foreach ($baseline as $a) { $base_by_code[$a['code']] = $a['count']; }
$nouvelles = array_filter($new, static fn($a) => $a['count'] > ($base_by_code[$a['code']] ?? 0));
t('LOCAL', 'contrôle de cohérence : aucune anomalie nouvelle après tout le scénario', !$nouvelles, 'avant : [' . implode(' ', $baseline_codes) . '] après : [' . implode(' ', $new_codes) . ']');

/* ── 11. Automatisations concurrentes ────────────────────────────────── */
section('11. Automatisations : deux exécutions simultanées');
$out = workers([['automations', ['slow' => 400]], ['automations', ['sleep' => 400]]]); // la 1re tient le verrou ~2 s, la 2e démarre pendant
$ran = substr_count(implode('', $out), '"ran":true');
t('RÉEL', '2 exécutions SIMULTANÉES du cron → une seule effectuée, l’autre ignorée et journalisée', $ran === 1 && (bool) array_filter(array_slice(array_reverse((array) get_option('idc_automation_log', [])), 0, 20), static fn($e) => $e['task'] === 'automatisations' && $e['result'] === 'ignoré'), 'exécutées : ' . $ran);

/* ── 12. Sauvegarde vérifiée ─────────────────────────────────────────── */
section('12. Sauvegarde : création vérifiée + manifeste');
wp_set_current_user($admin);
$r = rest_do_request(new WP_REST_Request('POST', '/idc/v1/admin/backups'));
$b = $r->get_data();
t('LOCAL', 'POST /backups → dump créé et VÉRIFIÉ (lignes écrites = lignes en base)', $r->get_status() === 200 && !empty($b['verified']) && ($b['tables'] ?? 0) >= 29, ($b['file'] ?? '') . ' · ' . ($b['rows'] ?? '?') . ' lignes');
$dir = ida_backups_dir() . '/' . dirname((string) ($b['file'] ?? 'x/x'));
$man = is_readable($dir . '/MANIFEST.json') ? json_decode(file_get_contents($dir . '/MANIFEST.json'), true) : null;
t('LOCAL', 'MANIFEST.json : tables, lignes, SHA-256 cohérent avec le fichier', is_array($man) && $man['verifie'] === true && $man['sha256'] === hash_file('sha256', $dir . '/' . basename((string) $b['file'])));
$list = rest_do_request(new WP_REST_Request('GET', '/idc/v1/admin/backups'))->get_data()['backups'] ?? [];
t('LOCAL', 'liste des sauvegardes : drapeau « vérifiée » exposé', (bool) array_filter($list, static fn($x) => ($x['name'] ?? '') === basename($dir) && ($x['verified'] ?? null) === true));
$GLOBALS['datatest_backup_dir'] = $dir;
wp_set_current_user(0);

/* ── Nettoyage ───────────────────────────────────────────────────────── */
section('Nettoyage');
cleanup();
if (!empty($GLOBALS['datatest_backup_dir']) && is_dir($GLOBALS['datatest_backup_dir'])) {
    foreach (glob($GLOBALS['datatest_backup_dir'] . '/*') ?: [] as $f) { @unlink($f); }
    @rmdir($GLOBALS['datatest_backup_dir']);
}
delete_transient('idc_integrity_summary');
$final = array_map(static fn($a) => $a['code'] . ':' . $a['count'], idc_integrity_check(false));
echo "données de test supprimées · cohérence finale : [" . implode(' ', $final) . "]\n";
printf("\nRÉSULTAT : %d réussis, %d échoués, %d ignorés\n", $pass, $fail, $skip);
exit($fail ? 1 : 0);
