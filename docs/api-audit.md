# Audit de l'architecture API — InfoDevis

Date : 31/08/2026 · Périmètre : `plugins/info-devis-core`, `plugins/infodevis-admin`, `themes/info-devis`.
Méthode : lecture du **code réellement exécuté** + tests HTTP réels (auth par rôle, IDOR, webhook). Aucun secret affiché. **Aucun fichier de production modifié pour cet audit.**

## Résumé exécutif

L'architecture cible est **déjà en place et globalement saine** : le thème est 100 % présentation (0 endpoint), toute la logique métier vit dans `info-devis-core`, et `infodevis-admin` est une SPA qui consomme une API REST unique sous le namespace **`idc/v1`**. **Il ne faut créer aucun nouveau plugin.**

Deux chemins d'écriture coexistent vers les mêmes données : le **front public** passe par des handlers `admin-post.php`/`admin-ajax.php` du core (avec nonce + contrôle de propriété), la **SPA admin** passe par les routes REST `idc/v1/admin/*` (avec capacité `idc_manage`). C'est la racine du seul vrai problème de fond : **`rest-entities.php` réécrit à la main des états métier** (statut d'avis, vérification artisan, plan, statut RDV) au lieu d'appeler des fonctions partagées du core → **duplications et effets de bord perdus** (emails non envoyés, plan désynchronisé, clé de badge divergente).

Aucune faille d'autorisation trouvée : toutes les routes admin renvoient 401 (anonyme) / 403 (client, artisan) / 200 (admin) ; le webhook Stripe rejette une signature absente (400) ; les contrôles de propriété du front sont solides.

---

## 1. Inventaire complet des points d'entrée

Namespace unique : **`idc/v1`**. Deux familles d'endpoints REST + les handlers front (admin-post/ajax).

### 1.1 REST métier — `info-devis-core`

| Méthode · URL | Fichier · callback | permission | Auth réelle | Validation | État |
|---|---|---|---|---|---|
| POST `/idc/v1/stripe-webhook` | stripe.php · `idc_stripe_webhook` | `__return_true` | **Signature Stripe** HMAC-SHA256, tolérance 300 s, idempotence (`idc_stripe_events`) | `idc_stripe_verify_signature` | **OK** |

C'est le **seul** `register_rest_route` métier. Consommateur : Stripe.

### 1.2 REST admin — `infodevis-admin` (préfixe `/idc/v1/admin`, permission unique `ida_rest_permission` → cap `idc_manage`)

| Méthode · URL | Callback (fichier) | Paramètres | Retour | Pagination | Valid./Sanit. | Préparé | État |
|---|---|---|---|---|---|---|---|
| GET `/bootstrap` | `ida_rest_bootstrap` (rest-dashboard) | — | badges, enums, metiers | non | n/a | oui | OK |
| GET `/search?q=` | `ida_rest_search` (rest-dashboard) | q (≥2) | groups[] posts+users | 5/groupe | trim/mb_strlen | via WP_Query | OK |
| GET `/dashboard` | `ida_rest_dashboard` (rest-dashboard) | — | stats, chart, todo, activity, health | non | n/a | oui (KPI) ; littéraux (exceptions) | OK |
| GET `/list/{type}` | `ida_rest_list` (rest-lists) | type + filtres (s,status,page,per_page,orderby,order,metier,plan,badge,verification,urgency,*_status) | rows,total,pages | **oui** (≤100) | casts, min/max ; **`status` non whitelisté** | via WP_Query | incomplet (validation status) |
| GET `/item/{type}/{id}` | `ida_rest_item_get` (rest-entities) | type,id | fiche complète (+completeness artisan) | non | 404 si type↔post mismatch | API WP | OK |
| POST `/item/{type}/{id}` | `ida_rest_item_save` (rest-entities) | type,id + body | ok,item | non | **liste blanche metas par type**, enums | API WP | **incomplet** (écrit états métier en direct, §3) |
| POST `/item/{type}` | `ida_rest_item_create` (rest-entities) | type + body | ok,id | non | idem save | API WP | OK |
| POST `/item/{type}/{id}/action` | `ida_rest_item_action` (rest-entities) | action, value | ok | non | actions + value whitelistées | API WP | **incomplet** (duplique le core, §3) |
| GET `/metiers` | `ida_rest_metiers` (rest-settings) | — | rows[] | non | n/a | — | OK |
| POST `/metiers` | `ida_rest_metier_create` | name… | ok,row | non | sanitize | wp_insert_term | OK |
| POST `/metiers/reorder` | `ida_rest_metiers_reorder` | ids[] | ok | non | cast int | update_term_meta | OK |
| POST `/metiers/{id}` | `ida_rest_metier_save` | id + champs | ok,row | non | sanitize ; 404 | wp_update_term | OK |
| DELETE `/metiers/{id}` | `ida_rest_metier_delete` | id | ok | non | cast int | wp_delete_term | OK |
| GET `/clients/{id}` | `ida_rest_client_get` (rest-lists) | id | détail + demandes[] | non | 404 si user absent ; **pas de vérif rôle client** | meta_query | incomplet (§4-1) |
| GET `/rdv/calendar?month=` | `ida_rest_rdv_calendar` (rest-settings) | month (YYYY-MM) | events[] | ≤300 | `preg_match` date | meta_query LIKE | OK |
| GET/POST `/home` | `ida_rest_home_get/save` (rest-settings) | sections{} | sections | non | **schéma `ida_home_defaults`** (typage, esc_url_raw) | update_option | OK |
| GET/POST `/settings` | `ida_rest_settings_get/save` (rest-settings) | contact{},settings{} | settings,integrations,health | non | whitelist defaults ; **0 secret renvoyé** | SELECT 1 | OK |
| GET/POST `/emails` | `ida_rest_emails_get/save` (rest-settings) | templates[] | templates,log | log 20 | whitelist catalogue | update_option | OK |
| GET `/seo` | `ida_rest_seo` (rest-settings) | — | score, missing, issues | slice 100 | n/a | get_posts | OK |
| GET `/payments` | `ida_rest_payments` (rest-settings) | — | rows[], event_log, last_sync | 200 | n/a ; IDs Stripe (pas de clés) | get_user_meta | OK |
| POST `/payments/sync` | `ida_rest_payments_sync` | — | ok,synchronises,details | non | délègue `idc_stripe_sync_all` | core | OK |
| GET `/automations` | `ida_rest_automations` (rest-automations) | — | settings,tasks,actions,crons,log | log 50 | n/a | options/cron | OK |
| POST `/automations/settings` | `ida_rest_automations_settings` | clés defaults | ok,settings | non | **bornage min/max, flags 0/1, whitelist** | update_option | OK |
| POST `/automations/run` | `ida_rest_automations_run` | task | ok,traites,duree | non | `sanitize_key` + task whitelistée + try/catch | core | OK |
| GET `/backups` | `ida_rest_backups` (rest-settings) | — | backups[],dir | non | dossier `.htaccess` deny | filesystem | OK (voir §4-2) |
| POST `/backups` | `ida_rest_backup_create` | — | ok,file,size | non | dump SQL (hash mdp + PII) | **`OFFSET $offset` interpolé** | incomplet (§4-2) |
| GET `/emails/overview` | `ida_rest_emails_overview` (rest-emails) | — | stats, smtp(public), connection | non | **0 secret** ; fsockopen 4 s | préparé | OK |
| POST `/emails/test` | `ida_rest_emails_test` | to,subject,message,html | sent,duration | non | **rate-limit 5/10min**, sanitize_email | wp_mail | OK |
| POST `/emails/deliverability` | `ida_rest_emails_deliverability` | — | spf,dkim,dmarc,mx,score | non | DNS lookups | — | OK |
| GET `/emails/logs` | `ida_rest_emails_logs` | status,type,recipient,search,dates,page | rows,total,pages,types | **oui** ≤100 | `esc_like`, `preg_match` dates | **oui** | OK |
| POST `/emails/logs/{id}/resend` | `ida_rest_emails_resend` | id | sent | non | 404 ; refuse si status≠failed | oui | OK |
| POST `/emails/logs/{id}/resolve` | `ida_rest_emails_resolve` | id | ok | non | cast int | update | OK |
| POST `/emails/template-test` | `ida_rest_emails_template_test` | key,to | sent | non | key whitelistée, rate-limit | core `idc_send_mail` | OK |
| POST `/emails/settings` | `ida_rest_emails_settings` | retention_days | ok | non | bornage 7-730 | update_option | OK |

### 1.3 Handlers front (thème → `admin-post.php` / `admin-ajax.php`, callbacks dans le core)

Le thème ne définit **aucun** endpoint : tous les formulaires postent vers ces actions du core. Chacune a son nonce dédié + contrôle de propriété.

**admin-post** : `idc_stripe_checkout` (artisan), `idc_submit_devis`/`_v2`/`nopriv` (public, honeypot+rate-limit), `idc_contact_send`, `idc_register`/`idc_register_artisan`, `idc_submit_avis` (1/couple), `idc_client_profile` (user courant), `idc_lead_respond`/`idc_avis_reply`/`idc_artisan_projet`/`idc_artisan_fiche` (→ `idc_current_artisan_fiche`), `idc_dispos_save`, `idc_rdv_create`, `idc_rdv_status`.

**admin-ajax** : `idc_creneaux` (public), `idc_rdv_creer`, `idc_devis_sign` (`idc_signature_can_sign`), `idc_notifications_list/read`, `idc_message_send`/`idc_messages_read` (`idc_msg_role_in_thread`), `idc_artisan_document_upload/view/delete`, `idc_dispos_save`/`idc_indispo_add/delete`/`idc_params_save`/`idc_notify_launch` (`idc_dispos_guard`), `idc_blog_delete` (post_author), `idc_artisan_apparence_save` (Gold).

État : **OK** dans l'ensemble. Nonce absent (par conception) sur `idc_creneaux` et `idc_document_view` (lecture publique / compensé par contrôle de propriété), et `idc_notifications_list` (borné à `user_id` courant).

---

## 2. Couverture par domaine

| Domaine | API présente | Complète | Où | Manque |
|---|---|---|---|---|
| **Authentification** | Partiel | — | WP natif (cookies) ; `access-control.php` canalise le login `/connexion/` | Pas de route « moi » (user courant + rôle + capacités) pour le front SPA — voir §7 |
| **Artisans** | Oui | Oui | admin CRUD `/item/artisan`, `/list/artisan` ; front `idc_artisan_fiche` ; complétude `idc_profile_completeness` | Liste **publique** des artisans publiés absente en REST (voir §7) |
| **Clients** | Oui | Partiel | `/clients/{id}`, `/list/*` | vérif rôle cible ; pas de route « mes données » front |
| **Devis** | Oui | Oui | front `idc_submit_devis(_v2)` ; admin `/item/demande` + action `demande_status` ; matching + `_idc_artisans_notifies` + `_idc_no_match` | changement de statut admin sans effet de bord (mineur) |
| **Matching** | Oui | Oui | `idc_match_artisans($id,$limit)` (classé+plafonné), traçabilité `_idc_artisans_notifies`, alerte no-match | pas de route « relancer le matching » (fait au dépôt) |
| **Avis** | Oui | Partiel | front `idc_submit_avis` + `idc_avis_controles_verts` ; recalcul auto ; admin action `avis_status` | **modération admin ne déclenche pas l'email artisan** (§3-A) |
| **Réalisations** | Oui | Oui | front `idc_artisan_projet` (pending) ; admin `/item/realisation` ; upload médias `wp/v2/media` | — |
| **Rendez-vous** | Oui | Oui | moteur créneaux `idc_rdv_*`, création/confirmation/annulation, anti-conflit 409, calendrier admin | **statut admin sans notification** (§3-D) |
| **Abonnements** | Oui | Oui | `idc_stripe_set_plan/sync_user/sync_all`, retour Checkout, cron horaire, grâce 7 j | plan **écrit à la main** côté admin désynchronise (§3-C) |
| **Stripe** | Oui | Oui | webhook signé/idempotent, checkout, sync, `event_log`, erreurs dans « À traiter » | — |
| **SIRET** | Oui | Oui | `idc_siret_lookup` (état entreprise), `idc_siret_verify_on_save`, publication auto | **clé badge `_idc_badge` ≠ `_idc_badge_level`** (§3-B, bug) |
| **Notifications** | Oui | Partiel | table `idc_notifications`, `idc_notify`, list/read AJAX | pas d'archivage/suppression ; pas de route REST admin |
| **Emails** | Oui | Oui | logs, retry auto+manuel, catalogue, test, délivrabilité, statut SMTP | — |
| **Automatisations** | Oui | Oui | `/automations` (+settings+run), crons, journal | — |
| **Dashboard** | Oui | Oui | KPI, activité, « À traiter » (exceptions), santé | — |
| **SEO** | Oui | Partiel | `/seo` synthèse + contenus sans meta | sitemap/robots non pilotés (délégués à Yoast) |
| **Recherche globale** | Oui | Oui | `/search` (posts multi-types + users) | — |
| **Sauvegardes / système** | Oui | Partiel | `/backups` list+create, santé dans `/settings` & dashboard | pas de download/restore ; dump SQL sensible (§4-2) |

---

## 3. Accès directs & duplications (le cœur du sujet)

`infodevis-admin` est **bon citoyen en lecture** (WP_Query, agrégations SQL préparées, CRUD sur sa propre table `idv_email_logs`) et **exemplaire en orchestration** (`rest-automations.php`, `rest-emails.php`, `/payments/sync` délèguent entièrement au core). Le problème est concentré dans **`rest-entities.php`**, qui écrit des états métier en direct :

| # | Duplication | Core (source de vérité) | Admin (contournement) | Conséquence réelle |
|---|---|---|---|---|
| **A** | Statut d'avis | `avis.php` : `save_post_avis` (prio 30) recalcule la note **et envoie `avis_publie_artisan`** | `rest-entities.php:283-288` fait `update_post_meta` seul (pas de `wp_update_post`) | **Valider un avis depuis le back-office n'envoie jamais l'email à l'artisan** ni ne déclenche `idc_avis_created` |
| **B** | Vérification artisan / badge | `siret.php:113-114` écrit **`_idc_badge`** | `rest-entities.php:298` + front + `rest-lists.php:49` lisent/écrivent **`_idc_badge_level`** | **Bug : le badge posé par la publication auto SIRET n'est lu par personne** (mauvaise clé, introduite au lot automatisations) |
| **C** | Plan artisan | `idc_stripe_set_plan()` écrit `_idc_plan` sur **user + fiche** (+ IDs Stripe) | `rest-entities.php:129` (whitelist `plan`) écrit `_idc_plan` **sur la fiche seulement** | Changer le plan depuis l'admin **désynchronise `user_meta._idc_plan`** (lu par front.php, stripe.php, automations.php) |
| **D** | Statut RDV | `rdv.php:509-558` pose le statut **et** envoie `rdv_confirme_client`/`rdv_annule` + `do_action` | `rest-entities.php:306-311` pose `_idc_statut` **sans notification** | Confirmer/annuler un RDV depuis l'admin **n'informe pas le client** |
| **E** | SIRET vérifié | `siret.php:96` calcule `_idc_siret_verified` via l'API | `rest-entities.php:15` l'expose en **écriture libre** | Possibilité de forcer « vérifié » à la main hors contrôle réel |

**Accès direct acceptable** (à conserver tel quel) : toutes les lectures/KPI du dashboard, `/list`, `/search`, la config des taxonomies (`update_term_meta`), les actions CMS génériques (trash/publish/duplicate/Yoast/thumbnail), la CRUD de la table `idv_email_logs`.

**Correctif de principe** (à faire **après** cet audit) : extraire 4 fonctions dans le core et les appeler depuis `rest-entities.php` —
`idc_avis_set_status($id,$status)`, `idc_artisan_set_verification($id,$status)` (clé badge unifiée), `idc_rdv_set_status($id,$statut)`, et réutiliser l'existant `idc_stripe_set_plan()` ; puis retirer `plan`, `verification_status`, `siret_verified`, `badge_level` de la liste blanche d'écriture générique.

---

## 4. Sécurité

**Tests HTTP réels effectués** (cookies générés côté serveur, sans mots de passe) sur 11 routes admin, 4 rôles :

| Route (extrait) | Anonyme | Client | Artisan | Admin |
|---|---|---|---|---|
| GET /dashboard, /bootstrap, /list/artisan, /item/artisan/7, /payments, /automations, /emails, /seo, /settings | **401** | **403** | **403** | **200** |
| POST /payments/sync | 401 | 403 | 403 | 200 |
| POST /automations/run (task valide) | 401 | 403 | 403 | 200 |
| POST /stripe-webhook (sans signature) | **400** | — | — | — |

**Verdict** : frontières d'autorisation **correctes partout**. `permission_callback` réel (`current_user_can('idc_manage')`, jamais `__return_true` sauf le webhook qui s'authentifie par signature). Requêtes dynamiques **préparées**. Contrôles de propriété front **solides** (`idc_current_artisan_fiche`, `idc_dispos_guard`, filtrage `_idc_client_user_id`/email, RDV owner-aware). Pas d'IDOR client↔client ni artisan↔artisan.

**Points à durcir** (tous derrière `idc_manage`, impact limité au périmètre back-office) :

1. **`GET /clients/{id}`** — ne vérifie pas que la cible a le rôle `client` : un gestionnaire peut lire n'importe quel user par ID (PII). *P2.*
2. **`POST /backups`** — dump SQL complet (hash mots de passe + PII) dans `ABSPATH/backups/` ; protégé par `.htaccess` (ignoré par Nginx) ; `OFFSET $offset` interpolé (entier interne, non-user, mais concaténation à supprimer). *P1.*
3. **`/list/{type}`** — `status` passé sans whitelist à `post_status` (pas d'injection, WP échappe, mais à valider contre les statuts connus). *P2.*
4. **SIRET vérifié forçable** à la main (§3-E). *P2.*

---

## 5. Classification publiques / privées

- **Publiques** (aucune auth) : `POST /stripe-webhook` (signature), handlers `nopriv` (devis, contact, inscription), `idc_creneaux` (lecture créneaux). *Le thème rend les listes publiques (métiers, artisans publiés, guides) via requêtes serveur directes, pas via REST.*
- **Client** (connecté, borné à ses données) : `idc_submit_avis`, `idc_client_profile`, `idc_rdv_creer`, `idc_devis_sign`, messagerie, notifications.
- **Artisan** (connecté + `idc_current_artisan_fiche`) : `idc_artisan_fiche`, `idc_artisan_projet`, `idc_lead_respond`, `idc_avis_reply`, dispos, documents, blog, apparence, `idc_stripe_checkout`.
- **Admin/Gestionnaire** (`idc_manage`) : **toutes** les routes `idc/v1/admin/*`.

---

## 6. Versioning

Namespace **`idc/v1`** cohérent et unique (défini `rest-api.php:12`, `stripe.php:170`). **À conserver.** Aucune URL existante à changer. Toute route future : même namespace, préfixe `/admin` si back-office.

---

## 7. API manquantes (à créer seulement si besoin réel)

| API | Justification | Utilisateur | Écran dépendant | Sécurité | Priorité |
|---|---|---|---|---|---|
| **Fonctions core partagées** (`idc_avis_set_status`, `idc_artisan_set_verification`, `idc_rdv_set_status`) + usage `idc_stripe_set_plan` | Supprime les duplications §3-A/B/C/D et restaure les emails/notifs | Interne (appelé par rest-entities) | Modération avis, vérifs, kanban RDV, plans | héritée de la route existante | **P0** |
| **Correctif clé badge** `_idc_badge` → `_idc_badge_level` (siret.php) | Bug : badge auto-SIRET illisible | — | Fiche artisan, listing | — | **P0** |
| `GET /me` (user courant : id, rôle, caps, fiche liée) | Aucune route ne renvoie l'utilisateur connecté au front | Client/Artisan | Espaces membres si un jour en SPA | cookie + nonce | P2 |
| `GET /artisans` public (publiés, filtres métier/zone) | Aujourd'hui rendu en PHP serveur ; utile si annuaire dynamique/JS | Public | Page « Trouver un artisan » | publique, lecture | P2 |
| Route REST notifications admin + archivage | Notifications internes non purgées, pas d'API admin | Admin | Cloche admin | `idc_manage` / user courant | P2 |
| `POST /matching/rerun/{demande}` | Relancer un matching après élargissement de zone (cas no-match) | Admin | « À traiter » → demande sans artisan | `idc_manage` | P1 |
| Download/restore de sauvegarde sécurisé (jeton court, hors web-root) | `/backups` ne permet ni download ni restore, et stocke en web-root | Admin | Écran Sauvegardes | `idc_manage` + jeton | P1 |
| Validation `status` sur `/list/{type}` + rôle sur `/clients/{id}` | Durcissement (§4) | Admin | Listes, fiche client | — | P2 |

**Aucune** autre API n'est indispensable au fonctionnement : la couverture fonctionnelle est complète.

---

## 8. Faut-il créer un nouveau plugin ? **NON**

Tout est du métier InfoDevis → reste dans `info-devis-core`. Aucun des critères d'extraction (fonctionnalité indépendante, réutilisable hors InfoDevis, cycle de vie distinct, intégration externe lourde) n'est rempli. Stripe et l'API SIRENE sont des intégrations **fines** déjà bien isolées en modules (`stripe.php`, `siret.php`) — pas de plugin dédié justifié.

## 9. Structure interne recommandée (si `info-devis-core` grossit)

Aujourd'hui `includes/` à plat (~25 fichiers) reste lisible. Si croissance, regrouper **sans multiplier les plugins** :

```
info-devis-core/
  includes/
    domain/        (matching, avis, rdv, siret, reviews…)   ← fonctions métier pures
    rest/          (endpoints : webhook + futures routes publiques)
    integrations/  (stripe/, siret/)
    front/         (handlers admin-post/ajax du thème)
    automations/   (cron + tâches)
    emails/        (catalogue + envoi)
```

Priorité basse : la refonte structurelle n'est pas urgente ; les **fonctions partagées §3/§7-P0** le sont.

---

## 10. Tableau final & conclusion

| Domaine | API présente | Complète | Sécurité OK | UI consomme l'API | Action |
|---|---|---|---|---|---|
| Auth | ◑ (WP) | ◑ | ✅ | n/a | `GET /me` si SPA front (P2) |
| Artisans | ✅ | ✅ | ✅ | ✅ | listing public REST (P2) |
| Clients | ✅ | ◑ | ✅ | ✅ | vérif rôle `/clients/{id}` (P2) |
| Devis | ✅ | ✅ | ✅ | ✅ | — |
| Matching | ✅ | ✅ | ✅ | ✅ (indirect) | `POST /matching/rerun` (P1) |
| Avis | ✅ | ◑ | ✅ | ✅ | `idc_avis_set_status` (P0) |
| Réalisations | ✅ | ✅ | ✅ | ✅ | — |
| Rendez-vous | ✅ | ✅ | ✅ | ✅ | `idc_rdv_set_status` (P0) |
| Abonnements | ✅ | ✅ | ✅ | ✅ | via `idc_stripe_set_plan` (P0) |
| Stripe | ✅ | ✅ | ✅ | ✅ | — |
| SIRET | ✅ | ✅ | ✅ | ✅ | **clé badge (P0 bug)** |
| Notifications | ✅ | ◑ | ✅ | ✅ (front) | archivage + REST admin (P2) |
| Emails | ✅ | ✅ | ✅ | ✅ | — |
| Automatisations | ✅ | ✅ | ✅ | ✅ | — |
| Dashboard | ✅ | ✅ | ✅ | ✅ | — |
| SEO | ✅ | ◑ | ✅ | ✅ | (sitemap = Yoast) |
| Recherche | ✅ | ✅ | ✅ | ✅ | — |
| Sauvegardes | ✅ | ◑ | ◑ | ✅ | download/restore sûrs (P1) |

**Conclusion claire :**

- **API indispensables déjà présentes** : oui, la totalité des domaines fonctionnels est couverte.
- **API incomplètes** : modération d'avis, statut RDV et plan côté admin (effets de bord manquants) ; `/clients/{id}` et `/list` (durcissement) ; sauvegardes (download/restore).
- **API manquantes** : aucune bloquante. Confort : `/me`, `/artisans` public, `/matching/rerun`, REST notifications admin.
- **API inutilisées** : aucune (toutes les routes admin sont consommées par la SPA ; le webhook par Stripe).
- **Endpoints à sécuriser** : `/clients/{id}` (rôle cible), `/backups` (web-root + OFFSET), `/list` (whitelist status), SIRET vérifié forçable.
- **Accès directs à supprimer** : les écritures d'état métier de `rest-entities.php` (§3) → remplacer par 4 fonctions partagées du core. Le reste des accès directs est légitime (lecture/agrégation/CMS).
- **Nouveau plugin ?** **NON** — tout reste dans `info-devis-core`, éventuellement mieux modularisé (§9).

**P0 à traiter en premier** (dette qui casse des effets de bord réels) : clé de badge SIRET, et les 4 fonctions métier partagées consommées par `rest-entities.php`.

---

## Unification des écritures métier (correctifs P0 — 31/08/2026)

Les doubles chemins d'écriture identifiés au §3 ont été supprimés. Une même action produit désormais **exactement les mêmes effets de bord** qu'elle vienne du front (thème → admin-post) ou du back-office (SPA → REST).

### Fonctions centrales créées (dans `info-devis-core`, voies officielles uniques)

| Fonction | Fichier | Statuts | Effets de bord centralisés |
|---|---|---|---|
| `idc_avis_set_status($id, $status, $ctx)` | `avis.php` | pending, approved, refused, reported, hidden | `_idc_status` + `_idc_approved`, recalcul note, email `avis_publie_artisan` + notification (1×), journal. Anti-double si statut inchangé. |
| `idc_artisan_set_verification($id, $status, $ctx)` | `siret.php` | pending, validated, refused | `_idc_verification_status`, `_idc_verified_at`, badge `_idc_badge_level`, publication (→ email `artisan_valide`) / dépublication (→ `artisan_refuse`), journal. Anti-double. |
| `idc_rdv_set_status($id, $statut, $ctx)` | `rdv.php` | propose, confirme, annule, termine | transitions contrôlées, email + notification **client ET artisan**, `do_action('idc_rdv_confirmed')`, journal. Anti-double. |
| `ida_apply_artisan_plan($id, $plan)` (admin) → délègue à `idc_stripe_set_plan()` | `rest-entities.php` / `stripe.php` | plans | `_idc_plan` sur **user + fiche** cohérents ; **verrou lecture seule si abonnement Stripe actif** (décision métier). |

### Anciens chemins supprimés (dans `rest-entities.php`)

- Écriture directe de `_idc_status`/`_idc_approved` d'avis → `idc_avis_set_status`.
- Réimplémentation de la vérification artisan (badge + publication) → `idc_artisan_set_verification`.
- Écriture directe de `_idc_statut` de RDV (sans notification) → `idc_rdv_set_status`.
- Écriture directe de `_idc_plan` sur la fiche seule → `ida_apply_artisan_plan` (user + fiche via `idc_stripe_set_plan`).
- Retrait de `plan`, `verification_status`, `siret_verified` de la liste blanche d'écriture générique (`_idc_siret_verified` n'est plus posé que par la logique SIRET).
- Bug corrigé : `siret.php` écrivait `_idc_badge` (jamais lu) → clé canonique **`_idc_badge_level`**, avec migration unique des données existantes (option `idc_badge_key_migrated`).

### Durcissements API

- `GET /clients/{id}` : 404 si la cible n'a pas le rôle `client` (plus de lecture de PII hors périmètre).
- `GET /list/{type}` : whitelist stricte du paramètre `status` (fallback `any`).
- `POST /backups` : `OFFSET` en requête préparée (`%d`).
- Sauvegardes : dossier privé au nom non devinable (`uploads/idc-private-<hmac>`, override possible hors web-root via constante `IDC_BACKUPS_DIR`), listing sans chemin absolu, **téléchargement via contrôleur authentifié** (`GET /backups/download`, capacité + nonce, nom confiné anti-traversal, `.sql` uniquement), **suppression sécurisée** (`DELETE /backups`), ancien dossier `ABSPATH/backups` verrouillé rétroactivement. Restauration non automatisée (indiquée dans l'UI, aucun bouton factice).

### Tests avant / après (réels, pas seulement lint)

| Action | Avant | Après (front == admin) |
|---|---|---|
| Valider un avis depuis l'admin | pas d'email artisan | **email `avis_publie_artisan` + notification** (identique au front), rejeu = 0 doublon |
| Vérifier un artisan (SIRET auto vs admin) | clés/badges divergents | **état identique** : publish + `verification_status=validated` + `badge_level=verified` + `verified_at` ; rejeu = no-op |
| Confirmer / annuler un RDV depuis l'admin | aucune notification | **client + artisan notifiés** ; transition invalide refusée (409) ; rejeu = 0 doublon |
| Changer un plan depuis l'admin | `user_meta` désynchronisé | user + fiche cohérents ; **verrouillé (409) si abonnement Stripe actif** (`plan_locked` exposé à l'UI) |
| Lire `/clients/{id}` non-client | PII renvoyée | **404** |
| Download d'un dump | dossier web-root | **contrôleur authentifié** ; traversal `../wp-config.php` → **400** ; suppression → 200 |

Résultat : `rest-entities.php` ne contient plus de logique métier dupliquée pour avis / vérification / RDV / plan — il valide, contrôle les permissions, appelle la fonction du core et retourne le résultat. Les effets de bord appartiennent au core.
