# RGPD — Sort des avis, réalisations et médias à l'effacement

Date : 31/08/2026. Décrit le comportement **actuel** (implémenté) et les **décisions** restant à prendre.

## Comportement actuel (implémenté dans `privacy.php`)

### CLIENT supprimé / effacé
| Donnée | Comportement | Résultat |
|---|---|---|
| Demandes de devis | Anonymisées : nom « (anonymisé) », email/tél vidés, `client_user_id` détaché, description remplacée ; référence/ville/métier/statut conservés | Historique statistique sans identité |
| RDV | Adresse vidée, `client_user_id` détaché ; date/statut conservés | Plus d'identité ni d'adresse |
| Avis déposés | `client_user_id` détaché, titre → « Avis (client anonymisé) » ; **note + commentaire conservés** | Avis reste affiché, sans identité |
| Notifications | Supprimées | — |

→ **Aucun avis n'affiche plus une identité supprimée.** ✅ Objectif atteint pour le client.

### ARTISAN supprimé / fermé
| Donnée | Comportement | Résultat |
|---|---|---|
| Fiche | Passée en brouillon (dépubliée) + téléphone vidé | Fiche plus visible |
| Réalisations | **Dépubliées (brouillon) avec la fiche** *(ajouté ce lot)* | Plus de réalisation publiée orpheline |
| Avis reçus | **Conservés** (référencent la fiche, désormais en brouillon) | Non affichés tant que la fiche est en brouillon |
| Réponses de l'artisan aux avis (`_idc_artisan_reply`) | **Inchangées** (non anonymisées) | Voir décision ci-dessous |
| Médias (cover, photos de réalisations) | **Conservés dans `uploads/`** (URLs encore accessibles en direct) | Voir décision ci-dessous |
| SIRET / raison sociale | Conservés (facturation) | À valider juridiquement |

## Décisions à prendre (non tranchées automatiquement)

Ces points ne sont pas « évidents + réversibles », ils nécessitent ta décision (métier/juridique) :

1. **Fiche & réalisations : brouillon (réversible) OU suppression définitive ?**
   Actuel = brouillon. Une suppression définitive libère l'espace mais est irréversible et peut heurter une obligation de preuve.

2. **Avis reçus par un artisan supprimé : conserver, anonymiser côté artisan, ou supprimer ?**
   Actuel = conservés (masqués car fiche en brouillon). Ce sont des contenus rédigés par des **clients** (tiers) au sujet de l'artisan. Les supprimer efface l'expression de tiers ; les conserver garde une trace d'un professionnel parti.

3. **Réponses de l'artisan aux avis** (`_idc_artisan_reply`) : anonymiser/vider à l'effacement ?
   Actuel = conservées. Faible PII (texte de réponse pro).

4. **Médias publics (cover 1,8 Mo, photos de réalisations)** : supprimer physiquement les fichiers d'`uploads/` à l'effacement de l'artisan ?
   Actuel = conservés (les fichiers restent accessibles par URL directe même fiche dépubliée). Suppression = irréversible ; à décider selon la politique de conservation.

5. **Durée avant purge définitive** des fiches/réalisations passées en brouillon (ex. 30 j après effacement) — cf. `rgpd-data-retention.md`.

## Recommandation
Le comportement actuel (anonymisation client + dépublication réversible artisan) est **sûr et cohérent** pour une mise en production. Les décisions 1-4 (suppression physique définitive, sort des médias et des avis de tiers) doivent être validées par toi/un conseil avant d'automatiser une purge destructive — elles ne sont volontairement **pas** implémentées pour rester réversibles.
