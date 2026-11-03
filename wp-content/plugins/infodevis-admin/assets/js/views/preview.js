/**
 * Composant d'aperçu partagé — Desktop / Tablette / Mobile.
 * Affiche le VRAI rendu frontend dans une iframe (endpoint d'aperçu sécurisé).
 * Réutilisable par tous les écrans configurables (carousel, accueil, etc.).
 */
import { icon } from '../icons.js';

const DEVICES = {
  desktop: { label: 'Desktop', w: 0, ic: 'monitor' },
  tablet:  { label: 'Tablette', w: 768, ic: 'tablet' },
  mobile:  { label: 'Mobile', w: 375, ic: 'smartphone' },
};

/** HTML du panneau d'aperçu (à insérer dans la colonne de droite). */
export function previewPanelHtml(title = 'Aperçu en direct') {
  return `
    <div class="ida-preview" data-preview>
      <div class="ida-preview__bar">
        <span class="ida-preview__title">${title}</span>
        <div class="ida-preview__devices" role="tablist">
          ${Object.entries(DEVICES).map(([k, d], i) =>
            `<button type="button" class="ida-preview__dev${i === 0 ? ' is-active' : ''}" data-device="${k}" title="${d.label}" aria-label="${d.label}">${icon(d.ic, 15)}<span>${d.label}</span></button>`).join('')}
        </div>
        <button type="button" class="ida-icon-btn" data-preview-refresh title="Rafraîchir" aria-label="Rafraîchir">${icon('refresh', 15)}</button>
      </div>
      <div class="ida-preview__stage" data-preview-stage>
        <iframe class="ida-preview__frame" data-preview-frame title="Aperçu" referrerpolicy="no-referrer"></iframe>
      </div>
    </div>`;
}

/** Monte le panneau. Retourne { refresh(url?), setUrl(url) }. */
export function mountPreview(root, url) {
  const frame = root.querySelector('[data-preview-frame]');
  const stage = root.querySelector('[data-preview-stage]');
  let current = url;

  const setDevice = (k) => {
    const d = DEVICES[k] || DEVICES.desktop;
    frame.style.width = d.w ? d.w + 'px' : '100%';
    root.querySelectorAll('.ida-preview__dev').forEach((b) => b.classList.toggle('is-active', b.dataset.device === k));
  };
  root.querySelectorAll('.ida-preview__dev').forEach((b) =>
    b.addEventListener('click', () => setDevice(b.dataset.device)));
  root.querySelector('[data-preview-refresh]').addEventListener('click', () => refresh());

  const bust = (u) => u + (u.includes('?') ? '&' : '?') + '_ts=' + Date.now();
  function refresh(newUrl) {
    if (newUrl) current = newUrl;
    frame.src = bust(current);
  }
  setDevice('desktop');
  refresh();
  return { refresh, setUrl: (u) => { current = u; } };
}
