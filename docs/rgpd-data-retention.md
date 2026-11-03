# RGPD — Matrice des durées de conservation

Date : 31/08/2026. ⚠️ Les durées « proposées » sont des **repères usuels à valider juridiquement** — elles ne sont pas décrétées ici. Seule la durée des **logs emails techniques (30 j)** est validée. Complète `docs/legal-information-required.md` en cohérence.

| Donnée | Finalité | État actuel | Durée technique actuelle | Durée proposée (à valider) | Justification | Validation juridique ? |
|---|---|---|---|---|---|---|
| Comptes (client/artisan) | Gestion du compte, relation | Conservés tant que le compte existe ; suppression self-service RGPD | Aucune purge auto | Suppression à l'inactivité (ex. 3 ans après dernière connexion) | Minimisation ; inactivité | **OUI** (délai d'inactivité) |
| Demandes de devis | Mise en relation, statistiques | Conservées ; anonymisées à l'effacement | Aucune purge auto | Anonymisation à 3 ans (déjà annoncé « 3 ans max » côté prospects) | Prospection / preuve | **OUI** |
| Devis / abonnements (facturation) | Obligation comptable | `_idc_stripe_*` conservés | Aucune purge | ~10 ans (pièces comptables) | Code de commerce | **OUI** |
| Avis publiés | Information des utilisateurs | Conservés ; anonymisés (auteur dissocié) à l'effacement | Aucune purge | Conservation tant que la fiche existe, anonymisé après effacement compte | Intérêt légitime / contenu public | **OUI** (durée max) |
| Rendez-vous | Suivi de l'activité | Conservés ; adresse effacée à l'effacement | Aucune purge | Anonymisation à 1–3 ans | Preuve d'activité | **OUI** |
| Messages (idc_messages) | Échanges client/artisan | Conservés ; anonymisés à l'effacement | Aucune purge | Purge/anonymisation à 1–3 ans | Minimisation | **OUI** |
| Notifications (idc_notifications) | UX interne | Supprimées à l'effacement du compte | Aucune purge auto | Purge à 6–12 mois | Aucune obligation | Recommandé |
| Consentements (`_idc_consent_at`) | Preuve du consentement | Conservé même après effacement | Aucune purge | Durée de la relation + prescription (ex. 3 ans après) | Preuve (RGPD/CNIL) | **OUI** |
| Données Stripe (customer/subscription id) | Facturation, réconciliation | Conservées (jamais exportées) | Aucune purge | ~10 ans (aligné facturation) | Obligation comptable | **OUI** |
| Logs emails — corps/PII | Diagnostic délivrabilité | **Scrub PII à 30 j** (corps/en-têtes/destinataire) | **30 j** | 30 j | Minimisation PII | **VALIDÉ (30 j)** |
| Logs emails — squelette (date/type/statut/code) | Suivi technique | Purge à 30 j | **30 j** | 30 j (option `idv_email_retention_days`) | Suivi technique | **VALIDÉ (30 j)** |
| Logs automatisations (`idc_automation_log`) | Diagnostic | Anneau borné 200 entrées, id d'objets (pas de PII) | Ring buffer | Ring buffer (OK) | Diagnostic, sans PII | Non |
| Logs Stripe (`idc_stripe_event_log`) | Diagnostic paiements | Anneau borné 100, sans secret ni PII | Ring buffer | Ring buffer (OK) | Diagnostic | Non |
| Sauvegardes (dumps DB) | Reprise après incident | Manuelles ; hors web-root prévu | Aucune rotation auto | Rotation 30–90 j + chiffrement/accès restreint | Sécurité / minimisation | **OUI** (durée + accès) |
| Documents artisans (KYC) | Vérification | Stockés (dossier privé) | Aucune purge | Durée de la relation + obligation ; suppression à la fermeture | Vérification / preuve | **OUI** |

## Notes
- Aucune purge automatique n'existe aujourd'hui pour les comptes/demandes/RDV/messages/notifications (hors logs emails 30 j). La mise en place de purges programmées (cron) est une **décision** à prendre après validation des durées.
- L'effacement RGPD (anonymisation) est déjà implémenté et déclenchable via les outils WordPress + la suppression de compte self-service (voir `rgpd-data-lifecycle.md`).
- Points nécessitant impérativement une validation juridique : délais d'inactivité des comptes, durée de conservation de la facturation, sort des avis/réalisations (voir `rgpd-avis-realisations.md`).
