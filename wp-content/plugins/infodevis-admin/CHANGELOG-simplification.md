# InfoDevis Admin — Lot « Simplification de l'expérience d'administration »

Version : **1.3.0** — Objectif : réduire la charge cognitive et masquer la complexité
technique, **sans supprimer aucune fonctionnalité ni aucun accès**.

## Navigation — avant / après

- **Avant** : ~22 entrées principales à plat (dont « Carousel métiers »).
- **Après** : 1 entrée + 5 sections regroupant 13 entrées :
  - **Tableau de bord**
  - **Mon site** : Accueil · Métiers · Pages & contenus · Apparence du site
  - **Activité** : Demandes · Artisans · Clients · Rendez-vous · Avis
  - **Communication** : Emails · Automatisations
  - **Abonnements** : Abonnements
  - **Réglages** : Réglages
- Groupe **« Administration WordPress »** conservé (repliable, bas de barre, réservé aux
  administrateurs via `wpAdminMenu` — masqué pour les gestionnaires par capability, aucun
  accès supprimé).

## Entrées retirées de la navigation (fonctions déplacées, jamais supprimées)

| Retiré du menu | Désormais accessible via |
| --- | --- |
| Carousel métiers | Mon site → Accueil (carte « Métiers mis en avant ») + Apparence du site. Route `#/site/carousel` conservée. |
| Pages / Articles / Guides / FAQ / Réalisations (5 entrées) | Mon site → **Pages & contenus** (onglets ; chaque onglet garde sa vraie source WordPress, aucune fusion de données). Routes d'origine conservées. |
| Divers réglages visuels épars | Mon site → **Apparence du site** (hub de destinations réelles uniquement, aucun faux bouton). |

## Deux niveaux « simple / avancé »

- **Automatisations** : état lisible (OK / En veille / Erreur) + « Réglages courants » à
  libellés humains (« Artisans notifiés par demande », « Rappel avant un rendez-vous »…).
  Le technique (WP-Cron, hooks, journal complet, exécution manuelle, IDs) est replié sous
  « Afficher les réglages avancés ».
- **Emails** : état de délivrabilité + modèles + test en simple ; SMTP, journaux, erreurs
  et diagnostics repliés en avancé.

## Tableau de bord = point d'entrée

Salutation + stats cliquables + « À traiter » (demandes sans artisan, artisans à vérifier,
avis en modération/signalés, emails en échec, erreurs Stripe, automatisations en erreur) +
« État du système » + « Accès rapides » (créer artisan / article / guide / FAQ / demande,
abonnements, SEO).

## Menu « + Nouveau »

Nouvelle demande · Nouvel artisan · Nouveau métier · Nouvel article · Nouveau guide.

## Correctifs techniques de ce lot

- **Responsive** : aucun scroll horizontal à 375 / 768 / 1024 / 1440 / 1920 px sur les
  15 écrans (vérifié en viewport réel).
  - `.ida-stats` : pistes `minmax(0, 1fr)` + `.ida-stat__value { overflow-wrap: anywhere }`
    en mobile ; l'écran Paiements utilise la classe `.ida-stats--4` (4 → 3 → 2 colonnes)
    au lieu d'un `grid-template-columns` inline non responsive.
  - `.ida-metier-row` : les actions (SEO, visibilité, Modifier, aperçu) se replient sur une
    seconde ligne alignée à droite en mobile.
- **Console propre** : garde de supersession ajoutée dans `viewMetiers` (content.js) et
  `viewPayments` (payments.js) — une vue asynchrone n'écrit plus dans un `#view` déjà
  remplacé par une navigation suivante.
- **Cache des modules ES** : `assets/.htaccess` force `Cache-Control: no-cache` sur les
  `.js`/`.css` (les imports statiques ne portent pas de `?v=`).

## Contraintes respectées

Aucun nouveau plugin · aucune donnée dupliquée · taxonomie `metier` = source unique ·
carousel = composition de métiers réels (jamais une copie) · aucun secret affiché ·
capabilities WordPress jamais contournées · compte `jonathan` non modifié.
