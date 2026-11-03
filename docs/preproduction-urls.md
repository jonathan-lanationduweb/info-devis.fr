# Pré-production — URLs locales & remplacement au déploiement

Date : 31/08/2026 · Domaine local : `info-devis.local` → cible prod : `https://info-devis.fr`

## Résumé

Le code est **propre** : aucune URL `info-devis.local`, `localhost`, `127.0.0.1` ni chemin `C:\wamp64` codés en dur dans les plugins custom ou le thème. Toutes les URLs internes passent par `home_url()` / `site_url()` / `get_permalink()` (263 occurrences). La bascule de domaine se fait donc par les **options WordPress** + un **search-replace SQL** classique, pas par des modifications de code.

## Classement des occurrences

### NORMAL_LOCAL — rien à changer dans le code
- `home_url()` / `site_url()` partout (redirections `wp_safe_redirect`, emails, liens). Se met à jour automatiquement dès que `WP_HOME`/`WP_SITEURL` = `https://info-devis.fr`.
- Namespaces SVG `http://www.w3.org/2000/svg`, commentaires d'exemple (`app-shell.php:3`).
- APIs légitimes en `https://` : `api.stripe.com`, `recherche-entreprises.api.gouv.fr`, `schema.org`, Google Tag Manager (après consentement).

### À_REMPLACER_AU_DÉPLOIEMENT — données en base (pas de code)
Search-replace **sérialisation-safe** (WP-CLI `wp search-replace` ou plugin Better Search Replace) sur la base importée :
```
wp search-replace 'http://info-devis.local' 'https://info-devis.fr' --all-tables --precise --skip-columns=guid
```
- `wp_options` : `home`, `siteurl`.
- Contenus (`wp_posts.post_content`), métas, widgets, réglages Yoast pouvant contenir l'URL locale.
- **Ne pas** réécrire les `guid` (identifiants historiques des articles).

### BUG_REEL — corrigé pendant l'audit
- `infodevis-admin/includes/rest-settings.php` : le lien « client Stripe » du back-office contenait `/test/` en dur → en mode LIVE il aurait pointé vers le dashboard TEST. **Corrigé** : segment `test/` désormais conditionnel au mode réel (préfixe `sk_test_`). ✅

### HISTORIQUE / DÉCISION HUMAINE
- **Images externes hotlinkées** (dépendance + licence + RGPD) — à rapatrier en local avant ouverture publique :
  - ~76 images `images.unsplash.com` (thème `inc/categorie-config.php` + quelques templates catégorie, en fallback).
  - Avatars `lh3.googleusercontent.com` (placeholders maquette dans `page-inscription.php:15-16`).
  - Fallback `images.pexels.com` (`inc/category_images.php`) — utilisé seulement si le `cover.*` local manque.
- **Fonts/CDN externes** (`functions.php`) : Material Symbols (`fonts.googleapis.com`) et Font Awesome (`cdnjs.cloudflare.com`) — à auto-héberger (perf + RGPD), le reste des polices est déjà local.
- `page-contact.php` : embed OpenStreetMap + coordonnées 75011 Paris en dur (cohérent avec l'adresse par défaut ; à revoir si l'adit change via les options).
- `docs/*` : nombreuses références à l'environnement local — **normal** (documentation), mais `docs/` est désormais bloqué en HTTP (`.htaccess`) et ne doit pas être déployé publiquement.

## Redirections 301 historiques (déjà planifiées : `docs/plan-redirections.csv`)
À implémenter au déploiement (plugin Redirection / Yoast Premium / `.htaccess`) :
`/metiers→/trouver-un-artisan/`, `/devis→/demande-de-devis/`, `/blog→/blog-actualites/`, `/login→/connexion/`, `/register→/inscription/`, `/dashboard→/espace-membre/`, `/abonnement→/tarifs-pro/`, `/sitemap.xml→/sitemap_index.xml`.
**Point d'attention** : `/artisan/{id}→/artisan/{slug}/` nécessite une table de correspondance à générer depuis la méta `_idc_legacy_id` avant la prod.
Le webhook Stripe n'est pas une 301 : le reconfigurer côté Stripe vers `https://info-devis.fr/wp-json/idc/v1/stripe-webhook`.
