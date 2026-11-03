# LOT1 — Code hérité, récupéré, inutilisé et provenance

**Date :** 3 novembre 2026 · **Règle du lot :** rien n'a été supprimé ni modifié ; ce document classe et prouve. Toute suppression sera proposée lot par lot (LOT11 pour le code, LOT5 pour les données) après validation.

> Honnêteté sur la provenance : les éléments ci-dessous sont établis par comparaison de fichiers (md5), historique Git des deux dépôts, en-têtes de fichiers et documentation datée. Là où les preuves manquent, c'est indiqué. L'origine exacte (humain / outil d'assistance) de chaque ligne de code **ne peut pas être prouvée** à partir des fichiers ; ce qui est prouvable est consigné.

---

## 1. Les deux générations du projet

| Génération | Emplacement | Dépôt Git | Période (Git / fichiers) | État |
|---|---|---|---|---|
| **Application historique** (PHP MVC maison) | `C:\wamp64\www\info-devis` (883 fichiers hors `vendor/`, 1 489 dans `vendor/`) + base MySQL `infodevis` (46 tables) | même distant GitHub, **branche `main`** (3 commits) ; dépôt local avec 5 commits du **2026-04-07** au **2026-04-15** (auteur `info-devis.fr`) | avril–mai 2026 (fichiers jusqu'au 25/05/2026) | conservée, **toujours servie** sur `http://localhost/info-devis/` |
| **Site WordPress** (actuel) | `C:\wamp64\www\info-devis.local` | **branche `wordpress`** (33 commits du 2026-07-17 au 2026-07-24) + 75 chemins non committés (travaux du 31/08/2026 et du 03/11/2026) | migration le 15/07/2026 (docs datées), puis évolutions | en exploitation locale |

Structure de l'historique : `index.php` (routeur 17 Ko) + `.htaccess`, `controllers/` (23), `models/` (11), `views/` (115), `services/` (7 : Mail, Matching, SIRET, SEO…), `chatbot/` (2), `config/` (5 dont `database.sql`, `app.php`), `migrations/` (16), `storage/` (21), `queue_worker.php`, `cron_seo.php`, `create_admin.php`, `test.php`, `test_smtp.php`, `TODO` (liste de demandes en français), `composer.json` (phpmailer, stripe-php ^20, fpdf, tcpdf), `.env` (OAuth Google, Stripe test, webhook), `.claude/` (configuration d'un outil d'assistance), un dossier parasite `{assets` (vide).

## 2. Fichiers du site actuel issus de l'ancien projet (preuves)

| Fichier actuel | Preuve | Verdict |
|---|---|---|
| `themes/info-devis/assets/css/portfolio.css` (558 l.) | **md5 identique** à `info-devis/assets/css/portfolio.css` | copie conforme héritée, **exécutée** (enqueue `idv-portfolio`) |
| `themes/info-devis/assets/css/rdv.css` (384 l.) | **md5 identique** à `info-devis/assets/css/rdv.css` | copie conforme héritée, exécutée (`idv-rdv`) |
| `themes/info-devis/assets/js/chatbot.js` (752 l.) | **md5 identique** à `info-devis/chatbot/chatbot.js` | copie conforme héritée, chargée sur **toutes les pages** (`idv-chatbot`) ; le backend `/api/chatbot` de l'original n'a pas été porté (documenté « différé ») → fonction réelle à vérifier en LOT6 |
| `themes/info-devis/assets/css/theme.css` (276 l.) | existe dans l'original, **md5 différent** (adapté) ; en-tête `style.css` : « design tokens originaux (copie conforme) » | hérité puis modifié |
| `themes/info-devis/assets/js/main.js`, `portfolio.js` | existent dans l'original, md5 différents | hérités puis adaptés |
| `themes/info-devis/assets/css/chatbot.css` (518 l.), `layout.css`, `responsive.css`, `mobile.css` | pas d'équivalent de même nom dans l'original | écrits pour WordPress (chatbot.css probablement extrait de l'original, non prouvable) |
| Gabarits PHP du thème (`front-page.php`, `single-artisan.php`, `templates/tpl-*.php`…) | en-têtes : « conversion fidèle du site original », « reproduit views/layout/main.php + includes/navbar.php… », `signature.php` : « reproduit le circuit de l'original (views/client/signature.php + DashboardClientController::sign) » ; captures `docs/captures/original/` vs `wordpress/` | **réécrits** pour WordPress à partir des vues historiques (structure/HTML/Tailwind repris, logique réécrite) — provenance documentée, copie ligne à ligne non vérifiable |
| Données | métadonnées `_idc_legacy_id` / `_idc_legacy_guide_id` (18) / `_idc_legacy_blog_id` (7) / `_idc_legacy_projet_id` / `_idc_legacy_cover` ; `docs/rapport-migration.md` | **contenus migrés** par scripts idempotents (18 métiers, 6 utilisateurs — 3 restants, 3 artisans, 2 devis, 18 guides, 7 articles). Les scripts de migration eux-mêmes **ne sont plus dans le projet** (archivés dans une sauvegarde selon `migration-donnees.md`, non retrouvés dans `C:\wamp64\backups\info-devis\`) |
| Polices Manrope/Newsreader, Font Awesome | FA : en-tête de licence Fonticons conservé (CC BY 4.0 / SIL OFL 1.1 / MIT) ; Manrope (SIL OFL), Newsreader (SIL OFL) : **aucun fichier de licence ni mention dans le thème** | ressources tierces sous licence libre ; mentions à ajouter (LOT11) |
| Images `assets/images/categories/*/cover.jpg`, `imported/` (32) | rapatriées d'Unsplash/Google le 31/08 (documenté) ; 18 URLs Pexels toujours dans `inc/category_images.php` | **licences/attributions non documentées** dans le projet → à établir (Pexels/Unsplash autorisent l'usage mais Unsplash exige de ne pas revendre, Pexels recommande l'attribution) |

Ce que l'ancien projet contenait et qui **n'a pas été repris** : Google OAuth, chatbot serveur, API tokens, PDF (fpdf/tcpdf), queue d'emails maison, scraping, « notify-launch » (un handler AJAX `idc_notify_launch` existe pourtant côté WordPress — à qualifier).

## 3. Code présent mais non exécuté ou abandonné (site WordPress)

| Élément | Preuve | Classement | Proposition (à valider) |
|---|---|---|---|
| **Shortcodes V1** `[idc_categories]`, `[idc_artisans]`, `[idc_devis_form]`, `[idc_dashboard]` (`front.php` : `shortcode_*`) | présents dans le contenu des pages #36 accueil, #37 trouver-un-artisan, #38 devis, #39 espace-membre, #64 categories, #65 professionnels, #66 connexion ; **mais aucun gabarit de ces pages n'appelle `the_content()`** (seul `page.php` le fait ; `page-espace-membre.php` redirige) → jamais rendus | code mort fonctionnel (phase « shortcodes » du 15/07 remplacée par le thème autonome) | conserver tant que `page.php` peut servir une page générique ; retirer les shortcodes du contenu des pages ; supprimer `shortcode_dashboard` + `dashboard_artisan/_client` (LOT11) |
| `InfoDevisCore\front::dashboard_artisan()` / `dashboard_client()` (privées) | définies, **0 appel** (grep sur tout le code) | code mort | supprimer (LOT11) |
| **Devis v1** : `admin_post_idc_submit_devis` / `admin_post_nopriv_idc_submit_devis` → `handle_devis_submission()` | enregistrés et donc **exposés en HTTP**, mais `page-devis.php` poste vers `idc_submit_devis2` (`handle_devis_v2`) ; aucun formulaire ne poste vers v1 | **route abandonnée mais active** (surface d'attaque inutile) | désactiver après vérification que v1 n'est utilisé par aucun autre canal (LOT3/LOT11) |
| `idc_msg_unread_count()` (`messages.php:125`) | définie, 0 appel | fonction morte | supprimer ou utiliser (LOT11) |
| `idv_tailwind_config()` (`functions.php:137`) | définie, 0 appel ; commentaire « copie conforme de l'original » ; remplacée par `tailwind.config.js` | vestige du Tailwind CDN | supprimer (LOT11) |
| `admin-pages.php` (menu « Info Devis » dans wp-admin : réglages, modèles d'emails, état du système) | doc : « pages de réglages historiques » ; la SPA couvre les mêmes fonctions ; wp-admin redirige l'équipe vers la SPA sauf `?classic=1` | doublon d'interface | garder comme repli ou retirer après décision (LOT10/11) |
| `wp_ajax_idc_notify_launch` | hérité de la page « prévenez-moi au lancement » (documenté « non pertinent ») | à qualifier | vérifier l'usage puis retirer |
| `uninstall.php` | supprime `idc_stripe_events` (option inexistante ; la vraie est `idc_stripe_event_log`) et ignore 15 options maison | obsolète | mettre à jour (LOT11) |
| En-tête « Version: 1.1.0 » de `infodevis-admin.php` | constante `IDA_VERSION = 1.3.0` | incohérence | aligner |
| `assets/css/transitional.css` (218 l.) | nom « transitoire », enqueué | à qualifier en LOT10 | — |
| Thèmes Astra, Twenty Twenty-Two→Five ; `hello.php` ; Akismet inactif | inactifs | inutiles | supprimer en prod (Akismet : décision) |
| Page WordPress `page-d-exemple` (#2) | page d'exemple par défaut, publiée | donnée inutile | supprimer (LOT5, accord requis) |
| Brouillons `demande_devis` (1) et `rdv` (1) | données | à qualifier (test ?) | LOT5 |
| Comptes `artisan` (#6) et `vermont` (#4) | migrés de la base historique (inscrits avril 2026), rôle artisan | **à qualifier** : réels ou de test ? (la doc du 31/08 a supprimé d'autres comptes de test, ceux-ci ont été conservés) | décision humaine (LOT5/LOT6) — **ne pas supprimer sans accord** |
| `docs/scripts/clean-recette-data.php` | script CLI de nettoyage (dry-run par défaut, refuse la prod) | script de recette | conserver hors web-root ou dans `tools/` |
| `backups/` dans la racine web (5 jeux, 153 Mo, dont `wp-config.php.bak`, `rdv.php.bak`, `tpl-prendre-rdv.php.bak`) | protégé (403) mais sous la racine | anciennes configurations/sauvegardes | déplacer vers `C:\wamp64\backups-infodevis\` puis supprimer du site (accord requis) |
| `themes/info-devis/.vscode/github-accounts.json` | fichier d'outil de développement contenant email + sessionId, **servi en HTTP (200)** | fichier à retirer d'urgence | déplacer hors du site et bloquer `.vscode` (proposé dès maintenant) |
| `themes/info-devis/node_modules/` (14 Mo) | dépendances de build | ne pas déployer (déjà ignoré par Git) | exclure du transfert prod |
| `docs/captures/` (≈ 60 Mo) | captures PNG | documentation lourde | conserver hors Git (déjà) ; LOT13 les réorganisera |
| Polices : 20 fichiers woff2 dont **15 doublons binaires** (Manrope 300-700 = même fichier ; Newsreader normal 400-700 = même fichier ; italic 400 = 500) | md5 | ressources dupliquées (≈ 2/3 du poids des polices) | remplacer par une police variable unique ou 1 fichier par graisse réelle (LOT10) |
| `assets/images/favicon.ico` référencé dans `header.php` | fichier absent du thème (le vrai `favicon.ico` est dans `/assets/icons/`) | lien cassé (404) | corriger le chemin (LOT10) |
| `themes/info-devis/assets/css/tailwind-src.css` | source du build (3 l.) | nécessaire au build | conserver |

## 4. Doublons fonctionnels

| Doublon | Détail | Risque |
|---|---|---|
| Journal des emails ×2 | option `idc_email_log` (50 derniers, `emails.php`) **et** table `wp_idv_email_logs` (`email-logs.php`) | deux sources de vérité pour « l'état des emails » |
| Journal Stripe | option `idc_stripe_event_log` + `uninstall.php` visant `idc_stripe_events` | incohérence de nommage |
| Réglages | pages wp-admin (`admin-pages.php`, `tracking.php`) **et** SPA (`/parametres`) | risque de divergence selon l'écran utilisé |
| Devis | handlers v1 et v2 | voir §3 |
| Sauvegardes | 3 emplacements (`backups/` web, `C:\wamp64\backups\info-devis`, `C:\wamp64\backups-infodevis`) + route REST | dispersion |

## 5. Licences et mentions d'auteur (constaté)

- Code maison : en-têtes « Author: Jonathan — La Nation du Web » (2 plugins, thème). Aucun fichier `LICENSE` dans le dépôt ; la licence du code maison n'est pas déclarée (WordPress impose GPL-compatible pour les thèmes/plugins distribués ; en usage privé, choix libre — décision à prendre pour le mémoire).
- Font Awesome Free 7.0.1 : en-tête de licence conservé ✔.
- Manrope, Newsreader (SIL OFL 1.1) : fichiers présents **sans** copie de licence → ajouter `OFL.txt`.
- Tailwind CSS (MIT), @tailwindcss/forms, container-queries (MIT) : licences dans `node_modules` (non déployées) ; le CSS compilé n'embarque pas de mention — acceptable (MIT), mention recommandée dans la doc.
- Icônes Lucide inlinées dans `icons.js` (ISC) : **aucune mention** → à ajouter.
- Images Pexels/Unsplash : attributions non consignées.
- Documentation : `docs/audit-initial.md` indique « Auteur : Claude (assistant de migration) » ; plusieurs docs portent la marque d'une assistance par outil. À traiter honnêtement dans le dossier mémoire (LOT12) : distinguer ce que l'étudiant a conçu/décidé/validé de ce qui a été produit avec assistance.

## 6. Ce qu'il n'est pas possible d'établir
- La paternité ligne par ligne du code (humain / assistant) : non traçable dans les fichiers.
- Les scripts de migration exécutés le 15/07/2026 : non présents dans le projet (seul le rapport existe).
- L'origine des parties de `chatbot.js`/`portfolio.css` dans l'application historique elle-même (pas d'en-tête de provenance dans l'original).
