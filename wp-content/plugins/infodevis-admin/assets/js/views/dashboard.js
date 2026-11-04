/**
 * Tableau de bord.
 */

import { api, esc } from '../api.js';
import { icon } from '../icons.js';
import { barChart, skeletonRows } from '../ui.js';
import { createThenEdit, store } from '../app.js';
import { toast } from '../ui.js';

export async function viewDashboard(el) {
  el.innerHTML = skeletonRows(7);
  const d = await api.get('/dashboard');

  el.innerHTML = `
    <div class="ida-greeting">
      <h1>Bonjour ${esc(d.greeting.name)} 👋</h1>
      <p>${esc(d.greeting.date)}</p>
    </div>

    <div class="ida-stats">
      ${d.stats.map((s) => `
        <a class="ida-stat" href="${esc(s.link)}">
          <div class="ida-stat__icon">${icon(s.icon, 17)}</div>
          <div class="ida-stat__value">${s.value}</div>
          <div class="ida-stat__label">${esc(s.label)}</div>
          <div class="ida-stat__sub">${esc(s.sub)}</div>
        </a>`).join('')}
    </div>

    <div class="ida-dash-grid">
      <div class="ida-dash-col">
        <div class="ida-card ida-card--pad">
          <h2 class="ida-card__title">${esc(d.chart.title)}</h2>
          ${barChart(d.chart.data, 170)}
        </div>
        <div class="ida-card ida-card--pad">
          <h2 class="ida-card__title">Activité récente</h2>
          ${d.activity.length ? `
            <ul class="ida-activity">
              ${d.activity.map((a) => `
                <li>
                  <span class="dot">${icon(a.icon, 15)}</span>
                  <div class="txt">
                    <strong><a href="${esc(a.link)}" style="color:inherit;">${esc(a.title)}</a></strong>
                    <small>${esc(a.type)} · ${esc(a.status)} · ${esc(a.ago)}</small>
                  </div>
                </li>`).join('')}
            </ul>` : '<p class="ida-card__sub">Aucune activité récente.</p>'}
        </div>
      </div>

      <div class="ida-dash-col">
        <div class="ida-card ida-card--pad">
          <h2 class="ida-card__title">À traiter</h2>
          <ul class="ida-todo">
            ${d.todo.map((t) => `
              <li><a href="${esc(t.link)}">
                <span class="n ${t.count === 0 ? 'is-zero' : ''}">${t.count}</span>
                <span>${esc(t.label)}</span>
                ${icon('chevron-right', 15)}
              </a></li>`).join('')}
          </ul>
        </div>
        <div class="ida-card ida-card--pad">
          <h2 class="ida-card__title">État du système</h2>
          <div class="ida-health" style="display:flex;flex-direction:column;gap:6px;">
            ${d.health.map((h) => {
              const st = h.state || (h.ok ? 'ok' : 'erreur');
              const cls = st === 'ok' ? 'success' : st === 'attention' ? 'warning' : st === 'erreur' ? 'danger' : 'draft';
              const lbl = { ok: 'OK', attention: 'À surveiller', erreur: 'Erreur', inconnu: 'Non vérifié', off: 'Non configuré' }[st] || st;
              return `
              <details style="font-size:13px;">
                <summary style="cursor:pointer;display:flex;align-items:center;gap:8px;">
                  <span class="ida-badge ida-badge--${cls}">${icon(st === 'ok' ? 'check' : st === 'erreur' ? 'x' : 'alert-circle', 12)} ${esc(lbl)}</span>
                  <span>${esc(h.label)}</span>
                </summary>
                <div style="padding:6px 0 4px 26px;color:var(--ida-text-soft);line-height:1.5;">
                  ${esc(h.detail || '')}
                  ${h.help ? `<div style="margin-top:4px;font-size:12px;">💡 ${esc(h.help)}</div>` : ''}
                </div>
              </details>`;
            }).join('')}
          </div>
          <p class="ida-card__sub" style="margin-top:10px;display:flex;gap:10px;align-items:center;">
            ${store.caps && store.caps.idc_run_automations ? `<button class="ida-btn ida-btn--secondary ida-btn--sm" data-check-services>${icon('refresh', 13)} Vérifier les services maintenant</button>` : ''}
            <a href="#/parametres">Détails dans les réglages →</a>
          </p>
        </div>
      </div>
    </div>

    <div class="ida-card ida-card--pad" style="margin-top:16px;">
      <h2 class="ida-card__title">Accès rapides</h2>
      <div class="ida-quick">
        <button class="ida-btn ida-btn--secondary" data-quick="artisan:artisans">${icon('hard-hat', 15)} Ajouter un artisan</button>
        <button class="ida-btn ida-btn--secondary" data-quick="article:articles">${icon('newspaper', 15)} Créer un article</button>
        <button class="ida-btn ida-btn--secondary" data-quick="guide:guides">${icon('book-open', 15)} Créer un guide</button>
        <button class="ida-btn ida-btn--secondary" data-quick="faq:faq">${icon('help-circle', 15)} Créer une FAQ</button>
        <button class="ida-btn ida-btn--secondary" data-quick="demande:demandes">${icon('file-text', 15)} Créer une demande</button>
        <a class="ida-btn ida-btn--secondary" href="#/paiements">${icon('euro', 15)} Voir les abonnements</a>
        <a class="ida-btn ida-btn--secondary" href="#/seo">${icon('trending-up', 15)} Statistiques SEO</a>
      </div>
    </div>`;

  el.querySelectorAll('[data-quick]').forEach((b) => {
    b.addEventListener('click', () => {
      const [type, route] = b.dataset.quick.split(':');
      createThenEdit(type, route);
    });
  });

  // LOT4 : contrôle actif des services (administrateurs) puis rechargement de l'état.
  const checkBtn = el.querySelector('[data-check-services]');
  if (checkBtn) {
    checkBtn.addEventListener('click', async () => {
      checkBtn.disabled = true;
      try {
        const r = await api.post('/services/check', {});
        const ko = Object.entries(r.results || {}).filter(([, v]) => !v.ok).map(([k]) => k);
        toast(ko.length ? `Services en difficulté : ${ko.join(', ')}` : 'Tous les services répondent', ko.length ? 'error' : 'success');
        viewDashboard(el);
      } catch (e) {
        toast(e.message, 'error');
        checkBtn.disabled = false;
      }
    });
  }
}
