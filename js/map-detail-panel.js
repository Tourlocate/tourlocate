// Detail-Panel (osmapp-angelehnt): zeigt zu einem angeklickten OSM-Objekt mehr als
// das kleine Erkunden-Popup — aufbereitete Tags (Adresse, Öffnungszeiten, Kontakt …)
// und ein Foto/Einleitung aus Wikipedia. Desktop: Seitenpanel rechts; mobil:
// Bottom-Sheet. „Zur Tour hinzufügen" übernimmt das Objekt als Station.
//
// Stufe 1 (dieses Modul): kuratierte Tag-Liste + Wikipedia-Foto/-Auszug bzw. das
// `image`-Tag. Stufe 2 (später): Panoramax-Straßenfoto in der Nähe, Wikidata-Fakten.
//
// Reines DOM/Overlay (kein Karten-Layer) → die Antipp-zum-Erstellen-Geste und die
// „OSM interaktiv"-Klicklogik bleiben unberührt.

import { t, getLang } from './map-i18n.js';
import { wikiArticleUrl, wikiLang } from './map-wikipedia.js';

const PANEL_ID = 'tl-detail-panel';

// „rollstuhlgerecht"-Werte übersetzen (sonst der Rohwert).
const WHEELCHAIR = {
  de: { yes: 'rollstuhlgerecht', limited: 'eingeschränkt rollstuhlgerecht', no: 'nicht rollstuhlgerecht' },
  en: { yes: 'wheelchair accessible', limited: 'partly accessible', no: 'not accessible' },
  fr: { yes: 'accessible en fauteuil', limited: 'partiellement accessible', no: 'non accessible' },
  es: { yes: 'accesible en silla', limited: 'parcialmente accesible', no: 'no accesible' },
};

// Kuratierte Tags → Zeilen [{icon, value, href}]. Nur vorhandene Werte.
function formatTags(tags, lang) {
  const rows = [];
  const push = (icon, value, href) => { if (value) rows.push({ icon, value, href: href || '' }); };

  const street = [tags['addr:street'], tags['addr:housenumber']].filter(Boolean).join(' ');
  const city = [tags['addr:postcode'], tags['addr:city']].filter(Boolean).join(' ');
  push('📍', [street, city].filter(Boolean).join(', '));
  push('🕒', tags.opening_hours && tags.opening_hours.replace(/;\s*/g, '; '));
  const web = tags.website || tags['contact:website'] || tags.url;
  if (web && /^https?:\/\//i.test(web)) push('🌐', web.replace(/^https?:\/\//, '').replace(/\/$/, ''), web);
  push('☎', tags.phone || tags['contact:phone']);
  const mail = tags.email || tags['contact:email'];
  push('✉', mail, mail ? 'mailto:' + mail : '');
  push('🍽', tags.cuisine && tags.cuisine.replace(/;/g, ', '));
  if (tags.wheelchair) push('♿', (WHEELCHAIR[lang] || WHEELCHAIR.de)[tags.wheelchair] || tags.wheelchair);
  push('🏢', tags.operator);
  push('📝', tags.description);
  return rows;
}

// Wikipedia-Zusammenfassung (Thumbnail + Einleitung) zu EINEM Artikel über die
// REST-Summary-API (key-los, CORS). `wpTag` z. B. „de:Freiburger Münster".
async function fetchWikiSummary(wpTag) {
  const m = (wpTag || '').match(/^([a-z-]{2,})\s*:\s*(.+)$/i);
  const lang = m ? m[1].toLowerCase() : wikiLang();
  const title = (m ? m[2] : wpTag).trim();
  if (!title) return null;
  const url = `https://${lang}.wikipedia.org/api/rest_v1/page/summary/${encodeURIComponent(title.replace(/ /g, '_'))}`;
  const res = await fetch(url);
  if (!res.ok) throw new Error('HTTP ' + res.status);
  const d = await res.json();
  return {
    extract: (d.extract || '').trim(),
    thumb: (d.thumbnail && d.thumbnail.source) || '',
    url: (d.content_urls && d.content_urls.desktop && d.content_urls.desktop.page) || wikiArticleUrl(lang, title),
  };
}

export function closeDetailPanel() {
  document.getElementById(PANEL_ID)?.remove();
}

// data = { lat, lng, title, category, tags, osm:{type,id}|null, onAdd }
export function openDetailPanel(map, data) {
  closeDetailPanel();
  const lang = getLang();
  const tags = data.tags || {};

  const panel = document.createElement('aside');
  panel.id = PANEL_ID;
  panel.className = 'tl-detail';

  // Kopf: Titel + Schließen
  const head = document.createElement('div');
  head.className = 'tl-detail-head';
  const h = document.createElement('div');
  h.className = 'tl-detail-title';
  h.textContent = data.title || tags.name || t('osmiObject');
  const close = document.createElement('button');
  close.type = 'button'; close.className = 'tl-detail-close';
  close.setAttribute('aria-label', '×'); close.textContent = '×';
  close.onclick = closeDetailPanel;
  head.append(h, close);
  panel.appendChild(head);

  if (data.category) {
    const cat = document.createElement('div');
    cat.className = 'tl-detail-cat'; cat.textContent = data.category;
    panel.appendChild(cat);
  }

  // Foto + Einleitung (asynchron gefüllt)
  const media = document.createElement('div');
  media.className = 'tl-detail-media';
  panel.appendChild(media);

  // Tag-Liste
  const rows = formatTags(tags, lang);
  if (rows.length) {
    const ul = document.createElement('ul');
    ul.className = 'tl-detail-tags';
    rows.forEach(r => {
      const li = document.createElement('li');
      const ic = document.createElement('span');
      ic.className = 'tl-detail-ic'; ic.textContent = r.icon;
      li.appendChild(ic);
      if (r.href) {
        const a = document.createElement('a');
        a.href = r.href; a.target = '_blank'; a.rel = 'noopener'; a.textContent = r.value;
        li.appendChild(a);
      } else {
        const s = document.createElement('span'); s.textContent = r.value; li.appendChild(s);
      }
      ul.appendChild(li);
    });
    panel.appendChild(ul);
  }

  // Fußzeile: „Zur Tour hinzufügen" + OSM-Link
  const foot = document.createElement('div');
  foot.className = 'tl-detail-foot';
  const add = document.createElement('button');
  add.type = 'button'; add.className = 'tl-detail-add'; add.textContent = t('osmiAddToTour');
  add.onclick = () => { if (typeof data.onAdd === 'function') data.onAdd(); closeDetailPanel(); };
  foot.appendChild(add);
  if (data.osm) {
    const osmLink = document.createElement('a');
    osmLink.className = 'tl-detail-osm';
    osmLink.href = `https://www.openstreetmap.org/${data.osm.type}/${data.osm.id}`;
    osmLink.target = '_blank'; osmLink.rel = 'noopener'; osmLink.textContent = 'OSM';
    foot.appendChild(osmLink);
  }
  panel.appendChild(foot);

  document.body.appendChild(panel);

  // --- Medien laden: Wikipedia-Foto/-Auszug, sonst image-Tag -----------------
  const renderPhoto = (src, href, credit) => {
    media.textContent = '';
    const a = document.createElement('a');
    a.href = href || src; a.target = '_blank'; a.rel = 'noopener';
    const img = document.createElement('img');
    img.className = 'tl-detail-img'; img.loading = 'lazy'; img.alt = data.title || '';
    img.src = src;
    img.onerror = () => { media.textContent = ''; };
    a.appendChild(img); media.appendChild(a);
    if (credit) {
      const c = document.createElement('div');
      c.className = 'tl-detail-credit'; c.textContent = credit;
      media.appendChild(c);
    }
  };
  const renderExtract = (text, href) => {
    if (!text) return;
    const p = document.createElement('p');
    p.className = 'tl-detail-extract'; p.textContent = text;
    if (href) {
      const a = document.createElement('a');
      a.href = href; a.target = '_blank'; a.rel = 'noopener'; a.textContent = ' › Wikipedia';
      a.className = 'tl-detail-wplink';
      p.appendChild(a);
    }
    media.appendChild(p);
  };

  if (tags.wikipedia) {
    fetchWikiSummary(tags.wikipedia).then(s => {
      if (!s) return;
      if (s.thumb) renderPhoto(s.thumb, s.url, '📖 Wikipedia');
      renderExtract(s.extract, s.url);
    }).catch(() => { /* ohne Foto/Auszug */ });
  } else if (tags.image && /^https?:\/\//i.test(tags.image)) {
    renderPhoto(tags.image, tags.image, '');
  }
}
