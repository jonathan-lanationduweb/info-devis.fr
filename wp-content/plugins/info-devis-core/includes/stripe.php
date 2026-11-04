<?php
/**
 * Info Devis Core — abonnements Stripe (mode test).
 *
 * Les clés sont définies dans wp-config.php (jamais dans le code ni côté
 * client) : IDC_STRIPE_PUBLIC, IDC_STRIPE_SECRET, IDC_STRIPE_PRICE_SILVER,
 * IDC_STRIPE_PRICE_GOLD, IDC_STRIPE_WEBHOOK_SECRET.
 *
 * Flux : page Tarifs pro -> Checkout Session (API REST Stripe) -> retour
 * espace membre -> webhook /wp-json/idc/v1/stripe-webhook (signature vérifiée,
 * idempotent) qui met à jour le plan de l'artisan.
 */

if (!defined('ABSPATH')) {
    exit;
}

function idc_stripe_ready(): bool
{
    return defined('IDC_STRIPE_SECRET') && IDC_STRIPE_SECRET !== ''
        && defined('IDC_STRIPE_PRICE_SILVER') && defined('IDC_STRIPE_PRICE_GOLD');
}

/** Appel API Stripe (form-encoded). Retourne le JSON décodé ou WP_Error. */
function idc_stripe_request(string $method, string $endpoint, array $body = [])
{
    if (!idc_stripe_ready()) {
        return new WP_Error('idc_stripe_off', 'Stripe non configuré.');
    }
    $args = [
        'method'  => $method,
        'timeout' => 15,
        'headers' => [
            'Authorization' => 'Bearer ' . IDC_STRIPE_SECRET,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ],
    ];
    if ($body) {
        $args['body'] = http_build_query($body);
        // Clé d'idempotence Stripe sur les écritures : un même appel rejoué (relance
        // réseau) ne crée pas deux objets côté Stripe.
        if ($method === 'POST') {
            $args['headers']['Idempotency-Key'] = substr(hash('sha256', $endpoint . '|' . $args['body'] . '|' . (int) (time() / 60)), 0, 48);
        }
    }
    // LOT4 : délai borné + une nouvelle tentative sur erreur réseau / 5xx / 429 ;
    // état du service mémorisé (sans secret) pour l'écran « État du système ».
    $response = function_exists('idc_remote_request')
        ? idc_remote_request('https://api.stripe.com/v1/' . ltrim($endpoint, '/'), $args, 1)
        : wp_remote_request('https://api.stripe.com/v1/' . ltrim($endpoint, '/'), $args);
    if (is_wp_error($response)) {
        idc_stripe_log_event('api', 0, 'erreur', 'api', $endpoint . ' : ' . $response->get_error_message());
        if (function_exists('idc_service_record')) {
            idc_service_record('stripe', false, 'réseau : ' . $response->get_error_message());
        }
        return $response;
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    $code = wp_remote_retrieve_response_code($response);
    if ($code >= 400) {
        $msg = (string) ($data['error']['message'] ?? ('Erreur Stripe HTTP ' . $code));
        // Les 4xx « métier » (objet introuvable, requête invalide) ne sont pas des pannes du service.
        if (function_exists('idc_service_record')) {
            idc_service_record('stripe', $code < 500 && $code !== 429 && $code !== 401, 'HTTP ' . $code . ' sur ' . $endpoint);
        }
        if (in_array($code, [401, 403, 429], true) || $code >= 500) {
            idc_stripe_log_event('api', 0, 'erreur', 'api', $endpoint . ' : HTTP ' . $code . ' — ' . mb_substr($msg, 0, 100));
        }
        return new WP_Error('idc_stripe_api', $msg, ['status' => $code]);
    }
    if (function_exists('idc_service_record')) {
        idc_service_record('stripe', true, $method . ' ' . $endpoint);
    }
    return $data;
}

/* ---------------------------------------------------------------------- */
/*  [idc_tarifs] — page Tarifs professionnels                               */
/* ---------------------------------------------------------------------- */

add_shortcode('idc_tarifs', static function (): string {
    // Offres et prix identiques à la page Tarifs Pro originale (views/home/tarifs.php).
    $plans = [
        'gratuit' => [
            'label' => 'Gratuit', 'prix' => '0€ /mois',
            'points' => ['Profil professionnel basique', '1 réalisation maximum (1 photo)', 'Badge « Référencé » (SIRET vérifié)', 'Système de prise de RDV en ligne'],
        ],
        'silver' => [
            'label' => 'Silver', 'prix' => '10€ /mois',
            'points' => ['5 réalisations (3 photos chacune)', 'Badge « Vérifié »', 'Visibilité renforcée', 'Articles blog (3/mois)'],
        ],
        'gold' => [
            'label' => 'Gold', 'prix' => '14€ /mois',
            'points' => ['Réalisations illimitées', 'Badge « Vérifié Pro »', 'Visibilité PRIORITAIRE (Top 5 garanti)', 'Articles blog illimités', 'Thème personnalisé'],
        ],
    ];

    $html = '';
    if (isset($_GET['abo']) && $_GET['abo'] === 'annule') {
        $html .= '<div class="idc-notice idc-notice--error">Le paiement a été annulé. Vous pouvez réessayer quand vous le souhaitez.</div>';
    }
    if (!idc_stripe_ready()) {
        $html .= '<div class="idc-notice idc-notice--error">Le paiement en ligne n’est pas encore configuré sur cet environnement.</div>';
    }

    $is_artisan = is_user_logged_in() && in_array('artisan', (array) wp_get_current_user()->roles, true);

    $html .= '<div class="idc-grid" style="grid-template-columns:repeat(auto-fit,minmax(250px,1fr));">';
    foreach ($plans as $key => $plan) {
        $html .= '<div class="idc-card" style="text-align:left;">';
        $html .= '<h3 class="idc-card__title" style="font-size:1.3rem;">' . esc_html($plan['label']) . '</h3>';
        $html .= '<p style="font-size:1.6rem;font-weight:700;color:var(--idc-brand,#207752);margin:4px 0 14px;">' . esc_html($plan['prix']) . '</p>';
        $html .= '<ul style="margin:0 0 18px;padding-left:18px;">';
        foreach ($plan['points'] as $point) {
            $html .= '<li>' . esc_html($point) . '</li>';
        }
        $html .= '</ul>';
        if ($key === 'gratuit') {
            $html .= '<a class="idc-btn idc-btn--brand" href="' . esc_url(home_url('/inscription/')) . '">Créer ma fiche</a>';
        } elseif ($is_artisan && idc_stripe_ready()) {
            $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
                . '<input type="hidden" name="action" value="idc_stripe_checkout" />'
                . '<input type="hidden" name="idc_plan" value="' . esc_attr($key) . '" />'
                . wp_nonce_field('idc_stripe_checkout', 'idc_stripe_nonce', true, false)
                . '<button type="submit" class="idc-btn">Choisir ' . esc_html($plan['label']) . '</button></form>';
        } else {
            $html .= '<a class="idc-btn" href="' . esc_url(home_url('/espace-membre/')) . '">Se connecter pour s’abonner</a>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    $html .= '<p style="font-size:0.85rem;color:#6b7280;">Paiement sécurisé par Stripe. Abonnement résiliable à tout moment.</p>';

    return $html;
});

/* ---------------------------------------------------------------------- */
/*  Création de la session Checkout                                        */
/* ---------------------------------------------------------------------- */

add_action('admin_post_idc_stripe_checkout', static function (): void {
    $back = home_url('/tarifs-pro/');

    if (!is_user_logged_in()
        || !isset($_POST['idc_stripe_nonce'])
        || !wp_verify_nonce($_POST['idc_stripe_nonce'], 'idc_stripe_checkout')) {
        wp_safe_redirect($back);
        exit;
    }
    $user = wp_get_current_user();
    if (!in_array('artisan', (array) $user->roles, true)) {
        wp_safe_redirect($back);
        exit;
    }

    $plan  = $_POST['idc_plan'] ?? '';
    $price = $plan === 'gold' ? IDC_STRIPE_PRICE_GOLD : ($plan === 'silver' ? IDC_STRIPE_PRICE_SILVER : '');
    if (!$price) {
        wp_safe_redirect($back);
        exit;
    }

    $session = idc_stripe_request('POST', 'checkout/sessions', [
        'mode'                            => 'subscription',
        'line_items[0][price]'            => $price,
        'line_items[0][quantity]'         => 1,
        // {CHECKOUT_SESSION_ID} est substitué par Stripe : permet la
        // vérification serveur au retour, sans dépendre du webhook (voir
        // idc_stripe_confirm_on_return). Indispensable en local où Stripe
        // ne peut pas joindre le site ; filet de sécurité en production.
        'success_url'                     => home_url('/dashboard/artisan/abonnement/?abo=ok&session_id={CHECKOUT_SESSION_ID}'),
        'cancel_url'                      => home_url('/tarifs-pro/?abo=annule'),
        'client_reference_id'             => $user->ID,
        'customer_email'                  => $user->user_email,
        'metadata[user_id]'               => $user->ID,
        'metadata[plan]'                  => $plan,
        'subscription_data[metadata][user_id]' => $user->ID,
        'subscription_data[metadata][plan]'    => $plan,
    ]);

    if (is_wp_error($session) || empty($session['url'])) {
        wp_safe_redirect(add_query_arg('abo', 'annule', $back));
        exit;
    }
    wp_redirect($session['url']); // Domaine Stripe : redirection externe volontaire.
    exit;
});

/* ---------------------------------------------------------------------- */
/*  Webhook Stripe — signature vérifiée + idempotence                      */
/* ---------------------------------------------------------------------- */

add_action('rest_api_init', static function (): void {
    register_rest_route('idc/v1', '/stripe-webhook', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true', // La signature Stripe fait office d'authentification.
        'callback'            => 'idc_stripe_webhook',
    ]);
});

function idc_stripe_verify_signature(string $payload, string $header): bool
{
    if (!defined('IDC_STRIPE_WEBHOOK_SECRET') || IDC_STRIPE_WEBHOOK_SECRET === '') {
        return false;
    }
    $timestamp  = '';
    $signatures = [];
    foreach (explode(',', $header) as $part) {
        [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($key === 't') {
            $timestamp = $value;
        } elseif ($key === 'v1') {
            $signatures[] = $value;
        }
    }
    if (!$timestamp || !$signatures) {
        return false;
    }
    // Tolérance de 5 minutes contre le rejeu.
    if (abs(time() - (int) $timestamp) > 300) {
        return false;
    }
    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, IDC_STRIPE_WEBHOOK_SECRET);
    foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
            return true;
        }
    }
    return false;
}

function idc_stripe_webhook(WP_REST_Request $request): WP_REST_Response
{
    $payload = $request->get_body();
    $header  = $request->get_header('stripe-signature') ?: '';

    if (!idc_stripe_verify_signature($payload, $header)) {
        // LOT4 : rejet journalisé (sans contenu) — un rejet répété signale un secret
        // de webhook erroné ou une tentative d'injection d'événements.
        idc_stripe_log_event('webhook', 0, 'erreur', 'webhook', 'signature invalide ou absente (' . ($header === '' ? 'sans en-tête' : 'en-tête présent') . ')');
        if (function_exists('idc_service_record')) {
            idc_service_record('stripe_webhook', false, 'signature invalide');
        }
        if (function_exists('idc_security_log')) {
            idc_security_log('stripe_webhook_rejected', '', $header === '' ? 'sans signature' : 'signature invalide');
        }
        return new WP_REST_Response(['error' => 'invalid signature'], 400);
    }

    $event = json_decode($payload, true);
    if (!is_array($event) || empty($event['id']) || empty($event['type'])) {
        idc_stripe_log_event('webhook', 0, 'erreur', 'webhook', 'charge utile invalide');
        return new WP_REST_Response(['error' => 'invalid payload'], 400);
    }
    if (function_exists('idc_service_record')) {
        idc_service_record('stripe_webhook', true, $event['type']);
    }

    // Idempotence : un événement déjà traité est accepté sans effet (relecture
    // sans cache : Stripe peut livrer le même événement deux fois en parallèle).
    wp_cache_delete('idc_stripe_events', 'options');
    $processed = get_option('idc_stripe_events', []);
    if (in_array($event['id'], $processed, true)) {
        idc_stripe_log_event($event['type'], 0, 'ignoré', 'webhook', 'événement déjà traité (' . $event['id'] . ')');
        return new WP_REST_Response(['status' => 'already processed'], 200);
    }
    // Marquage AVANT traitement : si Stripe relivre pendant le traitement, la copie est ignorée.
    $processed[] = $event['id'];
    update_option('idc_stripe_events', array_slice($processed, -200), false);

    $object = $event['data']['object'] ?? [];

    try {
    switch ($event['type']) {
        case 'checkout.session.completed':
            $user_id = (int) ($object['metadata']['user_id'] ?? $object['client_reference_id'] ?? 0);
            $plan    = sanitize_key($object['metadata']['plan'] ?? '');
            if ($user_id && in_array($plan, ['silver', 'gold'], true)) {
                idc_stripe_set_plan($user_id, $plan, [
                    'customer'     => (string) ($object['customer'] ?? ''),
                    'subscription' => (string) ($object['subscription'] ?? ''),
                ]);
                $user = get_userdata($user_id);
                if ($user) {
                    idc_send_mail('abonnement_active', $user->user_email, ['{plan}' => ucfirst($plan)]);
                }
                idc_stripe_log_event($event['type'], $user_id, 'ok', 'webhook', 'plan ' . $plan . ' activé');
                idc_stripe_cancel_other_subs($user_id, (string) ($object['subscription'] ?? ''));
            } else {
                idc_stripe_log_event($event['type'], $user_id, 'ignoré', 'webhook', 'metadata incomplète');
            }
            break;

        // Renouvellement réussi : mise à jour de la période et du statut.
        case 'invoice.paid':
            $user_id = idc_stripe_user_from_customer((string) ($object['customer'] ?? ''));
            if ($user_id) {
                update_user_meta($user_id, '_idc_stripe_status', 'active');
                delete_user_meta($user_id, '_idc_stripe_past_due_since');
                $period_end = (int) ($object['lines']['data'][0]['period']['end'] ?? 0);
                if ($period_end) {
                    update_user_meta($user_id, '_idc_stripe_period_end', gmdate('Y-m-d H:i:s', $period_end));
                }
                idc_stripe_log_event($event['type'], $user_id, 'ok', 'webhook', 'période prolongée');
            }
            break;

        // Changement de formule (upgrade/downgrade) ou annulation programmée.
        case 'customer.subscription.updated':
            $user_id = (int) ($object['metadata']['user_id'] ?? 0)
                ?: idc_stripe_user_from_customer((string) ($object['customer'] ?? ''));
            if ($user_id) {
                $price = (string) ($object['items']['data'][0]['price']['id'] ?? '');
                $plan  = idc_stripe_plan_from_price($price);
                if (in_array($object['status'] ?? '', ['active', 'trialing', 'past_due'], true) && $plan !== '') {
                    idc_stripe_set_plan($user_id, $plan, [
                        'customer'     => (string) ($object['customer'] ?? ''),
                        'subscription' => (string) ($object['id'] ?? ''),
                    ]);
                }
                update_user_meta($user_id, '_idc_stripe_status', (string) ($object['status'] ?? ''));
                if (($object['status'] ?? '') === 'active') {
                    delete_user_meta($user_id, '_idc_stripe_past_due_since');
                }
                update_user_meta($user_id, '_idc_stripe_cancel_at_period_end', empty($object['cancel_at_period_end']) ? '0' : '1');
                if (!empty($object['current_period_end'])) {
                    update_user_meta($user_id, '_idc_stripe_period_end', gmdate('Y-m-d H:i:s', (int) $object['current_period_end']));
                }
                idc_stripe_log_event($event['type'], $user_id, 'ok', 'webhook', 'statut ' . ($object['status'] ?? '?') . ($plan ? ', plan ' . $plan : ''));
            }
            break;

        case 'invoice.payment_failed':
            $user_id = idc_stripe_user_from_customer((string) ($object['customer'] ?? ''));
            if ($user_id) {
                update_user_meta($user_id, '_idc_stripe_status', 'past_due');
                // Départ du délai de grâce (l'accès est maintenu N jours,
                // puis idc_task_grace_paiements repasse le compte en gratuit).
                if (!get_user_meta($user_id, '_idc_stripe_past_due_since', true)) {
                    update_user_meta($user_id, '_idc_stripe_past_due_since', current_time('mysql'));
                }
                if ($user = get_userdata($user_id)) {
                    idc_send_mail('paiement_echec', $user->user_email, ['{plan}' => '']);
                }
                idc_stripe_log_event($event['type'], $user_id, 'ok', 'webhook', 'échec de paiement notifié, délai de grâce ouvert');
            }
            break;

        case 'customer.subscription.deleted':
            $user_id = (int) ($object['metadata']['user_id'] ?? 0);
            if (!$user_id) {
                $user_id = idc_stripe_user_from_customer((string) ($object['customer'] ?? ''));
            }
            if ($user_id) {
                $ancien_plan = (string) get_user_meta($user_id, '_idc_plan', true);
                idc_stripe_set_plan($user_id, 'gratuit', []);
                update_user_meta($user_id, '_idc_stripe_status', 'canceled');
                if ($user = get_userdata($user_id)) {
                    idc_send_mail('abonnement_annule', $user->user_email, [
                        '{plan}' => ucfirst($ancien_plan ?: 'payante'),
                    ], ['type' => 'user', 'id' => $user_id]);
                }
                idc_stripe_log_event($event['type'], $user_id, 'ok', 'webhook', 'retour au plan gratuit');
            }
            break;
    }

    } catch (Throwable $e) {
        // Traitement interrompu : on retire la marque pour que Stripe relivre
        // l'événement (réponse 500), et on journalise sans donnée sensible.
        wp_cache_delete('idc_stripe_events', 'options');
        $processed = array_values(array_diff((array) get_option('idc_stripe_events', []), [$event['id']]));
        update_option('idc_stripe_events', $processed, false);
        idc_stripe_log_event($event['type'], 0, 'erreur', 'webhook', 'exception : ' . mb_substr($e->getMessage(), 0, 120));
        return new WP_REST_Response(['error' => 'processing failed'], 500);
    }

    return new WP_REST_Response(['status' => 'ok'], 200);
}

/** Applique un plan à l'utilisateur ET à sa fiche artisan. */
function idc_stripe_set_plan(int $user_id, string $plan, array $stripe_ids): void
{
    update_user_meta($user_id, '_idc_plan', $plan);
    if (!empty($stripe_ids['customer'])) {
        update_user_meta($user_id, '_idc_stripe_customer_id', $stripe_ids['customer']);
    }
    if (!empty($stripe_ids['subscription'])) {
        update_user_meta($user_id, '_idc_stripe_subscription_id', $stripe_ids['subscription']);
    }
    $fiche = get_posts([
        'post_type'   => 'artisan',
        'post_status' => 'any',
        'numberposts' => 1,
        'fields'      => 'ids',
        'meta_key'    => '_idc_user_id',
        'meta_value'  => $user_id,
    ]);
    if ($fiche) {
        update_post_meta((int) $fiche[0], '_idc_plan', $plan);
    }
}

function idc_stripe_user_from_customer(string $customer_id): int
{
    if (!$customer_id) {
        return 0;
    }
    $users = get_users([
        'meta_key'   => '_idc_stripe_customer_id',
        'meta_value' => $customer_id,
        'number'     => 1,
        'fields'     => 'ID',
    ]);
    return $users ? (int) $users[0] : 0;
}

/* ---------------------------------------------------------------------- */
/*  Journal des événements Stripe (sans secrets)                           */
/* ---------------------------------------------------------------------- */

/** Journalise un événement Stripe traité (webhook, retour Checkout, sync). */
function idc_stripe_log_event(string $type, int $user_id, string $result, string $source, string $detail = ''): void
{
    wp_cache_delete('idc_stripe_event_log', 'options'); // LOT4 : écritures concurrentes (webhook + cron)
    $log   = (array) get_option('idc_stripe_event_log', []);
    $log[] = [
        'date'   => current_time('mysql'),
        'type'   => $type,
        'user'   => $user_id,
        'result' => $result,   // ok | erreur | ignoré
        'source' => $source,   // webhook | retour | sync | admin
        'detail' => mb_substr($detail, 0, 160),
    ];
    update_option('idc_stripe_event_log', array_slice($log, -100), false);
}

/** Price ID → plan InfoDevis (les Price IDs restent dans wp-config). */
function idc_stripe_plan_from_price(string $price_id): string
{
    if ($price_id !== '' && defined('IDC_STRIPE_PRICE_GOLD') && $price_id === IDC_STRIPE_PRICE_GOLD) {
        return 'gold';
    }
    if ($price_id !== '' && defined('IDC_STRIPE_PRICE_SILVER') && $price_id === IDC_STRIPE_PRICE_SILVER) {
        return 'silver';
    }
    return '';
}

/* ---------------------------------------------------------------------- */
/*  Confirmation au retour de Checkout (sans dépendre du webhook)          */
/* ---------------------------------------------------------------------- */

/**
 * Au retour de Stripe (?abo=ok&session_id=cs_…), vérifie la session côté
 * serveur et active le plan immédiatement. Stripe reste la source de vérité :
 * on ne fait confiance qu'à la réponse de l'API, jamais aux paramètres d'URL.
 * Idempotent : réappliquer le même plan est sans effet.
 */
add_action('template_redirect', 'idc_stripe_confirm_on_return');
function idc_stripe_confirm_on_return(): void
{
    if (!isset($_GET['session_id']) || !is_user_logged_in() || !idc_stripe_ready()) {
        return;
    }
    $session_id = sanitize_text_field(wp_unslash($_GET['session_id']));
    if (!preg_match('/^cs_[a-zA-Z0-9_]+$/', $session_id)) {
        return;
    }
    $session = idc_stripe_request('GET', 'checkout/sessions/' . rawurlencode($session_id));
    if (is_wp_error($session)) {
        idc_stripe_log_event('checkout.retour', get_current_user_id(), 'erreur', 'retour', $session->get_error_message());
        return;
    }
    $user_id = (int) ($session['metadata']['user_id'] ?? $session['client_reference_id'] ?? 0);
    // La session doit appartenir à l'utilisateur connecté et être payée.
    if ($user_id !== get_current_user_id() || ($session['payment_status'] ?? '') !== 'paid') {
        idc_stripe_log_event('checkout.retour', $user_id, 'ignoré', 'retour', 'session non payée ou utilisateur différent');
        return;
    }
    $plan = sanitize_key($session['metadata']['plan'] ?? '');
    if (!in_array($plan, ['silver', 'gold'], true)) {
        return;
    }
    $deja = get_user_meta($user_id, '_idc_plan', true) === $plan
        && get_user_meta($user_id, '_idc_stripe_subscription_id', true) === (string) ($session['subscription'] ?? '');
    idc_stripe_set_plan($user_id, $plan, [
        'customer'     => (string) ($session['customer'] ?? ''),
        'subscription' => (string) ($session['subscription'] ?? ''),
    ]);
    if (!$deja) {
        $user = get_userdata($user_id);
        if ($user) {
            idc_send_mail('abonnement_active', $user->user_email, ['{plan}' => ucfirst($plan)]);
        }
        idc_stripe_log_event('checkout.retour', $user_id, 'ok', 'retour', 'plan ' . $plan . ' activé au retour de Checkout');
        idc_stripe_cancel_other_subs($user_id, (string) ($session['subscription'] ?? ''));
    }
}

/**
 * Lors d'un changement de formule via un nouveau Checkout, annule les autres
 * abonnements actifs du même utilisateur pour éviter une double facturation.
 * Ne touche qu'aux abonnements portant son user_id en metadata.
 */
function idc_stripe_cancel_other_subs(int $user_id, string $keep_subscription_id): void
{
    if ($keep_subscription_id === '') {
        return;
    }
    $search = idc_stripe_request('GET', 'subscriptions/search?limit=10&query=' . rawurlencode("metadata['user_id']:'" . $user_id . "' AND status:'active'"));
    if (is_wp_error($search)) {
        return;
    }
    foreach ((array) ($search['data'] ?? []) as $sub) {
        if (($sub['id'] ?? '') !== $keep_subscription_id) {
            $done = idc_stripe_request('DELETE', 'subscriptions/' . rawurlencode($sub['id']));
            idc_stripe_log_event('subscription.remplacée', $user_id, is_wp_error($done) ? 'erreur' : 'ok', 'sync',
                'ancien abonnement annulé lors du changement de formule');
        }
    }
}

/* ---------------------------------------------------------------------- */
/*  Synchronisation Stripe → WordPress (source de vérité : Stripe)         */
/* ---------------------------------------------------------------------- */

/**
 * Synchronise un utilisateur depuis Stripe : abonnement actif le plus récent
 * (par customer, sinon par metadata user_id) → plan, statut, période, ids.
 * Retourne un court libellé de résultat.
 */
function idc_stripe_sync_user(int $user_id): string
{
    $customer = (string) get_user_meta($user_id, '_idc_stripe_customer_id', true);
    $subs     = null;

    if ($customer !== '') {
        $subs = idc_stripe_request('GET', 'subscriptions?status=all&limit=10&customer=' . rawurlencode($customer));
    }
    // Repli : retrouver par metadata (customer absent côté WP, invalide ou
    // provenant d'un autre environnement de test).
    if ($subs === null || is_wp_error($subs) || empty($subs['data'])) {
        $search = idc_stripe_request('GET', 'subscriptions/search?limit=10&query=' . rawurlencode("metadata['user_id']:'" . $user_id . "'"));
        if (!is_wp_error($search)) {
            $subs = $search;
        }
    }
    if ($subs === null || is_wp_error($subs)) {
        return is_wp_error($subs) ? 'erreur API : ' . $subs->get_error_message() : 'aucun identifiant client Stripe';
    }

    // Abonnement pertinent : actif/trialing/past_due le plus récent, sinon le plus récent tout court.
    $active = null;
    foreach ((array) ($subs['data'] ?? []) as $s) {
        if (in_array($s['status'], ['active', 'trialing', 'past_due'], true)) {
            if (!$active || $s['created'] > $active['created']) {
                $active = $s;
            }
        }
    }

    if ($active) {
        $price = (string) ($active['items']['data'][0]['price']['id'] ?? '');
        $plan  = idc_stripe_plan_from_price($price) ?: sanitize_key($active['metadata']['plan'] ?? '');
        if (!in_array($plan, ['silver', 'gold'], true)) {
            return 'abonnement actif mais price inconnu';
        }
        idc_stripe_set_plan($user_id, $plan, [
            'customer'     => (string) ($active['customer'] ?? ''),
            'subscription' => (string) ($active['id'] ?? ''),
        ]);
        update_user_meta($user_id, '_idc_stripe_status', (string) $active['status']);
        if ((string) $active['status'] === 'active') {
            delete_user_meta($user_id, '_idc_stripe_past_due_since');
        }
        // current_period_end : au niveau abonnement (anciennes versions d'API)
        // ou au niveau de l'item (versions récentes).
        $period_end = (int) ($active['current_period_end'] ?? $active['items']['data'][0]['current_period_end'] ?? 0);
        if ($period_end) {
            update_user_meta($user_id, '_idc_stripe_period_end', gmdate('Y-m-d H:i:s', $period_end));
        }
        update_user_meta($user_id, '_idc_stripe_cancel_at_period_end', empty($active['cancel_at_period_end']) ? '0' : '1');
        return 'plan ' . $plan . ' (' . $active['status'] . ')';
    }

    // Aucun abonnement actif : retour au plan gratuit si un plan payant traînait.
    $plan_actuel = (string) get_user_meta($user_id, '_idc_plan', true);
    if (in_array($plan_actuel, ['silver', 'gold'], true)) {
        idc_stripe_set_plan($user_id, 'gratuit', []);
        update_user_meta($user_id, '_idc_stripe_status', 'canceled');
        delete_user_meta($user_id, '_idc_stripe_past_due_since');
        return 'aucun abonnement actif → gratuit';
    }
    return 'aucun abonnement (inchangé)';
}

/** Synchronise tous les artisans concernés. Retourne un résumé [user_id => résultat]. */
function idc_stripe_sync_all(): array
{
    if (!idc_stripe_ready()) {
        return [];
    }
    $resultats = [];

    // 1. Tous les utilisateurs ayant déjà un customer Stripe.
    $ids = get_users(['meta_key' => '_idc_stripe_customer_id', 'fields' => 'ID']);

    // 2. + les abonnements récents côté Stripe dont le user_id est en metadata
    //    (rattrape les paiements dont ni le webhook ni le retour n'ont abouti).
    $recents = idc_stripe_request('GET', 'subscriptions?status=all&limit=20');
    if (!is_wp_error($recents)) {
        foreach ((array) ($recents['data'] ?? []) as $s) {
            $uid = (int) ($s['metadata']['user_id'] ?? 0);
            if ($uid > 0) {
                $ids[] = $uid;
            }
        }
    }

    foreach (array_unique(array_map('intval', $ids)) as $uid) {
        if ($uid > 0 && get_userdata($uid)) {
            $resultat = idc_stripe_sync_user($uid);
            $resultats[$uid] = $resultat;
            idc_stripe_log_event('sync', $uid, str_starts_with($resultat, 'erreur') ? 'erreur' : 'ok', 'sync', $resultat);
        }
    }

    // 3. LOT5 : un plan payant sans aucun client Stripe n'a pas de source de vérité →
    //    retour au plan gratuit (compte + fiche). Un client Stripe connu est traité en 1.
    $paid = ['silver', 'gold', 'pro', 'illimite', 'starter'];
    foreach (get_posts(['post_type' => 'artisan', 'post_status' => ['publish', 'pending', 'draft', 'private'], 'numberposts' => -1, 'fields' => 'ids']) as $fid) {
        $uid = (int) get_post_meta($fid, '_idc_user_id', true);
        if (!$uid || !get_userdata($uid) || isset($resultats[$uid])) {
            continue;
        }
        $fplan = (string) get_post_meta($fid, '_idc_plan', true);
        $uplan = (string) get_user_meta($uid, '_idc_plan', true);
        if ((in_array($fplan, $paid, true) || in_array($uplan, $paid, true)) && (string) get_user_meta($uid, '_idc_stripe_customer_id', true) === '') {
            idc_stripe_set_plan($uid, 'gratuit', []);
            $resultats[$uid] = 'plan payant sans client Stripe → gratuit';
            idc_stripe_log_event('sync', $uid, 'ok', 'sync', $resultats[$uid]);
        } elseif ($fplan !== $uplan && $uplan !== '') {
            update_post_meta($fid, '_idc_plan', $uplan); // la fiche reflète le compte (écrit par Stripe)
        }
    }
    update_option('idc_stripe_last_sync', current_time('mysql'), false);
    return $resultats;
}

/* Cron de rattrapage : réconcilie Stripe → WordPress même sans webhook
   (indispensable en local, filet de sécurité en production). */
add_action('idc_stripe_sync_cron', 'idc_stripe_sync_all');
add_action('init', static function (): void {
    if (idc_stripe_ready() && !wp_next_scheduled('idc_stripe_sync_cron')) {
        wp_schedule_event(time() + 300, 'hourly', 'idc_stripe_sync_cron');
    }
});
