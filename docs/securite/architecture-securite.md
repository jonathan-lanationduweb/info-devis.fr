# Architecture de sécurité d'InfoDevis (état au 04/11/2026, après LOT1–LOT5)

Ce document décrit **ce qui protège quoi**, couche par couche, avec le fichier responsable. Il est mis à jour à chaque lot.

```mermaid
flowchart TB
  subgraph Reseau["Serveur web (Apache)"]
    HT[.htaccess racine<br/>fichiers cachés/dev → 404 · backups/.env/config → 403<br/>xmlrpc 403 · barrière HTTP Basic admin]
    UP[uploads/.htaccess<br/>aucun script exécuté]
    TH[themes/info-devis/.htaccess<br/>PHP du thème non appelable]
  end
  subgraph WP["WordPress + info-devis-core"]
    SEC[security.php<br/>en-têtes HTTP, CSP, cookies SameSite, session 1 h,<br/>XML-RPC off, anti-énumération, erreurs masquées,<br/>médias privés hors API]
    LP[login-protection.php<br/>limitation des tentatives, quotas inscription/mdp oublié,<br/>journal des événements]
    AC[access-control.php<br/>wp-admin réservé équipe, connexion via /connexion/,<br/>actions wp-login autorisées]
    H[Handlers admin-post / AJAX<br/>nonce + rôle + propriété + assainissement]
  end
  subgraph ADM["infodevis-admin"]
    AL[admin-login.php<br/>connexion équipe]
    MFA[mfa.php + Two Factor<br/>2FA obligatoire UI + API]
    API[rest-api.php<br/>capacité par route]
    ENT[rest-entities.php<br/>capacité par objet, liste blanche de métas,<br/>énumérations, références validées]
    AH[admin-host.php<br/>séparation admin.info-devis.fr]
  end
  Visiteur --> HT --> WP
  HT --> UP
  HT --> TH
  WP --> SEC --> LP --> AC --> H
  Equipe --> HT --> AL --> MFA --> API --> ENT
  AH -.-> API
```

## 1. Authentification et sessions
| Mesure | Fichier | Détail |
|---|---|---|
| Comptes WordPress uniques | — | aucun second système ; rôles `administrator`, `gestionnaire`, `artisan`, `client` |
| Barrière amont (équipe) | `.htaccess` (`deploy/htaccess-racine.txt`) | HTTP Basic devant `/infodevis-admin/` et `/wp-admin/` (hors `admin-ajax.php`/`admin-post.php`) ; mots de passe bcrypt hors racine web |
| Page de connexion équipe | `infodevis-admin/includes/admin-login.php` | poste vers `wp-login.php`, états d'erreur, cookie de test |
| 2FA obligatoire (équipe) | extension Two Factor + `infodevis-admin/includes/mfa.php` | TOTP + codes de secours ; bloque l'interface et l'API (`rest_pre_dispatch`) tant que non activée |
| Limitation des tentatives | `info-devis-core/includes/login-protection.php` | 5/15 min (IP+identifiant), 20/h (IP), priorité 99 sur `authenticate` (bloque même un bon mot de passe) ; inscriptions 3/h/IP ; mot de passe oublié 5/h/IP |
| Messages neutres | `login-protection.php` (`login_errors`) | pas de distinction identifiant inconnu / mot de passe faux |
| Cookies | `security.php` | `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS ; durée 1 h ; fermeture des autres sessions (`/admin/sessions/revoke-others`) |
| Connexion membres | `access-control.php`, `page-connexion.php` | `wp-login.php` en GET redirigé vers `/connexion/` ; actions 2FA/reset autorisées |

## 2. Autorisation
| Niveau | Mécanisme |
|---|---|
| Écrans wp-admin | `access-control.php` : réservés `manage_options` / `idc_manage` ; autres rôles renvoyés vers leur espace |
| Espaces membres | `idv_require_role()` dans chaque gabarit ; `page-espace-membre` aiguille par rôle |
| Actions front (40 handlers) | nonce dédié + `is_user_logged_in()` / `idc_current_artisan_fiche()` + **propriété de l'objet** (`_idc_user_id`, `_idc_client_user_id`, `post_author`, `_idc_artisan_post_id`, matching des leads) |
| API admin (46 routes) | `ida_route(route, méthode, callback, capacité)` : `idc_manage` par défaut ; `idc_manage_settings`, `idc_manage_backups`, `idc_view_sensitive_logs`, `idc_run_automations` réservés à l'administrateur ; nonce REST + cookie ; 2FA exigée |
| Objet par objet (API) | `rest-entities.php` : `current_user_can('edit_post', id)` sur lecture/écriture/action ; liste blanche de métas par type ; énumérations ; références de comptes/fiches validées ; image à la une = média public uniquement ; duplication sans liens de compte/Stripe |
| Webhook Stripe | `stripe.php` : signature HMAC-SHA256 (`hash_equals`, tolérance temporelle), idempotence par identifiant d'événement |
| Documents KYC | `documents.php` : dossier privé `.htaccess deny`, attachement `private` + `_idc_private_document`, visualiseur contrôlé (propriétaire ou équipe), exclusion de l'API médias (`security.php`) |

## 3. Entrées et sorties
- **Entrées** : `sanitize_*`, énumérations `in_array(..., true)`, `(int)`, `preg_match` (dates, heures, codes postaux, SIRET), `wp_kses_post`/`wp_kses` pour le HTML autorisé (contenu éditorial, blog artisan), `esc_url_raw` pour les URL, MIME restreints aux uploads (`media_handle_upload`), taille max.
- **Sorties** : `esc_html`/`esc_attr`/`esc_url` dans les gabarits ; `esc()` dans les vues JavaScript de l'admin ; `textContent` pour les messages utilisateur du chatbot ; JSON via `wp_send_json`/REST (le client échappe).
- **SQL** : `$wpdb->prepare` sur toute requête paramétrée ; aucune concaténation d'entrée.
- **Redirections** : `wp_safe_redirect` (hôte vérifié) ; `redirect_to` encodé et validé par WordPress ; seule la redirection vers Stripe Checkout est externe (URL fournie par l'API Stripe).
- **Fichiers** : chemins confinés par `realpath` + préfixe de base (sauvegardes) ; `basename` sur les noms ; aucune inclusion dynamique d'entrée.

## 4. Surface d'exposition (serveur)
| Élément | État |
|---|---|
| Fichiers de configuration, secrets, sauvegardes, dépôt, docs | 403/404 (`.htaccess`) |
| Fichiers cachés / outillage de dev (`.vscode`, `node_modules`, `package.json`, `*.md`) | 404 |
| Exécution PHP dans `uploads/` et dans le thème | 403 |
| XML-RPC | 403 (serveur) + aucune méthode (WordPress) |
| Énumération des utilisateurs | `?author=`, `/author/…`, sitemap auteurs, `wp/v2/users` fermés |
| Erreurs PHP | jamais affichées hors `WP_DEBUG` (`security.php`), `DISALLOW_FILE_EDIT` |
| En-têtes | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP active minimale, **CSP complète en Report-Only**, HSTS/COOP en HTTPS |
| Composants | WordPress 7.1.4, Yoast 28.8, WP Mail SMTP 4.10.3, Two Factor 0.17.0 ; extensions/thèmes inactifs supprimés |

## 5. Journalisation
`idc_security_log` (option non autoload, 300 entrées, 30 jours, lecture non cachée) : connexions, échecs, blocages, 2FA, inscriptions, rôles, suppressions, sessions, sauvegardes, accès admin refusés. Consultable par `GET /idc/v1/admin/security/log` (administrateur). Aucun secret ni mot de passe journalisé (vérifié par la suite de tests).

## 6. Séparation site public / administration
`admin-host.php` : quand `IDA_ADMIN_HOST` est défini, l'hôte admin ne sert que les zones d'administration (URL REST/wp-admin/connexion réécrites, `noindex`, `robots` interdit), l'hôte public refuse `/wp-admin/` et redirige `/infodevis-admin/`. Cookies isolés par hôte. Inactif tant que l'hébergeur ne fournit pas le sous-domaine sur le même répertoire.

## 7. Vérification
`tests/security/security-suite.php` (97 contrôles, voir `tests-securite.md`) + matrice de non-régression HTTP après chaque lot.

## 8. Services externes (LOT4, 04/11/2026)
| Mesure | Fichier | Détail |
|---|---|---|
| Secrets hors racine web | `wp-config.php` → `idv_env_local()` (local), `deploy/wp-config-prod.php` → `.env` (prod) | plus aucun littéral dans `wp-config.php` ; inventaire et rotation : `secrets-et-rotation.md` |
| Appels sortants bornés | `info-devis-core/includes/services.php` (`idc_remote_request`) | délai 8-10 s, une nouvelle tentative sur erreur réseau / 5xx / 429 |
| État par service | `services.php` (`idc_service_record`, `idc_services_overview`) | option `idc_services_status` ; tableau de bord « État du système » ; `GET /services/status` (équipe) ; `POST /services/check` (administrateurs, `idc_run_automations`) |
| Webhook Stripe | `stripe.php` | signature HMAC + tolérance 5 min, idempotence avant traitement, 500 sur exception (relivraison), rejets journalisés (`stripe_webhook_rejected`), `Idempotency-Key` sur les POST |
| SIRET | `siret.php` | Luhn local, cache 24 h, `api_indisponible` ≠ verdict, fiches en attente revérifiées chaque heure, jamais de validation sans réponse |
| E-mails | `emails.php`, `infodevis-admin/includes/email-logs.php` | anti-doublon 10 min, session SMTP fermée après échec, journal + renvoi automatique espacé (backoff ×4, 3 tentatives) |
| Vérification | `tests/integration/services-suite.php` | 52 contrôles [SIM]/[RÉEL]/[LOCAL], voir `tests-securite.md` §« Services externes » et `docs/memoire/integrations-stripe-siret-emails.md` |

## 9. Intégrité des données (LOT5, 04/11/2026)
| Mesure | Fichier | Détail |
|---|---|---|
| Moteur transactionnel | base `wordpress` | 29/29 tables InnoDB (transactions, verrous de ligne, récupération après crash) |
| Verrous courts | `info-devis-core/includes/integrity.php` (`idc_lock`/`idc_unlock`, MySQL `GET_LOCK`) | RDV (par fiche), avis (client/artisan), signature (par demande), automatisations (non bloquant) |
| Unicité | `signature.php` (index UNIQUE `demande_id`), `integrity.php` (`idc_demande_new_reference`), `rest-entities.php` (un compte ↔ une fiche) | garanties en base ou vérifiées avant écriture |
| Transitions | `integrity.php` (`idc_demande_set_status`), `rdv.php`, `avis.php`, `siret.php` | voies officielles uniques, invariants (signée, terminée), journal |
| Suppressions | `integrity.php` (`deleted_user`, `deleted_post`) | plus de référence orpheline : notifications, fiche, liens client, messages, signatures, documents |
| Contrôle de cohérence | `integrity.php` (`idc_integrity_check`), `infodevis-admin/includes/rest-data.php` | `GET /integrity`, `POST /integrity/repair` (`idc_manage_settings`), résumé sur le tableau de bord ; réparations sûres seulement, journalisées (`integrite`, `integrity_repaired`) |
| Sauvegardes vérifiées | `rest-settings.php` | comptage par table, SHA-256, `MANIFEST.json`, drapeau `verified` ; restauration manuelle documentée (`docs/exploitation/sauvegarde-restauration.md`) |
| Vérification | `tests/integration/data-suite.php` | 58 contrôles dont 7 scénarios de concurrence réelle (processus parallèles) |
