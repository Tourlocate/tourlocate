// Router-Adapter: einheitliche Routenberechnung → { coords:[[lat,lng],…], km }.
// Zeichnet nichts selbst — map-core zeichnet die Geometrie wie bei Luftlinie/
// Track. Ersetzt die Leaflet Routing Machine: Tourlocate braucht nur Geometrie
// + Distanz (keine Abbiegehinweise), damit auch Nicht-OSRM-Engines (später
// GraphHopper/Valhalla) über denselben, uniformen Weg laufen.
//
// Erste Engine: OSRM (direkter fetch, GeoJSON-Geometrie). Der engine-Parameter
// ist für weitere Implementierungen vorgesehen (P1, Folge-PRs).

// OSRM: serviceUrl = Basis inkl. Profil-Instanz (z. B.
// https://routing.openstreetmap.de/routed-car/route/v1). Pfad danach:
// /{profil}/{lng,lat;…}. Das Profilsegment ist bei festen Instanzen (FOSSGIS)
// bedeutungslos, muss aber syntaktisch da sein → 'driving'.
export async function routeOsrm(serviceUrl, waypoints) {
  const coords = waypoints.map(w => `${w.lng},${w.lat}`).join(';');
  const url = `${serviceUrl}/driving/${coords}?overview=full&geometries=geojson`;
  const res = await fetch(url);
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  if (data.code && data.code !== 'Ok') throw new Error(data.code);
  const r = data.routes && data.routes[0];
  if (!r || !r.geometry) throw new Error('no route');
  return {
    coords: r.geometry.coordinates.map(c => [c[1], c[0]]), // [lng,lat] → [lat,lng]
    km: (r.distance || 0) / 1000,
  };
}
