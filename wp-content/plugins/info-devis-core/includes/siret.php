<?php
/**
 * Info Devis Core — vérification SIRET via l'API publique
 * « Recherche d'entreprises » (recherche-entreprises.api.gouv.fr, sans clé).
 *
 * À l'enregistrement d'une fiche artisan, si le SIRET a changé :
 *  - SIREN retrouvé + établissement actif  → _idc_siret_verified = 1
 *  - entreprise ou établissement fermé     → vérifié mais signalé (douteux)
 *  - introuvable                           → _idc_siret_verified = 0
 *
 * Publication automatique (décision métier du 31/08/2026) : une fiche en
 * attente dont le SIRET est parfaitement vérifié (entreprise active) est
 * publiée automatiquement. Les cas douteux restent en attente et remontent
 * dans « À traiter » de l'InfoDevis Admin — jamais de blocage silencieux.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Interroge l'API et retourne le verdict.
 *
 * @return array{statut:string, company:string, etat:string, detail:string}
 *         statut : verifie | ferme | introuvable | api_indisponible
 *         etat   : A (actif) | C (cessé) | '' (inconnu)
 */
/**
 * Format d'un SIRET : 14 chiffres + clé de Luhn (exception documentée : les
 * établissements de La Poste, SIREN 356000000, ne respectent pas Luhn).
 */
function idc_siret_valid_format(string $siret): bool
{
    if (!preg_match('/^\d{14}$/', $siret)) {
        return false;
    }
    $sum = 0;
    foreach (str_split(strrev($siret)) as $i => $d) {
        $n = (int) $d;
        if ($i % 2 === 1) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
    }
    if ($sum % 10 === 0) {
        return true;
    }
    // Exception documentée : La Poste (SIREN 356000000). Ses établissements ne
    // respectent pas Luhn ; la règle est « somme des chiffres multiple de 5 ».
    // Le siège 35600000000048, lui, respecte Luhn (d'où le contrôle Luhn en premier).
    return str_starts_with($siret, '356000000') && array_sum(array_map('intval', str_split($siret))) % 5 === 0;
}

function idc_siret_lookup(string $siret): array
{
    // LOT4 : contrôle local du format avant tout appel (pas d'appel inutile à l'API).
    if (!idc_siret_valid_format($siret)) {
        return ['statut' => 'invalide', 'company' => '', 'etat' => '', 'detail' => 'numéro SIRET invalide (format ou clé de contrôle)'];
    }
    // Cache 24 h des verdicts définitifs (même SIRET ressaisi, double enregistrement…).
    $cache_key = 'idc_siret_' . $siret;
    $cached = get_transient($cache_key);
    if (is_array($cached) && !empty($cached['statut'])) {
        return $cached;
    }

    $url  = 'https://recherche-entreprises.api.gouv.fr/search?q=' . rawurlencode($siret) . '&page=1&per_page=1';
    $args = ['timeout' => 8, 'headers' => ['Accept' => 'application/json']];
    $response = function_exists('idc_remote_request') ? idc_remote_request($url, $args, 1) : wp_remote_get($url, $args);

    $indispo = static function (string $why): array {
        if (function_exists('idc_service_record')) {
            idc_service_record('siret', false, $why);
        }
        return ['statut' => 'api_indisponible', 'company' => '', 'etat' => '', 'detail' => $why];
    };
    if (is_wp_error($response)) {
        return $indispo('API injoignable : ' . $response->get_error_message());
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code === 429) {
        return $indispo('API saturée (limite de requêtes atteinte), nouvel essai automatique plus tard');
    }
    if ($code !== 200) {
        return $indispo('API en erreur (HTTP ' . $code . ')');
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || !array_key_exists('results', $data)) {
        return $indispo('réponse de l\'API inexploitable');
    }
    if (function_exists('idc_service_record')) {
        idc_service_record('siret', true, 'recherche OK');
    }
    $verdict = idc_siret_verdict($siret, $data);
    set_transient($cache_key, $verdict, DAY_IN_SECONDS);
    return $verdict;
}

/** Interprétation de la réponse de l'API (séparée pour être testable sans réseau). */
function idc_siret_verdict(string $siret, array $data): array
{
    foreach ((array) ($data['results'] ?? []) as $result) {
        $siren = (string) ($result['siren'] ?? '');
        if (!$siren || !str_starts_with($siret, $siren)) {
            continue;
        }
        $company = (string) ($result['nom_complet'] ?? $result['nom_raison_sociale'] ?? '');

        // État administratif de l'unité légale (A = active, C = cessée).
        $etat_ul = strtoupper((string) ($result['etat_administratif'] ?? ''));

        // État de l'établissement correspondant au SIRET exact, si retourné.
        $etat_etab = '';
        $etabs = (array) ($result['matching_etablissements'] ?? []);
        if (!empty($result['siege']) && is_array($result['siege'])) {
            $etabs[] = $result['siege'];
        }
        foreach ($etabs as $etab) {
            if ((string) ($etab['siret'] ?? '') === $siret) {
                $etat_etab = strtoupper((string) ($etab['etat_administratif'] ?? ''));
                break;
            }
        }

        $etat = $etat_etab ?: $etat_ul;
        if ($etat_ul === 'C' || $etat_etab === 'C') {
            return ['statut' => 'ferme', 'company' => $company, 'etat' => 'C',
                    'detail' => $etat_ul === 'C' ? 'entreprise cessée' : 'établissement fermé'];
        }
        return ['statut' => 'verifie', 'company' => $company, 'etat' => $etat ?: 'A', 'detail' => 'entreprise active'];
    }
    return ['statut' => 'introuvable', 'company' => '', 'etat' => '', 'detail' => 'SIRET inconnu de l\'API'];
}

add_action('save_post_artisan', 'idc_siret_verify_on_save', 20);

function idc_siret_verify_on_save(int $post_id): void
{
    static $running = false; // wp_update_post (publication auto) re-déclenche save_post
    if ($running || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
        return;
    }

    $siret = preg_replace('/\D/', '', (string) get_post_meta($post_id, '_idc_siret', true));
    if (strlen($siret) !== 14) {
        return;
    }
    // Déjà vérifié pour ce même SIRET : on ne rappelle pas l'API.
    if (get_post_meta($post_id, '_idc_siret_checked', true) === $siret) {
        return;
    }

    $verdict = idc_siret_lookup($siret);
    if ($verdict['statut'] === 'api_indisponible') {
        // LOT4 : rien n'est validé sans réponse de l'API. La fiche est marquée
        // « à revérifier » : le cron horaire (idc_siret_retry_pending) réessaie,
        // et l'écran « État du système » affiche le nombre de fiches en attente.
        update_post_meta($post_id, '_idc_siret_pending_check', $siret);
        update_post_meta($post_id, '_idc_siret_last_error', $verdict['detail']);
        if (function_exists('idc_automation_log')) {
            idc_automation_log('siret', get_the_title($post_id), 'erreur', $verdict['detail'] . ' — nouvel essai automatique');
        }
        return;
    }
    delete_post_meta($post_id, '_idc_siret_pending_check');
    delete_post_meta($post_id, '_idc_siret_last_error');

    update_post_meta($post_id, '_idc_siret_checked', $siret);
    update_post_meta($post_id, '_idc_siret_verified', $verdict['statut'] === 'verifie' ? '1' : '0');
    update_post_meta($post_id, '_idc_siret_etat', $verdict['etat']);
    if ($verdict['company']) {
        update_post_meta($post_id, '_idc_siret_company', $verdict['company']);
    }

    $fiche = get_post($post_id);

    // Publication automatique : vérification parfaite + fiche en attente
    // + réglage actif. Le passage en publish déclenche l'email artisan_valide.
    if ($verdict['statut'] === 'verifie'
        && $fiche && $fiche->post_status === 'pending'
        && function_exists('idc_automation_get') && idc_automation_get('artisan_auto_publish')) {
        // Voie officielle unique : badge, publication et emails passent par
        // idc_artisan_set_verification (partagée avec le back-office).
        idc_artisan_set_verification($post_id, 'validated', ['source' => 'siret']);
        return;
    }

    // Cas douteux (entreprise fermée ou SIRET introuvable) sur une fiche en
    // attente : l'admin est alerté, la fiche reste en modération manuelle.
    if ($verdict['statut'] !== 'verifie' && $fiche && $fiche->post_status === 'pending') {
        idc_send_mail('inscription_artisan_admin', get_option('admin_email'), [
            '{entreprise}' => get_the_title($post_id) . ' — vérification SIRET : ' . $verdict['detail'],
            '{nom}'        => '',
            '{email}'      => '',
            '{ville}'      => (string) get_post_meta($post_id, '_idc_ville', true),
            '{lien_admin}' => home_url('/infodevis-admin/#/artisans/' . $post_id),
        ], ['type' => 'post', 'id' => $post_id]);
        if (function_exists('idc_automation_log')) {
            idc_automation_log('artisan_publication', get_the_title($post_id), 'erreur',
                'SIRET ' . $verdict['detail'] . ' — validation manuelle requise');
        }
    }
}

/**
 * Voie officielle UNIQUE pour changer l'état de vérification d'une fiche artisan.
 * Utilisée à la fois par la vérification SIRET automatique et par le back-office.
 *
 * Statuts : pending | validated | refused.
 * Centralise : statut, date de vérification, badge (clé canonique _idc_badge_level),
 * publication (→ email artisan_valide via hook transition_post_status) / dépublication
 * (→ email artisan_refuse via hook updated_post_meta), journalisation.
 * Anti-double effet de bord : aucun changement si le statut est déjà celui demandé.
 *
 * @return true|WP_Error
 */
function idc_artisan_set_verification(int $post_id, string $status, array $context = [])
{
    if (get_post_type($post_id) !== 'artisan') {
        return new WP_Error('idc_not_artisan', 'Fiche artisan introuvable.', ['status' => 404]);
    }
    if (!in_array($status, ['pending', 'validated', 'refused'], true)) {
        return new WP_Error('idc_bad_status', 'Statut de vérification invalide : ' . $status, ['status' => 400]);
    }
    $current = (string) get_post_meta($post_id, '_idc_verification_status', true) ?: 'pending';
    if ($current === $status) {
        return true; // anti-double : rien à faire, aucun effet de bord
    }

    update_post_meta($post_id, '_idc_verification_status', $status); // 'refused' → email artisan_refuse (hook)
    update_post_meta($post_id, '_idc_verified_at', current_time('mysql'));

    $post = get_post($post_id);
    if ($status === 'validated') {
        // Badge : promotion référencé → vérifié (clé canonique lue partout).
        if (((string) get_post_meta($post_id, '_idc_badge_level', true) ?: 'referenced') === 'referenced') {
            update_post_meta($post_id, '_idc_badge_level', 'verified');
        }
        // Publication → déclenche l'email artisan_valide (hook transition_post_status).
        if ($post && $post->post_status !== 'publish') {
            wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);
        }
    } elseif ($status === 'refused' && $post && $post->post_status === 'publish') {
        wp_update_post(['ID' => $post_id, 'post_status' => 'draft']); // dépublication
    }

    if (function_exists('idc_automation_log')) {
        idc_automation_log('artisan_verification', get_the_title($post_id), 'ok',
            'vérification ' . $current . ' → ' . $status . ' (source ' . ($context['source'] ?? 'admin') . ')');
    }
    return true;
}

/**
 * Migration unique : la clé de badge historique/canonique est _idc_badge_level.
 * Une version antérieure de la publication auto SIRET écrivait _idc_badge (jamais lu).
 * On recopie la valeur si besoin puis on supprime la clé parasite. Ne s'exécute
 * qu'une seule fois (option idc_badge_key_migrated).
 */
add_action('init', static function (): void {
    if (get_option('idc_badge_key_migrated')) {
        return;
    }
    $ids = get_posts([
        'post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => -1,
        'fields' => 'ids', 'meta_key' => '_idc_badge',
    ]);
    foreach ($ids as $id) {
        $legacy = (string) get_post_meta($id, '_idc_badge', true);
        if ($legacy !== '' && (string) get_post_meta($id, '_idc_badge_level', true) === '') {
            update_post_meta($id, '_idc_badge_level', $legacy);
        }
        delete_post_meta($id, '_idc_badge');
    }
    update_option('idc_badge_key_migrated', 1, false);
}, 20);

/* ── LOT4 : revérification automatique, messages, état ─────────────────── */

/** Message compréhensible pour l'équipe à partir d'un verdict. */
function idc_siret_human_message(array $verdict): string
{
    return match ($verdict['statut'] ?? '') {
        'verifie'          => 'Entreprise active' . (!empty($verdict['company']) ? ' : ' . $verdict['company'] : ''),
        'ferme'            => 'Entreprise ou établissement fermé' . (!empty($verdict['company']) ? ' (' . $verdict['company'] . ')' : '') . ' — validation manuelle requise',
        'introuvable'      => 'SIRET inconnu de l\'API officielle — vérifier la saisie ou demander un justificatif',
        'invalide'         => 'Numéro SIRET invalide (14 chiffres attendus, clé de contrôle incorrecte)',
        'api_indisponible' => 'Service de vérification indisponible pour le moment — nouvel essai automatique, aucune validation sans réponse',
        default            => 'Vérification non effectuée',
    };
}

/** Fiches en attente de vérification (API indisponible lors de l'enregistrement). */
function idc_siret_pending_count(): int
{
    return count(get_posts(['post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_idc_siret_pending_check']));
}

/** Revérifie (max 20 par passage) les fiches marquées en attente. Appelé par le cron horaire. */
function idc_siret_retry_pending(): int
{
    $ids = get_posts(['post_type' => 'artisan', 'post_status' => 'any', 'numberposts' => 20, 'fields' => 'ids', 'meta_key' => '_idc_siret_pending_check']);
    $n = 0;
    foreach ($ids as $id) {
        $siret = (string) get_post_meta($id, '_idc_siret_pending_check', true);
        if (!idc_siret_valid_format($siret)) {
            delete_post_meta($id, '_idc_siret_pending_check');
            continue;
        }
        delete_post_meta($id, '_idc_siret_checked'); // force la vérification
        idc_siret_verify_on_save((int) $id);
        if (!get_post_meta($id, '_idc_siret_pending_check', true)) {
            $n++;
        }
    }
    if (function_exists('idc_automation_log') && $ids) {
        idc_automation_log('siret', count($ids) . ' fiche(s) en attente', $n === count($ids) ? 'ok' : 'erreur', $n . ' revérifiée(s)');
    }
    return $n;
}
add_action('idc_automations_cron', 'idc_siret_retry_pending', 15);
