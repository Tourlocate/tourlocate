// Gemeinsame Fabrik für einschaltbare Kamera-Marker-Overlays (Straßenfotos):
// lädt Punkte im sichtbaren Ausschnitt (bbox), zeigt Kamera-Marker; Klick =
// Popup mit Thumbnail + Link (nur live). Genutzt von Panoramax und Mapillary.
//
// Filter A (Antippen-zum-Erstellen): nur Punkt-Marker; leere Kartenflächen
// bleiben frei → Tippen dort legt weiterhin eine Station an. Ein Klick auf einen
// Kamera-Marker öffnet dessen Popup (erzeugt keinen POI).

const DEBOUNCE_MS = 400;

const CAM_SVG =
  '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#fff" '
  + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
  + '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>'
  + '<circle cx="12" cy="13" r="3.4"/></svg>';

// opts: { label, attributionHtml, iconClass, fetchInBounds(bbox,limit),
//         openText, hintText, minZoom=15, limit=150 }
// fetchInBounds liefert [{ id, lat, lng, thumb, url, attribution }].
export function createCameraOverlay(map, opts) {
  const { label, attributionHtml, iconClass = 'tl-cam', fetchInBounds,
          openText, hintText, minZoom = 15, limit = 150, onImageClick = null } = opts;

  const layer = L.layerGroup();
  map.layerControl?.addOverlay(layer, label);

  let active = false;
  let timer = null;
  let reqId = 0; // verwirft verspätete Antworten

  // „Reinzoomen"-Hinweis als kleines Control (nur bei aktivem Overlay + zu weit)
  const hint = L.control({ position: 'topright' });
  hint.onAdd = () => {
    const d = L.DomUtil.create('div', 'tl-cam-hint');
    d.textContent = hintText;
    return d;
  };
  const showHint = show => {
    if (show && !hint._map) hint.addTo(map);
    else if (!show && hint._map) map.removeControl(hint);
  };

  const icon = L.divIcon({ className: iconClass, html: CAM_SVG, iconSize: [22, 22], iconAnchor: [11, 11] });

  const addMarker = ph => {
    const m = L.marker([ph.lat, ph.lng], { icon });
    // Popup-Inhalt faul bauen (erst beim Öffnen → lädt nicht alle Thumbnails)
    m.bindPopup(() => {
      const d = document.createElement('div');
      d.className = 'tl-cam-pop';
      if (ph.thumb) {
        const img = document.createElement('img');
        img.className = 'tl-cam-thumb'; img.src = ph.thumb; img.alt = '';
        let content = img;
        if (ph.pano) {
          // 360°/Equirektangular: nur den (am wenigsten verzerrten) Mittel-
          // streifen in einem Crop-Rahmen zeigen → wirkt wie ein normales Foto,
          // ohne die Abdeckung zu verlieren. Vollansicht per Klick.
          img.classList.add('tl-cam-pano');
          const wrap = document.createElement('div');
          wrap.className = 'tl-cam-panowrap';
          wrap.appendChild(img);
          content = wrap;
        }
        if (onImageClick) {
          // Großansicht IN Tourlocate (Lightbox) statt Wechsel zur Fremd-Seite.
          const btn = document.createElement('button');
          btn.type = 'button'; btn.className = 'tl-cam-thumbbtn';
          btn.onclick = () => onImageClick(ph);
          btn.appendChild(content);
          d.appendChild(btn);
        } else {
          const a = document.createElement('a');
          a.href = ph.url; a.target = '_blank'; a.rel = 'noopener';
          a.appendChild(content);
          d.appendChild(a);
        }
      }
      const open = document.createElement('a');
      open.href = ph.url; open.target = '_blank'; open.rel = 'noopener';
      open.textContent = openText;
      d.appendChild(open);
      if (ph.attribution) {
        const credit = document.createElement('div');
        credit.className = 'tl-credit';
        credit.textContent = ph.attribution;
        d.appendChild(credit);
      }
      return d;
    });
    layer.addLayer(m);
  };

  const refresh = () => {
    if (!active) return;
    if (map.getZoom() < minZoom) {
      layer.clearLayers();
      showHint(true);
      return;
    }
    showHint(false);
    const b = map.getBounds();
    const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()];
    const my = ++reqId;
    fetchInBounds(bbox, limit).then(photos => {
      if (!active || my !== reqId) return; // überholte/abgeschaltete Antwort
      layer.clearLayers();
      photos.forEach(addMarker);
    }).catch(() => { /* still bleiben; nächster moveend versucht es erneut */ });
  };

  const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, DEBOUNCE_MS); };

  map.on('overlayadd', e => {
    if (e.layer !== layer) return;
    active = true;
    if (attributionHtml) map.attributionControl.addAttribution(attributionHtml);
    map.on('moveend', schedule);
    refresh();
  });
  map.on('overlayremove', e => {
    if (e.layer !== layer) return;
    active = false;
    reqId++; // laufende Antwort verwerfen
    clearTimeout(timer);
    map.off('moveend', schedule);
    if (attributionHtml) map.attributionControl.removeAttribution(attributionHtml);
    showHint(false);
    layer.clearLayers();
  });
}
