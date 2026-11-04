# Risques résiduels — InfoDevis (après LOT3, 04/11/2026)

Aucune application n'est « sans faille ». Ce document liste honnêtement ce qui a été testé, ce qui reste exposé par construction, et ce qui n'a pas été vérifié.

## Testé et corrigé (voir `vulnerabilites-et-corrections.md`, `tests-securite.md`)
Accès administrateur (barrière + 2FA + limitation), énumération, XML-RPC, fichiers sensibles, exécution PHP dans les médias et le thème, CSRF (nonces sur 40 handlers), IDOR (messagerie, signature, documents, RDV, avis, leads, blog), injections SQL (requêtes préparées), XSS stocké (assainissement en entrée + échappement en sortie), téléversements (MIME restreints, double extension), rejeu (signature), permissions REST par route et par objet, mass-assignment (listes blanches), médias privés, erreurs PHP, cookies, en-têtes.

## Résiduel par construction (décision à prendre ou travail ultérieur)

| # | Risque | Pourquoi il reste | Réduction prévue |
|---|---|---|---|
| R1 | **Vérification d'email absente à l'inscription** ; un visiteur peut créer une demande de devis avec l'email d'un tiers → la demande apparaît dans l'espace de ce tiers (rattachement par email) | parcours historique « sans friction » | LOT6 : double opt-in (lien de confirmation) et rattachement des demandes anonymes uniquement après confirmation |
| R2 | **Connexion automatique après inscription** | idem | LOT6 (lié à R1) |
| R3 | **Barrière amont = secret partagé** d'équipe | HTTP Basic, choix compatible mutualisé | rotation à chaque départ ; Zero-Trust (identité individuelle) si l'hébergement le permet |
| R4 | **CSP non stricte** : `script-src 'unsafe-inline'` resterait nécessaire (scripts inline du thème, Tailwind) ; la politique complète n'est qu'en **Report-Only** | refonte des scripts inline (nonces CSP) non faite | LOT10/LOT15 : nonces CSP sur les scripts inline puis passage en mode strict |
| R5 | **Blocage par IP** : une équipe derrière une même IP publique peut se bloquer (20 échecs/h) ; derrière un CDN/proxy, `IDC_TRUSTED_PROXY` doit être défini sinon toutes les requêtes partagent l'IP du proxy | arbitrage sécurité / confort | configurer `IDC_TRUSTED_PROXY` au déploiement ; seuils ajustables (`idc_login_protection_settings`) |
| R6 | **Journal de sécurité en option WordPress** : fenêtre de perte d'entrées possible sous forte concurrence (relecture non cachée mais pas de verrou) | simplicité (pas de table dédiée) | LOT9 : table `idc_security_log` si le volume le justifie |
| R7 | **Sideload d'image par URL** (blog artisan) : le serveur télécharge une URL fournie par un artisan (`media_sideload_image`, protégé par `wp_safe_remote_get` contre les adresses internes) | fonctionnalité voulue | restreindre aux extensions d'image, ou désactiver au profit de l'upload |
| R8 | **Gestionnaire** peut lire les données personnelles des clients/artisans (son métier) et éditer tout contenu éditorial | rôle d'exploitation | journalisation (en place) ; export/anonymisation réservés (en place) ; revue des accès à chaque départ |
| R9 | **Référence de demande** (`DVaammjj-XXXX`, 4 caractères aléatoires) utilisée sur la page de confirmation via un transient : la page ne révèle que les métiers choisis (pas de données personnelles) | — | néant (données non sensibles) |
| R10 | **Identifiant de connexion dérivé de l'email** (`prenom.nom` devinable) | lisibilité | compensé par la limitation des tentatives + 2FA équipe ; les clients/artisans n'ont pas de 2FA (option future) |
| R11 | **Secrets locaux** (Mailtrap, Stripe test, ancienne appli) considérés compromis | historique | rotation avant production (LOT4) |
| R12 | **HTTPS absent en local** : `Secure`/HSTS/COOP ne sont actifs qu'en production | environnement | vérifier au déploiement (LOT15) |
| R13 | **Hébergement mutualisé** : pas de WAF, pas de limitation réseau, pas de VPN | offre | envisager Cloudflare (gratuit) devant le site ; ou offre supérieure |

## Non vérifié (hors périmètre LOT3)
- Services externes en conditions réelles : Stripe LIVE, SMTP Brevo, API SIRET (quotas, pannes) — LOT7/LOT8.
- Sauvegardes et restauration en production — LOT9/LOT15.
- Dépendances JavaScript de build (`node_modules`, dev uniquement, non déployées) : pas d'audit `npm audit` effectué (aucune dépendance exécutée en production).
- Tests de charge / déni de service.
- Permissions des fichiers côté hébergeur (Windows local non représentatif) : à régler au déploiement (fichiers 644, dossiers 755, `wp-config.php` 440).
- Revue des extensions tierces (Yoast, WP Mail SMTP, Two Factor) : prises telles quelles (éditeurs maintenus, mises à jour appliquées).
