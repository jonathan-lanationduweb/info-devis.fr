# Déploiement — InfoDevis

Ce dépôt contient le **code métier** (thème + plugins custom). Pour un site
fonctionnel en production, il faut l'assembler avec WordPress, une base de données
et une configuration. Voici la procédure.

## Prérequis serveur
- PHP 8.1+ (8.3 recommandé), MySQL 8 / MariaDB 10.5+
- HTTPS (certificat Let's Encrypt), accès SSH ou FTP

## 1. Installer WordPress
Télécharger WordPress (https://fr.wordpress.org/telecharger/) et le déployer à la
racine web. Créer une base MySQL + un **utilisateur dédié** (pas `root`).

## 2. Déposer le code de ce dépôt
Cloner ce dépôt et copier dans l'installation WordPress :
- `wp-content/themes/info-devis/`
- `wp-content/plugins/info-devis-core/`
- `wp-content/plugins/infodevis-admin/`

## 3. Configurer `wp-config.php`
Copier `deploy/wp-config-sample.php` en `wp-config.php` à la racine, puis renseigner :
- accès base de données (utilisateur dédié + mot de passe fort) ;
- `WP_HOME` / `WP_SITEURL` = `https://info-devis.fr` ;
- **clés de sécurité** régénérées (https://api.wordpress.org/secret-key/1.1/salt/) ;
- **clés Stripe LIVE** et **SMTP Brevo** — via variables d'environnement de préférence.

> ⚠️ Les secrets du site de développement **ne doivent pas** être réutilisés :
> ils ont potentiellement fuité et doivent être **régénérés / tournés**.

## 4. Base de données
Importer un export de la base (structure + contenu) sur le serveur. Lors du changement
de domaine, faire un **search-replace** propre (données sérialisées) :
`wp search-replace 'http://info-devis.local' 'https://info-devis.fr' --all-tables`

## 5. Extensions tierces (depuis l'admin WordPress)
Installer et activer : **Yoast SEO**, **WP Mail SMTP**, **Two Factor** (double authentification,
obligatoire pour l'équipe — l'administration InfoDevis reste bloquée pour un compte sans 2FA).
Installer la traduction française de Two Factor (automatique depuis l'admin WordPress).

## 6. Contenus & médias
Copier `wp-content/uploads/` depuis le site source (images des fiches, réalisations, blog).

## 7. Finitions
- Tailwind est déjà compilé (`assets/css/tailwind.build.css`) et les images sont locales : rien à faire.
- **`.htaccess`** : déployer les trois fichiers de référence (`deploy/htaccess-racine.txt` → `/.htaccess`,
  `deploy/htaccess-uploads.txt` → `wp-content/uploads/.htaccess`, `deploy/htaccess-theme.txt` est versionné
  dans le thème). Dans la racine : adapter `AuthUserFile` vers un fichier `.htpasswd` **hors web-root**
  généré avec `htpasswd -B` (barrière amont de l'administration, voir
  `docs/securite/lot2-securisation-acces.md`).
- **Administration sur `admin.info-devis.fr`** (optionnel) : uniquement si le sous-domaine peut pointer sur le
  même répertoire (vhost/alias) + certificat TLS ; alors `ADMIN_HOST=admin.info-devis.fr` dans `.env`.
  Sinon, laisser vide : l'admin reste sous `/infodevis-admin/` derrière la barrière amont.
- Configurer le **webhook Stripe** de production : `https://info-devis.fr/wp-json/idc/v1/stripe-webhook`.
- Régler les permaliens (Réglages → Permaliens → Enregistrer).

## 8. Vérifications
Inscription, connexion, demande de devis, prise de RDV, messagerie, signature,
paiement d'abonnement Stripe (test puis live), emails, cloche de notifications.

Détails de sécurité et points à durcir : voir `docs/audit-securite-complet.md`.

---

## ✅ Checklist AVANT mise en ligne (à vérifier en production)

Ces réglages sont stockés **en base de données** (pas dans Git) : à refaire/vérifier
sur le site de production.

### Critique
- [ ] **Indexation** : Réglages → Lecture → **décocher** « Demander aux moteurs de recherche de ne pas indexer ce site » (`blog_public = 1`). Sinon le site est invisible sur Google.
- [ ] **HTTPS** actif (certificat SSL) — active la PWA + cookies sécurisés. Mettre `WP_HOME`/`WP_SITEURL` en `https://`.
- [ ] **Clés Stripe LIVE** (pas test) dans `wp-config.php` + URL du webhook Stripe à jour.
- [ ] **SMTP** (WP Mail SMTP) configuré avec les identifiants de production (envoi des emails).
- [ ] Retirer `Options +Indexes` du vhost Apache de production.

### SEO
- [ ] Titre + meta description de l'accueil renseignés (page « Accueil » → Yoast).
- [ ] Soumettre le sitemap (`/sitemap_index.xml`) dans Google Search Console.
- [ ] Vérifier les meta descriptions des pages clés (métiers, tarifs, contact).

### Sécurité / RGPD
- [ ] Sauvegardes automatiques **hors serveur** (le dossier `/backups` est verrouillé mais reste sur le serveur).
- [ ] Bandeau de **consentement cookies** (Consent Mode v2) si activation de la publicité/analytics.
- [ ] Comptes de test supprimés (marc.testeur, claire.cliente, etc.).

### Mesure / Ads (optionnel mais recommandé)
- [ ] Google Analytics 4 + suivi de conversion (devis, RDV, inscription).
- [ ] Consentement cookies **avant** tout script de tracking.

### Vérifié automatiquement (QA)
- [x] 42 pages : HTTP 200, 0 erreur PHP
- [x] Responsive 320→1280 px sans débordement (mobile + desktop)
- [x] En-têtes de sécurité, /backups et documents KYC verrouillés (403)
- [x] XML-RPC désactivé, énumération utilisateurs bloquée, session 1h
- [x] PWA (manifest, service worker, offline, icônes) servie ; sitemap + schema OK
