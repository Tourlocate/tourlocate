// 4a — Wikipedia-Verknüpfung: Artikel in der Nähe eines POI finden.
//
// Nutzt die Wikimedia-GeoSearch (list=geosearch) — key-los und per
// `origin=*` CORS-fähig, also direkt aus dem Browser aufrufbar (kein Proxy
// nötig). Dieses Modul liefert nur Daten; die UI (POI-Dialog in map-ui.js)
// baut daraus einen POI-Link. Es gibt KEIN Karten-Overlay und keine
// klick-fangende Ebene → die Antippen-zum-Erstellen-Geste bleibt unberührt
// (Filter A der Roadmap), und das Ergebnis ist bloß ein Link im Datenmodell,
// also problemlos exportier-/teilbar (Filter B).

import { getLang } from './map-i18n.js';

// Wikipedias, die zu unseren UI-Sprachen passen; sonst Fallback auf en.
const WIKI_LANGS = new Set(['de', 'en', 'fr', 'es']);

export function wikiLang() {
  const l = getLang();
  return WIKI_LANGS.has(l) ? l : 'en';
}

// Kanonische Artikel-URL: Leerzeichen → Unterstrich, Rest prozent-kodiert.
export function wikiArticleUrl(lang, title) {
  return `https://${lang}.wikipedia.org/wiki/${encodeURIComponent(title.replace(/ /g, '_'))}`;
}

// GeoSearch: bis zu `limit` Artikel im Umkreis von `radius` m (API-Max 10000)
// um lat/lng. Ergebnis [{title, url, dist}] (dist in Metern), von der API
// bereits nach Entfernung sortiert.
export async function fetchNearbyArticles(lat, lng, { lang = wikiLang(), radius = 10000, limit = 10 } = {}) {
  const url = `https://${lang}.wikipedia.org/w/api.php`
    + '?action=query&format=json&origin=*&list=geosearch'
    + `&gscoord=${lat}%7C${lng}&gsradius=${radius}&gslimit=${limit}`;
  // Die WMF-GeoSearch liefert vereinzelt eine leere Trefferliste, obwohl es
  // Artikel gibt (Edge-Caching). Ein zweiter Anlauf fängt das ab; bei echt
  // leeren Gegenden (Meer o. Ä.) kostet es nur einen zusätzlichen Request.
  for (let attempt = 0; attempt < 2; attempt++) {
    const res = await fetch(url, { cache: 'no-store' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const data = await res.json();
    const hits = data?.query?.geosearch || [];
    if (hits.length || attempt === 1) {
      return hits.map(h => ({ title: h.title, url: wikiArticleUrl(lang, h.title), dist: h.dist }));
    }
  }
  return [];
}
