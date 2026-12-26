// 4c — „Orte in der Nähe" über Overpass (OSM). Findet benannte OSM-Objekte einer
// Kategorie (oder eines frei eingegebenen Tags) um einen Punkt bzw. im sichtbaren
// Kartenausschnitt und liefert sie als Daten; die UI (map-overpass-ui.js) macht
// daraus wählbare Treffer, die als POI übernommen werden — inkl. `wikipedia`/
// `wikidata`-Tags, die OSM „gratis mitliefert".
//
// Reines Daten-Modul (kein Karten-Overlay, keine klick-fangende Ebene). Der
// Overpass-Endpunkt ist admin-konfigurierbar (öffentliche Instanzen sind oft
// überlastet) — die URL kommt aus den Integrationen, nicht hartkodiert.
//
// Overpass-QL-Doku: https://wiki.openstreetmap.org/wiki/Overpass_API

import { haversineKm } from './map-utils.js';
import { wikiArticleUrl, wikiLang } from './map-wikipedia.js';

// Die kuratierten Kategorien sind nach overpass-presets.js gewandert (iD-
// Schema-angelehnt, mehrsprachig + Icons). Dieses Modul kümmert sich nur noch um
// Query-Aufbau, Abruf und die freie Tag-Eingabe.

// Freie Eingabe „key=value" oder „key" → sicheres Filterfragment, sonst null.
// Streng validiert (nur [A-Za-z0-9_:-] bzw. Leerzeichen im Wert), damit nichts
// in die Overpass-QL injiziert werden kann.
export function freeTagFilter(input) {
  const s = (input || '').trim();
  if (!s) return null;
  const kv = s.match(/^([A-Za-z][A-Za-z0-9_:]*)\s*=\s*([A-Za-z0-9_:\- ]+)$/);
  if (kv) return `["${kv[1]}"="${kv[2].trim()}"]`;
  const k = s.match(/^([A-Za-z][A-Za-z0-9_:]*)$/);
  if (k) return `["${k[1]}"]`;
  return null;
}

// Freitext (Name/Marke/Betreiber) → sicheres Overpass-Filterfragment, das Objekte
// findet, deren name/brand/operator den Text (wörtlich, case-insensitiv) enthält —
// z. B. „Edeka". Regex-Sonderzeichen werden escaped (→ wörtliche Suche), `"`/`\`
// entfernt, damit nichts in die QL injiziert werden kann. Ab 2 Zeichen.
export function nameBrandFilter(input) {
  const s = (input || '').trim();
  if (s.length < 2) return null;
  const esc = s.replace(/["\\]/g, '').replace(/[.*+?^${}()|[\]]/g, '\\$&');
  if (!esc) return null;
  return `[~"^(name|brand|operator)$"~"${esc}",i]`;
}

// `wikipedia`-Tag (z. B. „de:Kölner Dom") → Artikel-URL. Ohne Sprachpräfix die
// aktuelle UI-Sprache annehmen.
function wikiUrlFromTag(tag) {
  if (!tag) return '';
  const m = tag.match(/^([a-z-]{2,})\s*:\s*(.+)$/i);
  if (m) return wikiArticleUrl(m[1].toLowerCase(), m[2].trim());
  return wikiArticleUrl(wikiLang(), tag);
}

// Overpass-QL: benannte/alle Treffer eines Filters um einen Punkt (around) …
function queryAround(filter, lat, lng, radius, limit) {
  return `[out:json][timeout:25];(nwr(around:${radius},${lat},${lng})${filter};);out center tags ${limit};`;
}
// … bzw. in einer Bounding-Box (für den Karten-Ausschnitt).
function queryBbox(filter, s, w, n, e, limit) {
  return `[out:json][timeout:25];(nwr(${s},${w},${n},${e})${filter};);out center tags ${limit};`;
}

// Öffentliche Overpass-Instanzen als Netz UNTER dem admin-konfigurierten Endpunkt.
// Bewusst nur EU, key-los, weltweite Daten, CORS-fähig (vgl. osmapp, das ebenso
// über mehrere Instanzen ausweicht — der russische maps.vk.com bleibt bewusst
// draußen). Reihenfolge: zuerst der Admin-Endpunkt (z. B. eine eigene Instanz),
// dann diese hier.
// Reihenfolge wie bei osmapp: die SCHNELLE, ratenlimit-freie Instanz zuerst —
// overpass-api.de (Referenz) ist chronisch überlastet und wäre sonst der
// Flaschenhals (wir springen nur bei FEHLERN weiter, nicht bei Langsamkeit).
const OVERPASS_FALLBACKS = [
  'https://overpass.private.coffee/api/interpreter', // Private.coffee, EU, key-los, ohne Rate-Limit (schnell)
  'https://overpass.osm.ch/api/interpreter',         // SOSM, Schweiz/EU, key-los, CORS (geprüft)
  'https://overpass-api.de/api/interpreter',         // FOSSGIS, Deutschland/EU (Referenz, oft überlastet)
];

// Geordnete, deduplizierte Endpunktliste. Hat der Admin eine eigene Liste gesetzt
// (explicit), gilt genau diese (transparente, mehrstufige Abfolge). Sonst: der
// Einzel-Endpunkt (falls gesetzt) zuerst, dann die eingebauten EU-Instanzen.
function overpassEndpoints(primary, explicit) {
  const list = [];
  const add = (u) => { const v = (u || '').trim(); if (v && /^https:\/\//i.test(v) && !list.includes(v)) list.push(v); };
  if (Array.isArray(explicit) && explicit.length) { explicit.forEach(add); if (list.length) return list; }
  add(primary);
  OVERPASS_FALLBACKS.forEach(add);
  return list;
}

// Ein Fehler, bei dem es sich lohnt, die nächste Instanz zu probieren. NUR ein
// echtes HTTP 400 (Bad Request = fehlerhafte Overpass-Query) ist auf JEDER Instanz
// gleich → nicht wiederholen. Alles andere (403/404/406/408/429, 5xx, Netzwerk-
// oder Parse-Fehler) ist instanz-spezifisch → nächste Instanz versuchen. Früher
// galten ALLE 4xx als nicht-retrybar — ein 406 (das z. B. overpass-api.de liefert)
// brach dadurch sofort ab, ohne eine andere Instanz zu probieren, und ein 4xx
// erscheint nicht als Konsolenfehler → „ganz schnell nicht erreichbar, nichts im Log".
function overpassRetryable(err) {
  if (err && err.name === 'AbortError') return false; // Nutzer hat abgebrochen → nicht weiterprobieren
  const s = err && err.status;
  if (s === 400) return false; // echter Query-Fehler → auf jeder Instanz gleich
  return true; // 403/404/406/408/429/5xx/Netz/Parse → nächste Instanz
}

async function postOverpass(url, query, signal) {
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'data=' + encodeURIComponent(query),
    signal,
  });
  if (!res.ok) { const e = new Error(`HTTP ${res.status}`); e.status = res.status; throw e; }
  const data = await res.json(); // wirft bei HTML-Fehlerseite → als retrybar behandelt
  return Array.isArray(data.elements) ? data.elements : [];
}

// POST an Overpass mit Failover: Admin-Endpunkt → öffentliche EU-Instanzen. Bei
// Überlastung/Fehler automatisch die nächste Instanz, damit „nicht erreichbar"
// praktisch verschwindet (wie bei osmapp). Query als `data`-Formfeld (POST umgeht
// URL-Längenlimits).
async function runOverpass(url, query, explicit, signal) {
  const endpoints = overpassEndpoints(url, explicit);
  let lastErr;
  for (let i = 0; i < endpoints.length; i++) {
    try {
      return await postOverpass(endpoints[i], query, signal);
    } catch (e) {
      lastErr = e;
      // Sichtbar machen, welche Instanz warum ausfiel (ein HTTP-4xx taucht sonst
      // NICHT als Konsolenfehler auf → wirkte wie „testet gar nicht").
      if (!(e && e.name === 'AbortError')) {
        console.warn('[Overpass]', endpoints[i], '→', e && (e.status ? 'HTTP ' + e.status : (e.name || e.message || e)));
      }
      if (i < endpoints.length - 1 && overpassRetryable(e)) continue; // nächste Instanz
      throw e;
    }
  }
  throw lastErr;
}

// Overpass-Elemente → einheitliche Treffer. Ways/Relationen haben keine eigene
// Koordinate → `center` (von `out center`). Nach Entfernung zum Bezugspunkt
// sortiert (dist in Metern).
//
// WICHTIG: Viele tour-relevante Objekte haben KEINEN `name`-Tag (Defibrillatoren,
// Bänke, Trinkwasser …). Früher wurden die verworfen → „findet nichts". Jetzt
// bekommen unbenannte Treffer den `fallbackName` der Kategorie (z. B.
// „Defibrillator"), optional ergänzt um ein Unterscheidungsmerkmal aus den Tags.
// Nur wenn gar kein Name ableitbar ist, wird verworfen.
function detailSuffix(tags) {
  const d = tags['defibrillator:location'] || tags.operator
    || [tags['addr:street'], tags['addr:housenumber']].filter(Boolean).join(' ')
    || tags.ref || '';
  return d ? ` – ${d}` : '';
}
function normalize(elements, originLat, originLng, fallbackName = '') {
  return elements.map(el => {
    const lat = el.lat != null ? el.lat : (el.center && el.center.lat);
    const lng = el.lon != null ? el.lon : (el.center && el.center.lon);
    if (lat == null || lng == null) return null;
    const tags = el.tags || {};
    const name = tags.name || (fallbackName ? fallbackName + detailSuffix(tags) : '');
    if (!name) return null;
    const dist = (originLat != null && originLng != null)
      ? haversineKm([[originLat, originLng], [lat, lng]]) * 1000 : null;
    return {
      id: `${el.type}/${el.id}`,
      lat, lng,
      name,
      unnamed: !tags.name,
      tags,
      wikipedia: wikiUrlFromTag(tags.wikipedia),
      wikidata: tags.wikidata || '',
      dist,
    };
  }).filter(Boolean)
    .sort((a, b) => (a.dist ?? Infinity) - (b.dist ?? Infinity));
}

// Treffer im Umkreis `radius` m um einen Punkt (für die POI-Dialog-Aktion).
// `endpoints` = optionale admin-definierte Endpunktliste (Failover-Abfolge).
export async function fetchNearby(url, lat, lng, { filter, radius = 1200, limit = 40, fallbackName = '', endpoints, signal } = {}) {
  return normalize(await runOverpass(url, queryAround(filter, lat, lng, radius, limit), endpoints, signal), lat, lng, fallbackName);
}

// Treffer im sichtbaren Kartenausschnitt (für den Karten-Button „Orte entdecken").
// limit = Overpass-Ausgabegrenze; höher findet mehr (die Marker werden geclustert),
// admin-konfigurierbar. Default großzügig, damit nicht wie früher bei 80 Schluss ist.
// `endpoints` = optionale admin-definierte Endpunktliste (Failover-Abfolge).
export async function fetchInBounds(url, bounds, { filter, limit = 500, fallbackName = '', endpoints, signal } = {}) {
  limit = (Number.isFinite(limit) && limit > 0) ? Math.floor(limit) : 500;
  const els = await runOverpass(
    url, queryBbox(filter, bounds.getSouth(), bounds.getWest(), bounds.getNorth(), bounds.getEast(), limit), endpoints, signal);
  const c = bounds.getCenter();
  return normalize(els, c.lat, c.lng, fallbackName);
}
