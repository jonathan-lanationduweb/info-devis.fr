# Index des captures — InfoDevis (mémoire)

Dossier : `docs/memoire/captures/` (hors Git tant que les captures ne sont pas triées ; LOT13 les organisera par étape). Nommage : `AAAA-MM-JJ-<lot>-<écran>-<avant|apres>.png`. Les captures de juillet 2026 (état initial, comparaisons original/WordPress, responsive) restent dans `docs/captures/`.

Règle : aucune capture ne doit montrer un mot de passe, une clé, un jeton ou une donnée personnelle réelle. Les comptes visibles dans les captures du LOT2 (`QA Gestion`, `qa.admin`) sont des comptes de test supprimés après le lot.

## LOT2 — Sécurisation des accès (03/11/2026)

| Capture | Ce qu'elle montre | Avant (référence) |
|---|---|---|
| `2026-11-03-lot2-admin-connexion-apres.png` | Nouvelle page « Connexion de l'équipe » sur `/infodevis-admin/` (identité InfoDevis, états, liens) | `docs/captures/wordpress/connexion.png` (juillet) : l'équipe passait par la page `/connexion/` des membres |
| `2026-11-03-lot2-admin-connexion-mobile-apres.png` | Même page à 375 px | — |
| `2026-11-03-lot2-admin-connexion-bloquee.png` | État « Trop de tentatives » après 5 échecs | aucun blocage auparavant |
| `2026-11-03-lot2-admin-2fa-etape.png` | Étape de double authentification (Two Factor, français, habillage InfoDevis) | inexistante auparavant |
| `2026-11-03-lot2-admin-gestionnaire-dashboard.png` | Tableau de bord vu par un **gestionnaire** : navigation sans « Réglages » ni groupe WordPress | la navigation était identique pour tous les `idc_manage` |
| `2026-11-03-lot2-admin-menu-utilisateur.png` | Menu utilisateur : profil, état 2FA, « Fermer mes autres sessions », déconnexion | profil / déconnexion seulement |
| `2026-11-03-lot2-admin-gestionnaire-reglages-refuses.png` | Accès direct `#/parametres` par un gestionnaire : refus (API 403) | accessible à tous les `idc_manage` |
| `2026-11-03-lot2-admin-administrateur-dashboard.png` | Tableau de bord vu par un **administrateur** : « Réglages » + groupe « Administration WordPress » | — |
| `2026-11-03-lot2-profil-two-factor-options.png` | Section « Two-Factor Options » du profil WordPress (activation TOTP / codes de secours) | — |

## LOT4 — Fiabilisation des services externes (04/11/2026)

Compte visible : `Capture LOT4` (administrateur de test, supprimé après la capture). Aucun secret à l'écran (états, dates et messages seulement).

| Capture | Ce qu'elle montre | Avant (référence) |
|---|---|---|
| `2026-11-04-lot4-dashboard-etat-systeme-apres.png` | Tableau de bord administrateur : « État du système » avec un badge par service (Stripe, webhook, SIRET, SMTP, automatisations, base, pages, permaliens) et le bouton « Vérifier les services maintenant » | `2026-11-03-lot2-admin-administrateur-dashboard.png` : liste de 4 lignes OK/KO sans état réel ni détail |
| `2026-11-04-lot4-dashboard-etat-systeme-details-apres.png` | Chaque service déplié : dernière réponse OK, dernière erreur datée, aide de dépannage | — |
| `2026-11-04-lot4-dashboard-verification-services-apres.png` | Après le contrôle actif : l'API SIRET réelle a répondu HTTP 503 à cet instant → « À surveiller » avec le message, 0 fiche en attente, aucune validation automatique ; Stripe et SMTP OK | — |

## LOT5 — Fiabilisation des données (04/11/2026)

Compte visible : `Capture LOT5` (administrateur de test, supprimé après la capture). Aucune donnée personnelle ni secret à l'écran.

| Capture | Ce qu'elle montre | Avant (référence) |
|---|---|---|
| `2026-11-04-lot5-dashboard-coherence-donnees-apres.png` | Tableau de bord : nouvelle ligne « Cohérence des données » dans « État du système » (aucune anomalie réparable restante ; signalement de la fiche #8 à traiter à la main) | `2026-11-04-lot4-dashboard-etat-systeme-apres.png` : pas de contrôle de cohérence |
