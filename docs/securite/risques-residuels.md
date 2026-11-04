# Risques résiduels — InfoDevis (après LOT5, 04/11/2026)

Aucune application n'est « sans faille ». Ce document liste honnêtement ce qui a été testé, ce qui reste exposé par construction, et ce qui n'a pas été vérifié.

## Testé et corrigé (voir `vulnerabilites-et-corrections.md`, `tests-securite.md`)
Accès administrateur (barrière + 2FA + limitation), énumération, XML-RPC, fichiers sensibles, exécution PHP dans les médias et le thème, CSRF (nonces sur 40 handlers), IDOR (messagerie, signature, documents, RDV, avis, leads, blog), injections SQL (requêtes préparées), XSS stocké (assainissement en entrée + échappement en sortie), téléversements (MIME restreints, double extension), rejeu (signature), permissions REST par route et par objet, mass-assignment (listes blanches), médias privés, erreurs PHP, cookies, en-têtes. **LOT4** : secrets hors `wp-config.php`, webhook Stripe (signature, rejeu, idempotence, relivraison), pannes Stripe/SIRET/SMTP (délais, nouvelles tentatives, état visible), indisponibilité SIRET sans validation, connexion SMTP assainie après échec, anti-doublon d'e-mails.

## Résiduel par construction (décision à prendre ou travail ultérieur)

| # | Risque | Pourquoi il reste | Réduction prévue |
|---|---|---|---|
| R1 | **Vérification d'email absente à l'inscription** ; un visiteur peut créer une demande de devis avec l'email d'un tiers → la demande apparaît dans l'espace de ce tiers (rattachement par email) | parcours historique « sans friction » | LOT6 : double opt-in (lien de confirmation) et rattachement des demandes anonymes uniquement après confirmation |
| R2 | **Connexion automatique après inscription** | idem | LOT6 (lié à R1) |
| R3 | **Barrière amont = secret partagé** d'équipe | HTTP Basic, choix compatible mutualisé | rotation à chaque départ ; Zero-Trust (identité individuelle) si l'hébergement le permet |
| R4 | **CSP non stricte** : `script-src 'unsafe-inline'` resterait nécessaire (scripts inline du thème, Tailwind) ; la politique complète n'est qu'en **Report-Only** | refonte des scripts inline (nonces CSP) non faite | LOT10/LOT15 : nonces CSP sur les scripts inline puis passage en mode strict |
| R5 | **Blocage par IP** : une équipe derrière une même IP publique peut se bloquer (20 échecs/h) ; derrière un CDN/proxy, `IDC_TRUSTED_PROXY` doit être défini sinon toutes les requêtes partagent l'IP du proxy | arbitrage sécurité / confort | configurer `IDC_TRUSTED_PROXY` au déploiement ; seuils ajustables (`idc_login_protection_settings`) |
| R6 | **Journaux en options WordPress** (sécurité, Stripe, état des services) : fenêtre de perte d'entrées possible sous forte concurrence (relecture non cachée mais pas de verrou) | simplicité (pas de table dédiée) | LOT9 : tables dédiées si le volume le justifie |
| R7 | **Sideload d'image par URL** (blog artisan) : le serveur télécharge une URL fournie par un artisan (`media_sideload_image`, protégé par `wp_safe_remote_get` contre les adresses internes) | fonctionnalité voulue | restreindre aux extensions d'image, ou désactiver au profit de l'upload |
| R8 | **Gestionnaire** peut lire les données personnelles des clients/artisans (son métier) et éditer tout contenu éditorial | rôle d'exploitation | journalisation (en place) ; export/anonymisation réservés (en place) ; revue des accès à chaque départ |
| R9 | **Référence de demande** (`DVaammjj-XXXX`, 4 caractères aléatoires) utilisée sur la page de confirmation via un transient : la page ne révèle que les métiers choisis (pas de données personnelles) | — | néant (données non sensibles) |
| R10 | **Identifiant de connexion dérivé de l'email** (`prenom.nom` devinable) | lisibilité | compensé par la limitation des tentatives + 2FA équipe ; les clients/artisans n'ont pas de 2FA (option future) |
| R11 | **Secrets locaux** (Mailtrap, Stripe test) ont transité par l'ancien `.env` et par `wp-config.php` : considérés compromis. Désormais hors racine web (`.env.local`), mais **pas encore renouvelés** | rotation = action sur les dashboards Stripe/Mailtrap (propriétaire du compte) | rotation avant production selon `secrets-et-rotation.md` ; clés LIVE jamais réutilisées des clés test |
| R12 | **HTTPS absent en local** : `Secure`/HSTS/COOP ne sont actifs qu'en production | environnement | vérifier au déploiement (LOT15) |
| R13 | **Hébergement mutualisé** : pas de WAF, pas de limitation réseau, pas de VPN | offre | envisager Cloudflare (gratuit) devant le site ; ou offre supérieure |
| R14 | **Webhook Stripe injoignable en local** : seuls la confirmation au retour (vérifiée côté serveur) et la synchronisation horaire reflètent les paiements ; un délai d'au plus 1 h est possible si les deux chemins manquent | Stripe ne peut pas appeler `info-devis.local` | en production, endpoint déclaré + secret ; `stripe listen` (CLI) pour tester localement si besoin |
| R15 | **Délivrabilité des e-mails non prouvée** : tout est resté dans le bac à sable Mailtrap ; SPF/DKIM/DMARC du domaine non configurés | aucun fournisseur de production branché | au déploiement : compte Brevo, authentification du domaine, e-mail de test externe, puis seulement annoncer une délivrabilité réelle |
| R16 | **Limite de débit du fournisseur d'e-mails** : une demande déclenche jusqu'à 3-4 e-mails en rafale ; le bac à sable gratuit en refuse une partie (absorbée par le renvoi automatique) | offre Mailtrap gratuite | fournisseur de production dimensionné (Brevo : 300/jour gratuit) ; file d'attente différée si le volume l'exige |
| R17 | **API SIRET sans garantie de service** (publique, 7 req/s, pannes passagères) | service tiers gratuit | revérification horaire + modération manuelle ; aucune validation automatique sans réponse (vérifié par la suite) |
| R18 | **Horloge serveur** : la tolérance de 5 min du webhook Stripe suppose une horloge juste | NTP côté hébergeur | vérifier au déploiement ; les rejets sont journalisés (`stripe_webhook_rejected`) |
| R19 | **Pas de clés étrangères** : les liens entre entités sont des métadonnées WordPress ; la cohérence repose sur le code (voies officielles, hooks de suppression) et sur le contrôle de cohérence, pas sur MySQL | modèle WordPress | `idc_integrity_check` exposé aux administrateurs ; exécuter `/integrity` après toute intervention manuelle en base |
| R20 | **Verrous courts en MySQL (`GET_LOCK`)** : si le serveur MySQL est remplacé par un cluster (Galera, ProxySQL multi-nœuds), les verrous nommés ne sont plus globaux | hébergement mutualisé = un seul serveur | revoir si l'architecture change ; les index uniques (signatures) restent valables partout |
| R21 | **Sauvegarde applicative = base seulement** : fichiers (`uploads`, justificatifs privés), `wp-config.php`/`.env` et extensions ne sont pas dans le dump ; restauration manuelle uniquement | choix volontaire (pas de restauration automatique destructrice) | sauvegarde de fichiers côté hébergeur + cron `mysqldump` quotidien au déploiement (`docs/exploitation/sauvegarde-restauration.md` §5) |
| R22 | **Fiche artisan #8 liée au compte administrateur** (`jonathan`, sans rôle artisan) : signalée par le contrôle de cohérence, non modifiée (décision du propriétaire : fiche de test à relier à un compte artisan ou à dépublier) | donnée historique | décision humaine |
| R23 | **Mesure d'audience** : les compteurs de vues (`_idc_vues`) sont désormais atomiques mais restent des écritures à chaque affichage ; derrière un cache de page ils ne compteraient plus | choix simple | si un cache de page est ajouté en production, compter côté GA4 (consentement) ou via une requête asynchrone |

## Non vérifié (hors périmètre LOT5)
- Stripe **LIVE** (clés, prix, endpoint de production), paiement de bout en bout avec une carte de test (consigne « aucun paiement »), portail client Stripe.
- SMTP **Brevo** et délivrabilité réelle (R15).
- Sauvegardes et restauration **en production** (dossier hors racine web, cron, fichiers) — LOT9/LOT15 ; en local, deux restaurations réelles testées au LOT5.
- Dépendances JavaScript de build (`node_modules`, dev uniquement, non déployées) : pas d'audit `npm audit` effectué (aucune dépendance exécutée en production).
- Tests de charge / déni de service (les scénarios de concurrence du LOT5 portent sur 2-3 processus, pas sur la charge).
- Permissions des fichiers côté hébergeur (Windows local non représentatif) : à régler au déploiement (fichiers 644, dossiers 755, `wp-config.php` 440, `.env` 400).
- Revue des extensions tierces (Yoast, WP Mail SMTP, Two Factor) : prises telles quelles (éditeurs maintenus, mises à jour appliquées).
