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
