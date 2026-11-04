# Intégrations externes d'InfoDevis : Stripe, API SIRET, e-mails (LOT4, 04/11/2026)

Document pédagogique : comment chaque service externe est branché, ce qui se passe quand il tombe, et pourquoi les choix ont été faits. Les fichiers cités sont relatifs à `wp-content/plugins/`. Aucune valeur de secret n'apparaît ici.

## 0. Principes communs (mis en place au LOT4)

| Principe | Mise en œuvre | Fichier |
|---|---|---|
| **Un seul endroit pour les secrets** | local : `C:/wamp64/prive-infodevis/.env.local` lu par `idv_env_local()` dans `wp-config.php` ; production : `.env` lu par `deploy/wp-config-prod.php`. Plus aucune clé en clair dans `wp-config.php`, ni dans Git. | `wp-config.php`, `deploy/wp-config-prod.php` |
| **Appels sortants bornés et répétés une fois** | `idc_remote_request()` : délai d'attente (10 s par défaut, 8 s pour le SIRET), une nouvelle tentative après 1 s en cas d'erreur réseau, de réponse 5xx ou 429 | `info-devis-core/includes/services.php` |
| **État de chaque service mémorisé** | `idc_service_record(service, ok, détail)` après chaque appel ; option `idc_services_status` (dernier succès, dernier échec, erreurs consécutives) | `services.php` |
| **État consultable par l'équipe** | tableau de bord « État du système » (badge OK / À surveiller / Erreur / Non vérifié, détail, aide) ; `GET /idc/v1/admin/services/status` ; bouton « Vérifier les services maintenant » (`POST /services/check`, administrateurs) | `infodevis-admin/includes/rest-dashboard.php`, `rest-security.php`, `assets/js/views/dashboard.js` |
| **Jamais de secret dans les réponses ou journaux** | les journaux stockent un résultat et un message, jamais une clé ; la suite de tests vérifie l'absence de motifs `sk_`, `whsec_` et du mot de passe SMTP dans la vue d'ensemble | `tests/integration/services-suite.php` |

```mermaid
flowchart LR
  subgraph Externes
    ST[Stripe]
    GV[API Recherche d'entreprises<br/>recherche-entreprises.api.gouv.fr]
    SM[Serveur SMTP<br/>Mailtrap en local · Brevo en production]
  end
  subgraph WP["WordPress — info-devis-core"]
    RR[idc_remote_request<br/>délai + 1 nouvelle tentative]
    SR[idc_service_record<br/>état mémorisé]
    STR[stripe.php] --> RR
    SIR[siret.php] --> RR
    EM[emails.php] --> WM[wp_mail → WP Mail SMTP]
    RR --> SR
    WM --> SR
  end
  RR <--> ST
  RR <--> GV
  WM <--> SM
  SR --> DB[(option idc_services_status)]
  DB --> DASH[Tableau de bord · État du système<br/>+ API /services/status]
```

## 1. Stripe — abonnements Silver / Gold

### 1.1 Rôle et règle d'or
Stripe encaisse les abonnements mensuels des artisans (Silver, Gold). **Stripe est la source de vérité des abonnements actifs** : WordPress ne fait que refléter l'état Stripe (plan, statut, fin de période) dans les métadonnées du compte (`_idc_plan`, `_idc_stripe_status`, `_idc_stripe_period_end`, …) et de la fiche artisan (`_idc_plan`). Aucun montant n'est calculé ni débité côté WordPress.

### 1.2 Souscription (Checkout)
```mermaid
sequenceDiagram
  participant A as Artisan (navigateur)
  participant W as WordPress
  participant S as Stripe
  A->>W: Choisir Silver/Gold (admin-post idc_stripe_checkout, nonce + rôle artisan)
  W->>S: POST /v1/checkout/sessions (mode subscription, price, metadata user_id/plan, Idempotency-Key)
  S-->>W: session cs_… + URL
  W-->>A: redirection vers checkout.stripe.com
  A->>S: paiement (jamais simulé par nos tests)
  S-->>A: retour /dashboard/artisan/abonnement/?abo=ok&session_id=cs_…
  A->>W: page de retour
  W->>S: GET /v1/checkout/sessions/cs_… (vérification serveur, idc_stripe_confirm_on_return)
  S-->>W: payment_status = paid, subscription, customer
  W->>W: plan appliqué (compte + fiche) si pas déjà fait
  par en parallèle
    S->>W: webhook checkout.session.completed (signé)
    W->>W: même traitement, idempotent
  end
```
Pourquoi deux chemins (retour + webhook) ? En local, Stripe ne peut pas joindre le site ; en production le webhook peut être retardé. La confirmation au retour est vérifiée **côté serveur** (jamais sur la seule présence de `abo=ok`), et le webhook reste la voie officielle. Les deux chemins convergent vers `idc_stripe_set_plan()`, qui ne fait rien si le plan est déjà le bon.

### 1.3 Webhook : signature, rejeu, idempotence, erreurs
`POST /wp-json/idc/v1/stripe-webhook` (`stripe.php`, `idc_stripe_webhook`) :
1. **Signature** : en-tête `Stripe-Signature` (`t=…,v1=…`), HMAC-SHA256 de `t.corps` avec le secret du webhook, comparaison en temps constant (`hash_equals`), **tolérance 5 min** contre le rejeu. Échec → HTTP 400 + ligne de journal Stripe (`webhook / erreur`) + journal de sécurité `stripe_webhook_rejected` + état `stripe_webhook` en erreur.
2. **Charge utile** : JSON avec `id` et `type` obligatoires, sinon 400.
3. **Idempotence** : l'identifiant d'événement est stocké (option `idc_stripe_events`, 200 derniers) **avant** le traitement ; un événement déjà vu renvoie 200 « already processed ». Si le traitement lève une exception, l'identifiant est retiré et le site répond **500**, ce qui fait **relivrer** l'événement par Stripe (jusqu'à 3 jours). C'est le comportement voulu : mieux vaut rejouer que perdre un paiement.
4. **Événements traités** :

| Événement | Effet côté WordPress | E-mail |
|---|---|---|
| `checkout.session.completed` | plan (metadata) sur compte + fiche, identifiants client/abonnement, autres abonnements annulés | `abonnement_active` |
| `invoice.paid` | statut `active`, fin du délai de grâce effacée, `_idc_stripe_period_end` prolongé | — |
| `customer.subscription.updated` | plan déduit du *price* (`idc_stripe_plan_from_price`), statut, `cancel_at_period_end`, fin de période | — |
| `invoice.payment_failed` | statut `past_due`, début du délai de grâce (`_idc_stripe_past_due_since`) | `paiement_echec` |
| `customer.subscription.deleted` | retour au plan gratuit (compte + fiche), statut `canceled` | `abonnement_annule` |
| autres | accusé 200 sans effet | — |

### 1.4 Renouvellements, échecs, annulations
- **Renouvellement** : `invoice.paid` chaque mois → période prolongée. Rien à faire côté WordPress.
- **Échec de paiement** : `invoice.payment_failed` → `past_due` + e-mail ; Stripe relance la carte selon ses réglages (« Smart Retries »). La tâche horaire `grace_paiements` (automatisations, `grace_jours` = 7 par défaut) resynchronise le compte avec Stripe avant d'agir : si l'abonnement est redevenu `active`, rien ; sinon, après le délai, retour au plan gratuit.
- **Annulation** : depuis Stripe (`subscription.deleted`) ou programmée en fin de période (`cancel_at_period_end`), le plan tombe à `gratuit` au moment effectif.
- **Cohérence Stripe ↔ WordPress** : `idc_stripe_sync_user()` interroge Stripe (par identifiant client, sinon par `metadata.user_id`) et réaligne le plan ; `idc_stripe_sync_all()` est lancée par le cron horaire et par le bouton « Synchroniser » de l'écran Abonnements. Si un webhook a été manqué, l'heure suivante corrige.

### 1.5 Pannes et journal
- API Stripe injoignable ou 5xx/429 : une nouvelle tentative après 1 s, puis `WP_Error('idc_stripe_api')` avec le code HTTP ; l'artisan voit un message d'erreur clair et peut réessayer ; l'état `stripe` passe en erreur sur le tableau de bord. Les 4xx « métier » (carte refusée, price inconnu) ne sont pas comptés comme panne du service.
- Journal Stripe (`idc_stripe_event_log`, 100 dernières lignes) : webhooks reçus/rejetés, erreurs d'API, synchronisations ; visible dans Abonnements et via `/services/status`.
- Clé **`Idempotency-Key`** sur chaque POST Stripe : si la connexion coupe après l'envoi, la nouvelle tentative ne crée pas une deuxième session.

## 2. API SIRET — vérification des entreprises

### 2.1 Rôle
À l'inscription d'un artisan (ou à l'enregistrement de sa fiche), le SIRET est vérifié auprès de l'**API Recherche d'entreprises** (service public, gratuit, sans clé). Trois issues « définitives » : `verifie` (entreprise et établissement actifs), `ferme` (cessée), `introuvable`. Une seule issue « non définitive » : `api_indisponible`.

**Règle d'or : l'indisponibilité de l'API ne valide jamais une entreprise.** La fiche reste en attente de modération manuelle et est revérifiée automatiquement.

### 2.2 Parcours
```mermaid
flowchart TD
  S[SIRET saisi] --> F{Format 14 chiffres<br/>+ clé de Luhn ?}
  F -- non --> INV[« invalide »<br/>aucun appel réseau]
  F -- oui --> C{Verdict en cache<br/>24 h ?}
  C -- oui --> V
  C -- non --> API[GET recherche-entreprises.api.gouv.fr/search?q=SIRET<br/>8 s, 1 nouvelle tentative]
  API -- erreur réseau / 5xx / 429 / non-JSON --> IND[« api_indisponible »<br/>fiche marquée _idc_siret_pending_check<br/>état service = erreur]
  IND --> CRON[cron horaire idc_siret_retry_pending<br/>max 20 fiches / passage]
  CRON --> API
  API -- 200 JSON --> V[idc_siret_verdict<br/>SIREN retrouvé ? établissement actif ?]
  V --> OK[« verifie »] & FE[« ferme »] & NF[« introuvable »]
  OK --> PUB{Fiche en attente et<br/>publication auto activée ?}
  PUB -- oui --> PUBL[publication + badge + e-mail artisan_valide]
  PUB -- non --> MOD[modération manuelle]
  FE --> MOD
  NF --> MOD
  MOD --> MAIL[e-mail inscription_artisan_admin<br/>avec le motif]
```

### 2.3 Détails qui comptent
- **Clé de Luhn** : évite un appel réseau pour une faute de frappe. Exception documentée : les établissements de La Poste (SIREN 356000000) suivent la règle « somme des chiffres multiple de 5 » ; le siège `35600000000048` respecte Luhn (il sert de SIRET de référence pour les contrôles de service).
- **Verdict calculé à part** (`idc_siret_verdict`) : testable sans réseau, y compris les cas incohérents (unité légale active mais établissement fermé → `ferme` ; réponse ne contenant pas le bon SIREN → `introuvable`).
- **Cache 24 h** (`transient idc_siret_<siret>`) des verdicts définitifs seulement : une double soumission ou une fiche ré-enregistrée ne rappelle pas l'API ; une panne n'est jamais mise en cache.
- **Limites de l'API** : 7 requêtes/s par adresse IP ; un 429 est traité comme indisponibilité avec un message compréhensible (« API saturée… »).
- **Messages lisibles** (`idc_siret_human_message`) pour l'équipe : « Entreprise ou établissement fermé (NOM) — validation manuelle requise », etc.

## 3. E-mails — envoi, journal, renvoi, anti-doublon

### 3.1 Chaîne d'envoi
`idc_send_mail(modèle, destinataire, variables)` (`emails.php`) → modèle administrable (sujet, corps, interrupteur) → `wp_mail()` → extension **WP Mail SMTP** (constantes `WPMS_*`, SMTP + STARTTLS) → serveur SMTP. En local : **Mailtrap sandbox** (les messages sont capturés, rien ne part). En production : Brevo (compte à créer, voir `docs/securite/secrets-et-rotation.md`).

```mermaid
sequenceDiagram
  participant C as Code métier
  participant E as idc_send_mail
  participant M as wp_mail / WP Mail SMTP
  participant L as Journal (table ida_email_logs)
  participant R as Renvoi automatique (ida_email_retry_run)
  C->>E: modèle + destinataire + variables
  E->>E: anti-doublon : empreinte (modèle|destinataire|sujet|corps) vue < 10 min ? → stop
  E->>M: envoi
  alt serveur accepte
    M-->>L: ligne « sent »
  else serveur refuse / injoignable
    M-->>L: ligne « failed » + corps conservé + message d'erreur
    M->>M: session SMTP fermée (correctif LOT4)
    E->>E: empreinte anti-doublon retirée (une vraie nouvelle tentative reste possible)
    R->>L: toutes les 15 min : lignes failed non résolues
    R->>M: renvoi (backoff 15 min × 4^n, 3 tentatives max, 1 s entre deux renvois)
    M-->>L: resolved_at si succès ; notification interne des administrateurs après le 3e échec
  end
```

### 3.2 Ce qui a été fiabilisé au LOT4
- **Anti-doublon** (10 min) : un webhook relivré, une confirmation au retour + un webhook, ou un double enregistrement ne produisent plus deux e-mails identiques. Un contenu différent passe.
- **Connexion SMTP assainie après un échec** : constat réel en test — quand le serveur refuse la commande `DATA` (par exemple « trop d'e-mails »), PHPMailer laissait la connexion ouverte ; comme WordPress réutilise le même objet pour tout le processus, **tous les e-mails suivants de la même requête échouaient** en 0,1 s (« 503 nested MAIL command »). Une demande de devis (client + artisans + admin) pouvait ainsi perdre tous ses e-mails après un seul refus. Correctif : fermeture propre de la session SMTP sur `wp_mail_failed` ; l'envoi suivant rouvre une connexion saine (vérifié par la suite de tests).
- **Renvois espacés** d'une seconde : une rafale de renvois sur un fournisseur qui limite le débit échouerait de nouveau en bloc.
- **État du service SMTP** alimenté par `wp_mail_succeeded` / `wp_mail_failed`, et contrôle actif par connexion TCP (bannière `220`) sans envoi.

### 3.3 Limites connues
- Le bac à sable **Mailtrap gratuit limite le débit** (≈ 1 message toutes les 10-15 s observé le 04/11/2026). Ce n'est pas un défaut de l'application : le journal + le renvoi automatique absorbent ces refus. En production, Brevo autorise 300 e-mails/jour sur l'offre gratuite et un débit bien supérieur.
- **La délivrabilité réelle n'a pas été testée** (aucun e-mail n'a quitté le bac à sable). Elle dépend du fournisseur de production et des enregistrements DNS (SPF, DKIM, DMARC) du domaine `info-devis.fr` : à faire au déploiement (voir `docs/exploitation/depannage-services.md` §3).
- Modèles en texte brut (choix volontaire : délivrabilité de départ) ; la version HTML est un chantier ultérieur.

## 4. Comment on sait que ça marche : la suite `tests/integration/services-suite.php`
Chaque ligne indique sa nature : **[SIM]** réponse forgée localement (`pre_http_request`, `phpmailer_init`), **[RÉEL]** service réel en mode test (Stripe TEST en lecture + session Checkout expirée aussitôt, API SIRET publique, SMTP Mailtrap), **[LOCAL]** logique interne. Voir `docs/securite/tests-securite.md` §« Services externes » pour l'exécution et la couverture.
