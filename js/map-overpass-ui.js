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

import { freeTagFilter, fetchInBounds } from './map-overpass.js';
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
// Eigene LayerGroup, klar getrennt von den nummerierten Tour-Stationen. Zeigt,
// WO die Overpass-Treffer liegen, damit man gezielt welche auswählen kann.
function ensurePreviewLayer(map) {
  if (!map._ovpPreview) map._ovpPreview = L.layerGroup().addTo(map);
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
  if (!cfg || !cfg.enabled || !cfg.url) return;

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

      searchBtn.onclick = async () => {
        const filter = picker.getFilter();
        if (!filter) { results.textContent = t('ovpBadTag'); return; }
        searchBtn.disabled = true;
        results.textContent = t('ovpSearching');
        try {
          const hits = await fetchInBounds(cfg.url, map.getBounds(), { filter, fallbackName: picker.getFallbackName() });
          renderResults(map, results, hits, (r) => {
            createPoi(map, { lat: r.lat, lng: r.lng, ...resultPoiFields(r) });
            renumberAndRoute(map);
          }, t('ovpAdd'), picker.getIcon());
        } catch (e) {
          results.textContent = t('ovpError');
        } finally {
          searchBtn.disabled = false;
        }
      };
      return wrap;
    },
  });
  map.addControl(new Control());

  // A2 — Kategorie-Erkennung im Such(Geocoder)-Feld: Hooks setzen, die map-core
  // beim Tippen abfragt. Tippt man „Defibrillator", bietet das Suchfeld die
  // Kategorie an (neben Adressen); Auswahl sucht sie im Kartenausschnitt.
  map._ovpAugment = (query) => matchPresets(query, getLang()).map(p => ({
    name: `${p.icon} ${presetLabel(p)} · ${t('ovpCategory')}`,
    center: map.getCenter(),   // Platzhalter; markgeocode nutzt properties.tlPreset
    bbox: map.getBounds(),
    properties: { tlPreset: p },
  }));
  map._ovpPick = (preset) => runCategorySearch(map, cfg, preset);
}

// A2 — Overpass-Suche einer Kategorie im aktuellen Ausschnitt, ausgelöst aus dem
// Suchfeld. Zeigt die Treffer in einem schwebenden Panel (wiederverwendet).
function runCategorySearch(map, cfg, preset) {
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
  const head = document.createElement('div');
  head.className = 'tl-ovp-head';
  const title = document.createElement('strong');
  title.textContent = `${preset.icon} ${presetLabel(preset)}`;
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

  fetchInBounds(cfg.url, map.getBounds(), { filter: preset.filter, fallbackName: presetLabelOne(preset) })
    .then(hits => renderResults(map, results, hits, (r) => {
      createPoi(map, { lat: r.lat, lng: r.lng, ...resultPoiFields(r) });
      renumberAndRoute(map);
    }, t('ovpAdd'), preset.icon))
    .catch(() => { results.textContent = t('ovpError'); });
}

// Trefferliste rendern UND die Treffer als anklickbare Vorschau-Marker auf die
// Karte legen (2b): Liste ↔ Karte sind verknüpft (Listeneintrag anklicken springt
// zum Marker; Marker anklicken hebt den Eintrag hervor). onPick(r) übernimmt einen
// Treffer als Station; actionLabel = Button-Text; icon = Kategorie-Symbol.
function renderResults(map, container, hits, onPick, actionLabel, icon = '') {
  container.textContent = '';
  const layer = ensurePreviewLayer(map);
  layer.clearLayers();
  if (!hits.length) { container.textContent = t('ovpNone'); return; }
  hits.forEach(r => {
    const item = document.createElement('div');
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
      w.className = 'tl-ovp-item-sub';
      w.textContent = '📖 Wikipedia';
      txt.appendChild(w);
    }
    item.appendChild(txt);
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'tl-ovp-add';
    add.textContent = actionLabel;
    item.appendChild(add);

    // Vorschau-Marker auf der Karte
    const mk = L.marker([r.lat, r.lng], { icon: previewIcon(icon) }).addTo(layer);
    const markPicked = () => {
      item.classList.add('tl-ovp-picked');
      add.textContent = '✓'; add.disabled = true;
      mk.setOpacity(0.45);
    };
    const pick = () => { onPick(r); markPicked(); };
    add.onclick = ev => { ev.stopPropagation(); pick(); };

    // Popup am Marker (Inhalt als DOM, Handler beim Bauen gesetzt — s. Projekt-
    // konvention, kein popupopen-Wiring).
    const pop = document.createElement('div');
    pop.className = 'tl-ovp-pop';
    const pTtl = document.createElement('div');
    pTtl.className = 'tl-ovp-pop-title';
    pTtl.textContent = (icon ? icon + ' ' : '') + r.name;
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

    // Verknüpfung Liste ↔ Karte
    mk.on('popupopen', () => item.classList.add('tl-ovp-hl'));
    mk.on('popupclose', () => item.classList.remove('tl-ovp-hl'));
    item.onclick = () => { map.panTo([r.lat, r.lng]); mk.openPopup(); item.scrollIntoView({ block: 'nearest' }); };

    container.appendChild(item);
  });
}

