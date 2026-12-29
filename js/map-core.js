// Grundkarte, Layer, Suche & Routing

import { DEFAULT_VIEW, TILE_LAYERS, TRAIL_OVERLAYS } from './map-config.js';
import { getSetting } from './map-settings.js';
import { t } from './map-i18n.js';
import { haversineKm, shrinkLatLng } from './map-utils.js';
import { route, routingEnabled } from './map-routing.js';
import { buildGeocoder } from './map-geocoder.js';

export function initMap() {
  // Zoom unten rechts — oben links sitzt der Seitenleisten-Knopf
  const map = L.map('map', { zoomControl: false })
    .setView([DEFAULT_VIEW.lat, DEFAULT_VIEW.lng], DEFAULT_VIEW.zoom);
  L.control.zoom({ position: 'bottomright' }).addTo(map);

  TILE_LAYERS.OSM.addTo(map);

  map.markersLayer = L.featureGroup().addTo(map);
  map.routeLayer = L.featureGroup().addTo(map);
  map._routeReqId = 0; // Anfrage-Zähler: verwirft verspätete Routing-Antworten
  map._segCache = new Map(); // Abschnitts-Cache (P2): Segment-Schlüssel → {coords, km}

  // Zentraler App-Zustand: POIs sind die Quelle der Wahrheit,
  // Marker nur deren Darstellung.
  map.state = {
    pois: [],          // [{lat, lng, name, link, img, createdAt, marker}]
    routeCoords: [],   // aktuelle Verbindungs-Geometrie als [[lat,lng],...]
    track: null,       // importierte Aufzeichnung (lineMode 'track'): [[lat,lng],...]
    lockedSegments: new Map(), // feste Teilstücke (P?-Lock): lockKey → {coords, km}
    lastKm: 0,         // letzte Gesamtdistanz (für Neuzeichnen bei Sprachwechsel)
    undoStack: [],     // Zustands-Schnappschüsse für Rückgängig
    activeBase: TILE_LAYERS.OSM
  };

  // Admin-Auswahl, welche Basis-Layer angeboten werden (Server-Version, Phase 0:
  // window.TL_EDITOR.integrations.layers). Ohne Config (statische App) → alle.
  // OSM bleibt immer dabei (Standardkarte).
  const layerCfg = window.TL_EDITOR?.integrations?.layers;
  const baseLayers = layerCfg
    ? Object.fromEntries(Object.entries(TILE_LAYERS).filter(([k]) => k === 'OSM' || layerCfg[k] !== false))
    : TILE_LAYERS;

  // Eigene Basiskarten (admin-andockbar): zusätzliche XYZ-Kachel-Layer, die der
  // Betreiber als Name/URL/Attribution hinterlegt (z. B. andere Satellitenbilder).
  // crossOrigin wie bei den eingebauten Layern — nötig, damit der Offline-Export
  // die Kacheln auf ein Canvas zeichnen kann (Kachel-Server muss CORS erlauben).
  (layerCfg?.custom || []).forEach(c => {
    if (!c || !c.name || !c.url || baseLayers[c.name]) return;
    baseLayers[c.name] = L.tileLayer(c.url, {
      attribution: c.attribution || '',
      maxZoom: c.maxZoom || 19,
      crossOrigin: 'anonymous',
    });
  });

  // Overlays: POIs/Route immer; Wander-/Radwege (Waymarked Trails) als optionale,
  // abschaltbare Ebenen. Admin kann sie wie die Basiskarten ausblenden
  // (integrations.layers.trailsHiking/trailsCycling === false); ohne Config
  // (statische App) sind sie verfügbar (Default aus → stören nicht).
  const overlays = { POIs: map.markersLayer, Route: map.routeLayer };
  if (!layerCfg || layerCfg.trailsHiking !== false) overlays[t('layerHiking')] = TRAIL_OVERLAYS.hiking;
  if (!layerCfg || layerCfg.trailsCycling !== false) overlays[t('layerCycling')] = TRAIL_OVERLAYS.cycling;

  // Referenz behalten, damit optionale Overlays (z. B. Panoramax-Straßenfotos)
  // sich nachträglich per addOverlay einklinken können.
  map.layerControl = L.control.layers(baseLayers, overlays).addTo(map);
  map.on('baselayerchange', e => { map.state.activeBase = e.layer; });

  // Suche — Geocoder admin-wählbar (Nominatim/Photon/eigener Endpunkt, s.
  // map-geocoder.js), ergänzt um Overpass-Kategorien (A2). Die Kategorie-
  // Ergänzung ist ein optionaler Hook (`map._ovpAugment` / `_ovpPick`), den
  // map-overpass-ui.js nur setzt, wenn der Admin Overpass freigeschaltet hat —
  // ohne ihn verhält sich die Suche wie eine reine Adress-/Ortssuche. Ohne
  // Config (statische App) gilt Nominatim (unverändert).
  if (L.Control.Geocoder) {
    const geocoder = buildGeocoder(map, window.TL_EDITOR?.integrations?.geocoder);
    L.Control.geocoder({ defaultMarkGeocode: false, placeholder: t('searchPlaceholder'), geocoder })
      .on('markgeocode', e => {
        const g = e.geocode;
        // Kategorie-/Freitext-Treffer → Overpass-Suche im Ausschnitt (statt hinzoomen).
        const props = g && g.properties;
        if (props && (props.tlPreset || props.tlFreeText) && typeof map._ovpPick === 'function') {
          map._ovpPick(props);
          return;
        }
        // Flächentreffer → auf die Bounding-Box zoomen; Punkttreffer (z. B.
        // Photon-POIs ohne extent) → fester Zoom statt Maximalzoom.
        const bb = g && g.bbox;
        if (bb && bb.isValid() && !bb.getSouthWest().equals(bb.getNorthEast())) map.fitBounds(bb);
        else if (g && g.center) map.setView(g.center, 16);
        // Treffer als Station anbieten (Pin setzen): Popup mit „hinzufügen"-Knopf
        // am Fundort. Hook wird in map-pois gesetzt (hat createPoi) → kein neuer
        // Import-Zyklus in map-core.
        if (g && g.center && typeof map._offerStation === 'function') {
          map._offerStation(g.center, g.name || '');
        }
      })
      .addTo(map);
  }

  setupLocateControl(map);

  return map;
}

// Crosshair-Symbol für den "Mein Standort"-Knopf
const LOCATE_SVG =
  '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2b6cb0" '
  + 'stroke-width="2" stroke-linecap="round" aria-hidden="true">'
  + '<circle cx="12" cy="12" r="3.5"/>'
  + '<line x1="12" y1="1.5" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="22.5"/>'
  + '<line x1="1.5" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="22.5" y2="12"/></svg>';

// "Mein Standort"-Steuerung (unten rechts): zeigt die eigene Position als
// blauen Punkt mit Genauigkeitskreis und folgt (watch). Erneuter Klick
// stoppt. Nur über HTTPS/localhost verfügbar (Browser-Vorgabe).
function setupLocateControl(map) {
  let active = false;
  let dot = null;
  let ring = null;
  let firstFix = true;

  const btn = L.DomUtil.create('a');
  btn.href = '#';
  btn.title = t('locate');
  btn.setAttribute('role', 'button');
  btn.setAttribute('aria-label', t('locate'));
  btn.innerHTML = LOCATE_SVG;
  btn.style.cssText = 'display:flex;align-items:center;justify-content:center;width:30px;height:30px';

  // Gesamt-Deadline: Wie lange insgesamt gesucht wird, bevor aufgegeben wird
  // (unabhängig vom timeout je Einzelversuch unten). Vorübergehende Timeouts
  // laufen bis dahin weiter.
  const LOCATE_DEADLINE = 45000;
  let deadlineTimer = null;
  const clearDeadline = () => {
    if (deadlineTimer) { clearTimeout(deadlineTimer); deadlineTimer = null; }
  };

  // „Standort wird ermittelt…" erst nach kurzer Verzögerung einblenden, damit
  // ein schneller (Cache-)Fix nicht nur kurz aufblitzt.
  const STATUS_DELAY = 500;
  let statusTimer = null;
  const clearStatus = () => {
    if (statusTimer) { clearTimeout(statusTimer); statusTimer = null; }
  };

  const stop = () => {
    active = false;
    map.stopLocate();
    clearDeadline();
    clearStatus();
    btn.style.background = '';
    if (dot) { map.removeLayer(dot); dot = null; }
    if (ring) { map.removeLayer(ring); ring = null; }
    renderRouteInfo(map); // Pill zurück auf die Routen-Info
  };

  const start = () => {
    active = true;
    firstFix = true;
    btn.style.background = '#d2e3f7'; // aktiv hervorheben
    // Status erst nach STATUS_DELAY zeigen (kein Flackern bei schnellem Fix).
    clearStatus();
    statusTimer = setTimeout(() => {
      if (active && firstFix) document.getElementById('routeinfo').textContent = t('locating');
    }, STATUS_DELAY);
    // Gesamt-Deadline: kam bis hierhin kein Fix, aufgeben und ehrlich melden.
    clearDeadline();
    deadlineTimer = setTimeout(() => {
      if (!active) return;
      stop(); // räumt auf + setzt Pill zurück
      const ri = document.getElementById('routeinfo');
      ri.textContent = t('locateTimeout');
      // Meldung nach ein paar Sekunden von selbst verschwinden lassen,
      // sofern nicht inzwischen eine neue Suche läuft.
      setTimeout(() => { if (!active) renderRouteInfo(map); }, 6000);
    }, LOCATE_DEADLINE);
    // timeout großzügig: ein kalter GPS-Fix (v. a. in der nativen WebView)
    // dauert länger als Leaflets 10-s-Standard. maximumAge erlaubt, einen
    // wenige Sekunden alten Fix sofort zu nutzen, statt stur neu zu messen.
    map.locate({ watch: true, enableHighAccuracy: true, maxZoom: 16,
                 timeout: 30000, maximumAge: 10000 });
  };

  L.DomEvent.on(btn, 'click', e => {
    L.DomEvent.stop(e);
    active ? stop() : start();
  });

  map.on('locationfound', e => {
    if (!active) return;
    if (!dot) {
      dot = L.circleMarker(e.latlng, {
        radius: 7, color: '#fff', weight: 2,
        fillColor: '#2b6cb0', fillOpacity: 1, interactive: false
      }).addTo(map);
      ring = L.circle(e.latlng, {
        radius: e.accuracy, color: '#2b6cb0', weight: 1,
        fillColor: '#2b6cb0', fillOpacity: 0.12, interactive: false
      }).addTo(map);
    } else {
      dot.setLatLng(e.latlng);
      ring.setLatLng(e.latlng).setRadius(e.accuracy);
    }
    if (firstFix) {
      map.setView(e.latlng, Math.max(map.getZoom(), 15));
      firstFix = false;
      clearDeadline();      // geschafft — Gesamt-Timer stoppen
      clearStatus();        // evtl. noch ausstehenden „wird ermittelt"-Timer abbrechen
      renderRouteInfo(map); // Pill zurück auf die Routen-Info
    }
  });

  map.on('locationerror', e => {
    if (!active) return;
    // Nur bei echter Verweigerung der Freigabe (code 1) abbrechen + melden.
    if (e && e.code === 1 /* PERMISSION_DENIED */) {
      stop();
      alert(t('locateError'));
      return;
    }
    // Vorübergehender Fehler (Timeout code 3 / Position noch nicht verfügbar
    // code 2): den watch NICHT abwürgen — GPS wärmt sich evtl. noch auf und
    // fängt sich beim nächsten Versuch von selbst. Kein blockierender Dialog.
  });

  const ctrl = L.control({ position: 'bottomright' });
  ctrl.onAdd = () => {
    const div = L.DomUtil.create('div', 'leaflet-bar');
    div.appendChild(btn);
    L.DomEvent.disableClickPropagation(div);
    return div;
  };
  ctrl.addTo(map);
}

// Nach Profilwechsel aufrufen: Route neu rechnen (der Adapter liest das
// aktuelle Profil selbst; es gibt kein Routing-Control mehr).
export function applyRoutingSettings(map) {
  setRouteWaypoints(map);
}

export function renderRouteInfo(map) {
  const el = document.getElementById('routeinfo');
  if (map.state.lastKm > 0) {
    el.textContent = t('total', { km: map.state.lastKm.toFixed(1) });
    // Transparenz: wurde wegen Fehler/erschöpftem Kontingent auf Luftlinie
    // ausgewichen, kurz dazusagen (map._routingDegraded wird in routeBySegments
    // gesetzt).
    if (map._routingDegraded) el.textContent += ' · ' + t('routeDegraded');
  } else {
    el.textContent = '';
  }
}

// Abstand (in Metern), ab dem eine Station als "neben der Strecke"
// (nicht mehr auf dem Track) gilt. Kleinere Verschiebungen rasten wieder
// ein, größere lösen die Station von der Aufzeichnung.
export const TRACK_ON_M = 30;

// Index des Track-Punktes, der (lat,lng) am nächsten liegt. Quadratischer
// Abstand reicht für "am nächsten" (kein Wurzelziehen nötig).
export function snapToTrackIndex(track, lat, lng) {
  let best = 0;
  let bestD = Infinity;
  for (let i = 0; i < track.length; i++) {
    const dLat = track[i][0] - lat;
    const dLng = track[i][1] - lng;
    const d = dLat * dLat + dLng * dLng;
    if (d < bestD) { bestD = d; best = i; }
  }
  return best;
}

// Liegt die Station noch auf der Aufzeichnung? Rückgabe: { on, i } mit
// dem nächsten Track-Index i.
export function trackAnchor(track, lat, lng) {
  const i = snapToTrackIndex(track, lat, lng);
  const distM = haversineKm([[lat, lng], [track[i][0], track[i][1]]]) * 1000;
  return { on: distM <= TRACK_ON_M, i };
}

// P2 — Abschnitts-Routing: Jeder Abschnitt (POI i → i+1) wird EINZELN geroutet
// und unter einem Schlüssel aus Engine/URL/Profil + beiden Koordinaten
// zwischengespeichert. Verschiebt/ergänzt man eine Station, ändern sich nur die
// angrenzenden Abschnitte — alle übrigen kommen unverändert aus dem Cache. Das
// spart Anfragen und löst nebenbei das GraphHopper-5-Wegpunkte-Limit (jede
// Anfrage hat nur 2 Wegpunkte). Fehlt/floppt ein Abschnitt, fällt er auf die
// Luftlinie zurück (wird NICHT gecacht), damit die Route immer gezeichnet wird.
function segKey(routing, profile, a, b) {
  const eng = (routing && routing.engine) || '';
  const url = (routing && routing.url) || '';
  return `${eng}|${url}|${profile}|${a.lat},${a.lng}|${b.lat},${b.lng}`;
}

// Schlüssel eines FESTEN Teilstücks (Lock) — anders als segKey engine-/profil-
// UNABHÄNGIG (eine feste Linie bleibt fest, egal womit sonst geroutet wird) und
// auf 5 Nachkommastellen gerundet, damit er Save/Reload übersteht.
function lockKey(a, b) {
  const r = v => Math.round(v * 1e5) / 1e5;
  return `${r(a.lat)},${r(a.lng)}|${r(b.lat)},${r(b.lng)}`;
}
// Ist das Teilstück a→b als feste Strecke hinterlegt? Dann die gespeicherte
// Geometrie statt Routing verwenden.
function lockedSeg(map, a, b) {
  const ls = map.state.lockedSegments;
  return ls ? ls.get(lockKey(a, b)) : undefined;
}

// Ein Teilstück a→b als feste Strecke hinterlegen (coords = [[lat,lng],...]).
export function setLockedSegment(map, a, b, coords) {
  map.state.lockedSegments.set(lockKey(a, b), { coords, km: haversineKm(coords) });
}
// Lock eines Teilstücks aufheben (→ beim nächsten renumberAndRoute neu geroutet).
export function clearLockedSegment(map, a, b) {
  return map.state.lockedSegments.delete(lockKey(a, b));
}
// Für die UI: ist dieses Teilstück fest?
export function isSegmentLocked(map, a, b) {
  return !!lockedSeg(map, a, b);
}
// Gespeicherte Geometrie eines festen Teilstücks lesen ({coords, km}) — für das
// Teilen beim Setzen einer Zwischenstation.
export function getLockedSegment(map, a, b) {
  return lockedSeg(map, a, b);
}

// P3 (Hybrid Region + Fallback) — ein Abschnitt nutzt die PRIMÄR-Engine nur,
// wenn BEIDE Enden im Abdeckungsbereich liegen (z. B. eigener Regional-Server);
// sonst die FALLBACK-Engine (routing.fallback). Ohne coverage/fallback bleibt
// alles bei der Primär-Engine (unverändertes Verhalten).
function inCoverage(cov, p) {
  return !!cov && p.lat >= cov.south && p.lat <= cov.north && p.lng >= cov.west && p.lng <= cov.east;
}
function pickRouting(routing, a, b) {
  const cov = routing && routing.coverage;
  const fb = routing && routing.fallback;
  if (cov && fb && (!inCoverage(cov, a) || !inCoverage(cov, b))) return fb;
  return routing;
}
// Signatur der GESAMTEN Routing-Konfiguration (inkl. Abdeckung/Fallback) — für
// die Persistenz-Gültigkeit: ändert sich etwas davon, ist gespeicherte
// Geometrie ungültig und wird neu geroutet.
function routingSig(routing, profile) {
  const r = routing || {};
  return JSON.stringify({
    e: r.engine || '', u: r.url || '', p: !!r.proxy,
    cov: r.coverage || null,
    fb: r.fallback ? { e: r.fallback.engine || '', u: r.fallback.url || '', p: !!r.fallback.proxy } : null,
    profile,
  });
}

// Blockgröße (Effizienz): Mehrere zusammenhängende Abschnitte werden zu EINER
// Mehrpunkt-Anfrage gebündelt → weniger Anfragen, weniger Rechenlast/Credits.
// maxWaypoints = Admin-Wert (routing.maxWaypoints) oder ein konservativer Default
// je Engine. GraphHopper-Free erlaubt nur 5 Wegpunkte; eigene Instanzen/OSRM/
// Valhalla vertragen deutlich mehr. Rückgabe = max. Abschnitte (Legs) pro Anfrage.
function engineMaxWaypoints(engine) {
  switch (engine) {
    case 'graphhopper': return 5;   // Free-Tarif-Limit (eigene Instanz → Admin kann überschreiben)
    case 'valhalla':    return 20;
    case 'osrm':        return 50;
    default:            return 25;  // Standard FOSSGIS-OSRM-Demo (Anfragen schonen)
  }
}
function batchMaxLegs(chunkRouting, globalRouting) {
  const cfg = Number(globalRouting && globalRouting.maxWaypoints);
  const maxWp = (Number.isFinite(cfg) && cfg >= 2)
    ? cfg
    : engineMaxWaypoints((chunkRouting && chunkRouting.engine) || '');
  return Math.max(1, maxWp - 1);
}

// Eine gebündelte Mehrpunkt-Route wieder in Teilstücke je Stationspaar zerlegen,
// damit der Abschnitts-Cache feingranular bleibt (Bearbeiten bleibt billig: nur
// geänderte Abschnitte müssen neu geroutet werden). Engine-unabhängig: die
// Gesamtgeometrie läuft durch/nahe jeden Wegpunkt → wir schneiden am jeweils
// nächstgelegenen Stützpunkt (vorwärts, monoton). Liefert pois.length-1 Stücke.
function splitByWaypoints(coords, waypoints) {
  const legCount = waypoints.length - 1;
  if (legCount <= 1 || coords.length < 2) return [coords];
  const legs = [];
  let startIdx = 0, searchFrom = 0;
  for (let w = 1; w < waypoints.length - 1; w++) {
    const wp = waypoints[w];
    let bestIdx = searchFrom, bestD = Infinity;
    for (let i = searchFrom; i < coords.length; i++) {
      const dLat = coords[i][0] - wp.lat, dLng = coords[i][1] - wp.lng;
      const d = dLat * dLat + dLng * dLng;
      if (d < bestD) { bestD = d; bestIdx = i; }
    }
    legs.push(coords.slice(startIdx, bestIdx + 1));
    startIdx = bestIdx;
    searchFrom = bestIdx;
  }
  legs.push(coords.slice(startIdx));
  return legs;
}

// Verhalten bei Fehler / erschöpftem Kontingent (routing.onError):
//  'straight' (Standard) → betroffene Abschnitte als Luftlinie (transparent, kein
//    fremder Dienst wird ungefragt belastet);
//  'fallback' → den Block erst über die Fallback-Engine versuchen, dann Luftlinie.
// Ergebnisse werden NICHT gecacht → nach Kontingent-Reset wird neu geroutet.
// Rückgabe { degraded, segs:[{coords,km}] } — degraded=true nur bei Luftlinie.
async function fillOnError(routing, profile, failedRouting, wps, legs) {
  const onError = (routing && routing.onError) || 'straight';
  const fb = routing && routing.fallback;
  // Nur ausweichen, wenn so konfiguriert, ein Fallback existiert und die
  // gescheiterte Engine NICHT schon der Fallback war (sonst Endlosschleife).
  if (onError === 'fallback' && fb && failedRouting !== fb) {
    try {
      const { coords } = await route(fb, profile, wps);
      const parts = splitByWaypoints(coords, wps);
      return { degraded: false, segs: legs.map((l, k) => {
        const lc = (parts[k] && parts[k].length >= 2)
          ? parts[k] : [[l.a.lat, l.a.lng], [l.b.lat, l.b.lng]];
        return { coords: lc, km: haversineKm(lc) };
      }) };
    } catch (e) { /* Fallback auch nicht erreichbar → Luftlinie */ }
  }
  return { degraded: true, segs: legs.map(l => {
    const coords = [[l.a.lat, l.a.lng], [l.b.lat, l.b.lng]];
    return { coords, km: haversineKm(coords) };
  }) };
}

async function routeBySegments(map, routing, profile, pois) {
  const cache = map._segCache;
  const n = pois.length;
  const segs = new Array(n - 1);
  const jobs = [];
  let degraded = false;

  let i = 0;
  while (i < n - 1) {
    const a0 = { lat: pois[i].lat, lng: pois[i].lng };
    const b0 = { lat: pois[i + 1].lat, lng: pois[i + 1].lng };
    // Festes Teilstück (z. B. angehängte GPX-Aufzeichnung) → nie routen.
    const lock0 = lockedSeg(map, a0, b0);
    if (lock0) { segs[i] = lock0; i++; continue; }
    const segRouting = pickRouting(routing, a0, b0); // P3: Primär- oder Fallback-Engine
    const key0 = segKey(segRouting, profile, a0, b0);
    if (cache.has(key0)) { segs[i] = cache.get(key0); i++; continue; }

    // Lauf aus zusammenhängenden, NICHT gecachten Abschnitten DERSELBEN Engine
    // bis zur Blockgröße zu EINER Anfrage bündeln. (pickRouting liefert eine
    // stabile Referenz → Referenzvergleich trennt Primär- von Fallback-Engine
    // an der Abdeckungsgrenze.)
    const maxLegs = batchMaxLegs(segRouting, routing);
    const chunkStart = i;
    const wps = [a0];
    const legs = []; // [{a, b, key}]
    let j = i;
    while (j < n - 1 && legs.length < maxLegs) {
      const pa = { lat: pois[j].lat, lng: pois[j].lng };
      const pb = { lat: pois[j + 1].lat, lng: pois[j + 1].lng };
      if (lockedSeg(map, pa, pb)) break;                      // festes Teilstück → Block endet
      if (pickRouting(routing, pa, pb) !== segRouting) break; // andere Engine → neuer Block
      const k = segKey(segRouting, profile, pa, pb);
      if (cache.has(k)) break;                                // ab hier wieder gecacht → Block endet
      wps.push(pb);
      legs.push({ a: pa, b: pb, key: k });
      j++;
    }
    const idxBase = chunkStart;
    jobs.push(
      route(segRouting, profile, wps)
        .then(({ coords }) => {
          const parts = splitByWaypoints(coords, wps);
          for (let k = 0; k < legs.length; k++) {
            const lc = (parts[k] && parts[k].length >= 2)
              ? parts[k] : [[legs[k].a.lat, legs[k].a.lng], [legs[k].b.lat, legs[k].b.lng]];
            const s = { coords: lc, km: haversineKm(lc) };
            cache.set(legs[k].key, s);   // je Abschnitt cachen → feingranular
            segs[idxBase + k] = s;
          }
        })
        .catch(async () => {
          const r = await fillOnError(routing, profile, segRouting, wps, legs);
          for (let k = 0; k < legs.length; k++) segs[idxBase + k] = r.segs[k];
          if (r.degraded) degraded = true;
        })
    );
    i = j;
  }

  await Promise.all(jobs);
  map._routingDegraded = degraded;

  // Abschnitte zur Gesamtlinie fügen (Nahtpunkt nicht doppeln), km summieren.
  const coords = [];
  let km = 0;
  for (const s of segs) {
    if (!s) continue;
    km += s.km;
    for (let j = (coords.length ? 1 : 0); j < s.coords.length; j++) coords.push(s.coords[j]);
  }
  return { coords, km };
}

// P2 (Persistenz) — die Abschnitts-Geometrie der AKTUELLEN Route serialisieren,
// damit der Editor sie in der Präsentation mitspeichert. Beim Öffnen wird der
// Cache daraus vorbefüllt → unveränderte Abschnitte müssen nicht neu geroutet
// werden. Mitgespeichert wird die „Signatur" (Engine/URL/Profil), unter der die
// Geometrie entstand; stimmt sie beim Laden nicht mehr, wird neu geroutet.
// Nur im 'route'-Modus sinnvoll; Luftlinien-Fallbacks sind nicht im Cache und
// werden daher auch nicht persistiert.
export function serializeRouteSegments(map) {
  const routing = window.TL_EDITOR?.integrations?.routing;
  const profile = getSetting('profile');
  const pois = map.state.pois;
  const segments = [];
  if (getSetting('lineMode') === 'route') {
    for (let i = 0; i < pois.length - 1; i++) {
      const a = { lat: pois[i].lat, lng: pois[i].lng };
      const b = { lat: pois[i + 1].lat, lng: pois[i + 1].lng };
      // Festes Teilstück: mit locked-Flag ablegen (engine-unabhängig gültig).
      const lock = lockedSeg(map, a, b);
      if (lock) {
        segments.push({ a: [a.lat, a.lng], b: [b.lat, b.lng], coords: shrinkLatLng(lock.coords), km: lock.km, locked: true });
        continue;
      }
      const s = map._segCache.get(segKey(pickRouting(routing, a, b), profile, a, b));
      if (s) {
        // Geometrie verkleinern (runden + vereinfachen) — die Linie bleibt
        // optisch gleich, spart aber massiv Platz bei langen Routen.
        segments.push({ a: [a.lat, a.lng], b: [b.lat, b.lng], coords: shrinkLatLng(s.coords), km: s.km });
      } else {
        // Nicht gecachter Abschnitt (z. B. Luftlinie als Fallback nach Routing-
        // Fehler): als gerade Linie ablegen, damit der Viewer eine lückenlose
        // Gesamtlinie bekommt. `straight:true` → hydrate cacht ihn NICHT, beim
        // Öffnen wird er neu geroutet (erholt sich nach Reset).
        const coords = [[a.lat, a.lng], [b.lat, b.lng]];
        segments.push({ a: [a.lat, a.lng], b: [b.lat, b.lng], coords, km: haversineKm(coords), straight: true });
      }
    }
  }
  return { sig: routingSig(routing, profile), segments };
}

// Gesamte Verbindungs-Geometrie für die Persistenz — ohne Doppelung:
// - 'route' mit Abschnitten → NUR routeSegments (der Viewer setzt die Linie
//   daraus zusammen), `route` bleibt leer.
// - sonst ('straight'/'track'/'none' bzw. route ohne Abschnitte) → die flache,
//   verkleinerte `route`; keine Segmente.
// Früher wurden BEIDE voll gespeichert (dieselbe Geometrie doppelt → 2-MB-Problem).
export function serializePresentationGeometry(map) {
  if (getSetting('lineMode') === 'route') {
    const segs = serializeRouteSegments(map);
    if (segs.segments.length) return { route: [], routeSegments: segs };
  }
  return {
    route: shrinkLatLng(map.state.routeCoords || []),
    routeSegments: { sig: '', segments: [] },
  };
}

// Gegenstück: gespeicherte Abschnitte in den Sitzungs-Cache übernehmen. Nur,
// wenn Engine/URL/Profil heute noch dieselben sind (sonst wäre die Geometrie
// nicht mehr gültig → neu routen). Vor renumberAndRoute aufrufen.
export function hydrateRouteSegments(map, saved) {
  if (!saved || !Array.isArray(saved.segments)) return;
  const routing = window.TL_EDITOR?.integrations?.routing;
  const profile = getSetting('profile');
  // Feste Teilstücke (locked) gelten engine-unabhängig → IMMER wiederherstellen.
  // Geroutete Abschnitte nur, wenn die gesamte Routing-Signatur (Engine/URL/
  // Profil/Abdeckung/Fallback) noch passt — sonst neu routen. (Alte
  // Präsentationen haben ein sig-Objekt statt -String → passt nicht → re-route.)
  const sigOk = !!saved.sig && saved.sig === routingSig(routing, profile);
  for (const s of saved.segments) {
    if (!Array.isArray(s.a) || !Array.isArray(s.b) || !Array.isArray(s.coords)) continue;
    const a = { lat: s.a[0], lng: s.a[1] };
    const b = { lat: s.b[0], lng: s.b[1] };
    if (s.locked) {
      map.state.lockedSegments.set(lockKey(a, b), { coords: s.coords, km: s.km });
      continue;
    }
    if (s.straight) continue; // Luftlinien-Fallback → nicht cachen, beim Öffnen neu routen
    if (!sigOk) continue;
    map._segCache.set(segKey(pickRouting(routing, a, b), profile, a, b), { coords: s.coords, km: s.km });
  }
}

// Feste Teilstücke (gelockte GPX-Strecken) als gestrichelte, klickbare Linie
// über der Route hervorheben. Klick bietet „neu routen" an (Lock aufheben →
// der Abschnitt wird fortan geroutet). Nur im Route-Modus relevant.
function drawLockedOverlays(map) {
  const pois = map.state.pois;
  for (let i = 0; i < pois.length - 1; i++) {
    const a = { lat: pois[i].lat, lng: pois[i].lng };
    const b = { lat: pois[i + 1].lat, lng: pois[i + 1].lng };
    const lock = lockedSeg(map, a, b);
    if (!lock || !Array.isArray(lock.coords) || lock.coords.length < 2) continue;
    const pl = L.polyline(lock.coords, { weight: 5, color: '#2b6cb0', dashArray: '6,7', opacity: 0.95 })
      .addTo(map.routeLayer);

    // Popup „Teilstrecke routen" (Variante A: Einzeltipp öffnet es).
    const box = document.createElement('div');
    const label = document.createElement('div');
    label.textContent = t('lockedSegment');
    label.style.marginBottom = '6px';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = t('reroute');
    btn.onclick = () => {
      clearLockedSegment(map, a, b);
      map.closePopup();
      setRouteWaypoints(map);     // Abschnitt jetzt routen
      map.onPoisChanged?.();       // als Änderung markieren → Autosave (Editor)
    };
    box.append(label, btn);
    pl.bindPopup(box);

    // Einzelklick = Routen-Popup, Doppelklick = Zwischenstation auf der Spur.
    // Entprellung: den Popup-Klick verzögern und beim Doppelklick verwerfen,
    // damit Doppelklick nicht erst das Popup aufreißt.
    let clickTimer = null;
    pl.on('click', (e) => {
      L.DomEvent.stop(e);
      if (clickTimer) return;
      clickTimer = setTimeout(() => { clickTimer = null; pl.openPopup(e.latlng); }, 250);
    });
    pl.on('dblclick', (e) => {
      L.DomEvent.stop(e);
      if (clickTimer) { clearTimeout(clickTimer); clickTimer = null; }
      map._addStationOnStretch?.(e.latlng);
    });
  }
}

// Verbindung gemäß Einstellung neu aufbauen:
// 'route' → OSRM, 'straight' → Luftlinie, 'track' → aufgezeichnete
// Strecke, 'none' → nichts
export function setRouteWaypoints(map) {
  const pois = map.state.pois;
  const mode = getSetting('lineMode');

  map.routeLayer.clearLayers();
  map._routingDegraded = false; // nur direkt nach einer entarteten Route true

  if (pois.length < 2 || mode === 'none') {
    map.state.routeCoords = [];
    map.state.lastKm = 0;
    renderRouteInfo(map);
    return;
  }

  // Aufgezeichnete Strecke: abschnittsweise zwischen den Stationen.
  // Liegen beide Enden eines Abschnitts auf der Aufzeichnung, wird der
  // echte Track-Teil gezeichnet; ist eine Station daneben gezogen, wird
  // dieser Abschnitt zur geraden Linie (die Track-Punkte dort entfallen).
  if (mode === 'track') {
    const track = map.state.track;
    if (!track || track.length < 2) {
      map.state.routeCoords = [];
      map.state.lastKm = 0;
      renderRouteInfo(map);
      return;
    }
    const coords = [];
    for (let k = 0; k < pois.length - 1; k++) {
      const A = pois[k];
      const B = pois[k + 1];
      const a = trackAnchor(track, A.lat, A.lng);
      const b = trackAnchor(track, B.lat, B.lng);
      let seg;
      if (a.on && b.on) {
        const lo = Math.min(a.i, b.i);
        const hi = Math.max(a.i, b.i);
        seg = track.slice(lo, hi + 1);
        if (a.i > b.i) seg.reverse(); // Richtung A → B beibehalten
      } else {
        seg = [[A.lat, A.lng], [B.lat, B.lng]];
      }
      // an die Gesamtlinie anhängen, ohne den Nahtpunkt zu doppeln
      for (let j = (coords.length ? 1 : 0); j < seg.length; j++) coords.push(seg[j]);
    }
    if (coords.length > 1) {
      L.polyline(coords, { weight: 4, color: '#d33' }).addTo(map.routeLayer);
    }
    map.state.routeCoords = coords;
    map.state.lastKm = haversineKm(coords);
    renderRouteInfo(map);
    return;
  }

  if (mode === 'straight') {
    const coords = pois.map(p => [p.lat, p.lng]);
    L.polyline(coords, { weight: 4, color: '#d33' }).addTo(map.routeLayer);
    map.state.routeCoords = coords;
    map.state.lastKm = haversineKm(coords);
    renderRouteInfo(map);
    return;
  }

  // 'route' → echte Straßenroute über den Router-Adapter (asynchron). Die
  // Geometrie wird selbst gezeichnet (kein LRM mehr). Verspätete Antworten
  // werden per Anfrage-Zähler verworfen, falls inzwischen umgeschaltet wurde.
  // Engine/URL kommt aus der Admin-Config (Server-Version); ohne Config gilt
  // der FOSSGIS-OSRM-Standard.
  const routing = window.TL_EDITOR?.integrations?.routing;
  const my = ++map._routeReqId;
  routeBySegments(map, routing, getSetting('profile'), pois).then(({ coords, km }) => {
    if (my !== map._routeReqId || getSetting('lineMode') !== 'route') return;
    map.routeLayer.clearLayers();
    if (coords.length > 1) L.polyline(coords, { weight: 4, color: '#d33' }).addTo(map.routeLayer);
    drawLockedOverlays(map); // feste Teilstücke gestrichelt + klickbar hervorheben
    map.state.routeCoords = coords;
    map.state.lastKm = km;
    renderRouteInfo(map);
  }).catch(() => {
    // Sollte praktisch nicht eintreten (jeder Abschnitt fängt Fehler selbst ab
    // und fällt auf die Luftlinie zurück) — als Sicherheitsnetz dennoch die
    // bekannte flaky-OSRM-Meldung.
    if (my !== map._routeReqId || getSetting('lineMode') !== 'route') return;
    document.getElementById('routeinfo').textContent = t('routeError');
  });
}

// Karte an alle Marker anpassen
export function fitToMarkers(map) {
  const bounds = map.markersLayer.getBounds();
  if (bounds.isValid()) map.fitBounds(bounds.pad(0.15));
}
