# État Git réel — 03/11/2026 (après clôture du LOT1)

Dépôt : `C:\wamp64\www\info-devis.local` · distant `origin` = `github.com/jonathan-lanationduweb/info-devis.fr`.

## Branches

| Branche | Local | Distant (`origin/`) | Commits | Contenu | Traces d'outil d'assistance |
|---|---|---|---|---|---|
| `audit/lot1` | `a606b45` | `a606b45` (poussée, à jour) | 34 | site WordPress complet + lots 31/08 + 03/11 + docs d'audit | **0** (messages, auteurs, fichiers) |
| `wordpress` | `c738d7f` (historique **réécrit localement**) | `4c7de28` (**ancien historique**, 23 messages contenant `Co-Authored-By: Claude Opus 4.8`) | 33 / 33 | même contenu de fichiers (`git diff origin/wordpress wordpress` = vide) | local : 0 · distant : 23 |
| `main` | — (pas de branche locale) | `85508da` | 3 | ancienne application PHP (avril 2026) | 0 |
| `secondaire` | — | `f8ba1d4` | 5 | ancienne application PHP, dernier état (= HEAD du dépôt `C:\wamp64\www\info-devis`) | 0 |
| `troisieme`, `quatrieme` | — | `85508da` | 3 | doublons de `main` | 0 |
| `backup/wordpress-historique-initial-2026-11-03` + tag `sauvegarde-historique-initial-2026-11-03` | `4c7de28` | **non poussés** (volontairement : ils contiennent les anciens messages) | 33 | sauvegarde locale de l'historique initial | 23 |

`refs/original/refs/heads/{wordpress,audit/lot1}` (sauvegardes automatiques de `filter-branch`) sont conservés.

## Ce que la réécriture a fait — et n'a pas fait
- Opération : `git filter-branch --msg-filter` supprimant uniquement les lignes `Co-Authored-By: Claude …` des messages de commit de `wordpress` et `audit/lot1`.
- **Vérifié par comparaison ligne à ligne** entre `refs/original/refs/heads/wordpress` et `wordpress` : auteur, email d'auteur, date d'auteur, committer, email de committer, date de commit et sujet **identiques** sur les 33 commits. Les hashs changent (conséquence mécanique), les contributions réelles ne sont ni ajoutées ni retirées ni réattribuées.
- Contenu des fichiers : identique commit par commit (diff d'arbre vide).

## Sauvegardes de l'historique
- Bundle complet (toutes références, y compris `refs/original`) : `C:\wamp64\backups-infodevis\lot1-audit-2026-11-03-152748\git-historique-complet-2026-11-03.bundle` (19,2 Mo, `git bundle verify` OK). Restauration : `git clone <bundle> <dossier>`.
- Branche et tag locaux de sauvegarde (voir tableau).
- Arbre de travail : 0 fichier non committé après le commit `a606b45` ; les correctifs urgents du 03/11 (sécurité) font l'objet d'un commit séparé sur `audit/lot1`.

## Commits présents uniquement sur le distant
- `origin/wordpress` : 32 commits (anciens hashs) absents en local sous cette forme, mais **tout leur contenu** existe dans `wordpress` réécrit et dans les sauvegardes ci-dessus. Aucun commit distant n'a été perdu.
- `origin/secondaire` : 2 commits de l'ancienne appli absents de `origin/main` (présents dans le dépôt local de l'ancienne appli).

## Décisions en attente (aucune action sans accord)
1. Remplacer `origin/wordpress` par l'historique réécrit (`git push --force origin wordpress`) — seule façon de retirer les 23 mentions de GitHub ; ou supprimer `wordpress` sur GitHub et adopter `audit/lot1` comme branche principale.
2. Supprimer les branches distantes redondantes `troisieme`, `quatrieme` (doublons de `main`) et décider du sort de `secondaire`/`main` (ancienne appli : conserver comme archive historique ou déplacer dans un dépôt dédié).
3. Après le push forcé : supprimer les références locales de sauvegarde (`refs/original`, branche/tag `backup…`) ou les garder hors ligne (bundle).
