# InfoDevis — Synthèse complète du projet

*Document de synthèse destiné au mémoire de projet — Jonathan, La Nation du Web.*
*Environnement : WAMP (Windows 11, Apache 2.4, PHP 8.3, MySQL 8.4) — juillet 2026.*

---

## 1. Présentation du projet

**InfoDevis** est une plateforme web de mise en relation entre particuliers et artisans du bâtiment. Un particulier décrit son projet de travaux (métier, ville, budget, urgence) via un formulaire de demande de devis ; la plateforme identifie automatiquement les artisans pertinents et les met en relation. Le modèle économique repose sur des abonnements payants proposés aux artisans (visibilité, badges de confiance), facturés via Stripe.

Fonctionnalités principales :

- **Côté particuliers** : recherche par métier et localisation, annuaire d'artisans vérifiés (SIRET, avis clients), demande de devis gratuite, espace client (suivi des demandes, avis, rendez-vous).
- **Côté artisans** : inscription en ligne, fiche professionnelle publique, réception des demandes correspondant à leurs métiers et leur zone, abonnements (Gratuit / Silver / Gold), espace membre.
- **Côté éditeur** : contenus éditoriaux (blog, 18 guides pratiques par métier), SEO, modération des avis, validation des artisans, et une **administration sur mesure de type SaaS**.

## 2. Historique et démarche

Le projet s'est déroulé en deux grandes phases :

### Phase 1 — Migration de l'application historique vers WordPress (15 juillet 2026)

Le site existait sous la forme d'une **application PHP MVC développée sur mesure** (45 tables MySQL, base `infodevis`). Cette architecture rendait la maintenance et l'évolution éditoriale coûteuses. La décision a été prise de **refonder le site sur WordPress**, utilisé comme socle applicatif, tout en reproduisant fidèlement le design et le contenu de l'application d'origine.

Travaux réalisés :

- **Audit initial** complet des deux environnements (topologie, inventaire fonctionnel, données).
- **Reconstruction du front** : thème WordPress `info-devis` (enfant d'Astra) reproduisant à l'identique les vues de l'application historique (accueil, annuaire, fiches artisans, pages métiers, formulaire de devis multi-étapes, espaces membres).
- **Développement de l'extension métier `info-devis-core`** portant toute la logique applicative (voir §4).
- **Migration des données** avec scripts idempotents et rejouables : 18 catégories métiers, 6 utilisateurs (hashs bcrypt importés tels quels, mots de passe conservés), 3 artisans, demandes de devis, 18 guides, 7 articles de blog. Chaque contenu migré porte une meta `_idc_legacy_id` assurant la **traçabilité** vers la donnée d'origine ; la base historique n'a subi aucune modification (lecture seule).
- Documentation systématique : `docs/` contient ~20 documents (audit, architecture, matrice de migration, plan de redirections SEO, RGPD, sécurité, tests, maintenance…).

### Phase 2 — Refonte du back-office : « InfoDevis Admin » (15–16 juillet 2026)

L'administration WordPress classique (wp-admin) ne correspondait ni aux besoins métier (Kanban de demandes, vérification d'artisans, modération) ni aux standards ergonomiques actuels. Une **administration SaaS sur mesure** a été développée, inspirée de Notion, Stripe, Linear et Shopify Admin : WordPress reste le moteur (contenus, utilisateurs, API), mais l'expérience quotidienne se déroule dans une application dédiée.

## 3. Architecture technique

### Vue d'ensemble

```
┌───────────────────────────────────────────────────────────────┐
│ FRONT PUBLIC          Thème info-devis (enfant Astra)         │
│ info-devis.local      templates + shortcodes de l'extension   │
├───────────────────────────────────────────────────────────────┤
│ ADMIN MÉTIER          InfoDevis Admin (plugin infodevis-admin)│
│ /infodevis-admin/     SPA JavaScript ↔ API REST idc/v1/admin/*│
├───────────────────────────────────────────────────────────────┤
│ MOTEUR                WordPress + extension info-devis-core   │
│                       CPT, taxonomie, rôles, matching, Stripe,│
│                       emails, SIRET, avis, SEO                │
├───────────────────────────────────────────────────────────────┤
│ DONNÉES               MySQL 8.4 (base wordpress, préfixe wp_) │
└───────────────────────────────────────────────────────────────┘
```

### Principe directeur : séparation stricte affichage / métier / administration

| Couche | Composant | Responsabilité |
|---|---|---|
| Présentation | Thème `info-devis` | Design, templates, CSS — remplaçable sans perte fonctionnelle |
| Métier | Plugin `info-devis-core` | CPT, rôles, formulaires, matching, SIRET, avis, emails, Stripe |
| Administration | Plugin `infodevis-admin` | Interface SaaS + API REST — désactivable, restitue wp-admin |

Conventions de nommage : `idc_` / `_idc_` (extension métier), `idv_` (thème), `ida_` (administration). Cette séparation garantit qu'aucune couche ne dépend de l'implémentation interne d'une autre.

## 4. Modèle de données

Aucune table personnalisée : tout repose sur les primitives WordPress (`wp_posts`, `wp_postmeta`, `wp_users`, `wp_terms`), ce qui préserve la compatibilité avec l'écosystème (sauvegardes, export RGPD, Yoast…).

### Types de contenus personnalisés (CPT)

| CPT | Rôle | Statuts métier (meta `_idc_status`/`_idc_statut`) |
|---|---|---|
| `artisan` | Fiche professionnelle publique | vérification : pending / validated / refused |
| `demande_devis` | Demande de devis d'un particulier | pending / sent / accepted / in_progress / completed / cancelled / refused |
| `avis` | Avis client sur un artisan | pending / approved / refused / reported / hidden |
| `guide` | Guide pratique par métier (prix, conseils) | statuts WordPress natifs |
| `realisation` | Portfolio de chantiers réalisés | statuts natifs |
| `rdv` | Rendez-vous artisan/client | propose / confirme / annule / termine |
| `faq` | Questions fréquentes (ajouté en phase 2) | statuts natifs |

### Taxonomie et rôles

- **Taxonomie `metier`** (hiérarchique, 18 termes) : classe artisans, demandes, guides et articles. Term metas : icône, image, prix min/max, meta title/description SEO, ordre d'affichage, visibilité.
- **Rôles utilisateurs** : `administrator`, `gestionnaire` (équipe éditoriale — porte la capacité `idc_manage`), `artisan`, `client`.

### Métadonnées principales

Environ 40 clés `_idc_*` documentées : identité artisan (`company_name`, `siret`, `siret_verified`, `ville`, `code_postal`, `radius_km`), commercial (`plan`, `badge_level`, `verification_status`), réputation (`rating_avg`, `rating_count`, `rating_distribution`), demandes (`reference`, `urgency`, `budget_*`, `contact_*`, `consent_at`), Stripe (`stripe_customer_id`, `stripe_subscription_id`), traçabilité migration (`legacy_id`).

## 5. Fonctionnalités métier (plugin `info-devis-core`)

### Formulaire de devis et matching automatique

Le formulaire public (multi-métiers, soumission AJAX, anti-spam par honeypot + rate-limiting 2 min/IP + nonce) crée une demande référencée (`DVaammjj-XXXX`). L'algorithme `idc_match_artisans()` croise alors :

1. **le métier** — au moins une catégorie en commun ;
2. **la zone** — même département (2 premiers chiffres du code postal), un artisan sans CP restant inclus pour ne pas exclure silencieusement les profils incomplets.

Ce choix « département » (plutôt que le rayon kilométrique de l'ancienne application, dont les tables géographiques étaient vides) privilégie la simplicité, l'explicabilité et la testabilité. Les artisans correspondants sont notifiés par email à chaque nouvelle demande.

### Vérification SIRET automatique

À l'enregistrement d'une fiche artisan, le SIRET (14 chiffres) est contrôlé auprès de l'**API publique recherche-entreprises.api.gouv.fr** (sans clé). Le résultat (`_idc_siret_verified`) et la raison sociale officielle sont stockés ; un badge « SIRET vérifié » s'affiche dans l'administration et sur le site.

### Avis clients et e-réputation

Un client connecté dépose un avis (1–5 étoiles, anti-doublon par couple client/artisan). Chaque changement de statut recalcule la note de l'artisan (`moyenne`, `nombre`, `distribution` JSON) — seuls les avis **approuvés** comptent. Les données alimentent un balisage **JSON-LD `ProfessionalService` + `AggregateRating`** sur les fiches publiques (SEO riche).

### Paiements Stripe

Abonnements Silver/Gold via **Stripe Checkout** ; le retour se fait par **webhook signé** (`/wp-json/idc/v1/stripe-webhook`, vérification HMAC SHA-256, tolérance 5 min, idempotence par journal des événements). Les clés vivent exclusivement dans `wp-config.php`, jamais en base ni à l'écran. Événements gérés : paiement validé, échec de paiement, résiliation.

### Emails transactionnels

9 modèles personnalisables (nouvelle demande — admin/client/artisans, inscription artisan, avis reçu/publié, abonnement activé, échec de paiement), avec variables `{reference}`, `{metier}`, `{ville}`… Envoi via SMTP (WP Mail SMTP) et journal des 50 derniers envois (sans contenu, par minimisation).

## 6. InfoDevis Admin — le back-office SaaS (plugin `infodevis-admin`)

### Choix d'architecture

- **Point d'entrée dédié** `/infodevis-admin/` intercepté au chargement de WordPress (aucune règle de réécriture) : ni le thème ni wp-admin ne sont chargés, seulement le cœur nécessaire à l'authentification et à l'API.
- **SPA JavaScript sans framework ni build** : modules ES natifs, routeur par hash, ~5 000 lignes de JS/CSS maison. Zéro dépendance externe (icônes Lucide inlinées en SVG) : pas de chaîne de build à maintenir, chargement rapide, pérennité maximale.
- **API REST dédiée** `idc/v1/admin/*` (~25 routes) : listes génériques filtrables/paginées, CRUD unifié des entités, dashboard, recherche globale, réglages. Toutes les routes exigent la capacité `idc_manage` + nonce REST ; les écritures sont sanitisées et validées contre des listes blanches d'énumérations.
- **Design system** : tokens CSS (vert InfoDevis #207752, bleu nuit #0f1f33, gris clairs), composants réutilisables (tables, drawers, modales, toasts, badges, Kanban, calendrier, graphiques SVG), responsive (sidebar en tiroir sur mobile, tables adaptatives), accessible (navigation clavier, focus visible, ARIA, alternative clavier au drag & drop), prêt pour un futur mode sombre.

### Écrans réalisés

| Domaine | Écrans |
|---|---|
| Pilotage | Tableau de bord : salutation, 6 KPI, graphique des demandes sur 6 mois, « À traiter », activité récente, santé système, accès rapides |
| Site | « Gestion du site » en cartes ; **éditeur de page d'accueil par sections** (8 sections avec panneaux dédiés et interrupteurs de visibilité — sans Gutenberg) ; métiers en cartes **réordonnables par glisser-déposer** |
| Contenus | Articles, guides, pages, FAQ : listes modernes (recherche instantanée, filtres, dupliquer, corbeille) + éditeur 2 colonnes avec panneau SEO Yoast intégré |
| Artisans | Table filtrable (vérification, plan, badge, métier), fiche complète, file « Vérifications », actions Vérifier/Suspendre |
| Relation client | Demandes en **Kanban drag & drop** (le déplacement change le statut) + vue liste ; rendez-vous en **calendrier mensuel** + liste ; clients avec fiche détail ; modération des avis |
| Gestion | Paiements/abonnements (état Stripe), synthèse SEO (score, contenus à corriger), paramètres (société, coordonnées, intégrations, santé), emails, **sauvegarde SQL en un clic** |
| Transverse | **Recherche globale Ctrl+K** (tous contenus + utilisateurs, navigation clavier) |

### Cohabitation avec WordPress

Principe : **rien n'est supprimé**. Après connexion, l'équipe arrive sur InfoDevis Admin ; le tableau de bord wp-admin et les listes remplacées redirigent vers l'app. Mais les menus natifs restent intégralement disponibles : la sidebar comporte un groupe repliable **« Administration WordPress »** (réservé aux administrateurs) pointant vers Médias, Apparence, Extensions, Utilisateurs, Outils, Réglages, Santé du site, Mises à jour (avec badge), Yoast SEO et WP Mail SMTP. Un mode `?classic=1` et l'accès à Gutenberg (« Éditeur avancé ») complètent la réversibilité : désactiver le plugin restitue l'administration classique à l'identique.

### Page d'accueil administrable

Les sections de l'accueil, initialement codées en dur dans le thème, lisent désormais des options (`idv_home_*`) dont **les valeurs par défaut sont l'exact contenu d'origine** : le rendu public est resté strictement identique au pixel près tant que rien n'est modifié, et le thème reste autonome si le plugin est désactivé (fallback intégré).

## 7. Sécurité et RGPD

- **Contrôle d'accès** : capacité dédiée `idc_manage`, vérifiée sur le point d'entrée et sur chaque route REST ; WordPress applique ses propres capacités sur les écrans natifs.
- **Écritures protégées** : nonces (REST + formulaires), sanitisation systématique, énumérations en liste blanche, requêtes SQL préparées.
- **Secrets** : clés Stripe et SMTP en constantes `wp-config.php`, jamais en base, jamais affichées.
- **Anti-abus front** : honeypot, rate-limiting par IP, vérification de signature des webhooks.
- **RGPD** : consentements explicites horodatés (`_idc_consent_at`), minimisation (journal d'emails sans contenu), pages privées en noindex, export/effacement via les outils natifs WordPress, politique de confidentialité publiée. Cookies techniques uniquement (pas de bannière requise en l'état).

## 8. Qualité, tests et exploitation

- **Sauvegardes** : point de restauration complet avant chaque phase (dump SQL + archive des fichiers + procédure `RESTAURATION.md`) ; sauvegarde SQL intégrée à l'administration.
- **Tests** : lint PHP/JS systématique ; **script de tests d'intégration** exerçant l'ensemble des routes REST (réponses, contrôle d'accès 401 sans session, cycles créer/dupliquer/corbeille) ; vérifications navigateur écran par écran (dashboard, éditeurs, Kanban, calendrier, recherche, redirections) ; vérification de non-régression du front public.
- **Migration rejouable** : scripts idempotents, traçabilité `_idc_legacy_id`, base d'origine intacte.
- **Documentation** : ~25 documents dans `docs/` couvrant audit, architecture, migration, matching, SEO, RGPD, sécurité, emails, Stripe, tests, maintenance et la refonte de l'administration (`docs/admin-redesign/`).

## 9. Difficultés rencontrées et solutions

| Difficulté | Solution retenue |
|---|---|
| Conserver les comptes de l'ancienne application | Import des hashs bcrypt `$2y$` tels quels (supportés nativement par WordPress récent), vérifié par connexion réelle |
| Matching géographique : données historiques vides | Algorithme par département, simple et explicable, avec inclusion des profils incomplets ; rayon kilométrique planifié en V2 (géocodage API adresse.data.gouv.fr) |
| Offrir une admin moderne sans casser WordPress | Plugin additionnel + API dédiée : rien de supprimé, réversible par simple désactivation |
| Rendre l'accueil administrable sans régression visuelle | Options avec défauts = contenu d'origine, fallback autonome dans le thème |
| Rester léger sans chaîne de build | SPA en JavaScript natif (modules ES), composants maison, icônes SVG inlinées |
| Incident : changement d'URL du site (`info-devis.fr`) verrouillant l'accès | Restauration des options `siteurl`/`home` directement en base ; procédure de migration de domaine documentée pour plus tard |

## 10. Bilan chiffré

| Indicateur | Valeur |
|---|---|
| Contenus en production (local) | 18 métiers, 18 guides, ~8 articles, 24+ pages, 4 artisans, demandes/avis/RDV de test |
| Types de contenus personnalisés | 7 CPT + 1 taxonomie + 4 rôles |
| API d'administration | ~25 routes REST sécurisées |
| Écrans de la nouvelle administration | ~20 vues (12 modules JS) |
| Modèles d'emails transactionnels | 9 |
| Intégrations externes | Stripe (Checkout + webhooks), API SIRET recherche-entreprises.api.gouv.fr, SMTP, Yoast SEO |
| Documentation projet | ~25 documents Markdown |

## 11. Perspectives

- **Matching V2** : rayon kilométrique réel (géocodage gratuit data.gouv + distance haversine).
- **Mode sombre** de l'administration (tokens CSS déjà en place).
- **Redirections SEO** gérées en base avec import du plan de redirections existant.
- **Statistiques enrichies** (audience, taux de conversion des demandes) et notifications temps réel.
- **Messagerie interne** client ↔ artisan ; export CSV ; factures PDF ; journal d'audit.
- **Mise en production** : migration de domaine vers info-devis.fr (VirtualHost, HTTPS, rechercher-remplacer des URLs), passage de Stripe en mode LIVE, SMTP de production.

---

*En résumé : le projet a transformé une application PHP sur mesure difficile à maintenir en une plateforme WordPress robuste et documentée, dotée d'une couche métier découplée (matching, SIRET, Stripe, avis, emails) et d'une administration SaaS moderne développée sans aucune dépendance externe — tout en garantissant à chaque étape la réversibilité, la traçabilité des données et la non-régression du site public.*
