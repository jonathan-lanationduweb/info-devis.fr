# LOT2 — Sécurisation des accès et de l'administration (réalisé le 03/11/2026)

Tout ce qui suit est **implémenté, testé en local et versionné**. Les prérequis qui dépendent de l'hébergeur sont listés en §8.

## 1. Ce qui a été construit

| Protection | Où | Comment ça marche |
|---|---|---|
| **Barrière amont** devant l'administration | `.htaccess` (copie : `deploy/htaccess-racine.txt`), `C:\wamp64\prive-infodevis\.htpasswd` (bcrypt, hors racine web) | Apache demande un identifiant/mot de passe d'équipe **avant** toute page de `/infodevis-admin/` et des écrans `/wp-admin/`. `admin-ajax.php`, `admin-post.php` (formulaires du site), `wp-login.php` (clients/artisans via `/connexion/`), l'API REST et le cron ne sont pas concernés. Sans ce mot de passe, un attaquant n'atteint même pas la page de connexion. |
| **Page de connexion de l'équipe** | `infodevis-admin/includes/admin-login.php` + CSS `admin.css` | Page autonome aux couleurs InfoDevis sur `/infodevis-admin/` (identifiant/email, mot de passe, « rester connecté », mot de passe oublié, retour au site, états : identifiants incorrects / compte bloqué / déconnecté / session expirée / compte sans droits). Elle poste vers `wp-login.php` : **un seul système de comptes (WordPress)**. Responsive (375 px). |
| **Double authentification obligatoire** (équipe) | extension officielle **Two Factor 0.17.0** (wordpress.org, GPL, maintenue par des contributeurs du cœur) + `infodevis-admin/includes/mfa.php` | TOTP (application d'authentification) + codes de secours. Tout compte `idc_manage` sans 2FA voit un écran d'activation (lien vers son profil) et **ne peut utiliser ni l'interface ni l'API** (`403 ida_mfa_required`) tant qu'elle n'est pas activée. Écran 2FA traduit en français et habillé InfoDevis. Le fournisseur « dummy » est retiré. |
| **Limitation des tentatives** | `info-devis-core/includes/login-protection.php` | 5 échecs en 15 min (IP + identifiant) → blocage 15 min ; 20 échecs/h par IP → blocage 1 h. Le blocage s'applique **même avec le bon mot de passe** (filtre `authenticate` priorité 99). Message neutre (pas de distinction identifiant inconnu / mot de passe faux). Inscriptions : 3/h/IP. Mot de passe oublié : 5/h/IP. |
| **Journal des événements sensibles** | `idc_security_log` (option, 300 entrées, 30 jours) + `GET /idc/v1/admin/security/log` (administrateurs) | connexions, échecs, blocages, 2FA validée/refusée, inscriptions, rôles modifiés, comptes supprimés, sessions fermées, sauvegardes créées/téléchargées/supprimées, accès admin refusés. Jamais de mot de passe ni de secret. |
| **Cookies de session** | `info-devis-core/includes/security.php` | `HttpOnly` + `SameSite=Lax` sur les 3 cookies d'authentification (+ `Secure` dès HTTPS) ; durée 1 h conservée. « Fermer mes autres sessions » dans le menu utilisateur (`POST /sessions/revoke-others`). |
| **Rôles et permissions cloisonnés** | `info-devis-core.php` (migration `idc_roles_version=2`), `rest-api.php` (`ida_route(..., $cap)`), `app.js` | `gestionnaire` = activité métier (`idc_manage`) ; retrait de `delete_others_posts`/`delete_published_posts`. Capacités réservées aux administrateurs : `idc_manage_settings` (réglages, intégrations, réglages emails/automatisations), `idc_manage_backups` (sauvegardes SQL), `idc_view_sensitive_logs` (journal de sécurité, corps des emails échoués), `idc_run_automations` (exécution manuelle, synchronisation Stripe). Vérifié **route par route côté serveur** ; l'interface masque « Réglages » et explique le refus. |
| **Corps des emails échoués** | `rest-emails.php` | renvoyés uniquement avec `idc_view_sensitive_logs` (liens de réinitialisation protégés). |
| **Architecture `admin.info-devis.fr`** | `infodevis-admin/includes/admin-host.php`, `wp-config.php` (`IDA_ADMIN_HOST`) | Même WordPress, deux hôtes. Sur l'hôte admin : seules les zones d'administration sont servies, URL (REST, wp-admin, connexion, déconnexion, application) réécrites vers l'hôte admin (même origine, aucun CORS), `X-Robots-Tag: noindex`, `robots.txt` interdit tout. Sur l'hôte public : `/infodevis-admin/` redirige vers l'hôte admin, les écrans `/wp-admin/` → 404. Cookies isolés par hôte (WordPress les pose sur l'hôte courant). **Inactif tant que la constante n'est pas définie** (local : aucun vhost disponible sans droits administrateur). |
| **Accès direct aux PHP du thème** | `wp-content/themes/info-devis/.htaccess` | 403 (un appel direct provoquait une erreur fatale révélant le chemin serveur). |
| **Configuration locale alignée** | `wp-config.php` | `WP_ENVIRONMENT_TYPE=local`, `DISALLOW_FILE_EDIT=true`, placeholder `IDA_ADMIN_HOST`. |
| **Composants obsolètes** | mises à jour natives | WordPress **7.0.1 → 7.1.4**, Yoast SEO 28.0 → 28.8, WP Mail SMTP 4.9.0 → 4.10.3. Supprimés (inactifs, réinstallables) : Hello Dolly, Akismet, thèmes Astra, Twenty Twenty-Two/Three/Four. Conservé : Twenty Twenty-Five (thème de repli WordPress). |

## 2. Parcours de connexion de l'équipe (après LOT2)
1. `https://…/infodevis-admin/` → le serveur demande le mot de passe d'équipe (barrière amont).
2. Page « Connexion de l'équipe » → identifiant + mot de passe WordPress (limitation des tentatives).
3. Étape 2FA (code à 6 chiffres, ou code de secours).
4. Tableau de bord ; menu utilisateur : profil, état 2FA, fermer les autres sessions, déconnexion.
Un client ou un artisan connecté qui tente l'administration reçoit un 403 explicite (journalisé) ; `/wp-admin/` le renvoie vers son espace.

## 3. Tests exécutés (tous passés)

| Test | Méthode | Résultat |
|---|---|---|
| Barrière amont | `curl` sans / avec identifiants | 401 `WWW-Authenticate` → 200 ; `admin-post.php` 200, `wp-login.php` 302 `/connexion/`, REST 401 (inchangés) |
| Limitation des tentatives | 6 POST `wp-login.php` erronés puis 1 correct | tentatives 1-5 → `erreur=1`, 6ᵉ → `erreur=locked`, **bon mot de passe pendant le blocage → `locked`, 0 cookie de session** ; même comportement sur `/connexion/` |
| Connexion + 2FA (gestionnaire, puis administrateur) | Playwright (navigateur réel, identifiants lus hors conversation) | page de connexion → étape 2FA (français, bouton InfoDevis) → tableau de bord ; captures |
| Compte sans 2FA | `rest_do_request` + navigateur | interface : écran d'activation ; API : `403 ida_mfa_required` |
| Matrice de permissions (11 routes × 2 rôles) | `rest_do_request` | gestionnaire : `settings`, `backups`, `automations/run`, `automations/settings`, `payments/sync`, `security/log`, `DELETE backups` → 403 ; `bootstrap`, `list`, `emails/logs` (0 corps renvoyé), `sessions/revoke-others` → 200. Administrateur : 200 partout, corps d'emails visibles |
| Interface gestionnaire | navigateur | navigation sans « Réglages », `#/parametres` → message « réservé aux administrateurs », `IDA.caps` cohérent, menu utilisateur enrichi, 0 erreur console applicative |
| Artisan connecté | `curl` | `/infodevis-admin/` 403 « Accès réservé… », `/wp-admin/` → `/dashboard/artisan/`, REST admin 401, son espace 200 |
| Cookies | en-têtes `Set-Cookie` | 3/3 cookies `HttpOnly; SameSite=Lax` |
| Hôte admin (simulation CLI, constante définie) | `test-admin-host.php` | 19/19 : URL REST/wp-admin/app/logout réécrites vers `admin.info-devis.local`, `home_url` inchangé, chemins publics refusés sur l'hôte admin |
| Journal de sécurité | REST administrateur | entrées connexion / 2FA / sessions / blocages horodatées |
| Non-régression après mises à jour (WP 7.1.4) | 27 URL `curl` + matrice REST + `php -l` + `php_error.log` | identiques ; 0 erreur fatale |
| Thème PHP direct | `curl index.php` | 403 |

## 4. Captures (docs/memoire/captures/)
`2026-11-03-lot2-admin-connexion-apres.png`, `…-connexion-mobile-apres.png`, `…-connexion-bloquee.png`, `…-admin-2fa-etape.png`, `…-gestionnaire-dashboard.png`, `…-menu-utilisateur.png`, `…-gestionnaire-reglages-refuses.png`, `…-administrateur-dashboard.png`, `…-profil-two-factor-options.png`. État « avant » : l'administration s'ouvrait après le seul mot de passe, via la page `/connexion/` des membres (captures de juillet dans `docs/captures/wordpress/connexion.png`).

## 5. Procédures d'exploitation
- **Changer le mot de passe d'équipe (barrière)** : regénérer `.htpasswd` (bcrypt) hors racine web ; local : `C:\wamp64\prive-infodevis\` (voir `LISEZ-MOI-ACCES-ADMIN.txt`) ; prod : adapter `AuthUserFile` dans `.htaccess`.
- **Activer la 2FA d'un membre** : Profil WordPress → « Two-Factor Options » → cocher TOTP, scanner, valider ; cocher « codes de secours » et les conserver. Tant que ce n'est pas fait, l'admin reste bloquée pour ce compte.
- **Débloquer un compte** (faux positif) : attendre 15 min, ou supprimer les transients `idc_lp_*` (phpMyAdmin / `wp option`).
- **Réduire ou élargir un rôle** : capacités `idc_*` sur le rôle (profil `administrator` les a toutes) ; l'API applique la capacité de la route sans redéploiement.
- **Consulter les événements sensibles** : `GET /wp-json/idc/v1/admin/security/log` (administrateur connecté) — écran dédié prévu au LOT9 (maintenance/incidents).
- **Activer l'hôte admin** : définir `IDA_ADMIN_HOST` dans `wp-config.php` (prod : variable `ADMIN_HOST` du `.env`) une fois le vhost prêt (§8).

## 6. Décisions prises (et pourquoi)
- Extension **Two Factor** plutôt qu'un MFA maison : code audité et maintenu, compatibilité WordPress garantie, aucun second système de comptes.
- Limitation des tentatives **maison** (≈ 150 lignes, transients) plutôt qu'une extension freemium : besoin simple, aucune dépendance, comportement entièrement connu.
- Barrière HTTP Basic plutôt que Zero-Trust : fonctionne sur tout hébergement mutualisé ; un service Zero-Trust (Cloudflare Access) peut la remplacer plus tard sans toucher au code.
- Gestionnaire **sans** exécution manuelle des automatisations ni synchronisation Stripe (opérations système) — modifiable en donnant `idc_run_automations` au rôle si tu le souhaites.
- Suppression des thèmes/plugins inactifs (surface d'attaque et mises à jour inutiles) ; Twenty Twenty-Five conservé comme repli WordPress.

## 7. Limites et risques résiduels
- La barrière amont est un **secret partagé** d'équipe : à changer à chaque départ. Elle ne remplace pas les comptes individuels + 2FA (qui restent obligatoires).
- Le blocage par IP peut gêner une équipe derrière une même IP publique (NAT) après 20 échecs cumulés en 1 h ; `IDC_TRUSTED_PROXY` à définir si un reverse-proxy/CDN est placé devant le site.
- `SameSite=Lax` : le retour de Stripe Checkout (navigation GET) reste compatible ; un éventuel POST cross-site vers le site perdrait la session (comportement souhaité).
- L'hôte admin n'a pu être testé qu'en simulation (pas de vhost local sans droits administrateur) : test HTTP réel à faire dès que le vhost `admin.info-devis.local` (ou le sous-domaine de prod) existe.
- La CSP reste minimale (`frame-ancestors`, `base-uri`, `object-src`) ; une CSP complète sera construite avec les tests écran par écran (LOT3/LOT15).
- Les comptes de test `qa.*` ont été supprimés en fin de lot ; `jonathan` n'a pas été modifié (sa 2FA est **à activer par lui-même** depuis son profil — l'admin lui est bloquée tant que ce n'est pas fait : **c'est voulu**).

## 8. Prérequis hébergement pour `admin.info-devis.fr` (à vérifier auprès d'online.net)
1. DNS : enregistrement `admin` (A ou CNAME) vers le même serveur.
2. Le sous-domaine doit pointer sur **le même répertoire web** que `info-devis.fr` (vhost/alias, pas un sous-dossier). Si l'offre ne le permet pas : conserver `/infodevis-admin/` derrière la barrière amont (déjà en place) ou passer sur une offre avec vhost.
3. Certificat TLS couvrant `admin.info-devis.fr` (Let's Encrypt).
4. `wp-config.php` prod : `IDA_ADMIN_HOST` via `.env` (`ADMIN_HOST=admin.info-devis.fr`), `COOKIE_DOMAIN` **non défini**.
5. `.htaccess` prod : chemin `AuthUserFile` hors racine web, fichier généré avec `htpasswd -B`.
6. Après activation : tester la connexion sur l'hôte admin, l'absence de `/wp-admin/` sur le public, et `robots`/`noindex` de l'hôte admin.
Snippet Apache (si vhost accessible) :
```
<VirtualHost *:443>
  ServerName admin.info-devis.fr
  DocumentRoot /chemin/vers/www      # même répertoire que info-devis.fr
  # certificat, puis AllowOverride All sur le répertoire
</VirtualHost>
```

## 9. Fichiers créés / modifiés
Créés : `info-devis-core/includes/login-protection.php` · `infodevis-admin/includes/{admin-host,admin-login,mfa,rest-security}.php` · `wp-content/themes/info-devis/.htaccess` · `wp-content/uploads/.htaccess` · `deploy/htaccess-{racine,uploads,theme}.txt` · `wp-content/plugins/two-factor/` (tiers, hors Git) · `wp-content/languages/plugins/two-factor-fr_FR.{mo,po}` (hors Git) · `C:\wamp64\prive-infodevis\` (hors site).
Modifiés : `info-devis-core.php` (rôles v2, require) · `security.php` (cookies) · `access-control.php` (actions 2FA, redirections admin) · `infodevis-admin.php` (requires, `ida_app_url` filtrable) · `app-shell.php` (connexion, 403, 2FA, caps) · `rest-api.php` (capacités par route, routes sécurité) · `rest-dashboard.php` (caps) · `rest-emails.php` (corps gated) · `wp-admin-integration.php` (styles écrans wp-login) · `app.js` (caps, menu, garde réglages) · `admin.css` (connexion) · `page-connexion.php` (message blocage) · `.htaccess` (barrière) · `wp-config.php` (local, hors Git) · `.gitignore`.
