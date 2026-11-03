# Informations légales à compléter humainement

Date : 31/08/2026. ⚠️ **Aucune donnée juridique n'est inventée ici.** Ce document liste précisément les champs à remplir par une personne disposant des informations officielles / d'un conseil juridique, avant mise en production.

Pages concernées (contenu stocké en base) :
- Mentions légales (page ID 52)
- Politique de confidentialité (page ID 3)
- CGV (page ID 53)
- **CGU** — page absente (à créer ou fusionner dans les CG)
- **Politique cookies** — page dédiée absente (ou section à intégrer dans confidentialité)

## Identité de l'éditeur (Mentions légales)

| Champ | Pourquoi | Valeur actuelle | Manquante |
|---|---|---|---|
| Raison sociale | Obligation légale d'identification | InfoDevis (nom commercial) | OUI (dénomination officielle) |
| Forme juridique | Identification (SARL/SAS/EI/auto-entrepreneur) | placeholder `[À compléter]` | **OUI** |
| Capital social (si société) | Obligation sociétés | placeholder | **OUI** |
| SIREN | Identification entreprise | absent | **OUI** |
| SIRET (siège) | Identification établissement | absent | **OUI** |
| N° RCS + ville d'immatriculation | Sociétés commerciales | absent | **OUI** |
| N° TVA intracommunautaire | Si assujetti | absent | **OUI** |
| Adresse du siège social | Obligation légale | « 45 Rue des Boulets, 75011 Paris » (valeur par défaut du thème — **à confirmer**) | À CONFIRMER |
| Directeur / responsable de la publication | Obligation LCEN | placeholder | **OUI** |
| Email de contact | Contact | contact@info-devis.fr | non (à confirmer) |
| Téléphone | Contact | 06 61 48 62 67 (défaut thème — **à confirmer**) | À CONFIRMER |
| Hébergeur (nom, adresse, téléphone) | Obligation LCEN | placeholder `[À compléter au choix de l'hébergeur]` | **OUI** |
| Médiateur de la consommation | Obligation si vente/service aux particuliers | absent | **OUI** |
| Lien plateforme RLL (UE) | Recommandé e-commerce | absent | OUI |

## Données personnelles (Politique de confidentialité)

| Champ | Pourquoi | Valeur actuelle | Manquante |
|---|---|---|---|
| Responsable de traitement (identité) | RGPD art. 13 | non nommé | **OUI** |
| Contact RGPD / DPO | RGPD | contact@info-devis.fr seulement ; DPO ? | À CONFIRMER (existence DPO) |
| Sous-traitants — Stripe (paiement) | Transparence + transfert hors UE | **absent** | **OUI** |
| Sous-traitants — Brevo/Sendinblue (emails) | Transparence | **absent** | **OUI** |
| Sous-traitants — Google Analytics (si activé) | Transparence + transfert hors UE | **absent** | **OUI** |
| Durées de conservation par finalité | RGPD art. 13 | « 3 ans max » (prospects) uniquement | **OUI** (voir `rgpd-data-retention.md`) |
| Base légale par traitement | RGPD | consentement seul cité | **OUI** (contrat/obligation légale à ajouter) |
| Droits : opposition, limitation, retrait du consentement, réclamation CNIL | RGPD art. 15-21 | seuls accès/rectification/export/suppression cités | **OUI** |
| Section cookies exacte | Cohérence CNIL | **« uniquement cookies techniques » — FAUX dès que GA4 activé** | **À CORRIGER** (décrire analytics + publicité + consentement) |
| Données artisans (SIRET, documents, paiement) | Couverture complète | non couvertes (page centrée particulier) | OUI |

## Conditions générales (CGV / CGU)

| Champ | Pourquoi | Valeur actuelle | Manquante |
|---|---|---|---|
| Grille tarifaire abonnements (Silver/Gold) | Info contractuelle | renvoi « Tarifs professionnels » | À CONFIRMER (prix officiels) |
| Modalités de paiement (Stripe) | Contrat | absent | **OUI** |
| Reconduction / tacite reconduction | Droit conso | absent | **OUI** |
| Durée d'engagement | Contrat | absent | **OUI** |
| Résiliation (modalités, délai, effet) | Droit conso | absent | **OUI** |
| Remboursement | Contrat | absent | **OUI** |
| Droit de rétractation (14 j) | Droit conso | absent | **OUI** |
| Facturation / TVA | Obligation | absent | **OUI** |
| Responsabilité de la plateforme (statut d'intermédiaire) | Limitation de responsabilité | partiel | OUI |
| Règles de publication des avis (côté utilisateur) | CGU | modération mentionnée | À COMPLÉTER |
| Création / suspension / suppression de compte | CGU | absent | **OUI** |
| Loi applicable + juridiction compétente | Litiges | placeholder `[À faire relire par un conseil juridique]` | **OUI** |
| Médiation consommation | Litiges B2C | absent | **OUI** |

## Placeholders littéraux présents en base (à remplacer)
1. Mentions légales : `[À compléter : forme juridique, capital, SIREN, directeur de publication.]`
2. Mentions légales : `[À compléter au choix de l'hébergeur de production : nom, adresse, téléphone.]`
3. CGV : `[À faire relire par un conseil juridique avant mise en production.]`

## Recommandation
Faire rédiger/valider l'ensemble par un conseil juridique. **Aucun de ces champs ne doit être rempli avec une valeur inventée.** Priorité 1 (blocage e-commerce/CNIL) : identité éditeur + hébergeur, sous-traitants Stripe/Brevo/Google, section cookies exacte, clauses d'abonnement (paiement/résiliation/rétractation).
