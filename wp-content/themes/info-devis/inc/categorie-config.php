<?php
/**
 * Données par slug des pages catégories — extraites 1:1 des vues originales
 * views/categories/slugs/{slug}.php (hero, galerie, prestations par défaut).
 * `h1` contient le HTML original (accent italique éventuel).
 */

function idv_categorie_slug_config(): array
{
    return [
        'carrelage' => [
            'kicker'   => 'Artisanat & Excellence',
            'h1'       => 'Carrelage <span class="italic text-primary">d\'Exception</span>',
            'title'    => 'Carrelage d\'Exception',
            'alt'      => 'Carrelage',
            'desc'     => 'Transformez vos espaces avec une pose millimétrée. Du grès cérame haute résistance à la faïence artisanale.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-8e1fe9f511cd7fff.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-ca9a6d6f2f016e4d.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-238c74db0f8082a2.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
            ],
            'services' => ['Pose au Sol', 'Habillage Mural', 'Faience et Mosaique'],
        ],
        'chauffage' => [
            'kicker'   => 'Excellence Thermique',
            'h1'       => 'Chauffage',
            'title'    => 'Chauffage',
            'alt'      => 'Chauffage',
            'desc'     => 'L\'art de maîtriser le climat intérieur. Des solutions d\'ingénierie avancées pour un confort absolu.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-06b6bbf216446a27.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-aa9405255c27f7c0.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Chaudieres a Condensation', 'Pompes a Chaleur', 'Planchers Rayonnants', 'Radiateurs Design'],
        ],
        'climatisation' => [
            'kicker'   => 'Maîtrise Thermique',
            'h1'       => 'Climatisation',
            'title'    => 'Climatisation',
            'alt'      => 'Climatisation',
            'desc'     => 'L\'art du confort intérieur. Des solutions invisibles, silencieuses et durables pour sublimer votre habitat.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-62c9b4ce19126d12.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Systemes Gainables', 'Splits Design', 'Etude Thermique', 'Garantie 10 Ans'],
        ],
        'demenagement-services' => [
            'kicker'   => 'Expertise Logistique',
            'h1'       => 'Déménagement &amp; Services',
            'title'    => 'Déménagement & Services',
            'alt'      => 'Déménagement & Services',
            'desc'     => 'Une transition fluide vers votre nouvel horizon. Excellence, soin du détail et sérénité absolue.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-eb34404caea027ca.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Nettoyage de Transition', 'Debarras et Valorisation', 'Mise en boite securisee', 'Garde-meuble VIP'],
        ],
        'electricite' => [
            'kicker'   => 'Artisanat de Précision',
            'h1'       => 'Électricité &amp; Domotique',
            'title'    => 'Électricité & Domotique',
            'alt'      => 'Électricité & Domotique',
            'desc'     => 'L\'art de l\'énergie intelligente pour des intérieurs d\'exception.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-68af1362f165b4d7.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-0d8244a6f3ed2421.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-813c362717ba4363.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
            ],
            'services' => ['Mise aux normes NFC 15-100', 'Depannage urgent', 'Installation domotique', 'Design d Eclairage'],
        ],
        'energies-renouvelables' => [
            'kicker'   => 'Solutions Durables',
            'h1'       => 'Énergies Renouvelables',
            'title'    => 'Énergies Renouvelables',
            'alt'      => 'Énergies Renouvelables',
            'desc'     => 'Sublimez votre habitat tout en préservant l\'environnement. Solutions haute performance pour une autonomie énergétique.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-0e89ad539c2200b6.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Photovoltaique', 'Pompes a Chaleur', 'Chauffe-eau Solaire', 'Bornes IRVE'],
        ],
        'isolation' => [
            'kicker'   => 'Expertise & Efficacité Énergétique',
            'h1'       => 'Isolation',
            'title'    => 'Isolation',
            'alt'      => 'Isolation',
            'desc'     => 'L\'art de maîtriser votre climat intérieur. Une isolation performante pour le confort et les économies.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-4687ad069c29051c.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
            ],
            'services' => ['Audit Thermique', 'Materiaux Biosources', 'Dossier Aides et Subventions', 'Garantie Decennale'],
        ],
        'jardinage' => [
            'kicker'   => 'Art & Nature',
            'h1'       => 'Jardinage',
            'title'    => 'Jardinage',
            'alt'      => 'Jardinage',
            'desc'     => 'Sublimez vos extérieurs avec une approche éditoriale du paysage. L\'excellence horticole pour des espaces d\'exception.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-29e6d1d324ab0a99.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-95c43706d8210e32.jpg',
            ],
            'services' => ['Entretien et Tonte', 'Taille Architecturale', 'Creation Paysagere'],
        ],
        'menuiserie' => [
            'kicker'   => 'L\'Art de la Matière',
            'h1'       => 'Menuiserie &amp; Agencement',
            'title'    => 'Menuiserie & Agencement',
            'alt'      => 'Menuiserie & Agencement',
            'desc'     => 'Sublimez votre habitat avec des ouvrages sur mesure alliant savoir-faire artisanal et design contemporain.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-a1fb0b7597c9a4b5.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-d0630134074f95b9.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-aa9405255c27f7c0.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
            ],
            'services' => ['Pose de fenetres', 'Portes d entree', 'Parquet', 'Escaliers sur mesure'],
        ],
        'peinture' => [
            'kicker'   => 'Direction Artistique',
            'h1'       => 'Peinture',
            'title'    => 'Peinture',
            'alt'      => 'Peinture',
            'desc'     => 'L\'art de sublimer vos espaces à travers une palette de textures exclusives et de finitions haute couture.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-173e587f9739e40c.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-595bb98934d1c9db.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
            ],
            'services' => ['Ravalement de Facade', 'Peinture Interieure', 'Effets et Matieres'],
        ],
        'plomberie' => [
            'kicker'   => 'Services Premium',
            'h1'       => 'Plomberie &amp; Sanitaire',
            'title'    => 'Plomberie & Sanitaire',
            'alt'      => 'Plomberie & Sanitaire',
            'desc'     => 'L\'excellence technique au service de votre confort. Des interventions précises et durables.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-46e7da6929cfd40b.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-04cf5e77a4da0a96.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
            ],
            'services' => ['Reparation de fuites', 'Installation sanitaire', 'Debouchage canalisations', 'Renovation salle de bain'],
        ],
        'renovation' => [
            'kicker'   => 'Excellence & Artisanat',
            'h1'       => 'Rénovation',
            'title'    => 'Rénovation',
            'alt'      => 'Rénovation',
            'desc'     => 'Transformez votre patrimoine en un chef-d\'œuvre contemporain. De la conception à la finition minutieuse.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-1687469ad7a57b2b.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Architecture d Interieur', 'Gros Oeuvre et Structure', 'Second Oeuvre et Finitions'],
        ],
        'securite-domotique' => [
            'kicker'   => 'L\'intelligence au service du confort',
            'h1'       => 'Sécurité &amp; Domotique',
            'title'    => 'Sécurité & Domotique',
            'alt'      => 'Sécurité & Domotique',
            'desc'     => 'Transformez votre habitat en sanctuaire technologique. Protection périmétrale et automatisation intuitive.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-1cf8666b93b33482.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Securite Perimetrale', 'Maison Connectee', 'Videosurveillance AI'],
        ],
        'services-b2b' => [
            'kicker'   => 'Expertise & Performance',
            'h1'       => 'Services B2B',
            'title'    => 'Services B2B',
            'alt'      => 'Services B2B',
            'desc'     => 'L\'excellence opérationnelle pour vos infrastructures professionnelles. Solutions sur mesure pour le tertiaire.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-3c21b2bad8aea524.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Nettoyage Industriel et Tertiaire', 'Infrastructure IT', 'Securite et Gardiennage', 'Maintenance Multi-technique'],
        ],
        'toiture' => [
            'kicker'   => 'Artisanat d\'Exception',
            'h1'       => 'Toiture',
            'title'    => 'Toiture',
            'alt'      => 'Toiture',
            'desc'     => 'Protégez votre patrimoine avec des solutions de couverture haut de gamme. Expertise séculaire et matériaux nobles.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-f7425a6eefde237f.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
            ],
            'services' => ['Zinguerie et Ornement', 'Reparation et Restauration', 'Ardoises et Tuiles', 'Isolation et Combles'],
        ],
        'traitement-protection' => [
            'kicker'   => 'Artisanat & Préservation',
            'h1'       => 'Traitement &amp; Protection',
            'title'    => 'Traitement & Protection',
            'alt'      => 'Traitement & Protection',
            'desc'     => 'Préservez l\'intégrité de votre patrimoine avec nos solutions expertes de traitement préventif et curatif.',
            'hero'     => IDV_THEME_URI . '/assets/images/imported/ux-4687ad069c29051c.jpg',
            'gallery'  => [
                IDV_THEME_URI . '/assets/images/imported/ux-8abbcae09f3deba6.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-939a638af5db6067.jpg',
                IDV_THEME_URI . '/assets/images/imported/ux-72b5c525e299a9fe.jpg',
            ],
            'services' => ['Hydrofugation des Facades', 'Diagnostic Thermique', 'Lutte contre les Nuisibles', 'Maitrise de l Humidite'],
        ],
    ];
}

/**
 * Top 3 artisans publiés d'un métier (équivalent getTopArtisansForCat :
 * fiches vérifiées, meilleures d'abord).
 */
function idv_categorie_top_artisans(int $term_id): array
{
    $fiches = get_posts([
        'post_type'   => 'artisan',
        'post_status' => 'publish',
        'numberposts' => 24,
        'tax_query'   => [['taxonomy' => 'metier', 'field' => 'term_id', 'terms' => $term_id]],
    ]);
    usort($fiches, function ($a, $b) {
        return (float) get_post_meta($b->ID, '_idc_rating_avg', true) <=> (float) get_post_meta($a->ID, '_idc_rating_avg', true);
    });
    return array_slice($fiches, 0, 3);
}

/** 4 autres métiers au hasard (équivalent getRelated). */
function idv_categorie_related(int $term_id): array
{
    $terms = get_terms(['taxonomy' => 'metier', 'hide_empty' => false, 'exclude' => [$term_id]]);
    if (is_wp_error($terms)) {
        return [];
    }
    shuffle($terms);
    return array_slice($terms, 0, 4);
}
