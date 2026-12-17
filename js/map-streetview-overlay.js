// 4b (Teil 2) — Panoramax-Straßenfoto-Overlay: einschaltbare Kartenebene mit
// Kamera-Markern im sichtbaren Ausschnitt. Rein zum Stöbern/Verlinken (live);
// zum Übernehmen eines Fotos als POI-Bild dient die Dialog-Aktion (Teil 1).
//
// Die Overlay-Mechanik (Marker, Zoom-Gate, Debounce, Popup) liegt gemeinsam in
// map-photo-overlay.js (auch von Mapillary genutzt). Panoramax ist key-los und
// CORS-fähig → kein Proxy; Fotos sind CC-BY-SA (Attribution eingeblendet).

import { t } from './map-i18n.js';
import { fetchStreetPhotosInBounds } from './map-streetview.js';
import { createCameraOverlay } from './map-photo-overlay.js';

export function setupStreetviewOverlay(map) {
  createCameraOverlay(map, {
    label: t('streetOverlay'),
    attributionHtml: '<a href="https://panoramax.xyz" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA)',
    iconClass: 'tl-cam',
    fetchInBounds: fetchStreetPhotosInBounds,
    openText: t('streetOpenOn'),
    hintText: t('streetOverlayHint'),
  });
}
