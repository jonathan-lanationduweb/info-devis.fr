<?php
/**
 * Info Devis Core — RGPD : export, effacement/anonymisation, suppression de compte.
 *
 * Branche les données métier InfoDevis sur les outils natifs WordPress
 * (Outils → Exporter / Effacer les données personnelles), et fournit une
 * suppression de compte en self-service (client / artisan).
 *
 * Principes (cf. docs/rgpd-data-lifecycle.md) :
 *  - SUPPRESSION   : notifications, données sans obligation de conservation.
 *  - ANONYMISATION : demandes de devis, avis publiés, messages, RDV (historique
 *                    utile mais dissocié de la personne).
 *  - CONSERVATION  : preuve de consentement, identifiants Stripe (facturation),
 *                    signalés pour validation juridique — jamais exportés.
 *
 * Ne sont JAMAIS exportés : secrets, tokens, données bancaires, données d'autres
 * utilisateurs, informations internes de modération.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ====================================================================== */
/*  Helpers de résolution                                                  */
/* ====================================================================== */

/** Fiche artisan (post) d'un utilisateur, ou 0. */
function idc_privacy_fiche_id(int $user_id): int
{
    $f = get_posts([
        'post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => 1,
        'fields' => 'ids', 'meta_key' => '_idc_user_id', 'meta_value' => (string) $user_id,
    ]);
    return $f ? (int) $f[0] : 0;
}

/** Demandes de devis liées à un utilisateur (par compte OU par email de contact). */
function idc_privacy_demandes(int $user_id, string $email): array
{
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
         WHERE p.post_type = 'demande_devis'
           AND ((m.meta_key = '_idc_client_user_id' AND m.meta_value = %d)
             OR (m.meta_key = '_idc_contact_email'  AND m.meta_value = %s))",
        $user_id, $email
    ));
    return array_map('intval', $ids);
}

/* ====================================================================== */
/*  LOT 3 — EXPORT                                                          */
/* ====================================================================== */

add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
    $exporters['info-devis'] = [
        'exporter_friendly_name' => 'InfoDevis (données de la plateforme)',
        'callback'               => 'idc_privacy_exporter',
    ];
    return $exporters;
});

function idc_privacy_exporter(string $email, int $page = 1): array
{
    $data = [];
    $user = get_user_by('email', $email);
    $uid  = $user ? (int) $user->ID : 0;

    /* Profil */
    if ($user) {
        $rows = [
            ['name' => 'Nom affiché', 'value' => $user->display_name],
            ['name' => 'Email', 'value' => $user->user_email],
            ['name' => 'Rôle', 'value' => implode(', ', $user->roles)],
            ['name' => 'Inscription', 'value' => $user->user_registered],
            ['name' => 'Téléphone', 'value' => (string) get_user_meta($uid, '_idc_phone', true)],
            ['name' => 'Ville', 'value' => (string) get_user_meta($uid, '_idc_ville', true)],
            ['name' => 'Code postal', 'value' => (string) get_user_meta($uid, '_idc_code_postal', true)],
            ['name' => 'Adresse', 'value' => (string) get_user_meta($uid, '_idc_adresse', true)],
            ['name' => 'Consentement (date)', 'value' => (string) get_user_meta($uid, '_idc_consent_at', true)],
            ['name' => 'Consentement marketing', 'value' => get_user_meta($uid, '_idc_consent_marketing', true) ? 'oui' : 'non'],
        ];
        $data[] = ['group_id' => 'idc_profil', 'group_label' => 'Profil InfoDevis', 'item_id' => 'user-' . $uid,
                   'data' => array_values(array_filter($rows, static fn($r) => $r['value'] !== ''))];
    }

    /* Fiche artisan (données professionnelles personnelles) */
    $fiche = $uid ? idc_privacy_fiche_id($uid) : 0;
    if ($fiche) {
        $data[] = ['group_id' => 'idc_fiche', 'group_label' => 'Fiche professionnelle', 'item_id' => 'fiche-' . $fiche, 'data' => [
            ['name' => 'Entreprise', 'value' => get_the_title($fiche)],
            ['name' => 'SIRET', 'value' => (string) get_post_meta($fiche, '_idc_siret', true)],
            ['name' => 'Téléphone', 'value' => (string) get_post_meta($fiche, '_idc_phone', true)],
            ['name' => 'Ville', 'value' => (string) get_post_meta($fiche, '_idc_ville', true)],
            ['name' => 'Code postal', 'value' => (string) get_post_meta($fiche, '_idc_code_postal', true)],
            ['name' => 'Description', 'value' => wp_strip_all_tags(get_post_field('post_content', $fiche))],
            ['name' => 'Formule', 'value' => (string) get_post_meta($fiche, '_idc_plan', true)],
            ['name' => 'Statut de vérification', 'value' => (string) get_post_meta($fiche, '_idc_verification_status', true)],
        ]];
        foreach (get_posts(['post_type' => 'realisation', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_idc_artisan_post_id', 'meta_value' => (string) $fiche]) as $r) {
            $data[] = ['group_id' => 'idc_realisations', 'group_label' => 'Réalisations', 'item_id' => 'real-' . $r->ID, 'data' => [
                ['name' => 'Titre', 'value' => $r->post_title],
                ['name' => 'Description', 'value' => wp_strip_all_tags($r->post_content)],
                ['name' => 'Ville', 'value' => (string) get_post_meta($r->ID, '_idc_ville', true)],
            ]];
        }
    }

    /* Demandes de devis */
    foreach (idc_privacy_demandes($uid, $email) as $d) {
        $data[] = ['group_id' => 'idc_demandes', 'group_label' => 'Demandes de devis', 'item_id' => 'demande-' . $d, 'data' => [
            ['name' => 'Référence', 'value' => (string) get_post_meta($d, '_idc_reference', true)],
            ['name' => 'Ville', 'value' => (string) get_post_meta($d, '_idc_ville', true)],
            ['name' => 'Code postal', 'value' => (string) get_post_meta($d, '_idc_code_postal', true)],
            ['name' => 'Urgence', 'value' => (string) get_post_meta($d, '_idc_urgency', true)],
            ['name' => 'Statut', 'value' => (string) get_post_meta($d, '_idc_status', true)],
            ['name' => 'Nom fourni', 'value' => (string) get_post_meta($d, '_idc_contact_name', true)],
            ['name' => 'Téléphone fourni', 'value' => (string) get_post_meta($d, '_idc_contact_phone', true)],
            ['name' => 'Description', 'value' => wp_strip_all_tags(get_post_field('post_content', $d))],
            ['name' => 'Date', 'value' => get_the_date('Y-m-d H:i', $d)],
        ]];
    }

    if ($uid) {
        global $wpdb;
        /* Rendez-vous (en tant que client) */
        foreach (get_posts(['post_type' => 'rdv', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $uid]) as $rdv) {
            $data[] = ['group_id' => 'idc_rdv', 'group_label' => 'Rendez-vous', 'item_id' => 'rdv-' . $rdv->ID, 'data' => [
                ['name' => 'Date', 'value' => (string) get_post_meta($rdv->ID, '_idc_date_rdv', true)],
                ['name' => 'Statut', 'value' => (string) get_post_meta($rdv->ID, '_idc_statut', true)],
                ['name' => 'Adresse', 'value' => (string) get_post_meta($rdv->ID, '_idc_adresse', true)],
                ['name' => 'Ville', 'value' => (string) get_post_meta($rdv->ID, '_idc_ville', true)],
            ]];
        }
        /* Avis déposés */
        foreach (get_posts(['post_type' => 'avis', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $uid]) as $av) {
            $data[] = ['group_id' => 'idc_avis', 'group_label' => 'Avis déposés', 'item_id' => 'avis-' . $av->ID, 'data' => [
                ['name' => 'Note', 'value' => (string) get_post_meta($av->ID, '_idc_rating', true)],
                ['name' => 'Commentaire', 'value' => wp_strip_all_tags($av->post_content)],
                ['name' => 'Statut', 'value' => (string) get_post_meta($av->ID, '_idc_status', true)],
                ['name' => 'Date', 'value' => get_the_date('Y-m-d H:i', $av->ID)],
            ]];
        }
        /* Messages envoyés */
        $mt = $wpdb->prefix . 'idc_messages';
        foreach ($wpdb->get_results($wpdb->prepare("SELECT id, body, created_at FROM {$mt} WHERE sender_user_id = %d ORDER BY created_at", $uid)) as $m) {
            $data[] = ['group_id' => 'idc_messages', 'group_label' => 'Messages envoyés', 'item_id' => 'msg-' . $m->id, 'data' => [
                ['name' => 'Message', 'value' => wp_strip_all_tags($m->body)],
                ['name' => 'Date', 'value' => $m->created_at],
            ]];
        }
        /* Notifications */
        $nt = $wpdb->prefix . 'idc_notifications';
        foreach ($wpdb->get_results($wpdb->prepare("SELECT title, body, created_at FROM {$nt} WHERE user_id = %d ORDER BY created_at", $uid)) as $n) {
            $data[] = ['group_id' => 'idc_notifs', 'group_label' => 'Notifications', 'item_id' => 'notif-' . md5($n->created_at . $n->title), 'data' => [
                ['name' => 'Titre', 'value' => $n->title],
                ['name' => 'Contenu', 'value' => $n->body],
                ['name' => 'Date', 'value' => $n->created_at],
            ]];
        }
        /* Abonnement (SANS tokens/identifiants Stripe) */
        $plan = (string) get_user_meta($uid, '_idc_plan', true);
        if ($plan) {
            $data[] = ['group_id' => 'idc_abo', 'group_label' => 'Abonnement', 'item_id' => 'abo-' . $uid, 'data' => [
                ['name' => 'Formule', 'value' => $plan],
                ['name' => 'Statut', 'value' => (string) get_user_meta($uid, '_idc_stripe_status', true)],
                ['name' => 'Échéance', 'value' => (string) get_user_meta($uid, '_idc_stripe_period_end', true)],
            ]];
        }
    }

    return ['data' => $data, 'done' => true]; // volumétrie faible : une seule page
}

/* ====================================================================== */
/*  LOT 4 — EFFACEMENT / ANONYMISATION                                      */
/* ====================================================================== */

add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
    $erasers['info-devis'] = [
        'eraser_friendly_name' => 'InfoDevis (données de la plateforme)',
        'callback'             => 'idc_privacy_eraser',
    ];
    return $erasers;
});

function idc_privacy_eraser(string $email, int $page = 1): array
{
    $removed = false;
    $retained = false;
    $messages = [];
    $user = get_user_by('email', $email);
    $uid  = $user ? (int) $user->ID : 0;

    // ANONYMISATION des demandes de devis (historique statistique conservé).
    foreach (idc_privacy_demandes($uid, $email) as $d) {
        update_post_meta($d, '_idc_contact_name', '(anonymisé)');
        update_post_meta($d, '_idc_contact_email', '');
        update_post_meta($d, '_idc_contact_phone', '');
        delete_post_meta($d, '_idc_client_user_id');
        wp_update_post(['ID' => $d, 'post_content' => '(contenu anonymisé à la demande de l\'utilisateur)']);
        $retained = true;
    }
    if (idc_privacy_demandes($uid, $email)) {
        $messages[] = 'Demandes de devis anonymisées (référence et statistiques conservées).';
    }

    if ($uid) {
        global $wpdb;
        // ANONYMISATION des RDV (adresse = PII → effacée ; date/statut conservés).
        foreach (get_posts(['post_type' => 'rdv', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $uid]) as $rid) {
            update_post_meta($rid, '_idc_adresse', '');
            delete_post_meta($rid, '_idc_client_user_id');
            $retained = true;
        }
        // ANONYMISATION des avis (contenu public conservé, auteur dissocié).
        foreach (get_posts(['post_type' => 'avis', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $uid]) as $aid) {
            delete_post_meta($aid, '_idc_client_user_id');
            wp_update_post(['ID' => $aid, 'post_title' => 'Avis (client anonymisé)']);
            $retained = true;
        }
        // ANONYMISATION des messages.
        $mt = $wpdb->prefix . 'idc_messages';
        $n = $wpdb->query($wpdb->prepare("UPDATE {$mt} SET body = '(message supprimé à la demande de l''utilisateur)', sender_user_id = 0 WHERE sender_user_id = %d", $uid));
        if ($n) { $retained = true; }
        // SUPPRESSION des notifications (aucune obligation de conservation).
        $nt = $wpdb->prefix . 'idc_notifications';
        if ($wpdb->query($wpdb->prepare("DELETE FROM {$nt} WHERE user_id = %d", $uid))) { $removed = true; }

        // Fiche artisan : dépubliée + coordonnées personnelles effacées.
        $fiche = idc_privacy_fiche_id($uid);
        if ($fiche) {
            update_post_meta($fiche, '_idc_phone', '');
            wp_update_post(['ID' => $fiche, 'post_status' => 'draft']);
            // Cohérence : dépublier aussi les réalisations liées (évite des
            // réalisations publiées pointant vers une fiche retirée). Réversible.
            foreach (get_posts([
                'post_type' => 'realisation', 'post_status' => 'publish', 'numberposts' => -1,
                'fields' => 'ids', 'meta_key' => '_idc_artisan_post_id', 'meta_value' => (string) $fiche,
            ]) as $rid) {
                wp_update_post(['ID' => (int) $rid, 'post_status' => 'draft']);
            }
            $retained = true;
            $messages[] = 'Fiche professionnelle et réalisations dépubliées ; SIRET/raison sociale et avis reçus conservés (voir rgpd-avis-realisations.md — décision requise).';
        }

        // Méta utilisateur : suppression des données personnelles directes.
        foreach (['_idc_phone', '_idc_adresse', '_idc_ville', '_idc_code_postal', '_idc_consent_marketing'] as $k) {
            if (delete_user_meta($uid, $k)) { $removed = true; }
        }
        foreach ($wpdb->get_col($wpdb->prepare("SELECT meta_key FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE '_idc_avis_sollicite_%%'", $uid)) as $k) {
            delete_user_meta($uid, $k);
        }
        // CONSERVATION : _idc_consent_at (preuve), _idc_stripe_* (facturation ~10 ans).
        if (get_user_meta($uid, '_idc_stripe_customer_id', true)) {
            $retained = true;
            $messages[] = 'Identifiants de facturation Stripe conservés au titre des obligations comptables (à valider juridiquement).';
        }
    }

    return ['items_removed' => $removed, 'items_retained' => $retained, 'messages' => $messages, 'done' => true];
}

/* ====================================================================== */
/*  LOT 5 — SUPPRESSION / FERMETURE DE COMPTE (self-service)               */
/* ====================================================================== */

/** L'utilisateur a-t-il un abonnement Stripe actif bloquant la suppression ? */
function idc_account_has_active_sub(int $uid): bool
{
    return (bool) get_user_meta($uid, '_idc_stripe_subscription_id', true)
        && in_array((string) get_user_meta($uid, '_idc_stripe_status', true), ['active', 'trialing', 'past_due'], true);
}

add_action('admin_post_idc_delete_account', 'idc_handle_account_deletion');

function idc_handle_account_deletion(): void
{
    $back = wp_get_referer() ?: home_url('/');
    $fail = static function (string $code) use ($back): void {
        wp_safe_redirect(add_query_arg('compte', $code, remove_query_arg('compte', $back)));
        exit;
    };

    if (!is_user_logged_in()
        || !isset($_POST['idc_delete_nonce'])
        || !wp_verify_nonce($_POST['idc_delete_nonce'], 'idc_delete_account')) {
        $fail('erreur');
    }
    $user = wp_get_current_user();
    $uid  = (int) $user->ID;

    // Administrateurs : jamais de suppression self-service (sécurité).
    if (user_can($user, 'manage_options')) {
        $fail('interdit');
    }
    // Confirmation explicite + réauthentification par mot de passe.
    if (empty($_POST['idc_confirm']) || empty($_POST['idc_password'])
        || !wp_check_password((string) $_POST['idc_password'], $user->user_pass, $uid)) {
        $fail('confirmation');
    }
    // Abonnement actif → résiliation préalable obligatoire.
    if (idc_account_has_active_sub($uid)) {
        $fail('abonnement');
    }

    // Traitement RGPD (anonymisation/suppression des données liées).
    idc_privacy_eraser($user->user_email);

    // Réattribution des contenus éditoriaux (articles) à l'admin principal.
    $reassign = idc_account_reassign_target();

    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($uid, $reassign);

    wp_logout();
    wp_safe_redirect(add_query_arg('compte', 'supprime', home_url('/')));
    exit;
}

/** Compte de réattribution des posts (1er admin), ou 0. */
function idc_account_reassign_target(): int
{
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
    return $admins ? (int) $admins[0] : 0;
}
