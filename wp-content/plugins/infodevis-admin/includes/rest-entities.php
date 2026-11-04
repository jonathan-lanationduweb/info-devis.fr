<?php
/**
 * Lecture / écriture d'une entité, création, duplication, actions.
 * Les clés meta autorisées reprennent exactement celles d'info-devis-core.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Clés meta _idc_ autorisées en écriture, par type d'écran. */
function ida_meta_keys(string $type): array
{
    return [
        'artisan'     => ['company_name', 'siret', 'phone', 'ville', 'code_postal', 'radius_km', 'annees_experience', 'plan', 'badge_level', 'verification_status', 'siret_verified', 'user_id'],
        'demande'     => ['reference', 'ville', 'code_postal', 'urgency', 'budget_min', 'budget_max', 'budget_range', 'status', 'client_user_id', 'contact_name', 'contact_email', 'contact_phone'],
        'avis'        => ['rating', 'status', 'artisan_post_id', 'client_user_id', 'verified'],
        'realisation' => ['artisan_post_id', 'ville', 'duree', 'budget'],
        'rdv'         => ['artisan_post_id', 'client_user_id', 'date_rdv', 'duree_min', 'adresse', 'statut'],
    ][$type] ?? [];
}

/**
 * LOT3 : contrôle d'autorisation objet par objet. La capacité idc_manage ouvre
 * l'API, mais chaque écriture vérifie en plus la capacité WordPress sur CE
 * contenu (edit_post), comme le ferait wp-admin. Un gestionnaire sans
 * edit_others_pages, par exemple, ne peut pas modifier une page via l'API.
 */
function ida_can_edit_object(WP_Post $post): bool
{
    return current_user_can('edit_post', $post->ID);
}

/** Identifiant d'utilisateur / de fiche référencé : doit exister, sinon ignoré. */
function ida_validate_ref(string $key, string $value): ?string
{
    if ($value === '') {
        return '';
    }
    if (in_array($key, ['user_id', 'client_user_id'], true)) {
        return get_userdata((int) $value) ? (string) (int) $value : null;
    }
    if ($key === 'artisan_post_id') {
        return get_post_type((int) $value) === 'artisan' ? (string) (int) $value : null;
    }
    return $value;
}

/** GET /item/{type}/{id} */
function ida_rest_item_get(WP_REST_Request $req)
{
    $type      = (string) $req['type'];
    $post_type = ida_post_type($type);
    $post      = get_post((int) $req['id']);
    if (!$post_type || !$post || $post->post_type !== $post_type) {
        return ida_error('Élément introuvable', 404);
    }
    if (!ida_can_edit_object($post)) {
        return ida_error('Accès refusé à cet élément', 403);
    }

    $metas = [];
    foreach (ida_meta_keys($type) as $key) {
        $metas[$key] = ida_meta($post->ID, $key);
    }
    // Metas en lecture seule utiles à l'écran.
    foreach (['rating_avg', 'rating_count', 'siret_company', 'consent_at', 'budget_range'] as $ro) {
        $v = ida_meta($post->ID, $ro);
        if ($v !== '') {
            $metas[$ro] = $v;
        }
    }

    $terms = get_the_terms($post, 'metier');
    $cats  = $post->post_type === 'post' ? get_the_terms($post, 'category') : false;

    // Score de complétude de la fiche artisan (calculé par info-devis-core).
    $completeness = null;
    $plan_locked  = false;
    if ($type === 'artisan') {
        if (function_exists('idc_profile_completeness')) {
            $completeness = idc_profile_completeness($post->ID);
        }
        // Plan en lecture seule si abonnement Stripe actif (décision métier).
        $uid = (int) get_post_meta($post->ID, '_idc_user_id', true);
        if ($uid) {
            $plan_locked = (bool) get_user_meta($uid, '_idc_stripe_subscription_id', true)
                && in_array((string) get_user_meta($uid, '_idc_stripe_status', true), ['active', 'trialing', 'past_due'], true);
        }
    }

    return [
        'completeness' => $completeness,
        'plan_locked'  => $plan_locked,
        'id'        => $post->ID,
        'type'      => $type,
        'title'     => $post->post_title,
        'content'   => $post->post_content,
        'excerpt'   => $post->post_excerpt,
        'status'    => $post->post_status,
        'slug'      => $post->post_name,
        'date'      => get_the_date('d/m/Y H:i', $post),
        'thumbnail_id'  => (int) get_post_thumbnail_id($post),
        'thumbnail_url' => ida_thumb($post->ID, 'medium'),
        'metas'     => $metas,
        'metier'    => ($terms && !is_wp_error($terms)) ? wp_list_pluck($terms, 'term_id') : [],
        'categories' => ($cats && !is_wp_error($cats)) ? wp_list_pluck($cats, 'term_id') : [],
        'yoast'     => ida_yoast($post->ID),
        'view'      => get_permalink($post),
        'wp_edit'   => admin_url('post.php?post=' . $post->ID . '&action=edit'),
        'enums'     => ida_enums(),
        'row'       => ida_format_row($type, $post),
    ];
}

/**
 * Applique un changement de plan à une fiche artisan depuis le back-office.
 * Décision métier (31/08/2026) : Stripe étant source de vérité, le plan est
 * EN LECTURE SEULE tant qu'un abonnement Stripe est actif ; il n'est modifiable
 * que pour les artisans sans abonnement, et via idc_stripe_set_plan (qui garde
 * user_meta ET fiche cohérents). Stripe n'est jamais modifié à la main.
 *
 * @return true|WP_Error
 */
function ida_apply_artisan_plan(int $fiche_id, string $plan)
{
    $enums = ida_enums();
    if (!isset($enums['plan'][$plan])) {
        return true; // valeur invalide ignorée silencieusement
    }
    $uid = (int) get_post_meta($fiche_id, '_idc_user_id', true);
    if (!$uid) {
        update_post_meta($fiche_id, '_idc_plan', $plan); // fiche orpheline (sans compte)
        return true;
    }
    if ((string) get_user_meta($uid, '_idc_plan', true) === $plan) {
        return true; // pas de changement
    }
    $has_sub = get_user_meta($uid, '_idc_stripe_subscription_id', true)
        && in_array((string) get_user_meta($uid, '_idc_stripe_status', true), ['active', 'trialing', 'past_due'], true);
    if ($has_sub) {
        return ida_error('Plan piloté par Stripe : non modifiable manuellement tant que l\'abonnement est actif.', 409);
    }
    if (function_exists('idc_stripe_set_plan')) {
        idc_stripe_set_plan($uid, $plan, []); // met à jour user_meta ET fiche
    } else {
        update_post_meta($fiche_id, '_idc_plan', $plan);
        update_user_meta($uid, '_idc_plan', $plan);
    }
    return true;
}

/** Corps commun de sauvegarde (create + update). */
function ida_apply_item_payload(string $type, int $post_id, array $body)
{
    $post_type = ida_post_type($type);
    $data = ['ID' => $post_id];

    if (array_key_exists('title', $body)) {
        $data['post_title'] = sanitize_text_field((string) $body['title']);
    }
    if (array_key_exists('content', $body)) {
        $data['post_content'] = wp_kses_post((string) $body['content']);
    }
    if (array_key_exists('excerpt', $body)) {
        $data['post_excerpt'] = sanitize_textarea_field((string) $body['excerpt']);
    }
    if (!empty($body['status']) && in_array($body['status'], ['publish', 'draft', 'pending', 'private'], true)) {
        $data['post_status'] = $body['status'];
    }
    if (isset($body['menu_order'])) {
        $data['menu_order'] = (int) $body['menu_order'];
    }

    $result = wp_update_post(wp_slash($data), true);
    if (is_wp_error($result)) {
        return $result;
    }

    if (array_key_exists('thumbnail_id', $body)) {
        $thumb = (int) $body['thumbnail_id'];
        // LOT3 : seul un média existant et non privé peut devenir image à la une.
        if ($thumb > 0 && get_post_type($thumb) === 'attachment' && !get_post_meta($thumb, '_idc_private_document', true)) {
            set_post_thumbnail($post_id, $thumb);
        } elseif ($thumb <= 0) {
            delete_post_thumbnail($post_id);
        }
    }

    // Metas _idc_ (liste blanche par type + validation des énumérations).
    // Les clés « métier » (statut d'avis, vérification, plan, siret vérifié,
    // statut RDV) NE sont PAS écrites ici : elles passent par les fonctions
    // officielles du core plus bas, pour garantir les mêmes effets de bord
    // (emails, notifications, recalculs) que depuis le front.
    $enums   = ida_enums();
    $checks  = ['badge_level' => 'badge', 'urgency' => 'urgency'];
    $managed = [
        'avis'    => ['status', 'verified'],
        'artisan' => ['plan', 'verification_status', 'siret_verified'],
        'rdv'     => ['statut'],
    ];
    if (!empty($body['metas']) && is_array($body['metas'])) {
        foreach (ida_meta_keys($type) as $key) {
            if (!array_key_exists($key, $body['metas']) || in_array($key, $managed[$type] ?? [], true)) {
                continue;
            }
            $value = sanitize_text_field((string) $body['metas'][$key]);
            if ($key === 'status') { // demande uniquement (avis géré plus bas)
                if (!isset($enums['demande_status'][$value])) {
                    continue;
                }
            } elseif (isset($checks[$key]) && $value !== '' && !isset($enums[$checks[$key]][$value])) {
                continue;
            }
            // LOT3 : les références (compte, fiche) doivent exister.
            $value = ida_validate_ref($key, $value);
            if ($value === null) {
                continue;
            }
            // LOT5 : un compte ne porte qu'UNE fiche artisan (pas de doublon de lien).
            if ($type === 'artisan' && $key === 'user_id' && $value !== '') {
                $other = get_posts(['post_type' => 'artisan', 'post_status' => ['publish', 'pending', 'draft', 'private', 'future'],
                    'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_idc_user_id', 'meta_value' => $value, 'exclude' => [$post_id]]);
                if ($other) {
                    return ida_error('Ce compte est déjà lié à la fiche artisan #' . (int) $other[0] . '.', 409);
                }
            }
            update_post_meta($post_id, '_idc_' . $key, $value);
        }
    }

    // Écritures métier déléguées au core (voies officielles uniques).
    $metas = (!empty($body['metas']) && is_array($body['metas'])) ? $body['metas'] : [];

    if ($type === 'avis' && isset($metas['status'])) {
        $st = sanitize_text_field((string) $metas['status']);
        if (isset($enums['avis_status'][$st]) && function_exists('idc_avis_set_status')) {
            $r = idc_avis_set_status($post_id, $st, ['source' => 'admin']);
            if (is_wp_error($r)) {
                return $r;
            }
        }
    }

    if ($type === 'artisan') {
        if (isset($metas['verification_status'])) {
            $vs = sanitize_text_field((string) $metas['verification_status']);
            if (isset($enums['verification'][$vs]) && function_exists('idc_artisan_set_verification')) {
                $r = idc_artisan_set_verification($post_id, $vs, ['source' => 'admin']);
                if (is_wp_error($r)) {
                    return $r;
                }
            }
        }
        if (isset($metas['plan'])) {
            $r = ida_apply_artisan_plan($post_id, sanitize_text_field((string) $metas['plan']));
            if (is_wp_error($r)) {
                return $r;
            }
        }
        // _idc_siret_verified n'est jamais écrit ici : seule la logique SIRET le pose.
    }

    // Taxonomies.
    if (array_key_exists('metier', $body) && is_array($body['metier'])) {
        wp_set_object_terms($post_id, array_map('intval', $body['metier']), 'metier');
    }
    if ($post_type === 'post' && array_key_exists('categories', $body) && is_array($body['categories'])) {
        wp_set_object_terms($post_id, array_map('intval', $body['categories']), 'category');
    }

    // SEO Yoast.
    if (!empty($body['yoast']) && is_array($body['yoast'])) {
        if (array_key_exists('title', $body['yoast'])) {
            update_post_meta($post_id, '_yoast_wpseo_title', sanitize_text_field((string) $body['yoast']['title']));
        }
        if (array_key_exists('description', $body['yoast'])) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', sanitize_textarea_field((string) $body['yoast']['description']));
        }
    }

    return true;
}

/** POST /item/{type}/{id} */
function ida_rest_item_save(WP_REST_Request $req)
{
    $type      = (string) $req['type'];
    $post_type = ida_post_type($type);
    $post      = get_post((int) $req['id']);
    if (!$post_type || !$post || $post->post_type !== $post_type) {
        return ida_error('Élément introuvable', 404);
    }
    if (!ida_can_edit_object($post)) {
        return ida_error('Accès refusé à cet élément', 403);
    }
    $result = ida_apply_item_payload($type, $post->ID, (array) $req->get_json_params());
    if (is_wp_error($result)) {
        return $result;
    }
    return ['ok' => true, 'id' => $post->ID, 'item' => ida_rest_item_get($req)];
}

/** POST /item/{type} — création. */
function ida_rest_item_create(WP_REST_Request $req)
{
    $type      = (string) $req['type'];
    $post_type = ida_post_type($type);
    if (!$post_type) {
        return ida_error('Type inconnu', 404);
    }
    $body = (array) $req->get_json_params();

    $post_id = wp_insert_post(wp_slash([
        'post_type'   => $post_type,
        'post_status' => 'draft',
        'post_title'  => sanitize_text_field((string) ($body['title'] ?? 'Nouveau')),
    ]), true);
    if (is_wp_error($post_id)) {
        return $post_id;
    }

    // Référence automatique pour les demandes créées à la main (format info-devis-core).
    if ($type === 'demande' && empty($body['metas']['reference'])) {
        $body['metas']['reference'] = function_exists('idc_demande_new_reference') ? idc_demande_new_reference()
            : 'DV' . date_i18n('ymd') . '-' . strtoupper(wp_generate_password(4, false, false));
        $body['metas']['status'] = $body['metas']['status'] ?? 'pending';
    }

    $result = ida_apply_item_payload($type, $post_id, $body);
    if (is_wp_error($result)) {
        return $result;
    }
    return ['ok' => true, 'id' => $post_id];
}

/** POST /item/{type}/{id}/action — trash, restore, duplicate, status, verify, suspend… */
function ida_rest_item_action(WP_REST_Request $req)
{
    $type      = (string) $req['type'];
    $post_type = ida_post_type($type);
    $post      = get_post((int) $req['id']);
    if (!$post_type || !$post || $post->post_type !== $post_type) {
        return ida_error('Élément introuvable', 404);
    }

    if (!ida_can_edit_object($post)) {
        return ida_error('Accès refusé à cet élément', 403);
    }
    $body   = (array) $req->get_json_params();
    $action = (string) ($body['action'] ?? '');
    $value  = (string) ($body['value'] ?? '');
    $enums  = ida_enums();

    switch ($action) {
        case 'trash':
            wp_trash_post($post->ID);
            return ['ok' => true];

        case 'restore':
            wp_untrash_post($post->ID);
            return ['ok' => true];

        case 'publish':
            // LOT5 : publier une fiche artisan = la valider (invariant « publiée ⇔ validée »).
            // La voie officielle pose le badge, publie et déclenche l'email artisan_valide.
            if ($post->post_type === 'artisan' && function_exists('idc_artisan_set_verification')) {
                $r = idc_artisan_set_verification($post->ID, 'validated', ['source' => 'admin']);
                if (is_wp_error($r)) {
                    return $r;
                }
                if (get_post_status($post->ID) !== 'publish') {
                    wp_update_post(['ID' => $post->ID, 'post_status' => 'publish']); // déjà « validated » mais dépubliée
                }
                return ['ok' => true];
            }
            wp_update_post(['ID' => $post->ID, 'post_status' => 'publish']);
            return ['ok' => true];

        case 'draft':
        case 'suspend':
            wp_update_post(['ID' => $post->ID, 'post_status' => 'draft']);
            return ['ok' => true];

        case 'duplicate':
            $new_id = wp_insert_post(wp_slash([
                'post_type'    => $post->post_type,
                'post_status'  => 'draft',
                'post_title'   => $post->post_title . ' (copie)',
                'post_content' => $post->post_content,
                'post_excerpt' => $post->post_excerpt,
            ]), true);
            if (is_wp_error($new_id)) {
                return $new_id;
            }
            // LOT3 : ne jamais dupliquer les liens de compte, l'état de vérification,
            // les données Stripe ni les verrous d'édition (une copie n'est pas le compte).
            // LOT5 : ni l'historique métier (référence unique, artisans notifiés, réponses
            // des artisans, signature, relances, rappels, alertes, score, SIRET en attente).
            $skip = ['_idc_user_id', '_idc_client_user_id', '_idc_siret_verified', '_idc_verification_status',
                     '_idc_rating_avg', '_idc_rating_count', '_idc_rating_distribution', '_edit_lock', '_edit_last',
                     '_idc_reference', '_idc_artisans_notifies', '_idc_signed_at', '_idc_signature_hash', '_idc_relances',
                     '_idc_relance_at', '_idc_alerte_bloquee', '_idc_rappel_envoye', '_idc_avis_demande', '_idc_artisan_notified',
                     '_idc_profil_score', '_idc_profil_rappel_at', '_idc_siret_checked', '_idc_siret_pending_check',
                     '_idc_siret_last_error', '_idc_verified_at', '_idc_user_deleted_at', '_idc_no_match', '_idc_vues'];
            foreach (get_post_meta($post->ID) as $key => $values) {
                if (in_array($key, $skip, true) || str_starts_with($key, '_idc_stripe') || str_starts_with($key, '_idc_lead_status_')) {
                    continue;
                }
                foreach ($values as $v) {
                    add_post_meta($new_id, $key, maybe_unserialize($v));
                }
            }
            if ($post->post_type === 'demande_devis') {
                update_post_meta($new_id, '_idc_reference', function_exists('idc_demande_new_reference') ? idc_demande_new_reference()
                    : 'DV' . date_i18n('ymd') . '-' . strtoupper(wp_generate_password(4, false, false)));
                update_post_meta($new_id, '_idc_status', 'pending');
            }
            foreach (get_object_taxonomies($post->post_type) as $tax) {
                $terms = wp_get_object_terms($post->ID, $tax, ['fields' => 'ids']);
                if ($terms && !is_wp_error($terms)) {
                    wp_set_object_terms($new_id, $terms, $tax);
                }
            }
            if ($thumb = get_post_thumbnail_id($post)) {
                set_post_thumbnail($new_id, $thumb);
            }
            return ['ok' => true, 'id' => $new_id];

        case 'demande_status': // Kanban — LOT5 : voie officielle unique (invariants + journal)
            if (!isset($enums['demande_status'][$value])) {
                return ida_error('Statut invalide');
            }
            if (function_exists('idc_demande_set_status')) {
                $r = idc_demande_set_status($post->ID, $value, ['source' => 'admin']);
                return is_wp_error($r) ? $r : ['ok' => true, 'status' => $value];
            }
            update_post_meta($post->ID, '_idc_status', $value);
            return ['ok' => true, 'status' => $value];

        case 'avis_status':
            if (!isset($enums['avis_status'][$value])) {
                return ida_error('Statut invalide');
            }
            if (!function_exists('idc_avis_set_status')) {
                return ida_error('Module avis indisponible', 500);
            }
            $r = idc_avis_set_status($post->ID, $value, ['source' => 'admin']);
            return is_wp_error($r) ? $r : ['ok' => true, 'status' => $value];

        case 'verify': // Vérification artisan (voie officielle unique)
            if (!isset($enums['verification'][$value])) {
                return ida_error('Statut invalide');
            }
            if (!function_exists('idc_artisan_set_verification')) {
                return ida_error('Module vérification indisponible', 500);
            }
            $r = idc_artisan_set_verification($post->ID, $value, ['source' => 'admin']);
            return is_wp_error($r) ? $r : ['ok' => true, 'status' => $value];

        case 'rdv_status': // Voie officielle unique (transitions + notifications)
            if (!isset($enums['rdv_status'][$value])) {
                return ida_error('Statut invalide');
            }
            if (!function_exists('idc_rdv_set_status')) {
                return ida_error('Module RDV indisponible', 500);
            }
            $r = idc_rdv_set_status($post->ID, $value, ['source' => 'admin']);
            return is_wp_error($r) ? $r : ['ok' => true, 'status' => $value];
    }

    return ida_error('Action inconnue : ' . $action);
}
