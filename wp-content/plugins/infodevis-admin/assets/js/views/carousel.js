/**
 * Éditeur « Carousel métiers » de l'accueil.
 * COMPOSITION des métiers réels (taxonomie) : sélection + ordre + réglages
 * + overrides d'apparence (édités dans l'écran Métiers). Aperçu live du vrai
 * rendu frontend. Aucune duplication des métiers.
 */
import { api, esc } from '../api.js';
import { icon } from '../icons.js';
import { pageHead, field, input, textarea, switchInput, toast, skeletonRows, confirmModal } from '../ui.js';
import { navigate } from '../app.js';
import { previewPanelHtml, mountPreview } from './preview.js';

const CFG = window.IDA;
const num = (name, value, min, max, step) => input(name, value, `type="number" min="${min}" max="${max}" step="${step || 1}" style="width:90px"`);

export async function viewCarousel(el) {
  const token = (viewCarousel._t = {}); // anti-course : une navigation ultérieure supersède celle-ci
  el.innerHTML = pageHead({ title: 'Carousel métiers', sub: "Composition des métiers réels affichés sur l'accueil — jamais une copie." }) + skeletonRows(4);
  const d = await api.get('/home/carousel');
  if (viewCarousel._t !== token || !el.isConnected) { return; } // rendu obsolète
  const s = d.settings;
  const state = { metiers: Array.isArray(s.metiers) ? s.metiers.slice() : [] }; // slugs ordonnés
  const byslug = Object.fromEntries((d.available || []).map((m) => [m.slug, m]));

  el.querySelectorAll('.ida-skeleton').forEach((x) => x.remove());
  el.insertAdjacentHTML('beforeend', `
    <div class="ida-editor-split">
      <div>
        <div class="ida-card ida-card--pad" style="margin-bottom:16px;">
          <label style="display:flex;align-items:center;gap:10px;font-weight:600;">
            ${switchInput('active', !!Number(s.active), 'Activer le carousel sur l\'accueil')}
          </label>
          <p class="ida-card__sub" style="margin:6px 0 0;">Désactivé, l'accueil garde sa grille « Nos expertises ».</p>
        </div>

        <div class="ida-card ida-card--pad" style="margin-bottom:16px;">
          <h2 class="ida-card__title">Section</h2>
          <div data-form-section>
            ${field('Surtitre', input('kicker', s.kicker))}
            ${field('Titre', input('title', s.title))}
            ${field('Sous-titre', textarea('subtitle', s.subtitle, 2))}
            ${field('Libellé du bouton', input('cta_label', s.cta_label))}
            ${field('Lien du bouton', input('cta_url', s.cta_url))}
          </div>
        </div>

        <div class="ida-card ida-card--pad" style="margin-bottom:16px;">
          <h2 class="ida-card__title">Métiers affichés</h2>
          <p class="ida-card__sub" style="margin:0 0 8px;">Vide = tous les métiers éligibles (visibilité « carousel »), dans l'ordre défini dans Métiers.</p>
          <div class="ida-comp-list" data-comp></div>
          <div style="display:flex;gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap;">
            <select class="ida-input" data-add style="max-width:260px;"></select>
            <button class="ida-btn ida-btn--ghost" data-add-btn type="button">${icon('plus', 14)} Ajouter</button>
          </div>
        </div>

        <div class="ida-card ida-card--pad" style="margin-bottom:16px;">
          <h2 class="ida-card__title">Réglages d'affichage</h2>
          <div data-form-display class="ida-form-grid">
            ${field('Cartes desktop', num('cards_desktop', s.cards_desktop, 1, 8))}
            ${field('Cartes tablette', num('cards_tablet', s.cards_tablet, 1, 6))}
            ${field('Cartes mobile', num('cards_mobile', s.cards_mobile, 1, 4))}
            ${field('Espacement (px)', num('gap', s.gap, 0, 80))}
            ${field('Vitesse autoplay (ms)', num('autoplay_speed', s.autoplay_speed, 1000, 20000, 500))}
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:16px;margin-top:10px;">
            ${switchInput('arrows', !!Number(s.arrows), 'Flèches')}
            ${switchInput('pagination', !!Number(s.pagination), 'Pagination')}
            ${switchInput('autoplay', !!Number(s.autoplay), 'Autoplay')}
            ${switchInput('loop', !!Number(s.loop), 'Boucle')}
            ${switchInput('swipe', !!Number(s.swipe), 'Swipe mobile')}
          </div>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button class="ida-btn ida-btn--primary" data-save type="button">Enregistrer</button>
          <button class="ida-btn" data-preview-btn type="button">${icon('eye', 14)} Aperçu (non enregistré)</button>
          <button class="ida-btn ida-btn--ghost" data-reset type="button">Restaurer les valeurs par défaut</button>
        </div>
      </div>

      <div>${previewPanelHtml('Aperçu en direct')}</div>
    </div>`);

  const previewUrl = CFG.homeUrl + '?idc_admin_preview=carousel';
  const preview = mountPreview(el.querySelector('[data-preview]'), previewUrl);

  /* ── Composition : rendu de la liste ordonnée ── */
  const compEl = el.querySelector('[data-comp]');
  const addSel = el.querySelector('[data-add]');
  function renderComp() {
    if (!state.metiers.length) {
      compEl.innerHTML = `<p class="ida-card__sub" style="margin:0;">Aucune sélection : tous les métiers éligibles seront affichés automatiquement.</p>`;
    } else {
      compEl.innerHTML = state.metiers.map((slug, i) => {
        const m = byslug[slug] || { name: slug, carousel_visible: true };
        return `<div class="ida-comp-row" draggable="true" data-slug="${esc(slug)}" data-i="${i}">
          <span class="ida-comp-row__grip">${icon('grip-vertical', 16)}</span>
          <span class="ida-comp-row__name">${esc(m.name)}${m.carousel_visible ? '' : ' <span class="ida-comp-row__badge">(masqué du carousel)</span>'}</span>
          <button class="ida-icon-btn" data-up="${i}" title="Monter" ${i === 0 ? 'disabled' : ''}>${icon('chevron-up', 15)}</button>
          <button class="ida-icon-btn" data-down="${i}" title="Descendre" ${i === state.metiers.length - 1 ? 'disabled' : ''}>${icon('chevron-down', 15)}</button>
          <button class="ida-icon-btn" data-edit="${esc(slug)}" title="Personnaliser (apparence accueil)">${icon('image', 15)}</button>
          <button class="ida-icon-btn" data-remove="${i}" title="Retirer">${icon('trash', 15)}</button>
        </div>`;
      }).join('');
    }
    // Sélecteur d'ajout : métiers non déjà sélectionnés.
    const remaining = (d.available || []).filter((m) => !state.metiers.includes(m.slug));
    addSel.innerHTML = remaining.length
      ? '<option value="">Ajouter un métier…</option>' + remaining.map((m) => `<option value="${esc(m.slug)}">${esc(m.name)}${m.carousel_visible ? '' : ' (masqué carousel)'}</option>`).join('')
      : '<option value="">Tous les métiers sont déjà ajoutés</option>';
    bindComp();
  }
  function bindComp() {
    compEl.querySelectorAll('[data-up]').forEach((b) => b.addEventListener('click', () => { const i = +b.dataset.up; [state.metiers[i - 1], state.metiers[i]] = [state.metiers[i], state.metiers[i - 1]]; renderComp(); }));
    compEl.querySelectorAll('[data-down]').forEach((b) => b.addEventListener('click', () => { const i = +b.dataset.down; [state.metiers[i + 1], state.metiers[i]] = [state.metiers[i], state.metiers[i + 1]]; renderComp(); }));
    compEl.querySelectorAll('[data-remove]').forEach((b) => b.addEventListener('click', () => { state.metiers.splice(+b.dataset.remove, 1); renderComp(); }));
    compEl.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => navigate('/metiers')));
    // Drag & drop natif
    let from = null;
    compEl.querySelectorAll('.ida-comp-row').forEach((row) => {
      row.addEventListener('dragstart', () => { from = +row.dataset.i; row.classList.add('dragging'); });
      row.addEventListener('dragend', () => row.classList.remove('dragging'));
      row.addEventListener('dragover', (e) => e.preventDefault());
      row.addEventListener('drop', (e) => { e.preventDefault(); const to = +row.dataset.i; if (from === null || from === to) return; const [m] = state.metiers.splice(from, 1); state.metiers.splice(to, 0, m); from = null; renderComp(); });
    });
  }
  el.querySelector('[data-add-btn]').addEventListener('click', () => {
    const v = addSel.value;
    if (v && !state.metiers.includes(v)) { state.metiers.push(v); renderComp(); }
  });
  renderComp();

  /* ── Collecte des réglages du formulaire ── */
  function collect() {
    const out = { metiers: state.metiers };
    el.querySelectorAll('[data-form-section] input, [data-form-section] textarea, [data-form-display] input').forEach((f) => { out[f.name] = f.value; });
    ['active', 'arrows', 'pagination', 'autoplay', 'loop', 'swipe'].forEach((k) => {
      const cb = el.querySelector(`input[name="${k}"]`); if (cb) out[k] = cb.checked ? 1 : 0;
    });
    ['cards_desktop', 'cards_tablet', 'cards_mobile', 'gap', 'autoplay_speed'].forEach((k) => { out[k] = Number(out[k] || 0); });
    return out;
  }

  el.querySelector('[data-save]').addEventListener('click', async (e) => {
    const btn = e.currentTarget; btn.disabled = true;
    try { await api.post('/home/carousel', collect()); toast('Carousel enregistré'); preview.refresh(); }
    catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
  });
  el.querySelector('[data-preview-btn]').addEventListener('click', async (e) => {
    const btn = e.currentTarget; btn.disabled = true;
    try { await api.post('/home/carousel', { ...collect(), preview: 1 }); preview.refresh(); toast('Aperçu mis à jour (non enregistré)'); }
    catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
  });
  el.querySelector('[data-reset]').addEventListener('click', async () => {
    if (!(await confirmModal({ title: 'Restaurer les valeurs par défaut ?', message: 'Les réglages du carousel seront réinitialisés.', danger: true }))) return;
    try { await api.post('/home/carousel', { ...d.defaults, active: 0 }); toast('Réglages restaurés'); viewCarousel(el); }
    catch (err) { toast(err.message, 'error'); }
  });
}
