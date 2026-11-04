<?php
/**
 * Bootstrap de l'app, tableau de bord et recherche globale.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** GET /bootstrap — infos transverses (badges sidebar, référentiels). */
function ida_rest_bootstrap(): array
{
    return [
        'badges' => ida_pending_badges(),
        'caps'   => ida_user_caps(),
        'enums'  => ida_enums(),
        'metiers' => array_map(static fn($t) => [
            'id' => $t->term_id, 'name' => ida_text($t->name), 'slug' => $t->slug,
        ], get_terms(['taxonomy' => 'metier', 'hide_empty' => false]) ?: []),
    ];
}

/** Compteurs « à traiter » (badges de la sidebar). */
function ida_pending_badges(): array
{
    global $wpdb;
    $pending_meta = static function (string $post_type) use ($wpdb): int {
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_idc_status'
             WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_value = 'pending'",
            $post_type
        ));
    };
    return [
        'demandes' => $pending_meta('demande_devis'),
        'avis'     => $pending_meta('avis'),
        'artisans' => ida_count('artisan', 'pending'),
    ];
}

/** GET /dashboard */
function ida_rest_dashboard(): array
{
    global $wpdb;
    $user = wp_get_current_user();

    /* KPI */
    $today_demandes = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'demande_devis'
         AND post_status = 'publish' AND DATE(post_date) = %s",
        current_time('Y-m-d')
    ));
    $upcoming_rdv = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_idc_date_rdv'
         WHERE p.post_type = 'rdv' AND p.post_status = 'publish' AND m.meta_value >= %s",
        current_time('Y-m-d')
    ));

    $badges = ida_pending_badges();

    $stats = [
        ['key' => 'demandes', 'label' => 'Demandes de devis', 'value' => ida_count('demande_devis'), 'sub' => $today_demandes . " aujourd'hui", 'icon' => 'file-text', 'link' => '#/demandes'],
        ['key' => 'artisans', 'label' => 'Artisans', 'value' => ida_count('artisan') + ida_count('artisan', 'pending'), 'sub' => $badges['artisans'] . ' à valider', 'icon' => 'hard-hat', 'link' => '#/artisans'],
        ['key' => 'articles', 'label' => 'Articles', 'value' => ida_count('post'), 'sub' => ida_count('post', 'draft') . ' brouillons', 'icon' => 'newspaper', 'link' => '#/articles'],
        ['key' => 'guides', 'label' => 'Guides', 'value' => ida_count('guide'), 'sub' => 'publiés', 'icon' => 'book-open', 'link' => '#/guides'],
        ['key' => 'avis', 'label' => 'Avis', 'value' => ida_count('avis'), 'sub' => $badges['avis'] . ' à modérer', 'icon' => 'star', 'link' => '#/avis'],
        ['key' => 'rdv', 'label' => 'Rendez-vous', 'value' => $upcoming_rdv, 'sub' => 'à venir', 'icon' => 'calendar', 'link' => '#/rdv'],
    ];

    /* Graphique : demandes par mois (6 derniers mois) */
    $chart = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = new DateTimeImmutable(current_time('Y-m-01'));
        $month = $month->modify("-{$i} months");
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'demande_devis'
             AND post_status IN ('publish','draft') AND post_date >= %s AND post_date < %s",
            $month->format('Y-m-01 00:00:00'),
            $month->modify('+1 month')->format('Y-m-01 00:00:00')
        ));
        $chart[] = ['label' => date_i18n('M', $month->getTimestamp()), 'value' => $count];
    }

    /* Activité récente : derniers contenus tous types confondus */
    $recent = get_posts([
        'post_type'      => ['demande_devis', 'artisan', 'avis', 'post', 'guide', 'rdv', 'realisation'],
        'post_status'    => ['publish', 'pending', 'draft'],
        'posts_per_page' => 8,
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ]);
    $type_labels = [
        'demande_devis' => ['Demande', 'file-text', '#/demandes'],
        'artisan'       => ['Artisan', 'hard-hat', '#/artisans'],
        'avis'          => ['Avis', 'star', '#/avis'],
        'post'          => ['Article', 'newspaper', '#/articles'],
        'guide'         => ['Guide', 'book-open', '#/guides'],
        'rdv'           => ['RDV', 'calendar', '#/rdv'],
        'realisation'   => ['Réalisation', 'image', '#/realisations'],
    ];
    $activity = array_map(static function ($p) use ($type_labels) {
        [$label, $icon, $link] = $type_labels[$p->post_type];
        return [
            'type'  => $label,
            'icon'  => $icon,
            'title' => $p->post_title !== '' ? ida_text($p->post_title) : '(sans titre)',
            'ago'   => ida_ago($p->post_modified),
            'link'  => $link . '/' . $p->ID,
            'status' => ida_post_status_label($p->post_status),
        ];
    }, $recent);

    /* Santé système — LOT4 : états RÉELS des services (derniers appels Stripe/SIRET/SMTP,
       cron, base) et non plus de simples indicateurs de configuration. */
    $required  = ['accueil', 'trouver-un-artisan', 'devis', 'espace-membre', 'inscription', 'tarifs-pro', 'contact', 'mentions-legales', 'confidentialite', 'cgv'];
    $missing   = array_filter($required, static fn($slug) => !get_page_by_path($slug));
    $health = [];
    foreach (function_exists('idc_services_overview') ? idc_services_overview() : [] as $svc) {
        $health[] = [
            'key'    => $svc['key'],
            'label'  => $svc['label'],
            'ok'     => in_array($svc['state'], ['ok'], true),
            'state'  => $svc['state'],            // ok | attention | erreur | inconnu | off
            'detail' => $svc['detail'],
            'help'   => $svc['help'],
        ];
    }
    $health[] = ['key' => 'pages', 'label' => 'Pages obligatoires', 'ok' => empty($missing), 'state' => empty($missing) ? 'ok' : 'erreur', 'detail' => $missing ? 'manquantes : ' . implode(', ', $missing) : 'toutes présentes', 'help' => 'Recréer la page manquante avec le bon slug.'];
    $health[] = ['key' => 'permalinks', 'label' => 'Permaliens', 'ok' => (bool) get_option('permalink_structure'), 'state' => get_option('permalink_structure') ? 'ok' : 'erreur', 'detail' => (string) (get_option('permalink_structure') ?: 'par défaut'), 'help' => 'Réglages → Permaliens → Enregistrer.'];
    // LOT5 : cohérence des données métier (résumé en cache 10 min ; détail et réparation : API /integrity, administrateurs).
    if (function_exists('idc_integrity_summary')) {
        $s = idc_integrity_summary();
        $n = (int) ($s['anomalies'] ?? 0);
        $health[] = ['key' => 'data', 'label' => 'Cohérence des données', 'ok' => $n === 0, 'state' => $n === 0 ? 'ok' : 'attention',
            'detail' => ($n === 0 ? 'aucune anomalie' : $n . ' anomalie(s) : ' . implode(', ', (array) ($s['codes'] ?? []))) . ' · contrôle du ' . (string) ($s['date'] ?? ''),
            'help' => 'Contrôle automatique des liens entre comptes, fiches, demandes, RDV, avis et abonnements. Les réparations sûres sont proposées aux administrateurs (API /integrity/repair) ; le reste se traite à la main.'];
    }

    return [
        'greeting' => [
            'name' => get_user_meta($user->ID, 'first_name', true) ?: $user->display_name,
            'date' => date_i18n('l j F Y'),
        ],
        'stats'    => $stats,
        'chart'    => ['title' => 'Demandes de devis — 6 derniers mois', 'data' => $chart],
        'todo'     => ida_dashboard_exceptions($badges),
        'activity' => $activity,
        'health'   => $health,
    ];
}

/**
 * Bloc « À traiter » : uniquement les EXCEPTIONS que le système ne peut pas
 * résoudre seul. Le fonctionnement normal (activation d'abonnement, relances,
 * rappels, publication d'artisans vérifiés et d'avis contrôlés) est automatisé
 * et n'apparaît pas ici.
 */
function ida_dashboard_exceptions(array $badges): array
{
    global $wpdb;

    // Demandes qu'aucun artisan ne peut prendre (métier/zone non couvert).
    $no_match = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_idc_no_match' AND m.meta_value = '1'
         JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_idc_status' AND s.meta_value = 'pending'
         WHERE p.post_type = 'demande_devis' AND p.post_status = 'publish'"
    );

    // Emails définitivement en échec (retentés sans succès, non résolus).
    $emails_ko = 0;
    if (function_exists('ida_email_logs_table')) {
        $max = function_exists('idc_automation_get') ? max(0, idc_automation_get('email_retry_max')) : 3;
        $emails_ko = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ida_email_logs_table() .
            " WHERE status = 'failed' AND resolved_at IS NULL AND attempts > %d",
            $max
        ));
    }

    // Événements Stripe en erreur sur les dernières 24 h (webhook, sync…).
    $stripe_ko = 0;
    $seuil = strtotime('-24 hours', current_time('timestamp'));
    foreach ((array) get_option('idc_stripe_event_log', []) as $ev) {
        if (($ev['result'] ?? '') === 'erreur' && strtotime($ev['date'] ?? '') >= $seuil) {
            $stripe_ko++;
        }
    }

    // Avis signalés (litige : toujours un humain).
    $reported = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_idc_status' AND m.meta_value = 'reported'
         WHERE p.post_type = 'avis' AND p.post_status = 'publish'"
    );

    // Tâches d'automatisation dont la dernière exécution a échoué.
    $tasks_ko = 0;
    foreach ((array) get_option('idc_automation_runs', []) as $run) {
        if (($run['result'] ?? '') === 'erreur') {
            $tasks_ko++;
        }
    }

    return [
        ['label' => 'demandes sans artisan disponible', 'count' => $no_match, 'link' => '#/demandes?statut=pending', 'icon' => 'alert-triangle'],
        ['label' => 'artisans à vérifier (SIRET non concluant)', 'count' => $badges['artisans'], 'link' => '#/artisans/verifications', 'icon' => 'shield-check'],
        ['label' => 'avis en modération manuelle', 'count' => $badges['avis'], 'link' => '#/avis?statut=pending', 'icon' => 'star'],
        ['label' => 'avis signalés', 'count' => $reported, 'link' => '#/avis?statut=reported', 'icon' => 'flag'],
        ['label' => 'emails définitivement en échec', 'count' => $emails_ko, 'link' => '#/emails', 'icon' => 'mail'],
        ['label' => 'erreurs Stripe (24 h)', 'count' => $stripe_ko, 'link' => '#/paiements', 'icon' => 'credit-card'],
        ['label' => 'automatisations en erreur', 'count' => $tasks_ko, 'link' => '#/automatisations', 'icon' => 'zap'],
    ];
}

/** GET /search?q= — recherche globale (Ctrl+K). */
function ida_rest_search(WP_REST_Request $req): array
{
    $q = trim((string) $req->get_param('q'));
    if (mb_strlen($q) < 2) {
        return ['groups' => []];
    }

    $groups = [];
    $configs = [
        ['label' => 'Pages',        'type' => 'page',        'route' => 'pages'],
        ['label' => 'Articles',     'type' => 'post',        'route' => 'articles'],
        ['label' => 'Guides',       'type' => 'guide',       'route' => 'guides'],
        ['label' => 'Artisans',     'type' => 'artisan',     'route' => 'artisans'],
        ['label' => 'Demandes',     'type' => 'demande_devis', 'route' => 'demandes'],
        ['label' => 'Rendez-vous',  'type' => 'rdv',         'route' => 'rdv'],
        ['label' => 'Avis',         'type' => 'avis',        'route' => 'avis'],
        ['label' => 'Réalisations', 'type' => 'realisation', 'route' => 'realisations'],
    ];

    foreach ($configs as $cfg) {
        $posts = get_posts([
            'post_type'      => $cfg['type'],
            'post_status'    => ['publish', 'draft', 'pending'],
            's'              => $q,
            'posts_per_page' => 5,
        ]);
        // Demandes : chercher aussi par référence / email.
        if ($cfg['type'] === 'demande_devis') {
            $by_meta = get_posts([
                'post_type' => 'demande_devis', 'post_status' => 'any', 'posts_per_page' => 5,
                'meta_query' => [
                    'relation' => 'OR',
                    ['key' => '_idc_reference', 'value' => $q, 'compare' => 'LIKE'],
                    ['key' => '_idc_contact_email', 'value' => $q, 'compare' => 'LIKE'],
                    ['key' => '_idc_contact_name', 'value' => $q, 'compare' => 'LIKE'],
                ],
            ]);
            $seen = wp_list_pluck($posts, 'ID');
            foreach ($by_meta as $p) {
                if (!in_array($p->ID, $seen, true)) {
                    $posts[] = $p;
                }
            }
        }
        if (!$posts) {
            continue;
        }
        $groups[] = [
            'label' => $cfg['label'],
            'items' => array_map(static function ($p) use ($cfg) {
                $sub = '';
                if ($cfg['type'] === 'artisan') {
                    $sub = ida_meta($p->ID, 'ville');
                } elseif ($cfg['type'] === 'demande_devis') {
                    $sub = trim(ida_meta($p->ID, 'reference') . ' · ' . ida_meta($p->ID, 'ville'), ' ·');
                } elseif ($cfg['type'] === 'rdv') {
                    $sub = ida_meta($p->ID, 'date_rdv');
                }
                return [
                    'title' => $p->post_title !== '' ? ida_text($p->post_title) : '(sans titre)',
                    'sub'   => $sub,
                    'link'  => '#/' . $cfg['route'] . '/' . $p->ID,
                ];
            }, array_slice($posts, 0, 5)),
        ];
    }

    /* Utilisateurs (clients, artisans, équipe) */
    $users = (new WP_User_Query([
        'search'         => '*' . $q . '*',
        'search_columns' => ['user_login', 'user_email', 'display_name'],
        'number'         => 5,
    ]))->get_results();
    if ($users) {
        $groups[] = [
            'label' => 'Utilisateurs',
            'items' => array_map(static fn($u) => [
                'title' => $u->display_name,
                'sub'   => $u->user_email . ' · ' . implode(', ', $u->roles),
                'link'  => in_array('client', (array) $u->roles, true) ? '#/clients/' . $u->ID : '#/clients',
            ], $users),
        ];
    }

    return ['groups' => $groups];
}
