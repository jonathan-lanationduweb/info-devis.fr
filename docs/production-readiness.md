# Production Readiness — GO / NO-GO — InfoDevis

Date : 31/08/2026 · Audit pré-production (aucun déploiement effectué).
Légende état : 🟢 GREEN (prêt) · 🟡 YELLOW (à faire au déploiement / non bloquant) · 🔴 RED (bloquant).

| Sujet | État | Criticité | Action | Bloquant prod ? | Preuve |
|---|---|---|---|---|---|
| Sauvegarde / point de restauration | 🟢 | — | Point daté créé hors web-root (DB+fichiers+config) | Non | `C:\wabk…\preprod-2026-08-31` (24 Mo) |
| `.git` exposé en HTTP | 🟢 | P0 | **Corrigé** : `.htaccess` → `.git` 404 ; ne pas déployer `.git` | Non (corrigé) | curl `.git/config` → 404 |
| Listing répertoires / docs / readme exposés | 🟢 | P1 | **Corrigé** : `Options -Indexes`, `docs/` 404, readme/license 403 | Non (corrigé) | curl 403/404 |
| Secrets (Stripe/SMTP/salts) | 🟢 | P0 | Uniquement en `wp-config`/`.env`, jamais en git/JS/HTML/logs | Non | Audit secrets (0 fuite) |
| wp-config / .env / backups / .sql non accessibles | 🟢 | P0 | 403/404 confirmés | Non | curl |
| En-têtes sécurité (nosniff, X-Frame, Referrer, Permissions) | 🟢 | P1 | Présents front + **désormais wp-admin** | Non | curl headers |
| CSP minimale + HSTS | 🟢 | P1 | **Ajoutés** : CSP `frame-ancestors/base-uri/object-src`, HSTS si HTTPS. CSP complète (script/style-src) = action deploy à tester | Non | curl `Content-Security-Policy` |
| Rôles / capacités | 🟢 | P1 | `gestionnaire` bien délimité, `idc_manage` ciblé, pas de cap trop large | Non | Audit rôles |
| REST : auth + webhook signé | 🟢 | P0 | Toutes routes admin = `idc_manage` ; webhook HMAC + idempotence | Non | Audit REST |
| Lien dashboard Stripe `/test/` en dur | 🟢 | P1 | **Corrigé** : conditionnel au mode | Non (corrigé) | rest-settings.php |
| **Stripe LIVE (clés, price IDs, webhook)** | 🔴 | P0 | Encore en **TEST** ; `.env` prod Stripe **vide** ; créer produits/price/webhook LIVE | **OUI** | Audit Stripe |
| **SMTP prod (envoi réel)** | 🔴 | P0 | Local = **Mailtrap sandbox** (rien ne part) ; `.env` SMTP vide ; publier SPF/DKIM/DMARC | **OUI** | Audit SMTP |
| Cron système en prod | 🟡 | P1 | `DISABLE_WP_CRON=true` **ajouté** ; crontab à créer côté hébergeur | Au déploiement | `wp-config-prod.php` |
| Sauvegardes prod (chemin + test restauration) | 🟡 | P1 | `IDC_BACKUPS_DIR` **ajouté** (hors web-root) ; tester une restauration réelle | Au déploiement | `wp-config-prod.php` |
| Indexation (`blog_public`) | 🟡 | P0-deploy | Actuellement 1 ; **interrupteur d'ouverture** à confirmer au go-live ; noindex conditionnel sur pages privées OK | Au déploiement | seo.php + option |
| SEO (Yoast, sitemap, robots, 301) | 🟡 | P1 | Yoast v28 OK ; assistant identité + sitemap Search Console + 301 `plan-redirections.csv` + table `_idc_legacy_id` | Au déploiement | Audit SEO |
| RGPD — consentements formulaires | 🟢 | P1 | required, non pré-cochés, marketing séparé, horodatés | Non | Audit RGPD |
| RGPD — bannière cookies analytics pré-cochée | 🟢 | P2 | **Corrigé** : case analytics décochée par défaut | Non (corrigé) | cookie-consent.php |
| RGPD — pages légales (contenu) | 🟡 | P1 | Slugs présents ; placeholders `[À compléter]` + incohérence cookies ; **contenu à rédiger** (voir liste dédiée) | Décision humaine | Audit RGPD |
| RGPD — export données métier | 🟢 | P1 | **Ajouté** : exporteur `wp_privacy_personal_data_exporters` (profil, fiche, demandes, RDV, avis, messages, notifs, abonnement ; jamais de secret) | Non | Test RGPD OK |
| RGPD — effacement / anonymisation | 🟢 | P1 | **Ajouté** : effaceur (anonymise demandes/avis/RDV/messages, supprime notifs/PII, conserve consentement+facturation) | Non | Test RGPD OK |
| RGPD — suppression / fermeture de compte | 🟢 | P1 | **Ajouté** : self-service client/artisan (nonce + mot de passe + confirmation), garde abonnement Stripe actif | Non | Test RGPD OK |
| RGPD — rétention `idv_email_logs` | 🟢 | P1 | **Corrigé** : rétention 30 j + scrub PII à 30 j (corps/en-têtes/destinataire), cron existant réutilisé | Non | email-logs.php |
| CDN Font Awesome | 🟢 | P1 | **Auto-hébergé** (CSS + 3 webfonts locaux, plus d'appel cdnjs) | Non | curl (0 cdnjs) |
| Images externes (Unsplash/Google) | 🟢 | P1 | **Rapatriées** : 32 images Unsplash servies → locales ; visuels inscription → assets locaux ; 0 image externe rendue | Non | curl (0 unsplash) |
| CDN Material Symbols (Google Fonts) | 🟡 | P2 | Conservé (Google) : police à ligatures de 4 Mo non subsettable sans tooling de build — auto-héberger via glyphhanger/fonttools au build | Au déploiement / décision | Audit deps |
| Image 1,8 Mo (cover Germain Roux) | 🟡 | P2 | PNG `219d856…` = **cover de la fiche démo « Germain Roux S.A. » (`_idc_cover_url`)**, PAS orpheline → NE PAS supprimer. À optimiser (WebP/resize) **si la fiche est conservée**, sinon partira avec le compte `artisan` | Décision humaine | Vérif `_idc_cover_url` |
| Accessibilité — labels page-devis | 🟢 | P2 | **Corrigé** : `for`/`id` sur 7 champs | Non (corrigé) | page-devis.php |
| Performances (gzip, cache, image 1,8 Mo, WebP) | 🟡 | P1 | Activer gzip/brotli + cache ; optimiser la grosse image ; 0 WebP | Au déploiement | Mesures curl |
| Dépendances (WP 7.0.1, Yoast 28, thème, node_modules, hello.php) | 🟡 | P1 | Vérifier correctifs WP à jour ; ne pas déployer `node_modules` ; supprimer `hello.php`/thèmes inutiles | Au déploiement | Audit deps |
| Données de test | 🟢 | P1 | **Nettoyage terminé** : comptes de test `@example.com` + `varcos`/`admin`/`corlios` supprimés (articles admin réattribués à jonathan ; 2 demandes seed de corlios supprimées). 0 orphelin. Restent volontairement **2 profils démo** (artisan/Germain Roux, vermont/targareyn) + `jonathan`. wp_users=3 | Aucune (2 démo conservés par choix) | `preproduction-account-cleanup.md` |
| Debug/logs | 🟢 | P1 | `WP_DEBUG=false` ; `debug.log` absent ; logs custom sans secret. Prod : `WP_DEBUG_LOG` hors web-root (ajouté) | Non | Inventaire |
| Liens/formulaires/404 | 🟢 | P1 | 0 lien interne cassé, 0 `href="#"`, 404.php OK | Non | Audit + curl 404 |

## Mise à jour du 31/08/2026 (lot RGPD & assets)

Passés en 🟢 : export RGPD, effacement/anonymisation, suppression/fermeture de compte self-service, rétention emails 30 j + scrub PII, Font Awesome auto-hébergé, images Unsplash/Google rapatriées en local (0 image externe rendue), case cookies analytics décochée. Restent en 🟡 (décisions humaines / déploiement) : contenu des pages légales, comptes & données de test, Material Symbols (Google Fonts, subsetting au build), image orpheline 1,8 Mo, CSS/JS (voir ci-dessous). Restent en 🔴 (activation au déploiement) : Stripe LIVE, SMTP réel.

## Mise à jour du 31/08/2026 (lot final préparatoire)

Exécuté : **nettoyage des données de recette** (3 comptes de test + entités + 9 demandes + journaux). Vérifié : l'image 1,8 Mo **n'est pas orpheline** (cover de la fiche démo Germain Roux) → conservée. Décidé : **Material Symbols reste sur Google Fonts** (police à ligatures de 4 Mo non subsettable proprement avec les outils locaux — `subset-font` ne réduit pas, fonttools absent) — dernier appel externe volontairement maintenu jusqu'au build de prod. Amélioration RGPD : à l'effacement d'un artisan, les **réalisations sont dépubliées avec la fiche** (cohérence, réversible). Cookies : audit confirmé (GA4 non configuré → aucun cookie tiers ; Consent Mode v2 « refusé » par défaut ; bandeau cohérent).

Documents produits ce lot : `legal-information-required.md`, `rgpd-data-retention.md`, `rgpd-avis-realisations.md`, table de décision des 5 comptes (`preproduction-account-cleanup.md`).

**Bilan des conditions restantes :**
- **Technique local : 🟢 GREEN** — plus aucune action de code requise.
- **Reste humain** : contenu des pages légales (`legal-information-required.md`) ; validation des durées de conservation RGPD (`rgpd-data-retention.md`) et du sort avis/réalisations/médias (`rgpd-avis-realisations.md`) ; décision ultérieure sur le contenu initial de production (les 2 profils de démo Germain Roux/targareyn sont conservés en attendant). *Nettoyage des comptes de test : terminé.*
- **Reste jour du déploiement** : Stripe LIVE, SMTP/Brevo + DNS email (SPF/DKIM/DMARC), cron système, backups prod (+ test restauration), HTTPS, cache/gzip, indexation (`blog_public`), sitemap. Optionnel build : Material Symbols auto-hébergé, purge/minif Tailwind, chargement conditionnel CSS/JS.

## Conclusion

**Statut global : READY WITH CONDITIONS.**

Le site est **techniquement sain et sécurisé** en l'état local : code propre (URLs dynamiques), secrets bien isolés, REST verrouillé, sécurité durcie (headers, `.git`/docs/listing bloqués), automatisations et Stripe/emails fonctionnels en TEST, données de recette nettoyées, RGPD technique complet. Aucun bloquant *de code* ne subsiste.

Les **2 seuls RED sont des activations de production**, normales et attendues à ce stade :
1. **Stripe LIVE** (clés/price/webhook + `.env` à remplir) — les paiements réels ne fonctionnent pas tant que ce n'est pas fait.
2. **SMTP réel** (remplacer Mailtrap + SPF/DKIM/DMARC) — aucun email ne part réellement tant que ce n'est pas fait.

Ce ne sont pas des défauts à corriger dans le code, mais des étapes de bascule à réaliser **le jour du déploiement** (voir `production-deployment-plan.md`). Une fois ces deux points activés et testés, + les décisions humaines tranchées (pages légales, nettoyage données de test, indexation), le site passe **READY**.
