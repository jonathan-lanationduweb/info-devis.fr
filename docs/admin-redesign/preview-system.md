# Système d'aperçu partagé (Desktop / Tablette / Mobile)

Composant réutilisable : `infodevis-admin/assets/js/views/preview.js`.
- `previewPanelHtml(title)` → HTML du panneau (barre + 3 boutons device + iframe).
- `mountPreview(root, url)` → `{ refresh(url?), setUrl(url) }`. Bascule la largeur de l'iframe (Desktop 100% / Tablette 768 / Mobile 375), rafraîchit avec cache-bust.

**Objectif atteint : admin preview = frontend réel** (aucun CSS frontend recopié dans l'admin).

## Endpoint d'aperçu (info-devis-core/includes/metier-display.php)
`GET /?idc_admin_preview=carousel` — réservé `idc_manage` (403 sinon), `noindex`. Rend une page minimale (`wp_head()` + le vrai `template-parts/home-carousel.php` + `wp_footer()`).

**Aperçu des modifications NON enregistrées** : le filtre `idc_carousel_settings` lit un transient `idc_carousel_preview_{user_id}` déposé par `POST /home/carousel` avec `preview:1` (TTL 300 s). L'aperçu force `active=1`.

## Extensibilité
Le même patron (endpoint `?idc_admin_preview={section}` + `mountPreview`) est prévu pour les futurs éditeurs (accueil, fiche artisan, professionnels…). CSS : `.ida-preview*` dans `assets/css/admin.css`.
