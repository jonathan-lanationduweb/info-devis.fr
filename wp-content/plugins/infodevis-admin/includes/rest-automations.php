<?php
/**
 * InfoDevis Admin — écran « Automatisations ».
 *
 * GET  /automations          : réglages, état des tâches, crons WP, journal
 * POST /automations/settings : enregistre les délais/règles configurables
 * POST /automations/run      : exécute une tâche immédiatement ({task})
 *
 * Le journal ne contient ni secret ni donnée personnelle : identifiants
 * d'objets et libellés courts uniquement.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Libellés des tâches du cron d'automatisation. */
function ida_automation_task_labels(): array
{
    return [
        'rappels_rdv'       => ['Rappels de rendez-vous', 'Email + notification au client et à l\'artisan avant chaque RDV confirmé'],
        'demandes_avis'     => ['Demandes d\'avis', 'Sollicite l\'avis du client après une intervention terminée (une seule fois)'],
        'relances_devis'    => ['Relances des artisans', 'Relance les artisans notifiés quand une demande reste sans réponse'],
        'grace_paiements'   => ['Fin de délai de grâce', 'Repasse en gratuit les abonnements impayés après le délai de grâce'],
        'demandes_bloquees' => ['Demandes bloquées', 'Alerte l\'administrateur si une demande reste en attente trop longtemps'],
        'rappels_profil'    => ['Rappels profil incomplet', 'Encourage les artisans à compléter leur fiche (score de complétude)'],
    ];
}

/** Actions immédiates supplémentaires (hors cron d'automatisation). */
function ida_automation_extra_actions(): array
{
    return [
        'stripe_sync'  => ['Synchroniser avec Stripe', 'Aligne les plans WordPress sur les abonnements Stripe'],
        'email_retry'  => ['Rejouer les emails échoués', 'Retente immédiatement les emails en échec éligibles'],
        'purge_logs'   => ['Purger les anciens journaux', 'Applique la rétention des logs emails maintenant'],
        'run_all'      => ['Tout exécuter', 'Lance toutes les tâches d\'automatisation maintenant'],
    ];
}

/** GET /automations */
function ida_rest_automations(): array
{
    $runs   = (array) get_option('idc_automation_runs', []);
    $labels = ida_automation_task_labels();

    $tasks = [];
    foreach (array_keys(function_exists('idc_automation_tasks') ? idc_automation_tasks() : []) as $key) {
        [$label, $desc] = $labels[$key] ?? [$key, ''];
        $run = $runs[$key] ?? null;
        $tasks[] = [
            'key'      => $key,
            'label'    => $label,
            'desc'     => $desc,
            'last_run' => $run['date'] ?? null,
            'result'   => $run['result'] ?? null,
            'traites'  => $run['traites'] ?? null,
        ];
    }

    // Inventaire des crons WordPress du projet (LOT 14).
    $crons = [];
    foreach ([
        'idc_automations_cron'  => 'Automatisations InfoDevis (toutes les tâches ci-dessus)',
        'idc_stripe_sync_cron'  => 'Synchronisation Stripe (abonnements)',
        'ida_email_retry_cron'  => 'Nouvelle tentative des emails échoués',
        'idv_email_logs_purge'  => 'Purge des journaux d\'emails (rétention)',
    ] as $hook => $desc) {
        $next = wp_next_scheduled($hook);
        $schedule = wp_get_schedule($hook);
        $crons[] = [
            'hook'     => $hook,
            'desc'     => $desc,
            'schedule' => ['hourly' => 'Toutes les heures', 'daily' => 'Quotidien', 'ida_quarter_hour' => 'Toutes les 15 min'][$schedule] ?? ($schedule ?: '—'),
            'next'     => $next ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $next), 'Y-m-d H:i') : null,
            'ok'       => (bool) $next,
        ];
    }

    return [
        'settings'  => function_exists('idc_automation_settings') ? idc_automation_settings() : [],
        'tasks'     => $tasks,
        'actions'   => array_map(
            static fn($key, $v) => ['key' => $key, 'label' => $v[0], 'desc' => $v[1]],
            array_keys(ida_automation_extra_actions()),
            ida_automation_extra_actions()
        ),
        'crons'     => $crons,
        'last_run'  => get_option('idc_automation_last_run') ?: null,
        'log'       => array_reverse(array_slice((array) get_option('idc_automation_log', []), -50)),
        'cron_note' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON
            ? 'WP-Cron est désactivé : vérifier que le cron système appelle bien wp-cron.php.'
            : 'WP-Cron actif : les tâches se déclenchent lors des visites du site. En production, prévoir un cron système (fiabilité).',
    ];
}

/** POST /automations/settings */
function ida_rest_automations_settings(WP_REST_Request $req)
{
    if (!function_exists('idc_automation_defaults')) {
        return ida_error('Module d\'automatisation indisponible.', 500);
    }
    $defaults = idc_automation_defaults();
    $clean    = [];
    foreach ($defaults as $key => $default) {
        $value = $req->get_param($key);
        if ($value === null) {
            continue;
        }
        $clean[$key] = max(0, min(365 * 24, (int) $value)); // borne large, unité selon le champ
    }
    // Bornes spécifiques raisonnables.
    if (isset($clean['matching_max'])) {
        $clean['matching_max'] = max(1, min(50, $clean['matching_max']));
    }
    if (isset($clean['profil_seuil_score'])) {
        $clean['profil_seuil_score'] = min(100, $clean['profil_seuil_score']);
    }
    foreach (['artisan_auto_publish', 'avis_auto_publish'] as $flag) {
        if (isset($clean[$flag])) {
            $clean[$flag] = $clean[$flag] ? 1 : 0;
        }
    }
    update_option('idc_automation_settings', array_merge(
        (array) get_option('idc_automation_settings', []),
        $clean
    ), false);

    return ['ok' => true, 'settings' => idc_automation_settings()];
}

/** POST /automations/run — {task: string} */
function ida_rest_automations_run(WP_REST_Request $req)
{
    $task = sanitize_key((string) $req->get_param('task'));
    $t0   = microtime(true);

    // Tâches du cron d'automatisation.
    $tasks = function_exists('idc_automation_tasks') ? idc_automation_tasks() : [];
    if (isset($tasks[$task])) {
        try {
            $n = (int) call_user_func($tasks[$task]);
            idc_automation_touch($task, 'ok', $n);
            return ['ok' => true, 'task' => $task, 'traites' => $n, 'duree' => round(microtime(true) - $t0, 2)];
        } catch (Throwable $e) {
            idc_automation_touch($task, 'erreur', 0);
            idc_automation_log($task, '—', 'erreur', $e->getMessage());
            return ida_error('Erreur pendant l\'exécution : ' . $e->getMessage(), 500);
        }
    }

    switch ($task) {
        case 'run_all':
            $res = function_exists('idc_automations_run_all') ? idc_automations_run_all() : [];
            return ['ok' => true, 'task' => $task, 'details' => $res, 'duree' => round(microtime(true) - $t0, 2)];

        case 'stripe_sync':
            if (!function_exists('idc_stripe_sync_all')) {
                return ida_error('Stripe indisponible.', 500);
            }
            $res = idc_stripe_sync_all();
            return ['ok' => true, 'task' => $task, 'traites' => count($res), 'duree' => round(microtime(true) - $t0, 2)];

        case 'email_retry':
            if (!function_exists('ida_email_retry_run')) {
                return ida_error('Module emails indisponible.', 500);
            }
            $n = ida_email_retry_run();
            return ['ok' => true, 'task' => $task, 'traites' => $n, 'duree' => round(microtime(true) - $t0, 2)];

        case 'purge_logs':
            do_action('idv_email_logs_purge');
            return ['ok' => true, 'task' => $task, 'duree' => round(microtime(true) - $t0, 2)];
    }

    return ida_error('Tâche inconnue : ' . $task);
}
