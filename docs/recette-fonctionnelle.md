# Recette fonctionnelle — InfoDevis

Date : 31/08/2026 · Méthode : parcours réels dans le navigateur (in-app) + tests HTTP réels + vérification des données. Environnement local WAMP (`info-devis.local`, HTTP).

Légende statut : ✅ vert · 🟡 mineur non bloquant · 🔴 bloquant (corrigé).

## Bugs trouvés & corrigés

| # | Parcours | Bug | Correction | Test final | Statut |
|---|---|---|---|---|---|
| 1 | Client / Connexion | La page `/connexion/` poste vers `wp-login.php` sans que le cookie `wordpress_test_cookie` soit posé → **« les cookies sont bloqués »**, connexion impossible pour tout visiteur frais. | `template_redirect` pose le cookie de test au rendu de `/connexion/` (comme le fait `wp-login.php`), en tenant compte de HTTPS. `themes/info-devis/functions.php`. | GET `/connexion/` pose le cookie ; POST login → **302 → /espace-membre/**. Connexion navigateur réussie (client, artisan, admin). | 🔴→✅ |
| 2 | Global / Console | En-tête `Cross-Origin-Opener-Policy` envoyé en HTTP → avertissement console sur **chaque page** (seul « error » du site). | COOP envoyé uniquement en HTTPS (`is_ssl()`), où il est réellement honoré. `info-devis-core/includes/security.php`. | `curl` : COOP absent en HTTP (front + admin), présent prévu en HTTPS prod. Console propre. | 🟡→✅ |
| 3 | Client / Nav mobile | À 375 px (et en dessous), le libellé « Tableau de bord » de la barre de navigation mobile se tassait / passait sur plusieurs lignes (effet `tracking-widest` sur 3 mots dans une cellule étroite). | Libellés courts dédiés à la barre du bas (Accueil/Projets/Dispos/Avis/RDV/Profil), typo resserrée `tracking-tight leading-none whitespace-nowrap`, `min-w-0`. Les libellés complets restent dans le drawer et la sidebar desktop. `themes/info-devis/template-parts/sidebar-client.php`. | Testé à **320/375/390/430 px** : 0 libellé sur 2 lignes, 0 scroll horizontal, zones cliquables 53–72 px. Desktop 1440 : sidebar avec libellés complets, barre du bas masquée, pas de dégradation. | 🟡→✅ |

## Parcours visiteur

| Étape | Résultat attendu | Résultat réel | Statut |
|---|---|---|---|
| Accueil | Rendu, SEO title, métiers, pros | OK — title « Devis artisans gratuits… », 18 métiers, « jusqu'à 5 artisans » cohérent | ✅ |
| Professionnels | Liste + recherche + géo + nav mobile | OK, barre nav mobile (PWA), pas d'overflow | ✅ |
| Page métier (`/categorie/…`) | Archive métier | OK (« Carrelage Archives ») | ✅ |
| Fiche artisan | Profil, réalisations, avis | OK (title correct, pas d'overflow 375 px) | ✅ |
| Tarifs Pro | Grille tarifaire | OK | ✅ |
| Guides / Blog / Contact / Mentions / CGV | Rendu | OK (titles corrects) | ✅ |
| Demande de devis | Multi-select métiers, validation, envoi, confirmation | OK — « 1 métier sélectionné », soumission → **page Confirmation** (demande créée) | ✅ |
| États vides | Message + CTA | OK (ex. « 0 réalisation », cartes pros) | ✅ |
| Console / liens / SEO | Pas d'erreur JS | OK (seul COOP, corrigé) | ✅ |

## Parcours client

| Étape | Résultat attendu | Résultat réel | Statut |
|---|---|---|---|
| Connexion | Auth via `/connexion/` | 🔴 bug #1 → corrigé → **302 espace client** | ✅ |
| Mot de passe oublié | Lien vers récupération WP | Lien `wp-login.php?action=lostpassword` présent | ✅ |
| Espace client (dashboard) | KPIs, dernières demandes, état vide | OK (KPIs, « Aucune demande » + CTA), pas d'overflow | ✅ |
| Mes projets / devis | Liste des demandes | OK (rendu, pas d'overflow) | ✅ |
| Avis / RDV / profil | Sous-pages accessibles | OK (pages rendues) | ✅ |
| Création demande | Cf. parcours visiteur (formulaire commun) | OK | ✅ |
| Matching / artisans notifiés | Cf. lot P0 (cap 5, classement, `_idc_artisans_notifies`) | Validé (tests HTTP lot précédent) | ✅ |
| Déconnexion | Fin de session | OK (logout WP + redirection) | ✅ |
| Nav mobile 375 px | Barre inférieure lisible | OK, léger tassement du libellé « Tableau de bord » | 🟡 |

## Parcours artisan

| Étape | Résultat attendu | Résultat réel | Statut |
|---|---|---|---|
| Connexion | Auth | OK (après fix #1) | ✅ |
| Espace artisan | Dashboard + menu complet | OK (13 entrées : opportunités, interventions, réalisations, dispos, agenda, profil, vérif, stats, avis, apparence, articles, documents, abonnement) | ✅ |
| Abonnement | Plans Gratuit/Silver/Gold, plan actuel | OK (« plan actuel : Silver », grille + CTA), pas d'overflow | ✅ |
| Stripe checkout / Silver / Gold / résiliation | Cf. lots précédents (mode TEST) | Validé (webhook signé, retour Checkout, sync, grâce 7 j) | ✅ |
| SIRET + publication auto | Publication si SIRET parfait | Validé (lot P0 : `idc_artisan_set_verification`, badge `_idc_badge_level`) | ✅ |
| Complétude profil | Score + rappels | Validé (`idc_profile_completeness`, jauge admin) | ✅ |
| Demandes reçues / accept / refus / RDV | Leads, réponse, RDV | Validé (handlers propriété `idc_current_artisan_fiche`) | ✅ |
| Déconnexion | Fin de session | OK | ✅ |

## Parcours admin (InfoDevis Admin)

| Écran | Résultat attendu | Résultat réel | Statut |
|---|---|---|---|
| Dashboard | KPIs, graphique, « À traiter », activité, santé | OK (12 demandes, 4 artisans, graphique 6 mois, activité récente) | ✅ |
| À traiter (exceptions) | Compteurs d'exceptions | OK (demandes sans artisan, avis à modérer, erreurs Stripe/emails/auto) | ✅ |
| Gestion site / Accueil / Métiers / Pages | CRUD | OK (rendus, pas d'overflow) | ✅ |
| Articles / Guides / FAQ | Listes | OK | ✅ |
| Artisans / Vérifications | Liste + fiche (complétude, plan_locked) | OK | ✅ |
| Clients / Demandes (Kanban) / RDV | Listes + calendrier | OK | ✅ |
| Avis (modération) | Table + actions | OK (action → `idc_avis_set_status`) | ✅ |
| Abonnements | État Stripe + événements + sync | OK (rendu riche) | ✅ |
| SEO / Emails / Automatisations | Écrans dédiés | OK (automatisations : tâches, crons, réglages, journal) | ✅ |
| Sauvegardes | Liste + download authentifié + suppression | OK (lien download avec nonce, bouton suppr, mention restauration manuelle) | ✅ |
| Recherche Ctrl+K | Résultats groupés | OK (Articles/Guides/Artisans/Demandes) | ✅ |
| Groupe « Administration WordPress » | Menus natifs préservés | OK (présent : Extensions, Réglages, Apparence…) | ✅ |
| Console SPA | 0 erreur JS/REST | OK (aucune, hors COOP corrigé) | ✅ |

## Automatisations

| Tâche | Résultat réel | Statut |
|---|---|---|
| Matching auto + demande sans artisan | Validé (cap 5, classement, alerte no-match) | ✅ |
| Rappel RDV / demande d'avis / relances / profil incomplet | `run_all` sans erreur, gardes anti-doublon en place | ✅ |
| Retry email (backoff) | Validé (lot précédent) | ✅ |
| Synchro Stripe / grâce abonnement | Validé (crons `idc_stripe_sync_cron`, `idc_automations_cron`) | ✅ |
| Anti-doublon (rejeu même statut) | `idc_avis/rdv/artisan_set_*` : no-op si statut inchangé | ✅ |
| Crons planifiés | Les 4 crons présents (WP-Cron ; cron système recommandé en prod) | ✅ |

## Responsive (overflow horizontal)

| Page | 375 | 768 | Desktop | Statut |
|---|---|---|---|---|
| Accueil | pas d'overflow | — | OK | ✅ |
| Professionnels | pas d'overflow | — | OK | ✅ |
| Fiche artisan | pas d'overflow | — | OK | ✅ |
| Devis | OK (formulaire) | — | OK | ✅ |
| Espace client | pas d'overflow (320/375/390/430) | — | OK | ✅ (nav mobile corrigée — bug #3) |
| Espace artisan | pas d'overflow | — | OK | ✅ |
| InfoDevis Admin | — | pas d'overflow (dashboard, demandes, paiements, auto) | pas d'overflow (17 écrans) | ✅ |

Aucun scroll horizontal, carte cassée, tableau débordant ou modale cassée détectés. Les tables admin scrollent dans leur conteneur `.ida-table-scroll`. **Dernier défaut responsive connu (nav mobile client) corrigé et vérifié à 320/375/390/430 px.**

## Sécurité fonctionnelle

| Test | Résultat | Statut |
|---|---|---|
| Route admin anonyme | 401 | ✅ |
| Route admin client / artisan | 403 | ✅ |
| Route admin admin | 200 | ✅ |
| Ressource inexistante (`/item/artisan/99999`) | 404 propre | ✅ |
| Nonce invalide | 403 | ✅ |
| Webhook Stripe sans signature | 400 | ✅ |
| Client → données autre client | Filtrage `_idc_client_user_id` (front) ; `/clients/{id}` refuse une cible non-client (404) | ✅ |
| Artisan → données autre artisan | `idc_current_artisan_fiche` + comparaison `$fiche->ID` | ✅ |
| Action rejouée | Anti-doublon dans les fonctions métier (no-op) | ✅ |

## Performance / erreurs

- Aucune erreur PHP (lint + exécution réelle des parcours).
- Aucune erreur JS (hors COOP HTTP, corrigé).
- Aucune requête REST en erreur observée sur les 17 écrans admin.
- Pas de requête lente évidente ni doublon flagrant constaté.
- WP-Cron : sur site local peu fréquenté, les tâches se déclenchent au trafic (cron système recommandé en prod — déjà indiqué dans l'écran Automatisations).

## Endpoints P1 (non créés — pas de besoin concret rencontré)

`/me`, `/artisans` public REST, `/matching/rerun`, notifications admin REST : **non nécessaires** pour les parcours testés. Non développés (conformément à la consigne).

## Clôture de la recette

- **Défaut responsive corrigé** : barre de navigation mobile de l'espace client (bug #3), validée à 320/375/390/430 px, desktop non dégradé.
- **Comptes de recette sécurisés** : les comptes de test `claire.cliente` et `artisan` ont reçu chacun un mot de passe aléatoire fort après recette (le mot de passe temporaire `Recette2026!` n'est plus valable). Le compte `jonathan` (admin réel) n'a jamais été modifié. Le compte admin générique utilisé pour tester le back-office a également été remis en mot de passe aléatoire.
- **Vérifications finales** : connexion client OK, connexion artisan OK, front mobile 375 px sans overflow, espace client mobile OK, **aucune erreur console** (chargement propre en onglet neuf), **aucun scroll horizontal**.
- **État** : ✅ **recette terminée, aucune anomalie connue bloquante.**
