# Pré-production — Analyse des comptes avant suppression

Date : 31/08/2026. **Aucun compte n'a été supprimé.** Emails masqués. `jonathan` (propriétaire réel, ID 1) hors périmètre — jamais touché.

Point technique important : les entités InfoDevis (fiche `artisan`, `demande_devis`, `avis`, `rdv`, `realisation`) sont liées à l'utilisateur par **méta** (`_idc_user_id`, `_idc_client_user_id`, `_idc_artisan_post_id`), **pas** par `post_author`. Supprimer un compte WordPress **ne supprime donc PAS** automatiquement ces contenus : il faut les traiter explicitement (sinon on obtient des fiches/avis/RDV orphelins).

| Compte | ID | Rôle | Email masqué | Fiche | Demandes | RDV | Avis | Réas. | Articles | Stripe | Classe |
|---|---|---|---|---|---|---|---|---|---|---|---|
| admin | 2 | administrator | ad***@info-devis.fr | — | 0 | 0 | 0 | 0 | **6** | non | **À VÉRIFIER** |
| artisan | 6 | artisan | ar*****@info-devis.fr | #7 « Germain Roux S.A. » (publish) | 0 | 0 | 0 | 1 | 1 | non | **À VÉRIFIER** |
| vermont | 4 | artisan | ve*****@gmail.fr | #6 « targareyn » (publish) | 0 | 0 | 1 reçu | 0 | 0 | sub=oui, canceled | **À VÉRIFIER** |
| corlios | 3 | client | co*****@gmail.fr | — | 2 (#9,#10) | 0 | 0 | 0 | 0 | non | **À VÉRIFIER** |
| varcos | 5 | client | va****@info-devis.fr | — | 0 | 0 | 0 | 0 | 0 | non | **À VÉRIFIER** (compte vide) |
| marc.testeur | 7 | artisan | ma**********@example.com | #57 « Plomberie Test SARL » (publish) | 0 | 4 reçus | 1 reçu | 0 | 0 | sub=oui, canceled | **SUPPRIMER AVANT PROD** |
| claire.cliente | 8 | client | cl***…@example.com | — | 0 | 1 | 1 déposé | 0 | 0 | non | **SUPPRIMER AVANT PROD** |
| paul.nouveau | 10 | client | pa***…@example.com | — | 0 | 0 | 0 | 0 | 0 | non | **SUPPRIMER AVANT PROD** |

## Détail & conséquences par compte

- **admin (2)** — 2ᵉ administrateur. **6 articles** rédigés. *Conséquence suppression* : WordPress demandera de **réattribuer ou supprimer** ces 6 articles. Recommandation : décider si ce compte est utile ; si suppression, **réattribuer les articles à `jonathan`**. Mot de passe déjà remis aléatoire.
- **artisan (6)** — compte de démonstration, fiche publiée « Germain Roux S.A. » + 1 réalisation + 1 article. *Conséquence* : la fiche #7, la réalisation et l'article restent en base si on ne les supprime pas explicitement. Recommandation : **À VÉRIFIER** — garder comme fiche vitrine de lancement, ou supprimer compte + fiche + réalisation + réattribuer l'article.
- **vermont (4)** — démo, fiche « targareyn », **1 avis reçu**, historique Stripe TEST (sub annulé). *Conséquence* : supprimer laisserait la fiche #6 et l'avis orphelins. **À VÉRIFIER.**
- **corlios (3)** — client seed (gmail.fr), **2 demandes** (#9, #10). *Conséquence* : les demandes deviennent orphelines si non traitées. **À VÉRIFIER** (probablement seed à supprimer/anonymiser).
- **varcos (5)** — client seed **sans aucune donnée liée**. Suppression **sans conséquence**. **À VÉRIFIER** (candidat facile à supprimer).
- **marc.testeur (7)** — **compte de test évident** (@example.com). Fiche « Plomberie Test SARL » + 4 RDV reçus + 1 avis. *Conséquence* : supprimer doit inclure la fiche #57, les 4 RDV et l'avis (sinon orphelins). **SUPPRIMER** avec ses données liées.
- **claire.cliente (8)** — **test** (@example.com). 1 RDV + 1 avis déposé. *Conséquence* : traiter le RDV et l'avis. **SUPPRIMER** avec données liées. Mot de passe déjà aléatoire.
- **paul.nouveau (10)** — **test** (@example.com), aucune donnée liée. Suppression **sans conséquence**. **SUPPRIMER**.

## Recommandation de traitement (après ta validation)
1. **SUPPRIMER (3)** : `marc.testeur`, `claire.cliente`, `paul.nouveau` + leurs entités liées (fiche #57, RDV, avis).
2. **À VÉRIFIER (5)** : `admin` (réattribuer 6 articles avant), `artisan`/`vermont` (fiches démo : vitrine ou suppression), `corlios` (2 demandes), `varcos` (vide).
3. Utiliser la procédure de nettoyage idempotente (`docs/preproduction-test-data.md` + action admin « Nettoyer les données de recette ») une fois la liste validée.
4. Toujours conserver la sauvegarde `LOT 0/RGPD` avant exécution.

⚠️ Les comptes `@example.com` sont sans ambiguïté des comptes de recette ; les autres (@info-devis.fr, @gmail.fr) sont probablement du seed/démo mais **nécessitent ta confirmation** avant suppression (d'où « À VÉRIFIER »).

---

## Mise à jour du 31/08/2026 — nettoyage exécuté + décision des 5 comptes restants

**Nettoyage effectué** : `marc.testeur`, `claire.cliente`, `paul.nouveau` **supprimés** (+ fiche « Plomberie Test SARL » #57, RDV/avis de test, notifications, 9 demandes `@example.com`, journaux techniques réinitialisés). `jonathan` et les 5 comptes ci-dessous **intacts**. Sauvegarde : `backups-infodevis/avant-nettoyage-2026-08-31-…`.

*Note : WordPress ne journalise pas la dernière connexion par défaut → « dernière activité » = date d'inscription (proxy).*

| Compte | Rôle | Utilité | Contenu associé | Fiche | Demandes | Avis | RDV | Articles | Abonnement | Dernière activité (proxy) | Risque suppression | Recommandation |
|---|---|---|---|---|---|---|---|---|---|---|---|
| **admin** (#2) | administrator | 2ᵉ compte admin générique | 6 articles | — | 0 | 0 | 0 | **6** | — | 07/04/2026 | Moyen — 6 articles à réattribuer | **DÉCISION** : garder si utile, sinon réattribuer articles → `jonathan` puis supprimer |
| **artisan** (#6) | artisan | Fiche de démonstration | fiche + 1 article | #7 « Germain Roux S.A. » (publish) | 0 | 0 | 0 | 1 | — | 13/04/2026 | Moyen — fiche publiée + article + **cover 1,8 Mo** | **DÉCISION** : garder comme vitrine, ou supprimer (fiche+réalisation+cover, réattribuer article) |
| **vermont** (#4) | artisan | Démo (historique Stripe TEST) | fiche | #6 « targareyn » (publish) | 0 | 0 | 0 | 0 | gratuit (Stripe annulé) | 10/04/2026 | Moyen — fiche publiée orpheline si supprimée | **DÉCISION** : garder ou supprimer (fiche+métas Stripe test) |
| **corlios** (#3) | client | Client seed | 2 demandes de devis (gmail) | — | 2 | 0 | 0 | 0 | 10/04/2026 | Faible — 2 demandes à anonymiser/supprimer | **DÉCISION** : supprimer/anonymiser (seed) ou conserver comme démo |
| **varcos** (#5) | client | Client seed **vide** | aucun | — | 0 | 0 | 0 | 0 | 10/04/2026 | **Nul** — aucune donnée liée | **Candidat à suppression sans risque** (vide) |

**Pour décider** : chaque compte est indépendant. `varcos` peut être supprimé sans conséquence. `admin` nécessite la réattribution des 6 articles avant toute suppression. `artisan`/`vermont` = fiches vitrines publiées (les supprimer retire du contenu public de démonstration). `corlios` = 2 demandes de seed. Aucune suppression de ces 5 comptes n'a été effectuée (attente de ta décision explicite).

---

## Décisions exécutées le 31/08/2026 (nettoyage final des comptes)

Sauvegarde préalable : `backups-infodevis/avant-comptes-2026-08-31-…`. Dry-run/analyse des relations effectués avant chaque suppression.

| Compte | Décision | Action réalisée | Résultat |
|---|---|---|---|
| **varcos** (#5) | Supprimer (client vide) | `wp_delete_user` | ✅ supprimé (0 donnée liée) |
| **admin** (#2) | Réattribuer articles → jonathan, puis supprimer | 6 articles (#29-34) réattribués à `jonathan`, compte supprimé | ✅ supprimé ; jonathan passe de 0 à **6 articles** |
| **corlios** (#3) | Analyser ; si seed → supprimer | 2 demandes **confirmées seed/démo** (titre « Isolation – test », ville fictive « Michel-la-Forêt », **aucun nom/email/téléphone de contact stocké**, réf. seed avril/mai, 0 RDV/avis/notif) → 2 demandes supprimées (#9, #10) + compte supprimé | ✅ supprimé (aucune donnée réelle impliquée) |
| **artisan** / Germain Roux (#6) | **NE PAS supprimer** (profil de démo) | aucune | ✅ conservé (fiche #7 publiée + cover 1,8 Mo + 1 article) |
| **vermont** / targareyn (#4) | **NE PAS supprimer** (profil de démo) | aucune | ✅ conservé (fiche #6 publiée) |
| **jonathan** (#1) | Ne jamais toucher | — | ✅ intact + 6 articles réattribués |

**Contrôles post-suppression** : 0 orphelin (`_idc_user_id`, `_idc_client_user_id`, `_idc_artisan_post_id`), 0 usermeta orpheline, front 200 (fiches démo + blog OK), admin 302 (jonathan = seul administrateur). **wp_users total : 3** (jonathan, vermont, artisan).

**État final** : ne restent que les 2 profils de démonstration (artisan/Germain Roux, vermont/targareyn) — conservés volontairement en attente de ta décision sur le contenu initial de production — et le compte propriétaire jonathan.
