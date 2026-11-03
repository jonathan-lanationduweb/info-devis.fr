# LOT1 — Dette technique et problèmes constatés

**Date :** 3 novembre 2026 · Chaque point est **constaté** (preuve indiquée), classé par gravité et rattaché au lot qui le traitera. Aucune correction n'a été appliquée dans ce lot.

Gravité : 🔴 critique (bloque la production ou expose des données) · 🟠 élevée · 🟡 moyenne · 🟢 faible / hygiène.

## A. Versioning et traçabilité

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| A1 | 🔴 | **75 chemins non committés** (41 fichiers modifiés, +1 873/−341 lignes ; 34 nouveaux fichiers) : tout le travail depuis le 24/07/2026 (automatisations, Stripe, RGPD, carousel, simplification admin) n'existe que sur ce poste. Perte possible, aucune revue, chronologie du mémoire non prouvable par Git. | `git status --porcelain` (75), `git log -1` = 2026-07-24 | décision immédiate (voir fin) |
| A2 | 🟡 | Dépôt unique portant deux projets (branche `main` = ancienne appli, `wordpress` = site) : risque de confusion, `.gitignore` différents | `git log origin/main` | LOT11 (documenter), LOT12 |
| A3 | 🟡 | Avertissements LF→CRLF sur 41 fichiers (pas de `.gitattributes`) | `git diff --stat` | LOT11 |
| A4 | 🟢 | Pas de tags/versions Git alors que les en-têtes portent des versions (core 0.3.0, admin 1.1.0/1.3.0, thème 1.4.0, SW `idv-v1.3.0`) | en-têtes | LOT11 |

## B. Secrets et fichiers sensibles

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| B1 | 🔴 → ✅ corrigé 03/11 (V-001) | `wp-content/themes/info-devis/.vscode/github-accounts.json` **était servi en HTTP (200)** ; contenait `email`, `username`, `accountId` ; `sessionId` **vide** et `authenticated=false` (aucun jeton actif). Déplacé hors racine web ; fichiers cachés → 404 ; `.vscode/` ignoré par Git. | `curl` → 404 après correction | registre `docs/securite/vulnerabilites-et-corrections.md` |
| B2 | 🟠 | Identifiants SMTP (Mailtrap sandbox) et clés Stripe **test** en dur dans `wp-config.php` local ; l'ancienne appli garde un `.env` (OAuth Google, Stripe test) sur disque et le README historique des identifiants de démo (servi `200` sur `localhost/info-devis/README.md`). Toutes ces valeurs sont à considérer compromises → **rotation avant toute production** (déjà recommandé en juillet, non tracé comme fait). | `grep define wp-config.php` ; `ls info-devis/.env` ; `curl` | LOT4 |
| B3 | 🟠 | `backups/` **dans la racine web** (153 Mo) dont `20260716-categorie-avant/wp-config.php.bak` (secrets) et `info-devis-prod-2026-07-21.sql` (hashs, emails) ; protégé par `.htaccess` (403 vérifié) mais dépend d'Apache/`AllowOverride`. La route REST `/admin/backups` écrit aussi dans ce dossier en local. | `ls backups/` ; `curl /backups/` 403 | LOT2 (déplacer hors web-root, `IDC_BACKUPS_DIR` partout) |
| B4 | 🟡 → ✅ corrigé 03/11 (V-005) | `package.json`, `package-lock.json`, `tailwind.config.js`, `node_modules/`, `README/DEPLOY/STRUCTURE.md`, `deploy/DEPLOY-WINSCP.md`, `.gitignore` étaient servis (200) → désormais 404 via `.htaccess` ; ne pas déployer `node_modules` reste à faire au déploiement | `curl` → 404 | registre V-005 |
| B5 | 🟡 | `WP_ENVIRONMENT_TYPE` non défini en local → WordPress se déclare `production` ; scripts de recette qui « refusent la prod » peuvent se bloquer ou, inversement, des garde-fous prod s'activer en local | `wp_get_environment_type()` = production | LOT4 (définir `local`) |
| B6 | 🟠 → ✅ corrigé 03/11 (V-004) | `uploads/` exécutait le PHP (démontré : fichier test → « EXEC », 200) alors que `artisan` a `upload_files` → `uploads/.htaccess` créé (scripts → 403, médias servis) | test → 403 après correction | registre V-004 |

## C. Sécurité (constats du LOT1, détail et tests en LOT3)

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| C1 | 🟠 → ✅ corrigé 03/11 (V-002) | **Énumération d'utilisateurs** : `/?author=1` redirigeait vers `/author/jonathan/`, `/author/jonathan/` répondait 200, `author-sitemap.xml` listait les auteurs → `parse_request` + `template_redirect` (301 accueil pour les anonymes) + filtres Yoast (sitemap auteurs vidé et retiré de l'index) | `curl` : 301 `/` ; sitemap 0 URL | registre V-002 |
| C2 | 🟡 → ✅ corrigé 03/11 (V-003) | XML-RPC répondait à `system.listMethods` → `xmlrpc_methods` vide + `<Files xmlrpc.php>` refusé | `curl -X POST` → 403 | registre V-003 |
| C3 | 🟠 | **Aucune limitation des tentatives de connexion, aucun MFA**, aucune limitation à l'inscription (honeypot seul) ; connexion automatique après inscription ; pas de vérification d'email. | `grep` inscription/security/access-control | LOT2 |
| C4 | 🟠 | Rôle `gestionnaire` : 14 capacités dont `delete_others_posts`, `delete_published_posts`, `edit_pages` **et** `idc_manage` qui ouvre l'intégralité de l'API admin, y compris **création/téléchargement/suppression de dumps SQL** et lecture des journaux d'emails. Point H2 de l'audit de juillet toujours ouvert malgré le « 🟢 bien délimité » du 31/08. | `info-devis-core.php:196-212` ; `rest-api.php` | LOT2 (cloisonner les capacités) |
| C5 | 🟡 | `wp_idv_email_logs.failed_body` conserve le corps complet des emails échoués (dont liens de réinitialisation) jusqu'à la purge de rétention ; exposé via `/admin/emails/logs` à tout `idc_manage`. | `email-logs.php:252` (purge), `rest-emails.php` | LOT3/LOT7 |
| C6 | 🟡 | Route REST publique `idc/v1/stripe-webhook` en `__return_true` (normal) : la robustesse repose entièrement sur `idc_stripe_verify_signature()` (tolérance temporelle à vérifier) et l'idempotence. | `stripe.php:169-230` | LOT3 (test de rejeu) |
| C7 | 🟡 | Endpoints génériques `/admin/item/{type}/{id}` (save/create/action) : risque de **mass-assignment** / IDOR par type si la liste des champs autorisés n'est pas stricte. | `rest-entities.php` | LOT3 |
| C8 | 🟡 | 24 gabarits de thème lisent `$_GET`/`$_POST` sans nonce dans le fichier (statuts `?erreur=1`, filtres, `redirect_to`) : lecture seule a priori, mais échappement et redirections à vérifier un par un (ex. `redirect_to` → `wp_safe_redirect` ✔ dans `functions.php`). | inventaire §19 | LOT3 |
| C9 | 🟡 | Handler v1 `admin_post(_nopriv)_idc_submit_devis` actif mais inutilisé : surface publique superflue. | `front.php:40-43` | LOT3/LOT11 |
| C10 | 🟡 | CSP sans `script-src`/`style-src` ; HSTS/COOP conditionnés à HTTPS (absent en local) ; `ServerTokens Full` + `ServerSignature On` (Apache local). | en-têtes `curl` | LOT2 (prod) |
| C11 | 🟢 | `DISALLOW_FILE_EDIT` absent en local (présent dans `wp-config-prod.php`) ; `display_errors=On` en local. | wp-config, php.ini | LOT4 (aligner local/prod) |
| C12 | 🟡 | Application historique **toujours servie** sur `localhost/info-devis/` (`.git/HEAD` 200, README avec identifiants de démo 200 ; `.env`/tests/logs 403 par son `.htaccess`). Risque nul en prod si non déployée, mais doit être archivée/désactivée. | `curl` | LOT4/LOT11 (archiver) |
| C13 | 🟢 | Utilisateur MySQL `root` sans mot de passe en local. | wp-config | LOT4 (prod : utilisateur dédié — déjà prévu) |

## D. Qualité et maintenabilité du code

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| D1 | 🟡 | Code mort / hérité : shortcodes V1 jamais rendus, `dashboard_artisan/_client`, `idc_msg_unread_count`, `idv_tailwind_config`, devis v1, `admin-pages.php` en doublon de la SPA, `uninstall.php` obsolète, incohérence de version `infodevis-admin`. | `code-herite-et-inutilise.md` | LOT11 |
| D2 | 🟡 | Fichiers volumineux à responsabilités multiples : `front.php` (657 l., 46 superglobales), `rdv.php` (617), `stripe.php` (587), `rest-settings.php` (781 : accueil + réglages + SEO + paiements + métiers + sauvegardes), `single-artisan.php` (641), `tpl-artisan-dispos.php` (603). | `wc -l` | LOT11 |
| D3 | 🟡 | **Aucun test automatisé** (PHPUnit/Jest absents) ; `php -l` et campagnes manuelles seulement. | inventaire §17 | LOT6/LOT15 |
| D4 | 🟡 | Deux journaux d'emails (option + table), deux chemins de devis, trois emplacements de sauvegardes, deux interfaces de réglages. | code-herite §4 | LOT7/LOT11 |
| D5 | 🟢 | Mélange de styles : classe statique (`InfoDevisCore`, `front.php`) et fonctions procédurales ; styles inline dans les vues JS ; `error_log`/`console.log` résiduels (2 fichiers). | greps | LOT11 |
| D6 | 🟢 | Pas de `.gitattributes`, pas de linter/formatter (PHPCS, ESLint), pas de `composer.json` pour un éventuel autoload/tests. | arborescence | LOT11 |
| D7 | 🟡 | Documentation partiellement **périmée** ou contradictoire (tables maison, thème enfant Astra, nombre de routes/modèles, gestionnaire « délimité », énumération « bloquée »). | `architecture-actuelle.md` §9 | LOT12 |

## E. Base de données et données

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| E1 | 🟡 | Journaux stockés dans `wp_options` (`idc_automation_log` 4 Ko, `idc_email_log` 7,8 Ko, `idc_stripe_event_log` 4,9 Ko, non autoload) : taille bornée mais croissance à surveiller ; `idc_email_log` fait doublon avec la table. | options | LOT5 |
| E2 | 🟡 | Données résiduelles : `page-d-exemple` (#2) publiée ; 1 `demande_devis` et 1 `rdv` en brouillon ; 8 révisions ; comptes `artisan`/`vermont` (migrés d'avril 2026) **au statut incertain** (réels ou test) ; 20 notifications ; 11 emails « définitivement en échec » (Mailtrap). | dbfacts | LOT5 (aucune suppression sans accord) |
| E3 | 🟢 | Base historique `infodevis` (46 tables, 410 logs d'activité, 29 consentements) toujours en MySQL local. | SQL | LOT5 (archiver après accord) |
| E4 | 🟢 | Intégrité : 0 orphelin, 0 média manquant. ✔ | dbfacts | — |
| E5 | 🟡 | Tables maison créées « au vol » sur `init` si `*_db_version` diffère (filet de sécurité) : correct, mais absence de migration versionnée des schémas et d'index sur certaines colonnes (à examiner : `idc_messages.sender_user_id`, `idv_email_logs.recipient_email`). | `messages.php`, `email-logs.php` | LOT5 |

## F. Services externes et exploitation

| # | Gravité | Constat | Preuve | Lot |
|---|---|---|---|---|
| F1 | 🔴 (prod) | Stripe en mode **test** uniquement ; aucun produit/price/webhook LIVE ; `.env` prod Stripe vide (volontaire, documenté). | readiness | LOT4/LOT15 |
| F2 | 🔴 (prod) | Emails : Mailtrap sandbox (aucun envoi réel) ; Brevo non configuré ; SPF/DKIM/DMARC à publier. | wp-config, readiness | LOT7 |
| F3 | 🟡 | SIRET : appel synchrone pendant l'enregistrement de la fiche, timeout 8 s, **sans cache ni file d'attente** : une lenteur de l'API bloque la sauvegarde ; pas de limitation du nombre d'appels. | `siret.php:28-35` | LOT8 |
| F4 | 🟡 | Stripe : `wp_remote_request` timeout 15 s sans retry ; synchronisation horaire = source de vérité secondaire. | `stripe.php:25-41` | LOT8/LOT9 |
| F5 | 🟡 | WP-Cron déclenché par le trafic en local (fiable seulement avec du trafic) ; cron système prévu en prod (`DISABLE_WP_CRON`) mais procédure non encore écrite pour l'hébergeur. | `wp-config-prod.php` | LOT9 |
| F6 | 🟡 | Aucun mode maintenance (global ou partiel), aucune page 503 ; « État du système » existe dans la SPA (à qualifier : contrôles réels ?). | arborescence | LOT9 |
| F7 | 🟡 | Google Fonts (Material Symbols, Manrope admin) chargées depuis Google : transfert d'adresses IP vers un tiers (RGPD/CNIL) ; 18 URLs Pexels encore dans `category_images.php`. | greps | LOT10 |
| F8 | 🟢 | Polices : 15 fichiers woff2 en doublon binaire ; `favicon.ico` du thème introuvable (404). | md5, `ls` | LOT10 |
| F9 | 🟢 | Pas de compression/cache HTTP configurés (local) ; `tailwind.build.css` 440 Ko ; images du thème 20 Mo. | mesures | LOT10/LOT15 |

## G. Architecture et décisions à prendre (ne pas trancher sans accord)

| # | Sujet | Options en présence | Lot |
|---|---|---|---|
| G1 | **Séparation public / administration** (`admin.info-devis.fr`) : aujourd'hui `/infodevis-admin/` sur le même WordPress (mêmes cookies/sessions/nonces). | (1) sous-domaine servi par le même WordPress (cookie `COOKIE_DOMAIN`, CORS/nonces à gérer) ; (2) admin séparée + WP en backend (double déploiement, auth à repenser) ; (3) garder `/infodevis-admin/` + contrôle d'accès amont (IP/VPN/Zero Trust) + MFA. | LOT2 |
| G2 | Rôle `gestionnaire` : périmètre exact (sauvegardes ? journaux ? réglages ?) | capacités distinctes `idc_manage_backups`, `idc_view_logs`, … | LOT2 |
| G3 | Conservation ou retrait des pages wp-admin « Info Devis » (`admin-pages.php`) et du chemin devis v1 | garder comme repli / supprimer | LOT10/LOT11 |
| G4 | Devenir de l'application historique et de la base `infodevis` | archiver (dump + zip hors web-root) puis retirer de `www/` | LOT4/LOT5 |
| G5 | Comptes `artisan` et `vermont` | conserver (réels) / supprimer (test) | LOT5 |
| G6 | Licence du code maison et attributions (polices, Lucide, images) | choisir une licence, ajouter les fichiers | LOT11/LOT12 |

## H. Synthèse par priorité (Sécurité → Fiabilité → Métier → Simplicité → Design → Doc → Prod)

1. **Immédiat (sans attendre le LOT2, à ta validation)** : A1 committer l'état actuel sur une branche de travail ; B1 retirer `.vscode/github-accounts.json` du site et révoquer la session GitHub.
2. **LOT2** : C1, C2, C3, C4, B3, B6, G1, G2.
3. **LOT3** : C5–C9, revue des 24 gabarits, tests de reproduction.
4. **LOT4** : B2 rotation, B5, C11, C12/G4, F1.
5. **LOT5** : E1, E2, E5, G5.
6. **LOT7–LOT9** : F2–F6.
7. **LOT10–LOT11** : D1–D6, F7–F9, G3, G6.
8. **LOT12** : D7 (corriger la documentation périmée dans le dossier mémoire).
