// Router-Adapter: einheitliche Routenberechnung → { coords:[[lat,lng],…], km }.
// Zeichnet nichts selbst — map-core zeichnet die Geometrie wie bei Luftlinie/
// Track. Ersetzt die Leaflet Routing Machine: Tourlocate braucht nur Geometrie
// + Distanz (keine Abbiegehinweise), damit alle Engines über denselben,
// uniformen Weg laufen.
//
// Engines: OSRM (GeoJSON-Geometrie), GraphHopper (points_encoded=false →
// GeoJSON), Valhalla (encoded polyline6 → selbst dekodiert). Welche Engine
// genutzt wird, bestimmt der Admin (window.TL_EDITOR.integrations.routing);
// ohne Config gilt der FOSSGIS-OSRM-Standard (unverändertes Verhalten).

import { ROUTING_PROFILES } from './map-config.js';

// ---- OSRM ------------------------------------------------------------
// serviceUrl = Basis inkl. Profil-Instanz (z. B.
// https://routing.openstreetmap.de/routed-car/route/v1). Pfad danach:
// /{profil}/{lng,lat;…}; das Profilsegment ist bei festen Instanzen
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

// ---- GraphHopper -----------------------------------------------------
// baseUrl endet vor /route (z. B. https://graphhopper.com/api/1 oder die
// eigene Instanz). points_encoded=false liefert GeoJSON. Key nur anhängen,
// wenn gesetzt (eigene Instanzen brauchen oft keinen).
const GH_PROFILE = { car: 'car', bike: 'bike', foot: 'foot' };

function parseGraphHopper(data) {
  const path = data.paths && data.paths[0];
  if (!path || !path.points) throw new Error('no route');
  return {
    coords: path.points.coordinates.map(c => [c[1], c[0]]),
    km: (path.distance || 0) / 1000,
  };
}

export async function routeGraphHopper(baseUrl, profile, waypoints, key) {
  const pts = waypoints.map(w => `point=${w.lat},${w.lng}`).join('&');
  const url = `${baseUrl.replace(/\/$/, '')}/route?${pts}`
    + `&profile=${GH_PROFILE[profile] || 'car'}&points_encoded=false&instructions=false`
    + (key ? `&key=${encodeURIComponent(key)}` : '');
  const res = await fetch(url);
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  return parseGraphHopper(await res.json());
}

// GraphHopper über den Server-Proxy (app/api/route.php): der Key bleibt
// serverseitig. Relative URL → funktioniert nur im Editor (/app/…). Der Proxy
// ergänzt Profil-Mapping/Key und reicht die GraphHopper-Antwort 1:1 durch.
export async function routeGraphHopperProxy(profile, waypoints) {
  const points = waypoints.map(w => `${w.lat},${w.lng}`).join(';');
  const url = `api/route.php?points=${encodeURIComponent(points)}&profile=${encodeURIComponent(profile)}`;
  const res = await fetch(url);
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  return parseGraphHopper(await res.json());
}

// ---- Valhalla --------------------------------------------------------
// Standard-Google-Polyline-Dekodierung; Valhalla nutzt Präzision 6.
function decodePolyline(str, precision = 6) {
  let index = 0, lat = 0, lng = 0;
  const coords = [];
  const factor = Math.pow(10, precision);
  while (index < str.length) {
    let result = 1, shift = 0, b;
    do { b = str.charCodeAt(index++) - 63 - 1; result += b << shift; shift += 5; } while (b >= 0x1f);
    lat += (result & 1) ? ~(result >> 1) : (result >> 1);
    result = 1; shift = 0;
    do { b = str.charCodeAt(index++) - 63 - 1; result += b << shift; shift += 5; } while (b >= 0x1f);
    lng += (result & 1) ? ~(result >> 1) : (result >> 1);
    coords.push([lat / factor, lng / factor]);
  }
  return coords;
}

const VALHALLA_COSTING = { car: 'auto', bike: 'bicycle', foot: 'pedestrian' };

export async function routeValhalla(baseUrl, profile, waypoints) {
  const body = {
    locations: waypoints.map(w => ({ lat: w.lat, lon: w.lng })),
    costing: VALHALLA_COSTING[profile] || 'auto',
    directions_options: { units: 'kilometers' },
  };
  const res = await fetch(`${baseUrl.replace(/\/$/, '')}/route`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  const trip = data.trip;
  if (!trip || trip.status !== 0) throw new Error(trip ? trip.status_message : 'no trip');
  const coords = [];
  (trip.legs || []).forEach(leg => {
    decodePolyline(leg.shape, 6).forEach(c => coords.push(c));
  });
  return { coords, km: trip.summary ? trip.summary.length : 0 };
}

// ---- BRouter ---------------------------------------------------------
// Spezialist fürs Rad-/Wander-/Fuß-Routing mit anpassbaren Profilen. API:
// {base}/brouter?lonlats=lon,lat|…&profile=…&format=geojson → GeoJSON-LineString
// ([lon,lat(,alt)]). Distanz steckt in properties['track-length'] (Meter).
// Key-los; baseUrl ist der BRouter-Endpunkt (brouter.de o. eigene Instanz).
const BROUTER_PROFILE = { car: 'car-fast', bike: 'trekking', foot: 'hiking-mountain' };

export async function routeBrouter(baseUrl, profile, waypoints) {
  const base = baseUrl.replace(/\/$/, '');
  const endpoint = /\/brouter$/.test(base) ? base : base + '/brouter';
  const lonlats = waypoints.map(w => `${w.lng},${w.lat}`).join('|');
  const url = `${endpoint}?lonlats=${lonlats}`
    + `&profile=${BROUTER_PROFILE[profile] || 'trekking'}&alternativeidx=0&format=geojson`;
  const res = await fetch(url);
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const data = await res.json();
  const feat = data.features && data.features[0];
  if (!feat || !feat.geometry || !Array.isArray(feat.geometry.coordinates)) throw new Error('no route');
  const km = (Number(feat.properties && feat.properties['track-length']) || 0) / 1000;
  return {
    coords: feat.geometry.coordinates.map(c => [c[1], c[0]]), // [lon,lat(,alt)] → [lat,lng]
    km,
  };
}

// ---- Dispatcher ------------------------------------------------------
// routing = window.TL_EDITOR.integrations.routing ODER undefined (statische
// App / nicht konfiguriert → FOSSGIS-OSRM-Standard). engine 'none' = aus.
export function routingEnabled(routing) {
  return (routing?.engine || '') !== 'none';
}

export function route(routing, profile, waypoints) {
  const engine = routing?.engine || '';
  const url = routing?.url || '';
  if (engine === 'none') return Promise.reject(new Error('routing disabled'));
  // GraphHopper: über den Server-Proxy (Key serverseitig) oder direkt mit Key.
  if (engine === 'graphhopper' && routing?.proxy) return routeGraphHopperProxy(profile, waypoints);
  if (engine === 'graphhopper' && url) return routeGraphHopper(url, profile, waypoints, routing.key);
  if (engine === 'valhalla' && url) return routeValhalla(url, profile, waypoints);
  if (engine === 'brouter' && url) return routeBrouter(url, profile, waypoints);
  if (engine === 'osrm' && url) return routeOsrm(url.replace('{profile}', profile), waypoints);
  // Standard: FOSSGIS-OSRM (unverändertes Verhalten)
  return routeOsrm(ROUTING_PROFILES[profile] || ROUTING_PROFILES.car, waypoints);
}
