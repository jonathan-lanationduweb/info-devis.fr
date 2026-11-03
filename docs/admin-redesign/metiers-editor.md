# Gestion des métiers (visibilité & apparence)

Écran **Site → Métiers** (`#/metiers`, `assets/js/views/content.js` → `viewMetiers`). La taxonomie `metier` (hiérarchique) est la source de vérité ; ajout/modif d'un métier = opération d'administration normale, **sans code**.

## Existant réutilisé
Liste en cartes, recherche, **drag & drop** d'ordre (`_idc_order`), toggle visibilité globale (`_idc_hidden`), drawer création/édition, badge SEO. Champs : nom, description, image de couverture, icône FA, prix min/max, SEO (meta title/description).

## Ajouts de ce lot (drawer enrichi)
### Visibilité par zone (term meta `_idc_vis_{zone}`, défaut = visible)
- `site` (page métier), `annuaire`, `devis` (formulaire), `accueil` (grille), `carousel`, `filtres`.
- Masquer d'une zone **ne supprime pas** le métier. Câblé au frontend :
  - `page-devis.php` filtre par `devis` ; `page-professionnels.php` par `filtres` ; `front-page.php` (grille) par `accueil` ; carousel par `carousel`.
- Helpers : `idc_metier_visible($term_id,$zone)`, `idc_metier_visibility($term_id)`, `idc_metier_zones()`.

### Apparence sur l'accueil (overrides, term meta `_idc_home_*`)
- `home_image`, `home_accroche` (titre de carte), `home_texte`, `home_icon`.
- **Vide = héritage automatique** des données du métier (jamais de doublon). Résolu par `idc_metier_home_card()`.

## Suppression sécurisée (section 15)
`DELETE /metiers/{id}` **bloque (409)** si le métier est utilisé (artisans / demandes / guides / réalisations) et invite à le **désactiver** plutôt.

## SEO
`_idc_meta_title` / `_idc_meta_description` par métier (Yoast reste le moteur). Un nouveau métier est optimisable sans code.

## Sous-catégories / services (section 16 — décision)
La taxonomie `metier` est **déjà hiérarchique** (`hierarchical => true`) : une hiérarchie native (parent/enfant) est possible sans nouvelle architecture. **Non activée dans l'UI** ce lot (impacts à cadrer : formulaire devis, matching, SEO/URLs). → décision à prendre avant d'exposer les sous-catégories.

## REST
`GET /metiers` (rows incluent désormais `visibility` + `home_*`), `POST /metiers/{id}` (écrit visibilité + overrides + champs existants ; `image`/`home_image` en `esc_url_raw`), `POST /metiers` (création), `POST /metiers/reorder`, `DELETE /metiers/{id}` (garde).
