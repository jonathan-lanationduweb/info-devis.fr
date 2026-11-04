<?php
/**
 * InfoDevis Admin — API « intégrité des données » (LOT5, 04/11/2026).
 *  - GET  /admin/integrity        : contrôle de cohérence (lecture seule, aucune écriture).
 *  - POST /admin/integrity/repair : réparations SÛRES uniquement (journalisées).
 * Réservé aux administrateurs (capacité idc_manage_settings).
 */

if (!defined('ABSPATH')) {
    exit;
}

function ida_integrity_labels(): array
{
    return [
        'notif_orphelines'        => 'Supprimées',
        'fiche_compte_absent'     => 'Fiche dissociée et dépubliée',
        'fiche_publiee_non_validee' => 'Validée si le SIRET est vérifié',
        'plan_incoherent'         => 'Alignée sur Stripe (source de vérité)',
        'client_absent'           => 'Lien client retiré',
        'reference_doublon'       => 'Référence régénérée',
        'signee_statut'           => 'Passée « en cours »',
        'notifies_invalides'      => 'Liste nettoyée',
        'notes_incoherentes'      => 'Note recalculée',
        'metier_compteurs'        => 'Compteurs recalculés',
    ];
}

/** GET /integrity */
function ida_rest_integrity(): array
{
    if (!function_exists('idc_integrity_check')) {
        return ['anomalies' => [], 'total' => 0, 'checked_at' => current_time('mysql')];
    }
    $list = idc_integrity_check(false);
    $labels = ida_integrity_labels();
    return [
        'anomalies'  => array_map(static fn($a) => $a + ['repair_label' => $a['repairable'] ? ($labels[$a['code']] ?? 'Réparation automatique') : 'À traiter à la main'], $list),
        'total'      => array_sum(array_map(static fn($a) => $a['count'], $list)),
        'repairable' => array_sum(array_map(static fn($a) => $a['repairable'] ? $a['count'] : 0, $list)),
        'checked_at' => current_time('mysql'),
    ];
}

/** POST /integrity/repair */
function ida_rest_integrity_repair(): array
{
    if (!function_exists('idc_integrity_check')) {
        return ['repaired' => 0, 'anomalies' => []];
    }
    $list = idc_integrity_check(true);
    $after = idc_integrity_check(false);
    return [
        'repaired'  => array_sum(array_map(static fn($a) => $a['repaired'], $list)),
        'anomalies' => $after,
        'remaining' => array_sum(array_map(static fn($a) => $a['count'], $after)),
    ];
}
