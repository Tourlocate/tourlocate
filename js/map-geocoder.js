// Geocoder-Adapter für das Suchfeld. Wählt die Suchmaschine (admin-konfigurierbar,
// analog zum Routing-Adapter) und reicht das Ergebnis an Leaflet Control Geocoder
// (Callback-API, gepinnte Version 2.4.0) weiter:
//
//  • Nominatim (Standard) — autoritative Adress-/Ortssuche + Reverse. KEIN
//    Autocomplete (Treffer erst mit Enter). Unverändertes Verhalten.
//  • Photon (Komoot) — auf Tippvervollständigung ausgelegt: schnelle, tippfehler-
//    tolerante Vorschläge schon beim Tippen („flüssige" Adresssuche wie bei
//    osmapp, das ebenfalls Photon nutzt). Öffentlicher Endpunkt oder eigener.
//
// In beiden Fällen werden die Overpass-Kategorie-Vorschläge (A2) über den
// `map._ovpAugment`-Hook mit eingemischt (siehe mergeOvpResults).
//
// Konfiguration: window.TL_EDITOR.integrations.geocoder = { engine, url }.
// Ohne Config (statische App) gilt Nominatim.

import { getLang } from './map-i18n.js';

// Overpass-Kategorien (A2) in die Suchergebnisse mischen. Fehlt der Hook
// (statische App / Overpass aus) oder wirft er, bleiben die Ergebnisse unverändert.
function mergeOvpResults(map, query, results) {
  if (typeof map._ovpAugment !== 'function') return results;
  try {
    const extra = map._ovpAugment(query);
    return (extra && extra.length) ? extra.concat(results || []) : results;
  } catch (e) {
    return results;
  }
}

// ---- Photon --------------------------------------------------------------
// Photon unterstützt nur einige Sprachen; bei anderen das Standard-Ranking nutzen.
const PHOTON_LANGS = ['de', 'en', 'fr', 'it'];

// Photon-Properties → kompakter Anzeigename („Name, Straße Nr, PLZ Ort, Land").
function formatPhotonName(p) {
  const addr = [p.street, p.housenumber].filter(Boolean).join(' ');
  const place = [p.postcode, p.city || p.town || p.village || p.county].filter(Boolean).join(' ');
  const main = p.name || addr || place || p.state || p.country || '';
  const parts = [main];
  if (p.name && addr) parts.push(addr);
  if (place && place !== main) parts.push(place);
  if (p.country && p.country !== main) parts.push(p.country);
  return parts.filter(Boolean).join(', ');
}

// Ein Photon-Feature → Leaflet-Control-Geocoder-Trefferformat {name, center, bbox}.
function photonFeatureToResult(f) {
  const p = f.properties || {};
  const c = f.geometry && f.geometry.coordinates;
  if (!c) return null;
  const center = L.latLng(c[1], c[0]);
  // Photon-extent = [minLon, maxLat, maxLon, minLat] (W, N, E, S); sonst Punkt.
  const e = p.extent;
  const bbox = (Array.isArray(e) && e.length === 4)
    ? L.latLngBounds([e[3], e[0]], [e[1], e[2]])
    : L.latLngBounds(center, center);
  return { name: formatPhotonName(p), center, bbox, properties: p };
}

function photonRequest(endpoint, params, cb, context) {
  fetch(endpoint + '?' + new URLSearchParams(params).toString())
    .then(r => r.json())
    .then(d => cb.call(context, (d.features || []).map(photonFeatureToResult).filter(Boolean)))
    .catch(() => cb.call(context, []));
}

// Photon-Geocoder im Leaflet-Control-Geocoder-Stil (Callback-API). geocode und
// suggest sind identisch — Photon IST für Autocomplete gebaut.
function makePhotonGeocoder(serviceUrl, lang) {
  const base = (serviceUrl || 'https://photon.komoot.io').replace(/\/+$/, '');
  const langParam = PHOTON_LANGS.includes(lang) ? { lang } : {};
  const query = (q, cb, ctx) =>
    photonRequest(base + '/api', { q, limit: '8', ...langParam }, cb, ctx);
  return {
    geocode: query,
    suggest: query,
    reverse(loc, scale, cb, ctx) {
      photonRequest(base + '/reverse', { lon: loc.lng, lat: loc.lat, ...langParam }, cb, ctx);
    },
  };
}

// ---- Nominatim (Standard, über Leaflet Control Geocoder) -----------------
function makeNominatimGeocoder(serviceUrl) {
  // Mit eigenem Endpunkt: serviceUrl überschreiben; sonst Default der Bibliothek.
  return L.Control.Geocoder.nominatim(serviceUrl ? { serviceUrl } : undefined);
}

// ---- öffentlicher Einstieg -----------------------------------------------
// Baut den Geocoder laut Konfiguration und mischt die Overpass-Kategorien ein.
// cfg = { engine: 'photon'|'nominatim'|'', url }. STANDARD ist Photon (flüssiges
// Autocomplete) — nur ein ausdrückliches 'nominatim' wählt Nominatim.
export function buildGeocoder(map, cfg) {
  const engine = (cfg && cfg.engine) || '';
  const url = (cfg && cfg.url) || '';
  const base = engine === 'nominatim'
    ? makeNominatimGeocoder(url)
    : makePhotonGeocoder(url, getLang());
  return {
    geocode(query, cb, ctx) {
      base.geocode(query, (res) => cb.call(ctx, mergeOvpResults(map, query, res)), ctx);
    },
    suggest(query, cb, ctx) {
      const done = (res) => cb.call(ctx, mergeOvpResults(map, query, res));
      if (base.suggest) base.suggest(query, done, ctx); else done([]);
    },
    reverse(loc, scale, cb, ctx) {
      if (base.reverse) base.reverse(loc, scale, cb, ctx); else cb.call(ctx, []);
    },
  };
}
