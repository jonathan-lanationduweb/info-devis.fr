# Éditeur « Site » — état & feuille de route

Objectif : administrer tout le contenu courant d'InfoDevis depuis InfoDevis Admin, sans code, chaque donnée restant dans sa source logique (taxonomie / CPT / meta / option).

## Livré (ce lot)
| Écran | Statut | Stockage |
|---|---|---|
| **Métiers** (visibilité par zone + apparence accueil + suppression sécurisée) | ✅ | term meta `_idc_*` |
| **Carousel métiers** (composition des métiers réels + réglages + aperçu) | ✅ | option `idc_home_carousel` (slugs) |
| **Aperçu partagé** Desktop/Tablette/Mobile (vrai frontend) | ✅ | endpoint `?idc_admin_preview=` |
| Visibilité câblée au frontend (accueil / devis / annuaire / carousel) | ✅ | — |

## Déjà présent avant ce lot (réutilisé)
Éditeur **Accueil** (`#/site/accueil`, options `idv_home_{section}` : hero, réassurance, expertises, étapes, professionnels, réalisations, citation, CTA), **Gestion du site** (`#/site`), listes Articles/Guides/FAQ/Pages/Artisans/Avis/Réalisations/Clients/Demandes/RDV, **SEO** (`#/seo`, Yoast), **Emails**, **Automatisations**, **Abonnements**, **Sauvegardes**, **Ctrl+K**, groupe « Administration WordPress ».

## Feuille de route (non livré ce lot — même patrons)
À construire en réutilisant : helpers `ui.js` (field/input/switchInput/imagePicker/openDrawer), options `idv_home_*` ou options dédiées, endpoint d'aperçu par section, et les fonctions REST existantes.
1. **Vue d'ensemble du site** (cartes état/dernière modif/Modifier/Voir).
2. Éditeurs **Professionnels**, **Fiche artisan** (blocs on/off + ordre), **Guides**, **Blog**, **Contact**, **Header**, **Footer** (réglages globaux + aperçu).
3. **Tarifs Pro** éditorial (contenu public séparé de la config Stripe — Price ID jamais éditable en champ libre).
4. **Formulaires** (Demande de devis, inscriptions) : étapes/champs configurables + drag&drop + aperçu ; champs de matching **protégés** ; métiers du devis pilotés par la visibilité `devis` (déjà en place).
5. **Pages obligatoires** (existe/slug attendu vs réel/créer).
6. **API** (liste des routes idc/v1 + niveau d'accès), **État système** enrichi (disque, webhooks, dernier run cron).
7. Restauration par section/carte, historique léger (revisions WP).

## Règle d'or (respectée)
Ajouter/modifier un métier est une opération d'administration normale (aucun code). Le carousel = composition des vrais métiers, jamais une copie.
