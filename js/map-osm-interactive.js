// Paket C — „OSM interaktiv": einschaltbare VEKTOR-Basiskarte (OpenFreeMap),
// gerendert von MapLibre GL innerhalb von Leaflet (maplibre-gl-leaflet). Anders
// als die Raster-Basiskarten sind hier die OSM-Objekte anklickbar: Einzelklick/
// Tap auf ein Objekt öffnet ein Erkunden-Popup mit Details (OSM-API) und
// „Zur Tour hinzufügen"; Klick auf leere Fläche legt wie gewohnt eine Station an.
//
// Vorbild: osmapp (GPL-3.0). OpenFreeMap ist key-los und frei; die Feature-ID
// der Vektorkacheln kodiert die OSM-ID (osm_id*10 + Typ: 1=node,2=way,3=rel) →
// echtes Objekt per OSM-API nachladbar.
//
// Caveats (bewusst): Die WebGL-Vektorebene lässt sich NICHT in den Raster-
// Canvas-Export backen → reine Live-Ebene (im Export erscheint sie nicht).
// maplibre-gl wird erst beim Aktivieren nachgeladen (große Lib).

import { t, getLang } from './map-i18n.js';
import { createPoi, renumberAndRoute } from './map-pois.js';
import { escapeHtml } from './map-utils.js';
import { wikiArticleUrl, wikiLang } from './map-wikipedia.js';
import { openDetailPanel } from './map-detail-panel.js';
import { TILE_LAYERS } from './map-config.js';

const MAPLIBRE_JS  = 'https://cdn.jsdelivr.net/npm/maplibre-gl@4.7.1/dist/maplibre-gl.js';
const MAPLIBRE_CSS = 'https://cdn.jsdelivr.net/npm/maplibre-gl@4.7.1/dist/maplibre-gl.css';
const MLGL_LEAFLET = 'https://cdn.jsdelivr.net/npm/@maplibre/maplibre-gl-leaflet@0.0.22/leaflet-maplibre-gl.js';
const OFM_STYLE    = 'https://tiles.openfreemap.org/styles/liberty';

// ---- Bibliotheken faul nachladen (erst beim Aktivieren der Ebene) ----------
let libsPromise = null;
function loadScript(src) {
  return new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = src; s.onload = resolve; s.onerror = () => reject(new Error('load ' + src));
    document.head.appendChild(s);
  });
}
function ensureMaplibre() {
  if (window.L && L.maplibreGL) return Promise.resolve();
  if (libsPromise) return libsPromise;
  const css = document.createElement('link');
  css.rel = 'stylesheet'; css.href = MAPLIBRE_CSS; document.head.appendChild(css);
  libsPromise = loadScript(MAPLIBRE_JS).then(() => loadScript(MLGL_LEAFLET));
  return libsPromise;
}

// ---- OSM-ID aus der Vektorkachel-Feature-ID ableiten -----------------------
function decodeOsmId(fid) {
  const n = Number(fid);
  if (!Number.isFinite(n)) return null;
  const type = { 1: 'node', 2: 'way', 3: 'relation' }[n % 10];
  return type ? { type, id: Math.floor(n / 10) } : null;
}

async function loadOsmTags({ type, id }) {
  const r = await fetch(`https://api.openstreetmap.org/api/0.6/${type}/${id}.json`);
  if (!r.ok) throw new Error('HTTP ' + r.status);
  const d = await r.json();
  return (d.elements || [])[0]?.tags || null;
}

// `wikipedia`-Tag (z. B. „de:Kölner Dom") → Artikel-URL.
function wikiUrlFromTag(tag) {
  if (!tag) return '';
  const m = tag.match(/^([a-z-]{2,})\s*:\s*(.+)$/i);
  return m ? wikiArticleUrl(m[1].toLowerCase(), m[2].trim()) : wikiArticleUrl(wikiLang(), tag);
}

// Ein paar nützliche Tags als kleine Liste (escaped; Website/Wikipedia als Link).
function buildTagList(tags) {
  const rows = [];
  const web = tags.website || tags['contact:website'];
  if (web && /^https?:\/\//i.test(web)) {
    rows.push(`🌐 <a href="${escapeHtml(web)}" target="_blank" rel="noopener">${escapeHtml(web.replace(/^https?:\/\//, ''))}</a>`);
  }
  if (tags.opening_hours) rows.push('🕒 ' + escapeHtml(tags.opening_hours));
  const tel = tags.phone || tags['contact:phone'];
  if (tel) rows.push('☎ ' + escapeHtml(tel));
  if (tags.cuisine) rows.push('🍽 ' + escapeHtml(tags.cuisine));
  const wp = wikiUrlFromTag(tags.wikipedia);
  if (wp) rows.push(`📖 <a href="${escapeHtml(wp)}" target="_blank" rel="noopener">Wikipedia</a>`);
  return rows.length ? rows.join('<br>') : t('osmiNoInfo');
}

// ---- Erkunden-Popup --------------------------------------------------------
function openExplorePopup(map, latlng, feat) {
  const p = feat.properties || {};
  const tileName = p.name || p['name:latin'] || p.name_int || '';
  const cls = [p.class, p.subclass].filter(Boolean).join(' · ');

  const box = document.createElement('div');
  box.className = 'tl-osmi-pop';
  const title = document.createElement('div');
  title.className = 'tl-osmi-title';
  title.textContent = tileName || cls || t('osmiObject');
  box.appendChild(title);
  if (cls) {
    const c = document.createElement('div');
    c.className = 'tl-osmi-class'; c.textContent = cls;
    box.appendChild(c);
  }
  const details = document.createElement('div');
  details.className = 'tl-osmi-details';
  box.appendChild(details);
  const actions = document.createElement('div');
  actions.className = 'tl-osmi-actions';
  const add = document.createElement('button');
  add.type = 'button'; add.className = 'tl-osmi-add'; add.textContent = t('osmiAddToTour');
  const more = document.createElement('button');
  more.type = 'button'; more.className = 'tl-osmi-more'; more.textContent = t('detailMore');
  actions.append(add, more);
  box.appendChild(actions);

  // Übernahme-Daten (vorerst aus der Kachel; via OSM-API ergänzt).
  const poi = { lat: latlng.lat, lng: latlng.lng, name: tileName, wikipedia: '', wikipediaText: '' };
  const adopt = () => {
    createPoi(map, { lat: poi.lat, lng: poi.lng, name: poi.name || '', wikipedia: poi.wikipedia, wikipediaText: poi.wikipediaText });
    renumberAndRoute(map);
  };
  add.onclick = () => { adopt(); map.closePopup(); };

  const osm = decodeOsmId(feat.id);
  // „Mehr Infos" öffnet das Detail-Panel mit den (bis dahin) besten Daten.
  let loadedTags = null;
  more.onclick = () => openDetailPanel(map, {
    lat: latlng.lat, lng: latlng.lng,
    title: poi.name || tileName || cls, category: cls,
    tags: loadedTags || p, osm, onAdd: adopt,
  });

  map.openPopup(box, latlng, { maxWidth: 280, autoPan: true });

  if (!osm) { details.textContent = t('osmiNoInfo'); return; }
  details.textContent = t('osmiLoading');
  loadOsmTags(osm).then(tags => {
    if (!tags) { details.textContent = t('osmiNoInfo'); return; }
    loadedTags = tags;
    if (tags.name && !poi.name) poi.name = tags.name;
    const wp = wikiUrlFromTag(tags.wikipedia);
    if (wp) { poi.wikipedia = wp; poi.wikipediaText = tags.name || tileName; }
    details.innerHTML = buildTagList(tags);
  }).catch(() => { details.textContent = t('osmiNoInfo'); });
}

// Ab diesem Zoom lohnt sich die Objekt-Erkundung (einzelne POIs werden sichtbar).
// Darunter (weiter Ausschnitt, sehr viele Objekte) ist queryRenderedFeatures am
// teuersten UND die Erkundung kaum sinnvoll → Hover-Abfrage auslassen. Entlastet
// vor allem Software-WebGL (z. B. Firefox/Linux ohne GPU-Beschleunigung), wo die
// Vektorebene den Hauptthread sonst lahmlegt.
const MIN_EXPLORE_ZOOM = 13;

// ---- Aktiv-Logik (Hover-Cursor + Klick-Hook für map-pois) ------------------
let activeMb = null;
let moveHandler = null;
let preclickHandler = null;
// War beim aktuellen Klick ein Popup offen? (im 'preclick' erfasst, s. activate)
let hadPopupOnClick = false;

// Das „beste" anklickbare Objekt an einer Geo-Position: zuerst benannte
// POIs/Objekte, dann POI/Gebäude. Leere Flächen (nur landcover o. Ä.) → null,
// damit dort die Antipp-zum-Erstellen-Geste erhalten bleibt (Filter A).
//
// WICHTIG: NICHT mit Leaflets containerPoint abfragen — maplibre-gl-leaflet und
// Leaflet teilen sich nicht denselben Pixel-Ursprung (nach dem Verschieben
// verschiebt sich der containerPoint gegen das MapLibre-Canvas → es würde ein
// Objekt DANEBEN getroffen). Stattdessen die geklickte latlng über MapLibre
// selbst projizieren → trifft exakt das richtige Objekt.
function featureAt(latlng) {
  if (!activeMb) return null;
  const pt = activeMb.project([latlng.lng, latlng.lat]);
  const feats = activeMb.queryRenderedFeatures([pt.x, pt.y]);
  const named = f => !!(f.properties || {}).name;
  // Priorität: konkretes Objekt vor Flächen-/Ortslabel. Ein großes „place"-Label
  // (Stadt/Region) oder landcover darf einen POI darunter NICHT überdecken.
  const broad = ['place', 'landcover', 'landuse', 'water', 'waterway', 'boundary'];
  return feats.find(f => f.sourceLayer === 'poi' && f.id != null && named(f))   // benannter POI
    || feats.find(f => f.sourceLayer === 'poi' && f.id != null)                 // POI ohne Namen
    || feats.find(f => named(f) && f.id != null && !broad.includes(f.sourceLayer)) // Straße/Objekt mit Namen
    || feats.find(f => f.sourceLayer === 'building' && f.id != null)            // Gebäude
    || null;
}

function activate(map, mb) {
  activeMb = mb;
  // „Erst-Klick schließt nur": War beim Klick schon ein Popup/Dialog offen,
  // verwirft Leaflet es (closePopupOnClick) bereits im 'preclick'. Dieser Klick
  // soll dann NICHTS weiter tun — kein neues Erkunden-Popup, keine neue Station;
  // erst der nächste Klick erkundet/legt wieder an. Wir registrieren den
  // preclick-Handler VOR dem Öffnen eines Popups (hier, beim Aktivieren) → er
  // läuft vor Leaflets eigenem Schließen und sieht das Popup noch offen.
  // isOpen() statt !!map._popup: Leaflet lässt die map._popup-Referenz nach dem
  // Schließen stehen (stale) → die Referenz allein würde danach jeden Klick
  // schlucken. isOpen() ist nach dem Schließen zuverlässig false.
  preclickHandler = () => { hadPopupOnClick = !!(map._popup && map._popup.isOpen && map._popup.isOpen()); };
  map.on('preclick', preclickHandler);
  // Klick-Hook: map-pois prüft map._osmExplore(e) VOR dem Anlegen/Schließen.
  // true = Klick behandelt (Objekt erkundet ODER nur Dialog geschlossen) →
  // Geste nicht weiter behandeln.
  map._osmExplore = (e) => {
    // War gerade noch ein Dialog offen? Dann soll dieser Klick ihn nur schließen
    // → selbst schließen (deterministisch, unabhängig von Leaflets Timing) und
    // schlucken, nichts anlegen/erkunden.
    if (hadPopupOnClick) { hadPopupOnClick = false; map.closePopup(); return true; }
    const feat = featureAt(e.latlng);
    if (!feat) return false;
    openExplorePopup(map, e.latlng, feat);
    return true;
  };
  // Hover-Cursor: gedrosselt (max. 1 Abfrage pro Frame) und erst ab MIN_EXPLORE_ZOOM.
  // Ungedrosselt lief queryRenderedFeatures bei JEDER Mausbewegung über den ganzen
  // Vektorstil — auf Software-WebGL genug, um den Hauptthread zu blockieren.
  let movePending = false;
  let lastMove = null;
  moveHandler = (e) => {
    lastMove = e.latlng;
    if (map.getZoom() < MIN_EXPLORE_ZOOM) { map.getContainer().style.cursor = ''; return; }
    if (movePending) return;
    movePending = true;
    requestAnimationFrame(() => {
      movePending = false;
      if (activeMb) map.getContainer().style.cursor = featureAt(lastMove) ? 'pointer' : '';
    });
  };
  map.on('mousemove', moveHandler);
}

function deactivate(map) {
  activeMb = null;
  delete map._osmExplore;
  if (moveHandler) { map.off('mousemove', moveHandler); moveHandler = null; }
  if (preclickHandler) { map.off('preclick', preclickHandler); preclickHandler = null; }
  hadPopupOnClick = false;
  map.getContainer().style.cursor = '';
}

// ---- Eigene Leaflet-Ebene, die MapLibre faul nachlädt ----------------------
const OsmInteractiveLayer = L.Layer.extend({
  // Attribution für die Attributionszeile (Leaflet liest getAttribution() beim
  // layeradd/-remove) — OpenFreeMap + OSM müssen genannt werden.
  options: {
    attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>-Mitwirkende · <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a>',
  },
  // Für den Offline-Export (map-io captureFromTiles liest base._url): die WebGL-
  // Vektorebene ist nicht einfangbar → als Snapshot auf OSM-Raster zurückfallen,
  // damit der Export nicht ohne Hintergrund dasteht. Live bleibt es Vektor.
  _url: TILE_LAYERS.OSM._url,
  onAdd(map) {
    this._map = map;
    ensureMaplibre().then(() => {
      if (this._map !== map) return; // inzwischen wieder abgewählt
      // antialias:false + fadeDuration:0 senken die Render-Last spürbar — hilft
      // schwacher/Software-WebGL-Hardware, ohne sichtbaren Qualitätsverlust.
      this._gl = L.maplibreGL({ style: OFM_STYLE, antialias: false, fadeDuration: 0 }).addTo(map);
      this._mb = this._gl.getMaplibreMap();
      activate(map, this._mb);
    }).catch(() => { /* Nachladen fehlgeschlagen → Ebene bleibt leer */ });
    return this;
  },
  onRemove(map) {
    deactivate(map);
    if (this._gl) { map.removeLayer(this._gl); this._gl = null; this._mb = null; }
    this._map = null;
    return this;
  },
});

// Ebene als zusätzliche Basiskarte „OSM interaktiv" in die Layer-Control hängen.
export function setupOsmInteractive(map) {
  if (!map.layerControl) return;
  map.layerControl.addBaseLayer(new OsmInteractiveLayer(), t('osmInteractive'));
}
