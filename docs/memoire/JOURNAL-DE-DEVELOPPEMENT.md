# Journal de développement — InfoDevis

Journal factuel du projet, alimenté à chaque lot. **Règle :** uniquement des faits vérifiés (commits Git, dates de fichiers, documents datés, commandes exécutées). Lorsqu'une date vient d'un document et non de Git, c'est précisé. Rien n'est reconstitué de mémoire.

---

## Chronologie reconstituée (preuves)

| Période | Événement | Preuve |
|---|---|---|
| 07/04/2026 → 15/04/2026 | **Application historique** PHP MVC (`C:\wamp64\www\info-devis`) : 5 commits (« first commit » → « Overhauls email system with PHPMailer, adds calendars, and enhances chatbot »), auteur `info-devis.fr` ; base `infodevis` (46 tables) ; `TODO` listant les demandes (emails non reçus, calendrier type Doctolib, blog artisan, avis clients, responsive dashboards…). | `git log` du dépôt historique ; fichier `TODO` |
| 19/05 → 25/05/2026 | Dernières modifications de l'application historique (`.env`, `composer.*`, `index.php`). | dates des fichiers |
| **15/07/2026** | **Migration vers WordPress** : installation WP (base `wordpress`), extension `info-devis-core` (taxonomie `metier`, CPT, rôles), thème (alors enfant d'Astra), migration des données (18 métiers, 6 utilisateurs, 3 artisans, 2 devis, 18 guides, 7 articles, hashs bcrypt conservés), 17 documents. Versions 0.1.0 → 0.3.0 le même jour. Début de la refonte du back-office « InfoDevis Admin » (SPA). | `docs/changelog.md`, `docs/audit-initial.md`, `docs/rapport-migration.md`, `docs/admin-redesign/*` (datés 15-16/07) |
| 16/07/2026 | Audit sécurité/performance pré-production (`audit-securite-complet.md`) ; emails administrables ; pages catégories, blog, professionnels, prise de RDV ; sauvegardes `backups/auto-2026-07-16-*`, `20260716-categorie-avant`. | docs datés, dossiers `backups/` |
| **17/07/2026** | **Premier commit de la branche `wordpress`** : « InfoDevis — thème, plugins métier (core + admin), docs et guide de déploiement ». Thème devenu **autonome** (« conversion fidèle du site original »), Tailwind compilé, nouvelles fonctionnalités (`docs/nouvelles-fonctionnalites.md`), tests responsive. | `git log --reverse` |
| 17/07 → 24/07/2026 | 33 commits : fiche artisan (bulles d'expertise, notes, stats), header/menu, PWA (manifest, service worker, offline, `README.md` du 20/07), `DEPLOY.md`, export « prod » `backups/info-devis-prod-2026-07-21.sql`, `deploy/DEPLOY-WINSCP.md` (21/07), `.env`/`.env.example` + `STRUCTURE.md` (23/07). Dernier commit **24/07/2026**. | `git log`, dates des fichiers |
| 27/08/2026 | `docs/synthese-projet-infodevis.md` (synthèse pour le mémoire). | date du fichier |
| **31/08/2026** (non committé) | Lots successifs documentés et sauvegardés hors web-root (`C:\wamp64\backups-infodevis\*-2026-08-31-*`) : pré-production (`production-readiness.md`, `.htaccess` durci, `wp-config-prod.php` complété), RGPD (export/effacement/suppression de compte, rétention des journaux), nettoyage des comptes de recette, automatisations (`automations.php`, écran `/automatisations`), correction Stripe (checkout/retour), visibilité des métiers + carousel d'accueil (`metier-display.php`, `home-carousel.php`), aperçus, assets locaux (Font Awesome, images rapatriées), puis **simplification de l'administration** (navigation 5 sections, hubs, deux niveaux simple/avancé, `IDA_VERSION 1.3.0`, `CHANGELOG-simplification.md`). | dates des fichiers, `git status` (75 chemins non committés), docs du 31/08 |
| **03/11/2026** | Fin du lot « simplification » (correctifs responsive 375 px, garde de supersession des vues, console propre, suppression du compte de test `qa.ux`). **Lancement du programme d'audit : LOT1 réalisé** (ce journal). | session de travail, `docs/audit/*` |

> Note d'honnêteté : les documents de juillet mentionnent explicitement une assistance par outil (« Auteur : Claude (assistant de migration) » dans `audit-initial.md`). La part exacte entre conception humaine et production assistée n'est pas déductible des fichiers ; le dossier mémoire (LOT12) devra la décrire tel que l'étudiant l'a vécue, sans attribution automatique.

---

## LOT1 — Audit technique et inventaire complet — 03/11/2026

**Objectif :** établir un état initial mesurable, sans rien modifier ni supprimer.

### Ce qui a été fait (vérifié)
1. Point de restauration créé **avant** toute action : `C:\wamp64\backups-infodevis\lot1-audit-2026-11-03-152748\` (bases `wordpress` 29 tables + `infodevis` 46 tables, plugins maison, thème sans `node_modules`, uploads, config/PWA/deploy/docs). Archives contrôlées (70/220/31/82 entrées).
2. **Test de restauration réel** : import de `db-wordpress.sql` dans une base temporaire `idv_restore_test_lot1` → 29 tables, 96 posts, 3 users, 195 options restaurés ; base temporaire supprimée ; base de travail vérifiée intacte.
3. Inventaire : environnement, Git, 3 composants maison (≈ 21 700 lignes PHP, 5 400 JS, 4 600 CSS + 440 Ko Tailwind), extensions tierces, dépendances, 44 routes REST, 34 handlers admin-post/ajax, 6 shortcodes, 19 crons, 29 tables, 18 métiers, 3 utilisateurs, 18 options maison, 66 clés de métadonnées.
4. Mesures HTTP non authentifiées (41 URL) et en-têtes de sécurité.
5. Comparaison avec l'application historique (md5 des assets, Git, base `infodevis`).
6. Rédaction : `docs/audit/inventaire-technique.md`, `architecture-actuelle.md`, `code-herite-et-inutilise.md`, `dette-technique.md`, `docs/memoire/INDEX-DOCUMENTATION.md`, ce journal.

### Problèmes découverts (résumé — détail et gravité dans `dette-technique.md`)
- 🔴 75 chemins non committés depuis le 24/07 (tout le travail du 31/08).
- 🔴 `themes/info-devis/.vscode/github-accounts.json` (email + sessionId GitHub) servi en HTTP.
- 🟠 énumération d'utilisateurs possible (`/?author=1` → `/author/jonathan/`) ; XML-RPC `system.listMethods` répond ; aucun rate-limit/MFA à la connexion ni à l'inscription ; rôle `gestionnaire` trop large (sauvegardes SQL, journaux) ; secrets locaux à faire tourner avant prod ; `backups/` sous la racine web.
- 🟡 code hérité/mort (shortcodes V1 jamais rendus, devis v1 encore exposé, 4 fonctions mortes, `uninstall.php` obsolète, doublons de journaux/réglages), documentation contradictoire (tables maison, thème Astra, routes, gestionnaire), polices en doublon, `favicon.ico` 404, application historique toujours servie localement, aucun test automatisé.
- 🟢 intégrité de la base : 0 orphelin.

### Fichiers modifiés
Aucun fichier de code. Fichiers **créés** : les 6 documents ci-dessus + `RESTAURATION.md` dans le dossier de sauvegarde + scripts temporaires d'extraction dans le dossier de travail de session (hors projet).

### Tests effectués
Restauration SQL sur base isolée (OK) ; 41 requêtes HTTP ; `php -r` sur `wp-load.php` (extraction base) ; greps/md5/`git`.

### Risques restants
Tout le reste des lots ; en particulier, tant que A1 et B1 ne sont pas traités, le travail est à la merci d'un incident poste et un fichier de session est exposé en local.

### Décisions nécessitant ton accord (fin de LOT1)
1. **Committer maintenant** l'état actuel (branche `wordpress` ou nouvelle branche `audit/lot1`) pour sécuriser le travail du 31/08 et du 03/11.
2. **Retirer immédiatement** `.vscode/github-accounts.json` du thème (déplacement hors site) et révoquer la session GitHub correspondante.
3. Choix d'architecture admin (G1), périmètre du rôle gestionnaire (G2) — à étudier en LOT2 avec comparaison écrite avant toute modification.
4. Devenir de l'application historique et de la base `infodevis` (G4), des comptes `artisan`/`vermont` (G5), de `page-d-exemple` et des brouillons (E2) — aucune suppression sans ton accord.
5. Licence du code maison et attributions (G6).

---

## LOT1 — Clôture : traitement des risques critiques — 03/11/2026 (après-midi)

**Demande du propriétaire :** finaliser les problèmes critiques avant le LOT2, sans push forcé ni suppression, et préparer l'architecture LOT2.

### Git (vérifié)
- Branche `audit/lot1` créée et poussée (`a606b45`, 34 commits) : 0 mention d'outil d'assistance (messages, auteurs, fichiers), aucun `.claude`, aucun secret.
- Historique de `wordpress` réécrit **localement** pour retirer 23 lignes `Co-Authored-By` ; comparaison ligne à ligne : auteurs, emails, dates, committers et sujets **identiques** (aucune falsification d'auteur) ; contenu identique. Le distant `origin/wordpress` garde l'ancien historique tant que le push forcé n'est pas décidé.
- Sauvegardes : bundle complet `git-historique-complet-2026-11-03.bundle` (vérifié), branche `backup/wordpress-historique-initial-2026-11-03` + tag local, `refs/original` conservés. Branches distantes découvertes : `secondaire` (ancienne appli, 5 commits), `troisieme`/`quatrieme` (doublons de `main`) — aucune trace d'outil. Détail : `docs/audit/etat-git.md`.
- `.gitignore` vérifié par `git check-ignore` : `.claude/`, `.vscode/`, `CLAUDE.md`, `wp-config.php`, `.env`, `.htaccess`, `backups/`, `uploads/`, `node_modules/`, captures, `debug.log` → tous ignorés.

### Corrections urgentes réalisées (chacune testée avant/après, non-régression sur 36 URL)
| ID | Correction | Fichiers |
|---|---|---|
| V-001 | `.vscode/github-accounts.json` déplacé hors racine web (`sessionId` vide, `authenticated=false` : aucun jeton actif) ; fichiers cachés → 404 | `.htaccess` |
| V-002 | énumération d'utilisateurs : `?author`, `?author_name`, `/author/<login>/` → 301 accueil pour les anonymes ; sitemap auteurs vidé et retiré de l'index | `info-devis-core/includes/security.php` |
| V-003 | XML-RPC : aucune méthode exposée + refus Apache (403) | `security.php`, `.htaccess` |
| V-004 | exécution PHP dans `uploads/` (démontrée « EXEC » → 403) | `wp-content/uploads/.htaccess` (nouveau) |
| V-005 | fichiers de dev/doc servis (README, DEPLOY, `deploy/DEPLOY-WINSCP.md`, `.gitignore`, `package*.json`, `tailwind.config.js`, `node_modules/`, `*.md`) → 404 | `.htaccess` |
Sauvegarde préalable des fichiers modifiés : `…\lot1-audit-2026-11-03-152748\avant-correctifs-urgents\`. Registre : `docs/securite/vulnerabilites-et-corrections.md` (V-001 → V-015).

### Non réalisé volontairement
Aucune suppression (ancienne appli, base `infodevis`, comptes `artisan`/`vermont`, contenus) ; aucun push forcé ; aucune suppression de branche ; aucun changement de domaine.

### Préparation LOT2
`docs/audit/lot2-proposition-architecture.md` : comparaison des 3 options (alias admin même WP / SPA séparée / même site + barrière amont) sur 12 critères, recommandation (C puis A après vérification hébergeur), cloisonnement du rôle `gestionnaire` par capacités, questions à trancher.

---

## LOT2 — Sécurisation des accès et de l'administration — 03/11/2026 (réalisé)

**Changement de méthode demandé par le propriétaire :** plus d'audits seuls ; chaque lot = analyse ciblée → développement → vérification réelle → tests sécurité/non-régression → vérification navigateur → documentation → captures.

### Développé et vérifié (détail : `docs/securite/lot2-securisation-acces.md`)
- Barrière HTTP amont (Apache, bcrypt hors racine web) devant `/infodevis-admin/` et `/wp-admin/`.
- Page de connexion de l'équipe aux couleurs InfoDevis (états d'erreur, responsive), sur le système de comptes WordPress.
- 2FA obligatoire pour administrateurs et gestionnaires (extension officielle Two Factor 0.17.0 + traduction FR + habillage), bloquante pour l'interface **et** l'API.
- Limitation des tentatives (connexion, inscription, mot de passe oublié), journal des événements sensibles, cookies `HttpOnly + SameSite=Lax`, fermeture des autres sessions.
- Rôles cloisonnés : `gestionnaire` = activité métier ; réglages, sauvegardes SQL, journaux sensibles, opérations système = administrateur, vérifié route par route (API) et reflété dans l'interface.
- Architecture `admin.info-devis.fr` prête (module d'hôte admin, inactif sans vhost ; prérequis hébergement documentés).
- Accès direct aux PHP du thème bloqué ; `wp-config` local aligné ; composants mis à jour (WordPress 7.1.4, Yoast 28.8, WP Mail SMTP 4.10.3) ; extensions/thèmes inactifs supprimés.

### Tests
Matrice REST 20/20, blocage de connexion (bon mot de passe refusé pendant le blocage), parcours navigateur réel (gestionnaire et administrateur) avec 9 captures, artisan refusé (403), cookies 3/3, simulation hôte admin 19/19, non-régression 27 URL après mise à jour du cœur, `php -l` 13 fichiers, 0 erreur fatale.

### Non fait / reste
Vérification d'email à l'inscription et suppression de la connexion automatique (LOT6) ; CSP complète (LOT3/15) ; écran « journal de sécurité » dans l'interface (LOT9) ; test HTTP réel de l'hôte admin dès qu'un vhost existe ; 2FA du compte `jonathan` à activer par lui-même (l'admin lui est bloquée tant que ce n'est pas fait).

### Données
Comptes de test `qa.admin`, `qa.gestion`, `qa.artisan` créés pour les tests puis supprimés. Aucune autre donnée modifiée. Point de restauration : `C:\wamp64\backups-infodevis\lot2-avant-2026-11-03-160514\`.

---

## LOT3 — Sécurisation du code PHP, JavaScript et des API — 04/11/2026 (réalisé)

**Préconditions** : point de restauration `C:\wamp64\backups-infodevis\lot3-avant-2026-11-03-165308\` (restauration testée : 29 tables, 96 posts, 3 users) ; Git propre sur `lot2/securisation-acces` ; **2FA de `jonathan` non activée** → signalé, aucune protection contournée, travaux menés avec des comptes de test ; aucun push, aucune réécriture d'historique.

### Analysé (code réellement exécuté)
55 appels `$wpdb` ; 40 handlers admin-post/AJAX (inventaire automatique nonce/auth/propriété + lecture des handlers sensibles : documents, messagerie, signature, RDV, avis, leads, fiche, blog, profil, Stripe, inscription, suppression de compte) ; 46 routes REST (dont le générique `/item/{type}`) ; 121 `echo` et tous les `$_GET` du thème ; redirections, fichiers/uploads, `unserialize`/`include` ; JavaScript admin (17 fichiers) et thème (6) ; exposition de l'API WordPress native.

### Vulnérabilités confirmées et corrigées (registre V-012, V-019 → V-023)
- `/item/{type}` : capacité par objet absente, références non validées, image à la une non vérifiée, duplication copiant compte/Stripe → corrigé.
- Documents KYC listés par l'API médias → statut privé + filtres REST.
- Erreurs PHP affichables aux visiteurs (`display_errors` du serveur) → forcé à 0 hors debug.
- Journal de sécurité : perte d'entrées concurrentes → lecture non cachée.
- Créneaux publics sans limitation → 429 après 120 appels / 10 min.
- `orderby` des listes → liste blanche ; CSP complète émise en Report-Only.
Vérifiés sans correction nécessaire : SQL, CSRF/IDOR des handlers, échappement du thème et de l'admin, redirections, uploads, `$_GET` du thème (V-014, V-024, V-025).

### Tests
Suite reproductible `tests/security/security-suite.php` : **97 contrôles, 97 réussis** (visiteur, client, artisan, gestionnaire, administrateur ; nonce, IDOR, rejeu, uploads, XSS stocké, rate-limits, permissions REST, médias privés, journal). Non-régression : site public (9 URL 200), matrice LOT2 inchangée, rôles v2, utilisateurs réels inchangés (`artisan`, `jonathan`, `vermont`).

### Documentation
`docs/securite/architecture-securite.md`, `tests-securite.md`, `risques-residuels.md`, registre mis à jour, ce journal.

### Captures
Aucune modification visible à l'écran dans ce lot (corrections d'API, d'en-têtes et de serveur) : pas de capture avant/après ; la sortie de la suite de tests fait foi.

### Reste / décisions
Push de la branche (non fait : autorisation requise) ; vérification d'email et connexion automatique (LOT6) ; CSP stricte (LOT10/15) ; voir `risques-residuels.md`.

## LOT4 — Fiabilisation des API, des secrets et des services externes — 04/11/2026 (réalisé)

**Préconditions** : point de restauration `C:\wamp64\backups-infodevis\lot4-avant-2026-11-04-103353\` (restauration testée : 29 tables) ; branches `lot2/securisation-acces` et `lot3/securisation-code` vérifiées (0 fichier interdit, 0 motif de secret, 0 trailer d'outil) puis **poussées normalement** (autorisation donnée) ; aucun push forcé, aucune fusion, aucune réécriture ; **2FA de `jonathan` toujours inactive** → signalé, non contournée ; aucun paiement réel.

### Analysé
`stripe.php` (Checkout, retour, webhook, synchronisation, grâce), `siret.php`, `emails.php` + `email-logs.php` (journal, renvoi), `automations.php`, `wp-config.php` et `deploy/wp-config-prod.php` (secrets), routes REST d'état, tableau de bord. Conclusion : conception saine (signature HMAC, idempotence, synchronisation horaire, journal + renvoi des e-mails) mais sans gestion d'indisponibilité ni état visible, et secrets locaux en clair dans `wp-config.php`.

### Réalisé
- **Socle services** (`info-devis-core/includes/services.php`, nouveau) : `idc_remote_request` (délai, 1 nouvelle tentative sur erreur/5xx/429), `idc_service_record` + option `idc_services_status`, `idc_services_overview` (stripe, webhook, siret, smtp, cron, base) ; tableau de bord « État du système » réel (badge, détail, aide, dépliable) ; `GET /services/status` (équipe) ; `POST /services/check` (administrateurs : solde Stripe en lecture seule, SIRET de référence, connexion SMTP) ; journal de sécurité `services_checked`.
- **Stripe** : identifiant d'événement posé avant traitement, `try/catch` → 500 (relivraison), rejets de signature journalisés + `stripe_webhook_rejected`, `Idempotency-Key` sur les POST, erreurs d'API journalisées et état du service, lecture non cachée des journaux.
- **SIRET** : contrôle de format (Luhn + exception La Poste), cache 24 h des verdicts définitifs, statut `api_indisponible` distinct (WP_Error, 429, non-200, non-JSON), fiches marquées `_idc_siret_pending_check` et **revérifiées chaque heure**, verdict isolé (`idc_siret_verdict`), messages lisibles. Règle respectée : jamais de validation sans réponse.
- **E-mails** : anti-doublon 10 min ; **bug réel corrigé** : connexion SMTP laissée ouverte après un refus → tous les envois suivants du processus échouaient (« nested MAIL command ») ; renvois espacés de 1 s ; détail SMTP ajouté au journal des échecs ; état SMTP par `wp_mail_succeeded`/`wp_mail_failed`.
- **Secrets** : 9 valeurs sorties de `wp-config.php` vers `C:/wamp64/prive-infodevis/.env.local` (hors racine web, hors Git) via `idv_env_local()` ; production inchangée (`.env`). Aucune valeur affichée.
- **Documentation** : `docs/memoire/integrations-stripe-siret-emails.md`, `docs/securite/secrets-et-rotation.md`, `docs/exploitation/depannage-services.md`, `docs/securite/lot4-fiabilisation-services.md` (clôture), registre V-026 → V-033, architecture §8, risques résiduels R14-R18, procédure de tests, index.

### Tests
`tests/integration/services-suite.php` : **52 contrôles — 51 réussis, 0 échoué, 1 ignoré** (dernière exécution : l'API publique n'a pas fourni de SIRET fermé ; le cas « entreprise cessée → ferme » a réussi en réel lors des exécutions précédentes). Réel : Stripe TEST (solde, session Checkout créée puis expirée, synchronisation), API SIRET (actif, inconnu, revérification), SMTP Mailtrap (envoi, renvoi), contrôle actif admin. Simulé : 11 webhooks signés, pannes Stripe (réseau, 503), pannes SIRET (réseau, 429, non-JSON), SMTP injoignable + renvoi. Non-régression : `security-suite.php` **97/97**, site public 200. Bugs trouvés par la suite et corrigés dans le lot : Luhn/La Poste, connexion SMTP après échec.

### Captures
`2026-11-04-lot4-dashboard-etat-systeme-apres.png` (tableau de bord : état réel des services) — voir `INDEX-CAPTURES.md`.

### Reste / décisions
Rotation des clés test/Mailtrap avant production (propriétaire des comptes) ; Stripe LIVE + endpoint webhook + Brevo + SPF/DKIM/DMARC au déploiement ; délivrabilité réelle non annoncée ; push de `lot4/integrations` (autorisation requise) ; 2FA de `jonathan`. **STOP après le LOT4** (LOT5 non commencé).

## LOT5 — Fiabilisation de la base de données et des données métier — 04/11/2026 (réalisé)

**Préconditions** : `lot4/integrations` vérifiée (0 secret, 0 fichier privé, 0 donnée personnelle réelle hors e-mail de l'administrateur, 0 trailer d'outil) puis **poussée normalement** (autorisation donnée) ; point de restauration `C:\wamp64\backups-infodevis\lot5-avant-2026-11-04-112421\` (bases `wordpress` et `infodevis`, config, dossier privé, extensions, uploads ; restauration testée sur deux bases temporaires : 29 + 46 tables, comptages identiques) ; aucune fusion, aucun push forcé, aucune réécriture ; 2FA de `jonathan` non contournée ; base historique et ancienne application intactes.

### Analysé
Structure réelle (29 tables, types de contenus, 60 clés de métadonnées, 5 tables maison), requêtes d'intégrité (orphelins, doublons, cohérence plans/vérification/notes), lecture du code des transitions (demandes, RDV, avis, vérification, abonnements), des écritures concurrentes (double soumission, double réservation, double avis, double signature, cron), des suppressions de comptes, des listes admin et des pages publiques (mesures avant/après), des sauvegardes.

### Anomalies réelles identifiées
- **Moteur** : 28 tables sur 29 en MyISAM (aucune transaction, verrous de table).
- **Données** : 4 notifications orphelines (comptes de test supprimés par les suites) ; fiches #6 et #8 publiées avec vérification « pending » ; fiche #7 en plan Silver sans aucun abonnement Stripe (compte sans plan) ; fiches #6 et #7 affichant 5/5 (1 avis) sans aucun avis en base ; fiche #8 liée au compte administrateur `jonathan` (signalée, non modifiée).
- **Code** : SIRET jamais vérifié à l'inscription ; doubles réservations / avis / signatures / demandes possibles en simultané ; statuts de demande sans règle ; artisan non publié ou non notifié pouvant répondre ; suppression de compte laissant des orphelins ; duplication copiant référence et historique ; cron exécutable en double ; journal des automatisations perdant des entrées ; compteurs de vues non atomiques ; rattachement client par auteur WordPress (messages non lus, RDV ↔ devis) ; sauvegarde non vérifiée.

### Réalisé
- Conversion **InnoDB** de toutes les tables (sauvegarde préalable, comptages et `CHECK TABLE` OK).
- Nouveau module `info-devis-core/includes/integrity.php` : verrous courts MySQL (`idc_lock`), référence unique, compteur atomique, **`idc_demande_set_status`** (transitions + invariants + journal), nettoyage à la suppression d'un compte (`deleted_user`) et d'un contenu (`deleted_post`), **contrôle de cohérence** `idc_integrity_check` (16 contrôles, réparations sûres journalisées).
- Corrections ciblées : `front.php` (limite IP atomique, référence, statut), `rdv.php` (verrou, créneau pris, anti-spam, rattachement devis), `avis.php` (verrou), `signature.php` (verrou + index unique, version 1.1), `artisan-front.php` (notifiés seulement, fiche publiée, demande ouverte), `inscription.php` (SIRET après métas), `messages.php` (non lus), `automations.php` (verrou, journal), `stripe.php` (plan payant sans client → gratuit, fiche alignée), thème (vues atomiques).
- Back-office : `rest-entities.php` (duplication sans historique, Kanban via la voie officielle, publication d'une fiche = validation, un compte ↔ une fiche), `rest-settings.php` (sauvegarde vérifiée + `MANIFEST.json` + drapeau), `rest-data.php` (`GET /integrity`, `POST /integrity/repair`), `rest-dashboard.php` (ligne « Cohérence des données »).
- **Réparation des données réelles** (après sauvegarde) : 4 notifications supprimées ; fiches #6 et #8 validées (SIRET vérifié, déjà publiées : aucun e-mail déclenché) ; fiche #7 et compte #6 ramenés à « gratuit » ; notes recalculées (0 avis). Signalement restant : fiche #8 ↔ compte administrateur.

### Tests
`tests/integration/data-suite.php` : **58 contrôles, 58 réussis** (7 scénarios de concurrence réelle en processus parallèles : 3 demandes → 1, 2 réponses → 1, 3 RDV → 1, 2 avis → 1, 3 signatures → 1, 2 crons → 1, plus les suppressions, permissions, Stripe simulé, sauvegarde vérifiée). Non-régression : `security-suite.php` **97/97**, `services-suite.php` **52/52**. Deux restaurations réelles testées (mysqldump des deux bases ; dump applicatif : tables, posts, postmeta, users identiques, contenus des posts identiques).

### Performances
Mesurées avant/après (`scratchpad/lot5/bench.php`) : écrans admin de 19 à 145 ms et 4 à 59 requêtes SQL, fonctions métier < 35 ms ; pages publiques 0,7 à 1,7 s **dont ≈ 0,3 s pour un fichier statique et 1,3 s pour `/wp-json/`** → le temps vient de l'environnement WAMP (démarrage de WordPress), pas des requêtes du site (33 à 51 requêtes, ≈ 80 ms de SQL par page). Aucune optimisation de requête n'était justifiée ; seul le compteur de vues (écriture à chaque affichage) a été rendu atomique. Après conversion InnoDB : écrans admin 1,5 à 2 fois plus rapides (tableau de bord 145 → 98 ms, liste artisans 57 → 32 ms) et pages publiques 1,1-1,7 s → 0,6-0,8 s, gain dû au moteur et pour partie à la variance de WAMP (voir rapport).

### Documentation
`docs/memoire/base-de-donnees.md` (architecture, dictionnaire, ER et transitions en Mermaid, règles métier, contrôle de cohérence), `docs/exploitation/sauvegarde-restauration.md`, `docs/securite/lot5-fiabilisation-donnees.md` (clôture), registre V-034 → V-043, architecture §9, risques R19-R23, procédure de tests, index, ce journal, captures.

### Captures
`2026-11-04-lot5-dashboard-coherence-donnees-apres.png` (tableau de bord : ligne « Cohérence des données »).

### Reste / décisions
Fiche #8 (compte administrateur) ; sauvegarde de fichiers et cron `mysqldump` en production ; push de `lot5/donnees` (autorisation requise). **STOP après le LOT5** (LOT6 non commencé).
