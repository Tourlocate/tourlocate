// POI-Logik: Anlegen, Nummerieren, Popups, Löschen, Sortieren, Erstellungsgesten

import { setRouteWaypoints, snapToTrackIndex, trackAnchor,
  setLockedSegment, clearLockedSegment, getLockedSegment } from './map-core.js';
import { getSetting, setSetting } from './map-settings.js';
import { t, formatDateTime } from './map-i18n.js';
import { openPoiDialog, openLightbox } from './map-ui.js';
import { safeUrl } from './map-utils.js';

// Position auf den nächsten aufgezeichneten Punkt einrasten (nur im
// Track-Modus). Wird beim interaktiven Anlegen genutzt.
function snapIfTrack(map, lat, lng) {
  const track = map.state.track;
  if (track && track.length && getSetting('lineMode') === 'track') {
    const i = snapToTrackIndex(track, lat, lng);
    return { lat: track[i][0], lng: track[i][1] };
  }
  return { lat, lng };
}

// Gemeinsame Fabrik für interaktive Erstellung UND Import/Undo.
// Bewusst OHNE Einrasten (Import/Undo stellen exakte Positionen wieder
// her); interaktives Anlegen snappt in startCreation, Draggen unten mit
// Schwellwert. Ruft auch nicht renumberAndRoute auf (Importe im Stapel).
export function createPoi(map, { lat, lng, name = '', link = '', linkText = '', img = '', createdAt = '',
  wikipedia = '', wikipediaText = '', imgAttribution = '', imgAttributionUrl = '' }) {
  const marker = L.marker([lat, lng], { draggable: true }).addTo(map.markersLayer);
  const p = {
    lat, lng, name, link, linkText, img,
    // 4a: separater Wikipedia-Link (neben dem frei wählbaren link) + Bild-
    // Attribution (Pflicht bei übernommenen Commons-Bildern, s. map-wikipedia.js)
    wikipedia, wikipediaText, imgAttribution, imgAttributionUrl,
    createdAt: createdAt || new Date().toISOString(),
    marker
  };

  marker.on('dragstart', () => pushUndo(map)); // Verschieben ist rückgängig machbar
  marker.on('dragend', e => {
    const ll = e.target.getLatLng();
    p.lat = ll.lat;
    p.lng = ll.lng;
    // Im Track-Modus rastet nur ein kleiner Schubser (≤ TRACK_ON_M) wieder
    // ein; ein größerer Zug löst die Station von der Aufzeichnung, der
    // Abschnitt zur Nachbarstation wird dann zur geraden Linie.
    const track = map.state.track;
    if (track && track.length && getSetting('lineMode') === 'track') {
      const a = trackAnchor(track, p.lat, p.lng);
      if (a.on) {
        p.lat = track[a.i][0];
        p.lng = track[a.i][1];
        e.target.setLatLng([p.lat, p.lng]);
      }
    }
    renumberAndRoute(map);
  });

  map.state.pois.push(p);
  return p;
}

// Setzt eine Zwischenstation auf einer FESTEN (aufgezeichneten) Teilstrecke:
// rastet auf die gespeicherte Linie ein, fügt die Station an der richtigen
// Stelle in die Reihenfolge ein und TEILT das feste Teilstück an diesem Punkt
// in zwei. Gibt die neue Station zurück oder null, wenn der Punkt nicht nah
// genug an einer festen Teilstrecke liegt. pushUndo nur bei Treffer.
export function addStationOnStretch(map, latlng) {
  const pois = map.state.pois;
  const click = map.latLngToLayerPoint(latlng);
  const THRESH = 18; // Pixel-Toleranz (zoom-unabhängig)
  // Nächster Punkt auf einer festen Teilstrecke finden (Projektion auf die
  // Linien-Segmente → man kann ÜBERALL einrasten, nicht nur an Stützpunkten).
  let best = null; // { i, segIdx, point:{lat,lng}, dist, coords }
  for (let i = 0; i < pois.length - 1; i++) {
    const a = { lat: pois[i].lat, lng: pois[i].lng };
    const b = { lat: pois[i + 1].lat, lng: pois[i + 1].lng };
    const lock = getLockedSegment(map, a, b);
    if (!lock || !Array.isArray(lock.coords) || lock.coords.length < 2) continue;
    const coords = lock.coords;
    for (let j = 0; j < coords.length - 1; j++) {
      const pa = map.latLngToLayerPoint(L.latLng(coords[j][0], coords[j][1]));
      const pb = map.latLngToLayerPoint(L.latLng(coords[j + 1][0], coords[j + 1][1]));
      const dx = pb.x - pa.x, dy = pb.y - pa.y;
      const len2 = dx * dx + dy * dy;
      let t = len2 ? ((click.x - pa.x) * dx + (click.y - pa.y) * dy) / len2 : 0;
      t = Math.max(0, Math.min(1, t));
      const proj = L.point(pa.x + t * dx, pa.y + t * dy);
      const d = click.distanceTo(proj);
      if (d <= THRESH && (!best || d < best.dist)) {
        const ll = map.layerPointToLatLng(proj);
        best = { i, segIdx: j, point: { lat: ll.lat, lng: ll.lng }, dist: d, coords };
      }
    }
  }
  if (!best) return null;

  pushUndo(map);
  const a = pois[best.i];
  const b = pois[best.i + 1];
  const v = best.point;
  const p = createPoi(map, { lat: v.lat, lng: v.lng }); // ans Ende gepusht …
  pois.pop();                                            // … wieder entnehmen …
  pois.splice(best.i + 1, 0, p);                         // … und zwischen a und b einfügen

  // Lock a→b durch a→P und P→b ersetzen (Linie am Projektionspunkt geteilt,
  // der neue Punkt kommt als Stützpunkt in beide Hälften).
  const coords = best.coords;
  const coordsA = coords.slice(0, best.segIdx + 1).concat([[v.lat, v.lng]]);
  const coordsB = [[v.lat, v.lng]].concat(coords.slice(best.segIdx + 1));
  clearLockedSegment(map, { lat: a.lat, lng: a.lng }, { lat: b.lat, lng: b.lng });
  setLockedSegment(map, { lat: a.lat, lng: a.lng }, { lat: v.lat, lng: v.lng }, coordsA);
  setLockedSegment(map, { lat: v.lat, lng: v.lng }, { lat: b.lat, lng: b.lng }, coordsB);
  return p;
}

// Eine aufgezeichnete/GPX-Strecke ans ENDE einer Präsentation hängen (fortlaufende
// Nummerierung), als FESTE Unter-Spur: Route-Modus, Anker-Stationen (Start/Ziel
// bzw. übergebene Wegpunkte, nach Spur-Position sortiert) und die Teilstücke
// dazwischen als gelockte Spur-Abschnitte. Rückgabe: die neuen Stationen.
export function appendLockedTrack(map, track, points = []) {
  if (!Array.isArray(track) || track.length < 2) return [];
  setSetting('lineMode', 'route'); // feste Teilstücke leben im Route-Modus
  let anchors;
  if (points.length) {
    anchors = points.map(pt => {
      const i = snapToTrackIndex(track, pt.lat, pt.lng);
      return { ...pt, lat: track[i][0], lng: track[i][1], _ti: i };
    }).sort((x, y) => x._ti - y._ti);
  } else {
    anchors = [
      { lat: track[0][0], lng: track[0][1], name: t('trackStart'), _ti: 0 },
      { lat: track[track.length - 1][0], lng: track[track.length - 1][1], name: t('trackEnd'), _ti: track.length - 1 }
    ];
  }
  if (anchors.length < 2) return [];
  const created = anchors.map(a => createPoi(map, {
    lat: a.lat, lng: a.lng, name: a.name || '', link: a.link || '', linkText: a.linkText || '',
    img: a.img || '', wikipedia: a.wikipedia || '', wikipediaText: a.wikipediaText || '',
    imgAttribution: a.imgAttribution || '', imgAttributionUrl: a.imgAttributionUrl || '', createdAt: a.createdAt || ''
  }));
  for (let k = 0; k < anchors.length - 1; k++) {
    const lo = Math.min(anchors[k]._ti, anchors[k + 1]._ti);
    const hi = Math.max(anchors[k]._ti, anchors[k + 1]._ti);
    let slice = track.slice(lo, hi + 1);
    if (anchors[k]._ti > anchors[k + 1]._ti) slice = slice.slice().reverse();
    if (slice.length >= 2) {
      setLockedSegment(map, { lat: anchors[k].lat, lng: anchors[k].lng },
        { lat: anchors[k + 1].lat, lng: anchors[k + 1].lng }, slice);
    }
  }
  return created;
}

// Anzeige-Popup binden. Der Inhalt wird als DOM-Element mit direkt
// angehängten Handlern gebaut: Leaflet tauscht Popup-Inhalte in place
// (ohne neues popupopen-Event), dabei bleiben diese Handler erhalten —
// das behebt den alten "Bearbeiten reagiert nicht"-Bug.
export function bindPoiPopup(map, p, i) {
  const title = `${i + 1}. ${p.name || t('station')}`;

  const card = document.createElement('div');
  card.className = 'tl-card';

  const titleEl = document.createElement('div');
  titleEl.className = 'tl-title';
  const strong = document.createElement('strong');
  strong.textContent = title;
  titleEl.appendChild(strong);
  card.appendChild(titleEl);

  const dateText = p.createdAt ? formatDateTime(p.createdAt) : '';
  if (dateText) {
    const dateEl = document.createElement('div');
    dateEl.className = 'tl-date';
    dateEl.textContent = dateText;
    card.appendChild(dateEl);
  }

  // Freier Link
  const href = safeUrl(p.link);
  if (href) {
    const div = document.createElement('div');
    const a = document.createElement('a');
    a.href = href; // safeUrl blockt javascript:/data: usw.
    a.target = '_blank';
    a.rel = 'noopener';
    a.textContent = p.linkText || t('link');
    div.appendChild(a);
    card.appendChild(div);
  }

  // Wikipedia-Link (separat, s. 4a) — kann neben dem freien Link stehen
  const whref = safeUrl(p.wikipedia);
  if (whref) {
    const div = document.createElement('div');
    const a = document.createElement('a');
    a.href = whref;
    a.target = '_blank';
    a.rel = 'noopener';
    a.textContent = '📖 ' + (p.wikipediaText || 'Wikipedia');
    div.appendChild(a);
    card.appendChild(div);
  }

  if (p.img) {
    const wrap = document.createElement('div');
    wrap.className = 'tl-thumb';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tl-thumb-btn';
    const img = document.createElement('img');
    img.src = p.img;
    img.alt = '';
    btn.appendChild(img);
    btn.onclick = ev => {
      ev.stopPropagation();
      openLightbox(p.img, title, p.imgAttribution);
    };
    wrap.appendChild(btn);
    card.appendChild(wrap);

    // Bild-Attribution (CC-BY(-SA)-Pflicht): kleiner Credit mit Link zur Quelle
    if (p.imgAttribution) {
      const credit = document.createElement('div');
      credit.className = 'tl-credit';
      const curl = safeUrl(p.imgAttributionUrl);
      if (curl) {
        const ca = document.createElement('a');
        ca.href = curl;
        ca.target = '_blank';
        ca.rel = 'noopener';
        ca.textContent = p.imgAttribution;
        credit.appendChild(ca);
      } else {
        credit.textContent = p.imgAttribution;
      }
      card.appendChild(credit);
    }
  }

  const editDiv = document.createElement('div');
  const editBtn = document.createElement('button');
  editBtn.type = 'button';
  editBtn.textContent = t('edit');
  editBtn.onclick = ev => {
    ev.stopPropagation();
    openPoiDialog(map, p, 'edit');
  };
  editDiv.appendChild(editBtn);
  card.appendChild(editDiv);

  p.marker.bindPopup(card);
  // Ein evtl. wiederverwendetes Dialog-Popup ist jetzt wieder ein Anzeige-Popup
  const popup = p.marker.getPopup();
  if (popup) delete popup._tlDialog;
}

// ==================== Rückgängig (Undo) ====================
// Schnappschuss des relevanten Zustands. track wird nie in place geändert
// (nur ersetzt), daher genügt die Referenz — spart Speicher bei großen
// Aufzeichnungen.
function snapshotState(map) {
  return {
    lineMode: getSetting('lineMode'),
    track: map.state.track,
    pois: map.state.pois.map(p => ({
      lat: p.lat, lng: p.lng, name: p.name, link: p.link,
      linkText: p.linkText, img: p.img, createdAt: p.createdAt,
      wikipedia: p.wikipedia, wikipediaText: p.wikipediaText,
      imgAttribution: p.imgAttribution, imgAttributionUrl: p.imgAttributionUrl
    }))
  };
}

// Vor einer zustandsändernden Aktion aufrufen.
export function pushUndo(map) {
  const stack = map.state.undoStack;
  stack.push(snapshotState(map));
  if (stack.length > 40) stack.shift();
  map.onHistoryChanged?.();
}

// Zuletzt gepushten Schnappschuss verwerfen (bei abgebrochener Aktion).
export function popUndo(map) {
  map.state.undoStack.pop();
  map.onHistoryChanged?.();
}

// Letzten Schnappschuss wiederherstellen.
export function undo(map) {
  const snap = map.state.undoStack.pop();
  if (!snap) return;
  map.state.pois.forEach(p => map.markersLayer.removeLayer(p.marker));
  map.state.pois.length = 0;
  map.state.track = snap.track;
  setSetting('lineMode', snap.lineMode);
  // createPoi rastet NICHT ein → exakte Positionen bleiben erhalten
  snap.pois.forEach(sp => createPoi(map, sp));
  map.onTrackChanged?.();
  renumberAndRoute(map);
  map.onHistoryChanged?.();
}

// Nummern-Icons setzen, Popups rebinden, Route & Button-Zustände aktualisieren
export function renumberAndRoute(map) {
  // In der Track-Ansicht folgt die Nummerierung dem Streckenverlauf
  const track = map.state.track;
  if (track && track.length && getSetting('lineMode') === 'track' && map.state.pois.length > 1) {
    map.state.pois.sort((a, b) =>
      snapToTrackIndex(track, a.lat, a.lng) - snapToTrackIndex(track, b.lat, b.lng));
  }

  map.state.pois.forEach((p, i) => {
    const icon = L.divIcon({ className: 'poi-num', html: String(i + 1), iconSize: [26, 26], iconAnchor: [13, 13] });
    p.marker.setIcon(icon);
    // Einen gerade geöffneten Anlegen/Bearbeiten-Dialog nicht ersetzen
    const popup = p.marker.getPopup();
    if (!popup || !popup._tlDialog) bindPoiPopup(map, p, i);
  });

  setRouteWaypoints(map);
  map.onPoisChanged?.();
}

export function removePoi(map, p) {
  const pois = map.state.pois;
  const i = pois.indexOf(p);
  if (i === -1) return;
  // Lag p MITTEN auf einer festen Teilstrecke (zwei angrenzende Locks)? Dann
  // die beiden Hälften wieder zu EINEM festen Teilstück verbinden, statt den
  // Abschnitt beim Entfernen zu „entsperren" (sonst würde er geroutet).
  const prev = pois[i - 1], next = pois[i + 1];
  if (prev && next) {
    const l1 = getLockedSegment(map, { lat: prev.lat, lng: prev.lng }, { lat: p.lat, lng: p.lng });
    const l2 = getLockedSegment(map, { lat: p.lat, lng: p.lng }, { lat: next.lat, lng: next.lng });
    if (l1 && l2 && Array.isArray(l1.coords) && Array.isArray(l2.coords)) {
      clearLockedSegment(map, { lat: prev.lat, lng: prev.lng }, { lat: p.lat, lng: p.lng });
      clearLockedSegment(map, { lat: p.lat, lng: p.lng }, { lat: next.lat, lng: next.lng });
      const merged = l1.coords.concat(l2.coords.slice(1)); // Nahtpunkt nicht doppeln
      setLockedSegment(map, { lat: prev.lat, lng: prev.lng }, { lat: next.lat, lng: next.lng }, merged);
    }
  }
  pois.splice(i, 1);
  map.markersLayer.removeLayer(p.marker);
  renumberAndRoute(map);
}

export function removeLastPoi(map) {
  const pois = map.state.pois;
  if (pois.length) removePoi(map, pois[pois.length - 1]);
}

export function clearPois(map) {
  map.state.pois.forEach(p => map.markersLayer.removeLayer(p.marker));
  map.state.pois.length = 0;
  // "Alles löschen" verwirft auch eine importierte Aufzeichnung
  if (map.state.track) {
    map.state.track = null;
    if (getSetting('lineMode') === 'track') setSetting('lineMode', 'route');
    map.onTrackChanged?.();
  }
  renumberAndRoute(map);
}

// Stationen sortieren: key 'name' | 'date', dir 'asc' | 'desc'
export function sortPois(map, key, dir) {
  const factor = dir === 'desc' ? -1 : 1;
  map.state.pois.sort((a, b) => {
    const cmp = key === 'date'
      ? String(a.createdAt).localeCompare(String(b.createdAt)) // ISO sortiert lexikografisch
      : String(a.name).localeCompare(String(b.name), undefined, { sensitivity: 'base' });
    return cmp * factor;
  });
  renumberAndRoute(map);
}

// Erstellungsgesten (Desktop: Doppelklick/Rechtsklick, mobil: Tippen/Langdruck)
export function setupPOIs(map) {
  const startCreation = latlng => {
    // Liegt der Punkt auf einer festen (aufgezeichneten) Teilstrecke? Dann dort
    // eine Zwischenstation einrasten + das Teilstück teilen (pushUndo bei Treffer).
    let p = addStationOnStretch(map, latlng);
    if (!p) {
      pushUndo(map); // Anlegen rückgängig machbar (bei Abbruch verworfen)
      // Beim Anlegen im Track-Modus auf die Aufzeichnung einrasten
      const { lat, lng } = snapIfTrack(map, latlng.lat, latlng.lng);
      p = createPoi(map, { lat, lng });
    }
    renumberAndRoute(map);
    openPoiDialog(map, p, 'create');
  };

  // Hook für die klickbare, gestrichelte Teilstrecken-Linie (map-core
  // drawLockedOverlays): Doppelklick darauf setzt eine Zwischenstation.
  map._addStationOnStretch = (latlng) => {
    const p = addStationOnStretch(map, latlng);
    if (!p) return false;
    renumberAndRoute(map);
    openPoiDialog(map, p, 'create');
    return true;
  };

  // Vor dem Klick merken, ob die Layer-Auswahl offen war. Leaflet schließt sie
  // beim Karten-Klick selbst — dann soll dieser Tap NUR schließen und nicht gleich
  // (mobil) einen POI anlegen. `preclick` läuft vor Leaflets Schließen, sieht die
  // Control also noch offen (`leaflet-control-layers-expanded`).
  // Beim Tap-Beginn in der CAPTURE-Phase merken, ob die Layer-Auswahl offen war —
  // das läuft garantiert VOR Leaflets eigener Verarbeitung (die die Auswahl beim
  // Klick schließt). Der frühere preclick/click-Weg war zu spät: die Auswahl war
  // dann schon zu, der Tap legte trotzdem einen POI an.
  let layersWereOpen = false;
  const mapEl = map.getContainer();
  const markLayersOpen = () => {
    layersWereOpen = !!mapEl.querySelector('.leaflet-control-layers-expanded');
  };
  mapEl.addEventListener('pointerdown', markLayersOpen, true);
  mapEl.addEventListener('touchstart', markLayersOpen, true); // Fallback für ältere Browser

  if (L.Browser.mobile) {
    // Mobil: Tipp = Popup schließen oder neuen POI anlegen
    map.on('click', e => {
      // War die Layer-Auswahl offen? Dann schließt dieser Tap nur sie — nichts anlegen.
      if (layersWereOpen) { layersWereOpen = false; return; }
      // „OSM interaktiv": Tap auf ein OSM-Objekt erkundet es (statt anzulegen).
      if (map._osmExplore && map._osmExplore(e)) return;
      if (map._popup) {
        map.closePopup();
      } else {
        startCreation(e.latlng);
      }
    });

    // Mobil: Langdruck = neuer POI
    map.on('contextmenu', e => startCreation(e.latlng));
  } else {
    // Desktop: Klick = OSM-Objekt erkunden (OSM interaktiv) oder Popup schließen
    map.on('click', e => {
      if (map._osmExplore && map._osmExplore(e)) return;
      if (map._popup) map.closePopup();
    });

    // Desktop: Doppelklick = neuer POI
    map.doubleClickZoom.disable();
    map.on('dblclick', e => startCreation(e.latlng));

    // Desktop: Rechtsklick = neuer POI
    map.on('contextmenu', e => startCreation(e.latlng));
  }

  // Hook für den Geocoder (map-core): nach einer Suche den Treffer als Station
  // anbieten („Pin setzen"). Popup mit Name + Knopf am Fundort; angelegt wird
  // erst auf Klick (nicht automatisch). Inhalt als DOM mit Handler am Bauzeit —
  // nicht als HTML-String (vgl. Dialog-Lifecycle).
  map._offerStation = (latlng, name) => {
    let popup;
    const box = document.createElement('div');
    box.className = 'tl-geo-offer';
    const title = document.createElement('div');
    title.className = 'tl-geo-offer-name';
    title.textContent = name || t('newStation');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tl-geo-offer-add';
    btn.textContent = t('osmiAddToTour');
    btn.onclick = () => {
      pushUndo(map);
      createPoi(map, { lat: latlng.lat, lng: latlng.lng, name: name || '' });
      renumberAndRoute(map);
      map.closePopup(popup); // gezielt DIESEN Popup schließen (createPoi kann einen eigenen öffnen)
    };
    box.append(title, btn);
    popup = L.popup({ maxWidth: 260, autoPan: true }).setLatLng(latlng).setContent(box).openOn(map);
  };
}
