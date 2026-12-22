// Mapillary-Straßenfoto-Overlay (optional). Im Gegensatz zu Panoramax
// TOKEN-pflichtig und laut Meta-/Mapillary-Nutzungsbedingungen nur LIVE
// anzeigbar (nicht speichern/ablegen) → daher ausschließlich als Overlay,
// NIE als POI-Bild oder im Export. Der Token kommt aus dem Admin-Bereich
// (window.TL_EDITOR.integrations.mapillary.token) und ist read-only; dass er im
// Client sichtbar ist, ist bei Mapillary-Client-Tokens vorgesehen (wie bei
// osmapp). Overlay-Mechanik gemeinsam in map-photo-overlay.js.

import { t } from './map-i18n.js';
import { createCameraOverlay } from './map-photo-overlay.js';

const GRAPH = 'https://graph.mapillary.com/images';

// Bilder im sichtbaren Ausschnitt. bbox = [minLng, minLat, maxLng, maxLat].
// Liefert [{id, lat, lng, thumb, url, attribution}].
export async function fetchMapillaryImagesInBounds(bbox, token, limit = 150) {
  const [w, s, e, n] = bbox;
  const url = `${GRAPH}?access_token=${encodeURIComponent(token)}`
    + '&fields=id,thumb_256_url,computed_geometry,geometry,camera_type'
    + `&bbox=${w},${s},${e},${n}&limit=${limit}`;
  const res = await fetch(url, { cache: 'no-store' });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  // 360°-Aufnahmen werden NICHT ausgeblendet, sondern im Overlay nur mittig
  // beschnitten (sonst als flaches Thumbnail verzerrt). camera_type bei 360:
  // spherical/equirectangular.
  const isPano = ct => { ct = (ct || '').toLowerCase(); return ct === 'spherical' || ct === 'equirectangular'; };
  return (data.data || []).map(im => {
    const g = im.computed_geometry || im.geometry;
    const c = g && g.coordinates; // [lng, lat]
    if (!c) return null;
    return {
      id: im.id,
      lat: c[1], lng: c[0],
      thumb: im.thumb_256_url || '',
      url: `https://www.mapillary.com/app/?pKey=${im.id}&focus=photo`,
      attribution: 'Mapillary (CC-BY-SA)',
      pano: isPano(im.camera_type),
    };
  }).filter(Boolean);
}

export function setupMapillaryOverlay(map, token) {
  createCameraOverlay(map, {
    label: t('mapillaryOverlay'),
    attributionHtml: '<a href="https://www.mapillary.com" target="_blank" rel="noopener">Mapillary</a>',
    iconClass: 'tl-cam-mapillary',
    fetchInBounds: (bbox, limit) => fetchMapillaryImagesInBounds(bbox, token, limit),
    openText: t('mapillaryOpenOn'),
    hintText: t('streetOverlayHint'),
  });
}
