# Procédure de tests de sécurité et de fiabilité — InfoDevis

Trois suites **reproductibles**, exécutées uniquement en local, avec des comptes et données de test qu'elles créent puis suppriment elles-mêmes :
- `tests/security/security-suite.php` — sécurité (LOT3, 04/11/2026), 97 contrôles ;
- `tests/integration/services-suite.php` — services externes Stripe / SIRET / e-mails (LOT4, 04/11/2026), 52 contrôles ;
- `tests/integration/data-suite.php` — fiabilité des données et des écritures (LOT5, 04/11/2026), 58 contrôles dont 7 scénarios de **concurrence réelle** (processus PHP parallèles via `tests/integration/workers/worker.php`).

```bash
C:\wamp64\bin\php\php8.3.28\php.exe tests\integration\data-suite.php
```

## Suite des données : ce qu'elle vérifie (58 contrôles au 04/11/2026)

| Domaine | Contrôles |
|---|---|
| **Base** | 29/29 tables InnoDB |
| **Comptes** | inscription artisan réelle (handler `idc_handle_register`) → compte + fiche ; SIRET vérifié dès l'inscription (API simulée : active → fiche vérifiée et publiée ; fermée → modération ; en panne → revérification, rien validé) ; e-mail déjà utilisé refusé ; back-office : lier un compte déjà lié à une autre fiche → 409 |
| **Demandes** | référence unique (format + base) ; dépôt réel → rattachée au compte, statut « sent » ; artisans notifiés = fiches publiées du métier, sans doublon, Gold en premier ; **3 soumissions simultanées depuis la même IP → 1 demande** ; 0 référence en double ; duplication back-office → nouvelle référence, pending, sans historique |
| **Réponses des artisans** | artisan notifié accepte → « accepted » ; **2 réponses simultanées du même artisan → 1 réponse** ; fiche non validée refusée ; artisan non notifié refusé ; demande annulée close |
| **Statuts de demande** | transitions du parcours (pending → completed interdit, chaîne complète autorisée) ; invariants (terminée, signée) même pour l'admin ; statut inconnu 400 ; Kanban → 409 ; journal |
| **Rendez-vous** | créneaux disponibles ; **3 réservations simultanées du même créneau (2 clients) → 1 RDV** ; créneau retiré ; transitions ; notification unique |
| **Avis** | **2 dépôts simultanés → 1 avis** ; rattaché au bon client / fiche / auteur ; publication automatique sur relation réelle, note recalculée ; doublon refusé ensuite ; masquage → note à 0 |
| **Signature** | **3 signatures simultanées → 1** (verrou + index unique) ; index unique présent ; demande « in_progress » ; notification unique |
| **Abonnements (Stripe simulé)** | plan Silver sans client Stripe → gratuit ; résiliation côté Stripe → gratuit + canceled + fiche alignée ; fiche ≠ compte → alignée ; plan verrouillé par abonnement actif → 409 |
| **Permissions** | gestionnaire 403 sur `/integrity` et `/integrity/repair` ; administrateur 200 ; ligne « Cohérence des données » du tableau de bord ; visiteur 401 |
| **Suppressions** | client supprimé → notifications supprimées, liens retirés, signature conservée ; artisan supprimé → fiche dissociée et dépubliée ; journal ; aucune anomalie nouvelle |
| **Automatisations** | **2 exécutions simultanées du cron → 1 effectuée, 1 ignorée journalisée** |
| **Sauvegarde** | `POST /backups` → dump vérifié (lignes = base), `MANIFEST.json` (SHA-256), drapeau `verified` dans la liste ; sauvegarde de test supprimée |

## Exécution

```bash
cd C:\wamp64\www\info-devis.local
C:\wamp64\bin\php\php8.3.28\php.exe -d display_errors=0 tests\security\security-suite.php
```

```bash
C:\wamp64\bin\php\php8.3.28\php.exe tests\integration\services-suite.php
```

- Code de sortie `0` = tout passe ; `1` = au moins un échec ; `2` = refus (environnement non local).
- `security-suite.php --keep` conserve les comptes/données de test pour investiguer ; `services-suite.php --no-network` n'exécute que les simulations et la logique locale (aucun appel sortant).
- Prérequis : site servi sur `http://info-devis.local`, `WP_ENVIRONMENT_TYPE=local`, barrière amont active (le mot de passe d'équipe est lu dans `C:\wamp64\prive-infodevis\LISEZ-MOI-ACCES-ADMIN.txt`, jamais affiché) ; pour la suite des services : `.env.local` renseigné (clés Stripe **TEST**, identifiants Mailtrap).
- Durée : ≈ 40 s (sécurité, dont 121 appels pour la limitation des créneaux) ; ≈ 3 min (services, dont les pauses imposées par la limite de débit du bac à sable Mailtrap).

## Suite de sécurité : ce qu'elle vérifie (97 contrôles au 04/11/2026)

| Profil | Contrôles |
|---|---|
| **Visiteur anonyme** (HTTP réel) | fichiers sensibles (`wp-config.php`, `.env`, `deploy/`, `backups/`, `.git`, `README`, `package.json`, `node_modules`, `.vscode`, PHP du thème, listing `uploads/`, `readme.html`, `license.txt`, `debug.log`) ; XML-RPC ; API admin 401 ; `wp/v2/users` 404 ; CPT privés absents de l'API ; énumération (`?author=`, `/author/…`, sitemap auteurs) ; en-têtes de sécurité + CSP Report-Only ; médiathèque REST sans documents KYC ; aucune exécution PHP dans `uploads/` ; barrière amont (401 sans identifiants, page de connexion équipe sans l'application) |
| **Formulaire de devis** (public) | nonce obligatoire, honeypot, XSS stocké neutralisé (`<script>`, `onerror`), HTML retiré des métas, énumération `urgency` respectée, rate-limit 2 min/IP |
| **Connexion** | 6 échecs → blocage ; bon mot de passe refusé pendant le blocage (aucun cookie) ; déblocage |
| **Client / artisan connectés** (HTTP réel) | admin refusée (403 / redirection) ; API admin refusée ; espaces croisés interdits ; AJAX et admin-post **sans nonce** refusés ; IDOR messagerie, signature, page de signature ; **rejeu** de signature (409) ; signature par un tiers (403) ; **téléversement** `.php` et `.png.php` refusés ; rate-limit des créneaux publics (429) |
| **Gestionnaire / administrateur** (serveur REST interne, 2FA active) | matrice de capacités par route ; 404 sur identifiants/types inconnus et non numériques ; mass-assignment (référence de compte inexistante ignorée, statut hors énumération ignoré, HTML retiré, `wp_kses_post` sur le contenu) ; image à la une ≠ document privé ; duplication sans compte lié ; gestionnaire sans 2FA → `ida_mfa_required` |
| **Journal** | blocages journalisés, aucun mot de passe dans le journal |

## Suite des services externes : ce qu'elle vérifie (52 contrôles au 04/11/2026)

Chaque ligne porte sa nature : **[SIM]** réponse forgée localement (`pre_http_request`, `phpmailer_init`) ; **[RÉEL]** service réel en mode test ; **[LOCAL]** logique interne sans réseau. Un service réel indisponible au moment du test (API SIRET saturée, limite de débit Mailtrap) est marqué **SKIP** avec le motif, jamais compté comme réussi.

| Domaine | [SIM] | [RÉEL] | [LOCAL] |
|---|---|---|---|
| **Stripe — webhook** | `checkout.session.completed` signé → plan appliqué (compte + fiche) ; relivraison → « already processed » ; signature invalide → 400 ; signature > 5 min → 400 ; sans en-tête → 400 ; `invoice.payment_failed` → `past_due` + délai de grâce ; `invoice.paid` → `active`, grâce effacée, période prolongée ; `subscription.updated` (price Silver, annulation programmée) ; `subscription.deleted` → gratuit ; événement non géré → 200 ; charge utile sans type → 400 | — | secret configuré ; rejets journalisés sans contenu |
| **Stripe — API** | panne réseau → `WP_Error`, 2 appels (nouvelle tentative) ; HTTP 503 → `WP_Error` avec statut | lecture du solde avec la clé **TEST** (`livemode=false`) ; création d'une session Checkout TEST (price Silver) → URL `checkout.stripe.com`, **aucun paiement**, session expirée aussitôt ; synchronisation d'un compte sans abonnement → inchangé | état du service en erreur puis OK |
| **SIRET** | API injoignable → fiche « à revérifier », rien validé, toujours en attente ; HTTP 429 → `api_indisponible` + message « saturée » ; réponse non JSON → `api_indisponible` | SIRET actif (siège La Poste) → `verifie` ; entreprise cessée (obtenue dynamiquement de l'API) → `ferme` ; SIRET valide mais inconnu → `introuvable` ; revérification automatique (cron) → fiche vérifiée, marque retirée | 4 cas de format (13 chiffres, Luhn faux, La Poste, lettres) ; invalide → aucun appel ; cache 24 h sans requête ; données incohérentes → `ferme` ; mauvais SIREN → `introuvable` ; état + fiches en attente |
| **E-mails** | serveur injoignable → journal `failed` avec corps conservé ; renvoi automatique tenté (tentative 2, toujours en échec) | envoi via Mailtrap sandbox → journal `sent` (rien ne part réellement) ; serveur rétabli → renvoi réussi, ligne résolue, pas de doublon de ligne | anti-doublon (même message < 10 min refusé, une seule ligne) ; contenu différent accepté ; état SMTP OK / erreur ; **connexion SMTP fermée après échec** |
| **État des services** | — | contrôle actif administrateur (Stripe lecture seule, SIRET, connexion SMTP) | 6 services avec état et aide ; **aucun secret** dans la vue d'ensemble ; gestionnaire : `GET /services/status` 200, `POST /services/check` 403 ; tableau de bord enrichi |

## Ce que les suites ne couvrent pas (à faire à la main ou dans un lot ultérieur)
- Rendu visuel des échappements dans chaque gabarit (le test XSS vérifie la neutralisation **au stockage** ; la revue de code a confirmé `esc_*` dans les gabarits).
- Les écrans wp-admin natifs (Yoast, WP Mail SMTP, profil) — protégés par WordPress et la barrière amont.
- **Un paiement Stripe de bout en bout** (carte de test saisie sur checkout.stripe.com puis webhook réel) : non réalisé — consigne « aucun paiement réel » ; le flux est couvert par la session Checkout réelle (créée puis expirée) et les webhooks simulés avec la vraie signature.
- **Stripe LIVE, SMTP Brevo, délivrabilité réelle** (SPF/DKIM/DMARC) : vérifications restant à faire en production.
- Les attaques réseau (TLS, DNS, DoS volumétrique) — hébergement.

## Tests manuels complémentaires réalisés au LOT3
- Analyse statique : toutes les requêtes `$wpdb` (preparées ou constantes), 40 handlers formulaire/AJAX (nonce + authentification + propriété), 121 `echo` du thème (tous échappés ou littéraux), `$_GET` du thème (dictionnaires de messages + `esc_html`), redirections (`wp_safe_redirect` partout sauf Stripe), fichiers (`realpath` confiné pour les sauvegardes, `media_handle_upload` avec MIME restreints), `unserialize` (uniquement `maybe_unserialize` sur des métas internes), `include` (chemins fixes), JavaScript admin (interpolations échappées via `esc()`, `innerHTML` uniquement sur du HTML interne), JavaScript du thème (chatbot : textes statiques ; favoris : `escapeHtml`).
- Exposition de l'API WordPress native (anonyme) : `media`, `posts`, `artisan`, `guide`, `realisation`, `search`, `types`, `metier` publics (normal) ; `demande_devis`, `avis`, `rdv`, `faq`, `users` fermés.

## Tests manuels complémentaires réalisés au LOT4
- Mesure du débit Mailtrap (4 envois espacés de 3 s) **avant/après** le correctif de fermeture SMTP : avant, 1 refus puis 3 échecs en 0,1 s (« nested MAIL command ») ; après, chaque envoi rouvre une connexion et le 4e passe.
- Recherche de secrets dans Git (index + historique des branches poussées) : 0 motif `sk_test_`, `sk_live_`, `whsec_`, `SMTP_PASS=`.
- Sauvegarde et restauration testées avant le lot (`C:\wamp64\backups-infodevis\lot4-avant-2026-11-04-103353\`, 29 tables).

## Ajouter un test
Chaque contrôle est une ligne `t('nom', condition, 'détail')` (suite de sécurité) ou `t('CATÉGORIE', 'nom', condition, 'détail')` (suite des services ; `null` = ignoré). Les sections HTTP utilisent `http()` (ajoute la barrière amont sauf `basic => false`) et `http_login()` (session réelle). Les sections REST utilisent `rest_do_request()` après `wp_set_current_user()`. Les simulations de panne passent par `pre_http_request` (réponse forgée ou `WP_Error`) et `phpmailer_init` (serveur SMTP invalide).
