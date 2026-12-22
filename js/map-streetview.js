// 4b — Straßenfotos (Panoramax) für das einschaltbare Karten-Overlay.
//
// Panoramax ist key-los und per CORS direkt aus dem Browser abfragbar (kein
// Proxy nötig). Fotos sind offen lizenziert (meist CC-BY-SA). Das Overlay
// (map-streetview-overlay.js) nutzt die bbox-Suche und zeigt Kamera-Marker;
// als POI-Bild eignen sich die (oft 360°-)Straßenaufnahmen nicht, daher gibt
// es dafür bewusst KEINE Dialog-Übernahme.
//
// Die Suche ist angelehnt an osmapp (github.com/zbycz/osmapp, GPL-3.0).

const PANORAMAX = 'https://api.panoramax.xyz';

// Öffnet das Foto im Panoramax-Viewer (trägt volle Autor-/Lizenzangaben).
export function panoramaxPhotoUrl(id) {
  return `${PANORAMAX}/#focus=pic&pic=${id}`;
}

// 360°/Panorama-Aufnahme? Panoramax markiert sie über das Sichtfeld
// (pers:interior_orientation.field_of_view = 360 bei equirektangular). Solche
// Bilder werden NICHT ausgeblendet, sondern im Overlay nur mittig beschnitten
// (map-photo-overlay.js), damit das Thumbnail nicht verzerrt wirkt.
function isPanoramic(f) {
  const io = (f.properties || {})['pers:interior_orientation'] || {};
  const fov = io.field_of_view;
  return typeof fov === 'number' && fov >= 180;
}

// 360°-Equirektangular-Bild auf einen flachen Mittelstreifen beschneiden (für
// die POI-Bild-Übernahme). Lädt das Bild CORS-fähig und zeichnet den zentralen
// Ausschnitt (≈ Vorwärtsblick, geringste Verzerrung) auf ein Canvas → JPEG-
// Data-URL. Panoramax-Bilder sind CORS-fähig → Canvas bleibt „sauber".
export function cropEquirectToFlat(url) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => {
      const w = img.naturalWidth, h = img.naturalHeight;
      const cw = Math.round(w * 0.34), ch = Math.round(h * 0.46); // zentrale ~34%×46%
      const sx = Math.round((w - cw) / 2), sy = Math.round((h - ch) / 2);
      const canvas = document.createElement('canvas');
      canvas.width = cw; canvas.height = ch;
      try {
        canvas.getContext('2d').drawImage(img, sx, sy, cw, ch, 0, 0, cw, ch);
        resolve(canvas.toDataURL('image/jpeg', 0.85));
      } catch (e) { reject(e); }
    };
    img.onerror = () => reject(new Error('image load'));
    img.src = url;
  });
}

// Produzent · Lizenz aus einem Panoramax-Feature.
function featureAttribution(f) {
  const props = f.properties || {};
  const producer = props['geovisio:producer']
    || (f.providers || []).find(p => (p.roles || []).includes('producer'))?.name
    || '';
  const license = props.license || '';
  return [producer, license].filter(Boolean).join(' · ') || 'Panoramax';
}

// Kamera-Positionen im sichtbaren Ausschnitt (für das Overlay). bbox =
// [minLng, minLat, maxLng, maxLat]. Liefert bis zu `limit` Punkte
// [{id, lat, lng, thumb, url, attribution}].
export async function fetchStreetPhotosInBounds(bbox, limit = 150) {
  const url = `${PANORAMAX}/api/search?bbox=${bbox.join(',')}&limit=${limit}`;
  const res = await fetch(url, { cache: 'no-store' });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  return (data.features || []).map(f => {
    const [lng, lat] = f.geometry?.coordinates || [];
    const assets = f.assets || {};
    return {
      id: f.id,
      lat, lng,
      thumb: assets.thumb?.href || assets.sd?.href || '',
      // Größeres Bild für die Lightbox (hd/sd, sonst thumb).
      full: assets.hd?.href || assets.sd?.href || assets.thumb?.href || '',
      url: panoramaxPhotoUrl(f.id),
      attribution: featureAttribution(f),
      pano: isPanoramic(f),
    };
  }).filter(p => typeof p.lat === 'number' && typeof p.lng === 'number');
}
