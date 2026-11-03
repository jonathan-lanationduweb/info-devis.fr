# RGPD — Cycle de vie des données InfoDevis

Date : 31/08/2026. Décrit le traitement appliqué par les outils d'export/effacement (`info-devis-core/includes/privacy.php`) et la purge des logs. ⚠️ Les **durées légales** signalées « à valider » relèvent d'un conseil juridique — elles ne sont pas déterminées ici.

## Principe

Trois traitements selon la nature de la donnée :
- **SUPPRESSION** — donnée sans obligation de conservation, effacée définitivement.
- **ANONYMISATION** — donnée utile à l'historique/statistiques ou légitimement publiée, dissociée de la personne (identifiants retirés).
- **CONSERVATION** — donnée nécessaire à une obligation légale/comptable/probatoire, conservée temporairement (durée à valider juridiquement), jamais exportée.

## Matrice par type de donnée

| Donnée | Contenu | Traitement à l'effacement | Justification | Durée / validation |
|---|---|---|---|---|
| Profil utilisateur (téléphone, adresse, ville, CP) | user meta `_idc_phone/_idc_adresse/_idc_ville/_idc_code_postal` | **SUPPRESSION** | Donnée personnelle directe, pas d'obligation | Immédiat |
| Consentement marketing | `_idc_consent_marketing` | **SUPPRESSION** | Plus utile après effacement | Immédiat |
| Preuve de consentement | `_idc_consent_at` (date) | **CONSERVATION** | Preuve du recueil du consentement | À valider (≈ durée de la relation + prescription) |
| Sollicitations d'avis | `_idc_avis_sollicite_*` | **SUPPRESSION** | Technique, non nécessaire | Immédiat |
| Demandes de devis | `demande_devis` + contact_name/email/phone, description | **ANONYMISATION** (nom « (anonymisé) », email/tél vidés, description remplacée ; référence/ville/métier/statut conservés) | Statistiques de la plateforme sans PII | Anonymisation immédiate |
| Rendez-vous | `rdv` + adresse | **ANONYMISATION** (adresse vidée, client dissocié ; date/statut conservés) | Historique d'activité sans PII | Anonymisation immédiate |
| Avis publiés | `avis` (note + commentaire) | **ANONYMISATION** (auteur dissocié, titre « Avis (client anonymisé) » ; note + texte conservés) | Contenu légitimement publié ; intérêt des autres utilisateurs | Anonymisation immédiate |
| Messages | table `idc_messages` | **ANONYMISATION** (corps remplacé, expéditeur mis à 0) | Cohérence des fils de discussion | Anonymisation immédiate |
| Notifications | table `idc_notifications` | **SUPPRESSION** | Aucune obligation | Immédiat |
| Fiche artisan | CPT `artisan` | **ANONYMISATION partielle** (dépubliée, téléphone vidé) | Retrait de la visibilité + coordonnées perso | SIRET/raison sociale : voir ci-dessous |
| SIRET / raison sociale (fiche) | `_idc_siret`, `_idc_company_name` | **CONSERVATION conditionnelle** | Donnée d'entreprise + facturation si abonnement | **À valider** (obligation comptable si paiements) |
| Identifiants Stripe | `_idc_stripe_customer_id/_subscription_id` | **CONSERVATION** (jamais exportés) | Obligations comptables / preuve de facturation | **À valider** (≈ 10 ans pièces comptables) |
| Réalisations | CPT `realisation` | À DÉCIDER (contenu semi-public) | Photos publiées par l'artisan | À valider — actuellement conservées |
| Logs emails — corps/en-têtes/destinataire | table `idv_email_logs` | **SUPPRESSION PII à 30 j** (scrub) | Corps d'emails = PII | 30 j (implémenté) |
| Logs emails — squelette (date/type/statut/code) | table `idv_email_logs` | **SUPPRESSION à 30 j** (rétention) | Suivi technique | 30 j (implémenté, configurable) |
| Journaux Stripe/automatisations | options `idc_stripe_event_log`, `idc_automation_log` | Sans PII (id d'objets uniquement) | Diagnostic | Anneau borné (100/200 entrées) |

## Ce que l'export inclut (droit d'accès)
Profil, fiche pro, réalisations, demandes, RDV, avis, messages envoyés, notifications, abonnement (formule/statut/échéance). **Jamais** : secrets, tokens, identifiants Stripe, données d'autres utilisateurs, notes internes de modération.

## Points nécessitant une validation juridique (décision humaine)
1. Durée de conservation de la **preuve de consentement**.
2. Durée de conservation des **données de facturation** (SIRET, identifiants Stripe) — obligation comptable.
3. Sort des **réalisations** (photos) et des **avis** publiés lors d'un effacement (conservation anonymisée retenue par défaut).
4. Confirmer que l'**anonymisation** des demandes/avis suffit (vs suppression) au regard de vos obligations.
5. Délai global de traitement d'une demande RGPD (cible légale : 1 mois).
