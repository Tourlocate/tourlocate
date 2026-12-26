// 4c — UI für „Orte in der Nähe" (Overpass). Zwei Einstiege (beide nur, wenn der
// Admin Overpass freigeschaltet hat):
//  (A) Karten-Control „Orte entdecken": Kategorie/Tag wählen → Treffer im
//      sichtbaren Ausschnitt → antippen fügt sie als neue Stationen hinzu.
//  (B) POI-Dialog-Aktion „Ort aus OSM übernehmen": Treffer um die Marker-
//      position → antippen füllt Name/Wikipedia und rastet den POI auf den Ort.
//
// Daten liefert map-overpass.js; hier nur DOM/Leaflet. Filter A (Antippen-zum-
// Erstellen): Das Control-Panel ist ein Overlay AM Rand, keine klick-fangende
// Kartenebene — die Tipp-Geste auf leerer Karte bleibt unberührt.

import { freeTagFilter, nameBrandFilter, fetchInBounds } from './map-overpass.js';
import { OVERPASS_PRESETS, presetLabel, presetLabelOne, matchPresets } from './overpass-presets.js';
import { createPoi, renumberAndRoute } from './map-pois.js';
import { openDetailPanel } from './map-detail-panel.js';
import { t, getLang } from './map-i18n.js';

// Haupt-Tag eines Treffers als lesbare Kategorie (für das Detail-Panel).
const PRIMARY_KEYS = ['amenity', 'tourism', 'shop', 'historic', 'leisure', 'natural', 'emergency', 'man_made', 'building'];
function categoryFromTags(tags) {
  for (const k of PRIMARY_KEYS) if (tags[k]) return String(tags[k]).replace(/_/g, ' ');
  return '';
}
// „node/123" → {type:'node', id:'123'} (für OSM-Deeplink im Panel).
function osmRefFromId(id) {
  const m = (id || '').match(/^(node|way|relation)\/(\d+)$/);
  return m ? { type: m[1], id: m[2] } : null;
}

const fmtDist = m => m == null ? '' : (m < 1000
  ? `${Math.round(m)} m`
  : `${(m / 1000).toLocaleString(getLang(), { maximumFractionDigits: 1 })} km`);

// Freie Tag-Eingabe → lesbarer Fallback-Name („amenity=drinking_water" →
// „Drinking water"), falls ein Treffer keinen name-Tag hat.
function humanizeFreeValue(freeVal) {
  const v = (freeVal.split('=')[1] || freeVal).trim().replace(/_/g, ' ');
  return v ? v.charAt(0).toUpperCase() + v.slice(1) : '';
}

// ---- Vorschau-Ebene (2b): Treffer als anklickbare Marker auf der Karte --------
// Eigene Ebene, klar getrennt von den nummerierten Tour-Stationen. Zeigt, WO die
// Overpass-Treffer liegen. Bei vielen Treffern werden die Marker GECLUSTERT
// (Leaflet.markercluster), damit die Karte schnell und übersichtlich bleibt —
// die Lib wird dafür nur bei Overpass-Nutzung LAZY nachgeladen (nicht in der
// pinned index.html-Liste).
const MC_JS = 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js';
const MC_CSS = 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css';
const MC_CSS_DEFAULT = 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css';
let clusterLibPromise = null;
function ensureClusterLib() {
  if (window.L && L.markerClusterGroup) return Promise.resolve();
  if (clusterLibPromise) return clusterLibPromise;
  [MC_CSS, MC_CSS_DEFAULT].forEach(href => {
    const l = document.createElement('link'); l.rel = 'stylesheet'; l.href = href; document.head.appendChild(l);
  });
  clusterLibPromise = new Promise((resolve, reject) => {
    const s = document.createElement('script'); s.src = MC_JS;
    s.onload = resolve; s.onerror = () => reject(new Error('markercluster load'));
    document.head.appendChild(s);
  });
  return clusterLibPromise;
}
function ensurePreviewLayer(map) {
  if (map._ovpPreview) return map._ovpPreview;
  // Clustern, wenn die Lib da ist; sonst (Nachladen fehlgeschlagen) einfache Ebene.
  map._ovpPreview = (window.L && L.markerClusterGroup)
    ? L.markerClusterGroup({ showCoverageOnHover: false, chunkedLoading: true, maxClusterRadius: 50 }).addTo(map)
    : L.layerGroup().addTo(map);
  return map._ovpPreview;
}
function clearPreview(map) { if (map._ovpPreview) map._ovpPreview.clearLayers(); }
function previewIcon(emoji) {
  return L.divIcon({
    html: `<div class="tl-ovp-pin">${emoji || '📍'}</div>`,
    className: 'tl-ovp-pinwrap',
    iconSize: [26, 26], iconAnchor: [13, 13], popupAnchor: [0, -12],
  });
}

// Kategorie-Chips + freies Tag-Feld. Liefert { el, getFilter() }: getFilter gibt
// das aktive Overpass-Filterfragment zurück (oder null, wenn nichts Gültiges).
function buildCategoryPicker() {
  const el = document.createElement('div');
  el.className = 'tl-ovp-picker';

  const chips = document.createElement('div');
  chips.className = 'tl-ovp-chips';
  let activeKey = OVERPASS_PRESETS[0].key;
  OVERPASS_PRESETS.forEach(cat => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'tl-ovp-chip';
    b.textContent = `${cat.icon} ${presetLabel(cat)}`;
    b.title = presetLabel(cat);
    b.dataset.key = cat.key;
    if (cat.key === activeKey) b.classList.add('active');
    b.onclick = ev => {
      ev.stopPropagation();
      activeKey = cat.key;
      free.value = '';
      chips.querySelectorAll('.tl-ovp-chip').forEach(c => c.classList.toggle('active', c.dataset.key === activeKey));
    };
    chips.appendChild(b);
  });
  el.appendChild(chips);

  const free = document.createElement('input');
  free.type = 'text';
  free.className = 'tl-ovp-free';
  free.placeholder = t('ovpFreeTag'); // z. B. „amenity=drinking_water"
  // Tippt der Nutzer ein eigenes Tag, hebt sich die Chip-Auswahl auf.
  free.oninput = () => { if (free.value.trim()) chips.querySelectorAll('.tl-ovp-chip').forEach(c => c.classList.remove('active')); };
  free.onclick = ev => ev.stopPropagation();
  el.appendChild(free);

  // Kleine Einführung + klickbare Beispiel-Tags (viele kennen das key=value-
  // Schema von OSM nicht). <details> = nativer Auf-/Zuklapper (auch mobil). Ein
  // Beispiel anzuklicken füllt das Freitext-Feld.
  const help = document.createElement('details');
  help.className = 'tl-ovp-help';
  const sum = document.createElement('summary');
  sum.textContent = t('ovpFreeHelp');
  help.appendChild(sum);
  const intro = document.createElement('div');
  intro.className = 'tl-ovp-help-intro';
  intro.textContent = t('ovpFreeHelpIntro');
  help.appendChild(intro);
  const exWrap = document.createElement('div');
  exWrap.className = 'tl-ovp-help-ex';
  ['amenity=cafe', 'amenity=bench', 'amenity=drinking_water', 'shop=bakery',
    'tourism=viewpoint', 'emergency=defibrillator', 'highway=bus_stop', 'leisure=playground']
    .forEach(tag => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'tl-ovp-help-tag'; b.textContent = tag;
      b.onclick = ev => {
        ev.stopPropagation();
        free.value = tag;
        free.dispatchEvent(new Event('input', { bubbles: true })); // Chip-Auswahl lösen
        free.focus();
      };
      exWrap.appendChild(b);
    });
  help.appendChild(exWrap);
  const more = document.createElement('a');
  more.href = 'https://taginfo.openstreetmap.org/'; more.target = '_blank'; more.rel = 'noopener';
  more.className = 'tl-ovp-help-more'; more.textContent = t('ovpFreeHelpMore');
  more.onclick = ev => ev.stopPropagation();
  help.appendChild(more);
  el.appendChild(help);

  const activePreset = () => OVERPASS_PRESETS.find(c => c.key === activeKey);
  return {
    el,
    getFilter() {
      const freeVal = free.value.trim();
      if (freeVal) return freeTagFilter(freeVal); // null, wenn ungültig
      const cat = activePreset();
      return cat ? cat.filter : null;
    },
    // Symbol der aktiven Kategorie (für die Trefferliste); bei freiem Tag ein Pin.
    getIcon() { return free.value.trim() ? '📍' : (activePreset()?.icon || '📍'); },
    // Anzeigename für unbenannte Treffer (Singular der Kategorie bzw. freies Tag).
    getFallbackName() {
      const freeVal = free.value.trim();
      if (freeVal) return humanizeFreeValue(freeVal);
      const cat = activePreset();
      return cat ? presetLabelOne(cat) : '';
    },
  };
}

// Treffer → POI-Felder (Name + optional Wikipedia-Link aus dem OSM-Tag).
function resultPoiFields(r) {
  return {
    name: r.name,
    wikipedia: r.wikipedia || '',
    wikipediaText: r.wikipedia ? r.name : '',
  };
}

// ---- (A) Karten-Control „Orte entdecken" -----------------------------------
export function setupOverpassControl(map, cfg) {
  // cfg.url darf leer sein → dann greift die eingebaute EU-Failover-Liste.
  if (!cfg || !cfg.enabled) return;

  const Control = L.Control.extend({
    // Rechts oben (unter Lupe/Layer-Control) — links kollidiert im Editor mit
    // Seitenleiste + ☰-Knopf (auf dem Handy teils verdeckt).
    options: { position: 'topright' },
    onAdd() {
      const wrap = L.DomUtil.create('div', 'leaflet-bar tl-ovp-ctl');
      const btn = L.DomUtil.create('a', 'tl-ovp-toggle', wrap);
      btn.href = '#';
      btn.title = t('ovpDiscover');
      btn.setAttribute('role', 'button');
      btn.innerHTML = '📍';

      const panel = L.DomUtil.create('div', 'tl-ovp-panel', wrap);
      panel.style.display = 'none';

      const picker = buildCategoryPicker();
      panel.appendChild(picker.el);

      const searchBtn = document.createElement('button');
      searchBtn.type = 'button';
      searchBtn.className = 'tl-ovp-search';
      searchBtn.textContent = t('ovpSearch');
      panel.appendChild(searchBtn);

      const results = document.createElement('div');
      results.className = 'tl-ovp-results';
      panel.appendChild(results);

      // Panel fängt Klicks/Scroll ab, damit sie nicht die Karte bewegen/zoomen.
      L.DomEvent.disableClickPropagation(wrap);
      L.DomEvent.disableScrollPropagation(panel);

      const toggle = () => {
        const open = panel.style.display === 'none';
        panel.style.display = open ? 'block' : 'none';
        if (!open) clearPreview(map); // Panel zu → Vorschau-Marker entfernen
      };
      L.DomEvent.on(btn, 'click', L.DomEvent.stop);
      L.DomEvent.on(btn, 'click', toggle);
      // Von außen schließbar (z. B. wenn das Suchfeld geöffnet wird), damit das
      // Kategorie-Panel nicht hinter der Vorschlagsliste hängen bleibt.
      map._ovpCloseCategoryPanel = () => {
        if (panel.style.display !== 'none') { panel.style.display = 'none'; clearPreview(map); }
      };

      let searchCtrl = null; // AbortController der laufenden Suche (sonst null)
      searchBtn.onclick = async () => {
        // Läuft bereits? → als Abbrechen-Knopf wirken.
        if (searchCtrl) { searchCtrl.abort(); return; }
        const filter = picker.getFilter();
        if (!filter) { results.textContent = t('ovpBadTag'); return; }
        searchCtrl = new AbortController();
        searchBtn.textContent = t('ovpCancel');
        results.textContent = t('ovpSearching');
        try {
          const hits = await fetchInBounds(cfg.url, map.getBounds(), { filter, limit: cfg.limit, fallbackName: picker.getFallbackName(), endpoints: cfg.endpoints, signal: searchCtrl.signal });
          await renderResults(map, results, hits, (r) => {
            createPoi(map, { lat: r.lat, lng: r.lng, ...resultPoiFields(r) });
            renumberAndRoute(map);
          }, t('ovpAdd'), picker.getIcon(), cfg.limit);
        } catch (e) {
          results.textContent = (e && e.name === 'AbortError') ? t('ovpCancelled') : t('ovpError');
        } finally {
          searchCtrl = null;
          searchBtn.textContent = t('ovpSearch');
        }
      };
      return wrap;
    },
  });
  const ctrl = new Control();
  map.addControl(ctrl);
  // 📍-Control ÜBER das Suchfeld (Geocoder) einsortieren. So kann das schwebende
  // Ergebnis-Panel direkt UNTER dem Suchfeld aufgehen (s. openOvpFloatingPanel),
  // ohne dass sein ×-Knopf auf der Layer-Control landet (die sonst beim Schließen
  // per Hover aufklappte).
  const corner = map.getContainer().querySelector('.leaflet-top.leaflet-right');
  const geoEl = corner && corner.querySelector('.leaflet-control-geocoder');
  const pinEl = ctrl.getContainer();
  if (corner && geoEl && pinEl && pinEl.parentNode === corner) corner.insertBefore(pinEl, geoEl);

  if (geoEl) {
    // Suchfeld geöffnet/fokussiert → das Kategorie-Panel (Stecknadel) schließen,
    // damit es nicht im Hintergrund hinter der Vorschlagsliste hängen bleibt.
    geoEl.addEventListener('focusin', () => map._ovpCloseCategoryPanel && map._ovpCloseCategoryPanel());
    // Tippt man erneut ins Suchfeld, das Overpass-Ergebnispanel wieder ausblenden,
    // damit die Vorschlagsliste des Suchfelds sofort voll sichtbar ist. Delegation
    // auf dem Control (input-Events blubbern) → robust, falls das Eingabefeld intern
    // neu erzeugt wird.
    geoEl.addEventListener('input', () => {
      const p = document.getElementById('tl-ovp-searchpanel');
      if (p && p.style.display !== 'none') { p.style.display = 'none'; clearPreview(map); }
    });
  }

  // A2 — Erkennung im Such(Geocoder)-Feld: Hooks setzen, die map-core beim Tippen
  // abfragt. Tippt man „Defibrillator", bietet das Suchfeld die Kategorie an;
  // tippt man „Edeka" (oder irgendeinen Namen/eine Marke), zusätzlich eine
  // Freitext-Suche „… im Ausschnitt" (Name/Marke/Betreiber). Auswahl sucht im
  // aktuellen Kartenausschnitt.
  map._ovpAugment = (query) => {
    const q = (query || '').trim();
    const entries = matchPresets(q, getLang()).map(p => ({
      name: `${p.icon} ${presetLabel(p)} · ${t('ovpCategory')}`,
      center: map.getCenter(),   // Platzhalter; markgeocode nutzt die properties
      bbox: map.getBounds(),
      properties: { tlPreset: p },
    }));
    if (q.length >= 2) {
      entries.push({
        name: `🔎 „${q}" · ${t('ovpFreeSearch')}`,
        center: map.getCenter(),
        bbox: map.getBounds(),
        properties: { tlFreeText: q },
      });
    }
    return entries;
  };
  map._ovpPick = (props) => {
    if (props && props.tlPreset) runCategorySearch(map, cfg, props.tlPreset);
    else if (props && props.tlFreeText) runFreeTextSearch(map, cfg, props.tlFreeText);
  };
}

// Schwebendes Ergebnis-Panel (wiederverwendet) mit Titel öffnen → liefert den
// Ergebnis-Container, in den renderResults schreibt.
function openOvpFloatingPanel(map, titleText) {
  let panel = document.getElementById('tl-ovp-searchpanel');
  if (!panel) {
    panel = document.createElement('div');
    panel.id = 'tl-ovp-searchpanel';
    panel.className = 'tl-ovp-panel tl-ovp-floating';
    document.body.appendChild(panel);
    L.DomEvent.disableClickPropagation(panel);
    L.DomEvent.disableScrollPropagation(panel);
  }
  panel.textContent = '';
  panel.style.display = 'block';
  // Direkt UNTER die Lupe verankern — an der Unterkante des Geocoder-ICONS, nicht
  // des ganzen Controls: Ist das Suchfeld aufgeklappt und zeigt eine eigene
  // Trefferliste, wächst die Control-Box nach unten (dann rutschte das Panel an
  // den unteren Rand). Die Icon-Position bleibt dagegen stabil. So verdeckt das
  // Panel das Suchfeld nicht und sitzt trotzdem dicht an der Lupe. Fallback:
  // ganzes Control, dann CSS-Standard (top:60).
  const geo = map.getContainer().querySelector('.leaflet-control-geocoder');
  const anchor = (geo && geo.querySelector('.leaflet-control-geocoder-icon')) || geo;
  if (anchor) panel.style.top = Math.round(anchor.getBoundingClientRect().bottom + 6) + 'px';
  const head = document.createElement('div');
  head.className = 'tl-ovp-head';
  const title = document.createElement('strong');
  title.textContent = titleText;
  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'tl-ovp-close';
  close.textContent = '×';
  close.setAttribute('aria-label', '×');
  close.onclick = () => { panel.style.display = 'none'; clearPreview(map); };
  head.append(title, close);
  panel.appendChild(head);
  const results = document.createElement('div');
  results.className = 'tl-ovp-results';
  results.textContent = t('ovpSearching');
  panel.appendChild(results);
  return results;
}

// Gemeinsamer Abschluss: Treffer holen + rendern (POI-Übernahme beim Antippen).
// Während der Suche steht ein Abbrechen-Knopf neben dem „Suche …"-Hinweis.
function runOvpSearch(map, cfg, filter, results, icon, fallbackName) {
  const ctrl = new AbortController();
  results.textContent = '';
  const loading = document.createElement('div');
  loading.className = 'tl-ovp-loading';
  const span = document.createElement('span');
  span.textContent = t('ovpSearching');
  const cancel = document.createElement('button');
  cancel.type = 'button';
  cancel.className = 'tl-ovp-cancel';
  cancel.textContent = t('ovpCancel');
  cancel.onclick = () => ctrl.abort();
  loading.append(span, cancel);
  results.appendChild(loading);
  fetchInBounds(cfg.url, map.getBounds(), { filter, limit: cfg.limit, fallbackName, endpoints: cfg.endpoints, signal: ctrl.signal })
    .then(hits => renderResults(map, results, hits, (r) => {
      createPoi(map, { lat: r.lat, lng: r.lng, ...resultPoiFields(r) });
      renumberAndRoute(map);
    }, t('ovpAdd'), icon, cfg.limit))
    .catch(e => { results.textContent = (e && e.name === 'AbortError') ? t('ovpCancelled') : t('ovpError'); });
}

// A2 — Kategorie-Suche im Ausschnitt (aus dem Suchfeld).
function runCategorySearch(map, cfg, preset) {
  const results = openOvpFloatingPanel(map, `${preset.icon} ${presetLabel(preset)}`);
  runOvpSearch(map, cfg, preset.filter, results, preset.icon, presetLabelOne(preset));
}

// Weg 2 — Freitext-Suche (Name/Marke/Betreiber) im Ausschnitt, z. B. „Edeka".
function runFreeTextSearch(map, cfg, text) {
  const results = openOvpFloatingPanel(map, `🔎 „${text}"`);
  const filter = nameBrandFilter(text);
  if (!filter) { results.textContent = t('ovpBadTag'); return; }
  runOvpSearch(map, cfg, filter, results, '🔎', text);
}

// Alle Treffer als GECLUSTERTE Vorschau-Marker auf die Karte legen und die
// NÄCHSTEN (bis LIST_CAP) zusätzlich als Liste zeigen (Liste ↔ Karte verknüpft).
// So bleiben auch viele hundert/tausend Treffer flüssig: die Karte clustert, die
// Liste bleibt kurz; weiter entfernte Treffer picken man direkt auf der Karte.
const LIST_CAP = 60;
async function renderResults(map, container, hits, onPick, actionLabel, icon = '', limit = 0) {
  container.textContent = '';
  try { await ensureClusterLib(); } catch (_) { /* Fallback: einfache Ebene */ }
  const layer = ensurePreviewLayer(map);
  layer.clearLayers();
  if (!hits.length) { container.textContent = t('ovpNone'); return; }

  // Kopf: Die Karte zeigt ALLE Treffer (geclustert); die Liste bietet nur die
  // nächsten LIST_CAP einzeln zum Hinzufügen an. Wurde die Server-Obergrenze
  // (limit) erreicht, gibt es vermutlich noch mehr → dezenter Zoom-Hinweis.
  const shown = Math.min(LIST_CAP, hits.length);
  const truncated = limit && hits.length >= limit;
  const count = document.createElement('div');
  count.className = 'tl-ovp-count';
  count.textContent = truncated
    ? t('ovpCountMore', { n: hits.length, shown })
    : (hits.length > LIST_CAP
      ? t('ovpCountCapped', { n: hits.length, shown })
      : t('ovpCount', { n: hits.length }));
  container.appendChild(count);

  const markers = [];
  hits.forEach((r, idx) => {
    const inList = idx < LIST_CAP;
    const mk = L.marker([r.lat, r.lng], { icon: previewIcon(icon) });
    markers.push(mk);

    let item = null, addBtn = null;
    if (inList) {
      item = document.createElement('div');
      item.className = 'tl-ovp-item';
      const txt = document.createElement('div');
      txt.className = 'tl-ovp-item-text';
      const ttl = document.createElement('div');
      ttl.className = 'tl-ovp-item-title';
      const nameWithDist = r.dist != null ? `${r.name} · ${fmtDist(r.dist)}` : r.name;
      ttl.textContent = icon ? `${icon} ${nameWithDist}` : nameWithDist;
      txt.appendChild(ttl);
      if (r.wikipedia) {
        const w = document.createElement('div');
        w.className = 'tl-ovp-item-sub'; w.textContent = '📖 Wikipedia';
        txt.appendChild(w);
      }
      item.appendChild(txt);
      addBtn = document.createElement('button');
      addBtn.type = 'button'; addBtn.className = 'tl-ovp-add'; addBtn.textContent = actionLabel;
      item.appendChild(addBtn);
    }

    const markPicked = () => {
      if (item) { item.classList.add('tl-ovp-picked'); }
      if (addBtn) { addBtn.textContent = '✓'; addBtn.disabled = true; }
      mk.setOpacity(0.45);
    };
    const pick = () => { onPick(r); markPicked(); };
    if (addBtn) addBtn.onclick = ev => { ev.stopPropagation(); pick(); };

    // Popup am Marker (Inhalt als DOM, Handler beim Bauen gesetzt — kein popupopen-Wiring).
    const pop = document.createElement('div');
    pop.className = 'tl-ovp-pop';
    const pTtl = document.createElement('div');
    pTtl.className = 'tl-ovp-pop-title'; pTtl.textContent = (icon ? icon + ' ' : '') + r.name;
    pop.appendChild(pTtl);
    if (r.dist != null) {
      const pd = document.createElement('div');
      pd.className = 'tl-ovp-pop-dist'; pd.textContent = fmtDist(r.dist);
      pop.appendChild(pd);
    }
    const pBtns = document.createElement('div');
    pBtns.className = 'tl-ovp-pop-btns';
    const pAdd = document.createElement('button');
    pAdd.type = 'button'; pAdd.className = 'tl-ovp-pop-add'; pAdd.textContent = actionLabel;
    pAdd.onclick = () => { pick(); map.closePopup(); };
    const pMore = document.createElement('button');
    pMore.type = 'button'; pMore.className = 'tl-ovp-pop-more'; pMore.textContent = t('detailMore');
    pMore.onclick = () => {
      map.closePopup();
      openDetailPanel(map, {
        lat: r.lat, lng: r.lng, title: r.name, category: categoryFromTags(r.tags || {}),
        tags: r.tags || {}, osm: osmRefFromId(r.id), onAdd: () => pick(),
      });
    };
    pBtns.append(pAdd, pMore);
    pop.appendChild(pBtns);
    mk.bindPopup(pop);

    if (item) {
      mk.on('popupopen', () => item.classList.add('tl-ovp-hl'));
      mk.on('popupclose', () => item.classList.remove('tl-ovp-hl'));
      // Listeneintrag anklicken → den (ggf. geclusterten) Marker aufdecken + Popup.
      item.onclick = () => {
        if (layer.zoomToShowLayer) layer.zoomToShowLayer(mk, () => mk.openPopup());
        else { map.panTo([r.lat, r.lng]); mk.openPopup(); }
        item.scrollIntoView({ block: 'nearest' });
      };
      container.appendChild(item);
    }
  });
  layer.addLayers ? layer.addLayers(markers) : markers.forEach(m => layer.addLayer(m));
}

