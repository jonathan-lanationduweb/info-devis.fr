# Pré-production — WP-Cron & cron système

Date : 31/08/2026. En local, WP-Cron est déclenché par le trafic (peu fiable). En production, les tâches critiques ne doivent PAS dépendre des visites.

## Inventaire des tâches planifiées (20 événements)

### Tâches métier InfoDevis (custom)

| Hook | Fréquence | Callback | Rôle | Criticité |
|---|---|---|---|---|
| `idc_stripe_sync_cron` | horaire | `idc_stripe_sync_all` | Réconcilie les abonnements Stripe→WP (filet si un webhook est manqué). Stripe = source de vérité. | **CRITIQUE** |
| `idc_automations_cron` | horaire | `idc_automations_run_all` | Exécute les 6 tâches métier (ci-dessous). | **CRITIQUE** |
| `ida_email_retry_cron` | 15 min | `ida_email_retry_run` | Rejoue les emails échoués (backoff ×4). | IMPORTANT |
| `idv_email_logs_purge` | quotidien | purge `idv_email_logs` (rétention) | Hygiène + RGPD. | IMPORTANT |

Sous-tâches de `idc_automations_cron` :
| Sous-tâche | Criticité | Effet |
|---|---|---|
| `grace_paiements` | **CRITIQUE** | Fin du délai de grâce 7 j → repasse en gratuit + email. Impacte facturation/accès. |
| `rappels_rdv` | IMPORTANT | Rappel client/artisan avant RDV. |
| `relances_devis` | IMPORTANT | Relance des artisans sans réponse. |
| `demandes_bloquees` | IMPORTANT | Alerte admin (demande sans artisan trop longtemps). |
| `demandes_avis` | CONFORT | Sollicitation d'avis post-intervention. |
| `rappels_profil` | CONFORT | Rappel de complétude de fiche. |

### Tâches WordPress / plugins (natives — ne pas toucher)
`action_scheduler_run_queue` (chaque minute, WP Mail SMTP), `wp_version_check`, `wp_update_plugins`, `wp_update_themes` (2×/jour), `wp_scheduled_delete`, `delete_expired_transients`, `wp_scheduled_auto_draft_delete`, `recovery_mode_clean_expired_keys`, `wp_privacy_delete_old_export_files`, `wp_update_user_counts`, `wp_site_health_scheduled_check`, `wpseo_*` (Yoast : reindex, permalink check, cleanup).

## Configuration production recommandée

1. **Désactiver le pseudo-cron** — déjà ajouté à `deploy/wp-config-prod.php` :
   ```php
   define('DISABLE_WP_CRON', true);
   ```
2. **Cron système** (crontab de l'hébergeur) appelant `wp-cron.php` toutes les 5 minutes :
   ```
   */5 * * * * wget -q -O - https://info-devis.fr/wp-cron.php?doing_wp_cron >/dev/null 2>&1
   ```
   (ou `curl -s` / le planificateur du panel d'hébergement).
3. **Fréquence** : 5 min suffit — `ida_email_retry_cron` (15 min) et les tâches horaires seront honorées ; `grace_paiements`/`stripe_sync` (horaires, critiques) ne dépendront plus du trafic.
4. **Vérification post-déploiement** : après 1 h, contrôler dans InfoDevis Admin → Automatisations que `Dernière exécution` avance, et que `idc_stripe_last_sync` est récent.

## Écart de monitoring à combler (recommandé, non bloquant)
Les écrans montrent la *prochaine* exécution planifiée mais pas d'alerte si le cron système ne tourne pas (dernière exécution réelle vs attendue). Surveiller manuellement l'écran Automatisations la première semaine, ou ajouter une alerte « dernier run > 2 h ».
