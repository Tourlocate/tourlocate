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

// Kuratierte Kategorien: Label-Schlüssel (i18n) + Overpass-Filterfragment. Die
// Filter sind von UNS vorgegeben (vertrauenswürdig) → direkt in die Query. Freie
// Nutzereingaben laufen dagegen über freeTagFilter() (strikt validiert).
export const OVERPASS_CATEGORIES = [
  { key: 'attraction', i18n: 'ovpCatAttraction', filter: '["tourism"="attraction"]' },
  { key: 'museum',     i18n: 'ovpCatMuseum',     filter: '["tourism"="museum"]' },
  { key: 'viewpoint',  i18n: 'ovpCatViewpoint',  filter: '["tourism"="viewpoint"]' },
  { key: 'historic',   i18n: 'ovpCatHistoric',   filter: '["historic"]' },
  { key: 'artwork',    i18n: 'ovpCatArtwork',    filter: '["tourism"="artwork"]' },
  { key: 'food',       i18n: 'ovpCatFood',       filter: '["amenity"~"^(restaurant|cafe|bar|pub|fast_food|biergarten)$"]' },
  { key: 'lodging',    i18n: 'ovpCatLodging',    filter: '["tourism"~"^(hotel|guest_house|hostel|chalet|camp_site)$"]' },
  { key: 'nature',     i18n: 'ovpCatNature',     filter: '["leisure"~"^(park|garden|nature_reserve)$"]' },
];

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

// POST an den (admin-konfigurierten) Overpass-Endpunkt. Overpass erwartet die
// Query als `data`-Formfeld; POST umgeht URL-Längenlimits.
async function runOverpass(url, query) {
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'data=' + encodeURIComponent(query),
  });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  return Array.isArray(data.elements) ? data.elements : [];
}

// Overpass-Elemente → einheitliche Treffer. Ways/Relationen haben keine eigene
// Koordinate → `center` (von `out center`). Nur BENANNTE Objekte (ohne Namen als
// POI nutzlos). Nach Entfernung zum Bezugspunkt sortiert (dist in Metern).
function normalize(elements, originLat, originLng) {
  return elements.map(el => {
    const lat = el.lat != null ? el.lat : (el.center && el.center.lat);
    const lng = el.lon != null ? el.lon : (el.center && el.center.lon);
    if (lat == null || lng == null) return null;
    const tags = el.tags || {};
    if (!tags.name) return null;
    const dist = (originLat != null && originLng != null)
      ? haversineKm([[originLat, originLng], [lat, lng]]) * 1000 : null;
    return {
      id: `${el.type}/${el.id}`,
      lat, lng,
      name: tags.name,
      tags,
      wikipedia: wikiUrlFromTag(tags.wikipedia),
      wikidata: tags.wikidata || '',
      dist,
    };
  }).filter(Boolean)
    .sort((a, b) => (a.dist ?? Infinity) - (b.dist ?? Infinity));
}

// Treffer im Umkreis `radius` m um einen Punkt (für die POI-Dialog-Aktion).
export async function fetchNearby(url, lat, lng, { filter, radius = 1200, limit = 40 } = {}) {
  return normalize(await runOverpass(url, queryAround(filter, lat, lng, radius, limit)), lat, lng);
}

// Treffer im sichtbaren Kartenausschnitt (für den Karten-Button „Orte entdecken").
export async function fetchInBounds(url, bounds, { filter, limit = 80 } = {}) {
  const els = await runOverpass(
    url, queryBbox(filter, bounds.getSouth(), bounds.getWest(), bounds.getNorth(), bounds.getEast(), limit));
  const c = bounds.getCenter();
  return normalize(els, c.lat, c.lng);
}
