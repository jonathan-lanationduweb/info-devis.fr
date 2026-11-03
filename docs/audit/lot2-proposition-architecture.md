# LOT2 — Proposition d'architecture : séparation site public / administration

**Date :** 03/11/2026 · **Statut :** proposition à valider — **aucune migration réalisée, aucun domaine modifié.**
Cible validée par le propriétaire : site public `https://info-devis.fr`, administration à terme sur `https://admin.info-devis.fr`.

## 0. Point de départ (constaté en LOT1)
- L'administration (`infodevis-admin`) est servie par **le même WordPress**, sous `/infodevis-admin/`, interceptée sur `init` (aucune réécriture), protégée par `auth_redirect()` + capacité `idc_manage`. wp-admin reste accessible aux administrateurs (`?classic=1`). `wp-login.php` est redirigé vers `/connexion/` (page du thème), qui sert **aussi** aux clients et artisans.
- Cookies d'authentification WordPress : un seul domaine (`info-devis.local`), une seule session pour tous les rôles, durée 1 h (`security.php`). API REST appelée en même origine avec `X-WP-Nonce`.
- Hébergement prévu : **online.net mutualisé** (FTP/phpMyAdmin, pas de SSH connu). Capacité de faire pointer un sous-domaine vers **le même** répertoire web : **à vérifier auprès de l'hébergeur** (sur beaucoup d'offres mutualisées, un sous-domaine = un sous-dossier distinct ; ce point conditionne l'option A).

## 1. Les trois options

### Option A — Un seul WordPress, deux noms d'hôte (« alias d'administration »)
`admin.info-devis.fr` pointe sur le même WordPress (vhost ou alias de domaine). Le code devient *host-aware* : sur l'hôte admin, seules `/infodevis-admin/`, `/wp-admin/`, `/wp-login.php`, `/wp-json/` sont servies (le reste → 404/redirection vers le site public) ; sur l'hôte public, ces chemins sont **refusés** (404) pour tout le monde. `WP_HOME`/`WP_SITEURL` restent `info-devis.fr` ; des filtres (`rest_url`, `admin_url`, `site_url`, `login_url`, `wp_redirect`) réécrivent l'hôte quand la requête vient de l'hôte admin, afin que la SPA et wp-admin restent en **même origine** (pas de CORS).

### Option B — Administration applicative séparée (SPA hébergée à part) + WordPress en backend
La SPA est déployée seule sur `admin.info-devis.fr` ; elle appelle `https://info-devis.fr/wp-json/idc/v1/admin/*` en **cross-origin**. L'authentification par cookie WordPress ne fonctionne plus (cookies tiers, `SameSite`) : il faut un second mécanisme (mots de passe d'application WordPress en Basic Auth, ou jetons JWT/OAuth à développer), du CORS avec `credentials`, une gestion de session et de MFA côté SPA.

### Option C — Administration sur le site public, mais derrière un contrôle d'accès **amont** (+ durcissement)
On garde `/infodevis-admin/`, `/wp-admin/`, `/wp-login.php` sur `info-devis.fr`, mais ces chemins sont **inaccessibles sans une seconde barrière** indépendante de WordPress : authentification HTTP (`.htaccess` + fichier de mots de passe hors web-root) et/ou liste d'IP et/ou service Zero-Trust (Cloudflare Access ou équivalent : identité + MFA avant même d'atteindre Apache). À l'intérieur : MFA WordPress pour les comptes `idc_manage`, limitation des tentatives, cookies `Secure/HttpOnly/SameSite=Lax`, révocation des sessions, journalisation. Le changement d'URL n'est **pas** considéré comme une mesure de sécurité : c'est la barrière amont qui compte.

## 2. Comparaison argumentée

| Critère | A — alias admin (même WP) | B — SPA séparée + backend | C — même site + barrière amont |
|---|---|---|---|
| **Cookies** | Cookies d'auth posés sur `admin.info-devis.fr` : **isolés** du public (un cookie volé sur le site public ne donne pas l'admin). Clients/artisans se connectent sur le public, l'équipe sur l'admin. Attention : `COOKIE_DOMAIN` doit rester non défini (par hôte). | Cookies WP inutilisables cross-site ; stockage de jeton côté SPA (risque XSS → vol de jeton). | Cookies inchangés (un seul hôte) ; durcissement `Secure/HttpOnly/SameSite=Lax` + session courte + révocation. |
| **Sessions** | Sessions WordPress natives par hôte ; déconnexion/expiration gérées par WP ; révocation via `WP_Session_Tokens`. | Deux systèmes de session (SPA + WP) à synchroniser. | Sessions natives ; ajout MFA + révocation. |
| **Authentification** | WordPress natif (`wp-login.php` sur l'hôte admin, formulaire métier dédié possible), MFA à ajouter. **Pas de second système de comptes** ✔. | Nécessite Application Passwords (Basic Auth à chaque requête — à proscrire sans HTTPS strict) ou JWT maison : **second mécanisme**, contraire à l'exigence. | WordPress natif + barrière amont (HTTP auth / Zero Trust) + MFA. **Pas de second système de comptes** ✔. |
| **API** | Même origine → `X-WP-Nonce` conservé, aucun changement de l'API. | Cross-origin → CORS `credentials`, préflight, nonces inutilisables, réécriture du client `api.js`. | Inchangée. |
| **CORS** | Aucun (si les URL sont réécrites vers l'hôte courant). Risque de fuite si une URL REST absolue reste sur `info-devis.fr`. | Obligatoire, à maintenir ; `Access-Control-Allow-Credentials` sensible. | Aucun. |
| **CSRF** | Nonces WP conservés ; `SameSite=Lax` par défaut ; `Origin` vérifiable. | Dépend du mécanisme de jeton ; CSRF remplacé par le risque XSS/jeton. | Nonces WP ; `SameSite=Lax`. |
| **Hébergement** | **Point bloquant possible** : le sous-domaine doit pouvoir pointer sur le même répertoire (vhost/alias). Certificat TLS pour `admin.` (Let's Encrypt). | Deux déploiements (statique + WP), deux certificats, deux pipelines. | Rien de nouveau ; Zero-Trust implique un service tiers (DNS chez Cloudflare ou équivalent) — HTTP auth fonctionne partout. |
| **Maintenance** | Un seul WordPress, un seul code ; ajout d'un module « hôte admin » (≈ 150-250 lignes : détection d'hôte, filtres d'URL, refus croisés, robots). | Deux applications à versionner et déployer ; API à contractualiser. | Un fichier `.htaccess`/une règle Zero-Trust + module MFA/rate-limit (≈ 300-400 lignes ou extension éprouvée). |
| **SEO** | `admin.` en `noindex` + `robots.txt` Disallow + HSTS ; le public n'expose plus `/wp-admin/` ni `/wp-login.php` (404). Aucun impact sur le site. | Idem pour `admin.` ; API publique sur le site. | Aucun impact ; les chemins d'admin restent connus mais verrouillés (403/401 amont). |
| **Sécurité** | Isolation des cookies et de la surface d'admin par hôte ; possibilité d'ajouter la barrière amont de C **en plus**. Risque : erreur de réécriture d'URL → fuite de nonce/cookie vers le public (à tester). | Surface la plus large (jeton côté client, CORS, deux auth). | Barrière amont = meilleure protection contre brute-force/0-day WordPress (l'attaquant n'atteint pas `wp-login.php`) ; pas d'isolation des cookies entre public et admin. |
| **Compatibilité WordPress** | Bonne si les filtres d'URL sont complets ; certains écrans wp-admin/plugins (Yoast, WP Mail SMTP) génèrent des URL absolues → à tester écran par écran. | Faible : wp-admin reste sur le public ou devient inaccessible ; plugins tiers non concernés par la SPA. | Totale. |
| **Coût / complexité** | Moyenne (développement + tests d'URL + config hébergeur + certificat). | Élevée (nouveau système d'auth, CORS, double déploiement, MFA à écrire). | Faible à moyenne (configuration + MFA/rate-limit). |
| **Réversibilité** | Simple (désactiver le module, retirer le DNS). | Difficile. | Immédiate. |

## 3. Recommandation

**Phase 1 (LOT2, sans changement de domaine) — Option C intégralement :**
1. Barrière amont sur `/infodevis-admin/`, `/wp-admin/` (sauf `admin-ajax.php`/`admin-post.php` nécessaires au front), `/wp-login.php` : authentification HTTP Basic (fichier hors web-root) en attendant un Zero-Trust si l'hébergeur le permet ; option liste d'IP.
2. MFA (TOTP) pour tout compte `manage_options`/`idc_manage`, avec codes de secours ; écrans de connexion/MFA/récupération au design InfoDevis, **sur le système de comptes WordPress existant**.
3. Limitation des tentatives (connexion, inscription, mot de passe oublié) + journalisation des événements sensibles (connexions, échecs, changements de rôle, sauvegardes, exports).
4. Cookies `Secure` (dès HTTPS), `HttpOnly` (déjà), `SameSite=Lax` ; révocation des sessions (« déconnecter partout ») ; durée de session distincte équipe/membres si souhaité.
5. Refus explicite côté WordPress des écrans d'admin pour `client`/`artisan` (déjà en place) + 404 pour `/wp-admin/` aux anonymes au lieu d'une redirection vers `/connexion/`.

**Phase 2 (après vérification auprès d'online.net que `admin.info-devis.fr` peut servir le même répertoire) — Option A par-dessus C :** alias d'hôte admin, URL host-aware, refus croisés, `noindex`, certificat dédié. Si l'hébergeur ne le permet pas, rester en C (ou envisager un VPS/offre permettant un vhost) — **ne pas dupliquer WordPress**.

**Option B écartée** : second système d'authentification, CORS avec identifiants, jeton côté navigateur, double déploiement ; contraire à l'exigence « sans inventer un second système de comptes » et plus risquée.

## 4. Rôle `gestionnaire` — cloisonnement proposé (V-007)

Objectif validé : gérer l'activité métier **sans** accès aux secrets, sauvegardes SQL, configurations sensibles ni opérations système.

| Capacité (nouvelle) | Donne accès à | Rôles |
|---|---|---|
| `idc_manage` (conservée, **réduite**) | demandes, artisans (vérification, validation), clients, RDV, avis, contenus (pages, articles, guides, FAQ, réalisations), métiers, accueil/carousel, modèles d'emails, état des envois **sans corps de message**, état des automatisations (lecture) | gestionnaire, administrateur |
| `idc_manage_settings` | `/admin/settings` (société, intégrations, identifiants d'API masqués), réglages emails/SMTP, réglages d'automatisation | administrateur |
| `idc_manage_backups` | `/admin/backups*` (création, téléchargement, suppression) | administrateur |
| `idc_view_sensitive_logs` | journaux techniques, corps d'emails échoués, événements Stripe détaillés | administrateur |
| `idc_run_automations` | exécution manuelle des tâches, synchronisation Stripe | administrateur (option : gestionnaire) |
| Capacités WordPress retirées au gestionnaire | `delete_others_posts`, `delete_published_posts` (suppression = administrateur), `edit_pages`/`edit_published_pages` → remplacées par le CRUD de la SPA avec vérification objet par objet | — |

Mise en œuvre : `ida_route()` reçoit une capacité par route (défaut `idc_manage`) ; `wp-admin-integration.php` et la sidebar masquent ce qui n'est pas autorisé (la sécurité reste côté serveur) ; tests : gestionnaire → `/admin/backups` 403, `/admin/settings` 403 masqué, `/admin/list/demande` 200.

## 5. Ce que le LOT2 ne fera pas
Pas de changement de `WP_HOME`/`WP_SITEURL`, pas de DNS, pas de certificat, pas de déplacement de WordPress, pas de suppression d'écran ni d'accès existant (les administrateurs gardent tout).

## 6. Questions pour toi avant de lancer le LOT2
1. Barrière amont : HTTP Basic (fonctionne partout, un mot de passe partagé d'équipe + comptes WP individuels) **ou** Zero-Trust (Cloudflare Access : identité individuelle + MFA, nécessite de gérer le DNS chez Cloudflare) **ou** liste d'IP (bureau/VPN fixes) ? Combinaison possible.
2. MFA : TOTP via extension éprouvée (ex. Two-Factor, maintenu par l'équipe WordPress) ou module maison intégré à la page de connexion InfoDevis ? (recommandation : extension éprouvée + habillage).
3. Les gestionnaires peuvent-ils lancer manuellement les automatisations et la synchronisation Stripe ?
4. Confirmer auprès d'online.net la possibilité « sous-domaine → même répertoire » (pour la phase 2).
