// 4b — Straßenfotos (Panoramax): das nächste Foto finden, das eine Station im
// Blickfeld hat, zum Übernehmen als POI-Bild.
//
// Panoramax ist key-los und per CORS direkt aus dem Browser abfragbar (kein
// Proxy nötig) — sowohl die Such-API als auch die Bild-Assets. Die Fotos sind
// offen lizenziert (meist CC-BY-SA) → mit Attribution speicher- und
// exportierbar, genau wie die Wikipedia-/Commons-Bilder (4a). Mapillary wäre
// die größere, aber token-pflichtige und „nur live"-Alternative und kommt
// separat (nach der Admin-Config, Phase 0 der Roadmap).
//
// Die Suche (place_position + place_fov_tolerance liefert Fotos, die den Punkt
// ANSEHEN) ist angelehnt an osmapp (github.com/zbycz/osmapp, GPL-3.0).

const PANORAMAX = 'https://api.panoramax.xyz';

// Öffnet das Foto im Panoramax-Viewer (trägt volle Autor-/Lizenzangaben).
export function panoramaxPhotoUrl(id) {
  return `${PANORAMAX}/#focus=pic&pic=${id}`;
}

// Nächstes Foto, das die Position (lat/lng) im Sichtfeld hat, oder null bei
// fehlender Abdeckung. Ergebnis:
//   { id, img, thumb, url, attribution, attributionUrl, date }
// `img` = Standardauflösung (gut als POI-Bild; fileToDataURL verkleinert eh),
// `attribution` = „Produzent · Lizenz", `attributionUrl` = Panoramax-Foto-Seite.
export async function fetchStreetPhoto(lat, lng) {
  // place_position erwartet lng,lat; place_fov_tolerance=50 → Fotos, die den
  // Punkt tatsächlich zeigen; place_distance in Metern.
  const url = `${PANORAMAX}/api/search`
    + `?place_position=${lng},${lat}&place_distance=3-40&place_fov_tolerance=50&limit=1`;
  const res = await fetch(url, { cache: 'no-store' });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  const f = (data.features || [])[0];
  if (!f) return null;

  const assets = f.assets || {};
  const props = f.properties || {};

  return {
    id: f.id,
    img: assets.sd?.href || assets.hd?.href || assets.thumb?.href || '',
    thumb: assets.thumb?.href || assets.sd?.href || '',
    url: panoramaxPhotoUrl(f.id),
    attribution: featureAttribution(f),
    attributionUrl: panoramaxPhotoUrl(f.id),
    date: props.datetime || '',
  };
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
      url: panoramaxPhotoUrl(f.id),
      attribution: featureAttribution(f),
    };
  }).filter(p => typeof p.lat === 'number' && typeof p.lng === 'number');
}
