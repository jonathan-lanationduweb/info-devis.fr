/**
 * Hubs de navigation simplifiée.
 *  - viewContenus : « Pages & contenus » (onglets Pages/Articles/Guides/FAQ/Réalisations).
 *    Chaque onglet garde sa VRAIE source WordPress (aucune fusion de données).
 *  - viewApparence : « Apparence du site » — n'affiche que des destinations RÉELLES
 *    (aucun faux bouton).
 */
import { esc } from '../api.js';
import { icon } from '../icons.js';
import { pageHead } from '../ui.js';
import { navigate } from '../app.js';
import { viewList } from './content.js';

const CFG = window.IDA;

const CONTENT_TABS = [
  ['pages', 'Pages', 'page'],
  ['articles', 'Articles', 'article'],
  ['guides', 'Guides', 'guide'],
  ['faq', 'FAQ', 'faq'],
  ['realisations', 'Réalisations', 'realisation'],
];

export function viewContenus(el, params = {}) {
  const active = CONTENT_TABS.find((t) => t[0] === (params.tab || 'pages')) || CONTENT_TABS[0];
  el.innerHTML = `
    <h1 style="font-size:20px;font-weight:800;margin:0 0 12px;">Pages & contenus</h1>
    <div class="ida-tabs" data-tabs>
      ${CONTENT_TABS.map((t) => `<button type="button" class="${t[0] === active[0] ? 'is-active' : ''}" data-tab="${t[0]}">${esc(t[1])}</button>`).join('')}
    </div>
    <div data-sub></div>`;
  el.querySelectorAll('[data-tabs] button').forEach((b) =>
    b.addEventListener('click', () => navigate('/contenus/' + b.dataset.tab)));
  viewList(el.querySelector('[data-sub]'), active[2], {});
}

/** Carte d'un hub. dest = {href} (nouvel onglet) ou {route} (interne). */
function hubCard(ic, title, desc, dest) {
  const open = dest.href
    ? `<a class="ida-btn ida-btn--ghost" href="${esc(dest.href)}" target="_blank" rel="noopener">${icon('external-link', 14)} Ouvrir</a>`
    : `<button class="ida-btn ida-btn--ghost" data-route="${esc(dest.route)}" type="button">Ouvrir</button>`;
  return `
    <div class="ida-card ida-card--pad ida-hub-card">
      <div class="ida-hub-card__icon">${icon(ic, 20)}</div>
      <div class="ida-hub-card__body">
        <h3>${esc(title)}</h3>
        <p>${esc(desc)}</p>
      </div>
      <div class="ida-hub-card__action">${open}</div>
    </div>`;
}

export function viewApparence(el) {
  el.innerHTML = pageHead({
    title: 'Apparence du site',
    sub: "Réglages visuels globaux d'InfoDevis. Les outils WordPress natifs restent utilisés pour les menus et l'identité.",
  }) + `
    <div class="ida-hub-grid">
      ${hubCard('layout-grid', "Page d'accueil", 'Sections, textes, images et métiers mis en avant.', { route: '/site/accueil' })}
      ${hubCard('wrench', 'Métiers mis en avant', "Le carousel de l'accueil (composition des métiers).", { route: '/site/carousel' })}
      ${hubCard('link', 'Menus de navigation', "Ordre et liens de l'en-tête et du pied de page.", { href: CFG.adminUrl + 'nav-menus.php?classic=1' })}
      ${hubCard('image', 'Identité & logo', 'Titre du site, logo et favicon.', { href: CFG.adminUrl + 'customize.php?autofocus%5Bsection%5D=title_tagline' })}
      ${hubCard('trending-up', 'Référencement (SEO)', 'Titres, descriptions et indexation des pages.', { route: '/seo' })}
    </div>
    <p class="ida-card__sub" style="margin-top:16px;">
      Des éditeurs dédiés d'en-tête et de pied de page seront ajoutés ultérieurement. En attendant, la mise en page globale se gère via les menus et l'identité ci-dessus.
    </p>`;
  el.querySelectorAll('[data-route]').forEach((b) =>
    b.addEventListener('click', () => navigate(b.dataset.route)));
}
