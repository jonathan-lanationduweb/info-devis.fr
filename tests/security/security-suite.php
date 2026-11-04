<?php
/**
 * InfoDevis — suite de tests de sécurité reproductible (LOT3, 04/11/2026).
 *
 * Usage (CLI, à la racine du site, environnement LOCAL uniquement) :
 *   php tests/security/security-suite.php            → exécute tout, code de sortie 0 si tout passe
 *   php tests/security/security-suite.php --keep     → conserve les données de test (débogage)
 *
 * Principes :
 *  - refuse de s'exécuter si WP_ENVIRONMENT_TYPE n'est pas local/development ;
 *  - crée ses propres comptes/données de test (préfixe « sectest. ») puis les supprime ;
 *  - ne touche jamais au compte « jonathan » ni aux données existantes ;
 *  - n'affiche aucun mot de passe (générés en mémoire ; le mot de passe de la
 *    barrière HTTP est lu dans le dossier privé hors racine web) ;
 *  - teste à la fois en HTTP réel (visiteur, client, artisan) et via le serveur
 *    REST interne (gestionnaire, administrateur, 2FA).
 */

define('WP_USE_THEMES', false);
require __DIR__ . '/../../wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) {
    fwrite(STDERR, "Refus : cette suite ne s'exécute qu'en environnement local/development.\n");
    exit(2);
}

$KEEP   = in_array('--keep', $argv, true);
$HOME   = home_url();
$PRIV   = defined('IDC_PRIVATE_DIR') ? IDC_PRIVATE_DIR : 'C:/wamp64/prive-infodevis';
$BASIC  = '';
if (is_readable("$PRIV/LISEZ-MOI-ACCES-ADMIN.txt") && preg_match('/^Mot de passe : (\S+)/m', file_get_contents("$PRIV/LISEZ-MOI-ACCES-ADMIN.txt"), $m)) {
    $BASIC = 'Basic ' . base64_encode('equipe:' . $m[1]);
}

$results = [];
$pass = 0; $fail = 0; $skip = 0;
function t(string $name, $ok, string $detail = ''): void
{
    global $results, $pass, $fail, $skip;
    if ($ok === null) { $skip++; $state = 'SKIP'; }
    elseif ($ok) { $pass++; $state = 'PASS'; }
    else { $fail++; $state = 'FAIL'; }
    $results[] = [$state, $name, $detail];
    printf("%-4s %-78s %s\n", $state, mb_substr($name, 0, 78), $detail);
}
function section(string $s): void { echo "\n== $s ==\n"; }

/* ── HTTP helpers (loopback) ─────────────────────────────────────────────── */
function http(string $method, string $url, array $args = []): array
{
    global $BASIC;
    $args = array_merge(['method' => $method, 'timeout' => 20, 'redirection' => 0, 'sslverify' => false], $args);
    // Barrière amont : envoyée automatiquement sauf si le test veut mesurer SANS (basic => false).
    $withBasic = $args['basic'] ?? true;
    unset($args['basic']);
    if ($withBasic && $BASIC !== '' && preg_match('#/(infodevis-admin|wp-admin/(?!admin-(ajax|post)\.php))#', $url)) {
        $args['headers']['Authorization'] = $BASIC;
    }
    $r = wp_remote_request($url, $args);
    if (is_wp_error($r)) {
        return ['code' => 0, 'body' => $r->get_error_message(), 'headers' => [], 'cookies' => []];
    }
    return ['code' => (int) wp_remote_retrieve_response_code($r), 'body' => (string) wp_remote_retrieve_body($r),
            'headers' => wp_remote_retrieve_headers($r), 'cookies' => wp_remote_retrieve_cookies($r)];
}
/** Connexion HTTP réelle (wp-login.php) → cookies de session. */
function http_login(string $login, string $pwd): array
{
    global $HOME;
    $r = http('POST', $HOME . '/wp-login.php', ['body' => ['log' => $login, 'pwd' => $pwd, 'testcookie' => '1', 'redirect_to' => $HOME . '/'],
        'cookies' => [new WP_Http_Cookie(['name' => TEST_COOKIE, 'value' => 'WP Cookie check'])]]);
    return $r['cookies'];
}
function nonce_from(string $html, string $field): string
{
    return preg_match('/name="' . preg_quote($field, '/') . '"\s+value="([^"]+)"/', $html, $m)
        || preg_match('/id="' . preg_quote($field, '/') . '"[^>]*value="([^"]+)"/', $html, $m) ? $m[1] : '';
}
function del_transients_like(string $like): void
{
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '_transient_' . $like, '_transient_timeout_' . $like));
}

/* ── Données de test ────────────────────────────────────────────────────── */
section('Préparation des comptes et données de test');
$pw = static fn() => substr(strtr(base64_encode(random_bytes(18)), '+/', '-_'), 0, 20);
$users = [];
foreach ([['sectest.client', 'client'], ['sectest.client2', 'client'], ['sectest.artisan', 'artisan'], ['sectest.gestion', 'gestionnaire'], ['sectest.admin', 'administrator']] as [$login, $role]) {
    $u = get_user_by('login', $login);
    if ($u) { wp_delete_user($u->ID); }
    $p = $pw();
    $id = wp_insert_user(['user_login' => $login, 'user_pass' => $p, 'user_email' => "$login@example.test", 'role' => $role, 'display_name' => $login]);
    $users[$login] = ['id' => (int) $id, 'pwd' => $p, 'role' => $role];
}
// 2FA active sur l'équipe de test (TOTP), pour que l'API ne soit pas bloquée par la règle MFA.
if (class_exists('Two_Factor_Core')) {
    foreach (['sectest.gestion', 'sectest.admin'] as $l) {
        $totp = Two_Factor_Totp::get_instance();
        $totp->set_user_totp_key($users[$l]['id'], $totp->generate_key());
        update_user_meta($users[$l]['id'], Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY, ['Two_Factor_Totp']);
        update_user_meta($users[$l]['id'], Two_Factor_Core::PROVIDER_USER_META_KEY, 'Two_Factor_Totp');
    }
}
// Fiche artisan publiée liée au compte artisan de test.
$fiche_id = wp_insert_post(['post_type' => 'artisan', 'post_status' => 'publish', 'post_title' => 'SecTest Artisan SARL', 'post_content' => 'Fiche de test sécurité']);
update_post_meta($fiche_id, '_idc_user_id', $users['sectest.artisan']['id']);
update_post_meta($fiche_id, '_idc_availability', wp_json_encode(['mon' => [['08:00', '18:00']], 'tue' => [['08:00', '18:00']], 'wed' => [['08:00', '18:00']], 'thu' => [['08:00', '18:00']], 'fri' => [['08:00', '18:00']], 'sat' => [], 'sun' => []]));
// Demande de devis du client 1, acceptée (signable), notifiée à la fiche.
$demande_id = wp_insert_post(['post_type' => 'demande_devis', 'post_status' => 'publish', 'post_title' => 'SECTEST — demande', 'post_content' => 'Projet de test']);
foreach (['reference' => 'SECTEST-0001', 'status' => 'accepted', 'client_user_id' => $users['sectest.client']['id'], 'contact_email' => 'sectest.client@example.test', 'contact_name' => 'Sec Test'] as $k => $v) {
    update_post_meta($demande_id, '_idc_' . $k, $v);
}
update_post_meta($demande_id, '_idc_artisans_notifies', [$fiche_id]);
update_post_meta($demande_id, '_idc_lead_status_' . $fiche_id, 'accepted');
// Document KYC « privé » simulé (attachement marqué privé, sans fichier réel).
$kyc_id = wp_insert_post(['post_type' => 'attachment', 'post_status' => 'private', 'post_title' => 'SECTEST-kbis-prive', 'post_mime_type' => 'application/pdf', 'guid' => $HOME . '/wp-content/uploads/idc-private-test/sectest-kbis.pdf']);
update_post_meta($kyc_id, '_idc_private_document', 1);
$public_media_id = wp_insert_post(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'SECTEST-image-publique', 'post_mime_type' => 'image/png', 'guid' => $HOME . '/wp-content/uploads/sectest-public.png']);
echo "comptes : ", implode(', ', array_keys($users)), " · fiche #$fiche_id · demande #$demande_id · médias #$kyc_id (privé) / #$public_media_id (public)\n";
del_transients_like('idc_lp_%');
del_transients_like('idc_devis_rl_%');

/* ── 1. Visiteur anonyme (HTTP) ─────────────────────────────────────────── */
section('1. Visiteur anonyme — fichiers sensibles, énumération, API, en-têtes');
foreach ([
    ['/wp-config.php', [403]], ['/deploy/.env', [403]], ['/deploy/', [404]], ['/backups/', [403]], ['/.git/HEAD', [404]], ['/.gitignore', [404]],
    ['/README.md', [404]], ['/wp-content/themes/info-devis/package.json', [404]], ['/wp-content/themes/info-devis/node_modules/', [404]],
    ['/wp-content/themes/info-devis/.vscode/github-accounts.json', [404]], ['/wp-content/themes/info-devis/index.php', [403]],
    ['/wp-content/uploads/', [403]], ['/readme.html', [403]], ['/license.txt', [403]], ['/wp-content/debug.log', [403, 404]],
    ['/xmlrpc.php', [403]], ['/wp-json/idc/v1/admin/dashboard', [401]], ['/wp-json/wp/v2/users', [404]], ['/wp-json/wp/v2/users/1', [404]],
    ['/wp-json/wp/v2/demande_devis', [404]], ['/wp-json/wp/v2/avis', [404]], ['/wp-json/wp/v2/rdv', [404]],
] as [$path, $expected]) {
    $r = http('GET', $HOME . $path);
    t("GET $path → " . implode('/', $expected), in_array($r['code'], $expected, true), "obtenu {$r['code']}");
}
foreach (['/infodevis-admin/', '/wp-admin/', '/wp-admin/profile.php'] as $path) {
    $r = http('GET', $HOME . $path, ['basic' => false]);
    t("barrière amont sans identifiants : $path → 401", $r['code'] === 401 && isset($r['headers']['www-authenticate']), "obtenu {$r['code']}");
}
$r = http('GET', $HOME . '/infodevis-admin/');
t('barrière franchie mais non connecté → page de connexion équipe (pas l’application)', $r['code'] === 200 && str_contains($r['body'], 'name="log"') && !str_contains($r['body'], 'window.IDA'), "obtenu {$r['code']}");
$r = http('GET', $HOME . '/?author=1');
t('?author=1 ne révèle pas le login (301 vers l’accueil)', $r['code'] === 301 && rtrim((string) $r['headers']['location'], '/') === rtrim($HOME, '/'), "{$r['code']} → " . ($r['headers']['location'] ?? ''));
$r = http('GET', $HOME . '/author/jonathan/');
t('/author/<login>/ → 301 accueil', $r['code'] === 301, "obtenu {$r['code']}");
$r = http('GET', $HOME . '/author-sitemap.xml');
t('author-sitemap.xml vide', $r['code'] !== 200 || substr_count($r['body'], '<loc>') === 0, "{$r['code']} / " . substr_count($r['body'], '<loc>') . ' URL');
$r = http('POST', $HOME . '/xmlrpc.php', ['body' => '<methodCall><methodName>system.listMethods</methodName></methodCall>']);
t('XML-RPC system.listMethods refusé', $r['code'] === 403, "obtenu {$r['code']}");
$r = http('GET', $HOME . '/');
$h = $r['headers'];
foreach (['x-content-type-options' => 'nosniff', 'x-frame-options' => 'SAMEORIGIN', 'referrer-policy' => 'strict-origin', 'content-security-policy' => "frame-ancestors 'self'", 'permissions-policy' => 'camera=()'] as $hn => $needle) {
    t("en-tête $hn", isset($h[$hn]) && str_contains((string) $h[$hn], $needle), isset($h[$hn]) ? 'présent' : 'absent');
}
t('CSP Report-Only émise', isset($h['content-security-policy-report-only']) && str_contains((string) $h['content-security-policy-report-only'], 'script-src'));
t('Server ne révèle pas PHP (X-Powered-By absent)', !isset($h['x-powered-by']));
// Médiathèque : le document privé n'est pas listé.
$r = http('GET', $HOME . '/wp-json/wp/v2/media?per_page=100&search=SECTEST');
t('API médias : document KYC privé absent', $r['code'] === 200 && !str_contains($r['body'], 'SECTEST-kbis-prive'), "code {$r['code']}");
t('API médias : média public visible (non-régression)', $r['code'] === 200 && str_contains($r['body'], 'SECTEST-image-publique'));
$r = http('GET', $HOME . "/wp-json/wp/v2/media/$kyc_id");
t('API médias : accès direct au document privé refusé', in_array($r['code'], [401, 403, 404], true), "obtenu {$r['code']}");
// Exécution PHP dans uploads.
$probe = wp_upload_dir()['basedir'] . '/sectest-exec.php';
file_put_contents($probe, '<?php echo "EXEC";');
$r = http('GET', $HOME . '/wp-content/uploads/sectest-exec.php');
t('Aucune exécution PHP dans uploads/', $r['code'] === 403 && !str_contains($r['body'], 'EXEC'), "obtenu {$r['code']}");
@unlink($probe);

/* ── 2. Entrées malveillantes (HTTP, formulaires publics) ───────────────── */
section('2. Formulaire de devis — nonce, honeypot, XSS stocké, rate-limit');
$page = http('GET', $HOME . '/devis/');
$nonce = nonce_from($page['body'], 'idc_devis_nonce_front');
t('page /devis/ expose un nonce de formulaire', $nonce !== '');
$r = http('POST', $HOME . '/wp-admin/admin-post.php', ['body' => ['action' => 'idc_submit_devis2', 'idc_ajax' => '1', 'description' => 'sans nonce', 'first_name' => 'X', 'email' => 'x@example.test', 'ville' => 'Paris', 'categories' => ['plomberie'], 'consent_privacy' => '1']]);
t('devis sans nonce refusé', $r['code'] === 200 && str_contains($r['body'], '"success":false'), "code {$r['code']}");
$xss = '<script>alert("xss")</script>Projet <img src=x onerror=alert(1)> de test';
$before = (int) wp_count_posts('demande_devis')->publish;
$r = http('POST', $HOME . '/wp-admin/admin-post.php', ['body' => ['action' => 'idc_submit_devis2', 'idc_ajax' => '1', 'idc_devis_nonce_front' => $nonce, 'description' => $xss, 'first_name' => 'Sec<b>Test</b>', 'last_name' => 'XSS', 'email' => 'sectest.xss@example.test', 'ville' => 'Paris', 'code_postal' => '75001', 'categories' => ['plomberie'], 'urgency' => "normal' OR 1=1", 'consent_privacy' => '1']]);
$created = get_posts(['post_type' => 'demande_devis', 'post_status' => 'publish', 'numberposts' => 1, 'meta_key' => '_idc_contact_email', 'meta_value' => 'sectest.xss@example.test']);
t('devis avec nonce accepté (non-régression)', $r['code'] === 200 && str_contains($r['body'], '"success":true') && $created, "code {$r['code']}");
if ($created) {
    $d = $created[0];
    t('XSS stocké : aucune balise <script>/<img> conservée dans la description', !str_contains($d->post_content, '<script') && !str_contains($d->post_content, 'onerror'), mb_substr($d->post_content, 0, 60));
    t('nom de contact sans HTML', !str_contains((string) get_post_meta($d->ID, '_idc_contact_name', true), '<'));
    t('urgency hors énumération → valeur par défaut', get_post_meta($d->ID, '_idc_urgency', true) === 'normal');
    wp_delete_post($d->ID, true);
}
$r = http('POST', $HOME . '/wp-admin/admin-post.php', ['body' => ['action' => 'idc_submit_devis2', 'idc_ajax' => '1', 'idc_devis_nonce_front' => $nonce, 'description' => 'seconde demande immédiate', 'first_name' => 'Sec', 'email' => 'sectest.xss2@example.test', 'ville' => 'Paris', 'categories' => ['plomberie'], 'consent_privacy' => '1']]);
t('rate-limit devis (2 min / IP) actif', str_contains($r['body'], 'patienter') || str_contains($r['body'], '"success":false'));
$r = http('POST', $HOME . '/wp-admin/admin-post.php', ['body' => ['action' => 'idc_submit_devis2', 'idc_ajax' => '1', 'idc_devis_nonce_front' => $nonce, 'idc_website' => 'http://spam', 'description' => 'bot', 'first_name' => 'Bot', 'email' => 'bot@example.test', 'ville' => 'Paris', 'categories' => ['plomberie'], 'consent_privacy' => '1']]);
t('honeypot : soumission de robot refusée', str_contains($r['body'], '"success":false'));
del_transients_like('idc_devis_rl_%');

/* ── 3. Connexion : blocage et messages ─────────────────────────────────── */
section('3. Connexion — limitation des tentatives');
for ($i = 1; $i <= 6; $i++) {
    $r = http('POST', $HOME . '/wp-login.php', ['body' => ['log' => 'sectest.client', 'pwd' => 'MAUVAIS-' . $i, 'testcookie' => '1'], 'cookies' => [new WP_Http_Cookie(['name' => TEST_COOKIE, 'value' => 'WP Cookie check'])]]);
}
t('6e échec → blocage (erreur=locked)', str_contains((string) ($r['headers']['location'] ?? ''), 'erreur=locked'), $r['headers']['location'] ?? '');
$c = http_login('sectest.client', $users['sectest.client']['pwd']);
t('bon mot de passe refusé pendant le blocage (aucun cookie de session)', !array_filter($c, static fn($ck) => str_starts_with($ck->name, 'wordpress_logged_in')));
del_transients_like('idc_lp_%');
$cookies_client = http_login('sectest.client', $users['sectest.client']['pwd']);
t('connexion client OK après déblocage', (bool) array_filter($cookies_client, static fn($ck) => str_starts_with($ck->name, 'wordpress_logged_in')));
$flags = array_map(static fn($ck) => $ck->name . ':' . (isset($ck->httponly) ? 'httponly' : '?'), $cookies_client);
$cookies_artisan = http_login('sectest.artisan', $users['sectest.artisan']['pwd']);
$cookies_client2 = http_login('sectest.client2', $users['sectest.client2']['pwd']);

/* ── 4. Client / artisan connectés : accès interdits, CSRF, IDOR, rejeu ─── */
section('4. Client / artisan connectés — accès admin, nonce, propriété, rejeu');
$r = http('GET', $HOME . '/infodevis-admin/', ['cookies' => $cookies_client]);
t('client → /infodevis-admin/ refusé (403)', $r['code'] === 403, "obtenu {$r['code']}");
$r = http('GET', $HOME . '/wp-admin/', ['cookies' => $cookies_artisan]);
t('artisan → /wp-admin/ renvoyé vers son espace', $r['code'] === 302 && str_contains((string) $r['headers']['location'], '/dashboard/artisan/'), "{$r['code']}");
$r = http('GET', $HOME . '/wp-json/idc/v1/admin/bootstrap', ['cookies' => $cookies_client]);
t('client → API admin refusée', in_array($r['code'], [401, 403], true), "obtenu {$r['code']}");
$r = http('GET', $HOME . '/dashboard/client/', ['cookies' => $cookies_client]);
t('client → son espace accessible', $r['code'] === 200, "obtenu {$r['code']}");
$r = http('GET', $HOME . '/dashboard/artisan/', ['cookies' => $cookies_client]);
t('client → espace artisan interdit (redirection)', $r['code'] === 302, "obtenu {$r['code']}");
// CSRF : actions sans nonce.
$r = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_client, 'body' => ['action' => 'idc_message_send', 'demande_id' => $demande_id, 'fiche_id' => $fiche_id, 'body' => 'sans nonce']]);
t('AJAX message sans nonce → 403', $r['code'] === 403, "obtenu {$r['code']}");
$r = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_artisan, 'body' => ['action' => 'idc_artisan_document_upload', 'type' => 'kbis']]);
t('AJAX upload document sans nonce → 403', $r['code'] === 403, "obtenu {$r['code']}");
$r = http('POST', $HOME . '/wp-admin/admin-post.php', ['cookies' => $cookies_client, 'body' => ['action' => 'idc_client_profile', 'idc_section' => 'coordonnees', 'display_name' => 'Pirate']]);
t('admin-post profil sans nonce → redirection erreur, nom inchangé', $r['code'] === 302 && get_userdata($users['sectest.client']['id'])->display_name !== 'Pirate');
// IDOR (fonctions d'autorisation + HTTP).
wp_set_current_user($users['sectest.client2']['id']);
$u2 = wp_get_current_user();
t('IDOR messagerie : client 2 n’a aucun rôle dans le fil du client 1', function_exists('idc_msg_role_in_thread') && idc_msg_role_in_thread($demande_id, $fiche_id, $u2) === '');
t('IDOR signature : client 2 ne peut pas signer le devis du client 1', function_exists('idc_signature_can_sign') && !idc_signature_can_sign($demande_id, $u2));
wp_set_current_user($users['sectest.client']['id']);
t('propriété : client 1 peut signer SON devis accepté', idc_signature_can_sign($demande_id, wp_get_current_user()));
t('propriété : client 1 est bien « client » du fil', idc_msg_role_in_thread($demande_id, $fiche_id, wp_get_current_user()) === 'client');
wp_set_current_user($users['sectest.client']['id']);
t('un client n’a pas de fiche artisan', function_exists('idc_current_artisan_fiche') && idc_current_artisan_fiche() === null);
wp_set_current_user(0);
$r = http('GET', $HOME . "/dashboard/client/signature/?d=$demande_id", ['cookies' => $cookies_client2]);
t('IDOR page signature : client 2 ne voit pas le devis du client 1', $r['code'] !== 200 || !str_contains($r['body'], 'SECTEST-0001'), "code {$r['code']}");
// Rejeu : signature deux fois (client 1, nonce réel de la page).
$page = http('GET', $HOME . "/dashboard/client/signature/?d=$demande_id", ['cookies' => $cookies_client]);
$sn = nonce_from($page['body'], 'idc_sign_nonce');
if ($sn === '') {
    t('rejeu signature (nonce introuvable sur la page : test ignoré)', null);
} else {
    $png = 'data:image/png;base64,' . base64_encode(random_bytes(64));
    $r1 = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_client, 'body' => ['action' => 'idc_devis_sign', 'idc_sign_nonce' => $sn, 'demande_id' => $demande_id, 'signature_data' => $png]]);
    $r2 = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_client, 'body' => ['action' => 'idc_devis_sign', 'idc_sign_nonce' => $sn, 'demande_id' => $demande_id, 'signature_data' => $png]]);
    t('signature : 1re OK, rejeu refusé (409)', $r1['code'] === 200 && $r2['code'] === 409, "{$r1['code']} puis {$r2['code']}");
    $r3 = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_client2, 'body' => ['action' => 'idc_devis_sign', 'idc_sign_nonce' => $sn, 'demande_id' => $demande_id, 'signature_data' => $png]]);
    t('signature par un autre client → 403', $r3['code'] === 403, "obtenu {$r3['code']}");
}
// Téléversement interdit (artisan, nonce réel).
$page = http('GET', $HOME . '/dashboard/artisan/documents/', ['cookies' => $cookies_artisan]);
$dn = nonce_from($page['body'], 'idc_doc_nonce');
if ($dn === '') {
    t('upload .php (nonce introuvable : test ignoré)', null);
} else {
    $boundary = 'sectest' . wp_generate_password(8, false);
    $body = "--$boundary\r\nContent-Disposition: form-data; name=\"action\"\r\n\r\nidc_artisan_document_upload\r\n--$boundary\r\nContent-Disposition: form-data; name=\"idc_doc_nonce\"\r\n\r\n$dn\r\n--$boundary\r\nContent-Disposition: form-data; name=\"type\"\r\n\r\nkbis\r\n--$boundary\r\nContent-Disposition: form-data; name=\"document\"; filename=\"shell.php\"\r\nContent-Type: application/x-php\r\n\r\n<?php echo 1;\r\n--$boundary--\r\n";
    $r = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_artisan, 'headers' => ['Content-Type' => "multipart/form-data; boundary=$boundary"], 'body' => $body]);
    t('upload d’un .php refusé (400)', $r['code'] === 400 && str_contains($r['body'], 'Format'), "obtenu {$r['code']}");
    $body2 = str_replace(['shell.php', 'application/x-php', '<?php echo 1;'], ['img.png.php', 'image/png', "\x89PNG\r\n\x1a\n<?php"], $body);
    $r = http('POST', $HOME . '/wp-admin/admin-ajax.php', ['cookies' => $cookies_artisan, 'headers' => ['Content-Type' => "multipart/form-data; boundary=$boundary"], 'body' => $body2]);
    t('upload double extension .png.php refusé', $r['code'] === 400, "obtenu {$r['code']}");
}
// Créneaux publics : rate-limit.
del_transients_like('idc_lp_creneaux_%');
$last = 200;
for ($i = 0; $i < 125; $i++) { $last = http('GET', $HOME . "/wp-admin/admin-ajax.php?action=idc_creneaux&fiche=$fiche_id")['code']; if ($last === 429) break; }
t('créneaux publics : 429 après 120 appels / 10 min', $last === 429, "dernier code $last après " . ($i + 1) . ' appels');
del_transients_like('idc_lp_creneaux_%');

/* ── 5. Gestionnaire / administrateur (serveur REST interne) ────────────── */
section('5. Gestionnaire / administrateur — permissions par route et par objet');
$rest = static function (string $m, string $route, array $json = []) {
    $req = new WP_REST_Request($m, $route);
    if ($json) { $req->set_body(wp_json_encode($json)); $req->set_header('Content-Type', 'application/json'); }
    return rest_do_request($req);
};
wp_set_current_user($users['sectest.client']['id']);
t('client via REST interne → admin refusé', $rest('GET', '/idc/v1/admin/bootstrap')->get_status() === 403);
wp_set_current_user($users['sectest.gestion']['id']);
$cases = [['GET', '/idc/v1/admin/bootstrap', 200], ['GET', '/idc/v1/admin/list/demande', 200], ['GET', "/idc/v1/admin/item/demande/$demande_id", 200],
    ['GET', '/idc/v1/admin/settings', 403], ['GET', '/idc/v1/admin/backups', 403], ['DELETE', '/idc/v1/admin/backups', 403], ['POST', '/idc/v1/admin/automations/run', 403],
    ['POST', '/idc/v1/admin/payments/sync', 403], ['GET', '/idc/v1/admin/security/log', 403], ['GET', '/idc/v1/admin/item/demande/999999999', 404], ['GET', '/idc/v1/admin/item/inconnu/1', 404], ['GET', '/idc/v1/admin/list/inconnu', 404]];
foreach ($cases as [$m, $route, $exp]) {
    $s = $rest($m, $route)->get_status();
    t("gestionnaire $m $route → $exp", $s === $exp, "obtenu $s");
}
// Mass-assignment / références : un user_id inexistant est ignoré ; le contenu est filtré.
clean_post_cache($demande_id); // la signature (requête HTTP) a modifié la base : on relit sans cache
$status_before = (string) get_post_meta($demande_id, '_idc_status', true); // « in_progress » si la signature a réussi plus haut
$res = $rest('POST', "/idc/v1/admin/item/demande/$demande_id", ['metas' => ['client_user_id' => '999999999', 'status' => 'invalide', 'contact_name' => '<script>x</script>Nom'], 'content' => '<script>alert(1)</script><p>ok</p>']);
t('save : client_user_id inexistant ignoré', $res->get_status() === 200 && (int) get_post_meta($demande_id, '_idc_client_user_id', true) === $users['sectest.client']['id'], 'status ' . $res->get_status());
t('save : statut hors énumération ignoré', get_post_meta($demande_id, '_idc_status', true) === $status_before, "reste « $status_before »");
t('save : HTML retiré des métas texte', !str_contains((string) get_post_meta($demande_id, '_idc_contact_name', true), '<'));
t('save : <script> retiré du contenu (wp_kses_post)', !str_contains((string) get_post($demande_id)->post_content, '<script'));
$res = $rest('POST', "/idc/v1/admin/item/demande/$demande_id", ['thumbnail_id' => $kyc_id]);
t('save : un document privé ne peut pas devenir image à la une', !get_post_thumbnail_id($demande_id));
$res = $rest('POST', "/idc/v1/admin/item/artisan/$fiche_id/action", ['action' => 'duplicate']);
$dup = (int) ($res->get_data()['id'] ?? 0);
t('duplication : la copie n’hérite pas du compte lié', $dup > 0 && get_post_meta($dup, '_idc_user_id', true) === '', "copie #$dup");
if ($dup) { wp_delete_post($dup, true); }
$res = $rest('POST', '/idc/v1/admin/item/demande/abc', ['title' => 'x']);
t('identifiant non numérique → route inexistante (404)', $res->get_status() === 404, 'status ' . $res->get_status());
wp_set_current_user($users['sectest.admin']['id']);
foreach ([['GET', '/idc/v1/admin/settings', 200], ['GET', '/idc/v1/admin/backups', 200], ['GET', '/idc/v1/admin/security/log', 200]] as [$m, $route, $exp]) {
    $s = $rest($m, $route)->get_status();
    t("administrateur $m $route → $exp", $s === $exp, "obtenu $s");
}
delete_user_meta($users['sectest.gestion']['id'], Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY);
wp_set_current_user($users['sectest.gestion']['id']);
$res = $rest('GET', '/idc/v1/admin/bootstrap');
t('gestionnaire sans 2FA → API refusée (ida_mfa_required)', $res->get_status() === 403 && ($res->get_data()['code'] ?? '') === 'ida_mfa_required');
wp_set_current_user(0);

/* ── 6. Journal de sécurité ─────────────────────────────────────────────── */
section('6. Journal de sécurité');
$log = function_exists('idc_security_log_read') ? idc_security_log_read(50) : [];
t('échecs et blocage journalisés', (bool) array_filter($log, static fn($e) => $e['e'] === 'login_locked' && $e['s'] === 'sectest.client'));
t('aucun mot de passe dans le journal', !array_filter($log, static fn($e) => str_contains(json_encode($e), 'MAUVAIS-')));

/* ── Nettoyage ──────────────────────────────────────────────────────────── */
section('Nettoyage');
if (!$KEEP) {
    foreach ([$demande_id, $fiche_id, $kyc_id, $public_media_id] as $pid) { wp_delete_post($pid, true); }
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}idc_signatures WHERE demande_id = %d", $demande_id));
    foreach ($users as $l => $u) { wp_delete_user($u['id']); }
    foreach (get_posts(['post_type' => 'demande_devis', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_idc_contact_email', 'meta_value' => 'sectest.xss2@example.test', 'fields' => 'ids']) as $pid) { wp_delete_post($pid, true); }
    del_transients_like('idc_lp_%');
    del_transients_like('idc_devis_rl_%');
    echo "comptes et données de test supprimés\n";
} else {
    echo "(--keep) données conservées\n";
}

printf("\nRÉSULTAT : %d réussis, %d échoués, %d ignorés\n", $pass, $fail, $skip);
exit($fail ? 1 : 0);
