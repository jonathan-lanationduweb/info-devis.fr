# LOT4 — Fiabilisation des API, des secrets et des services externes : rapport de clôture (04/11/2026)

Branche locale `lot4/integrations` (non poussée : autorisation requise). Aucune valeur de secret dans ce rapport. Aucun paiement réel. Compte `jonathan` non touché (2FA toujours inactive : à activer par son propriétaire).

## 1. Ce qui fonctionne (vérifié)

| Service | Vérifié en **réel** (mode test) | Vérifié en **simulation** | Reste à vérifier en production |
|---|---|---|---|
| **Stripe** | API joignable avec la clé TEST (`livemode=false`) ; session Checkout créée (price Silver, URL checkout.stripe.com) puis expirée ; synchronisation Stripe → WordPress | 11 scénarios de webhook signés avec le vrai secret : souscription, relivraison (idempotence), signature invalide / ancienne / absente, `invoice.paid`, `invoice.payment_failed` (grâce), `subscription.updated` (price → plan, annulation programmée), `subscription.deleted` (gratuit), événement inconnu, charge utile invalide ; panne réseau et HTTP 503 (nouvelle tentative, état en erreur) | clés et prix LIVE ; endpoint webhook de production + secret ; un paiement de bout en bout avec une carte de test Stripe (non fait : consigne « aucun paiement ») |
| **SIRET** | SIRET actif → `verifie` ; entreprise cessée → `ferme` (exécutions 3 et 4 ; la dernière n'a pas obtenu de SIRET fermé de l'API : ignoré) ; SIRET valide inconnu → `introuvable` ; revérification automatique d'une fiche en attente | API injoignable / 429 / réponse non JSON → `api_indisponible`, fiche en attente, **rien validé** ; données incohérentes ; cache 24 h ; 4 cas de format | rien (API publique sans clé) ; surveiller les quotas |
| **E-mails** | envoi réel via SMTP Mailtrap (bac à sable : rien ne part) → journal `sent` ; serveur rétabli → renvoi réussi, ligne résolue | serveur injoignable → `failed` + corps conservé ; renvoi automatique (tentative 2) ; anti-doublon ; connexion SMTP fermée après échec | fournisseur de production (Brevo), SPF/DKIM/DMARC, **e-mail de test externe** — la délivrabilité réelle n'est pas annoncée |
| **État des services** | contrôle actif administrateur : Stripe + SIRET + SMTP OK | — | — |
| **Secrets** | `wp-config.php` sans littéral ; site 200 ; Stripe/SMTP configurés ; 0 motif de clé dans Git ; aucun secret dans les API | — | rotation des clés test et Mailtrap avant la production |

Suites : `tests/integration/services-suite.php` **51 réussis / 0 échoué / 1 ignoré** (52) ; non-régression `tests/security/security-suite.php` **97/97** ; site public 200.

## 2. Ce qui a été corrigé (registre V-026 → V-033)
1. **Secrets en clair dans `wp-config.php`** → `.env.local` hors racine web, chargeur `idv_env_local()` (même principe que `.env` en production).
2. **Webhook Stripe** : idempotence posée avant traitement, exception → 500 (relivraison Stripe), rejets de signature journalisés (journal Stripe + journal de sécurité + état), `Idempotency-Key` sur les POST, erreurs d'API journalisées.
3. **SIRET** : indisponibilité ≠ verdict ; fiche en attente + revérification horaire ; Luhn local (exception La Poste corrigée après détection par la suite) ; cache 24 h ; messages lisibles.
4. **E-mails** : **connexion SMTP laissée ouverte après un refus** (tous les envois suivants du processus échouaient — constaté en réel) → session fermée sur `wp_mail_failed` ; anti-doublon 10 min ; renvois espacés ; détail SMTP dans le journal des échecs.
5. **Services** : appels sortants avec délai et nouvelle tentative ; état mémorisé par service ; tableau de bord réel ; `GET /services/status`, `POST /services/check`.

## 3. Ce qui reste à configurer (hors local)
- Stripe LIVE : produits/prix, clés, endpoint `https://info-devis.fr/wp-json/idc/v1/stripe-webhook` (événements : `checkout.session.completed`, `invoice.paid`, `invoice.payment_failed`, `customer.subscription.updated`, `customer.subscription.deleted`), secret → `.env`.
- Brevo : clé SMTP → `.env` ; authentification du domaine (DKIM), SPF, DMARC ; e-mail de test externe.
- Cron système toutes les 5 min (`DISABLE_WP_CRON=true`) ; horloge NTP (tolérance webhook 5 min).
- Rotation des secrets de test (voir `secrets-et-rotation.md` §4) ; utilisateur MySQL dédié.
- 2FA du compte `jonathan`.

## 4. Fichiers modifiés / créés
- `wp-content/plugins/info-devis-core/includes/services.php` (nouveau) ; `info-devis-core.php` (require) ; `includes/stripe.php`, `siret.php`, `emails.php`.
- `wp-content/plugins/infodevis-admin/includes/rest-api.php` (routes), `rest-security.php` (status/check, libellés), `rest-dashboard.php` (santé), `email-logs.php` (pause, détail SMTP) ; `assets/js/views/dashboard.js`, `assets/js/icons.js`.
- `wp-config.php` (local, hors Git) : chargeur `.env.local` ; `C:/wamp64/prive-infodevis/.env.local` (nouveau, hors Git).
- `tests/integration/services-suite.php` (nouveau).
- Docs : `docs/memoire/integrations-stripe-siret-emails.md`, `docs/securite/secrets-et-rotation.md`, `docs/exploitation/depannage-services.md`, ce rapport, `vulnerabilites-et-corrections.md`, `architecture-securite.md`, `risques-residuels.md`, `tests-securite.md`, `docs/stripe.md`, `docs/emails.md`, journal, index, index des captures.

## 5. Risques restants
Voir `risques-residuels.md` R11, R14-R18 : clés test non renouvelées, webhook injoignable en local (filet : retour vérifié + synchronisation horaire), délivrabilité non prouvée, limite de débit du fournisseur d'e-mails, API SIRET sans garantie, horloge serveur. Journaux en options WordPress (R6) : acceptable au volume actuel.

## 6. Git
Branches `lot2/securisation-acces` et `lot3/securisation-code` poussées après vérification (0 fichier interdit, 0 secret, 0 trailer d'outil). `lot4/integrations` : commit local uniquement. La branche `wordpress` locale (historique nettoyé) diffère toujours d'`origin/wordpress` : push forcé à réaliser par le propriétaire du dépôt s'il le souhaite (non fait).
