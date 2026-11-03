/**
 * Paiements : abonnements des artisans, état Stripe, journal des événements,
 * synchronisation à la demande (Stripe = source de vérité).
 */

import { api, esc } from '../api.js';
import { icon } from '../icons.js';
import { pageHead, badge, skeletonRows, toast } from '../ui.js';
import { store, navigate } from '../app.js';

export async function viewPayments(el) {
  el.innerHTML = pageHead({
    title: 'Paiements & abonnements',
    actions: '<button class="ida-btn ida-btn--primary" data-sync>Synchroniser avec Stripe</button>',
  }) + skeletonRows(5);
  const d = await api.get('/payments');
  if (!el.querySelector('[data-sync]')) { return; } // navigation changée pendant le chargement : vue remplacée
  const plans = store.enums.plan || {};

  el.querySelectorAll('.ida-skeleton').forEach((s) => s.remove());
  el.insertAdjacentHTML('beforeend', `
    <div class="ida-stats ida-stats--4">
      <div class="ida-stat">
        <div class="ida-stat__icon">${icon('credit-card', 17)}</div>
        <div class="ida-stat__value">${d.paying}</div>
        <div class="ida-stat__label">Abonnements payants</div>
        <div class="ida-stat__sub">sur ${d.total} artisans</div>
      </div>
      <div class="ida-stat">
        <div class="ida-stat__icon">${icon(d.stripe_on ? 'check-circle' : 'x-circle', 17)}</div>
        <div class="ida-stat__value" style="font-size:18px;">${d.stripe_on ? 'Actif' : 'Inactif'}</div>
        <div class="ida-stat__label">Stripe</div>
        <div class="ida-stat__sub">mode ${esc(d.mode)}</div>
      </div>
      <div class="ida-stat">
        <div class="ida-stat__icon">${icon('refresh', 17)}</div>
        <div class="ida-stat__value" style="font-size:15px;">${d.last_sync ? esc(d.last_sync) : '—'}</div>
        <div class="ida-stat__label">Dernière synchronisation</div>
        <div class="ida-stat__sub">automatique (horaire) + à la demande</div>
      </div>
      <div class="ida-stat">
        <div class="ida-stat__icon">${icon('external-link', 17)}</div>
        <div class="ida-stat__value" style="font-size:18px;"><a href="${esc(d.dashboard)}" target="_blank" rel="noopener">Ouvrir</a></div>
        <div class="ida-stat__label">Dashboard Stripe</div>
        <div class="ida-stat__sub">factures & paiements</div>
      </div>
    </div>

    ${!d.stripe_on ? `
      <div class="ida-card ida-card--pad" style="border-left:3px solid var(--ida-warning);margin-bottom:16px;">
        <strong>Stripe n'est pas configuré.</strong>
        <p class="ida-card__sub" style="margin:4px 0 0;">
          Les clés se définissent dans <code>wp-config.php</code> — jamais en base de données.
        </p>
      </div>` : ''}

    <div class="ida-table-wrap">
      <div class="ida-table-scroll">
        <table class="ida-table">
          <thead><tr><th>Artisan</th><th>Abonnement</th><th class="hide-sm">Statut Stripe</th><th class="hide-sm">Email</th><th></th></tr></thead>
          <tbody>
            ${d.rows.map((r) => `
              <tr data-id="${r.id}">
                <td class="cell-main">${esc(r.title)}</td>
                <td>${badge(plans[r.plan] || r.plan, r.plan)}</td>
                <td class="hide-sm">${r.stripe_status ? badge(r.stripe_status, r.stripe_status === 'active' ? 'publish' : 'pending') : '—'}</td>
                <td class="hide-sm">${esc(r.email || '—')}</td>
                <td style="width:60px;">
                  ${r.stripe_url ? `<a class="ida-icon-btn" href="${esc(r.stripe_url)}" target="_blank" rel="noopener" title="Client Stripe" aria-label="Client Stripe" onclick="event.stopPropagation()">${icon('external-link', 15)}</a>` : ''}
                </td>
              </tr>`).join('')}
          </tbody>
        </table>
      </div>
    </div>
    <p class="ida-card__sub" style="margin-top:10px;">
      L'activation, le renouvellement et la résiliation sont automatiques (retour Checkout, webhook, synchronisation horaire).
      Le bouton « Synchroniser » sert au diagnostic ou pour rattraper un décalage immédiatement.
    </p>

    <h2 style="font-size:15px;margin:22px 0 10px;">Événements Stripe récents</h2>
    ${(d.event_log || []).length ? `
      <div class="ida-table-wrap"><div class="ida-table-scroll">
        <table class="ida-table">
          <thead><tr><th>Date</th><th>Type</th><th>Utilisateur</th><th>Source</th><th>Résultat</th><th class="hide-sm">Détail</th></tr></thead>
          <tbody>
            ${d.event_log.map((ev) => `
              <tr style="cursor:default;">
                <td style="white-space:nowrap;">${esc(ev.date)}</td>
                <td><code style="font-size:11px;">${esc(ev.type)}</code></td>
                <td>#${ev.user}</td>
                <td>${esc(ev.source)}</td>
                <td>${ev.result === 'ok' ? badge('OK', 'publish') : ev.result === 'erreur' ? badge('Erreur', 'refused') : badge('Ignoré', 'draft')}</td>
                <td class="hide-sm" style="color:var(--ida-text-soft);">${esc(ev.detail || '')}</td>
              </tr>`).join('')}
          </tbody>
        </table>
      </div></div>` : '<p class="ida-card__sub">Aucun événement enregistré pour le moment.</p>'}`);

  el.querySelectorAll('tbody tr[data-id]').forEach((tr) =>
    tr.addEventListener('click', () => navigate(`/artisans/${tr.dataset.id}`)));

  const syncBtn = el.querySelector('[data-sync]');
  syncBtn.addEventListener('click', async () => {
    syncBtn.disabled = true;
    syncBtn.textContent = 'Synchronisation…';
    try {
      const r = await api.post('/payments/sync');
      toast(`Synchronisé : ${r.synchronises} compte(s)`);
      viewPayments(el);
    } catch (e) {
      toast(e.message, 'error');
      syncBtn.disabled = false;
      syncBtn.textContent = 'Synchroniser avec Stripe';
    }
  });
}
