# LOT5 — Fiabilisation de la base de données et des données métier : rapport de clôture (04/11/2026)

Branche locale `lot5/donnees` (non poussée : autorisation requise). Point de restauration `C:\wamp64\backups-infodevis\lot5-avant-2026-11-04-112421\` (deux bases, config, dossier privé, extensions, uploads ; restauration testée). Base historique `infodevis` et ancienne application intactes. Compte `jonathan` non touché.

## 1. Anomalies réelles identifiées

| # | Constat | Preuve | Gravité |
|---|---|---|---|
| 1 | **28 tables sur 29 en MyISAM** : pas de transactions ni de verrous de ligne, pas de récupération après crash | `information_schema.tables` | haute |
| 2 | **4 notifications orphelines** (comptes supprimés par les suites de tests : `wp_delete_user` ne nettoyait rien) | `LEFT JOIN wp_users` | moyenne |
| 3 | **Fiches #6 (targareyn) et #8 (Jourdan et Fils) publiées avec vérification « pending »** bien que SIRET vérifié | métas | moyenne |
| 4 | **Fiche #7 (Germain Roux S.A.) en plan Silver sans aucun abonnement ni client Stripe** (compte #6 sans plan) | métas compte / fiche | moyenne |
| 5 | **Fiches #6 et #7 affichant 5/5 (1 avis) sans aucun avis en base** (données de migration) | 0 `avis` en base | faible |
| 6 | Fiche #8 liée au compte administrateur `jonathan` (sans rôle artisan) | méta `_idc_user_id` | signalement |
| 7 | **SIRET jamais vérifié à l'inscription** (hook exécuté avant l'écriture des métas) | test réel d'inscription : fiche `pending`, méta absente | haute |
| 8 | **Doubles écritures possibles en simultané** : RDV (même créneau), avis (même client/artisan), signature (même demande), demande de devis (même IP) | 3 processus parallèles → 3 RDV / 3 demandes ; 2 → 2 avis | haute |
| 9 | **Statuts de demande sans règle** (Kanban), demande signée pouvant revenir « en attente » ; artisan non publié ou non notifié pouvant répondre ; réponse sur demande close | revue + tests | moyenne |
| 10 | **Suppression de compte laissant des références orphelines** (fiche, RDV, avis, demandes, messages, notifications) ; suppression définitive d'une demande laissant messages/signatures | revue + base | moyenne |
| 11 | Duplication back-office copiant référence, artisans notifiés, réponses, signature ; référence sans contrôle d'unicité | revue | faible |
| 12 | Cron exécutable en double (rappels en double) ; journal des automatisations perdant des entrées ; compteurs de vues non atomiques ; rattachement client par auteur WordPress (messages non lus = 0 pour une demande anonyme, RDV ↔ devis) | revue + test | faible |
| 13 | **Sauvegarde applicative jamais vérifiée** ni testée en restauration | revue | moyenne |

Aucune anomalie trouvée sur : liens demande ↔ métier, réalisations ↔ fiches, messages / signatures / documents (0 orphelin), compteurs de la taxonomie, modèles d'e-mails (tous les modèles appelés existent), références de demande (0 doublon), comptes artisan sans fiche (0).

## 2. Corrections effectuées (registre V-034 → V-043)

1. **InnoDB** sur les 29 tables (10,6 s, comptages et `CHECK TABLE` identiques, site 200).
2. **Module `integrity.php`** (nouveau) : verrous courts `GET_LOCK`, référence unique, compteur atomique, `idc_demande_set_status` (transitions, invariants, journal), nettoyage `deleted_user` / `deleted_post`, contrôle de cohérence (16 contrôles) avec réparations sûres journalisées.
3. **Parcours** : limite par IP posée atomiquement avant l'insertion d'une demande ; RDV sous verrou par fiche + contrôle du créneau pris + anti-spam aligné ; avis sous verrou ; signature sous verrou + **index UNIQUE** ; réponses aux opportunités limitées aux artisans notifiés, fiche publiée, demande ouverte ; SIRET vérifié à l'inscription ; messages non lus et rattachement RDV ↔ devis par la règle commune (compte ou e-mail).
4. **Abonnements** : synchronisation horaire ramène à « gratuit » tout plan payant sans client Stripe et aligne la fiche sur le compte.
5. **Back-office** : duplication sans historique métier (nouvelle référence), Kanban via la voie officielle, « publier » une fiche = la valider, un compte ↔ une fiche (409), API `/integrity` + `/integrity/repair` (administrateurs), ligne « Cohérence des données » sur le tableau de bord.
6. **Automatisations** : verrou non bloquant (exécution unique), journal relu sans cache. **Thème** : vues incrémentées en une requête.
7. **Sauvegardes** : vérification après écriture (lignes par table), SHA-256, `MANIFEST.json`, drapeau `verified`, journal ; procédure manuelle de restauration documentée.
8. **Réparation des données réelles** (via le contrôle de cohérence, après sauvegarde) :

| Donnée | Avant | Après |
|---|---|---|
| notifications #29-32 | comptes #21/#26/#31/#48 inexistants | supprimées |
| fiche #6 | publiée, vérification `pending`, badge `referenced`, note 5.00 (1) | `validated`, badge `verified`, note 0 (0) |
| fiche #8 | publiée, vérification `pending`, badge `referenced` | `validated`, badge `verified` |
| fiche #7 / compte #6 | plan `silver` / aucun plan, aucun client Stripe, note 5.00 (1) | `gratuit` / `gratuit`, note 0 (0) |
| fiche #8 ↔ `jonathan` | compte administrateur | **inchangé** (décision du propriétaire) |

Aucun e-mail n'a été déclenché par ces réparations (fiches déjà publiées). Tout est réversible depuis le point de restauration.

## 3. Données préservées
Comptes `jonathan`, `vermont`, `artisan` (mots de passe, rôles, 2FA inchangés) ; les 3 fiches, 2 demandes, 1 RDV, 1 réalisation, 18 guides, 7 articles, 45 pages, 18 métiers, options et journaux ; base historique `infodevis` (46 tables) et ancienne application ; aucune suppression hors les 4 notifications orphelines et les données de test des suites.

## 4. Tests exécutés
- `tests/integration/data-suite.php` : **58/58** (concurrence réelle : 3 demandes simultanées → 1, 2 réponses → 1, 3 RDV → 1, 2 avis → 1, 3 signatures → 1, 2 crons → 1 ; inscription réelle avec SIRET simulé actif / fermé / en panne ; transitions ; suppressions ; permissions ; Stripe simulé ; sauvegarde vérifiée).
- Non-régression : `tests/security/security-suite.php` **97/97** ; `tests/integration/services-suite.php` **52/52** ; site public 200.
- Restaurations réelles : mysqldump des deux bases → bases temporaires (29 + 46 tables, comptages identiques) ; dump applicatif → base temporaire (tables, posts, postmeta, users identiques ; posts identiques id + titre + contenu).
- Vérification navigateur : tableau de bord administrateur, ligne « Cohérence des données » (capture).

## 5. Performances avant / après
Même script, même machine (WAMP, Windows), meilleur de 3 essais, cache objet vidé avant chaque mesure.

| Mesure | Avant (MyISAM) | Après (InnoDB) |
|---|---|---|
| GET /dashboard | 144,6 ms · 59 req | 98,4 ms · 60 req |
| GET /list/artisan | 56,9 ms · 12 req | 31,8 ms · 12 req |
| GET /list/demande | 37,6 ms · 10 req | 23,4 ms · 10 req |
| GET /list/client | 25,0 ms · 6 req | 14,9 ms · 6 req |
| GET /payments | 63,3 ms · 18 req | — (voir fichier de mesure) |
| idc_match_artisans | 27,0 ms | 16,9 ms |
| idc_rdv_slots (14 j) | 19,9 ms | 16,3 ms |
| Requête la plus lente (options autoload) | 9-12 ms | 2-3 ms |
| Pages publiques (Apache) | 1,13-1,73 s | 0,62-0,82 s |

Lecture honnête : les écrans admin et les fonctions métier sont déjà rapides à ce volume (3 fiches, 2 demandes) et **aucune requête n'a été réécrite** ; le gain mesuré vient du moteur InnoDB (cache de pages) et d'une part de variance de l'environnement. Les pages publiques restent dominées par le démarrage de WordPress sous WAMP (fichier statique ≈ 0,3 s, `/wp-json/` ≈ 1,3 s avant) : 33 à 51 requêtes et ≈ 80 ms de SQL par page, rien de coûteux dans le thème (une requête par carte artisan pour compter les réalisations, négligeable à ce volume ; à surveiller au-delà de quelques centaines de fiches). Fichiers de mesure : `scratchpad/lot5/bench-avant.txt`, `bench-apres.txt` (hors dépôt).

## 6. Fichiers modifiés / créés
- `wp-content/plugins/info-devis-core/includes/integrity.php` (nouveau) ; `info-devis-core.php` (require) ; `includes/front.php`, `rdv.php`, `avis.php`, `signature.php`, `artisan-front.php`, `inscription.php`, `messages.php`, `automations.php`, `stripe.php`.
- `wp-content/plugins/infodevis-admin/includes/rest-data.php` (nouveau) ; `infodevis-admin.php` (require) ; `includes/rest-api.php`, `rest-entities.php`, `rest-settings.php`, `rest-dashboard.php`.
- `wp-content/themes/info-devis/single-guide.php`, `single-realisation.php`.
- `tests/integration/data-suite.php`, `tests/integration/workers/worker.php` (nouveaux).
- Docs : `docs/memoire/base-de-donnees.md`, `docs/exploitation/sauvegarde-restauration.md`, ce rapport, `vulnerabilites-et-corrections.md`, `architecture-securite.md`, `risques-residuels.md`, `tests-securite.md`, journal, index, index des captures, capture.
- Base : moteur des 29 tables ; index `demande_unique` sur `wp_idc_signatures` (version 1.1 via dbDelta) ; données réparées (§2).

## 7. Risques résiduels
R19 (pas de clés étrangères : cohérence par le code + contrôle), R20 (verrous nommés MySQL = un seul serveur), R21 (sauvegarde applicative = base seule, fichiers et cron à prévoir en production), R22 (fiche #8 ↔ compte administrateur, décision humaine), R23 (compteurs de vues derrière un cache de page). Voir `risques-residuels.md`.
