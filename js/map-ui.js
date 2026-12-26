// UI: Toolbar, Einstellungen, Anlegen/Bearbeiten-Dialog, Lightbox,
// Hilfe-Overlay, Vollbild, Dateipicker

import { IMG_QUALITIES } from './map-config.js';
import { getSetting, setSetting } from './map-settings.js';
import { t, getLang, setLang, applyI18n } from './map-i18n.js';
import { fileToDataURL, triggerBlobDownload, haversineKm } from './map-utils.js';
import { applyRoutingSettings, setRouteWaypoints, renderRouteInfo } from './map-core.js';
import { bindPoiPopup, createPoi, renumberAndRoute, removePoi, removeLastPoi, clearPois, sortPois, pushUndo, popUndo, undo } from './map-pois.js';
import { importFromWebdav, webdavErrorMessage } from './map-webdav.js';
import { importPhotoFiles } from './map-photos.js';
import { readExif } from './map-exif.js';
import { fetchNearbyArticles, fetchImageAttribution, fetchNearbyCommonsImages } from './map-wikipedia.js';
import { fetchStreetPhotosInBounds, cropEquirectToFlat } from './map-streetview.js';

const $ = id => document.getElementById(id);

// Karten-Referenz für die Lightbox (gesetzt in setupUI)
let _map = null;

// Kamera-Symbol für den Karten-Knopf „Foto vom Standort aufnehmen"
const CAMERA_SVG =
  '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2b6cb0" '
  + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
  + '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>'
  + '<circle cx="12" cy="13" r="3.6"/></svg>';

// ==================== Zentraler Dateipicker (DDG-robust) ====================
// Ein persistenter Input mit Einmal-Bindung + value-Reset; frisch erzeugte
// One-Shot-Inputs verhalten sich in der DuckDuckGo-WebView unzuverlässig.
let __pickImageCb = null;

function setupFilePicker() {
  let inp = $('imgInput');
  if (!inp) {
    inp = document.createElement('input');
    inp.type = 'file';
    inp.id = 'imgInput';
    inp.accept = 'image/*';
    inp.style.display = 'none';
    document.body.appendChild(inp);
  }
  if (!inp.__bound) {
    inp.__bound = true;
    inp.addEventListener('change', async e => {
      try {
        const f = e.target.files && e.target.files[0];
        e.target.value = ''; // Reset für den nächsten Pick
        if (f && typeof __pickImageCb === 'function') {
          await __pickImageCb(f);
        }
      } catch (err) {
        console.error('pickImage error:', err);
        alert(t('imageError', { msg: err?.message || err }));
      } finally {
        __pickImageCb = null;
      }
    });
  }
}

export function pickImage(callback) {
  setupFilePicker();
  __pickImageCb = callback;
  $('imgInput').click();
}

// ==================== Kamera-Aufnahme (capture) ====================
// Eigener persistenter Picker mit capture-Attribut (öffnet auf dem Handy
// direkt die Kamera). Getrennt vom normalen Bild-Picker, damit der
// Dialog-Bildwähler weiterhin auch Galerie-Bilder erlaubt.
let __camCb = null;

function setupCamPicker() {
  let inp = $('camInput');
  if (!inp) {
    inp = document.createElement('input');
    inp.type = 'file';
    inp.id = 'camInput';
    inp.accept = 'image/*';
    inp.setAttribute('capture', 'environment'); // bevorzugt die Rückkamera
    inp.style.display = 'none';
    document.body.appendChild(inp);
  }
  if (!inp.__bound) {
    inp.__bound = true;
    inp.addEventListener('change', async e => {
      const f = e.target.files && e.target.files[0];
      e.target.value = ''; // Reset für die nächste Aufnahme
      if (f && typeof __camCb === 'function') {
        const cb = __camCb;
        __camCb = null;
        try { await cb(f); }
        catch (err) { console.error('captureImage:', err); alert(t('imageError', { msg: err?.message || err })); }
      }
    });
  }
}

export function captureImage(callback) {
  setupCamPicker();
  __camCb = callback;
  $('camInput').click();
}

// Einmalige, hochgenaue Standortabfrage als Promise.
function getPositionOnce() {
  return new Promise((resolve, reject) => {
    if (!navigator.geolocation) { reject(new Error('no geolocation')); return; }
    navigator.geolocation.getCurrentPosition(resolve, reject,
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
  });
}

// ==================== Lightbox (eigene, robuste Overlay-Lösung) ====================
let LB = { overlay: null, img: null, cap: null, spinner: null, last: null };

function ensureLightbox() {
  if (LB.overlay) return;
  const overlay = document.createElement('div');
  overlay.id = 'tl-overlay';
  overlay.style.cssText = 'position:fixed;inset:0;z-index:10000;display:none;background:rgba(0,0,0,.92);align-items:center;justify-content:center';

  const fig = document.createElement('figure');
  fig.style.cssText = 'max-width:92vw;max-height:92vh;margin:0;position:relative';

  const spinner = document.createElement('div');
  spinner.style.cssText = 'position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font:500 14px/1.4 system-ui,sans-serif;color:#ccc';

  const img = document.createElement('img');
  img.style.cssText = 'max-width:92vw;max-height:86vh;display:block;margin:0 auto;visibility:hidden';

  // Hülle ums Bild — für 360°-Straßenfotos als Crop-Rahmen (nur Mittelstreifen),
  // sonst transparent/ohne Wirkung.
  const imgWrap = document.createElement('div');
  imgWrap.style.cssText = 'display:flex;align-items:center;justify-content:center';
  imgWrap.appendChild(img);

  const cap = document.createElement('figcaption');
  cap.style.cssText = 'color:#fff;text-align:center;margin-top:10px;font:500 14px/1.4 system-ui,sans-serif';

  // Optionaler „im Viewer öffnen"-Link (z. B. Panoramax-360-Viewer).
  const link = document.createElement('a');
  link.target = '_blank'; link.rel = 'noopener';
  link.style.cssText = 'display:none;margin:8px auto 0;color:#9ec5ff;text-align:center;font:500 13px/1.4 system-ui,sans-serif';
  link.addEventListener('click', ev => ev.stopPropagation());

  // Optionaler Download-Button (nur sichtbar, wenn die Einstellung an ist).
  // stopPropagation, damit der Klick nicht das Overlay schließt.
  const dl = document.createElement('button');
  dl.type = 'button';
  dl.style.cssText = 'display:none;margin:10px auto 0;padding:7px 14px;border:0;border-radius:6px;'
    + 'background:#2b6cb0;color:#fff;font:600 13px/1 system-ui,sans-serif;cursor:pointer';
  dl.addEventListener('click', ev => { ev.stopPropagation(); if (LB.dlHandler) LB.dlHandler(); });

  fig.appendChild(spinner);
  fig.appendChild(imgWrap);
  fig.appendChild(cap);
  fig.appendChild(link);
  fig.appendChild(dl);
  overlay.appendChild(fig);
  document.body.appendChild(overlay);

  const close = () => {
    overlay.style.display = 'none';
    if (LB.last && _map) {
      _map.dragging[LB.last.drag ? 'enable' : 'disable']();
      _map.scrollWheelZoom[LB.last.wheel ? 'enable' : 'disable']();
      _map.doubleClickZoom[LB.last.dbl ? 'enable' : 'disable']();
      LB.last = null;
    }
  };
  overlay.addEventListener('click', close);
  document.addEventListener('keydown', e => {
    if (overlay.style.display !== 'none' && e.key === 'Escape') close();
  });

  LB = { overlay, img, imgWrap, cap, spinner, dl, link, last: null, dlHandler: null };
}

// Lädt das gezeigte Bild herunter (data-URL ODER Server-URL — fetch kann beides).
async function downloadLightboxImage(href, title) {
  try {
    const resp = await fetch(href);
    const blob = await resp.blob();
    let name = (title || 'tourlocate-bild').replace(/[^\w.-]+/g, '_').slice(0, 60) || 'tourlocate-bild';
    if (!/\.(jpe?g|png|webp)$/i.test(name)) name += '.jpg';
    triggerBlobDownload(name, blob);
  } catch (e) {
    console.error('downloadLightboxImage:', e);
    showToast(t('imageLoadError'));
  }
}

export function openLightbox(href, title = '', credit = '', opts = {}) {
  ensureLightbox();
  LB.spinner.style.display = 'flex';
  LB.spinner.textContent = t('loadingImage');
  LB.img.style.visibility = 'hidden';
  // Bild-Attribution (falls vorhanden) an die Bildunterschrift anhängen.
  LB.cap.textContent = [title, credit].filter(Boolean).join(' · ');

  // 360°-Straßenfoto: Bild im Crop-Rahmen groß (nur Mittelstreifen) statt
  // verzerrt; sonst normale, maximale Darstellung.
  if (opts.pano) {
    LB.imgWrap.style.cssText = 'position:relative;overflow:hidden;background:#000;display:block;width:min(92vw,900px);height:min(68vh,540px)';
    LB.img.style.cssText = 'position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:auto;height:200%;max-width:none;visibility:hidden';
  } else {
    LB.imgWrap.style.cssText = 'display:flex;align-items:center;justify-content:center';
    LB.img.style.cssText = 'max-width:92vw;max-height:86vh;display:block;margin:0 auto;visibility:hidden';
  }
  // Optionaler „im Viewer öffnen"-Link (z. B. Panoramax-360-Viewer).
  if (opts.linkUrl) {
    LB.link.href = opts.linkUrl;
    LB.link.textContent = '↗ ' + (opts.linkText || '');
    LB.link.style.display = 'block';
  } else {
    LB.link.style.display = 'none';
  }

  // Download-Button je nach Einstellung ein-/ausblenden und verdrahten.
  if (getSetting('imgDownload') === 'on') {
    LB.dl.textContent = '⤓ ' + t('imgDownloadBtn');
    LB.dl.style.display = 'block';
    LB.dlHandler = () => downloadLightboxImage(href, title);
  } else {
    LB.dl.style.display = 'none';
    LB.dlHandler = null;
  }
  LB.overlay.style.display = 'flex';

  // Karten-Gesten sperren, Zustand zum Wiederherstellen merken
  if (_map) {
    LB.last = {
      drag: _map.dragging.enabled(),
      wheel: _map.scrollWheelZoom.enabled(),
      dbl: _map.doubleClickZoom.enabled()
    };
    _map.dragging.disable();
    _map.scrollWheelZoom.disable();
    _map.doubleClickZoom.disable();
  }

  // Preload → erst nach load anzeigen (Fix für „erster Klick zeigt nichts" in FF)
  const pre = new Image();
  pre.onload = () => {
    LB.img.src = pre.src;
    LB.spinner.style.display = 'none';
    LB.img.style.visibility = 'visible';
  };
  pre.onerror = () => { LB.spinner.textContent = t('imageLoadError'); };
  requestAnimationFrame(() => { pre.src = href; });
}

// ==================== Kurz-Einblendung (Toast) ====================
// Schlichte, selbst schließende Meldung unten mittig. Optional mit einer
// Aktion (z. B. „Nicht mehr anzeigen"). Nur DOM + Inline-Styles, kein CSS nötig.
let __toastEl = null, __toastTimer = null;
function showToast(text, { actionLabel = '', onAction = null, ms = 4000 } = {}) {
  if (!__toastEl) {
    __toastEl = document.createElement('div');
    __toastEl.style.cssText = 'position:fixed;left:50%;bottom:calc(env(safe-area-inset-bottom, 0px) + 84px);transform:translateX(-50%);z-index:10001;'
      + 'max-width:90vw;display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:8px;'
      + 'background:rgba(30,30,30,.94);color:#fff;font:500 14px/1.3 system-ui,sans-serif;'
      + 'box-shadow:0 2px 12px rgba(0,0,0,.35)';
    document.body.appendChild(__toastEl);
  }
  __toastEl.textContent = '';
  const span = document.createElement('span');
  span.textContent = text;
  __toastEl.appendChild(span);
  if (actionLabel && onAction) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = actionLabel;
    btn.style.cssText = 'background:none;border:none;color:#7fb2ff;font:600 14px/1.3 system-ui,sans-serif;'
      + 'cursor:pointer;padding:0;white-space:nowrap';
    btn.onclick = () => { try { onAction(); } finally { hideToast(); } };
    __toastEl.appendChild(btn);
  }
  __toastEl.style.display = 'flex';
  clearTimeout(__toastTimer);
  __toastTimer = setTimeout(hideToast, ms);
}
function hideToast() {
  clearTimeout(__toastTimer);
  if (__toastEl) __toastEl.style.display = 'none';
}

// Original-Foto einer App-Kamera-Aufnahme in die öffentliche Galerie
// (DCIM/„Tourlocate") sichern — über unser projekteigenes natives Gallery-
// Plugin (tourlocate-android). Greift NUR in der nativen Capacitor-App — im
// Browser ist window.Capacitor nicht vorhanden, dann passiert nichts. Best
// effort: Fehler brechen den Foto-/POI-Ablauf nicht ab.
const ALBUM_NAME = 'Tourlocate';
async function saveCaptureToAlbum(file) {
  const Cap = window.Capacitor;
  const Gallery = Cap?.Plugins?.Gallery;
  if (!Cap?.isNativePlatform?.() || !Gallery) return; // nur in der App
  try {
    // Original-Bytes als Base64-DataURL (bewusst OHNE Downscale/HEIC-Umwandlung
    // — die Galerie soll das echte Foto mit EXIF-GPS/Datum bekommen). Das native
    // Plugin schneidet das „data:"-Präfix selbst ab und legt DCIM/<album> an.
    const dataUrl = await new Promise((res, rej) => {
      const r = new FileReader();
      r.onload = () => res(r.result);
      r.onerror = () => rej(r.error || new Error('read-failed'));
      r.readAsDataURL(file);
    });
    await Gallery.savePhoto({
      data: dataUrl,
      album: ALBUM_NAME,
      fileName: 'tourlocate-' + Date.now()
    });
    // Beim ERSTEN Speichern ein ausführliches Info-Popup (EXIF-Hinweis), danach
    // nur noch der kurze Bestätigungs-Toast. Der EXIF-Hinweis ist im Dashboard
    // wieder einschaltbar (Einstellung dcimExifInfo).
    if (getSetting('dcimExifInfo') !== 'off') {
      showDcimExifInfo();
      setSetting('dcimExifInfo', 'off');
    } else if (getSetting('albumConfirm') !== 'off') {
      showToast(t('albumSaved', { album: ALBUM_NAME }), {
        actionLabel: t('albumDontShow'),
        onAction: () => setSetting('albumConfirm', 'off')
      });
    }
  } catch (e) {
    console.error('saveCaptureToAlbum:', e);
    showToast(t('albumSaveError'));
  }
}

// Einmaliger, ausführlicher Hinweis, dass Fotos MIT EXIF-Geodaten ins
// Geräte-Album gespeichert werden (wiederverwendet die Hilfe-Overlay-Optik).
function showDcimExifInfo() {
  document.getElementById('tl-dcim-info')?.remove();
  const overlay = document.createElement('div');
  overlay.id = 'tl-dcim-info';
  overlay.className = 'tl-help-overlay';
  const box = document.createElement('div');
  box.className = 'tl-help-box';
  box.addEventListener('click', ev => ev.stopPropagation());
  const h = document.createElement('h2');
  h.textContent = t('dcimExifTitle');
  const p = document.createElement('p');
  p.textContent = t('dcimExifBody');
  const ok = document.createElement('button');
  ok.type = 'button';
  ok.textContent = t('dcimExifOk');
  ok.style.cssText = 'margin-top:14px;padding:8px 18px;border:0;border-radius:7px;'
    + 'background:#2b6cb0;color:#fff;font:600 14px/1 system-ui,sans-serif;cursor:pointer';
  ok.onclick = () => overlay.remove();
  box.append(h, p, ok);
  overlay.appendChild(box);
  overlay.addEventListener('click', () => overlay.remove());
  document.body.appendChild(overlay);
}

// ==================== Hilfe-/Info-Overlay ====================
// Gemeinsames Modal für Hilfe UND Danke/Credits (gleiches Layout). titleKey/
// htmlKey verweisen auf die i18n-Texte.
function openInfoModal(titleKey, htmlKey) {
  document.getElementById('tl-help')?.remove();
  const overlay = document.createElement('div');
  overlay.id = 'tl-help';
  overlay.className = 'tl-help-overlay';

  const box = document.createElement('div');
  box.className = 'tl-help-box';
  box.innerHTML = `<h2>${t(titleKey)}</h2>${t(htmlKey)}`;
  box.addEventListener('click', ev => ev.stopPropagation());

  const closeBtn = document.createElement('button');
  closeBtn.type = 'button';
  closeBtn.className = 'tl-help-close';
  closeBtn.textContent = '×';
  closeBtn.onclick = () => overlay.remove();
  box.prepend(closeBtn);

  overlay.appendChild(box);
  overlay.addEventListener('click', () => overlay.remove());
  document.addEventListener('keydown', function esc(e) {
    if (e.key === 'Escape') { overlay.remove(); document.removeEventListener('keydown', esc); }
  });
  document.body.appendChild(overlay);
}
function openHelp() { openInfoModal('helpTitle', 'helpHtml'); }
function openCredits() { openInfoModal('creditsTitle', 'creditsHtml'); }

// ==================== Anlegen/Bearbeiten-Dialog ====================
// Ein gemeinsames Formular für beide Fälle; ersetzt die früheren
// prompt()-Abfragen (einheitliche Darstellung auf allen Systemen).
export function openPoiDialog(map, p, mode) {
  const isCreate = mode === 'create';
  const staged = {
    img: p.img || '',
    imgAttribution: p.imgAttribution || '',
    imgAttributionUrl: p.imgAttributionUrl || '',
    wikipedia: p.wikipedia || '',
    wikipediaText: p.wikipediaText || ''
  };

  const c = document.createElement('div');
  c.className = 'tl-form';

  const head = document.createElement('div');
  const headStrong = document.createElement('strong');
  headStrong.textContent = isCreate ? t('newStation') : t('edit');
  head.appendChild(headStrong);
  c.appendChild(head);

  const makeField = (labelText, value) => {
    const label = document.createElement('label');
    label.append(labelText);
    const input = document.createElement('input');
    input.value = value;
    label.appendChild(input);
    c.appendChild(label);
    return input;
  };
  const nameInput = makeField(t('nameLabel'), p.name || '');
  const linkInput = makeField(t('linkLabel'), p.link || '');
  const linkTextInput = makeField(t('linkTextLabel'), p.linkText || '');

  // 4a — „Wikipedia-Artikel in der Nähe": GeoSearch um die Markerposition,
  // Treffer mit Thumbnail + Kurztext. Der Wikipedia-Link ist SEPARAT vom freien
  // Link oben (beide können nebeneinander existieren); ein ausgewählter Treffer
  // setzt stets Wikipedia-Link + -Titel neu und übernimmt das Artikelbild (inkl.
  // Attribution), falls der POI noch keines hat. Reine Dialog-Aktion → keine
  // Karten-Ebene, Antippen-Geste bleibt unberührt.
  const wikiRow = document.createElement('div');
  wikiRow.className = 'tl-form-row';
  const wikiBtn = document.createElement('button');
  wikiBtn.type = 'button';
  wikiBtn.textContent = t('wikiNearby');
  wikiRow.appendChild(wikiBtn);
  c.appendChild(wikiRow);

  const wikiResults = document.createElement('div');
  wikiResults.className = 'tl-wiki-results';
  wikiResults.style.display = 'none';
  c.appendChild(wikiResults);

  // Zeile „angehängter Wikipedia-Artikel" mit Entfernen-Knopf
  const wikiAttached = document.createElement('div');
  wikiAttached.className = 'tl-wiki-attached';
  const wikiAttachedLabel = document.createElement('span');
  const wikiAttachedClear = document.createElement('button');
  wikiAttachedClear.type = 'button';
  wikiAttachedClear.className = 'tl-wiki-clear';
  wikiAttachedClear.textContent = '✕';
  wikiAttachedClear.title = t('wikiRemove');
  wikiAttached.append(wikiAttachedLabel, wikiAttachedClear);
  c.appendChild(wikiAttached);

  const updateWikiAttached = () => {
    if (staged.wikipedia) {
      wikiAttachedLabel.textContent = '📖 ' + (staged.wikipediaText || 'Wikipedia');
      wikiAttached.style.display = 'flex';
    } else {
      wikiAttached.style.display = 'none';
    }
  };
  wikiAttachedClear.onclick = ev => {
    ev.stopPropagation();
    staged.wikipedia = '';
    staged.wikipediaText = '';
    updateWikiAttached();
  };
  updateWikiAttached();

  const fmtDist = m => m < 1000
    ? `${Math.round(m)} m`
    : `${(m / 1000).toLocaleString(getLang(), { maximumFractionDigits: 1 })} km`;

  wikiBtn.onclick = async ev => {
    ev.stopPropagation();
    wikiBtn.disabled = true;
    wikiResults.style.display = 'block';
    wikiResults.textContent = t('wikiSearching');
    try {
      const ll = p.marker.getLatLng(); // aktuelle (ggf. verschobene) Position
      const hits = await fetchNearbyArticles(ll.lat, ll.lng);
      wikiResults.textContent = '';
      if (!hits.length) { wikiResults.textContent = t('wikiNone'); return; }
      hits.forEach(h => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'tl-wiki-item';

        if (h.thumb) {
          const im = document.createElement('img');
          im.className = 'tl-wiki-thumb';
          im.src = h.thumb;
          im.alt = '';
          im.loading = 'lazy';
          item.appendChild(im);
        }
        const txt = document.createElement('div');
        txt.className = 'tl-wiki-text';
        const ttl = document.createElement('div');
        ttl.className = 'tl-wiki-title';
        ttl.textContent = h.dist != null ? `${h.title} · ${fmtDist(h.dist)}` : h.title;
        txt.appendChild(ttl);
        if (h.extract) {
          const ex = document.createElement('div');
          ex.className = 'tl-wiki-extract';
          ex.textContent = h.extract;
          txt.appendChild(ex);
        }
        item.appendChild(txt);

        item.onclick = async e2 => {
          e2.stopPropagation();
          // Separater Wikipedia-Link; Titel IMMER mitführen (Punkt 2: beim
          // Wechsel des Artikels wird die automatische Beschriftung angepasst).
          staged.wikipedia = h.url;
          staged.wikipediaText = h.title;
          updateWikiAttached();
          wikiResults.style.display = 'none';
          // Artikelbild übernehmen (bei vorhandenem Bild mit Rückfrage); die
          // Attribution kommt bei Wikipedia aus einem zweiten Commons-Request.
          if (h.thumb) {
            await attachExternalImage(
              h.thumb,
              () => h.file ? fetchImageAttribution(h.file) : Promise.resolve(null),
              t('wikiReplaceImage'));
          }
        };
        wikiResults.appendChild(item);
      });
    } catch (e) {
      wikiResults.textContent = t('wikiError');
    } finally {
      wikiBtn.disabled = false;
    }
  };

  // Straßenfoto (Panoramax) als POI-Bild übernehmen. Panoramax ist offen
  // (CC-BY-SA) → speicher-/exporttauglich (anders als Mapillary). 360°-Bilder
  // werden beim Übernehmen auf einen flachen Mittelstreifen beschnitten (sonst
  // als POI-Bild verzerrt). Reine Dialog-Aktion, key-los wie Commons.
  const panoRow = document.createElement('div');
  panoRow.className = 'tl-form-row';
  const panoBtn = document.createElement('button');
  panoBtn.type = 'button';
  panoBtn.textContent = t('panoNearby');
  panoRow.appendChild(panoBtn);
  c.appendChild(panoRow);

  const panoResults = document.createElement('div');
  panoResults.className = 'tl-wiki-results';
  panoResults.style.display = 'none';
  c.appendChild(panoResults);

  panoBtn.onclick = async ev => {
    ev.stopPropagation();
    panoBtn.disabled = true;
    panoResults.style.display = 'block';
    panoResults.textContent = t('panoSearching');
    try {
      const ll = p.marker.getLatLng();
      const d = 0.0025; // ~250 m Umkreis
      const bbox = [ll.lng - d, ll.lat - d, ll.lng + d, ll.lat + d];
      const hits = (await fetchStreetPhotosInBounds(bbox, 40))
        .filter(h => h.full)
        .map(h => ({ ...h, dist: haversineKm([[ll.lat, ll.lng], [h.lat, h.lng]]) * 1000 }))
        .sort((a, b) => a.dist - b.dist)
        .slice(0, 20);
      panoResults.textContent = '';
      if (!hits.length) { panoResults.textContent = t('panoNone'); return; }
      hits.forEach(h => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'tl-wiki-item';
        const im = document.createElement('img');
        im.className = 'tl-wiki-thumb';
        im.src = h.thumb; im.alt = ''; im.loading = 'lazy';
        item.appendChild(im);
        const txt = document.createElement('div');
        txt.className = 'tl-wiki-text';
        const ttl = document.createElement('div');
        ttl.className = 'tl-wiki-title';
        ttl.textContent = fmtDist(h.dist) + (h.pano ? ' · 360°' : '');
        txt.appendChild(ttl);
        const sub = document.createElement('div');
        sub.className = 'tl-wiki-extract';
        sub.textContent = h.attribution;
        txt.appendChild(sub);
        item.appendChild(txt);
        item.onclick = async e2 => {
          e2.stopPropagation();
          panoResults.style.display = 'none';
          // 360° → auf flachen Mittelstreifen beschneiden; sonst Originalbild.
          const src = h.pano ? await cropEquirectToFlat(h.full).catch(() => h.full) : h.full;
          await attachExternalImage(
            src,
            () => Promise.resolve({ text: h.attribution, url: h.url }),
            t('panoReplaceImage'));
        };
        panoResults.appendChild(item);
      });
    } catch (e) {
      panoResults.textContent = t('panoError');
    } finally {
      panoBtn.disabled = false;
    }
  };

  // 4a (Commons) — „Bild aus der Nähe (Commons)": georeferenzierte Wikimedia-
  // Commons-Fotos; ausgewähltes Bild wird als POI-Bild übernommen (inkl.
  // Attribution). Normale Ortsfotos → als POI-Bild geeignet. Reine
  // Dialog-Aktion → keine Karten-Ebene, Antippen-Geste bleibt unberührt.
  const commonsRow = document.createElement('div');
  commonsRow.className = 'tl-form-row';
  const commonsBtn = document.createElement('button');
  commonsBtn.type = 'button';
  commonsBtn.textContent = t('commonsNearby');
  commonsRow.appendChild(commonsBtn);
  c.appendChild(commonsRow);

  const commonsResults = document.createElement('div');
  commonsResults.className = 'tl-wiki-results';
  commonsResults.style.display = 'none';
  c.appendChild(commonsResults);

  commonsBtn.onclick = async ev => {
    ev.stopPropagation();
    commonsBtn.disabled = true;
    commonsResults.style.display = 'block';
    commonsResults.textContent = t('commonsSearching');
    try {
      const ll = p.marker.getLatLng();
      const hits = await fetchNearbyCommonsImages(ll.lat, ll.lng);
      commonsResults.textContent = '';
      if (!hits.length) { commonsResults.textContent = t('commonsNone'); return; }
      hits.forEach(h => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'tl-wiki-item';

        const im = document.createElement('img');
        im.className = 'tl-wiki-thumb';
        im.src = h.img;
        im.alt = '';
        im.loading = 'lazy';
        item.appendChild(im);

        const txt = document.createElement('div');
        txt.className = 'tl-wiki-text';
        const ttl = document.createElement('div');
        ttl.className = 'tl-wiki-title';
        ttl.textContent = h.dist != null ? `${h.title} · ${fmtDist(h.dist)}` : h.title;
        txt.appendChild(ttl);
        const sub = document.createElement('div');
        sub.className = 'tl-wiki-extract';
        sub.textContent = h.attribution;
        txt.appendChild(sub);
        item.appendChild(txt);

        item.onclick = async e2 => {
          e2.stopPropagation();
          commonsResults.style.display = 'none';
          await attachExternalImage(
            h.img,
            () => Promise.resolve({ text: h.attribution, url: h.attributionUrl }),
            t('commonsReplaceImage'));
        };
        commonsResults.appendChild(item);
      });
    } catch (e) {
      commonsResults.textContent = t('commonsError');
    } finally {
      commonsBtn.disabled = false;
    }
  };

  // Bild-Vorschau
  const thumb = document.createElement('img');
  thumb.className = 'tl-form-thumb';
  thumb.alt = '';
  c.appendChild(thumb);

  // Bild-Attribution (Credit) unter der Vorschau
  const attrEl = document.createElement('div');
  attrEl.className = 'tl-credit';
  attrEl.style.display = 'none';
  c.appendChild(attrEl);

  const imgRow = document.createElement('div');
  imgRow.className = 'tl-form-row';
  const imgBtn = document.createElement('button');
  imgBtn.type = 'button';
  const imgDelBtn = document.createElement('button');
  imgDelBtn.type = 'button';
  imgDelBtn.textContent = t('deleteImage');
  imgRow.append(imgBtn, imgDelBtn);
  c.appendChild(imgRow);

  const actionRow = document.createElement('div');
  actionRow.className = 'tl-form-row';
  const saveBtn = document.createElement('button');
  saveBtn.type = 'button';
  saveBtn.textContent = t('save');
  actionRow.appendChild(saveBtn);
  if (isCreate) {
    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.textContent = t('cancel');
    cancelBtn.onclick = ev => {
      ev.stopPropagation();
      p.marker.closePopup(); // popupclose räumt den frischen POI weg
    };
    actionRow.appendChild(cancelBtn);
  } else {
    const deleteBtn = document.createElement('button');
    deleteBtn.type = 'button';
    deleteBtn.textContent = t('deleteStation');
    deleteBtn.className = 'tl-danger';
    deleteBtn.onclick = ev => {
      ev.stopPropagation();
      p.marker.off('popupclose', onPopupClose);
      pushUndo(map);      // Löschen einer Station rückgängig machbar
      removePoi(map, p);  // schließt das Popup automatisch mit
    };
    actionRow.appendChild(deleteBtn);
  }
  c.appendChild(actionRow);

  const updateThumb = () => {
    if (staged.img) {
      thumb.src = staged.img;
      thumb.style.display = 'block';
      imgDelBtn.style.display = '';
      imgBtn.textContent = t('newImage');
    } else {
      thumb.removeAttribute('src');
      thumb.style.display = 'none';
      imgDelBtn.style.display = 'none';
      imgBtn.textContent = t('chooseImage');
    }
    // Credit nur zeigen, wenn Bild UND Attribution vorhanden sind
    if (staged.img && staged.imgAttribution) {
      attrEl.textContent = staged.imgAttribution;
      attrEl.style.display = 'block';
    } else {
      attrEl.textContent = '';
      attrEl.style.display = 'none';
    }
  };

  // Bild aus einer Datei übernehmen: im Server-Modus (Editor) hochladen → URL,
  // sonst als verkleinerte Base64-DataURL (export-tauglich, Filter B). Eine
  // selbst gewählte Datei hat keine Wikipedia-Attribution → Credit zurücksetzen
  // (ein nachfolgender Wiki-Übernahme-Pfad setzt sie anschließend neu).
  const setStagedImageFromFile = async file => {
    if (typeof map.imageStore === 'function') {
      staged.img = await map.imageStore(file, { lat: p.lat, lng: p.lng });
    } else {
      const q = IMG_QUALITIES[getSetting('imgQuality')] || IMG_QUALITIES.medium;
      staged.img = await fileToDataURL(file, q.maxSide, q.quality);
    }
    staged.imgAttribution = '';
    staged.imgAttributionUrl = '';
    updateThumb();
  };

  // Externes Bild (Wikipedia/Panoramax) als POI-Bild übernehmen. Bei schon
  // vorhandenem Bild erst nachfragen; dann Bild laden (CORS→Base64/Upload,
  // Filter B) und die Attribution setzen (CC-BY(-SA)-Pflicht, auch im Export).
  // getAttribution() liefert {text, url} (oder null) und wird erst NACH der
  // Rückfrage aufgerufen — bei „Nein" entfällt ein evtl. Zusatz-Request.
  const attachExternalImage = async (srcUrl, getAttribution, confirmMsg) => {
    if (!srcUrl) return;
    if (staged.img && !confirm(confirmMsg)) return;
    try {
      const resp = await fetch(srcUrl, { mode: 'cors' });
      if (!resp.ok) return;
      const blob = await resp.blob();
      await setStagedImageFromFile(new File([blob], 'photo.jpg', { type: blob.type || 'image/jpeg' }));
      const attr = await getAttribution();
      staged.imgAttribution = attr?.text || '';
      staged.imgAttributionUrl = attr?.url || '';
      updateThumb();
    } catch (_) { /* Bild/Attribution optional */ }
  };

  // Schließen ohne Speichern: beim Anlegen den frischen POI entfernen,
  // beim Bearbeiten das Anzeige-Popup wiederherstellen
  const onPopupClose = () => {
    p.marker.off('popupclose', onPopupClose);
    if (isCreate) {
      removePoi(map, p);
      popUndo(map); // abgebrochenes Anlegen: Snapshot von startCreation verwerfen
    } else {
      bindPoiPopup(map, p, map.state.pois.indexOf(p));
    }
  };

  const save = () => {
    p.marker.off('popupclose', onPopupClose);
    if (!isCreate) pushUndo(map); // Bearbeiten rückgängig machbar (Anlegen bereits gepusht)
    p.name = nameInput.value.trim();
    p.link = linkInput.value.trim();
    p.linkText = linkTextInput.value.trim();
    p.wikipedia = staged.wikipedia;
    p.wikipediaText = staged.wikipediaText;
    p.img = staged.img;
    p.imgAttribution = staged.imgAttribution;
    p.imgAttributionUrl = staged.imgAttributionUrl;
    bindPoiPopup(map, p, map.state.pois.indexOf(p));
    renumberAndRoute(map);
    p.marker.openPopup();
  };

  saveBtn.onclick = ev => { ev.stopPropagation(); save(); };

  imgBtn.onclick = ev => {
    ev.stopPropagation();
    pickImage(async file => {
      imgBtn.disabled = true;
      try {
        await setStagedImageFromFile(file);
      } catch (e) {
        alert(t('imageError', { msg: e?.message || e }));
      } finally {
        imgBtn.disabled = false;
      }
    });
  };

  imgDelBtn.onclick = ev => {
    ev.stopPropagation();
    staged.img = '';
    staged.imgAttribution = '';
    staged.imgAttributionUrl = '';
    updateThumb();
  };

  // Enter in einem Eingabefeld = Speichern
  c.addEventListener('keydown', ev => {
    if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') {
      ev.preventDefault();
      save();
    }
  });

  updateThumb();
  p.marker.bindPopup(c, { minWidth: 240 });
  p.marker.getPopup()._tlDialog = true; // renumberAndRoute lässt offene Dialoge in Ruhe
  // Erst öffnen, DANN den Close-Listener scharf schalten: openPopup schließt
  // ein evtl. offenes Anzeige-Popup desselben Markers, was sonst sofort den
  // Listener auslösen würde.
  p.marker.openPopup();
  p.marker.on('popupclose', onPopupClose);
  setTimeout(() => nameInput.focus(), 0);
}

// ==================== Toolbar & Einstellungen ====================
export function setupUI(map) {
  _map = map;

  // Rückgängig-Knopf hängt am Undo-Stapel, nicht an den POIs
  const updateHistoryBtn = () => {
    const b = $('undoActionBtn');
    if (b) b.disabled = map.state.undoStack.length === 0;
  };
  map.onHistoryChanged = updateHistoryBtn;

  const updateButtons = () => {
    const off = map.state.pois.length === 0;
    ['undoBtn', 'clearBtn', 'exportGeoBtn', 'exportGpxBtn', 'exportHtmlBtn', 'exportZipBtn', 'exportImsBtn', 'sortSel']
      .forEach(id => { const el = $(id); if (el) el.disabled = off; });
  };
  map.onPoisChanged = updateButtons;

  // Sprach-Reihenfolge für den Umschaltknopf (zyklisch) + Flaggen.
  const LANGS = ['de', 'en', 'fr', 'es'];
  const LANG_FLAGS = { de: '🇩🇪', en: '🇬🇧', fr: '🇫🇷', es: '🇪🇸' };
  const LANG_NAMES = { de: 'Deutsch', en: 'English', fr: 'Français', es: 'Español' };
  const updateLangBtn = () => {
    // Button zeigt die Flagge der AKTUELLEN Sprache; ein Klick wechselt zyklisch
    // zur nächsten. Der title nennt die Sprache im Klartext (Barrierefreiheit /
    // Fallback, wo Emoji-Flaggen nicht gerendert werden).
    const l = getLang();
    const b = $('langBtn');
    b.textContent = LANG_FLAGS[l] || l.toUpperCase();
    b.title = LANG_NAMES[l] || l;
  };

  const updateProfileState = () => {
    // Profil ist nur bei echter Routen-Berechnung relevant
    $('profileSel').disabled = getSetting('lineMode') !== 'route';
  };

  // Die Option "Aufgezeichnete Strecke" nur anbieten, wenn ein Track
  // importiert wurde. Wird über map.onTrackChanged aus Import/Löschen/
  // Präsentations-Laden angestoßen.
  const updateTrackOption = () => {
    const sel = $('lineModeSel');
    const opt = sel.querySelector('option[value="track"]');
    const has = !!(map.state.track && map.state.track.length);
    if (opt) opt.disabled = !has;
    // Track entfernt, aber noch ausgewählt → zurück auf Route
    if (!has && getSetting('lineMode') === 'track') setSetting('lineMode', 'route');
    sel.value = getSetting('lineMode');
    updateProfileState();
  };
  map.onTrackChanged = updateTrackOption;

  // Admin-Config (Server-Version): „Kein Routing" → die Option „Route"
  // entfernen und einen evtl. aktiven Route-Modus auf Luftlinie umstellen.
  if (window.TL_EDITOR?.integrations?.routing?.engine === 'none') {
    const sel = $('lineModeSel');
    sel?.querySelector('option[value="route"]')?.remove();
    if (getSetting('lineMode') === 'route') {
      setSetting('lineMode', 'straight');
      if (sel) sel.value = 'straight';
    }
  }

  // onclick-Zuweisung ist idempotent → gefahrlos wiederholbar (bfcache/DDG)
  const bindToolbar = () => {
    $('undoBtn').onclick = () => {
      if (map.state.pois.length) { pushUndo(map); removeLastPoi(map); }
    };
    $('clearBtn').onclick = () => {
      if (map.state.pois.length && confirm(t('confirmClear'))) {
        pushUndo(map);
        clearPois(map);
      }
    };

    // Rückgängig (allgemein, für alle Aktionen)
    const undoBtn2 = $('undoActionBtn');
    if (undoBtn2) undoBtn2.onclick = () => undo(map);

    // Sortierung: Auswahl löst einmalige Sortierung aus
    $('sortSel').onchange = e => {
      const [key, dir] = e.target.value.split('-');
      if (key) { pushUndo(map); sortPois(map, key, dir); }
    };

    // Verbindungsart & Profil
    $('lineModeSel').onchange = e => {
      setSetting('lineMode', e.target.value);
      updateProfileState();
      setRouteWaypoints(map);
    };
    $('profileSel').onchange = e => {
      setSetting('profile', e.target.value);
      applyRoutingSettings(map);
    };

    // Bildqualität
    $('imgQualitySel').onchange = e => setSetting('imgQuality', e.target.value);

    // Download-Button für Einzelbilder in der Lightbox (wirkt auch beim Teilen
    // der Multi-User-Präsentation und im HTML-/ZIP-Export).
    const dlChk = $('imgDownloadChk');
    if (dlChk) dlChk.onchange = e => setSetting('imgDownload', e.target.checked ? 'on' : 'off');

    // Sprache
    $('langBtn').onclick = () => {
      setLang(LANGS[(LANGS.indexOf(getLang()) + 1) % LANGS.length]);
      updateLangBtn();
      renumberAndRoute(map);   // Popups (Datum, Buttons) neu aufbauen
      renderRouteInfo(map);    // Distanz-Text neu formatieren
    };

    // Vollbild
    $('fullscreenBtn').onclick = () => {
      const doc = document;
      const el = doc.documentElement;
      if (doc.fullscreenElement || doc.webkitFullscreenElement) {
        (doc.exitFullscreen || doc.webkitExitFullscreen)?.call(doc);
      } else {
        (el.requestFullscreen || el.webkitRequestFullscreen)?.call(el);
      }
    };

    // Hilfe + Danke/Credits
    $('helpBtn').onclick = openHelp;
    if ($('creditsBtn')) $('creditsBtn').onclick = openCredits;
  };

  // ==================== Seitenleiste ====================
  const setSidebar = open => {
    document.body.classList.toggle('sidebar-closed', !open);
    setSetting('sidebar', open ? 'open' : 'closed');
    // Leaflet an die neue Kartenbreite anpassen (nach der CSS-Transition)
    setTimeout(() => map.invalidateSize(), 250);
  };
  const stored = getSetting('sidebar');
  const initialOpen = stored ? stored === 'open' : window.innerWidth > 720;
  document.body.classList.toggle('sidebar-closed', !initialOpen);
  $('sidebarToggle').onclick = () => setSidebar(document.body.classList.contains('sidebar-closed'));
  $('sidebarClose').onclick = () => setSidebar(false);

  // ==================== Lokaler Foto-Import (Auswahl + Drag & Drop) ====================
  // Läuft die Verarbeitung, zeigt #routeinfo den Fortschritt; danach Ergebnis-Meldung.
  const runPhotoImport = async files => {
    const ri = $('routeinfo');
    const prev = ri.textContent;
    pushUndo(map); // Import rückgängig machbar
    try {
      const result = await importPhotoFiles(map, files, (done, total) => {
        ri.textContent = t('photoLoading', { done, total });
      });
      ri.textContent = prev;
      if (!result.imported) popUndo(map); // nichts importiert → Snapshot verwerfen
      if (result.total === 0) alert(t('photoNone'));
      else alert(t('photoResult', { imported: result.imported, skipped: result.skipped }));
    } catch (e) {
      ri.textContent = prev;
      popUndo(map);
      console.error('Foto-Import fehlgeschlagen:', e);
    }
  };

  // Foto vom Standort aufnehmen → Station an der Position des Fotos.
  // Quelle der Position in dieser Priorität:
  //   1) EXIF-GPS im Foto (schreiben viele Geräte selbst hinein),
  //   2) sonst nach Rückfrage der Live-Gerätestandort (Geolocation),
  //   3) sonst die Kartenmitte (freundlicher Hinweis zum Verschieben).
  // Die Koordinaten liegen getrennt vom Bild (DB bzw. POI) — der Verlust
  // der EXIF-Daten beim späteren Teilen/Export spielt daher keine Rolle.
  const capturePhotoHere = () => {
    captureImage(async file => {
      // Aufgenommenes Original (best effort) in die Galerie sichern — läuft im
      // Hintergrund, unabhängig vom POI-Ablauf, und nur in der nativen App.
      saveCaptureToAlbum(file);

      const ri = $('routeinfo');
      let lat = null, lng = null, exifDate = null;

      // 1) EXIF-GPS aus dem Original-Foto
      try {
        const ex = readExif(await file.arrayBuffer());
        if (ex.lat != null && ex.lng != null) { lat = ex.lat; lng = ex.lng; exifDate = ex.date; }
      } catch (e) { /* kein lesbares EXIF → weiter */ }

      // 2) Kein EXIF → fragen, ob der Gerätestandort geholt werden soll
      if (lat == null && confirm(t('photoAskGeo'))) {
        ri.textContent = t('locating');
        try {
          const pos = await getPositionOnce();
          lat = pos.coords.latitude; lng = pos.coords.longitude;
        } catch (e) { /* Freigabe verweigert / kein Fix → weiter */ }
      }

      // 3) Immer noch keine Position → Kartenmitte
      let atCenter = false;
      if (lat == null) { const c = map.getCenter(); lat = c.lat; lng = c.lng; atCenter = true; }

      // Bild ablegen: Editor → Server-Upload (URL); statisch → Base64-DataURL
      const q = IMG_QUALITIES[getSetting('imgQuality')] || IMG_QUALITIES.medium;
      const now = new Date().toISOString();
      let img;
      try {
        img = (typeof map.imageStore === 'function')
          ? await map.imageStore(file, { lat, lng, date: exifDate || now })
          : await fileToDataURL(file, q.maxSide, q.quality);
      } catch (e) {
        renderRouteInfo(map);
        alert(t('imageError', { msg: e?.message || e }));
        return;
      }

      pushUndo(map);
      createPoi(map, { lat, lng, name: '', img, createdAt: exifDate || now });
      renumberAndRoute(map);
      if (!atCenter) map.setView([lat, lng], Math.max(map.getZoom(), 16));

      ri.textContent = t('photoAdded');
      setTimeout(() => { if (ri.textContent === t('photoAdded')) renderRouteInfo(map); }, 2500);
      if (atCenter) alert(t('photoNoGeo'));
    });
  };

  const bindPhotos = () => {
    $('importPhotosBtn').onclick = () => { const f = $('filePhotos'); f.value = ''; f.click(); };
    $('filePhotos').onchange = e => { if (e.target.files.length) runPhotoImport(e.target.files); };
    const camBtn = $('takePhotoBtn');
    if (camBtn) camBtn.onclick = capturePhotoHere;
  };

  // Kamera-Knopf direkt auf der Karte (unten rechts, Stil wie „Mein
  // Standort") — schneller Zugriff unterwegs, ohne die Seitenleiste zu
  // öffnen. Nur dieses eine zusätzliche Element, damit die Karte ruhig bleibt.
  const addCameraControl = () => {
    const btn = L.DomUtil.create('a');
    btn.href = '#';
    btn.title = t('takePhoto');
    btn.setAttribute('role', 'button');
    btn.setAttribute('aria-label', t('takePhoto'));
    btn.innerHTML = CAMERA_SVG;
    btn.style.cssText = 'display:flex;align-items:center;justify-content:center;width:30px;height:30px';
    L.DomEvent.on(btn, 'click', e => { L.DomEvent.stop(e); capturePhotoHere(); });
    const ctrl = L.control({ position: 'bottomright' });
    ctrl.onAdd = () => {
      const d = L.DomUtil.create('div', 'leaflet-bar');
      d.appendChild(btn);
      L.DomEvent.disableClickPropagation(d);
      return d;
    };
    ctrl.addTo(map);
  };

  // Drag & Drop über die gesamte Karte. dragenter/leave werden gezählt,
  // weil sie bei jedem Kindelement erneut feuern (sonst flackert das Overlay).
  const setupDragDrop = () => {
    const mapEl = map.getContainer();
    let depth = 0;
    const hasFiles = e => e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');

    mapEl.addEventListener('dragenter', e => {
      if (!hasFiles(e)) return;
      e.preventDefault();
      depth++;
      document.body.classList.add('dragging-photos');
    });
    mapEl.addEventListener('dragover', e => { if (hasFiles(e)) e.preventDefault(); });
    mapEl.addEventListener('dragleave', () => {
      depth = Math.max(0, depth - 1);
      if (depth === 0) document.body.classList.remove('dragging-photos');
    });
    mapEl.addEventListener('drop', e => {
      if (!hasFiles(e)) return;
      e.preventDefault();
      depth = 0;
      document.body.classList.remove('dragging-photos');
      if (e.dataTransfer.files.length) runPhotoImport(e.dataTransfer.files);
    });
  };

  // ==================== WebDAV ====================
  const bindWebdav = () => {
    // Die User-Variante (Editor) hat diesen (proxy-basierten) WebDAV-Abschnitt
    // nicht — dort läuft der Cloud-Import server-seitig (editor.js). Fehlt der
    // Knopf, ist nichts zu verdrahten.
    if (!$('webdavImportBtn')) return;
    [['webdavUrlInp', 'webdavUrl'], ['webdavUserInp', 'webdavUser'], ['webdavPassInp', 'webdavPass']]
      .forEach(([id, key]) => {
        const inp = $(id);
        inp.value = getSetting(key);
        inp.onchange = () => setSetting(key, inp.value.trim());
      });

    $('webdavImportBtn').onclick = async () => {
      const btn = $('webdavImportBtn');
      const ri = $('routeinfo');
      const prev = ri.textContent;
      btn.disabled = true;
      pushUndo(map); // Import rückgängig machbar
      try {
        const result = await importFromWebdav(map, (done, total) => {
          ri.textContent = t('webdavLoading', { done, total });
        });
        ri.textContent = prev;
        if (!result.imported) popUndo(map);
        alert(t('webdavResult', { imported: result.imported, skipped: result.skipped }));
      } catch (e) {
        ri.textContent = prev;
        popUndo(map);
        alert(webdavErrorMessage(e));
      } finally {
        btn.disabled = false;
      }
    };
  };

  // Gespeicherte Einstellungen in die Selects übernehmen
  $('lineModeSel').value = getSetting('lineMode');
  $('profileSel').value = getSetting('profile');
  $('imgQualitySel').value = getSetting('imgQuality');
  if ($('imgDownloadChk')) $('imgDownloadChk').checked = getSetting('imgDownload') === 'on';

  applyI18n();
  updateLangBtn();
  updateTrackOption();
  bindToolbar();
  bindWebdav();
  bindPhotos();
  addCameraControl();
  setupDragDrop();
  window.addEventListener('pageshow', bindToolbar);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) bindToolbar(); });

  // ESC schließt offene Popups; Ctrl/Cmd+Z macht rückgängig
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && map._popup) { map.closePopup(); return; }
    if ((e.ctrlKey || e.metaKey) && !e.shiftKey && (e.key === 'z' || e.key === 'Z')) {
      const tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || e.target.isContentEditable) return;
      e.preventDefault();
      undo(map);
    }
  });

  updateButtons();
  updateHistoryBtn();
}
