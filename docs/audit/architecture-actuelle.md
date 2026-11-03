# LOT1 — Architecture actuelle d'InfoDevis (telle qu'exécutée)

**Date :** 3 novembre 2026 · Basé sur le code réellement chargé (bootstraps `info-devis-core.php`, `infodevis-admin.php`, `functions.php`), la base de données et des requêtes HTTP réelles — pas uniquement sur les documentations antérieures (dont plusieurs affirmations sont périmées, voir §9).

## 1. Vue d'ensemble

```mermaid
flowchart LR
  subgraph Navigateur
    V[Visiteur / Client / Artisan]
    A[Équipe : admin, gestionnaire]
  end
  subgraph WordPress["WordPress 7.0.1 (PHP 8.3, Apache 2.4, MySQL 8.4)"]
    T[Thème info-devis<br/>front public + espaces membres + PWA]
    C[Plugin info-devis-core<br/>CPT, taxonomie metier, rôles,<br/>devis, matching, RDV, avis, messages,<br/>documents, emails, Stripe, SIRET,<br/>automatisations, RGPD, sécurité]
    S[Plugin infodevis-admin<br/>SPA /infodevis-admin/ + REST idc/v1/admin/*]
    Y[Yoast SEO]
    M[WP Mail SMTP]
    DB[(Base wordpress<br/>wp_* + 5 tables maison)]
  end
  subgraph Externes
    ST[Stripe API v1]
    SI[recherche-entreprises.api.gouv.fr]
    SM[SMTP : Mailtrap (local) / Brevo (prod)]
    GF[Google Fonts : Material Symbols, Manrope]
  end
  V -->|HTML, admin-post, admin-ajax| T
  T --> C
  A -->|/infodevis-admin/ + REST nonce| S
  S --> C
  C --> DB
  S --> DB
  Y --> DB
  C -->|wp_remote_request| ST
  ST -->|webhook signé /wp-json/idc/v1/stripe-webhook| C
  C -->|wp_remote_get| SI
  C -->|wp_mail| M --> SM
  T -.-> GF
  S -.-> GF
```

**Principe constaté :** séparation en trois couches maison (présentation / métier / administration) sur un moteur WordPress standard. Le thème ne contient pas de logique d'écriture : toutes les écritures passent par `admin-post.php`, `admin-ajax.php` ou l'API REST du cœur métier. L'administration SPA ne contient pas de logique métier : elle appelle l'API REST qui réutilise les fonctions du cœur.

## 2. Pile technique et choix constatés

| Couche | Choix en place | Observation |
|---|---|---|
| Moteur | WordPress 7.0.1 fr_FR, permaliens `/%postname%/` | cœur intact (`wp-admin`, `wp-includes` non modifiés, hors Git) |
| Métier | plugin procédural, un fichier par responsabilité, préfixes `idc_` / `_idc_` | 25 modules chargés par `require_once` dans un ordre fixe (sécurité et accès chargés après `front`, avant `rdv`) |
| Administration | SPA JavaScript **sans framework ni build** (modules ES natifs, routeur par hash, 45 routes) + REST `idc/v1/admin/*` (43 routes) | point d'entrée `/infodevis-admin/` intercepté sur `init` sans règle de réécriture ; `?classic=1` rend wp-admin aux administrateurs |
| Présentation | thème **autonome** (`Template` absent), Tailwind 3.4 **compilé** (440 Ko), polices auto-hébergées, Material Symbols via Google | 26 gabarits de pages WordPress affectés aux espaces membres (`templates/tpl-*.php`) |
| Données | primitives WordPress (posts/meta/terms/users) **+ 5 tables maison** (`idc_documents`, `idc_messages`, `idc_notifications`, `idc_signatures`, `idv_email_logs`) | contrairement à `docs/synthese-projet-infodevis.md` (« aucune table personnalisée ») |
| Paiement | Stripe Checkout + webhook signé + synchronisation horaire | mode test |
| Emails | `wp_mail()` → WP Mail SMTP (constantes) ; modèles administrables ; journal + renvoi | Mailtrap sandbox en local |
| Vérification entreprise | API publique sans clé, appel synchrone à l'enregistrement de la fiche (timeout 8 s, pas de cache) | publication auto si entreprise active |
| Automatisations | WP-Cron (`idc_automations_cron` horaire + crons Stripe/emails) | prod : `DISABLE_WP_CRON` + cron système prévu |
| PWA | manifest, service worker (réseau d'abord, TTL 1 h, exclusions wp-admin/wp-json/privé), page hors-ligne | active seulement en HTTPS |
| Sécurité applicative | `security.php` (en-têtes, session 1 h, XML-RPC, énumération) + `access-control.php` (wp-admin, wp-login) | efficacité partielle sur énumération/XML-RPC (vérifié) |
| Déploiement | manuel (WinSCP/phpMyAdmin chez online.net), `deploy/wp-config-prod.php` + `.env` | aucune CI, aucun test automatisé |

## 3. Modèle de données (constaté en base)

```mermaid
erDiagram
  WP_USERS ||--o| ARTISAN : "_idc_user_id"
  WP_USERS ||--o{ DEMANDE_DEVIS : "_idc_client_user_id / _idc_contact_email"
  ARTISAN }o--o{ METIER : "term_relationships"
  DEMANDE_DEVIS }o--o{ METIER : "term_relationships"
  GUIDE }o--o{ METIER : ""
  REALISATION }o--|| ARTISAN : "_idc_artisan_post_id"
  AVIS }o--|| ARTISAN : "meta"
  AVIS }o--|| WP_USERS : "client"
  RDV }o--|| ARTISAN : "meta"
  RDV }o--|| WP_USERS : "client"
  IDC_MESSAGES }o--|| DEMANDE_DEVIS : "demande_id"
  IDC_MESSAGES }o--|| ARTISAN : "fiche_id"
  IDC_SIGNATURES }o--|| DEMANDE_DEVIS : ""
  IDC_DOCUMENTS }o--|| ARTISAN : "fiche + attachment"
  IDC_NOTIFICATIONS }o--|| WP_USERS : "user_id"
  IDV_EMAIL_LOGS }o..o| WP_USERS : "recipient (email)"
  WP_USERS {
    string role "administrator | gestionnaire | artisan | client"
    meta _idc_phone
    meta _idc_plan
    meta _idc_stripe_customer_id
    meta _idc_stripe_subscription_id
    meta _idc_stripe_status
  }
  ARTISAN {
    cpt artisan "public"
    meta _idc_siret
    meta _idc_siret_verified
    meta _idc_verification_status
    meta _idc_plan
    meta _idc_badge_level
    meta _idc_ville
    meta _idc_code_postal
    meta _idc_radius_km
    meta _idc_rating_avg
    meta _idc_rating_count
    meta _idc_profil_score
  }
  DEMANDE_DEVIS {
    cpt demande_devis "non public"
    meta _idc_reference
    meta _idc_status
    meta _idc_contact_email
    meta _idc_consent_at
    meta _idc_budget
    meta _idc_urgency
  }
  METIER {
    taxonomy metier "hierarchique, 18 termes"
    termmeta _idc_icon
    termmeta _idc_prix_min
    termmeta _idc_prix_max
    termmeta _idc_meta_title
    termmeta _idc_vis_site
    termmeta _idc_vis_carousel
  }
```

- **Taxonomie `metier` = source de vérité** des catégories (18 termes), attachée à `artisan`, `demande_devis`, `post`, `realisation`, `guide` ; le carousel d'accueil et les visibilités par zone sont des métadonnées de termes (`_idc_vis_*`), jamais une copie.
- **CPT** : `artisan` (public), `demande_devis`, `avis`, `rdv` (non publics), `realisation`, `guide` (publics), `faq` (déclaré par `infodevis-admin`, non public, sans UI WordPress).
- **Rôles** : `administrator` (+`idc_manage`), `gestionnaire` (14 capacités dont `idc_manage`), `artisan` (`read`, `upload_files`), `client` (`read`). Les rôles `wpseo_*` viennent de Yoast.
- **Traçabilité de migration** : métadonnées `_idc_legacy_*` reliant 18 guides, 7 articles, 3 artisans, 1 projet à leurs identifiants de l'ancienne base `infodevis`.

## 4. Flux principaux (constatés dans le code)

### 4.1 Demande de devis (visiteur)
```mermaid
sequenceDiagram
  participant V as Visiteur
  participant T as page-devis.php (thème)
  participant F as front.php::handle_devis_v2
  participant M as matching.php
  participant E as emails.php → wp_mail
  V->>T: formulaire (nonce idc_devis_form, honeypot)
  T->>F: POST admin-post.php action=idc_submit_devis2 (AJAX JSON)
  F->>F: nonce + honeypot + rate-limit 2 min/IP + sanitisation
  F->>F: CPT demande_devis + meta + termes metier + consentement horodaté
  F->>M: idc_match_artisans() (métier ∩ département, max 5)
  F->>E: devis_admin, devis_client, devis_artisan (modèles)
  F-->>V: redirection /devis-confirmation/
```
Le handler **v1** (`idc_submit_devis`, shortcode `[idc_devis_form]`) reste enregistré mais aucun gabarit ne l'utilise (voir `code-herite-et-inutilise.md`).

### 4.2 Authentification et accès
```mermaid
flowchart TD
  L[/connexion/ (page du thème)] -->|POST log/pwd + redirect_to| W[wp-login.php]
  W -->|succès| R{Rôle}
  R -->|client| DC[/dashboard/client/ (tpl-dashboard-client)]
  R -->|artisan| DA[/dashboard/artisan/ (tpl-dashboard-artisan)]
  R -->|idc_manage| SPA[/infodevis-admin/]
  W -->|échec| L2[/connexion/?erreur=1]
  G[GET wp-login.php] -->|redirigé| L
  WA[/wp-admin/] -->|sans manage_options/idc_manage| R
  SPA -->|non connecté| L
  SPA -->|connecté sans idc_manage| D403[403 wp_die]
```
Gardes : `idv_require_role()` dans chaque gabarit d'espace, `is_user_logged_in()` + propriété de l'objet (`_idc_user_id`, `_idc_client_user_id`) + nonce dans chaque handler (à vérifier handler par handler en LOT3).

### 4.3 Abonnement artisan (Stripe)
`page-tarifs-pro.php` → `admin_post_idc_stripe_checkout` (rôle artisan + nonce) → `idc_stripe_request('POST','checkout/sessions')` → redirection Stripe → retour (`idc_stripe_confirm_on_return`) **et** webhook `POST /wp-json/idc/v1/stripe-webhook` (signature `Stripe-Signature` HMAC-SHA256, `hash_equals`, idempotence par id d'événement, journal) → `idc_stripe_set_plan()` (user meta + fiche) → email `abonnement_active` ; synchronisation horaire `idc_stripe_sync_all()` ; échec de paiement → délai de grâce (`automations.php`).

### 4.4 Inscription artisan et vérification SIRET
`page-inscription.php` → `admin_post_nopriv_idc_register_artisan` (nonce, honeypot, consentement) → compte `artisan` + fiche `pending` + connexion automatique + email admin/bienvenue → à l'enregistrement de la fiche, `idc_siret_lookup()` : `verifie` (publication automatique) / `ferme` ou `introuvable` (reste en attente, remonte dans « À traiter ») / `api_indisponible` (aucune validation automatique).

### 4.5 Rendez-vous, messagerie, avis, documents
- RDV : `tpl-prendre-rdv` (créneaux AJAX `idc_creneaux` depuis `dispos.php`) → `admin_post_idc_rdv_create` → CPT `rdv` → emails + rappels automatiques (`rappel_rdv_heures`).
- Messagerie : AJAX `idc_message_send` (table `idc_messages`, thread demande × fiche) + notifications (`idc_notifications`) + email `message_nouveau`.
- Avis : client connecté → `admin_post_idc_submit_avis` (anti-doublon) → `pending` → modération (SPA) → recalcul des notes → fiche artisan.
- Documents KYC : upload AJAX → dossier `uploads/idc-private-<hash>/` (`.htaccess deny`) → lecture via `idc_document_view` (propriétaire ou équipe) → validation dans la SPA.

### 4.6 Administration (SPA)
`/infodevis-admin/` (shell HTML sans thème) → `app.js` charge `/bootstrap` (badges, énumérations, métiers) → vues par route → appels `fetch` avec `X-WP-Nonce` → `ida_rest_permission()` sur chaque route. Les écrans wp-admin natifs restent accessibles aux administrateurs (groupe « Administration WordPress », `?classic=1`).

### 4.7 Automatisations
`idc_automations_cron` (horaire) → `idc_automations_run_all()` : rappels RDV, demandes d'avis, relances devis (max 2, 3 j), grâce paiements, demandes bloquées (2 j), rappels profil ; réglages en option, journal 200 entrées ; supervision et exécution manuelle via `/automations*`.

## 5. Communication entre composants

| De → vers | Mécanisme | Protection |
|---|---|---|
| Thème → cœur | fonctions PHP (`idc_*`), `admin-post.php`, `admin-ajax.php` | nonces WordPress, rôle, propriété |
| SPA → cœur | REST `idc/v1/admin/*` (fetch + `X-WP-Nonce`, cookie d'auth) | `idc_manage` sur 100 % des routes (vérifié) |
| Stripe → cœur | REST `idc/v1/stripe-webhook` | signature HMAC, idempotence |
| Cœur → Stripe / SIRET | `wp_remote_request` / `wp_remote_get` | timeouts 15 s / 8 s, pas de retry |
| Cœur → emails | `wp_mail` → WP Mail SMTP | journal, renvoi, rétention 30 j |
| Cron | WP-Cron (local), cron système (prod prévu) | — |

## 6. Hébergement et environnements

| Environnement | État |
|---|---|
| Local (actuel) | WAMP, `http://info-devis.local`, HTTP, `root` sans mot de passe, `display_errors=On`, Mailtrap sandbox, Stripe test |
| Production (prévue, **non déployée**) | online.net (FTP/phpMyAdmin), `https://info-devis.fr`, `deploy/wp-config-prod.php` + `.env`, Brevo SMTP, Stripe LIVE à créer, cron système, sauvegardes hors web-root (`IDC_BACKUPS_DIR`) |
| Administration sur sous-domaine (`admin.info-devis.fr`) | **non étudié dans le code** : l'admin est aujourd'hui servie par le même WordPress sous `/infodevis-admin/` (cookies, nonces et sessions partagés avec le site public). Décision d'architecture à prendre en LOT2. |

## 7. Ce qui est présent mais hérité d'une architecture antérieure
- Shortcodes et dashboards « V1 » dans `front.php` (phase shortcodes du 15/07) remplacés par les gabarits du thème autonome (16-17/07).
- Pages d'administration classiques `admin-pages.php` (menu « Info Devis » dans wp-admin) coexistant avec la SPA.
- Thème Astra et docs « thème enfant Astra » : le thème est autonome depuis la refonte « conversion fidèle ».
Détail et preuves : `code-herite-et-inutilise.md`.

## 8. Dépendances au cahier des charges (fonctions présentes / absentes)
Présentes et exécutées : devis multi-métiers, annuaire, fiches, matching, SIRET, avis, RDV/dispos, messagerie, signature, documents KYC, abonnements Stripe, blog artisan, apparence, stats, notifications, emails administrables, automatisations, RGPD, SEO, PWA, admin SaaS.
Non reprises (documentées comme différées) : Google OAuth, chatbot « intelligent » (le widget JS hérité `chatbot.js` est chargé sur toutes les pages — rôle à confirmer en LOT6), vérification d'email à l'inscription, favoris persistants (localStorage seulement), paiement d'un devis par le client, MFA.

## 9. Écarts entre documentation existante et code réel (à corriger dans le dossier mémoire)

| Documentation | Affirmation | Réalité constatée |
|---|---|---|
| `docs/synthese-projet-infodevis.md` §4 | « Aucune table personnalisée » | 5 tables maison (`wp_idc_*`, `wp_idv_email_logs`) |
| `docs/synthese…` §6, `architecture-wordpress.md`, `audit-initial.md` | « thème enfant Astra » | thème autonome (`style.css` sans `Template`, Astra inactif) |
| `docs/synthese…` §6 | « ~25 routes » REST | 43 routes admin + 1 webhook |
| `docs/synthese…` §5, `changelog.md` | « 9 modèles d'emails » | 20 modèles dans le catalogue |
| `docs/production-readiness.md` | rôle `gestionnaire` « bien délimité » | 14 capacités dont `delete_others_posts`, `delete_published_posts` + `idc_manage` (accès sauvegardes/journaux) — point H2 de `audit-securite-complet.md` toujours ouvert |
| `docs/production-readiness.md` | « énumération utilisateurs bloquée » (DEPLOY.md) | `/?author=1` redirige vers `/author/jonathan/` |
| `infodevis-admin.php` | « Version: 1.1.0 » | `IDA_VERSION = '1.3.0'` |
| `uninstall.php` | supprime `idc_stripe_events` | l'option réelle est `idc_stripe_event_log` ; 15 autres options maison non couvertes |
