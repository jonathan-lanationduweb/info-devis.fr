<?php
/**
 * Info Devis Core — intégrité des données et fiabilité des écritures (LOT5, 04/11/2026).
 *
 *  1. Verrous courts (GET_LOCK MySQL) pour les écritures sensibles aux doubles
 *     soumissions et aux requêtes simultanées (RDV, avis, signature, automatisations).
 *  2. Références de demande uniques, compteur de vues atomique.
 *  3. Voie officielle unique des statuts de demande (transitions contrôlées).
 *  4. Nettoyage des références à la suppression d'un compte (plus d'orphelins).
 *  5. Contrôle de cohérence (idc_integrity_check) avec réparations sûres, exposé
 *     au back-office (État du système, API /integrity).
 *
 * Aucun mécanisme lourd : pas de table supplémentaire, pas de file d'attente.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ====================================================================== */
/*  1. Verrous courts                                                       */
/* ====================================================================== */

/**
 * Prend un verrou nommé côté MySQL (GET_LOCK) : atomique entre processus PHP,
 * libéré automatiquement si la connexion meurt. $timeout = 0 → non bloquant.
 */
function idc_lock(string $name, int $timeout = 5): bool
{
    global $wpdb;
    $key = 'idc_' . substr(md5(DB_NAME . '|' . $name), 0, 40);
    return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, max(0, $timeout))) === 1;
}

function idc_unlock(string $name): void
{
    global $wpdb;
    $key = 'idc_' . substr(md5(DB_NAME . '|' . $name), 0, 40);
    $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
}

/* ====================================================================== */
/*  2. Référence unique, compteur atomique                                  */
/* ====================================================================== */

/** Référence de demande DVaammjj-XXXX garantie unique (vérifiée en base). */
function idc_demande_new_reference(): string
{
    global $wpdb;
    for ($i = 0; $i < 20; $i++) {
        $ref = 'DV' . date_i18n('ymd') . '-' . strtoupper(wp_generate_password(4, false, false));
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_idc_reference' AND meta_value = %s",
            $ref
        ));
        if ($exists === 0) {
            return $ref;
        }
    }
    return 'DV' . date_i18n('ymd') . '-' . strtoupper(wp_generate_password(6, false, false));
}

/**
 * Incrémente un compteur de vues en UNE requête atomique (plus de lecture puis
 * écriture : deux visiteurs simultanés ne perdent plus une vue).
 */
function idc_increment_post_views(int $post_id, string $key = '_idc_vues'): int
{
    global $wpdb;
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
        $post_id, $key
    ));
    if (!$updated) {
        add_post_meta($post_id, $key, 1, true);
    }
    wp_cache_delete($post_id, 'post_meta');
    return (int) get_post_meta($post_id, $key, true);
}

/* ====================================================================== */
/*  3. Statuts de demande : voie officielle unique                         */
/* ====================================================================== */

/** Transitions autorisées depuis le parcours (client / artisan / automatisations). */
function idc_demande_transitions(): array
{
    return [
        'pending'     => ['sent', 'accepted', 'cancelled', 'refused'],
        'sent'        => ['accepted', 'cancelled', 'refused'],
        'accepted'    => ['in_progress', 'cancelled', 'refused'],
        'in_progress' => ['completed', 'cancelled'],
        'completed'   => [],
        'cancelled'   => [],
        'refused'     => [],
    ];
}

/**
 * Change le statut d'une demande de devis en respectant les règles métier.
 *  - Parcours (source front/cron) : transitions du tableau ci-dessus uniquement.
 *  - Back-office (source admin) : libre, SAUF deux invariants : une demande signée
 *    ne redescend jamais avant « in_progress », une demande terminée ne redevient
 *    pas « en attente / envoyée ».
 *  - Anti-double : aucun effet si le statut est déjà celui demandé.
 * Journalise chaque changement.
 *
 * @return true|WP_Error
 */
function idc_demande_set_status(int $demande_id, string $status, array $context = [])
{
    if (get_post_type($demande_id) !== 'demande_devis') {
        return new WP_Error('idc_not_demande', 'Demande introuvable.', ['status' => 404]);
    }
    $transitions = idc_demande_transitions();
    if (!isset($transitions[$status])) {
        return new WP_Error('idc_bad_status', 'Statut de demande invalide : ' . $status, ['status' => 400]);
    }
    $current = (string) get_post_meta($demande_id, '_idc_status', true) ?: 'pending';
    if ($current === $status) {
        return true;
    }
    $source = (string) ($context['source'] ?? 'admin');
    $signed = (string) get_post_meta($demande_id, '_idc_signed_at', true) !== '';
    if ($signed && in_array($status, ['pending', 'sent', 'accepted'], true)) {
        return new WP_Error('idc_bad_transition', 'Demande signée : elle ne peut pas revenir avant « en cours ».', ['status' => 409]);
    }
    if ($current === 'completed' && in_array($status, ['pending', 'sent'], true)) {
        return new WP_Error('idc_bad_transition', 'Demande terminée : elle ne peut pas redevenir en attente.', ['status' => 409]);
    }
    if ($source !== 'admin' && !in_array($status, $transitions[$current] ?? [], true)) {
        return new WP_Error('idc_bad_transition', 'Transition non autorisée : ' . $current . ' → ' . $status, ['status' => 409]);
    }
    update_post_meta($demande_id, '_idc_status', $status);
    if (function_exists('idc_automation_log')) {
        idc_automation_log('demande_statut', (string) get_post_meta($demande_id, '_idc_reference', true) ?: ('demande #' . $demande_id), 'ok',
            $current . ' → ' . $status . ' (source ' . $source . ')');
    }
    return true;
}

/* ====================================================================== */
/*  4. Suppression d'un compte : aucune référence orpheline                 */
/* ====================================================================== */

/**
 * Après wp_delete_user() (back-office WordPress, API, self-service) : les données
 * métier qui pointaient vers le compte sont nettoyées ou dissociées.
 *  - notifications : supprimées (aucune obligation de conservation) ;
 *  - fiche artisan : dissociée et dépubliée (une fiche sans compte ne doit plus
 *    recevoir de demandes) ; SIRET, raison sociale et avis reçus conservés ;
 *  - RDV et avis déposés : lien client retiré (historique conservé, dissocié) ;
 *  - messages : expéditeur anonymisé (0) ;
 *  - signatures : conservées telles quelles (preuve contractuelle horodatée).
 */
function idc_on_user_deleted(int $user_id): void
{
    global $wpdb;
    if ($user_id <= 0) {
        return;
    }
    $nt = $wpdb->prefix . 'idc_notifications';
    $n_notif = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$nt} WHERE user_id = %d", $user_id));

    $fiches = get_posts(['post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
        'meta_key' => '_idc_user_id', 'meta_value' => (string) $user_id]);
    foreach ($fiches as $fid) {
        delete_post_meta($fid, '_idc_user_id');
        update_post_meta($fid, '_idc_user_deleted_at', current_time('mysql'));
        if (get_post_status($fid) === 'publish') {
            wp_update_post(['ID' => (int) $fid, 'post_status' => 'draft']);
        }
    }
    $n_client = 0;
    foreach (['rdv', 'avis', 'demande_devis'] as $pt) {
        $ids = get_posts(['post_type' => $pt, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
            'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $user_id]);
        foreach ($ids as $pid) {
            delete_post_meta($pid, '_idc_client_user_id');
            $n_client++;
        }
    }
    $mt = $wpdb->prefix . 'idc_messages';
    $n_msg = (int) $wpdb->query($wpdb->prepare("UPDATE {$mt} SET sender_user_id = 0 WHERE sender_user_id = %d", $user_id));

    if (function_exists('idc_automation_log')) {
        idc_automation_log('compte_supprime', 'user #' . $user_id, 'ok',
            sprintf('%d notification(s) supprimée(s), %d fiche(s) dissociée(s), %d lien(s) client retiré(s), %d message(s) anonymisé(s)',
                $n_notif, count($fiches), $n_client, $n_msg));
    }
}
add_action('deleted_user', 'idc_on_user_deleted', 20);

/**
 * Suppression DÉFINITIVE d'un contenu (hors corbeille) : les lignes des tables maison
 * qui le référencent partent avec lui (messages et signatures d'une demande, messages
 * et documents d'une fiche). La corbeille (wp_trash_post) ne déclenche rien : tout reste
 * restaurable tant que le contenu n'est pas supprimé définitivement.
 */
function idc_on_post_deleted(int $post_id, ?WP_Post $post = null): void
{
    global $wpdb;
    $post = $post ?: get_post($post_id);
    if (!$post) {
        return;
    }
    $mt = $wpdb->prefix . 'idc_messages';
    if ($post->post_type === 'demande_devis') {
        $wpdb->delete($mt, ['demande_id' => $post_id], ['%d']);
        $wpdb->delete($wpdb->prefix . 'idc_signatures', ['demande_id' => $post_id], ['%d']);
    } elseif ($post->post_type === 'artisan') {
        $wpdb->delete($mt, ['fiche_id' => $post_id], ['%d']);
        $wpdb->delete($wpdb->prefix . 'idc_documents', ['fiche_id' => $post_id], ['%d']);
    }
}
add_action('deleted_post', 'idc_on_post_deleted', 10, 2);

/* ====================================================================== */
/*  5. Contrôle de cohérence                                                */
/* ====================================================================== */

/**
 * Vérifie la cohérence des données métier. Retourne une liste d'anomalies
 * [{code, label, count, items, repairable, repaired}]. Avec $repair = true,
 * applique uniquement les réparations SÛRES (réversibles ou déduites d'une
 * source de vérité : Stripe, SIRET, règles de publication) et journalise.
 */
function idc_integrity_check(bool $repair = false): array
{
    global $wpdb;
    $out = [];
    $add = static function (string $code, string $label, array $items, bool $repairable, int $repaired = 0) use (&$out): void {
        if ($items || $repaired) {
            $out[] = ['code' => $code, 'label' => $label, 'count' => count($items), 'items' => array_slice($items, 0, 20), 'repairable' => $repairable, 'repaired' => $repaired];
        }
    };
    $stripe_ready = function_exists('idc_stripe_ready') && idc_stripe_ready();

    /* a. Notifications orphelines (compte supprimé) → supprimées. */
    $nt = $wpdb->prefix . 'idc_notifications';
    $orph = $wpdb->get_col("SELECT n.id FROM {$nt} n LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE u.ID IS NULL");
    $fixed = 0;
    if ($repair && $orph) {
        $fixed = (int) $wpdb->query("DELETE n FROM {$nt} n LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE u.ID IS NULL");
    }
    $add('notif_orphelines', 'Notifications d’un compte supprimé', $orph, true, $fixed);

    /* b. Fiches artisan → compte inexistant → dissociées + dépubliées. */
    $rows = $wpdb->get_results("SELECT pm.post_id, pm.meta_value AS uid FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'artisan'
        LEFT JOIN {$wpdb->users} u ON u.ID = pm.meta_value WHERE pm.meta_key = '_idc_user_id' AND pm.meta_value <> '' AND u.ID IS NULL");
    $items = array_map(static fn($r) => 'fiche #' . $r->post_id . ' → compte #' . $r->uid, $rows);
    $fixed = 0;
    if ($repair) {
        foreach ($rows as $r) {
            delete_post_meta((int) $r->post_id, '_idc_user_id');
            update_post_meta((int) $r->post_id, '_idc_user_deleted_at', current_time('mysql'));
            if (get_post_status((int) $r->post_id) === 'publish') {
                wp_update_post(['ID' => (int) $r->post_id, 'post_status' => 'draft']);
            }
            $fixed++;
        }
    }
    $add('fiche_compte_absent', 'Fiches artisan liées à un compte supprimé', $items, true, $fixed);

    /* c. Fiche liée à un compte qui n'a pas le rôle artisan (signalement). */
    $rows = $wpdb->get_results("SELECT pm.post_id, u.ID AS uid, u.user_login, um.meta_value AS caps FROM {$wpdb->postmeta} pm
        JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'artisan' JOIN {$wpdb->users} u ON u.ID = pm.meta_value
        LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = '{$wpdb->prefix}capabilities'
        WHERE pm.meta_key = '_idc_user_id' AND (um.meta_value IS NULL OR um.meta_value NOT LIKE '%artisan%')");
    $add('fiche_role', 'Fiches artisan liées à un compte sans le rôle artisan (à vérifier à la main)', array_map(static fn($r) => 'fiche #' . $r->post_id . ' → ' . $r->user_login, $rows), false);

    /* d. Un compte lié à plusieurs fiches (signalement). */
    $rows = $wpdb->get_results("SELECT pm.meta_value AS uid, GROUP_CONCAT(pm.post_id) AS fiches FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'artisan' AND p.post_status <> 'trash'
        WHERE pm.meta_key = '_idc_user_id' AND pm.meta_value <> '' GROUP BY pm.meta_value HAVING COUNT(*) > 1");
    $add('fiche_doublon_compte', 'Comptes liés à plusieurs fiches artisan', array_map(static fn($r) => 'compte #' . $r->uid . ' → fiches ' . $r->fiches, $rows), false);

    /* e. Comptes artisan sans fiche (signalement). */
    $rows = $wpdb->get_results("SELECT u.ID, u.user_login FROM {$wpdb->users} u JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = '{$wpdb->prefix}capabilities' AND um.meta_value LIKE '%artisan%'
        WHERE u.ID NOT IN (SELECT pm.meta_value FROM {$wpdb->postmeta} pm WHERE pm.meta_key = '_idc_user_id' AND pm.meta_value <> '')");
    $add('artisan_sans_fiche', 'Comptes artisan sans fiche', array_map(static fn($r) => $r->user_login . ' (#' . $r->ID . ')', $rows), false);

    /* f. Fiche publiée sans vérification validée → validée si le SIRET est vérifié, sinon signalée. */
    $pub = get_posts(['post_type' => 'artisan', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids']);
    $items = []; $fixed = 0;
    foreach ($pub as $fid) {
        if ((string) get_post_meta($fid, '_idc_verification_status', true) === 'validated') {
            continue;
        }
        $siret_ok = get_post_meta($fid, '_idc_siret_verified', true) === '1';
        $items[] = 'fiche #' . $fid . ' (' . get_the_title($fid) . ')' . ($siret_ok ? ' — SIRET vérifié' : ' — SIRET non vérifié');
        if ($repair && $siret_ok && function_exists('idc_artisan_set_verification')) {
            $r = idc_artisan_set_verification((int) $fid, 'validated', ['source' => 'integrity']);
            if (!is_wp_error($r)) {
                $fixed++;
            }
        }
    }
    $add('fiche_publiee_non_validee', 'Fiches publiées dont la vérification n’est pas « validée »', $items, true, $fixed);

    /* g. Plan payant sans abonnement Stripe ; fiche ≠ compte. Stripe est la source de vérité. */
    $items = []; $fixed = 0;
    $fiches = get_posts(['post_type' => 'artisan', 'post_status' => ['publish', 'pending', 'draft', 'private'], 'numberposts' => -1, 'fields' => 'ids']);
    foreach ($fiches as $fid) {
        $uid   = (int) get_post_meta($fid, '_idc_user_id', true);
        $fplan = (string) get_post_meta($fid, '_idc_plan', true) ?: 'gratuit';
        if (!$uid || !get_userdata($uid)) {
            continue;
        }
        $uplan = (string) get_user_meta($uid, '_idc_plan', true) ?: 'gratuit';
        $paid  = static fn(string $p): bool => in_array($p, ['silver', 'gold', 'pro', 'illimite', 'starter'], true);
        $sub   = (string) get_user_meta($uid, '_idc_stripe_subscription_id', true);
        $cust  = (string) get_user_meta($uid, '_idc_stripe_customer_id', true);
        $st    = (string) get_user_meta($uid, '_idc_stripe_status', true);
        $active = $sub !== '' && in_array($st, ['active', 'trialing', 'past_due'], true);
        if ($fplan !== $uplan) {
            $items[] = 'fiche #' . $fid . ' plan « ' . $fplan . ' » ≠ compte #' . $uid . ' « ' . $uplan . ' »';
            if ($repair) {
                // Le compte porte la valeur écrite par Stripe (idc_stripe_set_plan) : la fiche s'aligne.
                update_post_meta($fid, '_idc_plan', $uplan);
                $fixed++;
            }
        }
        if (($paid($fplan) || $paid($uplan)) && !$active) {
            $items[] = 'fiche #' . $fid . ' / compte #' . $uid . ' : plan payant sans abonnement Stripe actif' . ($cust ? ' (client Stripe connu → synchronisation)' : ' (aucun client Stripe)');
            if ($repair) {
                if ($cust !== '' && $stripe_ready && function_exists('idc_stripe_sync_user')) {
                    idc_stripe_sync_user($uid); // Stripe tranche (réactive ou remet à gratuit)
                    $fixed++;
                } elseif ($cust === '' && function_exists('idc_stripe_set_plan')) {
                    idc_stripe_set_plan($uid, 'gratuit', []);
                    if (function_exists('idc_stripe_log_event')) {
                        idc_stripe_log_event('sync', $uid, 'ok', 'integrity', 'plan payant sans client Stripe → gratuit');
                    }
                    $fixed++;
                }
            }
        }
    }
    $add('plan_incoherent', 'Plans d’abonnement incohérents avec Stripe', array_values(array_unique($items)), true, $fixed);

    /* h. Liens client vers un compte inexistant (RDV, avis, demandes) → retirés. */
    $rows = $wpdb->get_results("SELECT pm.post_id, p.post_type, pm.meta_value AS uid FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        LEFT JOIN {$wpdb->users} u ON u.ID = pm.meta_value WHERE pm.meta_key = '_idc_client_user_id' AND pm.meta_value <> '' AND u.ID IS NULL");
    $fixed = 0;
    if ($repair) {
        foreach ($rows as $r) { delete_post_meta((int) $r->post_id, '_idc_client_user_id'); $fixed++; }
    }
    $add('client_absent', 'RDV / avis / demandes liés à un compte client supprimé', array_map(static fn($r) => $r->post_type . ' #' . $r->post_id . ' → compte #' . $r->uid, $rows), true, $fixed);

    /* i. RDV / avis / réalisations vers une fiche inexistante (signalement). */
    $rows = $wpdb->get_results("SELECT pm.post_id, p.post_type, pm.meta_value AS fid FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        LEFT JOIN {$wpdb->posts} f ON f.ID = pm.meta_value AND f.post_type = 'artisan' WHERE pm.meta_key = '_idc_artisan_post_id' AND pm.meta_value <> '' AND f.ID IS NULL");
    $add('fiche_absente', 'RDV / avis / réalisations liés à une fiche artisan inexistante', array_map(static fn($r) => $r->post_type . ' #' . $r->post_id . ' → fiche #' . $r->fid, $rows), false);

    /* j. Tables maison → objets inexistants (signalement). */
    $mt = $wpdb->prefix . 'idc_messages'; $st_ = $wpdb->prefix . 'idc_signatures'; $dt = $wpdb->prefix . 'idc_documents';
    $items = []; $fixed = 0;
    foreach ([
        ['messages → demande', "{$mt} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.demande_id WHERE p.ID IS NULL", 'm'],
        ['messages → fiche', "{$mt} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.fiche_id WHERE p.ID IS NULL", 'm'],
        ['signatures → demande', "{$st_} s LEFT JOIN {$wpdb->posts} p ON p.ID = s.demande_id WHERE p.ID IS NULL", 's'],
        ['documents → fiche', "{$dt} d LEFT JOIN {$wpdb->posts} p ON p.ID = d.fiche_id WHERE p.ID IS NULL", 'd'],
        ['documents → média', "{$dt} d LEFT JOIN {$wpdb->posts} p ON p.ID = d.attachment_id WHERE p.ID IS NULL", 'd'],
    ] as [$label, $from, $alias]) {
        $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$from}");
        if ($n) {
            $items[] = $label . ' : ' . $n;
            if ($repair) { // l'objet métier n'existe plus : la ligne n'a plus de sens
                $fixed += (int) $wpdb->query("DELETE {$alias} FROM {$from}");
            }
        }
    }
    $add('tables_orphelines', 'Lignes de tables maison sans objet correspondant (contenu supprimé définitivement)', $items, true, $fixed);

    /* k. Références de demande en double → régénérées pour les plus récentes. */
    $rows = $wpdb->get_results("SELECT meta_value AS ref, GROUP_CONCAT(post_id ORDER BY post_id) AS ids FROM {$wpdb->postmeta} WHERE meta_key = '_idc_reference' AND meta_value <> '' GROUP BY meta_value HAVING COUNT(*) > 1");
    $fixed = 0;
    if ($repair) {
        foreach ($rows as $r) {
            $ids = array_map('intval', explode(',', $r->ids));
            array_shift($ids); // la première conserve sa référence
            foreach ($ids as $pid) { update_post_meta($pid, '_idc_reference', idc_demande_new_reference()); $fixed++; }
        }
    }
    $add('reference_doublon', 'Références de demande en double', array_map(static fn($r) => $r->ref . ' (demandes ' . $r->ids . ')', $rows), true, $fixed);

    /* l. Demande signée mais statut antérieur à « en cours » → en cours. */
    $rows = $wpdb->get_results("SELECT s.post_id FROM {$wpdb->postmeta} s LEFT JOIN {$wpdb->postmeta} st ON st.post_id = s.post_id AND st.meta_key = '_idc_status'
        WHERE s.meta_key = '_idc_signed_at' AND s.meta_value <> '' AND (st.meta_value IS NULL OR st.meta_value IN ('pending','sent','accepted'))");
    $fixed = 0;
    if ($repair) {
        foreach ($rows as $r) { if (!is_wp_error(idc_demande_set_status((int) $r->post_id, 'in_progress', ['source' => 'admin']))) { $fixed++; } }
    }
    $add('signee_statut', 'Demandes signées avec un statut antérieur à « en cours »', array_map(static fn($r) => 'demande #' . $r->post_id, $rows), true, $fixed);

    /* m. Artisans notifiés inexistants dans une demande → liste nettoyée. */
    $rows = $wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_idc_artisans_notifies'");
    $items = []; $fixed = 0;
    foreach ($rows as $r) {
        $list = array_map('intval', (array) maybe_unserialize($r->meta_value));
        $ok   = array_values(array_unique(array_filter($list, static fn($id) => get_post_type($id) === 'artisan')));
        if ($ok !== array_values($list)) {
            $items[] = 'demande #' . $r->post_id;
            if ($repair) { update_post_meta((int) $r->post_id, '_idc_artisans_notifies', $ok); $fixed++; }
        }
    }
    $add('notifies_invalides', 'Listes d’artisans notifiés contenant des fiches inexistantes ou en double', $items, true, $fixed);

    /* n. Notes moyennes des artisans → recalculées depuis les avis approuvés. */
    $items = []; $fixed = 0;
    if (function_exists('idc_recalc_artisan_rating')) {
        foreach ($fiches as $fid) {
            $before = [(string) get_post_meta($fid, '_idc_rating_avg', true), (string) get_post_meta($fid, '_idc_rating_count', true)];
            $approved = $wpdb->get_results($wpdb->prepare("SELECT r.meta_value AS note FROM {$wpdb->postmeta} a JOIN {$wpdb->posts} p ON p.ID = a.post_id AND p.post_type = 'avis' AND p.post_status = 'publish'
                JOIN {$wpdb->postmeta} s ON s.post_id = a.post_id AND s.meta_key = '_idc_status' AND s.meta_value = 'approved'
                LEFT JOIN {$wpdb->postmeta} r ON r.post_id = a.post_id AND r.meta_key = '_idc_rating' WHERE a.meta_key = '_idc_artisan_post_id' AND a.meta_value = %s", (string) $fid));
            $count = count($approved);
            $avg   = $count ? number_format(array_sum(array_map(static fn($x) => max(1, min(5, (int) $x->note)), $approved)) / $count, 2, '.', '') : '0';
            if ((string) (int) $before[1] !== (string) $count || ($count && $before[0] !== $avg)) {
                $items[] = 'fiche #' . $fid . ' (note ' . ($before[0] ?: '—') . '/' . ($before[1] ?: '0') . ' → ' . $avg . '/' . $count . ')';
                if ($repair) { idc_recalc_artisan_rating((int) $fid); $fixed++; }
            }
        }
    }
    $add('notes_incoherentes', 'Notes moyennes d’artisans différentes des avis approuvés', $items, true, $fixed);

    /* o. Compteurs de la taxonomie métier (règle WordPress : contenus publiés des types rattachés). */
    $types = array_map('esc_sql', (array) get_taxonomy('metier')->object_type ?: ['post']);
    $in    = "'" . implode("','", $types) . "'";
    $rows = $wpdb->get_results("SELECT tt.term_taxonomy_id, t.name, tt.count, (SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish' AND p.post_type IN ({$in}) WHERE tr.term_taxonomy_id = tt.term_taxonomy_id) AS reel
        FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'metier' HAVING tt.count <> reel");
    $fixed = 0;
    if ($repair && $rows) {
        wp_update_term_count_now(array_map(static fn($r) => (int) $r->term_taxonomy_id, $rows), 'metier');
        $fixed = count($rows);
    }
    $add('metier_compteurs', 'Compteurs de la taxonomie métier désynchronisés', array_map(static fn($r) => $r->name . ' (' . $r->count . ' ≠ ' . $r->reel . ')', $rows), true, $fixed);

    /* p. RDV actifs dont la date est passée depuis plus de 30 jours (à clôturer à la main). */
    $rows = $wpdb->get_results($wpdb->prepare("SELECT d.post_id, d.meta_value AS date_rdv, s.meta_value AS statut FROM {$wpdb->postmeta} d JOIN {$wpdb->posts} p ON p.ID = d.post_id AND p.post_type = 'rdv' AND p.post_status = 'publish'
        JOIN {$wpdb->postmeta} s ON s.post_id = d.post_id AND s.meta_key = '_idc_statut' AND s.meta_value IN ('propose','confirme') WHERE d.meta_key = '_idc_date_rdv' AND d.meta_value < %s",
        wp_date('Y-m-d H:i', current_time('timestamp') - 30 * DAY_IN_SECONDS)));
    $add('rdv_perimes', 'Rendez-vous proposés/confirmés passés depuis plus de 30 jours (à terminer ou annuler)', array_map(static fn($r) => 'RDV #' . $r->post_id . ' du ' . $r->date_rdv . ' (' . $r->statut . ')', $rows), false);

    if ($repair && function_exists('idc_automation_log')) {
        $total = array_sum(array_map(static fn($a) => $a['repaired'], $out));
        idc_automation_log('integrite', 'contrôle de cohérence', 'ok', $total . ' réparation(s) : ' . implode(', ', array_map(static fn($a) => $a['code'] . '=' . $a['repaired'], array_filter($out, static fn($a) => $a['repaired']))));
        if (function_exists('idc_security_log')) {
            idc_security_log('integrity_repaired', wp_get_current_user()->user_login ?: 'cli', $total . ' réparation(s)');
        }
    }
    set_transient('idc_integrity_summary', ['date' => current_time('mysql'), 'anomalies' => array_sum(array_map(static fn($a) => $a['count'] - ($repair ? $a['repaired'] : 0), $out)), 'codes' => array_map(static fn($a) => $a['code'], $out)], 10 * MINUTE_IN_SECONDS);
    return $out;
}

/** Résumé en cache (10 min) pour le tableau de bord : [date, anomalies, codes]. */
function idc_integrity_summary(): array
{
    $s = get_transient('idc_integrity_summary');
    if (!is_array($s)) {
        idc_integrity_check(false);
        $s = get_transient('idc_integrity_summary') ?: ['date' => current_time('mysql'), 'anomalies' => 0, 'codes' => []];
    }
    return $s;
}
