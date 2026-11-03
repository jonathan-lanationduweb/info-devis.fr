# Plan de mise en production — InfoDevis

Date : 31/08/2026 · Local `info-devis.local` → Prod `https://info-devis.fr` (hébergeur online.net, reverse-proxy HTTPS).
Complète `deploy/DEPLOY-WINSCP.md`. **Ne rien exécuter pendant le lot d'audit.**

## Pré-requis (avant le jour J)
- [ ] Compte Stripe **LIVE** : produits + Price IDs Silver/Gold créés en LIVE.
- [ ] Relais SMTP prod (Brevo) : identifiants prêts ; **SPF + DKIM + DMARC** publiés sur `info-devis.fr` (voir checklist SMTP).
- [ ] DNS `info-devis.fr` prêt (A/CNAME), certificat SSL (Let's Encrypt via l'hébergeur).
- [ ] Décisions données de test tranchées (`docs/preproduction-test-data.md`).
- [ ] Pages légales rédigées (confidentialité, mentions, CGV) — décision humaine.

## Séquence de déploiement

1. **Sauvegarde locale** — point de restauration daté (fait : `C:\wamp64\backups-infodevis\preprod-…`). Refaire après nettoyage des données de test.
2. **Sauvegarde serveur** — si un site existe déjà sur la cible, dump DB + fichiers avant tout.
3. **Base de données prod** — créer la base + l'utilisateur MySQL dédié (droits limités à cette base).
4. **Transfert fichiers** — envoyer le site SAUF : `deploy/`, `docs/`, `.git/`, `node_modules/`, `wp-config.php` local, `backups/`, `*.sql`, `*.bak`. (Idéalement build/rsync avec exclusions.)
5. **wp-config prod** — copier `deploy/wp-config-prod.php` → `wp-config.php` à la racine ; déposer `.env` (secrets LIVE) **à côté**, hors dépôt.
   - Contient déjà : `DISALLOW_FILE_EDIT`, `FORCE_SSL_ADMIN`, `WP_DEBUG=false`, `WP_DEBUG_DISPLAY=false`, `WP_DEBUG_LOG` (hors web-root), `WP_ENVIRONMENT_TYPE='production'`, `DISABLE_WP_CRON=true`, `IDC_BACKUPS_DIR` (hors web-root), `WP_AUTO_UPDATE_CORE='minor'`.
6. **Secrets `.env`** — renseigner : DB_*, les 8 salts (déjà générés), `STRIPE_PUBLIC/SECRET/PRICE_SILVER/PRICE_GOLD/WEBHOOK_SECRET` (**LIVE**), `SMTP_HOST/PORT/USER/PASS`. Vérifier que `.env` est bloqué HTTP (403) et hors git.
7. **Import DB** — importer le dump (après nettoyage des données de test), puis **search-replace** `http://info-devis.local` → `https://info-devis.fr` (`--skip-columns=guid`, sérialisation-safe).
8. **Permaliens** — Réglages → Permaliens → « Enregistrer » (régénère les règles de réécriture). Vérifier le `.htaccess` (bloc WordPress + bloc sécurité renforcée présent).
9. **HTTPS** — forcer HTTPS (déjà via `FORCE_SSL_ADMIN` + reverse-proxy `HTTP_X_FORWARDED_PROTO`). Tester `http→https`.
10. **Stripe LIVE** — voir checklist Stripe (produits, price IDs, clés, webhook HTTPS, 5 events, tests réels à faible montant).
11. **Webhook** — créer l'endpoint Stripe LIVE → `https://info-devis.fr/wp-json/idc/v1/stripe-webhook` ; coller le `whsec_` dans `.env` ; envoyer un event de test → vérifier réception (log événements).
12. **SMTP** — envoyer un email de test depuis InfoDevis Admin → Emails ; vérifier réception réelle (Gmail + Outlook + mobile) ; contrôler le score délivrabilité (SPF/DKIM/DMARC verts).
13. **Cron système** — crontab `*/5 * * * *` sur `wp-cron.php` (voir `preproduction-cron.md`).
14. **Sauvegardes** — créer le dossier `IDC_BACKUPS_DIR` hors web-root (droits corrects) ; lancer une sauvegarde ; **tester une restauration** sur un environnement de staging.
15. **Permissions fichiers** — dossiers 755 / fichiers 644 ; `wp-config.php` 640 ; `uploads` inscriptible ; `.env` 600.
16. **Cache** — activer gzip/brotli (serveur) + cache d'objet/page (selon hébergeur) ; purge après déploiement.
17. **Indexation** — Réglages → Lecture : **décocher** « Demander aux moteurs… » (`blog_public=1`). C'est l'interrupteur d'ouverture publique.
18. **Sitemap / robots** — vérifier `/sitemap_index.xml` ; soumettre dans Google Search Console ; assistant Yoast (identité Organization).
19. **Tests de recette prod** (mode réel) — connexion client/artisan, dépôt de devis, matching, RDV, 1 souscription Stripe LIVE à faible risque puis remboursement/annulation, email transactionnel reçu.
20. **Ouverture** — communication, monitoring rapproché des premières 48 h (Automatisations, erreurs Stripe/emails, logs).

## Redirections (au déploiement)
Implémenter les 301 de `docs/plan-redirections.csv` + table `_idc_legacy_id` pour `/artisan/{id}→/artisan/{slug}/`. Tester en `curl -I`.

## Rollback
- **DB** : réimporter le dump pré-déploiement (`mysql < db-….sql`).
- **Fichiers** : restaurer l'archive précédente ; remettre l'ancien `wp-config.php`.
- **Stripe** : désactiver l'endpoint webhook LIVE ; ne pas laisser de clés LIVE actives si retour arrière.
- **Indexation** : recocher « ne pas indexer » si réouverture reportée.
- **DNS** : si bascule DNS déjà faite, re-pointer vers l'ancien hôte (TTL bas recommandé avant J).
- Critère de rollback : paiement LIVE cassé, emails non délivrés, erreur 500 persistante, perte de données.
