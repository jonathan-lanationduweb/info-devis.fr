# Procédure de tests de sécurité — InfoDevis

Mise en place au LOT3 (04/11/2026). Suite **reproductible**, exécutée uniquement en local, avec des comptes et données de test qu'elle crée puis supprime elle-même.

## Exécution

```bash
cd C:\wamp64\www\info-devis.local
C:\wamp64\bin\php\php8.3.28\php.exe -d display_errors=0 tests\security\security-suite.php
```

- Code de sortie `0` = tout passe ; `1` = au moins un échec ; `2` = refus (environnement non local).
- `--keep` conserve les comptes/données de test pour investiguer.
- Prérequis : site servi sur `http://info-devis.local`, `WP_ENVIRONMENT_TYPE=local`, barrière amont active (le mot de passe d'équipe est lu dans `C:\wamp64\prive-infodevis\LISEZ-MOI-ACCES-ADMIN.txt`, jamais affiché).
- Durée : ≈ 40 s (dont 121 appels pour vérifier la limitation des créneaux).

## Ce que la suite vérifie (97 contrôles au 04/11/2026)

| Profil | Contrôles |
|---|---|
| **Visiteur anonyme** (HTTP réel) | fichiers sensibles (`wp-config.php`, `.env`, `deploy/`, `backups/`, `.git`, `README`, `package.json`, `node_modules`, `.vscode`, PHP du thème, listing `uploads/`, `readme.html`, `license.txt`, `debug.log`) ; XML-RPC ; API admin 401 ; `wp/v2/users` 404 ; CPT privés absents de l'API ; énumération (`?author=`, `/author/…`, sitemap auteurs) ; en-têtes de sécurité + CSP Report-Only ; médiathèque REST sans documents KYC ; aucune exécution PHP dans `uploads/` ; barrière amont (401 sans identifiants, page de connexion équipe sans l'application) |
| **Formulaire de devis** (public) | nonce obligatoire, honeypot, XSS stocké neutralisé (`<script>`, `onerror`), HTML retiré des métas, énumération `urgency` respectée, rate-limit 2 min/IP |
| **Connexion** | 6 échecs → blocage ; bon mot de passe refusé pendant le blocage (aucun cookie) ; déblocage |
| **Client / artisan connectés** (HTTP réel) | admin refusée (403 / redirection) ; API admin refusée ; espaces croisés interdits ; AJAX et admin-post **sans nonce** refusés ; IDOR messagerie, signature, page de signature ; **rejeu** de signature (409) ; signature par un tiers (403) ; **téléversement** `.php` et `.png.php` refusés ; rate-limit des créneaux publics (429) |
| **Gestionnaire / administrateur** (serveur REST interne, 2FA active) | matrice de capacités par route ; 404 sur identifiants/types inconnus et non numériques ; mass-assignment (référence de compte inexistante ignorée, statut hors énumération ignoré, HTML retiré, `wp_kses_post` sur le contenu) ; image à la une ≠ document privé ; duplication sans compte lié ; gestionnaire sans 2FA → `ida_mfa_required` |
| **Journal** | blocages journalisés, aucun mot de passe dans le journal |

## Ce que la suite ne couvre pas (à faire à la main ou dans un lot ultérieur)
- Rendu visuel des échappements dans chaque gabarit (le test XSS vérifie la neutralisation **au stockage** ; la revue de code a confirmé `esc_*` dans les gabarits).
- Les écrans wp-admin natifs (Yoast, WP Mail SMTP, profil) — protégés par WordPress et la barrière amont.
- Les services externes (Stripe, SIRET, SMTP) : voir LOT7/LOT8.
- Les attaques réseau (TLS, DNS, DoS volumétrique) — hébergement.

## Tests manuels complémentaires réalisés au LOT3
- Analyse statique : toutes les requêtes `$wpdb` (preparées ou constantes), 40 handlers formulaire/AJAX (nonce + authentification + propriété), 121 `echo` du thème (tous échappés ou littéraux), `$_GET` du thème (dictionnaires de messages + `esc_html`), redirections (`wp_safe_redirect` partout sauf Stripe), fichiers (`realpath` confiné pour les sauvegardes, `media_handle_upload` avec MIME restreints), `unserialize` (uniquement `maybe_unserialize` sur des métas internes), `include` (chemins fixes), JavaScript admin (interpolations échappées via `esc()`, `innerHTML` uniquement sur du HTML interne), JavaScript du thème (chatbot : textes statiques ; favoris : `escapeHtml`).
- Exposition de l'API WordPress native (anonyme) : `media`, `posts`, `artisan`, `guide`, `realisation`, `search`, `types`, `metier` publics (normal) ; `demande_devis`, `avis`, `rdv`, `faq`, `users` fermés.

## Ajouter un test
Chaque contrôle est une ligne `t('nom', condition, 'détail')`. Les sections HTTP utilisent `http()` (ajoute la barrière amont sauf `basic => false`) et `http_login()` (session réelle). Les sections REST utilisent `rest_do_request()` après `wp_set_current_user()`.
