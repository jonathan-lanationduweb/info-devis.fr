# Index de la documentation — InfoDevis

Mis à jour le 04/11/2026 (LOT5). Chemins relatifs à `C:\wamp64\www\info-devis.local\`. Les documents sont classés par usage ; la date est celle du fichier. Les documents antérieurs au 03/11/2026 peuvent contenir des affirmations périmées : les écarts connus sont listés dans `docs/audit/architecture-actuelle.md` §9.

## 1. Programme d'audit 2026 (lots numérotés)

| Document | Lot | Contenu |
|---|---|---|
| `docs/audit/inventaire-technique.md` | LOT1 | Inventaire complet : environnement, Git, composants, fichiers et rôles, base de données, API, crons, services, sauvegardes, état initial mesurable |
| `docs/audit/architecture-actuelle.md` | LOT1 | Architecture telle qu'exécutée (schémas Mermaid), flux, modèle de données, écarts doc/code |
| `docs/audit/code-herite-et-inutilise.md` | LOT1 | Provenance (application historique → WordPress), fichiers hérités (preuves md5), code mort, doublons, licences |
| `docs/audit/dette-technique.md` | LOT1 | Problèmes constatés par gravité, rattachés aux lots ; décisions à prendre |
| `docs/audit/etat-git.md` | LOT1 | État Git réel (branches locales/distantes, réécriture des messages, sauvegardes, décisions en attente) |
| `docs/audit/lot2-proposition-architecture.md` | LOT1→LOT2 | Comparaison des 3 architectures public/admin, recommandation, cloisonnement du rôle `gestionnaire`, questions à trancher |
| `docs/securite/vulnerabilites-et-corrections.md` | LOT1→LOT3 | Registre des vulnérabilités (V-001…) avec reproduction, correction, vérification, statut |
| `docs/securite/lot2-securisation-acces.md` | LOT2 | Ce qui a été construit (barrière amont, connexion équipe, 2FA, limitation des tentatives, cookies, rôles, hôte admin), tests, procédures, prérequis hébergement |
| `docs/securite/architecture-securite.md` | LOT3 | Architecture de sécurité couche par couche (serveur, WordPress, API, données) avec le fichier responsable de chaque mesure |
| `docs/securite/tests-securite.md` | LOT3 | Procédure d'exécution et couverture de la suite `tests/security/security-suite.php` (97 contrôles) |
| `docs/securite/risques-residuels.md` | LOT3 | Ce qui reste exposé par construction, ce qui n'a pas été vérifié, et les réductions prévues |
| `tests/security/security-suite.php` | LOT3 | Suite de tests de sécurité reproductible (CLI, local uniquement, données de test autonomes) |
| `docs/memoire/integrations-stripe-siret-emails.md` | LOT4 | Dossier pédagogique des intégrations : Stripe (Checkout, webhook, renouvellements, pannes), API SIRET (verdicts, indisponibilité, revérification), e-mails (journal, renvoi, anti-doublon) — schémas de séquence |
| `docs/securite/secrets-et-rotation.md` | LOT4 | Inventaire des secrets par environnement, où ils ne sont jamais, procédure de rotation par service, quand et comment vérifier |
| `docs/exploitation/depannage-services.md` | LOT4 | Dépannage Stripe / SIRET / e-mails / cron : symptômes, causes, actions, où sont les journaux |
| `docs/securite/lot4-fiabilisation-services.md` | LOT4 | Rapport de clôture : ce qui fonctionne, ce qui a été corrigé, testé en réel vs simulé, reste à configurer, fichiers, risques |
| `tests/integration/services-suite.php` | LOT4 | Suite de tests des services externes (52 contrôles [SIM]/[RÉEL]/[LOCAL], CLI, local uniquement, `--no-network`) |
| `docs/memoire/base-de-donnees.md` | LOT5 | Base de données : architecture, dictionnaire des données, relations (Mermaid), règles métier et transitions, contrôle de cohérence |
| `docs/exploitation/sauvegarde-restauration.md` | LOT5 | Sauvegardes (applicative vérifiée, points de lot), restaurations testées, procédure manuelle de récupération, rétention |
| `docs/securite/lot5-fiabilisation-donnees.md` | LOT5 | Rapport de clôture : anomalies réelles, corrections, données préservées, tests, performances, fichiers, risques |
| `tests/integration/data-suite.php` (+ `workers/worker.php`) | LOT5 | Suite de fiabilité des données (58 contrôles, 7 scénarios de concurrence réelle en processus parallèles, données fictives nettoyées) |
| `docs/memoire/INDEX-CAPTURES.md` | LOT2→LOT13 | Index des captures avant/après par lot |
| `docs/memoire/JOURNAL-DE-DEVELOPPEMENT.md` | tous | Chronologie prouvée + journal par lot |
| `docs/memoire/INDEX-DOCUMENTATION.md` | tous | Ce document |
| *(à venir)* `docs/securite/*` | LOT3 | audit, vulnérabilités/corrections, tests, risques résiduels |
| *(à venir)* `docs/memoire/INFODEVIS-DOSSIER-TECHNIQUE-COMPLET.md` | LOT12 | dossier technique du mémoire |
| *(à venir)* `docs/memoire/captures/` + `INDEX-CAPTURES.md` | LOT13 | historique visuel |
| *(à venir)* `docs/exploitation/GUIDE-COMPLET-INFODEVIS.md` | LOT14 | exploitation et dépannage (guide complet ; `depannage-services.md` en est la première brique) |

## 2. Projet et déploiement (racine)

| Document | Date | Contenu |
|---|---|---|
| `README.md` | 20/07/2026 | présentation, contenu du dépôt, build Tailwind, PWA, RGPD/consentement, polices |
| `STRUCTURE.md` | 23/07/2026 | architecture du code, conventions de préfixes, secrets `.env` |
| `DEPLOY.md` | 20/07/2026 | procédure de déploiement + checklist avant mise en ligne |
| `deploy/DEPLOY-WINSCP.md` | 21/07/2026 | mise en ligne pas à pas chez online.net (WinSCP/phpMyAdmin) |
| `deploy/.env.example`, `deploy/wp-config-sample.php`, `deploy/wp-config-prod.php` | 17-31/07, 31/08 | modèles de configuration (le `.env` réel n'est jamais versionné) |
| `wp-content/plugins/infodevis-admin/CHANGELOG-simplification.md` | 03/11/2026 | lot « simplification de l'administration » (v1.3.0) |

## 3. Migration et historique (juillet 2026)

| Document | Contenu |
|---|---|
| `docs/audit-initial.md` | audit des deux environnements au 15/07 (topologie, appli historique, base `infodevis`, secrets détectés, risques) |
| `docs/matrice-migration.md` | fonctionnalité par fonctionnalité : fichiers/tables/routes historiques → destination WordPress, état |
| `docs/migration-donnees.md` | méthode (lecture seule, idempotence, bcrypt conservé), rejouabilité |
| `docs/rapport-migration.md` | volumes migrés, vérifications, points d'attention |
| `docs/plan-redirections.csv` | correspondance des URL historiques → WordPress |
| `docs/changelog.md` | versions 0.1.0 → 0.3.0 (15/07) |
| `docs/comparaison-original-manques.md` | ce qui manquait au 16/07 par rapport aux ~120 routes de l'original |
| `docs/audit-visuel-original.md`, `docs/plan-correction-theme.md`, `docs/fiche-artisan.md`, `docs/pages-*.md`, `docs/page-prendre-rdv.md`, `docs/nouvelles-fonctionnalites.md` | fidélité visuelle et pages reconstruites |
| `docs/architecture-wordpress.md`, `docs/configuration.md`, `docs/installation.md` | architecture initiale (thème alors enfant d'Astra — périmé sur ce point) |
| `docs/synthese-projet-infodevis.md` | 27/08/2026 — synthèse pour le mémoire (à corriger : tables maison, routes, modèles, thème) |

## 4. Back-office InfoDevis Admin

| Document | Contenu |
|---|---|
| `docs/admin-redesign/architecture.md`, `composants.md`, `navigation.md`, `wireframes.md`, `roadmap.md` | conception de la SPA (15-16/07) |
| `docs/admin-redesign/emails-architecture.md`, `emails-audit.md`, `emails-tests.md` | module emails |
| `docs/admin-redesign/site-editor.md`, `metiers-editor.md`, `metiers-carousel.md`, `preview-system.md` | éditeur d'accueil, métiers, carousel, aperçus (31/08) |
| `docs/api-audit.md` | audit de l'API REST (31/08) |
| `docs/automation-audit.md` | audit des automatisations (31/08) |

## 5. Sécurité, RGPD, conformité

| Document | Contenu |
|---|---|
| `docs/securite.md` | mesures en place et reste à faire (15/07) |
| `docs/audit-securite-complet.md` | audit sécurité/perf/qualité du 16/07 (C1-C2 critiques, H1-H5, recommandations) — plusieurs points corrigés depuis, d'autres toujours ouverts (voir `dette-technique.md` §C) |
| `docs/rgpd.md`, `docs/rgpd-data-lifecycle.md`, `docs/rgpd-data-retention.md`, `docs/rgpd-avis-realisations.md` | principes, cycle de vie des données, durées de conservation, avis/réalisations |
| `docs/legal-information-required.md` | informations à fournir pour les pages légales |
| `docs/preproduction-account-cleanup.md`, `docs/preproduction-test-data.md`, `docs/scripts/clean-recette-data.php` | nettoyage des données de recette (31/08) |

## 6. Fonctionnalités et services

| Document | Contenu |
|---|---|
| `docs/logique-matching.md` | algorithme de mise en relation |
| `docs/stripe.md` | abonnements et webhook (note LOT4 : fiabilisation) |
| `docs/emails.md` | modèles et envoi (note LOT4 : renvoi, anti-doublon) |
| `docs/seo.md` | SEO (Yoast, données structurées, sitemap) |
| `docs/maintenance.md` | sauvegardes et maintenance (15/07) |
| `docs/preproduction-cron.md`, `docs/preproduction-urls.md` | cron système, URLs de production |

## 7. Tests et recette

| Document | Contenu |
|---|---|
| `docs/tests.md` | campagne du 15/07 (HTTP, parcours devis/client/artisan, Stripe test, sécurité) |
| `docs/tests-professionnels.md`, `docs/tests-responsive.md` | pages professionnels, responsive 320→1920 |
| `docs/recette-fonctionnelle.md` | recette du 31/08 |
| `docs/production-readiness.md`, `docs/production-deployment-plan.md` | GO/NO-GO et plan de déploiement (31/08) |

## 8. Captures et sauvegardes

| Emplacement | Contenu |
|---|---|
| `docs/captures/original/`, `wordpress/`, `comparaisons/`, `responsive/` | captures PNG de juillet 2026 (≈ 60 Mo, hors Git) — seront indexées en LOT13 |
| `C:\wamp64\backups-infodevis\lot1-audit-2026-11-03-152748\RESTAURATION.md` | point de restauration LOT1 et procédure |
| `C:\wamp64\backups-infodevis\preprod-2026-08-31-124303\RESTORE-POINT.txt` | point de restauration pré-production |
| `backups/2026-07-15-avant-admin-redesign/RESTAURATION.md` | restauration du point de juillet (dossier à sortir de la racine web) |
