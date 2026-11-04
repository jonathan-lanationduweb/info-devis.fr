<?php
/**
 * Info Devis Core — automatisations.
 *
 * Principe : le système exécute le fonctionnement normal ; l'administrateur
 * supervise et traite les exceptions. Tous les délais sont configurables
 * (InfoDevis Admin → Réglages → Automatisations), rien n'est codé en dur.
 *
 * Tâches du cron horaire idc_automations_cron :
 *   - rappels_rdv       : rappel avant rendez-vous confirmé (client + artisan)
 *   - demandes_avis     : demande d'avis après intervention terminée
 *   - relances_devis    : relance des artisans sur demandes sans réponse
 *   - grace_paiements   : fin du délai de grâce après échec de paiement
 *   - demandes_bloquees : alerte sur demandes en attente anormalement longues
 *
 * Journal : option idc_automation_log (200 dernières entrées, sans données
 * personnelles inutiles ni secrets).
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------------------------------------------------------------------- */
/*  Réglages (tous modifiables dans InfoDevis Admin)                       */
/* ---------------------------------------------------------------------- */

function idc_automation_defaults(): array
{
    return [
        // Matching (décision métier du 31/08/2026 : « top 5 »)
        'matching_max'         => 5,
        // Relances des demandes de devis sans réponse
        'relance_devis_jours'  => 3,
        'relance_devis_max'    => 2,
        // Alerte admin si une demande reste en attente trop longtemps
        'demande_bloquee_jours' => 2,
        // Rappel avant rendez-vous (heures)
        'rappel_rdv_heures'    => 24,
        // Demande d'avis après intervention terminée (jours)
        'avis_delai_jours'     => 2,
        // Publication automatique (décisions métier du 31/08/2026)
        'artisan_auto_publish' => 1,
        'avis_auto_publish'    => 1,
        // Rappel « profil incomplet » (score < seuil, au plus 1 par période)
        'profil_seuil_score'   => 60,
        'profil_rappel_jours'  => 30,
        // Délai de grâce après échec de paiement (jours)
        'grace_jours'          => 7,
        // Nouvelle tentative des emails échoués
        'email_retry_max'      => 3,
        'email_retry_minutes'  => 15, // 1re retentative ; backoff x4 ensuite
    ];
}

function idc_automation_settings(): array
{
    $saved = get_option('idc_automation_settings', []);
    return array_merge(idc_automation_defaults(), is_array($saved) ? $saved : []);
}

function idc_automation_get(string $key): int
{
    return (int) (idc_automation_settings()[$key] ?? idc_automation_defaults()[$key] ?? 0);
}

/* ---------------------------------------------------------------------- */
/*  Journal des automatisations                                            */
/* ---------------------------------------------------------------------- */

function idc_automation_log(string $task, string $objet, string $result, string $detail = '', float $duree = 0): void
{
    wp_cache_delete('idc_automation_log', 'options'); // LOT5 : écritures concurrentes (cron + requêtes)
    $log   = (array) get_option('idc_automation_log', []);
    $log[] = [
        'date'   => current_time('mysql'),
        'task'   => $task,
        'objet'  => mb_substr($objet, 0, 80),
        'result' => $result, // ok | erreur | ignoré
        'detail' => mb_substr($detail, 0, 160),
        'duree'  => round($duree, 2),
    ];
    update_option('idc_automation_log', array_slice($log, -200), false);
}

/** Mémorise l'exécution d'une tâche (pour l'écran État → Automatisations). */
function idc_automation_touch(string $task, string $result, int $traites): void
{
    $runs = (array) get_option('idc_automation_runs', []);
    $runs[$task] = ['date' => current_time('mysql'), 'result' => $result, 'traites' => $traites];
    update_option('idc_automation_runs', $runs, false);
}

/* ---------------------------------------------------------------------- */
/*  Cron principal                                                         */
/* ---------------------------------------------------------------------- */

add_action('init', static function (): void {
    if (!wp_next_scheduled('idc_automations_cron')) {
        wp_schedule_event(time() + 120, 'hourly', 'idc_automations_cron');
    }
});

add_action('idc_automations_cron', 'idc_automations_run_all');

/** Exécute toutes les tâches. Retourne [tâche => nb d'objets traités]. */
function idc_automations_run_all(): array
{
    // LOT5 : une seule exécution à la fois (cron WordPress + « Exécuter maintenant »
    // simultanés envoyaient des rappels en double). Verrou non bloquant : la
    // deuxième exécution est simplement ignorée et journalisée.
    if (function_exists('idc_lock') && !idc_lock('automations', 0)) {
        idc_automation_log('automatisations', '—', 'ignoré', 'exécution déjà en cours');
        return [];
    }
    $resultats = [];
    foreach (idc_automation_tasks() as $task => $cb) {
        $t0 = microtime(true);
        try {
            $n = (int) call_user_func($cb);
            $resultats[$task] = $n;
            idc_automation_touch($task, 'ok', $n);
        } catch (Throwable $e) {
            $resultats[$task] = -1;
            idc_automation_touch($task, 'erreur', 0);
            idc_automation_log($task, '—', 'erreur', $e->getMessage(), microtime(true) - $t0);
        }
    }
    update_option('idc_automation_last_run', current_time('mysql'), false);
    if (function_exists('idc_unlock')) {
        idc_unlock('automations');
    }
    return $resultats;
}

/** Registre des tâches (nom → callback). Exécutables une à une depuis l'admin. */
function idc_automation_tasks(): array
{
    return [
        'rappels_rdv'       => 'idc_task_rappels_rdv',
        'demandes_avis'     => 'idc_task_demandes_avis',
        'relances_devis'    => 'idc_task_relances_devis',
        'grace_paiements'   => 'idc_task_grace_paiements',
        'demandes_bloquees' => 'idc_task_demandes_bloquees',
        'rappels_profil'    => 'idc_task_rappels_profil',
    ];
}

/* ---------------------------------------------------------------------- */
/*  Tâche : rappels avant rendez-vous                                      */
/* ---------------------------------------------------------------------- */

function idc_task_rappels_rdv(): int
{
    $heures = max(1, idc_automation_get('rappel_rdv_heures'));
    $now    = current_time('timestamp');
    $rdvs   = get_posts([
        'post_type' => 'rdv', 'post_status' => 'publish', 'posts_per_page' => 50,
        'meta_query' => [
            ['key' => '_idc_statut', 'value' => 'confirme'],
            ['key' => '_idc_rappel_envoye', 'compare' => 'NOT EXISTS'],
        ],
    ]);
    $n = 0;
    foreach ($rdvs as $rdv) {
        $date = strtotime((string) get_post_meta($rdv->ID, '_idc_date_rdv', true));
        if (!$date || $date < $now || $date > $now + $heures * HOUR_IN_SECONDS) {
            continue; // passé, ou trop loin dans le futur
        }
        $fiche_id  = (int) get_post_meta($rdv->ID, '_idc_artisan_post_id', true);
        $client_id = (int) get_post_meta($rdv->ID, '_idc_client_user_id', true);
        $quand     = date_i18n('l j F \à H\hi', $date);
        $vars      = ['{date}' => $quand, '{entreprise}' => $fiche_id ? get_the_title($fiche_id) : '', '{adresse}' => (string) get_post_meta($rdv->ID, '_idc_adresse', true)];

        if ($client_id && ($client = get_userdata($client_id))) {
            idc_send_mail('rdv_rappel_client', $client->user_email, $vars, ['type' => 'post', 'id' => $rdv->ID]);
            if (function_exists('idc_notify')) {
                idc_notify($client_id, 'rdv_rappel', 'Rappel de rendez-vous', 'Votre rendez-vous a lieu ' . $quand . '.');
            }
        }
        $artisan_uid = $fiche_id ? (int) get_post_meta($fiche_id, '_idc_user_id', true) : 0;
        if ($artisan_uid && ($artisan = get_userdata($artisan_uid))) {
            idc_send_mail('rdv_rappel_artisan', $artisan->user_email, $vars, ['type' => 'post', 'id' => $rdv->ID]);
            if (function_exists('idc_notify')) {
                idc_notify($artisan_uid, 'rdv_rappel', 'Rappel de rendez-vous', 'Rendez-vous ' . $quand . '.');
            }
        }
        update_post_meta($rdv->ID, '_idc_rappel_envoye', current_time('mysql'));
        idc_automation_log('rappels_rdv', 'RDV #' . $rdv->ID, 'ok', 'rappel ' . $heures . ' h avant (' . $quand . ')');
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------------- */
/*  Tâche : demande d'avis après intervention terminée                     */
/* ---------------------------------------------------------------------- */

function idc_task_demandes_avis(): int
{
    $delai = max(0, idc_automation_get('avis_delai_jours'));
    $seuil = current_time('timestamp') - $delai * DAY_IN_SECONDS;
    $n = 0;

    // Rendez-vous terminés (source la plus fiable d'une intervention réelle).
    $rdvs = get_posts([
        'post_type' => 'rdv', 'post_status' => 'publish', 'posts_per_page' => 50,
        'meta_query' => [
            ['key' => '_idc_statut', 'value' => 'termine'],
            ['key' => '_idc_avis_demande', 'compare' => 'NOT EXISTS'],
        ],
    ]);
    foreach ($rdvs as $rdv) {
        if (strtotime($rdv->post_modified) > $seuil) {
            continue; // attendre le délai configuré
        }
        $fiche_id  = (int) get_post_meta($rdv->ID, '_idc_artisan_post_id', true);
        $client_id = (int) get_post_meta($rdv->ID, '_idc_client_user_id', true);
        if (!$fiche_id || !$client_id) {
            update_post_meta($rdv->ID, '_idc_avis_demande', 'impossible');
            continue;
        }
        // Jamais deux sollicitations pour le même couple client/artisan.
        if (function_exists('idc_client_has_review') && idc_client_has_review($client_id, $fiche_id)) {
            update_post_meta($rdv->ID, '_idc_avis_demande', 'deja_avis');
            continue;
        }
        $deja = get_user_meta($client_id, '_idc_avis_sollicite_' . $fiche_id, true);
        if ($deja) {
            update_post_meta($rdv->ID, '_idc_avis_demande', 'deja_sollicite');
            continue;
        }
        $client = get_userdata($client_id);
        if ($client) {
            idc_send_mail('avis_demande_client', $client->user_email, [
                '{entreprise}' => get_the_title($fiche_id),
                '{lien_avis}'  => home_url('/dashboard/client/avis/'),
            ], ['type' => 'post', 'id' => $rdv->ID]);
            update_user_meta($client_id, '_idc_avis_sollicite_' . $fiche_id, current_time('mysql'));
            update_post_meta($rdv->ID, '_idc_avis_demande', current_time('mysql'));
            idc_automation_log('demandes_avis', 'RDV #' . $rdv->ID, 'ok', 'avis sollicité auprès du client #' . $client_id);
            $n++;
        }
    }
    return $n;
}

/* ---------------------------------------------------------------------- */
/*  Tâche : relances des demandes sans réponse                             */
/* ---------------------------------------------------------------------- */

function idc_task_relances_devis(): int
{
    $jours = max(1, idc_automation_get('relance_devis_jours'));
    $max   = max(0, idc_automation_get('relance_devis_max'));
    $seuil = current_time('timestamp') - $jours * DAY_IN_SECONDS;
    $n = 0;

    $demandes = get_posts([
        'post_type' => 'demande_devis', 'post_status' => 'publish', 'posts_per_page' => 50,
        'meta_query' => [['key' => '_idc_status', 'value' => 'sent']],
    ]);
    foreach ($demandes as $demande) {
        $relances = (int) get_post_meta($demande->ID, '_idc_relances', true);
        if ($relances >= $max) {
            continue;
        }
        $derniere = get_post_meta($demande->ID, '_idc_relance_at', true) ?: $demande->post_date;
        if (strtotime($derniere) > $seuil) {
            continue;
        }
        $notifies = array_filter(array_map('intval', (array) get_post_meta($demande->ID, '_idc_artisans_notifies', true)));
        if (!$notifies) {
            continue;
        }
        $reference = (string) get_post_meta($demande->ID, '_idc_reference', true);
        $vars = [
            '{reference}' => $reference,
            '{metier}'    => implode(', ', wp_list_pluck((array) get_the_terms($demande->ID, 'metier') ?: [], 'name')),
            '{ville}'     => (string) get_post_meta($demande->ID, '_idc_ville', true),
        ];
        foreach ($notifies as $fiche_id) {
            $uid = (int) get_post_meta($fiche_id, '_idc_user_id', true);
            if ($uid && ($u = get_userdata($uid))) {
                idc_send_mail('devis_relance_artisan', $u->user_email, $vars, ['type' => 'post', 'id' => $demande->ID]);
            }
        }
        update_post_meta($demande->ID, '_idc_relances', $relances + 1);
        update_post_meta($demande->ID, '_idc_relance_at', current_time('mysql'));
        idc_automation_log('relances_devis', $reference ?: ('demande #' . $demande->ID), 'ok',
            'relance ' . ($relances + 1) . '/' . $max . ' → ' . count($notifies) . ' artisan(s)');
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------------- */
/*  Tâche : délai de grâce après échec de paiement (7 jours)               */
/* ---------------------------------------------------------------------- */

function idc_task_grace_paiements(): int
{
    $grace = max(0, idc_automation_get('grace_jours'));
    $seuil = current_time('timestamp') - $grace * DAY_IN_SECONDS;
    $n = 0;

    $users = get_users(['meta_key' => '_idc_stripe_status', 'meta_value' => 'past_due', 'fields' => 'ID']);
    foreach ($users as $uid) {
        $depuis = get_user_meta($uid, '_idc_stripe_past_due_since', true);
        if (!$depuis || strtotime($depuis) > $seuil) {
            continue; // encore dans le délai de grâce
        }
        // Stripe reste la source de vérité : re-vérifier avant de retirer les avantages.
        if (function_exists('idc_stripe_sync_user')) {
            $etat = idc_stripe_sync_user((int) $uid);
            if (get_user_meta($uid, '_idc_stripe_status', true) !== 'past_due') {
                idc_automation_log('grace_paiements', 'user #' . $uid, 'ignoré', 'régularisé côté Stripe (' . $etat . ')');
                delete_user_meta($uid, '_idc_stripe_past_due_since');
                continue;
            }
        }
        $ancien = (string) get_user_meta($uid, '_idc_plan', true);
        if (function_exists('idc_stripe_set_plan')) {
            idc_stripe_set_plan((int) $uid, 'gratuit', []);
        }
        update_user_meta($uid, '_idc_stripe_status', 'suspended');
        delete_user_meta($uid, '_idc_stripe_past_due_since');
        if ($u = get_userdata($uid)) {
            idc_send_mail('abonnement_suspendu', $u->user_email, ['{plan}' => ucfirst($ancien ?: 'payante')], ['type' => 'user', 'id' => (int) $uid]);
        }
        idc_automation_log('grace_paiements', 'user #' . $uid, 'ok', 'fin du délai de grâce (' . $grace . ' j) → plan gratuit');
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------------- */
/*  Tâche : demandes bloquées (alerte, jamais de silence)                  */
/* ---------------------------------------------------------------------- */

function idc_task_demandes_bloquees(): int
{
    $jours = max(1, idc_automation_get('demande_bloquee_jours'));
    $seuil = current_time('timestamp') - $jours * DAY_IN_SECONDS;
    $n = 0;

    $demandes = get_posts([
        'post_type' => 'demande_devis', 'post_status' => 'publish', 'posts_per_page' => 50,
        'meta_query' => [
            ['key' => '_idc_status', 'value' => 'pending'],
            ['key' => '_idc_alerte_bloquee', 'compare' => 'NOT EXISTS'],
        ],
    ]);
    foreach ($demandes as $demande) {
        if (strtotime($demande->post_date) > $seuil) {
            continue;
        }
        $reference = (string) get_post_meta($demande->ID, '_idc_reference', true);
        idc_send_mail('demande_sans_artisan_admin', get_option('admin_email'), [
            '{reference}'  => $reference,
            '{ville}'      => (string) get_post_meta($demande->ID, '_idc_ville', true),
            '{lien_admin}' => home_url('/infodevis-admin/#/demandes/' . $demande->ID),
        ], ['type' => 'post', 'id' => $demande->ID]);
        update_post_meta($demande->ID, '_idc_alerte_bloquee', current_time('mysql'));
        idc_automation_log('demandes_bloquees', $reference ?: ('demande #' . $demande->ID), 'ok',
            'en attente depuis plus de ' . $jours . ' j — administrateur alerté');
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------------- */
/*  Score de complétude d'une fiche artisan + rappels                      */
/* ---------------------------------------------------------------------- */

/**
 * Score de complétude d'une fiche artisan (0-100) et liste des manquants.
 * Utilisé par l'InfoDevis Admin (fiche artisan) et par le rappel automatique.
 *
 * @return array{score:int, manquants:string[]}
 */
function idc_profile_completeness(int $fiche_id): array
{
    $fiche = get_post($fiche_id);
    if (!$fiche || $fiche->post_type !== 'artisan') {
        return ['score' => 0, 'manquants' => []];
    }
    $realisations = get_posts([
        'post_type' => 'realisation', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids',
        'meta_key' => '_idc_artisan_post_id', 'meta_value' => (string) $fiche_id,
    ]);
    $criteres = [
        // libellé → [points, rempli ?]
        'description (100 caractères min.)' => [20, mb_strlen(wp_strip_all_tags($fiche->post_content)) >= 100],
        'photo ou logo'                     => [15, has_post_thumbnail($fiche_id)],
        'SIRET vérifié'                     => [15, get_post_meta($fiche_id, '_idc_siret_verified', true) === '1'],
        'métiers'                           => [10, !is_wp_error($t = wp_get_object_terms($fiche_id, 'metier', ['fields' => 'ids'])) && $t],
        'ville et code postal'              => [10, get_post_meta($fiche_id, '_idc_ville', true) && get_post_meta($fiche_id, '_idc_code_postal', true)],
        'téléphone'                         => [10, (bool) get_post_meta($fiche_id, '_idc_phone', true)],
        'disponibilités (prise de RDV)'     => [10, (bool) get_post_meta($fiche_id, '_idc_availability', true)],
        'au moins une réalisation'          => [10, (bool) $realisations],
    ];
    $score = 0;
    $manquants = [];
    foreach ($criteres as $label => [$points, $ok]) {
        if ($ok) {
            $score += $points;
        } else {
            $manquants[] = $label;
        }
    }
    return ['score' => $score, 'manquants' => $manquants];
}

/** Rappel « profil incomplet » : score < seuil, au plus 1 email par période. */
function idc_task_rappels_profil(): int
{
    $seuil   = max(0, idc_automation_get('profil_seuil_score'));
    $periode = max(7, idc_automation_get('profil_rappel_jours'));
    $limite  = current_time('timestamp') - $periode * DAY_IN_SECONDS;
    $n = 0;

    $fiches = get_posts(['post_type' => 'artisan', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids']);
    foreach ($fiches as $fiche_id) {
        $dernier = get_post_meta($fiche_id, '_idc_profil_rappel_at', true);
        if ($dernier && strtotime($dernier) > $limite) {
            continue;
        }
        $bilan = idc_profile_completeness((int) $fiche_id);
        update_post_meta($fiche_id, '_idc_profil_score', (string) $bilan['score']);
        if ($bilan['score'] >= $seuil) {
            continue;
        }
        $uid = (int) get_post_meta($fiche_id, '_idc_user_id', true);
        if (!$uid || !($u = get_userdata($uid))) {
            continue;
        }
        idc_send_mail('profil_incomplet_artisan', $u->user_email, [
            '{entreprise}' => get_the_title($fiche_id),
            '{score}'      => (string) $bilan['score'],
            '{manquants}'  => '- ' . implode("\n- ", $bilan['manquants']),
        ], ['type' => 'post', 'id' => (int) $fiche_id]);
        update_post_meta($fiche_id, '_idc_profil_rappel_at', current_time('mysql'));
        idc_automation_log('rappels_profil', get_the_title($fiche_id), 'ok',
            'score ' . $bilan['score'] . '/100 — rappel envoyé (max 1 tous les ' . $periode . ' j)');
        $n++;
    }
    return $n;
}
