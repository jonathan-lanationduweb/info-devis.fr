# Base de données d'InfoDevis : architecture, dictionnaire, relations, règles métier (LOT5, 04/11/2026)

État constaté en base et dans le code après le LOT5. Base MySQL 8.4 `wordpress` (préfixe `wp_`), **29 tables, toutes en InnoDB** depuis le LOT5 (auparavant MyISAM : ni transactions, ni verrous de ligne). La base historique `infodevis` (46 tables, ancienne application PHP) est conservée telle quelle, hors périmètre, uniquement comme source de migration.

## 1. Architecture : où vivent les données

InfoDevis s'appuie sur le modèle WordPress (contenus + métadonnées) et sur cinq tables maison pour ce qui ne s'y prête pas (lignes nombreuses, requêtes ciblées) :

| Famille | Support | Contenu |
|---|---|---|
| Comptes | `wp_users` + `wp_usermeta` | administrateur, gestionnaire, artisan, client ; téléphone, consentements, plan et identifiants Stripe (`_idc_*`) |
| Contenus métier | `wp_posts` + `wp_postmeta` (types `artisan`, `demande_devis`, `rdv`, `avis`, `realisation`, `guide`, `post`, `page`, `faq`) | fiche artisan, demande de devis, rendez-vous, avis, réalisation, contenus éditoriaux |
| Catégories de travaux | taxonomie `metier` (`wp_terms`, `wp_term_taxonomy`, `wp_term_relationships`, `wp_termmeta`) | **source unique** des métiers (18 termes), attachée aux fiches, demandes, guides, articles, réalisations |
| Tables maison | `wp_idc_messages`, `wp_idc_signatures`, `wp_idc_documents`, `wp_idc_notifications`, `wp_idv_email_logs` | messagerie, preuves de signature, justificatifs KYC, notifications internes, journal des e-mails |
| Réglages et journaux | `wp_options` (non autoload) | réglages des automatisations, journaux (sécurité, Stripe, automatisations, e-mails), état des services |
| Extensions | `wp_yoast_*`, `wp_wpmailsmtp_*`, `wp_actionscheduler_*` | SEO, envoi des e-mails, file de tâches de WP Mail SMTP |

Les identifiants de contenu sont ceux de WordPress (`ID`). Les liens entre entités sont des **métadonnées** (`_idc_user_id`, `_idc_artisan_post_id`, `_idc_client_user_id`…) ou des colonnes des tables maison ; MySQL ne connaît pas ces relations (pas de clé étrangère, comme dans tout WordPress). La cohérence est donc garantie par le code : voies officielles uniques, nettoyage à la suppression et contrôle de cohérence (§5).

## 2. Relations principales

```mermaid
erDiagram
  WP_USERS ||--o| ARTISAN : "_idc_user_id (1 fiche max par compte)"
  WP_USERS ||--o{ DEMANDE_DEVIS : "_idc_client_user_id ou _idc_contact_email"
  WP_USERS ||--o{ RDV : "_idc_client_user_id"
  WP_USERS ||--o{ AVIS : "_idc_client_user_id (1 avis par client et par fiche)"
  WP_USERS ||--o{ IDC_NOTIFICATIONS : "user_id (supprimées avec le compte)"
  ARTISAN }o--o{ METIER : "term_relationships"
  DEMANDE_DEVIS }o--o{ METIER : "term_relationships"
  DEMANDE_DEVIS }o--o{ ARTISAN : "_idc_artisans_notifies + _idc_lead_status_{fiche}"
  ARTISAN ||--o{ RDV : "_idc_artisan_post_id"
  ARTISAN ||--o{ AVIS : "_idc_artisan_post_id (note recalculée)"
  ARTISAN ||--o{ REALISATION : "_idc_artisan_post_id"
  ARTISAN ||--o{ IDC_DOCUMENTS : "fiche_id + attachment_id (média privé)"
  DEMANDE_DEVIS ||--o{ IDC_MESSAGES : "demande_id + fiche_id (un fil par couple)"
  DEMANDE_DEVIS ||--o| IDC_SIGNATURES : "demande_id UNIQUE"
  RDV }o--o| DEMANDE_DEVIS : "_idc_devis_id (facultatif)"
  WP_USERS ||--o| STRIPE : "_idc_stripe_customer_id / subscription_id (source de vérité externe)"
```

## 3. Dictionnaire des données

### 3.1 Comptes (`wp_users`, `wp_usermeta`)
| Clé | Type | Description | Écrite par |
|---|---|---|---|
| rôle (`wp_capabilities`) | administrator / gestionnaire / artisan / client | droits ; `gestionnaire` = exploitation sans réglages ni sauvegardes | inscription, back-office |
| `_idc_phone`, `_idc_ville`, `_idc_code_postal`, `_idc_adresse` | texte | coordonnées (effacées à la demande RGPD) | inscription, profil |
| `_idc_consent_at`, `_idc_consent_marketing` | datetime, 0/1 | preuve de consentement (conservée) | inscription |
| `_idc_plan` | gratuit / silver / gold (anciens : starter, pro, illimite) | formule d'abonnement du compte ; **valeur écrite par Stripe** (`idc_stripe_set_plan`), recopiée sur la fiche | Stripe, back-office (sans abonnement actif seulement) |
| `_idc_stripe_customer_id`, `_idc_stripe_subscription_id` | `cus_…`, `sub_…` | identifiants Stripe (conservés à la suppression RGPD : facturation) | Stripe |
| `_idc_stripe_status` | active / trialing / past_due / canceled / suspended | statut d'abonnement | Stripe (webhook, retour, synchronisation), grâce |
| `_idc_stripe_period_end`, `_idc_stripe_cancel_at_period_end`, `_idc_stripe_past_due_since` | datetime, 0/1, datetime | échéance, annulation programmée, début du délai de grâce | Stripe |
| `_idc_avis_sollicite_{fiche}` | datetime | sollicitation d'avis déjà envoyée pour ce couple | cron |
| `_idc_legacy_id` | entier | identifiant dans l'ancienne base (traçabilité de migration) | migration |

### 3.2 Fiche artisan (`post_type = artisan`)
Statut WordPress : `pending` (en attente de validation), `publish` (visible, reçoit des demandes), `draft` (dépubliée / compte supprimé). **Invariant : publiée ⇔ vérification « validated ».**

| Méta | Valeurs | Description |
|---|---|---|
| `_idc_user_id` | ID utilisateur | compte propriétaire (**unique par compte**, contrôlé en back-office) ; retiré à la suppression du compte (`_idc_user_deleted_at` posé) |
| `_idc_company_name`, `_idc_siret`, `_idc_phone`, `_idc_email_public`, `_idc_ville`, `_idc_code_postal`, `_idc_radius_km`, `_idc_annees_experience`, `_idc_mission`, `_idc_types_projets`, `_idc_expertises_detail`, `_idc_pourquoi_nous_choisir`, `_idc_cover_url`, `_idc_linkedin_url`, `_idc_instagram_url`, `_idc_is_available`, `_idc_contact_message` | texte / nombre | identité et présentation |
| `_idc_siret_verified` | 1 / 0 / absent | résultat de la vérification SIRET (jamais écrit à la main : `siret.php` seulement) |
| `_idc_siret_checked`, `_idc_siret_company`, `_idc_siret_etat`, `_idc_siret_pending_check`, `_idc_siret_last_error` | — | SIRET déjà contrôlé, raison sociale officielle, état, revérification en attente (API indisponible), dernière erreur |
| `_idc_verification_status` | pending / validated / refused | vérification par l'équipe ou automatique (`idc_artisan_set_verification`) ; `_idc_verified_at` |
| `_idc_badge_level` | referenced / verified / verified_pro / premium | badge affiché |
| `_idc_plan` | voir compte | copie du plan du compte (affichage, matching, options Gold) |
| `_idc_rating_avg`, `_idc_rating_count`, `_idc_rating_distribution` | décimal, entier, JSON | **dérivés** des avis approuvés (`idc_recalc_artisan_rating`), recalculés par le contrôle de cohérence |
| `_idc_availability`, `_idc_indispos`, `_idc_duree_rdv_default_min`, `_idc_pause_entre_rdv_min`, `_idc_delai_prevenance_h`, `_idc_max_rdv_jour`, `_idc_accepter_jour_meme`, `_idc_pause_dejeuner`, `_idc_calendar_description` | JSON / nombres | agenda de prise de rendez-vous |
| `_idc_profil_score`, `_idc_profil_rappel_at` | entier, datetime | complétude et dernier rappel |
| `_idc_legacy_id` | entier | migration |

### 3.3 Demande de devis (`post_type = demande_devis`, non public)
| Méta | Valeurs | Description |
|---|---|---|
| `_idc_reference` | `DVaammjj-XXXX` | **unique** (générateur vérifié en base, régénérée à la duplication) |
| `_idc_status` | pending → sent → accepted → in_progress → completed ; cancelled, refused | statut métier (§4.1), changé uniquement par `idc_demande_set_status` |
| `_idc_contact_name`, `_idc_contact_email`, `_idc_contact_phone` | texte | demandeur (anonymisés à la demande RGPD) |
| `_idc_client_user_id` | ID utilisateur | compte rattaché (si l'e-mail correspond à un compte) ; retiré à la suppression du compte |
| `_idc_ville`, `_idc_code_postal`, `_idc_urgency` (normal/urgent/tres_urgent), `_idc_budget_range`, `_idc_budget_max` | — | projet |
| `_idc_consent_at`, `_idc_consent_marketing` | — | consentement |
| `_idc_artisans_notifies` | tableau d'ID de fiches | artisans réellement notifiés (plafond `matching_max`, classement plan puis note) ; seule base d'équité pour les réponses |
| `_idc_lead_status_{fiche}` | accepted / refused | réponse de chaque artisan (une clé par fiche → une seule réponse par artisan) |
| `_idc_signed_at`, `_idc_signature_hash` | datetime, SHA-256 | signature (voir `wp_idc_signatures`) |
| `_idc_relances`, `_idc_relance_at`, `_idc_alerte_bloquee`, `_idc_no_match` | — | automatisations |

### 3.4 Rendez-vous (`post_type = rdv`)
`_idc_artisan_post_id`, `_idc_client_user_id`, `_idc_date_rdv` (`Y-m-d H:i`), `_idc_duree_min`, `_idc_statut` (propose → confirme → termine ; annule), `_idc_adresse`, `_idc_code_postal`, `_idc_ville`, `_idc_devis_id` (facultatif), `_idc_rappel_envoye`, `_idc_avis_demande`. Un créneau (fiche + date) ne peut être pris qu'une fois (recalcul serveur + verrou par fiche).

### 3.5 Avis (`post_type = avis`)
`_idc_artisan_post_id`, `_idc_client_user_id` (un seul avis par couple, verrou + contrôle), `_idc_rating` (1-5), `_idc_status` (pending / approved / refused / reported / hidden, via `idc_avis_set_status`), `_idc_approved`, `_idc_verified` (contrôles automatiques verts), `_idc_artisan_notified`, `_idc_artisan_reply`, `_idc_artisan_reply_at`. L'auteur WordPress de l'avis est le client.

### 3.6 Réalisation, guide, article
`realisation` : `_idc_artisan_post_id`, `_idc_ville`, `_idc_budget`, `_idc_duree`, `_idc_surface_m2`, `_idc_vues` ; `guide` : `_idc_vues`, `_idc_legacy_guide_id` ; `post` : `_idc_legacy_blog_id`, `_idc_legacy_cover`. Compteurs de vues incrémentés en une requête atomique (`idc_increment_post_views`).

### 3.7 Taxonomie `metier`
18 termes hiérarchiques ; métadonnées de terme `_idc_icon`, `_idc_prix_min`, `_idc_prix_max`, `_idc_meta_title`, `_idc_vis_site`, `_idc_vis_carousel`. Source unique : aucune copie des métiers ailleurs ; les compteurs (`count`) suivent la règle WordPress (contenus publiés) et sont recalculables par le contrôle de cohérence.

### 3.8 Tables maison
| Table | Colonnes clés | Règles |
|---|---|---|
| `wp_idc_messages` | `demande_id`, `fiche_id`, `sender_user_id`, `body`, `created_at`, `read_at` ; index `(demande_id, fiche_id)` | un fil = (demande, fiche) ; accès client propriétaire / artisan de la fiche ; `sender_user_id` = 0 après suppression du compte ; supprimés avec la demande ou la fiche |
| `wp_idc_signatures` | `demande_id` **UNIQUE** (LOT5), `user_id`, `signature_data` (PNG), `ip_address`, `user_agent`, `document_hash`, `created_at` | preuve conservée même après suppression du compte signataire ; supprimée seulement avec la demande (suppression définitive) |
| `wp_idc_documents` | `fiche_id`, `type`, `attachment_id` (média `private`, dossier protégé), `status`, `note`, `uploaded_at` | justificatifs KYC ; supprimés avec la fiche |
| `wp_idc_notifications` | `user_id`, `type`, `title`, `body`, `data`, `is_read`, `created_at` ; index `(user_id, is_read)` | cloche de l'en-tête ; supprimées avec le compte |
| `wp_idv_email_logs` | `message_type`, `recipient_email`, `subject`, `status`, `attempts`, `error_message`, `failed_body`, `related_object_*` | journal + renvoi automatique (LOT4) ; données personnelles purgées après 30 jours |

## 4. Règles métier garanties par le code

### 4.1 Statuts d'une demande (`idc_demande_set_status`)
```mermaid
stateDiagram-v2
  [*] --> pending : dépôt
  pending --> sent : artisans notifiés
  pending --> accepted
  sent --> accepted : première acceptation
  accepted --> in_progress : signature du client
  in_progress --> completed
  pending --> cancelled
  sent --> cancelled
  accepted --> cancelled
  in_progress --> cancelled
  pending --> refused
  sent --> refused
  accepted --> refused
```
Parcours (front, cron) : transitions du schéma uniquement. Back-office : libre, sauf deux invariants — une demande **signée** ne redescend jamais avant `in_progress` ; une demande **terminée** ne redevient pas en attente / envoyée. Chaque changement est journalisé (`demande_statut`).

### 4.2 Autres règles
- **Attribution** : au dépôt, les fiches **publiées** du métier et du département sont classées (plan, note, nombre d'avis) et plafonnées (`matching_max`, 5) ; la liste `_idc_artisans_notifies` est la seule base de visibilité et de réponse. Un artisan ne peut répondre que s'il y figure (ou s'il a déjà répondu) ; une fiche non publiée ne répond jamais ; une demande close ne reçoit plus de réponse ; une réponse par artisan (clé dédiée).
- **Fiche artisan** : un compte ↔ au plus une fiche ; publiée ⇔ validée (`publish` en back-office passe par `idc_artisan_set_verification`) ; SIRET vérifié à l'inscription (verdict `verifie` + publication automatique si activée ; `ferme`/`introuvable` → modération ; API indisponible → revérification horaire, jamais de validation).
- **Rendez-vous** : créneau réellement proposé (plages, absences, délai de prévenance, plafond/jour), **pas de double réservation** (verrou par fiche + contrôle du créneau pris), 3 demandes max / 7 jours / artisan, transitions `propose → confirme → termine`, `annule` final.
- **Avis** : un client connecté, un seul avis par artisan (verrou + contrôle), publication automatique seulement si relation réelle (RDV ou demande notifiée) et contenu sain ; note de la fiche recalculée à chaque changement de statut.
- **Signature** : une seule par demande (verrou + index unique) ; passe la demande `in_progress` ; preuve horodatée (hash, IP, agent).
- **Abonnements** : Stripe est la source de vérité ; le plan du compte est écrit par Stripe et recopié sur la fiche ; un plan payant sans client Stripe est ramené à gratuit par la synchronisation horaire ; modification manuelle refusée tant qu'un abonnement est actif ; fin de grâce après échec de paiement (7 jours) seulement après resynchronisation.
- **Suppression d'un compte** (back-office, API, self-service) : notifications supprimées ; fiche dissociée et dépubliée ; liens client retirés des RDV, avis, demandes ; messages anonymisés ; signatures conservées ; journalisé. Suppression définitive d'une demande / fiche : messages, signatures, documents associés supprimés.
- **Écritures concurrentes** : verrous courts MySQL (`GET_LOCK`) sur les opérations sensibles (RDV, avis, signature, automatisations) ; limite par IP posée avant l'insertion d'une demande ; compteurs atomiques ; journaux en options relus sans cache.

## 5. Contrôle de cohérence (`idc_integrity_check`)
Exposé aux administrateurs (`GET /idc/v1/admin/integrity`, `POST /integrity/repair`) et résumé sur le tableau de bord (« Cohérence des données »). Réparations **sûres** uniquement, journalisées :

| Code | Anomalie | Réparation |
|---|---|---|
| `notif_orphelines` | notifications d'un compte supprimé | supprimées |
| `fiche_compte_absent` | fiche liée à un compte supprimé | dissociée + dépubliée |
| `fiche_role` | fiche liée à un compte sans rôle artisan | signalée (décision humaine) |
| `fiche_doublon_compte`, `artisan_sans_fiche` | plusieurs fiches pour un compte ; compte artisan sans fiche | signalées |
| `fiche_publiee_non_validee` | fiche publiée sans vérification validée | validée si le SIRET est vérifié, sinon signalée |
| `plan_incoherent` | plan fiche ≠ compte ; plan payant sans abonnement Stripe | fiche alignée sur le compte ; Stripe interrogé (client connu) ou retour à gratuit (aucun client) |
| `client_absent` | RDV / avis / demandes liés à un compte supprimé | lien retiré |
| `fiche_absente` | RDV / avis / réalisations vers une fiche inexistante | signalés |
| `tables_orphelines` | lignes de tables maison sans objet | supprimées |
| `reference_doublon` | références de demande en double | régénérées (sauf la première) |
| `signee_statut` | demande signée avec statut antérieur à « en cours » | passée en cours |
| `notifies_invalides` | artisans notifiés inexistants / en double | liste nettoyée |
| `notes_incoherentes` | note de fiche ≠ avis approuvés | recalculée |
| `metier_compteurs` | compteurs de la taxonomie | recalculés |
| `rdv_perimes` | RDV actifs passés depuis > 30 jours | signalés |

## 6. Volumétrie (04/11/2026)
3 comptes, 3 fiches, 2 demandes, 1 RDV, 0 avis, 1 réalisation, 18 guides, 7 articles, 45 pages, 18 métiers ; tables maison quasi vides. Les mesures de performance (§ `lot5-fiabilisation-donnees.md`) montrent des écrans admin entre 20 et 150 ms et 5 à 60 requêtes SQL ; aucune optimisation de requête n'était justifiée à ce volume.
