# Secrets d'InfoDevis : emplacement, exposition, rotation (LOT4, 04/11/2026)

Aucune valeur n'est reproduite ici. Les emplacements et procédures suffisent à retrouver et renouveler chaque secret.

## 1. Inventaire et emplacement

| Secret | Usage | Local (poste de développement) | Production |
|---|---|---|---|
| Clés Stripe publique / secrète (`pk_`, `sk_`) | Checkout, API Stripe | `C:/wamp64/prive-infodevis/.env.local` (`STRIPE_PUBLIC`, `STRIPE_SECRET`), **mode TEST** | `.env` à côté de `wp-config.php` (`deploy/.env.example`), **mode LIVE** |
| Identifiants de prix (`price_…`) | offres Silver / Gold | `.env.local` (`STRIPE_PRICE_*`) | `.env` (prix *live*, différents des prix test) |
| Secret du webhook Stripe (`whsec_`) | signature des événements | `.env.local` (`STRIPE_WEBHOOK_SECRET`) | `.env` (secret de l'endpoint de production, différent) |
| Identifiants SMTP | envoi des e-mails | `.env.local` (`SMTP_*`, Mailtrap sandbox) | `.env` (clé SMTP Brevo) |
| Identifiants MySQL | base WordPress | `wp-config.php` (local, hors Git) | `.env` (`DB_*`) |
| Sels WordPress (`AUTH_KEY`…) | cookies, nonces | `wp-config.php` | `.env` / `wp-config-prod.php` (à régénérer : https://api.wordpress.org/secret-key/1.1/salt/) |
| Mot de passe de la barrière amont (HTTP Basic) | accès `/infodevis-admin/` et `/wp-admin/` | `C:/wamp64/prive-infodevis/.htpasswd` + `LISEZ-MOI-ACCES-ADMIN.txt` | fichier htpasswd hors racine web (chemin dans `deploy/htaccess-racine.txt`) |
| Secrets TOTP (2FA) | comptes équipe | métadonnées utilisateur (chiffrées par l'extension Two Factor avec les sels) | idem |
| Clé d'API SIRET | — | **aucune** (API publique sans clé) | aucune |

Mécanisme commun : `wp-config.php` ne contient plus de littéral ; en local `idv_env_local('CLÉ')` lit `.env.local`, en production `deploy/wp-config-prod.php` lit `.env`. Les deux fichiers sont hors Git (`.gitignore` : `.env*`, `wp-config.php`) et, pour `.env.local`, hors racine web.

## 2. Où les secrets ne sont jamais
- **Git** : vérifié au LOT4 (recherche des motifs `sk_test_`, `sk_live_`, `whsec_`, `STRIPE_SECRET=`, `SMTP_PASS=` sur l'index et l'historique des branches poussées : 0 résultat). L'ancien `.vscode/github-accounts.json` a été sorti du dépôt au LOT1.
- **Réponses d'API** : `/services/status`, `/services/check`, `/dashboard`, `/settings` n'exposent que des états et des messages ; la suite `services-suite.php` vérifie l'absence des motifs de clés et du mot de passe SMTP dans la vue d'ensemble.
- **Journaux** : journal Stripe (type, résultat, message), journal de sécurité, journal des e-mails (sans corps pour les envois réussis ; corps conservé 30 jours pour les échecs à renvoyer, puis purgé) — aucun identifiant.
- **Client** : seule la clé **publique** Stripe est destinée au navigateur (et aujourd'hui le Checkout hébergé ne l'exige même pas).
- **Fichiers servis** : `.htaccess` racine refuse `.env*`, `wp-config*`, `backups/`, `deploy/` ; contrôlé par la suite de sécurité (LOT3).

## 3. Procédure de rotation (par secret)

### Stripe — clé secrète
1. Dashboard Stripe → Développeurs → Clés API → « Faire pivoter la clé » (choisir un délai d'expiration de l'ancienne, ex. 1 h).
2. Reporter la nouvelle valeur dans `.env` (prod) ou `.env.local` (local). Aucun redémarrage : PHP relit le fichier à chaque requête.
3. Tableau de bord InfoDevis → « Vérifier les services maintenant » → Stripe OK (lecture du solde).
4. Révoquer l'ancienne clé (si délai non choisi).

### Stripe — secret du webhook
1. Dashboard → Développeurs → Webhooks → endpoint `https://info-devis.fr/wp-json/idc/v1/stripe-webhook` → « Faire pivoter le secret ».
2. Reporter `STRIPE_WEBHOOK_SECRET`. Pendant la fenêtre de recouvrement Stripe signe avec les deux secrets.
3. Envoyer un événement de test depuis le dashboard → journal Stripe : `webhook / ok`.

### Stripe — identifiants de prix
Ne sont pas des secrets. Créer les prix *live* (Silver, Gold) et reporter `STRIPE_PRICE_SILVER` / `STRIPE_PRICE_GOLD` ; `idc_stripe_plan_from_price()` fait la correspondance.

### SMTP (Brevo en production)
1. Brevo → SMTP & API → clés SMTP → créer une nouvelle clé (nommée par date).
2. Reporter `SMTP_PASS` (et `SMTP_USER` si changé).
3. Communication → Emails → e-mail de test ; journal des e-mails : ligne `sent`.
4. Supprimer l'ancienne clé.
En local (Mailtrap) : Sandbox → Inbox → Integration → regénérer les identifiants.

### Barrière amont (HTTP Basic)
Générer un nouveau mot de passe (bcrypt) dans le fichier htpasswd, mettre à jour `LISEZ-MOI-ACCES-ADMIN.txt` (local), informer l'équipe. À faire à chaque départ d'un membre.

### Sels WordPress
Remplacer les 8 constantes : toutes les sessions sont fermées (chacun se reconnecte, 2FA comprise). Les secrets TOTP sont chiffrés avec ces sels par Two Factor : **vérifier avant** que chaque membre a ses codes de secours, ou faire la rotation hors période d'activité et réinitialiser la 2FA si nécessaire.

### MySQL
Créer un nouvel utilisateur MySQL avec les mêmes droits, reporter dans `.env`, vérifier le site, supprimer l'ancien.

## 4. Quand faire une rotation
- Avant la mise en production (les clés de test et les identifiants Mailtrap ont transité par l'ancien `.env`/`wp-config.php` : considérés compromis — R11 des risques résiduels).
- À chaque départ d'un membre de l'équipe ayant eu accès au serveur ou aux dashboards.
- À tout soupçon de fuite (fichier partagé, capture d'écran, dépôt public).
- Au moins une fois par an pour Stripe et SMTP.

## 5. Vérification après rotation
`php tests/integration/services-suite.php` (local) ou, en production, le bouton « Vérifier les services maintenant » du tableau de bord (administrateur) : Stripe (lecture du solde), SIRET, SMTP (connexion). Toute erreur est datée dans « État du système » avec son message.
