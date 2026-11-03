/**
 * Automatisations — deux niveaux :
 *  1. SIMPLE (par défaut) : état lisible + réglages courants (labels humains).
 *  2. AVANCÉ (replié) : tâches WP-Cron, exécution manuelle, journal complet.
 * Rien n'est supprimé ; la complexité technique est masquée par défaut.
 */
import { api, esc } from '../api.js';
import { icon } from '../icons.js';
import { pageHead, badge, skeletonRows, toast } from '../ui.js';

// Réglages « courants » (compréhensibles métier), affichés par défaut.
const COURANT = [
  { key: 'matching_max', label: 'Artisans notifiés par demande', unit: 'artisans' },
  { key: 'demande_bloquee_jours', label: 'Alerte si une demande reste sans réponse', unit: 'jours' },
  { key: 'relance_devis_jours', label: 'Première relance des artisans après', unit: 'jours' },
  { key: 'relance_devis_max', label: 'Nombre maximum de relances', unit: 'relances' },
  { key: 'rappel_rdv_heures', label: 'Rappel avant un rendez-vous', unit: 'heures' },
  { key: 'avis_delai_jours', label: 'Demande d\'avis après une intervention', unit: 'jours' },
  { key: 'grace_jours', label: 'Délai avant de suspendre un paiement en échec', unit: 'jours' },
];
// Réglages avancés (repliés).
const AVANCE = [
  { key: 'avis_auto_publish', label: 'Publier automatiquement les avis contrôlés', type: 'toggle' },
  { key: 'artisan_auto_publish', label: 'Publier automatiquement les artisans au SIRET vérifié', type: 'toggle' },
  { key: 'profil_seuil_score', label: 'Rappel « profil incomplet » sous', unit: '/100' },
  { key: 'profil_rappel_jours', label: 'Au plus un rappel profil tous les', unit: 'jours' },
  { key: 'email_retry_max', label: 'Tentatives de renvoi des emails en erreur', unit: 'tentatives' },
  { key: 'email_retry_minutes', label: 'Premier renvoi après', unit: 'minutes' },
];

const numRow = (f, settings) => f.type === 'toggle'
  ? `<label style="display:flex;align-items:center;gap:10px;margin:8px 0;">
       <input type="checkbox" name="${esc(f.key)}" ${Number(settings[f.key]) ? 'checked' : ''}><span>${esc(f.label)}</span>
     </label>`
  : `<label style="display:flex;align-items:center;gap:10px;margin:8px 0;flex-wrap:wrap;">
       <span style="min-width:300px;">${esc(f.label)}</span>
       <input class="ida-input" style="width:90px;" type="number" min="0" name="${esc(f.key)}" value="${esc(settings[f.key] ?? '')}">
       <span style="color:var(--ida-text-soft);">${esc(f.unit || '')}</span>
     </label>`;

export async function viewAutomations(el) {
  const token = (viewAutomations._t = {});
  el.innerHTML = pageHead({ title: 'Automatisations', sub: 'Ce que le système gère tout seul pour vous.' }) + skeletonRows(5);
  const d = await api.get('/automations');
  if (viewAutomations._t !== token || !el.isConnected) { return; }
  el.querySelectorAll('.ida-skeleton').forEach((s) => s.remove());

  // État lisible : dérivé des tâches + crons Stripe/emails.
  const taskByKey = Object.fromEntries((d.tasks || []).map((t) => [t.key, t]));
  const cronOk = (hook) => (d.crons || []).some((c) => c.hook === hook && c.ok);
  const line = (label, result, meta) => {
    const cls = result === 'erreur' ? 'err' : result === 'ok' ? 'ok' : 'warn';
    const txt = result === 'erreur' ? 'Erreur' : result === 'ok' ? 'OK' : 'En veille';
    return `<div class="ida-status-line"><span class="ida-status-line__dot ida-status-line__dot--${cls}"></span>
      <span class="ida-status-line__label">${esc(label)}</span>
      <span class="ida-status-line__meta">${esc(meta || txt)}</span></div>`;
  };
  const taskLine = (key, label) => {
    const t = taskByKey[key];
    return line(label, t && t.result ? t.result : null, t && t.last_run ? ('Dernier : ' + t.last_run) : 'En attente');
  };

  el.insertAdjacentHTML('beforeend', `
    <h2 style="font-size:15px;margin:4px 0 10px;">État des automatisations</h2>
    ${taskLine('rappels_rdv', 'Rappels de rendez-vous')}
    ${taskLine('demandes_avis', 'Demandes d\'avis')}
    ${taskLine('relances_devis', 'Relances des artisans')}
    ${taskLine('demandes_bloquees', 'Demandes sans réponse')}
    ${line('Synchronisation des abonnements', cronOk('idc_stripe_sync_cron') ? 'ok' : 'warn', cronOk('idc_stripe_sync_cron') ? 'Active' : 'À vérifier')}
    ${line('Envoi des emails', cronOk('ida_email_retry_cron') ? 'ok' : 'warn', cronOk('ida_email_retry_cron') ? 'Active' : 'À vérifier')}

    <form data-settings-form>
      <h2 style="font-size:15px;margin:22px 0 6px;">Réglages courants</h2>
      <div class="ida-card ida-card--pad">
        ${COURANT.map((f) => numRow(f, d.settings)).join('')}
      </div>

      <div class="ida-advanced">
        <button type="button" class="ida-advanced__toggle" data-adv-toggle aria-expanded="false">
          ${icon('chevron-down', 15, 'chev')} Afficher les réglages avancés (technique)
        </button>
        <div data-adv hidden>
          <h3 style="font-size:14px;margin:16px 0 6px;">Réglages avancés</h3>
          <div class="ida-card ida-card--pad">${AVANCE.map((f) => numRow(f, d.settings)).join('')}</div>
        </div>
      </div>
      <p style="margin:16px 0 0;"><button type="submit" class="ida-btn ida-btn--primary">Enregistrer les réglages</button></p>
    </form>

    <div class="ida-advanced" data-adv hidden>
      <h3 style="font-size:14px;margin:16px 0 8px;">Tâches & exécution manuelle</h3>
      <div class="ida-card ida-card--pad" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
        <button class="ida-btn ida-btn--primary" data-run="run_all" type="button">Tout exécuter maintenant</button>
        ${(d.actions || []).filter((a) => a.key !== 'run_all').map((a) => `<button class="ida-btn" data-run="${esc(a.key)}" type="button" title="${esc(a.desc)}">${esc(a.label)}</button>`).join('')}
      </div>
      <div class="ida-table-wrap"><div class="ida-table-scroll"><table class="ida-table">
        <thead><tr><th>Tâche</th><th>Dernière exécution</th><th>Résultat</th><th></th></tr></thead>
        <tbody>${(d.tasks || []).map((t) => `<tr style="cursor:default;">
          <td class="cell-main">${esc(t.label)}</td>
          <td style="white-space:nowrap;">${t.last_run ? esc(t.last_run) : '—'}</td>
          <td>${t.result === 'ok' ? badge('OK', 'publish') : t.result === 'erreur' ? badge('Erreur', 'refused') : badge('En veille', 'draft')}</td>
          <td style="width:120px;"><button class="ida-btn ida-btn--ghost" data-run="${esc(t.key)}" type="button">${icon('play', 14)} Exécuter</button></td>
        </tr>`).join('')}</tbody>
      </table></div></div>

      <h3 style="font-size:14px;margin:20px 0 8px;">Tâches planifiées (WP-Cron)</h3>
      <p class="ida-card__sub" style="margin:0 0 8px;">${esc(d.cron_note || '')}</p>
      <div class="ida-table-wrap"><div class="ida-table-scroll"><table class="ida-table">
        <thead><tr><th>Identifiant technique</th><th>Fréquence</th><th>Prochaine exécution</th><th>État</th></tr></thead>
        <tbody>${(d.crons || []).map((c) => `<tr style="cursor:default;">
          <td><code style="font-size:11px;">${esc(c.hook)}</code><br><span style="color:var(--ida-text-soft);font-size:11px;">${esc(c.desc)}</span></td>
          <td>${esc(c.schedule)}</td><td style="white-space:nowrap;">${c.next ? esc(c.next) : '—'}</td>
          <td>${c.ok ? badge('Planifiée', 'publish') : badge('Non planifiée', 'refused')}</td>
        </tr>`).join('')}</tbody>
      </table></div></div>

      <h3 style="font-size:14px;margin:20px 0 8px;">Journal complet</h3>
      ${(d.log || []).length ? `<div class="ida-table-wrap"><div class="ida-table-scroll"><table class="ida-table">
        <thead><tr><th>Date</th><th>Tâche</th><th>Objet</th><th>Résultat</th><th class="hide-sm">Détail</th></tr></thead>
        <tbody>${d.log.map((l) => `<tr style="cursor:default;">
          <td style="white-space:nowrap;">${esc(l.date)}</td><td><code style="font-size:11px;">${esc(l.task)}</code></td>
          <td>${esc(l.objet)}</td>
          <td>${l.result === 'ok' ? badge('OK', 'publish') : l.result === 'erreur' ? badge('Erreur', 'refused') : badge('Ignoré', 'draft')}</td>
          <td class="hide-sm" style="color:var(--ida-text-soft);">${esc(l.detail || '')}</td>
        </tr>`).join('')}</tbody>
      </table></div></div>` : '<p class="ida-card__sub">Aucune entrée pour le moment.</p>'}
    </div>`);

  // Toggle avancé (révèle tous les blocs [data-adv]).
  const advToggle = el.querySelector('[data-adv-toggle]');
  advToggle.addEventListener('click', () => {
    const open = advToggle.getAttribute('aria-expanded') !== 'true';
    advToggle.setAttribute('aria-expanded', String(open));
    advToggle.lastChild.textContent = open ? ' Masquer les réglages avancés' : ' Afficher les réglages avancés (technique)';
    el.querySelectorAll('[data-adv]').forEach((x) => { x.hidden = !open; });
  });

  // Exécution immédiate.
  el.querySelectorAll('[data-run]').forEach((btn) => btn.addEventListener('click', async () => {
    btn.disabled = true;
    try { const r = await api.post('/automations/run', { task: btn.dataset.run }); toast(r.traites !== undefined ? `Terminé : ${r.traites} élément(s)` : 'Terminé'); viewAutomations(el); }
    catch (err) { toast(err.message, 'error'); btn.disabled = false; }
  }));

  // Enregistrement des réglages (courants + avancés).
  const form = el.querySelector('[data-settings-form]');
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const body = {};
    [...COURANT, ...AVANCE].forEach((f) => {
      const inp = form.elements[f.key]; if (!inp) return;
      body[f.key] = f.type === 'toggle' ? (inp.checked ? 1 : 0) : Number(inp.value || 0);
    });
    try { await api.post('/automations/settings', body); toast('Réglages enregistrés'); }
    catch (err) { toast(err.message, 'error'); }
  });
}
