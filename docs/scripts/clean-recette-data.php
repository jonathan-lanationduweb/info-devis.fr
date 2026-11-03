<?php
/**
 * Nettoyage des données de recette — InfoDevis (LOT 2).
 *
 * SÛR & IDEMPOTENT. Par défaut en DRY-RUN (n'écrit rien, liste seulement).
 * Ne cible QUE les données de test SANS ambiguïté : comptes @example.com et
 * leurs entités liées + demandes avec email @example.com. Les comptes « à
 * vérifier » (@info-devis.fr, @gmail.fr) ne sont PAS touchés (voir
 * docs/preproduction-account-cleanup.md — validation humaine requise).
 *
 * Refuse de s'exécuter en production. Bloqué en HTTP (dossier docs/).
 *
 * Usage (CLI, depuis la racine du site) :
 *   php docs/scripts/clean-recette-data.php            # dry-run (liste)
 *   php docs/scripts/clean-recette-data.php --confirm  # exécute réellement
 *
 * TOUJOURS avoir une sauvegarde avant --confirm (voir C:\wamp64\backups-infodevis).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script s'exécute uniquement en ligne de commande.\n");
}

// Localiser wp-load.php (racine du site = 2 niveaux au-dessus de docs/scripts/).
$root = dirname(__DIR__, 2);
require $root . '/wp-load.php';

if (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'production') {
    exit("REFUS : WP_ENVIRONMENT_TYPE=production. Nettoyage interdit en production.\n");
}

$confirm = in_array('--confirm', $argv, true);
$mode = $confirm ? 'EXÉCUTION' : 'DRY-RUN (aucune écriture)';
echo "=== Nettoyage données de recette — $mode ===\n\n";

global $wpdb;
require_once ABSPATH . 'wp-admin/includes/user.php';

$deleted = ['users' => 0, 'posts' => 0, 'rows' => 0];

/** Supprime un post (et ses métas) — idempotent. */
$del_post = static function (int $id, string $label) use (&$deleted, $confirm): void {
    if (!get_post($id)) { return; }
    echo "  post #$id ($label) : " . get_the_title($id) . "\n";
    if ($confirm) { wp_delete_post($id, true); $deleted['posts']++; }
};

// 1. Comptes de test @example.com + entités liées.
$test_users = get_users(['search' => '*@example.com', 'search_columns' => ['user_email'], 'fields' => ['ID', 'user_login', 'user_email']]);
foreach ($test_users as $u) {
    $uid = (int) $u->ID;
    echo "UTILISATEUR #{$uid} {$u->user_login} <{$u->user_email}>\n";

    // fiche artisan + réalisations + rdv/avis liés à la fiche
    $fiches = get_posts(['post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_user_id', 'meta_value' => (string) $uid]);
    foreach ($fiches as $fid) {
        foreach (['realisation', 'rdv', 'avis'] as $pt) {
            foreach (get_posts(['post_type' => $pt, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_artisan_post_id', 'meta_value' => (string) $fid]) as $pid) {
                $del_post((int) $pid, "$pt lié à fiche $fid");
            }
        }
        $del_post((int) $fid, 'fiche artisan');
    }
    // rdv/avis en tant que client
    foreach (['rdv', 'avis'] as $pt) {
        foreach (get_posts(['post_type' => $pt, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_client_user_id', 'meta_value' => (string) $uid]) as $pid) {
            $del_post((int) $pid, "$pt client");
        }
    }
    // notifications
    $nt = $wpdb->prefix . 'idc_notifications';
    $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$nt} WHERE user_id = %d", $uid));
    if ($n) { echo "  notifications : $n\n"; if ($confirm) { $wpdb->query($wpdb->prepare("DELETE FROM {$nt} WHERE user_id = %d", $uid)); $deleted['rows'] += $n; } }
    // le compte lui-même (posts réattribués au 1er admin)
    echo "  → suppression du compte #$uid\n";
    if ($confirm) {
        $admin = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
        wp_delete_user($uid, $admin ? (int) $admin[0] : null);
        $deleted['users']++;
    }
    echo "\n";
}

// 2. Demandes de devis avec email de contact @example.com (leads de test).
$demandes = $wpdb->get_col("SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_idc_contact_email' AND m.meta_value LIKE '%@example.com' WHERE p.post_type = 'demande_devis'");
echo "DEMANDES de test (@example.com) : " . count($demandes) . "\n";
foreach ($demandes as $pid) { $del_post((int) $pid, 'demande test'); }
echo "\n";

// 3. Journaux techniques de recette (event logs TEST-mode, sans secret).
if ($confirm) {
    delete_option('idc_stripe_event_log');
    delete_option('idc_stripe_events');
    delete_option('idc_automation_log');
    echo "Journaux techniques (stripe/automation) réinitialisés.\n";
} else {
    echo "Journaux techniques (idc_stripe_event_log/events, idc_automation_log) : seraient réinitialisés.\n";
}

echo "\n=== Résumé ($mode) : {$deleted['users']} comptes, {$deleted['posts']} posts, {$deleted['rows']} lignes " . ($confirm ? 'supprimés' : 'à supprimer') . " ===\n";
if (!$confirm) {
    echo "Rien n'a été modifié. Relancer avec --confirm pour exécuter (après sauvegarde).\n";
}
