# LOT1 — Inventaire technique complet d'InfoDevis

**Date de l'audit :** 3 novembre 2026 · **Périmètre :** `C:\wamp64\www\info-devis.local` (site WordPress), application historique `C:\wamp64\www\info-devis`, bases MySQL `wordpress` et `infodevis`, configuration WAMP.
**Méthode :** lecture directe des fichiers, `git status/log`, requêtes SQL via `wp-load.php` (CLI PHP), greps sur le code, requêtes HTTP réelles non authentifiées, dumps et test de restauration. Aucun fichier de code n'a été modifié ; aucune donnée supprimée.
**Point de restauration créé avant l'audit :** `C:\wamp64\backups-infodevis\lot1-audit-2026-11-03-152748\` (voir §18).

> Conventions : « vérifié » = constaté directement (commande, fichier, requête) ; « documenté » = affirmé par une documentation existante, non revérifié ici. Aucune valeur de secret n'est reproduite.

---

## 1. Environnement d'exécution (vérifié)

| Élément | Valeur |
|---|---|
| OS | Windows 11 (WAMP64) |
| Serveur web | Apache 2.4.65 (Win64, Apache Lounge) + `mod_fcgid` ; modules chargés utiles : `rewrite_module`, `headers_module`, `autoindex_module` ; **pas de `ssl_module`** chargé (HTTP seulement en local) |
| Vhost | `conf/extra/httpd-vhosts.conf` : `ServerName info-devis.local`, `DocumentRoot …/www/info-devis.local`, `Options +Indexes +Includes +FollowSymLinks +MultiViews`, `AllowOverride All`, `Require local` |
| httpd.conf | `ServerTokens Full`, `ServerSignature On` (en-tête `Server: Apache/2.4.65 (Win64) mod_fcgid/2.3.10-dev` renvoyé) |
| PHP | 8.3.28 (CLI : `C:\wamp64\bin\php\php8.3.28\php.exe` ; web : `bin/apache/apache2.4.65/bin/php.ini`) |
| php.ini (web) | `display_errors=On`, `display_startup_errors=On`, `log_errors=On` → `c:/wamp64/logs/php_error.log`, `expose_php=Off`, `memory_limit=256M`, `max_execution_time=120`, `upload_max_filesize=8M`, `post_max_size=64M`, `allow_url_fopen=On`, `allow_url_include=Off`, `disable_functions=` (vide), `session.cookie_httponly/samesite` non renseignés (WordPress n'utilise pas les sessions PHP) |
| MySQL | 8.4.7, `127.0.0.1:3306` (`mysql.exe`/`mysqldump.exe` dans `bin/mysql/mysql8.4.7/bin`) |
| WordPress | **7.0.1**, langue `fr_FR`, préfixe `wp_`, base `wordpress`, `permalink_structure=/%postname%/`, `timezone=Europe/Paris`, `blog_public=1`, `users_can_register=0`, `default_role=subscriber`, page d'accueil statique (#36 `accueil`), page des articles #41 `blog` |
| `wp-config.php` (local) | `WP_HOME/WP_SITEURL=http://info-devis.local`, `WP_DEBUG=false`, `FS_METHOD=direct`, constantes `WPMS_*` (SMTP Mailtrap sandbox, identifiants en dur), constantes `IDC_STRIPE_*` (clés **test** en dur), **`DISALLOW_FILE_EDIT` absent**, **`WP_ENVIRONMENT_TYPE` absent** (WordPress renvoie donc `production` en local), **utilisateur MySQL `root` sans mot de passe** (acceptable en local uniquement) |
| Résolution DNS | `hosts` : `127.0.0.1 / ::1 info-devis.local` |

## 2. Dépôt Git et état du versioning (vérifié)

| Élément | Valeur |
|---|---|
| Dépôt | racine du site, distant `origin = https://github.com/jonathan-lanationduweb/info-devis.fr.git` |
| Branche courante | `wordpress` — **33 commits**, du **2026-07-17** (« InfoDevis — thème, plugins métier (core + admin), docs et guide de déploiement ») au **2026-07-24** (« Fiche artisan : bulles d'expertise… »). Auteurs : `jonathan-lanationduweb` (24), `Jonathan` (9) |
| `origin/main` | contient l'**application historique** (3 commits : « first commit », « projet info-devis.fr », « readme modif ») |
| `.gitignore` | ne versionne que le code métier : cœur WP, extensions tierces, thèmes inutilisés, `wp-config.php`, `.htaccess`, `.env`, `backups/`, `uploads/`, `docs/captures/`, `node_modules/` exclus |
| **Travail non committé** | **75 chemins** : 41 fichiers suivis modifiés (`git diff --stat` : +1 873 / −341 lignes) et 34 chemins non suivis — soit l'intégralité des lots du **31 août 2026** (automatisations, Stripe, RGPD, carousel/visibilité métiers, simplification de l'admin) et les docs associées. Dernier commit = 24 juillet. |
| Secrets dans l'historique | `wp-config.php`, `.env`, `deploy/.env` : **0 commit** (jamais versionnés). `deploy/wp-config-prod.php` : 1 commit, version committée lisant les secrets via `idv_env()` (aucune valeur littérale) ✔ |

## 3. Composants et volumes de code (vérifié, hors `node_modules`)

| Composant | Rôle | Fichiers | PHP | JS | CSS |
|---|---|---|---|---|---|
| `wp-content/plugins/info-devis-core` | logique métier + API webhook + sécurité | 29 | 6 884 l. | 113 l. (`consent.js`) | 66 l. |
| `wp-content/plugins/infodevis-admin` | back-office SPA `/infodevis-admin/` + API REST `idc/v1/admin/*` | 32 | 3 293 l. | 3 836 l. | 705 l. |
| `wp-content/themes/info-devis` | thème autonome (front public + espaces client/artisan + PWA) | 180 (dont 20 polices, 55 images) | 11 504 l. | 1 478 l. | 3 847 l. + `tailwind.build.css` (440 Ko minifié, 1 ligne) |
| Racine (`/`) | PWA (`manifest.webmanifest`, `service-worker.js`, `offline.html`, `assets/icons/`), `deploy/`, `docs/`, `backups/`, README/DEPLOY/STRUCTURE | — | — | 1 (SW) | — |
| `wp-content/mu-plugins` | **vide** | 0 | | | |

Dépendances de build : `themes/info-devis/node_modules` = **14 Mo / 1 407 fichiers** (Tailwind 3.4 + plugins, devDependencies uniquement, ignoré par Git, ne doit pas être déployé). Aucun `composer.json` ni `vendor/` dans le code maison (le seul Composer trouvé est dans Astra, thème inactif).

## 4. Extension `info-devis-core` (v0.3.0 selon l'en-tête)

Bootstrap `info-devis-core.php` (567 l.) : classe `InfoDevisCore` — taxonomie `metier`, CPT `artisan`, `demande_devis`, `avis`, `realisation`, `guide`, `rdv`, rôles `artisan`/`client`/`gestionnaire` (+ capacité `idc_manage` à l'administrateur), metaboxes et colonnes admin, puis `require_once` des **25 modules** ci-dessous (tous chargés — vérifié ; aucun fichier orphelin dans `includes/`).

| Fichier (`includes/`) | Rôle (constaté dans l'en-tête/le code) | Dépend de | Risque / sensibilité | Nécessité |
|---|---|---|---|---|
| `access-control.php` (137) | règles d'accès : admin bar masquée (client/artisan), wp-admin réservé `manage_options`/`idc_manage` (laisse passer `admin-post.php`, AJAX, cron), `wp-login.php` redirigé vers `/connexion/` sauf actions autorisées, `login_url`, échec → `/connexion/?erreur=1` | page `/connexion/` | **Sécurité** (contrôle d'accès) | indispensable |
| `admin-pages.php` (161) | menu « Info Devis » dans wp-admin : réglages/modèles d'emails/état du système « historiques » (antérieurs à InfoDevis Admin) | options `idc_*` | faible | à réévaluer (doublon fonctionnel avec la SPA — voir code-herite) |
| `apparence.php` (122) | personnalisation de la fiche artisan (couleurs/bannière) réservée aux plans payants (`gold/illimite/pro`) ; AJAX `idc_artisan_apparence_save` | nonce, plan | moyen (upload/couleurs) | fonctionnalité |
| `artisan-blog.php` (190) | articles rédigés par les artisans, quota 3/30 j (Silver), validation admin ; `admin_post_idc_blog_save`, `wp_ajax_idc_blog_delete` | plan, rôle | moyen (contenu utilisateur) | fonctionnalité |
| `artisan-front.php` (198) | espace artisan : enregistrement fiche (`admin_post_idc_artisan_fiche`), projets (`idc_artisan_projet`), réponse aux leads (`idc_lead_respond`) | nonces, `_idc_user_id` | **moyen-élevé** (23 accès superglobales) | indispensable |
| `assets/consent.js` / `consent.css` | bandeau de consentement + Consent Mode v2 + chargement différé de `gtag.js` | option GA4 | RGPD | fonctionnalité |
| `automations.php` (438) | cron horaire `idc_automations_cron` : rappels RDV, demandes d'avis, relances devis, grâce paiements, demandes bloquées, rappels profil ; réglages `idc_automation_settings` ; journal `idc_automation_log` (200 entrées) | emails, CPT | moyen (envois automatiques) | fonctionnalité (lot 31/08) |
| `avis.php` (300) | workflow avis (pending/approved/refused/reported/hidden), anti-doublon, recalcul `_idc_rating_*`, dépôt (`admin_post_idc_submit_avis`), réponse artisan (`idc_avis_reply`) | nonce, rôle client | moyen | indispensable |
| `dispos.php` (132) | disponibilités / indisponibilités artisan (`admin_post_idc_dispos_save`, AJAX `idc_indispo_add/delete`, `idc_dispos_save`) | nonce `idc_dispos` | moyen | fonctionnalité |
| `documents.php` (227) | justificatifs KYC : table `wp_idc_documents`, dossier privé `uploads/idc-private-<hash>/` + `.htaccess deny`, upload AJAX (mimes pdf/jpg/png), lecture (`idc_document_view` : propriétaire ou `manage_options`/`idc_manage`, `readfile`) | nonce `idc_artisan_document` | **élevé** (fichiers sensibles) | indispensable |
| `emails.php` (354) | catalogue de **20 modèles** administrables (option `idc_email_templates`), variables `{…}`, `idc_send_mail()` → `wp_mail()`, journal `idc_email_log` (50 derniers) | WP Mail SMTP | moyen (données perso dans les corps) | indispensable |
| `front.php` (657) | classe front : recherche/filtre annuaire, **shortcodes V1** (`idc_categories`, `idc_artisans`, `idc_devis_form`, `idc_dashboard`), traitement du devis **v1** (`handle_devis_submission`) et **v2** (`handle_devis_v2`, AJAX JSON, utilisé par `page-devis.php`), honeypot + rate-limit 2 min/IP | nonce `idc_devis_form`, matching, emails | **élevé** (46 accès superglobales, entrée publique) | partiellement hérité (voir code-herite) |
| `inscription.php` (310) | inscription client (`idc_register`) et artisan (`idc_register_artisan`) via `admin_post(_nopriv)`, consentement horodaté, connexion automatique, notification admin | nonce, honeypot | **élevé** (création de comptes publique, pas de rate-limit constaté) | indispensable |
| `matching.php` (149) | `idc_match_artisans()` : métier ∩ département, `matching_max` (5) ; metabox admin | taxonomie, meta CP | faible | indispensable |
| `messages.php` (350) | messagerie client↔artisan : table `wp_idc_messages`, AJAX `idc_message_send`/`idc_messages_read` | nonce | moyen | fonctionnalité |
| `metier-display.php` (197) | visibilité des métiers par zone (`_idc_vis_*`), carousel d'accueil (composition de métiers réels), aperçu admin `?idc_admin_preview=carousel` | term meta | faible | fonctionnalité (lot 31/08) |
| `notifications.php` (158) | table `wp_idc_notifications`, AJAX liste/lecture, cloche | — | faible | fonctionnalité |
| `privacy.php` (328) | RGPD : exporteur/effaceur WordPress natifs, suppression de compte self-service (`admin_post_idc_delete_account`, mot de passe + nonce), anonymisation | — | **élevé** (effacement) | indispensable (lot 31/08) |
| `profil.php` (61) | profil client (`admin_post_idc_client_profile`) | nonce | faible | fonctionnalité |
| `rdv.php` (617) | rendez-vous : création (`idc_rdv_create`, AJAX `idc_rdv_creer`), statuts (`idc_rdv_status`), créneaux (`idc_creneaux`, nopriv), photos (jpg/png/webp, 10 Mo, 5 max — documenté) | nonces, dispos | **élevé** (38 accès superglobales, upload) | indispensable |
| `security.php` (75) | session 1 h, en-têtes HTTP (nosniff, X-Frame, Referrer, Permissions, CSP minimale, HSTS/COOP si SSL), `wp_generator` retiré, filtres XML-RPC, redirection `?author=N`, masquage `/wp/v2/users` aux anonymes | — | **Sécurité** | indispensable (efficacité partielle — voir dette) |
| `seo.php` (106) | JSON-LD (ProfessionalService, AggregateRating), `noindex` des espaces privés | Yoast présent | faible | fonctionnalité |
| `signature.php` (125) | signature électronique du devis : table `wp_idc_signatures` (SHA-256, IP, UA), AJAX `idc_devis_sign` | nonce | moyen (preuve légale) | fonctionnalité |
| `siret.php` (203) | `idc_siret_lookup()` → `https://recherche-entreprises.api.gouv.fr/search` (timeout 8 s, **sans cache**), appelée à l'enregistrement de la fiche ; publication automatique si entreprise active (décision 31/08) ; `api_indisponible` ne publie pas | `wp_remote_get` | moyen (service externe) | indispensable |
| `stripe.php` (587) | `idc_stripe_request()` → `https://api.stripe.com/v1/` (timeout 15 s), Checkout (`admin_post_idc_stripe_checkout`), **route REST publique** `idc/v1/stripe-webhook` (signature HMAC-SHA256 `hash_equals`, idempotence par id d'événement, journal `idc_stripe_event_log`), confirmation au retour, synchronisation horaire `idc_stripe_sync_cron`, shortcode `idc_tarifs` | constantes `IDC_STRIPE_*` | **élevé** (paiement) | indispensable |
| `tracking.php` (115) | identifiant GA4 (option), injection conditionnée au consentement, page de réglage classique | consent.js | RGPD | fonctionnalité |
| `uninstall.php` (20) | désinstallation « prudente » : ne supprime que 3 options (`idc_email_templates`, `idc_email_log`, `idc_stripe_events`) | — | faible | **obsolète** (voir dette) |

## 5. Extension `infodevis-admin` (en-tête « Version 1.1.0 », constante `IDA_VERSION = 1.3.0` — incohérence)

| Fichier | Rôle | Risque | Nécessité |
|---|---|---|---|
| `infodevis-admin.php` (56) | constantes, `ida_can_manage()` = `current_user_can('idc_manage')`, CPT `faq` (non public, `show_ui=false`), chargement des 11 includes | — | indispensable |
| `includes/app-shell.php` (131) | interception de `/infodevis-admin/` sur `init` (aucune règle de réécriture), `auth_redirect()` puis `wp_die 403` si pas `idc_manage`, rendu du shell HTML (Manrope via Google Fonts), groupe « Administration WordPress » (administrateurs uniquement) | contrôle d'accès | indispensable |
| `includes/rest-api.php` (201) | `ida_route()` : enregistre **35 routes** `idc/v1/admin/*` avec `permission_callback = ida_rest_permission` ; `/bootstrap`, `/search` ; référentiels partagés | **API** | indispensable |
| `includes/rest-lists.php` (298) | listes génériques filtrées/paginées par type (`/list/{type}`) | lecture de données | indispensable |
| `includes/rest-entities.php` (385) | CRUD générique `/item/{type}/{id}` (get/save/create/action) | **mass-assignment à auditer** | indispensable |
| `includes/rest-dashboard.php` (289) | KPI, « À traiter », santé système | — | indispensable |
| `includes/rest-settings.php` (781) | accueil (`/home`, `/home/carousel`), réglages, SEO, paiements/sync, métiers (CRUD + réordonnancement + garde 409 à la suppression), **sauvegardes** (`/backups` GET/POST/DELETE, `/backups/download` : `file_put_contents`, `readfile`) | **élevé** (dumps SQL, écriture fichiers) | indispensable |
| `includes/rest-emails.php` (347) | 8 routes : overview, test, délivrabilité, journaux, renvoi, résolution, test de modèle, réglages | données perso | fonctionnalité |
| `includes/rest-automations.php` (177) | état des tâches/crons, réglages, exécution manuelle | — | fonctionnalité |
| `includes/email-logs.php` (345) | table `wp_idv_email_logs` (statut pending/sent/failed via `wp_mail`, `wp_mail_succeeded`, `wp_mail_failed`), extrait 200 car., `failed_body` conservé puis **purgé** après rétention (`idv_email_retention_days`), cron `idv_email_logs_purge` (daily) et `ida_email_retry_cron` (planning custom `ida_quarter_hour`) | données perso | fonctionnalité |
| `includes/home-options.php` (121) | options `idv_home_{section}` de la page d'accueil | — | fonctionnalité |
| `includes/wp-admin-integration.php` (162) | mode « classique » (`?classic=1`, cookie `ida_classic`, administrateurs), redirections wp-admin → SPA pour `idc_manage`, admin bar, habillage de `wp-login.php` | — | fonctionnalité |
| `assets/js/app.js` (385) | routeur hash (**45 routes**), navigation (5 sections), menu « + Nouveau », recherche Ctrl+K, chargé avec `?v=IDA_VERSION` | — | indispensable |
| `assets/js/api.js`, `ui.js`, `icons.js` | client REST (nonce), composants UI, icônes Lucide inlinées | — | indispensable |
| `assets/js/views/*.js` (13) | `dashboard`, `site` (accueil), `carousel`, `content` (contenus + métiers), `hubs` (contenus/apparence), `crm` (demandes Kanban, clients, avis, RDV), `artisans`, `payments`, `emails`, `automations`, `seo`, `settings`, `preview` | — | indispensable |
| `assets/css/admin.css` (705), `assets/.htaccess` | design system de l'admin ; `Cache-Control: no-cache` sur JS/CSS (imports ES non versionnés) | — | indispensable |
| `CHANGELOG-simplification.md` | note du lot « simplification » (v1.3.0) | — | doc |

## 6. Thème `info-devis` (v1.4.0, actif ; **autonome**, pas enfant d'Astra malgré d'anciennes docs)

`functions.php` (431 l.) : constantes, cookie de test pour `/connexion/`, enqueue de 13 feuilles CSS (fonts-local, Material Symbols via Google Fonts, fontawesome-local, theme, portfolio, rdv, layout, transitional, responsive, chatbot, notifications, mobile, tailwind.build) et 6 scripts (main, portfolio, chatbot, mobile, mobile-enhance, pwa), préconnexions Google Fonts, PWA `<head>`, chatbot en pied de page, menus, `idv_require_role()` (garde des espaces), helpers demandes/statuts, config catégories.

| Groupe | Fichiers | Rôle |
|---|---|---|
| Gabarits racine (26) | `front-page.php` (accueil par sections + carousel), `home.php` (blog), `single.php`, `single-artisan.php` (641 l.), `single-guide.php`, `single-realisation.php`, `archive-artisan.php`, `archive-guide.php`, `archive.php`, `taxonomy-metier.php`, `page.php`, `page-categories.php`, `page-connexion.php` (formulaire → `wp-login.php`), `page-contact.php`, `page-devis.php` (formulaire → `idc_submit_devis2`), `page-devis-confirmation.php`, `page-espace-membre.php` (aiguillage par rôle), `page-favoris.php` (localStorage), `page-inscription.php`, `page-nos-niveaux-de-confiance.php`, `page-professionnels.php`, `page-tarifs-pro.php`, `search.php`, `searchform.php`, `404.php`, `index.php`, `header.php`, `footer.php` | présentation publique |
| `templates/` (26) | `tpl-dashboard-{artisan,client}`, `tpl-artisan-{abonnement,agenda,apparence,avis,blog,blog-form,dispos,documents,leads,messages,profile,projets,rdv,stats,verification}`, `tpl-client-{avis,devis,dispos,messages,profile,rdv,signature}`, `tpl-prendre-rdv` — tous affectés à une page WordPress (vérifié : 26 pages avec `_wp_page_template`) | espaces membres |
| `template-parts/` (18 + 4) | sidebars, cartes (`card-pro`, `card-projet`), `home-carousel`, `messagerie`, `notifications-bell`, `creneaux-picker`, `chatbot`, `cookie-consent`, `mobile-menu`, `bottom-nav`, `user-avatar`, `categorie/{universelle,slug-standard,maconnerie,amenagements-exterieurs}` — tous référencés (vérifié via `get_template_part`) | composants |
| `inc/` (3) | `categorie-config.php` (265 l., contenu des pages métiers), `category_icons.php`, `category_images.php` (162 l. : mapping d'URLs **Pexels** par métier) | configuration |
| `assets/css/` (13 + build) | voir enqueue ; `tailwind-src.css` = source du build (non servie) ; `chatbot.css` 518 l. | styles |
| `assets/js/` (6) | `chatbot.js` (752 l.), `main.js`, `mobile.js`, `mobile-enhance.js`, `portfolio.js`, `pwa.js` | scripts |
| `assets/fonts/` (20 woff2) | Manrope 300-700, Newsreader 400-700 normal/italic, latin + latin-ext — **fichiers identiques entre graisses** (même md5 : 5 fichiers Manrope latin = 1 seul contenu, idem latin-ext, idem Newsreader) | polices auto-hébergées |
| `assets/webfonts/` (3) + `assets/css/fontawesome-local.css` | Font Awesome Free 7.0.1 auto-hébergé (licence CC BY 4.0 / SIL OFL / MIT, en-tête conservé) | icônes |
| `assets/images/` (20 Mo) | 18 couvertures de métiers, `imported/` (32 images rapatriées d'Unsplash/Google le 31/08, non suivies par Git), `artisan.png`/`avatar-default.png`/`blog.png`/`metier.png`, `favicon.svg` (**`favicon.ico` référencé dans `header.php` mais absent du thème**) | médias |
| Build | `package.json` (tailwindcss ^3.4.17, @tailwindcss/forms, container-queries), `package-lock.json`, `tailwind.config.js` (safelist des classes dynamiques) | dev |
| `.vscode/` | `github-accounts.json` (**clés : accountId, email, sessionId, username…** — fichier d'extension VS Code « GitShift », non suivi par Git mais **servi en HTTP, code 200**) + `.gitignore` local | **à retirer** |
| `theme.json`, `style.css` (18 l.) | métadonnées du thème | — |

## 7. Racine du site

| Élément | Contenu / rôle |
|---|---|
| `.htaccess` (2 061 o, non versionné) | blocage `.env*`, `wp-config.php`, `.ini/.log/.sql`, `Options -Indexes`, `.git` et `/docs/` → 404, `.bak/.old/.orig/.save/.swp/.dist/.sh`, `readme.html`, `license.txt` → 403, types MIME/en-têtes PWA, bloc WordPress standard |
| PWA | `manifest.webmanifest` (standalone, raccourcis Professionnels/Favoris/Devis), `service-worker.js` (v `idv-v1.3.0`, network-first HTML, TTL 1 h, exclusions wp-admin/wp-json/privé), `offline.html`, `assets/icons/` (6 icônes) |
| `deploy/` | `wp-config-prod.php` (lit `.env` via `idv_env()`, HTTPS forcé, `DISALLOW_FILE_EDIT`, `DISABLE_WP_CRON`, `IDC_BACKUPS_DIR` hors web-root, `WP_ENVIRONMENT_TYPE=production`), `.env` **rempli** (21 clés : BDD, 8 sels, Stripe, SMTP — jamais committé), `.env.example`, `wp-config-sample.php`, `DEPLOY-WINSCP.md` (hébergement **online.net**, FTP/phpMyAdmin) |
| `docs/` | ~60 documents Markdown (juillet + 31 août 2026) + `captures/` (≈ 60 Mo de PNG, ignorés par Git) + `scripts/clean-recette-data.php` (CLI, dry-run par défaut) |
| `backups/` (**dans la racine web**, protégé par `.htaccess deny` → 403 vérifié) | 5 jeux (≈ 153 Mo) : `2026-07-15-avant-admin-redesign` (130 Mo), `2026-08-avant-stripe-automatisations` (19 Mo), `20260716-categorie-avant` (contient **`wp-config.php.bak`**), `auto-2026-07-16-091930`, `avant-correction-fidelite` ; + `info-devis-prod-2026-07-21.sql` (268 Ko, base « prod » avec URLs réécrites) |
| `C:\wamp64\backups-infodevis\` (hors web) | 6 points du 31/08/2026 + **`lot1-audit-2026-11-03-152748`** (cet audit) |
| Docs projet racine | `README.md` (stack, build Tailwind, PWA, RGPD), `STRUCTURE.md` (conventions `idc_/_idc_/idv_/ida_`), `DEPLOY.md` (procédure + checklist avant mise en ligne) |

## 8. Extensions et thèmes tiers (vérifié)

| Extension / thème | Version | État | Rôle |
|---|---|---|---|
| Yoast SEO (`wordpress-seo`) | 28.0 | **actif** | SEO, sitemap `sitemap_index.xml` (200), 6 tables `wp_yoast_*`, 4 crons |
| WP Mail SMTP | 4.9.0 | **actif** | transport SMTP piloté par les constantes `WPMS_*` ; tables `wp_wpmailsmtp_*` + Action Scheduler (`wp_actionscheduler_*`, cron `every_minute`) |
| Akismet | 5.7 | inactif | anti-spam (non configuré) |
| Hello Dolly (`hello.php`) | 1.7.2 | inactif | aucun (à supprimer) |
| Astra | 4.13.6 | inactif | ancien thème parent (le thème est autonome depuis la v1.x) |
| Twenty Twenty-Two/Three/Four/Five | — | inactifs | thèmes par défaut |

## 9. Dépendances et ressources externes (vérifié par grep, hors `node_modules`)

| Ressource | Où | Nature |
|---|---|---|
| Tailwind CSS 3.4 (+forms, container-queries) | `package.json` (dev) → `tailwind.build.css` compilé et versionné | build local, **plus de CDN** ✔ |
| Google Fonts — Material Symbols Outlined | `functions.php` (front, bloquant) | CDN externe (RGPD : transfert IP vers Google) |
| Google Fonts — Manrope | `infodevis-admin/includes/app-shell.php` (admin) | CDN externe |
| Font Awesome Free 7.0.1 | auto-hébergé (`fontawesome-local.css` + 3 woff2) | local ✔ |
| Manrope / Newsreader | auto-hébergées (`fonts-local.css`) | local ✔ (doublons de fichiers) |
| Stripe API v1 | `stripe.php` (`wp_remote_request`, timeout 15 s) + liens `dashboard.stripe.com` | service tiers |
| recherche-entreprises.api.gouv.fr | `siret.php` (`wp_remote_get`, timeout 8 s, sans clé) | service public |
| Google Tag Manager `gtag.js` | `consent.js` (après consentement, si ID GA4 saisi — vide actuellement) | optionnel |
| Images Pexels | `inc/category_images.php` (18 URLs `images.pexels.com`) ; images Unsplash : 1 URL factice (`photo-xxx.jpg`) dans `tpl-artisan-blog-form.php` | à vérifier (la doc du 31/08 indique « 0 image externe rendue » : les URLs restent dans le code comme repli) |
| OpenStreetMap | 2 références (liens) | — |
| SMTP | local : Mailtrap sandbox (`sandbox.smtp.mailtrap.io:2525`, identifiants en dur dans `wp-config.php`) ; prod prévu : Brevo (`smtp-relay.brevo.com:587`, `.env`) | service tiers |

Bibliothèques JS tierces dans le code servi : **aucune** (SPA sans framework, icônes inlinées). Aucune dépendance Composer dans le code maison.

## 10. Base de données `wordpress` (vérifié le 03/11/2026)

**29 tables, ≈ 1,3 Mo**, 195 options (33 Ko autoload, 5 transients).

| Table | Lignes | Origine |
|---|---|---|
| `wp_posts` 96 · `wp_postmeta` 216 · `wp_users` 3 · `wp_usermeta` 65 · `wp_terms` 21 · `wp_term_taxonomy` 21 · `wp_term_relationships` 37 · `wp_termmeta` 95 · `wp_options` 195 · `wp_comments` 0 · `wp_commentmeta` 0 · `wp_links` 0 | | cœur WordPress |
| `wp_idc_documents` 0 · `wp_idc_messages` 0 · `wp_idc_notifications` 20 · `wp_idc_signatures` 0 | | **tables maison** (`info-devis-core`, créées via `dbDelta` + option `*_db_version`) |
| `wp_idv_email_logs` 5 | | table maison (`infodevis-admin`) |
| `wp_actionscheduler_{actions 25, claims 0, groups 3, logs 67}` · `wp_wpmailsmtp_{debug_events 56, tasks_meta 0}` | | WP Mail SMTP |
| `wp_yoast_{indexable 103, indexable_hierarchy 126, migrations 26, seo_links 75, primary_term 0, expiring_store 0}` | | Yoast |

**Contenus par type :** `page` 45 (dont 26 avec gabarit d'espace membre, et `page-d-exemple` #2 — page d'exemple WordPress toujours publiée), `post` 7, `guide` 18, `artisan` 3, `demande_devis` 1 publiée + 1 brouillon, `realisation` 1, `rdv` 1 brouillon, `attachment` 4 (fichiers présents), `revision` 8, `nav_menu_item` 6, `wp_navigation` 1. Aucune corbeille, aucun auto-draft.
**Taxonomies :** `metier` (hiérarchique, **18 termes**, attachée à `artisan`, `demande_devis`, `post`, `realisation`, `guide`), `category` 2, `nav_menu` 1.
**Rôles (nb de capacités) :** administrator 63, editor 36, author 10, contributor 5, subscriber 2, **artisan 2** (`read`, `upload_files`), **client 1** (`read`), **gestionnaire 14** (dont `edit/delete_others_posts`, `delete_published_posts`, `edit_pages`, `idc_manage`), wpseo_manager 38, wpseo_editor 36.
**Utilisateurs (3) :** `jonathan` (#1, administrator, **compte propriétaire à préserver**), `vermont` (#4, artisan, inscrit 2026-04-10, migré), `artisan` (#6, artisan, inscrit 2026-04-13, migré). Email administrateur en `@lanationduweb.fr`.
**Métadonnées maison :** 48 clés `_idc_*` en postmeta (identité artisan, SIRET, plan, badge, notes, demandes, consentements, `_idc_legacy_{id,guide_id,blog_id,projet_id,cover}` de traçabilité de migration), 8 clés usermeta (`_idc_phone`, `_idc_plan`, `_idc_stripe_*`), 10 clés termmeta (`_idc_icon`, `_idc_prix_min/max`, `_idc_meta_title/description`, `_idc_vis_*`).
**Options maison (18) :** `idc_automation_{settings,log,runs,last_run}`, `idc_email_{templates,log}`, `idc_stripe_{event_log,last_sync}`, `idc_{documents,messages,notifs,signatures}_db_version`, `idc_badge_key_migrated`, `idv_email_{deliverability,last_test,logs_db_version,retention_days}`, `idv_home_hero`.
**Intégrité :** 0 postmeta orphelin, 0 usermeta orphelin, 0 relation de terme orpheline, 0 contenu sans auteur, 0 média sans fichier.

### Base historique `infodevis` (toujours présente, 46 tables)

Données de l'ancienne application (lecture seule, jamais modifiée selon `docs/rapport-migration.md`) : `categories` 18, `guides` 18, `blog_posts` 7, `users` 6, `artisans` 3, `devis` 2, `rdv` 2, `consents` 29, `activity_logs` 410, `problem_keywords` 78, `notifications` 13, `rdv_status_log` 10, `availability` 8, `artisan_creneaux` 6, `relances` 4, `documents` 3, … (31 tables vides). Dump inclus dans le point de restauration LOT1.

## 11. Points d'entrée applicatifs (vérifié)

### API REST (`idc/v1`) — 44 routes
| Groupe | Routes | Permission |
|---|---|---|
| Public | `POST /stripe-webhook` | `__return_true` + signature HMAC vérifiée dans le callback |
| Admin (`/admin/…`) | `bootstrap`, `search`, `dashboard`, `list/{type}`, `item/{type}` (POST), `item/{type}/{id}` (GET/POST), `item/{type}/{id}/action`, `metiers` (GET/POST), `metiers/reorder`, `metiers/{id}` (POST/DELETE), `clients/{id}`, `rdv/calendar`, `home` (GET/POST), `home/carousel` (GET/POST), `settings` (GET/POST), `emails` (GET/POST), `emails/overview`, `emails/test`, `emails/deliverability`, `emails/logs`, `emails/logs/{id}/resend`, `emails/logs/{id}/resolve`, `emails/template-test`, `emails/settings`, `seo`, `payments`, `payments/sync`, `automations`, `automations/settings`, `automations/run`, `backups` (GET/POST/DELETE), `backups/download` | `ida_rest_permission` → `idc_manage` (administrateur + gestionnaire) ; nonce REST côté client |
| Cœur WP | `wp/v2/*` (les routes `users` sont retirées pour les anonymes → 404 vérifié), `oembed`, `yoast/v1`, `wp-site-health/v1`, `wp-block-editor/v1`, `wp-abilities/v1` | WordPress |

### Formulaires et AJAX (`info-devis-core`)
- **`admin_post_*`** (17 actions, dont 5 accessibles non connecté `nopriv` : `idc_submit_devis`, `idc_submit_devis2`, `idc_register`, `idc_register_artisan`, `idc_contact_send`) : devis, inscription, contact, avis (+ réponse), fiche artisan, projet, dispos, RDV (création/statut), lead, profil client, blog artisan, checkout Stripe, suppression de compte.
- **`wp_ajax_*`** (17, dont `idc_creneaux` en `nopriv`) : créneaux, RDV, messages, notifications, documents (upload/lecture/suppression), dispos/indispos, apparence, blog, signature, `idc_params_save`, `idc_notify_launch`.
- **Shortcodes** (6) : `idc_categories`, `idc_artisans`, `idc_devis_form`, `idc_dashboard` (classe `front.php`), `idc_inscription_artisan`, `idc_tarifs`.

### Tâches planifiées (WP-Cron, vérifié en base)
`idc_automations_cron` (horaire), `idc_stripe_sync_cron` (horaire), `ida_email_retry_cron` (toutes les 15 min, planning `ida_quarter_hour`), `idv_email_logs_purge` (quotidien), `action_scheduler_run_queue` (chaque minute, WP Mail SMTP), crons Yoast (4) et cœur WordPress (10). En local, déclenchement par trafic (`DISABLE_WP_CRON` non défini) ; en prod prévu : cron système.

## 12. Authentification, accès et sécurité en place (état constaté)

| Mesure | État |
|---|---|
| Connexion | formulaire `/connexion/` → `wp-login.php` (POST), `wp-login.php` en GET redirigé vers `/connexion/` ; échec → `/connexion/?erreur=1` ; session **1 h** (`auth_cookie_expiration`) |
| wp-admin | réservé `manage_options`/`idc_manage` ; les autres rôles sont renvoyés vers leur espace ; `/infodevis-admin/` → `auth_redirect` puis 403 si pas `idc_manage` (vérifié : 302 vers `/connexion/`) |
| Espaces membres | `idv_require_role('client'|'artisan')` dans chaque gabarit ; `page-espace-membre` aiguille par rôle |
| En-têtes HTTP (vérifiés sur `/`) | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'` ; pas de HSTS (HTTP local) |
| Énumération d'utilisateurs | `/wp/v2/users` → 404 anonyme ✔ ; **`/?author=1` → 301 vers `/author/jonathan/`** ✘ (la redirection canonique de WordPress s'exécute avant le hook de `security.php`) |
| XML-RPC | `xmlrpc_enabled=false` ; mais **`POST /xmlrpc.php system.listMethods` répond** (le filtre ne bloque que les méthodes authentifiées) |
| Fichiers sensibles | `wp-config.php`, `deploy/.env`, `backups/`, `readme.html`, `license.txt`, `debug.log` → 403 ; `.git`, `docs/` → 404 ; listing d'`uploads/` bloqué ; dossiers KYC → 403 ✔ |
| Fichiers de dev servis | **`themes/info-devis/.vscode/github-accounts.json` → 200**, `package.json` → 200, `tailwind.config.js` → 200, `node_modules/*` accessibles fichier par fichier (listing seul bloqué) |
| Uploads | pas de `.htaccess` « no-PHP » à la racine d'`uploads/` (seuls les sous-dossiers privés sont protégés) ; le rôle `artisan` possède `upload_files` |
| Anti-abus | devis/contact : honeypot + rate-limit 2 min/IP ; **inscription et connexion : aucun rate-limit ni captcha ni MFA** constaté |
| Secrets | aucun secret dans Git ni dans le JS servi (vérifié) ; secrets locaux en dur dans `wp-config.php` (SMTP Mailtrap, Stripe **test**) ; `deploy/.env` rempli hors Git |

## 13. SEO (constaté)
Yoast 28 actif (`sitemap_index.xml` 200), JSON-LD maison (`seo.php`), `noindex` des espaces privés, `blog_public=1`, redirection `/metier/{slug}/` → `/guides/{slug}/` (301), plan de redirections `docs/plan-redirections.csv`, traçabilité `_idc_legacy_id`.

## 14. Emails (constaté)
Transport : `wp_mail()` → WP Mail SMTP (constantes `WPMS_*`). 20 modèles dans `idc_email_templates_catalog()` (devis admin/client/artisan, inscription artisan admin/bienvenue, devis accepté, avis reçu/publié, RDV nouveau/récap/confirmé/annulé, abonnement activé/annulé, compte client, mot de passe oublié, artisan validé/refusé, paiement en échec, nouveau message). Journalisation double : option `idc_email_log` (50 derniers) + table `wp_idv_email_logs` (statut, extrait, erreurs, renvoi, rétention 30 j documentée). 56 événements de debug WP Mail SMTP en base. Le tableau de bord signale **11 emails définitivement en échec** (environnement Mailtrap sandbox).

## 15. Paiements (constaté)
Stripe Checkout en **mode test** (clé publique `pk_test_…`, price IDs Silver/Gold), webhook REST signé + idempotent, synchronisation horaire, journal `idc_stripe_event_log` (4,9 Ko), 1 utilisateur avec métadonnées d'abonnement Stripe. Clés LIVE absentes (volontaire).

## 16. Frontend / PWA (constaté)
Thème autonome Tailwind compilé, polices locales, Material Symbols en CDN, chatbot JS (752 l., hérité), PWA complète (manifest, SW, offline, icônes) — SW actif seulement en HTTPS. 42 pages testées HTTP 200 (documenté, campagne du 15/07) ; échantillon revérifié ce jour : 9 URL publiques → 200.

## 17. Tests existants
Aucune suite automatisée (pas de PHPUnit, pas de tests JS). Tests documentés manuellement : `docs/tests.md` (15/07), `docs/tests-professionnels.md`, `docs/tests-responsive.md`, `docs/recette-fonctionnelle.md` (31/08), `docs/admin-redesign/emails-tests.md`.

## 18. Sauvegardes (vérifié)

| Point | Emplacement | Contenu |
|---|---|---|
| **LOT1 (03/11/2026 15:27)** | `C:\wamp64\backups-infodevis\lot1-audit-2026-11-03-152748\` | `db-wordpress.sql` (29 tables), `db-infodevis-historique.sql` (46 tables), `plugins-custom.tar.gz` (70), `theme.tar.gz` (220, sans node_modules), `uploads.tar.gz` (31), `racine-config-pwa-deploy-docs.tar.gz` (82), `RESTAURATION.md` |
| **Test de restauration** | base temporaire `idv_restore_test_lot1` | import réussi : 29 tables, `wp_posts` 96, `wp_users` 3, `wp_options` 195, `siteurl` correct ; base temporaire supprimée ; base `wordpress` revérifiée intacte (96 posts, 3 users) ✔ |
| 31/08/2026 (6 points) | `C:\wamp64\backups-infodevis\{preprod, preprod-rgpd, avant-nettoyage, avant-comptes, avant-admin-site, avant-simplif-ux}-2026-08-31-*` | SQL + archives thème/plugins/uploads, `RESTORE-POINT.txt` |
| juillet 2026 | `backups/` (dans la racine web, 403) et `C:\wamp64\backups\info-devis\` (3 points des 15-16/07) | SQL, tar.gz, zip, `.bak` |
| Admin SPA | route `idc/v1/admin/backups` (création/téléchargement/suppression de dumps par tout `idc_manage`) | dossier `backups/` du site (prod : `IDC_BACKUPS_DIR` hors web-root) |

## 19. État initial mesurable (référence pour les lots suivants)

| Indicateur | Valeur au 03/11/2026 |
|---|---|
| Fichiers non committés | 75 (41 modifiés, 34 nouveaux) |
| Routes REST maison | 44 (43 protégées `idc_manage` + 1 webhook signé) |
| Handlers `admin_post` / `wp_ajax` | 17 / 17 (6 accessibles sans connexion) |
| Fonctions PHP maison définies | 276 ; jamais référencées : 4 (voir `code-herite-et-inutilise.md`) |
| Fichiers superglobaux sans vérification de nonce dans le même fichier | 24 gabarits de thème (lecture `$_GET` d'état/filtres — à qualifier en LOT3) + `security.php`, `access-control.php`, `metier-display.php`, `tracking.php`, `wp-admin-integration.php` |
| Appels `error_log`/`console.log` résiduels | 2 fichiers (`tpl-prendre-rdv.php`, `app.js`) |
| `TODO/FIXME` dans le code maison | 1 (commentaire historique dans `inscription.php`) |
| HTTP non authentifié | `/infodevis-admin/` 302→connexion ; `/wp-json/idc/v1/admin/*` 401 ; `/wp-json/wp/v2/users` 404 ; `/?author=1` **301 → `/author/jonathan/`** ; `xmlrpc.php` POST répond ; `.vscode/github-accounts.json` **200** ; `backups/` 403 ; `.git/HEAD` 404 |
| Application historique | servie sur `http://localhost/info-devis/` (200 ; `README.md` 200, `.git/HEAD` 200 ; `.env`, `test.php`, `logs/` 403) ; base `infodevis` présente |
| Base `wordpress` | 29 tables, 96 posts, 3 users, 18 métiers, 0 orphelin |
