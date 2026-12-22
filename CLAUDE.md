# CLAUDE.md

Guidance for Claude Code (claude.ai/code) when working in this repository.

## Project

Tourlocate is a static, no-build, client-side web app for planning a tour: double-click (mobile: tap/long-press) the map to drop numbered POIs ("Stationen"), auto-route between them (own router adapter `map-routing.js`: FOSSGIS-OSRM default, optional self-hosted OSRM/GraphHopper/Valhalla — **no** Leaflet Routing Machine anymore), and export/import as GeoJSON, GPX, or a single self-contained HTML file that works offline. Plain HTML/CSS/JS (ES modules) from CDNs (jsDelivr) — no `package.json`, bundler, linter, or test suite.

There is also a multi-user server version under `app/` (PHP + SQLite) that reuses the same `js/` modules; its architecture/security model is in `app/DESIGN.md`, its operation in the [docs site](https://tourlocate.github.io/docs/). **This file covers the static core.**

Pinned CDN libraries (in `index.html`): Leaflet 1.9.4, Leaflet Control Geocoder **2.4.0** (the last callback-API version — 3.x+ switched to Promises, which breaks the callback-based adapter in `map-core.js`; keep it pinned), `@tmcw/togeojson` 5.8.1 (UMD global is lowercase `togeojson`), `heic2any` 0.0.4. (Leaflet Routing Machine was removed — routing now goes through `map-routing.js`.)

## Running

No build step; ES modules need http, not `file://`:

```
python3 -m http.server 8000
```

No test/lint command — verify manually in the browser (see Verification).

## Architecture

`index.html` loads the CDN libs with `defer`, then `<script type="module" src="js/main.js">` — modules run after the deferred scripts, so global `L` exists at module-eval time (keep this order; `map-config.js` relies on it).

`js/main.js` entry: `initMap()` → `setupPOIs(map)` → `setupUI(map)` → `setupIO(map)`. `map` is the shared state container. **`map.state.pois` is the source of truth** (`[{lat,lng,name,link,img,marker}]`, `img` = base64 JPEG data URL); markers are only the view — all ordering/CRUD goes through this array. `map.onPoisChanged` (set by `map-ui.js`) refreshes toolbar state, called from `renumberAndRoute()`.

Modules (focus: the non-obvious bits an agent can't rederive):
- **`map-config.js`** — constants: view, tile layers (OSM/CyclOSM/OpenTopo/EOX-Sentinel-2; all `crossOrigin:'anonymous'` **required** so export can draw tiles to a canvas; EOX is CC BY-NC-SA), `ROUTING_PROFILES` (FOSSGIS OSRM car/bike/foot), CDN URLs for export inlining, `IMG_QUALITIES`.
- **`map-settings.js`** — `getSetting`/`setSetting` in localStorage (try/catch for private mode).
- **`map-i18n.js`** — UI strings **de/en/fr/es**, `t(key,vars)`, `applyI18n()` (translates `data-i18n`/`data-i18n-title`). **Every user-facing string goes through `t()`.** German is the source; missing keys fall back to German (`STRINGS[lang][key] ?? STRINGS.de[key] ?? key`).
- **`map-core.js`** — `setRouteWaypoints` honors `lineMode` (route / straight→haversine / track / none; <2 POIs clears), `renderRouteInfo` (re-render distance from `state.lastKm`), `fitToMarkers`. **Routing is per-segment (P2):** `route` mode routes each POI pair separately via `routeBySegments` and caches it in `map._segCache` (key = engine/url/profile + both coords) → only changed segments re-route; also sidesteps GraphHopper's 5-waypoint limit; failed segments fall back to a straight line (uncached). `map._routeReqId` discards late responses. **Hybrid (P3):** `pickRouting` chooses the primary engine for a segment only if both ends are inside `routing.coverage` (bbox), else `routing.fallback`. **Persistence (P2):** `serializeRouteSegments`/`hydrateRouteSegments` save/restore segment geometry in the presentation (editor) so reopening re-routes nothing; `routingSig` guards validity.
- **`map-routing.js`** — the router adapter (replaced Leaflet Routing Machine). `route(routing, profile, waypoints)` dispatches to `routeOsrm` (GeoJSON), `routeGraphHopper` (`points_encoded=false`), `routeGraphHopperProxy` (→ `app/api/route.php`, keeps the key server-side), `routeValhalla` (POST + self-decoded polyline6); each returns `{coords, km}`. `routingEnabled` = engine ≠ 'none'. Server config via `window.TL_EDITOR.integrations.routing`; without it the FOSSGIS-OSRM default applies.
- **`map-pois.js`** — `createPoi()` is the **shared factory for interactive creation AND import — always create POIs through it** (stamps `createdAt`); plus `bindPoiPopup`, `renumberAndRoute`, remove/clear, `sortPois`, `setupPOIs` (gestures: desktop dblclick/right-click, mobile tap/long-press via `L.Browser.mobile`).
- **`map-ui.js`** — `openPoiDialog` (the one shared create/edit form), sidebar (`<details>` sections, state via `sidebar` setting, `invalidateSize()` after toggle), controls, WebDAV fields, photo import (button + drag-drop via `#dropOverlay`), lightbox, `pickImage`. `#routeinfo` doubles as export/import progress.
- **`map-photos.js`** — `importPhotoFiles`: local counterpart to the WebDAV import (EXIF GPS/date → POIs, skip no-GPS, sort by date). Same `createPoi`/`sortPois`/`fitToMarkers` path.
- **`map-exif.js`** — dependency-free EXIF reader (`readExif`: GPS + DateTimeOriginal for **JPEG and HEIC/HEIF**; HEIC walks ISOBMFF `meta→iinf→iloc` to the `Exif` item, both byte orders) and JPEG writer (`writeExif`: spec-compliant little-endian APP1, word-aligned heap). Canvas re-encode strips EXIF → the ZIP export re-stamps via `writeExif`.
- **`map-utils.js` HEIC** — `fileToDataURL` converts HEIC via `heicToJpegBlob`, running heic2any in a **throwaway hidden iframe** (one per image). Deliberate: heic2any's global libheif/WASM hangs on the 2nd call in the same context, and it needs `<canvas>`/`document` (no Worker). **Do not simplify to calling `heic2any()` in a loop.**
- **`map-webdav.js`** — `importFromWebdav`: PROPFIND listing, GET per image, `readExif`, skip no-GPS, `createPoi`, sort+fit. Goes through `webdav-proxy.php` via `proxyFetch()`; `webdavErrorMessage` maps failures to translated hints.
- **`map-io.js`** — `setupIO`, GeoJSON builder (`createdAt`/`linkText`), Komoot GPX (`<time>` **before** `<name>` in `<wpt>` per schema, route as `<trk>`), imports via `importFeatures`→`createPoi`, offline HTML export (`captureMapSnapshot` + `fetchLeafletAssets` + `buildExportHtml`): single-file (base64 images) or ZIP (`bilder/` JPEGs re-stamped via `writeExif`). Filenames `tourlocate-YYYY-MM-DD.*`.
- **`map-utils.js`** — helpers: `fileToDataURL` (HEIC + 3-tier decode + downscale), `triggerBlobDownload` (DuckDuckGo workaround), `haversineKm`, `buildZipBlob` (minimal store-only ZIP — JPEGs already compressed), `escapeHtml`/`escapeXml`.
- **Optional content services** (mostly server-editor, admin-gated via `window.TL_EDITOR.integrations`; the static app only runs Panoramax + Wikipedia/Commons, both key-less): `map-wikipedia.js` (Wikimedia GeoSearch — nearby articles + Commons images with attribution; consumed by `openPoiDialog`). `map-streetview.js`/`map-streetview-overlay.js`, `map-mapillary.js`, `map-photo-overlay.js` (switchable camera-marker overlays for street photos — Panoramax key-less/CC-BY-SA, Mapillary token + live-only; shared factory `createCameraOverlay`; 360° images flagged `pano` and shown as a flat centre-crop, not filtered. **Panoramax** thumbnails open in Tourlocate's **lightbox** (`onImageClick`→`openLightbox` with `{pano,linkUrl}`: pano-crop + Panoramax-viewer link) AND can be **adopted as the POI image** via `openPoiDialog`'s "Straßenfoto (Panoramax)" action — 360° are cropped flat with `cropEquirectToFlat` (canvas, CORS) before adopting, with CC-BY-SA attribution. **Mapillary stays live-only** (ToS): no lightbox, no adoption, external viewer link only). `map-overpass.js` + `map-overpass-ui.js` + `overpass-presets.js` (4c "nearby places" via Overpass — curated **iD-schema presets** with icons + multilingual labels + search aliases (`matchPresets`) or free OSM tag; entries: top-right map control `setupOverpassControl` (the 📍 pin icon) AND category recognition in the geocoder search field via the `map._ovpAugment`/`_ovpPick` hooks (the POI-dialog action was removed — the dialog now offers Panoramax instead); adds results as POIs incl. `wikipedia`/`wikidata`; endpoint admin-configurable, `freeTagFilter` validates against QL-injection). `map-osm-interactive.js` (Paket C — optional **vector base layer "OSM interaktiv"**: OpenFreeMap via **maplibre-gl + maplibre-gl-leaflet**, both **lazy-loaded** from jsDelivr only when the layer is selected — NOT in the pinned index.html set. Clickable OSM objects: single-click/tap on a feature → explore popup + "add to tour" via the `map._osmExplore` hook checked in `map-pois.js` before POI creation (deliberate dblclick/long-press still places a stop); feature-id decodes to OSM id `id/10` + type `id%10` → OSM-API tags. The WebGL layer is **not export-capturable** → its `_url` falls back to OSM raster for the snapshot; live stays vector).

Intentional import cycle `map-pois.js` ↔ `map-ui.js` (safe: all cross-calls fire at event time, after both modules load).

**`webdav-proxy.php`** (repo root) — the only server-side code in the static app: relays WebDAV PROPFIND/GET server-side (browsers can't do this cross-origin due to CORS). Credentials pass through per-request, never persisted. Needs PHP + `curl`. **Do not weaken the open-relay hardening:** https-only, actions `list`/`get` only, and the resolved IP is checked with `FILTER_FLAG_NO_PRIV_RANGE | NO_RES_RANGE` — the real SSRF boundary (also blocks the cloud-metadata IP); `PROXY_KEY` + Origin/Referer are only weak-but-cheap scanner deterrents (the key is public in JS). `CURLOPT_FOLLOWLOCATION` off; size/timeout capped. Proxy failures set `X-Proxy-Error` + the concrete reason in the body (surfaced as `err.detail`); a non-OK response *without* that header means PHP didn't run (`'nophp'`).

## Critical patterns — do not regress these

- **Popup content must be DOM elements with handlers attached at build time** (`bindPoiPopup`, `openPoiDialog`). Leaflet's `bindPopup` reuses the popup and swaps content **without firing `popupopen`**, so popupopen-based (re)binding silently breaks — the historical "Bearbeiten reagiert nicht" bug. Never go back to HTML strings + `popupopen` wiring.
- **Dialog lifecycle** (`openPoiDialog`): the popup gets a `_tlDialog` flag so `renumberAndRoute()` won't replace an open dialog; `bindPoiPopup` clears it. The `popupclose` listener (create: remove fresh POI; edit: restore view popup) is attached **after** `openPopup()` — attaching before would fire it when `openPopup` closes the previous popup. `save()` detaches it before rebinding.
- **Exactly one binding site per button, via `onclick`** (idempotent), so the `pageshow`/`visibilitychange` re-binding (DuckDuckGo/bfcache robustness) can't double-fire downloads. The old `addEventListener` double-binding caused two downloads per export.
- **Single-file HTML export**: payload in `<script type="application/json" id="tl-data">` with every opening `<` JSON-escaped as `<` (prevents premature `</script>`); Leaflet js/css fetched from cached CDN URLs and inlined, with `<script src>` fallback; the map snapshot is an `L.imageOverlay` in a custom pane at z-index 150 — *below* the tile pane (200), so live tiles cover it online and it shows through offline. No online-detection logic; keep it that way.
- **Downloads** go through `triggerBlobDownload` (DuckDuckGo WebView blocks programmatic anchor clicks). Images go through `pickImage` + `fileToDataURL` (persistent input + value reset is a DuckDuckGo workaround; HEIC conversion lives there).
- OSRM demo server is rate-limited/flaky: with per-segment routing (P2) a failed segment falls back to a straight line (uncached) so the route still draws; the blocking `routeError` message is now only a safety net. The HTML export still falls back to straight lines when `state.routeCoords` is empty.

## Conventions

- UI copy and code comments are in **German**; keep new strings/comments German.
- No CSS framework — `css/style.css` is hand-written; layout-critical full-height-map rules live inline in `index.html`'s `<head>`.
- Libraries pinned by exact version in CDN URLs — follow that pattern, don't add a package manager. When bumping Leaflet, also update `CDN` in `map-config.js` (export inlining) and the export-fallback version.
- The server version under `app/` reuses these `js/` modules (editor swaps in server save/upload via a hook); its own guidance is in `app/DESIGN.md`.

## Verification

Serve, open DevTools (console stays clean except the known OSRM warning). Core flows: create POI (dblclick) → dialog → save → popup "1. Name" with working Bearbeiten; 2nd POI → route + "Gesamt: X.X km"; ESC during creation removes the marker; image attach → preview in dialog, thumb in popup, lightbox on click; each export = exactly one download; GeoJSON re-import restores names/links/images and fits bounds; exported HTML renders standalone from `file://` and shows the embedded snapshot offline (DevTools → Network → Offline). Mobile gestures, real HEIC files, marker dragging, and DuckDuckGo downloads need a real device.
