# Pré-production — Données de test

Date : 31/08/2026. **Aucune donnée n'a été supprimée** (règle LOT 9 : validation humaine requise). Ce document inventorie et recommande ; la décision finale t'appartient.

## Utilisateurs (9)

| ID | Login | Email | Rôle | Classe recommandée |
|---|---|---|---|---|
| 1 | jonathan | jonathan@lanationduweb.fr | administrator | **GARDER** (propriétaire réel) |
| 2 | admin | admin@info-devis.fr | administrator | À DÉCIDER (2ᵉ admin générique — garder si utile, sinon supprimer). Mot de passe remis aléatoire pendant l'audit. |
| 6 | artisan | artisan@info-devis.fr | artisan | À DÉCIDER (compte de démonstration, fiche « Germain Roux S.A. »). Mot de passe remis aléatoire. |
| 7 | marc.testeur | marc.testeur@example.com | artisan | **SUPPRIMER avant prod** (fiche « Plomberie Test SARL ») |
| 8 | claire.cliente | claire.cliente@example.com | client | **SUPPRIMER avant prod** (mot de passe remis aléatoire) |
| 10 | paul.nouveau | paul.nouveau@example.com | client | **SUPPRIMER avant prod** |
| 3 | corlios | corlios@gmail.fr | client | À DÉCIDER (compte de test) |
| 4 | vermont | vermont@gmail.fr | artisan | À DÉCIDER (compte de démonstration) |
| 5 | varcos | varcos@info-devis.fr | client | À DÉCIDER (compte de test) |

## Contenus (CPT)

| Type | Publiés | Détail | Classe recommandée |
|---|---|---|---|
| artisan | 4 | Plomberie Test SARL (test), Jourdan et Fils, Germain Roux S.A., 1 autre | À ARBITRER : sont-ce de vraies fiches de lancement ou du contenu de démonstration ? Supprimer « Plomberie Test SARL ». |
| demande_devis | 12 (+1 draft) | **9/10 avec email @example.com** (client.test, *.demo, client-testauto, claire.recette…) | **SUPPRIMER** (données de test/recette). Éventuellement en garder 1-2 anonymisées comme historique. |
| avis | 2 | avis de test (couplés aux artisans démo) | SUPPRIMER si les artisans liés sont supprimés. |
| rdv | 4 (+1 draft) | RDV de test | SUPPRIMER avant prod. |
| realisation | 1 | 1 réalisation démo | À ARBITRER. |
| guide | 18 | Contenu éditorial | **GARDER** (contenu réel probable — à confirmer). |
| post (articles) | 7 | Articles blog | **GARDER** (à confirmer). |
| page | 45 | Pages du site | **GARDER** (structure du site). |

## Journaux / options techniques (repartir propre en prod)
- `idv_email_logs` : 29 lignes (contiennent des emails de test + **corps complets d'emails en échec** = PII). → **Vider avant prod** (ou laisser la purge de rétention agir).
- `idc_notifications` : 12 lignes de test → vider.
- `idc_stripe_event_log` / `idc_automation_log` / `idc_stripe_events` : événements de test TEST-mode → vider avant prod (aucun secret dedans).
- Options `_idc_stripe_*` sur les users de test → partiront avec la suppression des comptes.

## Procédure recommandée (APRÈS ta validation)
1. Valider la liste ci-dessus (quels comptes/fiches sont réels).
2. Supprimer les comptes de test **avec leur contenu associé** (WP réassigne/supprime les posts liés — vérifier).
3. Supprimer les demandes/avis/rdv de test.
4. Vider les journaux techniques (event logs, email logs de test).
5. Re-générer un jeu de données réel OU garder les fiches de lancement validées.
6. Refaire une sauvegarde après nettoyage.

⚠️ Ne rien supprimer sans la sauvegarde `LOT 0` disponible (`C:\wamp64\backups-infodevis\preprod-…`).
