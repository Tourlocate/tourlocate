// 4a — Wikipedia-Verknüpfung: Artikel in der Nähe eines POI finden.
//
// Nutzt die Wikimedia-GeoSearch (als Generator) — key-los und per `origin=*`
// CORS-fähig, also direkt aus dem Browser aufrufbar (kein Proxy nötig). Ein
// einziger Request liefert pro Treffer zugleich Thumbnail (pageimages) und
// Einleitungstext (extracts). Dieses Modul liefert nur Daten; die UI
// (POI-Dialog in map-ui.js) baut daraus einen POI-Link und übernimmt optional
// das Bild. Es gibt KEIN Karten-Overlay und keine klick-fangende Ebene → die
// Antippen-zum-Erstellen-Geste bleibt unberührt (Filter A der Roadmap).
//
// Die Anreicherungs-Strategie (geosearch-Generator + pageimages/extracts,
// jeweils key-los mit origin=*) ist angelehnt an osmapp
// (github.com/zbycz/osmapp, GPL-3.0).

import { getLang } from './map-i18n.js';
import { haversineKm } from './map-utils.js';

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

// Einleitungstext auf eine kurze Vorschau kürzen (an Satz-/Wortgrenze).
function shortenExtract(text, max = 160) {
  const s = (text || '').replace(/\s+/g, ' ').trim();
  if (s.length <= max) return s;
  const cut = s.slice(0, max);
  const lastDot = cut.lastIndexOf('. ');
  if (lastDot > max * 0.5) return cut.slice(0, lastDot + 1);
  return cut.slice(0, cut.lastIndexOf(' ')).trim() + '…';
}

// GeoSearch (Generator): bis zu `limit` Artikel im Umkreis von `radius` m
// (API-Max 10000) um lat/lng, angereichert mit Thumbnail + Kurztext.
// Ergebnis [{title, url, dist, thumb, extract, file}] (dist in Metern), nach
// Entfernung sortiert. thumb/extract/file können null bzw. '' sein. `file` ist
// der Commons-Dateiname des Thumbnails (ohne „File:"-Präfix) für die spätere
// Attribution.
export async function fetchNearbyArticles(lat, lng, { lang = wikiLang(), radius = 10000, limit = 10, thumbSize = 320 } = {}) {
  const url = `https://${lang}.wikipedia.org/w/api.php`
    + '?action=query&format=json&origin=*'
    + `&generator=geosearch&ggscoord=${lat}%7C${lng}&ggsradius=${radius}&ggslimit=${limit}`
    + '&prop=coordinates|pageimages|extracts'
    + `&piprop=thumbnail|name&pithumbsize=${thumbSize}`
    + '&exintro&explaintext&exlimit=20';
  // Der geosearch-Generator liefert vereinzelt eine leere Seite zurück, obwohl
  // es Artikel gibt (Edge-Caching). Ein zweiter Anlauf fängt das ab; bei echt
  // leeren Gegenden (Meer o. Ä.) kostet es nur einen zusätzlichen Request.
  for (let attempt = 0; attempt < 2; attempt++) {
    const res = await fetch(url, { cache: 'no-store' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const data = await res.json();
    const pages = data?.query?.pages ? Object.values(data.query.pages) : [];
    if (pages.length || attempt === 1) {
      return pages.map(pg => {
        const co = pg.coordinates && pg.coordinates[0];
        // Generator reicht die geosearch-Distanz nicht durch → selbst rechnen.
        const dist = co ? haversineKm([[lat, lng], [co.lat, co.lon]]) * 1000 : null;
        return {
          title: pg.title,
          url: wikiArticleUrl(lang, pg.title),
          dist,
          thumb: pg.thumbnail?.source || null,
          extract: shortenExtract(pg.extract),
          file: pg.pageimage || null,
        };
      }).sort((a, b) => (a.dist ?? Infinity) - (b.dist ?? Infinity));
    }
  }
  return [];
}

// HTML (z. B. das Artist-Feld von Commons) auf reinen Text reduzieren.
function stripHtml(html) {
  if (!html) return '';
  const doc = new DOMParser().parseFromString(html, 'text/html');
  return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
}

// Attribution zu einem Commons-Dateinamen holen (Autor + Lizenzkürzel) — ein
// key-loser Request. CC-BY(-SA)-Bilder MÜSSEN mit Namensnennung gezeigt und
// weitergegeben werden (auch im Offline-Export), daher Pflicht beim Übernehmen
// eines Wikipedia-/Commons-Bildes. Gibt immer wenigstens die Commons-Dateiseite
// zurück; schlägt der Abruf fehl, bleibt der Quell-Link als Minimal-Attribution.
export async function fetchImageAttribution(fileName) {
  const commonsFileUrl =
    `https://commons.wikimedia.org/wiki/File:${encodeURIComponent(fileName.replace(/ /g, '_'))}`;
  try {
    const url = 'https://commons.wikimedia.org/w/api.php'
      + '?action=query&format=json&origin=*&prop=imageinfo'
      + '&iiprop=extmetadata|url&iiextmetadatafilter=Artist|LicenseShortName'
      + `&titles=${encodeURIComponent('File:' + fileName)}`;
    const res = await fetch(url, { cache: 'no-store' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const data = await res.json();
    const page = Object.values(data?.query?.pages || {})[0];
    const info = page?.imageinfo?.[0];
    const ext = info?.extmetadata || {};
    const artist = stripHtml(ext.Artist?.value);
    const license = (ext.LicenseShortName?.value || '').trim();
    const text = [artist, license].filter(Boolean).join(' · ');
    return { text: text || 'Wikimedia Commons', url: info?.descriptionurl || commonsFileUrl };
  } catch (_) {
    return { text: 'Wikimedia Commons', url: commonsFileUrl };
  }
}
