# Audit des actions manuelles & automatisations — InfoDevis

Date : 31/08/2026 · Base : audit du **code réellement exécuté** (plugins `info-devis-core`, `infodevis-admin`, thème `info-devis`), pas de la documentation.

**Principe directeur** : le système exécute le fonctionnement normal ; l'administrateur supervise et ne traite que les exceptions. Aucune décision métier n'a été inventée : les 4 règles nouvelles (publication artisan, publication avis, plafond de matching, délai de grâce) ont été **validées explicitement le 31/08/2026**.

## Classification

- **A — Automatisé** : s'exécute sans intervention humaine (avec journal + garde anti-doublon).
- **B — Semi-automatique** : le système prépare/alerte, un humain tranche.
- **C — Humain par nature** : jugement, litige, décision commerciale.

## Tableau des processus

| Processus | Déclencheur | Avant l'audit | Après l'audit | Classe | Risque si automatisé | Humain restant |
|---|---|---|---|---|---|---|
| **Vérification SIRET** | Enregistrement fiche artisan | API interrogée, mais aucun contrôle d'état d'entreprise, échec API silencieux | Contrôle SIREN **+ état administratif** (entreprise/établissement actif ou cessé), meta `_idc_siret_etat`, journal | A | Faible : API officielle recherche-entreprises | Cas « API indisponible » retenté au prochain enregistrement |
| **Publication fiche artisan** | SIRET vérifié parfait (entreprise active) | 100 % manuelle | **Publication automatique** si fiche en attente + vérification parfaite (réglage désactivable) ; email `artisan_valide` auto (hook existant) | A | Fiche frauduleuse avec SIRET valide volé → contrôle d'état + badge limité à `verified` | Cas douteux (SIRET introuvable/entreprise cessée) : alerte admin, validation manuelle |
| **Matching demande → artisans** | Création d'une demande de devis | Tous les artisans matchés notifiés (jusqu'à 100), aucun tri, **0 artisan = silence total** | Classement (plan > note > nb d'avis), **plafond 5** (configurable), demande passée en `sent`, artisans notifiés tracés (`_idc_artisans_notifies`) | A | Cap trop bas → client sans réponse : compensé par relances + alerte demande bloquée | Choix manuel possible via l'admin (Kanban) si besoin |
| **Demande sans artisan** | Matching = 0 résultat | Silence total (trou principal) | Email admin immédiat `demande_sans_artisan_admin` + meta `_idc_no_match` + bloc « À traiter » | B | — | L'admin élargit la zone / recrute / répond au client |
| **Relance des artisans** | Demande `sent` sans acceptation | Inexistante | Cron : relance après N jours, max N relances (configurables), modèle `devis_relance_artisan`, anti-doublon `_idc_relance_at` | A | Spam artisan → plafonné + espacé | — |
| **Demande bloquée en attente** | `pending` > N jours | Rien | Alerte admin (1 seule fois, `_idc_alerte_bloquee`) | B | — | Traitement du cas |
| **Rappel avant RDV** | RDV `confirme` à moins de N heures | Inexistant | Cron : email + notification interne client **et** artisan, anti-doublon `_idc_rappel_envoye` | A | Faible | — |
| **Conflit de créneaux RDV** | Réservation | Déjà robuste (re-génération serveur + HTTP 409, anti-spam 3/7 j) | Inchangé | A | — | — |
| **Confirmation RDV** | Demande de RDV | Artisan confirme (statut `propose`) | **Conservé manuel volontairement** : l'agenda appartient à l'artisan | C | Auto-confirmation = RDV fantômes | Artisan |
| **Demande d'avis post-intervention** | RDV `termine` | Aucun email après `termine` | Cron : sollicitation unique après N jours (`avis_demande_client`), gardes « déjà un avis » / « déjà sollicité » | A | Sur-sollicitation → 1 seule fois par couple client/artisan | — |
| **Modération des avis** | Dépôt d'un avis | 100 % manuelle (`pending`) | **Publication automatique si contrôles verts** : relation réelle client↔artisan (RDV ou demande où l'artisan fut notifié) + contenu sain (pas de lien/email/téléphone, 20–2000 car.) ; sinon modération classique | A/B | Faux avis → bloqué par le contrôle de relation | Avis ambigus, signalés, litiges |
| **Recalcul note artisan** | Avis approuvé | Déjà automatique | Inchangé | A | — | — |
| **Activation d'abonnement** | Paiement Stripe | Corrigée en LOT 3 (retour Checkout + webhook + sync horaire) | Inchangée | A | — | — |
| **Échec de paiement récurrent** | `invoice.payment_failed` | Email `paiement_echec`, puis rien (plan conservé indéfiniment) | **Délai de grâce 7 jours** (`_idc_stripe_past_due_since`), puis re-vérification Stripe et rétrogradation `gratuit` + email `abonnement_suspendu` | A | Rétrograder un payeur régularisé → re-sync Stripe avant toute rétrogradation | Litige de facturation |
| **Résiliation** | `customer.subscription.deleted` / sync | Automatique (LOT 3) | Inchangée | A | — | — |
| **Emails échoués** | `wp_mail_failed` | Renvoi **manuel** uniquement (bouton admin) | **Retry automatique** toutes les 15 min, backoff ×4 (15 min → 1 h → 4 h), N tentatives configurables, puis notification interne admins + « À traiter » | A | Boucle d'envoi → flag `ida_retry_of` (pas de nouvelle ligne), plafond strict | Échec définitif (SMTP cassé, adresse invalide) |
| **Journal des emails** | Chaque `wp_mail` | Déjà automatique (table `idv_email_logs` + purge quotidienne) | Inchangé | A | — | — |
| **Score de complétude profil** | — | Inexistant | Fonction `idc_profile_completeness()` (8 critères pondérés), affichée dans la fiche admin, rappel email si < 60 (max 1/30 j, configurables) | A | Spam → 1 rappel par période | — |
| **Formulaire de contact** | Envoi | `wp_mail` brut hors catalogue | Modèle `contact_admin` du catalogue (journal + retry unifiés) | A | — | Réponse au message |
| **Validation des réalisations** | Dépôt par l'artisan | Manuelle (`pending`) | **Conservée manuelle** (photos publiques : contrôle qualité/légalité humain) | C | Contenus inappropriés | Admin |
| **Articles proposés par artisans** | Dépôt | Email `article_pending_admin` échouait en silence (modèle absent du catalogue) | Modèle ajouté au catalogue → l'alerte part réellement | B | — | Relecture éditoriale |
| **Réponse aux avis signalés** | Signalement | Manuelle | Manuelle + compteur dédié « À traiter » | C | Litige = jugement | Admin |
| **Délivrabilité (SPF/DKIM/DMARC)** | Bouton admin | Manuelle | Manuelle (bouton conservé) — automatisation en perspective (hebdo) | B | Faux positifs DNS | Lecture du rapport |

## Ce qui reste volontairement humain (classe C)

1. Confirmation des RDV par l'artisan (son agenda).
2. Modération des avis ambigus ou signalés.
3. Validation des réalisations et articles (contenu public).
4. Traitement des demandes sans artisan (décision commerciale).
5. Litiges de facturation.
6. Fiches artisans au SIRET douteux (entreprise cessée / introuvable).

## Nouveaux réglages (InfoDevis Admin → Automatisations)

Tous les délais/plafonds sont configurables, rien n'est codé en dur : plafond de matching, délais et nombre de relances, alerte demande bloquée, rappel RDV, délai de demande d'avis, publication auto artisans/avis (désactivables), seuil et période du rappel profil, délai de grâce, tentatives et délai de retry email.

## Tâches planifiées (production)

| Hook | Fréquence | Rôle |
|---|---|---|
| `idc_automations_cron` | Horaire | Rappels RDV, demandes d'avis, relances, grâce, demandes bloquées, rappels profil |
| `idc_stripe_sync_cron` | Horaire | Stripe = source de vérité (rattrapage) |
| `ida_email_retry_cron` | 15 min | Renvoi des emails échoués |
| `idv_email_logs_purge` | Quotidien | Rétention des journaux |

En production : remplacer le pseudo-cron WordPress par un cron système (`wp-cron.php` toutes les 5 min) — noté dans l'écran Automatisations.
