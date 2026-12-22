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

import { freeTagFilter, fetchNearby, fetchInBounds } from './map-overpass.js';
import { OVERPASS_PRESETS, presetLabel, matchPresets } from './overpass-presets.js';
import { createPoi, renumberAndRoute } from './map-pois.js';
import { t, getLang } from './map-i18n.js';

const fmtDist = m => m == null ? '' : (m < 1000
  ? `${Math.round(m)} m`
  : `${(m / 1000).toLocaleString(getLang(), { maximumFractionDigits: 1 })} km`);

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
      };
      L.DomEvent.on(btn, 'click', L.DomEvent.stop);
      L.DomEvent.on(btn, 'click', toggle);

      searchBtn.onclick = async () => {
        const filter = picker.getFilter();
        if (!filter) { results.textContent = t('ovpBadTag'); return; }
        searchBtn.disabled = true;
        results.textContent = t('ovpSearching');
        try {
          const hits = await fetchInBounds(cfg.url, map.getBounds(), { filter });
          renderResults(results, hits, (r) => {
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
    name: `${p.icon} ${presetLabel(p)} — ${t('ovpInView')}`,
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
  close.onclick = () => { panel.style.display = 'none'; };
  head.append(title, close);
  panel.appendChild(head);
  const results = document.createElement('div');
  results.className = 'tl-ovp-results';
  results.textContent = t('ovpSearching');
  panel.appendChild(results);

  fetchInBounds(cfg.url, map.getBounds(), { filter: preset.filter })
    .then(hits => renderResults(results, hits, (r) => {
      createPoi(map, { lat: r.lat, lng: r.lng, ...resultPoiFields(r) });
      renumberAndRoute(map);
    }, t('ovpAdd'), preset.icon))
    .catch(() => { results.textContent = t('ovpError'); });
}

// Trefferliste rendern. onPick(r) wird beim Antippen eines Treffers aufgerufen;
// actionLabel ist der Text des Aktions-Buttons je Treffer; icon das (Kategorie-)
// Symbol, das jedem Treffer vorangestellt wird.
function renderResults(container, hits, onPick, actionLabel, icon = '') {
  container.textContent = '';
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
    add.onclick = ev => {
      ev.stopPropagation();
      onPick(r);
      add.textContent = '✓';
      add.disabled = true;
    };
    item.appendChild(add);
    container.appendChild(item);
  });
}

// ---- (B) POI-Dialog-Baustein „Ort aus OSM übernehmen" ----------------------
// Baut Button + Ergebnisbereich und hängt sie an `container`. `getLatLng()`
// liefert die aktuelle Markerposition; `apply(r)` übernimmt einen Treffer in den
// POI (von map-ui.js gestellt, damit es Name/Wikipedia/Position dort setzt).
export function buildDialogOverpass(container, cfg, getLatLng, apply) {
  if (!cfg || !cfg.enabled || !cfg.url) return;

  const row = document.createElement('div');
  row.className = 'tl-form-row';
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.textContent = t('ovpNearby');
  row.appendChild(btn);
  container.appendChild(row);

  const picker = buildCategoryPicker();
  picker.el.style.display = 'none';
  container.appendChild(picker.el);

  const results = document.createElement('div');
  results.className = 'tl-ovp-results';
  results.style.display = 'none';
  container.appendChild(results);

  btn.onclick = async ev => {
    ev.stopPropagation();
    // Erster Klick: Kategorie-Auswahl zeigen; erneuter Klick: suchen.
    if (picker.el.style.display === 'none') {
      picker.el.style.display = 'block';
      btn.textContent = t('ovpSearch');
      return;
    }
    const filter = picker.getFilter();
    if (!filter) { results.style.display = 'block'; results.textContent = t('ovpBadTag'); return; }
    btn.disabled = true;
    results.style.display = 'block';
    results.textContent = t('ovpSearching');
    try {
      const ll = getLatLng();
      const hits = await fetchNearby(cfg.url, ll.lat, ll.lng, { filter });
      renderResults(results, hits, (r) => { apply(r); results.style.display = 'none'; }, t('ovpUse'), picker.getIcon());
    } catch (e) {
      results.textContent = t('ovpError');
    } finally {
      btn.disabled = false;
    }
  };
}
