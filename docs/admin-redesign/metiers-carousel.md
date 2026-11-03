# Carousel métiers de l'accueil

**Principe fondamental** : le carousel est une **COMPOSITION** des métiers réels (taxonomie `metier`), jamais une copie. La taxonomie reste la seule source de vérité ; le carousel ne stocke que sélection + ordre + réglages d'affichage.

## Écran admin
InfoDevis Admin → **Site → Carousel métiers** (`#/site/carousel`, `assets/js/views/carousel.js`).

- **Activation** : switch (désactivé par défaut → l'accueil garde sa grille « Nos expertises »).
- **Section** : surtitre, titre, sous-titre, libellé + lien du bouton.
- **Composition** : liste ordonnée des métiers, **drag & drop** + monter/descendre + retirer + « Ajouter un métier » (n'affiche que les métiers non déjà présents, refus des doublons). Vide = tous les métiers éligibles (visibilité « carousel ») dans l'ordre défini dans Métiers.
- **Réglages d'affichage** : cartes desktop/tablette/mobile, espacement, flèches, pagination, autoplay (+ vitesse), boucle, swipe.
- **Aperçu en direct** (Desktop/Tablette/Mobile) : vrai rendu frontend ; bouton « Aperçu (non enregistré) » prévisualise les modifications avant sauvegarde.
- Enregistrer / Restaurer les valeurs par défaut.

## Stockage
- Réglages + sélection : **une option** `idc_home_carousel` (défauts : `idc_carousel_defaults()`). La sélection = tableau de **slugs** de métiers réels (validés existants, dédupliqués).
- Aucune donnée de métier dupliquée.

## Rendu frontend
- `themes/info-devis/template-parts/home-carousel.php` — markup + CSS + JS **autonomes** (réutilisés tels quels par l'aperçu). Carousel vanilla, sans dépendance (flèches, dots, autoplay, boucle, swipe tactile, clavier, responsive via CSS variables `--cds/--ctb/--cmb`).
- Inclus dans `front-page.php` après « Nos expertises », rendu **uniquement** si actif ET au moins un métier éligible.
- Données de chaque carte via `idc_metier_home_card()` : nom (ou accroche override), image (override → `_idc_image` → cover local), icône, texte, **URL auto** (`home_url('/categorie/{slug}/')`).

## Fonctions clés (info-devis-core/includes/metier-display.php)
`idc_carousel_settings()` (filtrable, pour l'aperçu), `idc_carousel_metiers()` (composition), `idc_carousel_defaults()`, `idc_metier_home_card()`.

## REST (idc/v1/admin)
`GET /home/carousel` (settings + defaults + available) · `POST /home/carousel` (validé ; `preview:1` → transient d'aperçu au lieu d'enregistrer). Permission `idc_manage`.

## Tests (validés)
Sélection [plomberie, electricite, peinture] → 3 cartes dans l'ordre ; masquage carousel d'un métier → retiré ; sélection vide → 18 métiers ; aperçu non enregistré via transient ; anon sur `?idc_admin_preview=carousel` → 403 ; carousel off → accueil inchangé.
