<?php
/**
 * Info Devis Core — présentation & visibilité des métiers.
 *
 * La taxonomie `metier` reste la SEULE source de vérité. Ce module n'ajoute que
 * des réglages de présentation (term meta + une option pour le carousel) :
 *  - visibilité par zone (site, annuaire, devis, accueil, carousel, filtres) ;
 *  - overrides d'apparence sur l'accueil (image / accroche / texte / icône) —
 *    vides = héritage automatique des données du métier ;
 *  - carousel d'accueil = COMPOSITION (sélection + ordre + réglages) des métiers
 *    réels, jamais une copie.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------------------------------------------------------------------- */
/*  Visibilité par zone                                                    */
/* ---------------------------------------------------------------------- */

/** Zones de visibilité d'un métier (clé => libellé). Toutes ON par défaut. */
function idc_metier_zones(): array
{
    return [
        'site'      => 'Visible sur le site (page métier)',
        'annuaire'  => 'Visible dans l\'annuaire',
        'devis'     => 'Proposé dans le formulaire de devis',
        'accueil'   => 'Affiché sur l\'accueil',
        'carousel'  => 'Éligible au carousel d\'accueil',
        'filtres'   => 'Disponible dans les filtres',
    ];
}

/** Un métier est-il visible dans une zone donnée ? (défaut : oui). */
function idc_metier_visible(int $term_id, string $zone): bool
{
    $v = get_term_meta($term_id, '_idc_vis_' . $zone, true);
    return $v === '' ? true : ($v === '1');
}

/** Tableau des drapeaux de visibilité d'un métier (pour l'admin). */
function idc_metier_visibility(int $term_id): array
{
    $out = [];
    foreach (array_keys(idc_metier_zones()) as $zone) {
        $out[$zone] = idc_metier_visible($term_id, $zone);
    }
    return $out;
}

/* ---------------------------------------------------------------------- */
/*  Apparence accueil (overrides avec héritage)                            */
/* ---------------------------------------------------------------------- */

/**
 * Données d'affichage d'un métier pour l'accueil/carousel : override si présent,
 * sinon héritage automatique du métier (jamais de duplication).
 *
 * @return array{name,url,image,icon_html,accroche,texte,overridden:bool}
 */
function idc_metier_home_card(WP_Term $term): array
{
    $tid = (int) $term->term_id;
    $img_override = (string) get_term_meta($tid, '_idc_home_image', true);
    $image = $img_override ?: (string) get_term_meta($tid, '_idc_image', true);
    if (!$image && function_exists('idv_category_images')) {
        $imgs  = idv_category_images();
        $image = $imgs[$term->slug] ?? '';
    }
    $accroche = (string) get_term_meta($tid, '_idc_home_accroche', true);
    $texte    = (string) get_term_meta($tid, '_idc_home_texte', true) ?: (string) $term->description;
    $icon     = (string) get_term_meta($tid, '_idc_home_icon', true) ?: (string) get_term_meta($tid, '_idc_icon', true);
    $override = (bool) ($img_override || get_term_meta($tid, '_idc_home_accroche', true) || get_term_meta($tid, '_idc_home_texte', true) || get_term_meta($tid, '_idc_home_icon', true));

    return [
        'id'        => $tid,
        'slug'      => $term->slug,
        'name'      => $accroche ?: $term->name,       // accroche = titre affiché si fourni
        'title'     => $term->name,
        'url'       => home_url('/categorie/' . $term->slug . '/'),
        'image'     => $image,
        'icon'      => $icon,
        'texte'     => $texte,
        'overridden' => $override,
    ];
}

/* ---------------------------------------------------------------------- */
/*  Carousel d'accueil (option idc_home_carousel)                          */
/* ---------------------------------------------------------------------- */

function idc_carousel_defaults(): array
{
    return [
        // Section
        'active'   => 0,               // désactivé par défaut (n'altère pas l'accueil existant)
        'kicker'   => 'Nos métiers',
        'title'    => 'Trouvez le bon artisan, métier par métier',
        'subtitle' => '',
        'cta_label' => 'Voir tous les métiers',
        'cta_url'   => '/professionnels/',
        // Sélection (slugs de métiers, dans l'ordre). Vide = tous les métiers
        // éligibles (_idc_vis_carousel), ordonnés par _idc_order.
        'metiers'  => [],
        // Réglages d'affichage
        'cards_desktop' => 4,
        'cards_tablet'  => 2,
        'cards_mobile'  => 1,
        'gap'           => 24,
        'arrows'        => 1,
        'pagination'    => 1,
        'autoplay'      => 0,
        'autoplay_speed' => 5000,
        'loop'          => 1,
        'swipe'         => 1,
    ];
}

function idc_carousel_settings(): array
{
    $saved = get_option('idc_home_carousel', []);
    $settings = array_merge(idc_carousel_defaults(), is_array($saved) ? $saved : []);
    // Filtre : permet à l'aperçu admin d'injecter des réglages non enregistrés.
    return apply_filters('idc_carousel_settings', $settings);
}

/* ---------------------------------------------------------------------- */
/*  Aperçu admin (rendu réel, y compris modifications non enregistrées)    */
/* ---------------------------------------------------------------------- */
add_action('template_redirect', static function (): void {
    if (empty($_GET['idc_admin_preview'])) {
        return;
    }
    if (!current_user_can('idc_manage')) {
        status_header(403);
        wp_die('Accès réservé aux gestionnaires.', 'Aperçu', ['response' => 403]);
    }
    $what = sanitize_key((string) $_GET['idc_admin_preview']);
    if ($what !== 'carousel') {
        return;
    }
    // Réglages en attente (transient déposé par l'admin) → aperçu avant enregistrement.
    $pending = get_transient('idc_carousel_preview_' . get_current_user_id());
    add_filter('idc_carousel_settings', static function (array $s) use ($pending): array {
        if (is_array($pending)) {
            $s = array_merge($s, $pending);
        }
        $s['active'] = 1; // toujours afficher dans l'aperçu
        return $s;
    });

    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    wp_head();
    echo '</head><body class="idc-preview" style="margin:0;background:#faf9f8;">';
    if (!idc_carousel_metiers()) {
        echo '<div style="padding:3rem;text-align:center;color:#6b7280;font-family:sans-serif;">Aucun métier éligible au carousel pour le moment.</div>';
    } else {
        get_template_part('template-parts/home-carousel');
    }
    wp_footer();
    echo '</body></html>';
    exit;
}, 1);

/**
 * Métiers composant le carousel (objets de carte prêts à afficher).
 * Composition des métiers RÉELS : sélection (si définie) filtrée par visibilité
 * carousel, sinon tous les métiers éligibles ordonnés par _idc_order.
 *
 * @return array<int,array> cartes issues de idc_metier_home_card()
 */
function idc_carousel_metiers(): array
{
    $settings = idc_carousel_settings();
    $selection = array_values(array_filter(array_map('sanitize_title', (array) ($settings['metiers'] ?? []))));

    if ($selection) {
        $terms = [];
        foreach ($selection as $slug) {
            $t = get_term_by('slug', $slug, 'metier');
            if ($t && !is_wp_error($t) && idc_metier_visible((int) $t->term_id, 'carousel')) {
                $terms[] = $t;
            }
        }
    } else {
        $all = function_exists('ida_get_metiers_ordered')
            ? ida_get_metiers_ordered()
            : (get_terms(['taxonomy' => 'metier', 'hide_empty' => false, 'parent' => 0]) ?: []);
        $terms = array_filter(is_array($all) ? $all : [], static fn($t) => idc_metier_visible((int) $t->term_id, 'carousel'));
    }

    return array_map('idc_metier_home_card', array_values($terms));
}
