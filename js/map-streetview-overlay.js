// 4b (Teil 2) — Panoramax-Straßenfoto-Overlay: einschaltbare Kartenebene mit
// Kamera-Markern im sichtbaren Ausschnitt. Rein zum Stöbern/Verlinken (live);
// zum Übernehmen eines Fotos als POI-Bild dient die Dialog-Aktion (Teil 1).
//
// Filter A (Antippen-zum-Erstellen): Das Overlay besteht nur aus Punkt-Markern;
// leere Kartenflächen bleiben frei → Tippen dort legt weiterhin eine Station an.
// Ein Klick auf einen Kamera-Marker öffnet dessen Popup (erzeugt keinen POI).
//
// Key-los und CORS-fähig → kein Proxy. Panoramax-Fotos sind CC-BY-SA; die
// Ebene blendet die Panoramax-Namensnennung ein, jeder Marker zusätzlich
// Produzent · Lizenz.

import { t } from './map-i18n.js';
import { fetchStreetPhotosInBounds } from './map-streetview.js';

const MIN_ZOOM = 15;          // darunter zu viele Fotos → nur Hinweis
const LIMIT = 150;            // Marker-Obergrenze pro Ausschnitt
const DEBOUNCE_MS = 400;
const ATTR = '<a href="https://panoramax.xyz" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA)';

const CAM_SVG =
  '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#fff" '
  + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
  + '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>'
  + '<circle cx="12" cy="13" r="3.4"/></svg>';

export function setupStreetviewOverlay(map) {
  const layer = L.layerGroup();
  map.layerControl?.addOverlay(layer, t('streetOverlay'));

  let active = false;
  let timer = null;
  let reqId = 0; // verwirft verspätete Antworten

  // „Reinzoomen"-Hinweis als kleines Control (nur bei aktivem Overlay + zu weit)
  const hint = L.control({ position: 'topright' });
  hint.onAdd = () => {
    const d = L.DomUtil.create('div', 'tl-cam-hint');
    d.textContent = t('streetOverlayHint');
    return d;
  };
  const showHint = show => {
    if (show && !hint._map) hint.addTo(map);
    else if (!show && hint._map) map.removeControl(hint);
  };

  const camIcon = L.divIcon({
    className: 'tl-cam', html: CAM_SVG, iconSize: [22, 22], iconAnchor: [11, 11],
  });

  const addMarker = ph => {
    const m = L.marker([ph.lat, ph.lng], { icon: camIcon });
    // Popup-Inhalt faul bauen (erst beim Öffnen → lädt nicht 150 Thumbnails)
    m.bindPopup(() => {
      const d = document.createElement('div');
      d.className = 'tl-cam-pop';
      if (ph.thumb) {
        const a = document.createElement('a');
        a.href = ph.url; a.target = '_blank'; a.rel = 'noopener';
        const img = document.createElement('img');
        img.className = 'tl-cam-thumb'; img.src = ph.thumb; img.alt = '';
        a.appendChild(img);
        d.appendChild(a);
      }
      const open = document.createElement('a');
      open.href = ph.url; open.target = '_blank'; open.rel = 'noopener';
      open.textContent = t('streetOpenOn');
      d.appendChild(open);
      const credit = document.createElement('div');
      credit.className = 'tl-credit';
      credit.textContent = ph.attribution;
      d.appendChild(credit);
      return d;
    });
    layer.addLayer(m);
  };

  const refresh = () => {
    if (!active) return;
    if (map.getZoom() < MIN_ZOOM) {
      layer.clearLayers();
      showHint(true);
      return;
    }
    showHint(false);
    const b = map.getBounds();
    const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()];
    const my = ++reqId;
    fetchStreetPhotosInBounds(bbox, LIMIT).then(photos => {
      if (!active || my !== reqId) return; // überholte/abgeschaltete Antwort
      layer.clearLayers();
      photos.forEach(addMarker);
    }).catch(() => { /* still bleiben; nächster moveend versucht es erneut */ });
  };

  const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, DEBOUNCE_MS); };

  map.on('overlayadd', e => {
    if (e.layer !== layer) return;
    active = true;
    map.attributionControl.addAttribution(ATTR);
    map.on('moveend', schedule);
    refresh();
  });
  map.on('overlayremove', e => {
    if (e.layer !== layer) return;
    active = false;
    reqId++; // laufende Antwort verwerfen
    clearTimeout(timer);
    map.off('moveend', schedule);
    map.attributionControl.removeAttribution(ATTR);
    showHint(false);
    layer.clearLayers();
  });
}
