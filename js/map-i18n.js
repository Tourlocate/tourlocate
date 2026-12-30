// Übersetzungen (Deutsch/Englisch) und Sprachumschaltung

import { getSetting, setSetting } from './map-settings.js';

const STRINGS = {
  de: {
    // Toolbar
    hint: 'Doppelklick / Rechtsklick (mobil: Tippen / lange drücken) = neue Station',
    undoAction: 'Rückgängig',
    undo: 'Letzte löschen',
    clear: 'Alles löschen',
    importGeo: 'GeoJSON importieren…',
    importGpx: 'GPX importieren…',
    importPhotos: 'Fotos importieren…',
    takePhoto: 'Foto vom Standort aufnehmen',
    dropHint: 'Fotos hier ablegen — Stationen entstehen automatisch aus den GPS-Daten',
    photoLoading: 'Verarbeite Fotos… ({done}/{total})',
    photoResult: '{imported} Foto(s) importiert, {skipped} übersprungen (ohne GPS-Daten oder Fehler).',
    photoNone: 'Keine Bilddateien gefunden.',
    locating: 'Standort wird ermittelt…',
    photoAskGeo: 'Im Foto wurden keine Geodaten gefunden. Soll Tourlocate deinen Gerätestandort feststellen und das Foto dort platzieren?\n\nBeim ersten Mal fragt der Browser nach der Standortfreigabe.',
    photoAdded: 'Station am Standort angelegt.',
    albumSaved: 'Foto ins Album „{album}" gespeichert.',
    albumDontShow: 'Nicht mehr anzeigen',
    albumSaveError: 'Foto konnte nicht ins Album gespeichert werden.',
    dcimExifTitle: 'Hinweis zum Speichern im Geräte-Album',
    dcimExifBody: 'Das Foto wird mit EXIF-Geodaten im Geräte-Album gespeichert. Ein Abgleich mit den Kamera-Einstellungen deines Geräts findet nicht statt. Möchtest du keine EXIF-Daten speichern, nimm das Foto mit der normalen Kamera-App auf und importiere es anschließend von Hand in Tourlocate.',
    dcimExifOk: 'Verstanden',
    photoNoGeo: 'Kein Standort ermittelt — die Station liegt vorerst in der Kartenmitte. Bitte an die richtige Stelle ziehen.',
    exportHtml: 'Ein-Datei-HTML',
    exportZip: 'HTML+Bilder (ZIP)',
    exportIms: 'IMS-Paket (Moodle)',
    sortPlaceholder: 'Sortieren…',
    sortNameAsc: 'Bezeichnung ↑',
    sortNameDesc: 'Bezeichnung ↓',
    sortDateAsc: 'Datum ↑',
    sortDateDesc: 'Datum ↓',
    // Einstellungs-Zeile
    connection: 'Verbindung:',
    layerHiking: 'Wanderwege',
    layerCycling: 'Radwege',
    connRoute: 'Route',
    connStraight: 'Luftlinie',
    connTrack: 'GPX-Spur (importiert)',
    connNone: 'keine',
    connectionHelp: 'Route = echte Straßenroute · Luftlinie = gerade Verbindung · GPX-Spur = folgt einer importierten Aufzeichnung (nur nach GPX-Import mit Track verfügbar) · keine = keine Linie',
    trackStart: 'Start',
    trackEnd: 'Ende',
    lockedSegment: 'Feste Teilstrecke (aufgezeichnet)',
    reroute: 'Neu routen',
    profile: 'Profil:',
    profCar: 'Auto',
    profBike: 'Rad',
    profFoot: 'zu Fuß',
    imgQuality: 'Bildqualität:',
    imgSmall: 'klein',
    imgMedium: 'mittel',
    imgLarge: 'groß',
    imgOriginal: 'original',
    imgDownloadLabel: 'Download-Button für Einzelbilder',
    imgDownloadBtn: 'Bild herunterladen',
    language: 'Sprache:',
    fullscreen: 'Vollbild',
    help: 'Hilfe',
    credits: 'Credits',
    // App-Kopfleiste (nur auf der Karte im Multi-User-Kontext, ?app=1)
    appBack: '‹ Übersicht',
    appBackTitle: 'Zurück zur Übersicht',
    appCreatePh: 'Präsentation aus dieser Ansicht erstellen',
    appCreate: 'Erstellen',
    appUpsellHint: 'Tipp: Oben „Erstellen" wandelt die Ansicht in eine Präsentation um — dort gibt es zusätzlich Orte-Suche, Straßenfotos u. a.',
    demoBannerText: 'Demoversion — ohne Konto, Touren werden nicht gespeichert.',
    demoBannerCompare: 'Versionsvergleich',
    demoBannerHome: 'Startseite',
    demoBannerLogin: 'Zur Vollversion anmelden',
    demoBannerLink: 'Vollversion-Download & Quellcode',
    appNeedPoi: 'Bitte zuerst mindestens eine Station auf der Karte setzen.',
    appHandoffFull: 'Die Stationen konnten nicht übergeben werden (zu viele/zu große Bilder). Bitte in den Einstellungen eine geringere Bildqualität wählen und es erneut versuchen.',
    // Seitenleiste
    secStations: 'Stationen',
    secImport: 'Import',
    secExport: 'Export',
    secSettings: 'Einstellungen',
    secWebdav: 'WebDAV-Bilder (z. B. Nextcloud)',
    // WebDAV
    webdavUrlLabel: 'Ordner-URL:',
    webdavUserLabel: 'Benutzer:',
    webdavPassLabel: 'App-Passwort:',
    webdavImport: 'Bilder importieren',
    webdavLoading: 'Lade Bilder… ({done}/{total})',
    webdavResult: '{imported} Bild(er) importiert, {skipped} übersprungen (ohne GPS-Daten oder Fehler).',
    webdavNoUrl: 'Bitte zuerst eine WebDAV-Ordner-URL eintragen.',
    webdavAuthError: 'Anmeldung fehlgeschlagen — Benutzername und App-Passwort prüfen.',
    webdavProxyError: 'Der Server-Baustein (webdav-proxy.php) konnte die Cloud nicht erreichen. Häufige Ursachen: falsche Ordner-URL, Zertifikatsproblem der Cloud oder eine Firewall, die ausgehende Verbindungen des Servers blockiert. Meldung des Servers:',
    webdavNoPhp: 'webdav-proxy.php wurde nicht als PHP ausgeführt. Prüfe, ob die Datei mit hochgeladen wurde und dein Hosting PHP (inkl. cURL) unterstützt — statische Hosts wie GitHub Pages können sie nicht ausführen. Details:',
    webdavError: 'WebDAV-Fehler: {msg}',
    // Karte / Routing
    total: 'Gesamt: {km} km',
    routeError: 'Route derzeit nicht verfügbar',
    routeDegraded: 'Kontingent/Fehler: Teilstrecken als Luftlinie',
    searchPlaceholder: 'Ort suchen…',
    locate: 'Mein Standort',
    locateError: 'Standort konnte nicht ermittelt werden. Ist die Ortungsfreigabe im Browser erteilt?',
    locateTimeout: 'Standort konnte nicht ermittelt werden – kein GPS-Empfang?',
    // POI / Dialog
    station: 'Station',
    newStation: 'Neue Station',
    edit: 'Bearbeiten',
    nameLabel: 'Bezeichnung:',
    linkLabel: 'Link (optional):',
    linkTextLabel: 'Link-Beschriftung (optional):',
    wikiNearby: 'Wikipedia-Artikel in der Nähe',
    wikiSearching: 'Suche Artikel…',
    wikiNone: 'Keine Artikel in der Nähe gefunden.',
    wikiError: 'Wikipedia-Suche fehlgeschlagen.',
    wikiRemove: 'Wikipedia-Verknüpfung entfernen',
    wikiReplaceImage: 'Vorhandenes Bild durch das Bild aus Wikimedia Commons ersetzen?',
    commonsNearby: 'Bild aus der Nähe (Commons)',
    commonsSearching: 'Suche Bilder…',
    commonsNone: 'Keine Bilder in der Nähe gefunden.',
    commonsError: 'Bildsuche fehlgeschlagen.',
    commonsReplaceImage: 'Vorhandenes Bild durch das Commons-Bild ersetzen?',
    streetOverlay: 'Straßenfotos (Panoramax)',
    streetOverlayHint: 'Für Straßenfotos weiter hineinzoomen',
    streetOpenOn: 'Auf Panoramax ansehen',
    ovpDiscover: 'Orte in der Nähe entdecken',
    ovpSearch: 'Suchen',
    ovpSearching: 'Suche …',
    ovpCancel: 'Abbrechen',
    ovpCancelled: 'Suche abgebrochen',
    ovpNone: 'Keine Treffer',
    ovpError: 'Overpass nicht erreichbar',
    ovpBadTag: 'Ungültiges Tag (z. B. amenity=cafe)',
    ovpFreeTag: 'Eigenes Tag, z. B. amenity=cafe',
    ovpFreeHelp: 'ⓘ Tag-Beispiele',
    ovpFreeHelpIntro: 'OSM-Objekte haben Tags „Schlüssel=Wert". Tippe eins oder klick ein Beispiel:',
    ovpFreeHelpMore: 'Alle Tags durchsuchen (taginfo)',
    ovpAdd: 'Hinzufügen',
    ovpCategory: 'Kategorie im Kartenausschnitt',
    ovpFreeSearch: 'im Ausschnitt suchen (Name/Marke)',
    ovpCount: '{n} Treffer',
    ovpCountCapped: '{n} Treffer auf der Karte · nächste {shown} einzeln zum Hinzufügen',
    ovpCountMore: '{n}+ Treffer (Limit – näher heranzoomen) · nächste {shown} zum Hinzufügen',
    osmInteractive: 'OSM interaktiv',
    osmiAddToTour: 'Zur Tour hinzufügen',
    detailMore: 'Mehr Infos',
    osmiLoading: 'Lade Details…',
    osmiNoInfo: 'Keine weiteren Infos',
    osmiObject: 'OSM-Objekt',
    panoNearby: 'Straßenfoto (Panoramax)',
    panoSearching: 'Suche Straßenfotos …',
    panoNone: 'Keine Straßenfotos in der Nähe',
    panoError: 'Panoramax nicht erreichbar',
    panoReplaceImage: 'Vorhandenes Bild durch das Straßenfoto ersetzen?',
    mapillaryOverlay: 'Straßenfotos (Mapillary)',
    mapillaryOpenOn: 'Auf Mapillary ansehen',
    chooseImage: 'Bild wählen…',
    newImage: 'Neues Bild',
    deleteImage: 'Bild löschen',
    save: 'Speichern',
    cancel: 'Abbrechen',
    deleteStation: 'Station löschen',
    confirmClear: 'Alle Stationen löschen?',
    link: 'Link',
    // Lightbox / Bilder
    loadingImage: 'Lade Bild…',
    imageLoadError: 'Bild konnte nicht geladen werden.',
    imageError: 'Bild konnte nicht geladen werden: {msg}',
    // Import / Export
    invalidGeojson: 'Die Datei scheint keine gültige GeoJSON-Datei zu sein. Nicht gültige Dateien werden beim Import verworfen.',
    invalidGpx: 'Die Datei scheint keine gültige GPX-Datei zu sein. Nicht gültige Dateien werden beim Import verworfen.',
    geojsonError: 'GeoJSON-Fehler: {msg}',
    gpxError: 'GPX-Fehler: {msg}',
    needTogeojson: 'GPX-Import benötigt die togeojson-Bibliothek (Script in index.html einbinden).',
    creatingExport: 'Erstelle Export…',
    downloadReady: 'Download bereit:',
    savedToDownloads: 'In „Download" gespeichert:',
    shareFile: 'Teilen',
    tapToDownload: 'Tippen zum Herunterladen',
    // Exportierte HTML-Datei
    exportTitle: 'Tourlocate Export',
    exportMapError: 'Fehler beim Kartenaufbau: ',
    exportLeafletError: 'Leaflet konnte nicht geladen werden (offline?).',
    // Hilfe
    helpTitle: 'Hilfe',
    helpHtml: `
      <h3>Bedienung</h3>
      <p><strong>Neue Station:</strong> Doppelklick oder Rechtsklick auf die Karte (mobil: Tippen auf eine freie Stelle oder lange drücken). Stationen lassen sich per Ziehen verschieben; „Bearbeiten" im Popup öffnet Name, Link und Bild.</p>
      <h3>Export &amp; Import</h3>
      <p><strong>GeoJSON</strong> sichert die komplette Tour inkl. Bildern und lässt sich hier wieder importieren. <strong>GPX</strong> enthält Stationen und Strecke und funktioniert auch in anderen Apps (z.&nbsp;B. Komoot). <strong>Ein-Datei-HTML</strong> ist eine eigenständige Karte, die auch ohne Internet funktioniert. <strong>HTML+Bilder (ZIP)</strong> legt die Bilder als eigene Dateien in einen Ordner — besser für große Touren.</p>
      <h3>iPhone &amp; iPad</h3>
      <p>Exportierte Dateien landen in der Dateien-App. GeoJSON/GPX können von dort über „Teilen" wieder importiert werden. Die exportierte <strong>HTML-Datei</strong> lässt sich nicht direkt an Safari übergeben — die Vorschau der Dateien-App zeigt die Karte nur eingeschränkt. Empfehlung: eine App mit eingebautem Browser verwenden (z.&nbsp;B. „Documents" von Readdle) oder die Datei in eine Cloud laden und den Link in Safari öffnen.</p>
      <h3>WebDAV / Nextcloud</h3>
      <p>Unter „WebDAV-Bilder" kannst du einen Cloud-Ordner angeben; „Bilder importieren" liest alle Fotos daraus, legt Stationen an den <strong>GPS-Positionen aus den Bild-EXIF-Daten</strong> an und nummeriert sie nach Aufnahmedatum. Fotos ohne GPS-Daten werden übersprungen. Bei Nextcloud: Ordner-URL aus den Dateien-Einstellungen kopieren (endet auf <code>/remote.php/dav/files/BENUTZER/Ordner/</code>) und ein <strong>App-Passwort</strong> anlegen (Einstellungen → Sicherheit) statt des echten Passworts. <strong>Technische Voraussetzung:</strong> Die Datei <code>webdav-proxy.php</code> muss zusammen mit den übrigen Dateien auf einem PHP-fähigen Webhosting liegen — sie reicht die Anfrage serverseitig an die Cloud weiter, damit der Browser sie nicht direkt (und durch CORS blockiert) ansprechen muss.</p>
      <h3>Kartenlayer &amp; Bild-Metadaten</h3>
      <p>Alle Kartenebenen sind frei lizenziert (OSM, OpenTopoMap: CC-BY-SA; Satellit: Sentinel-2 cloudless von EOX, <strong>CC BY-NC-SA</strong> — nur für nicht-kommerzielle Nutzung). Beim ZIP-Export erhalten die Bilddateien <strong>EXIF-Daten</strong> mit Stationsname, Datum und GPS-Position.</p>
      <h3>DuckDuckGo (Android)</h3>
      <p>Beim Export erscheint unten ein Hinweis „Tippen zum Herunterladen" — das ist normal, der Browser blockiert automatische Downloads.</p>
    `,
    creditsTitle: 'Credits',
    creditsHtml: `
      <p>Tourlocate steht auf den Schultern vieler freier Projekte:</p>
      <ul>
        <li><strong>Kartendaten:</strong> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>-Mitwirkende (ODbL).</li>
        <li><strong>Karten &amp; Darstellung:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Dienste:</strong> Routing über <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a>-OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> und <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; Suche über <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> und <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; „Orte in der Nähe" über die <a href="https://overpass-api.de/" target="_blank" rel="noopener">Overpass-API</a>.</li>
        <li><strong>Inhalte:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliotheken:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; Kategorien nach dem <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Besonderer Dank an <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): etliche OSM-nahe Funktionen — Suche mit Tippvervollständigung, das „Mehr Infos"-Panel, das Overpass-Failover und die klickbare Vektorkarte — sind daran angelehnt.</li>
      </ul>
    `
  },

  en: {
    hint: 'Double-click / right-click (mobile: tap / long-press) = new station',
    undoAction: 'Undo',
    undo: 'Remove last',
    clear: 'Clear all',
    importGeo: 'Import GeoJSON…',
    importGpx: 'Import GPX…',
    importPhotos: 'Import photos…',
    takePhoto: 'Take photo at location',
    dropHint: 'Drop photos here — stations are created automatically from GPS data',
    photoLoading: 'Processing photos… ({done}/{total})',
    photoResult: '{imported} photo(s) imported, {skipped} skipped (no GPS data or error).',
    photoNone: 'No image files found.',
    locating: 'Getting location…',
    photoAskGeo: 'No location data found in the photo. Should Tourlocate determine your device location and place the photo there?\n\nThe first time, the browser will ask for location permission.',
    photoAdded: 'Station added at your location.',
    albumSaved: 'Photo saved to album “{album}”.',
    albumDontShow: 'Don’t show again',
    albumSaveError: 'Could not save the photo to the album.',
    dcimExifTitle: 'About saving to the device album',
    dcimExifBody: 'The photo is saved to the device album with its EXIF geodata. There is no check against your device’s camera settings. If you don’t want to save EXIF data, take the photo with the normal camera app and import the photos into Tourlocate manually afterwards.',
    dcimExifOk: 'Got it',
    photoNoGeo: 'No location found — the station is at the map centre for now. Please drag it to the right spot.',
    exportHtml: 'Single-file HTML',
    exportZip: 'HTML+images (ZIP)',
    exportIms: 'IMS package (Moodle)',
    sortPlaceholder: 'Sort…',
    sortNameAsc: 'Name ↑',
    sortNameDesc: 'Name ↓',
    sortDateAsc: 'Date ↑',
    sortDateDesc: 'Date ↓',
    connection: 'Line:',
    layerHiking: 'Hiking routes',
    layerCycling: 'Cycling routes',
    connRoute: 'Route',
    connStraight: 'Straight line',
    connTrack: 'GPX track (imported)',
    connNone: 'none',
    connectionHelp: 'Route = real road route · Straight line = direct connection · GPX track = follows an imported recording (available only after importing a GPX with a track) · none = no line',
    trackStart: 'Start',
    trackEnd: 'End',
    lockedSegment: 'Fixed section (recorded)',
    reroute: 'Re-route',
    profile: 'Profile:',
    profCar: 'Car',
    profBike: 'Bike',
    profFoot: 'Walking',
    imgQuality: 'Image quality:',
    imgSmall: 'small',
    imgMedium: 'medium',
    imgLarge: 'large',
    imgOriginal: 'original',
    imgDownloadLabel: 'Download button for individual images',
    imgDownloadBtn: 'Download image',
    language: 'Language:',
    fullscreen: 'Fullscreen',
    help: 'Help',
    credits: 'Credits',
    // App top bar (map opened from the multi-user app, ?app=1)
    appBack: '‹ Overview',
    appBackTitle: 'Back to the overview',
    appCreatePh: 'Create a presentation from this view',
    appCreate: 'Create',
    appUpsellHint: 'Tip: “Create” at the top turns this view into a presentation — which also offers place search, street photos and more.',
    demoBannerText: 'Free demo — no account, tours are not saved.',
    demoBannerCompare: 'Version comparison',
    demoBannerHome: 'Home',
    demoBannerLogin: 'Log in to the full version',
    demoBannerLink: 'Full version download & source code',
    appNeedPoi: 'Please place at least one station on the map first.',
    appHandoffFull: 'The stations could not be handed over (too many/too large images). Please choose a lower image quality in the settings and try again.',
    secStations: 'Stations',
    secImport: 'Import',
    secExport: 'Export',
    secSettings: 'Settings',
    secWebdav: 'WebDAV images (e.g. Nextcloud)',
    webdavUrlLabel: 'Folder URL:',
    webdavUserLabel: 'User:',
    webdavPassLabel: 'App password:',
    webdavImport: 'Import images',
    webdavLoading: 'Loading images… ({done}/{total})',
    webdavResult: '{imported} image(s) imported, {skipped} skipped (no GPS data or error).',
    webdavNoUrl: 'Please enter a WebDAV folder URL first.',
    webdavAuthError: 'Authentication failed — check username and app password.',
    webdavProxyError: 'The server component (webdav-proxy.php) could not reach the cloud. Common causes: wrong folder URL, a certificate problem on the cloud, or a firewall blocking the server\'s outgoing connections. Server message:',
    webdavNoPhp: 'webdav-proxy.php was not executed as PHP. Check that the file was uploaded and your hosting supports PHP (incl. cURL) — static hosts like GitHub Pages cannot run it. Details:',
    webdavError: 'WebDAV error: {msg}',
    total: 'Total: {km} km',
    routeError: 'Route currently unavailable',
    routeDegraded: 'Quota/error: some legs shown as straight lines',
    searchPlaceholder: 'Search place…',
    locate: 'My location',
    locateError: 'Could not determine your location. Is location permission granted in the browser?',
    locateTimeout: 'Could not determine your location – no GPS reception?',
    station: 'Station',
    newStation: 'New station',
    edit: 'Edit',
    nameLabel: 'Name:',
    linkLabel: 'Link (optional):',
    linkTextLabel: 'Link label (optional):',
    wikiNearby: 'Nearby Wikipedia articles',
    wikiSearching: 'Searching articles…',
    wikiNone: 'No nearby articles found.',
    wikiError: 'Wikipedia search failed.',
    wikiRemove: 'Remove Wikipedia link',
    wikiReplaceImage: 'Replace the existing image with the one from Wikimedia Commons?',
    commonsNearby: 'Nearby image (Commons)',
    commonsSearching: 'Searching images…',
    commonsNone: 'No nearby images found.',
    commonsError: 'Image search failed.',
    commonsReplaceImage: 'Replace the existing image with the Commons image?',
    streetOverlay: 'Street photos (Panoramax)',
    streetOverlayHint: 'Zoom in further for street photos',
    streetOpenOn: 'View on Panoramax',
    ovpDiscover: 'Discover nearby places',
    ovpSearch: 'Search',
    ovpSearching: 'Searching …',
    ovpCancel: 'Cancel',
    ovpCancelled: 'Search cancelled',
    ovpNone: 'No results',
    ovpError: 'Overpass unavailable',
    ovpBadTag: 'Invalid tag (e.g. amenity=cafe)',
    ovpFreeTag: 'Custom tag, e.g. amenity=cafe',
    ovpFreeHelp: 'ⓘ Tag examples',
    ovpFreeHelpIntro: 'OSM objects use tags “key=value”. Type one or click an example:',
    ovpFreeHelpMore: 'Browse all tags (taginfo)',
    ovpAdd: 'Add',
    ovpCategory: 'category in current view',
    ovpFreeSearch: 'search in view (name/brand)',
    ovpCount: '{n} results',
    ovpCountCapped: '{n} results on the map · nearest {shown} to add individually',
    ovpCountMore: '{n}+ results (limit – zoom in for more) · nearest {shown} to add',
    osmInteractive: 'OSM interactive',
    osmiAddToTour: 'Add to tour',
    detailMore: 'More info',
    osmiLoading: 'Loading details…',
    osmiNoInfo: 'No further info',
    osmiObject: 'OSM object',
    panoNearby: 'Street photo (Panoramax)',
    panoSearching: 'Searching street photos …',
    panoNone: 'No street photos nearby',
    panoError: 'Panoramax unavailable',
    panoReplaceImage: 'Replace the existing image with the street photo?',
    mapillaryOverlay: 'Street photos (Mapillary)',
    mapillaryOpenOn: 'View on Mapillary',
    chooseImage: 'Choose image…',
    newImage: 'New image',
    deleteImage: 'Delete image',
    save: 'Save',
    cancel: 'Cancel',
    deleteStation: 'Delete station',
    confirmClear: 'Delete all stations?',
    link: 'Link',
    loadingImage: 'Loading image…',
    imageLoadError: 'Image could not be loaded.',
    imageError: 'Image could not be loaded: {msg}',
    invalidGeojson: 'This does not look like a valid GeoJSON file. Invalid files are discarded on import.',
    invalidGpx: 'This does not look like a valid GPX file. Invalid files are discarded on import.',
    geojsonError: 'GeoJSON error: {msg}',
    gpxError: 'GPX error: {msg}',
    needTogeojson: 'GPX import requires the togeojson library (include the script in index.html).',
    creatingExport: 'Creating export…',
    downloadReady: 'Download ready:',
    savedToDownloads: 'Saved to “Download”:',
    shareFile: 'Share',
    tapToDownload: 'Tap to download',
    exportTitle: 'Tourlocate Export',
    exportMapError: 'Error building the map: ',
    exportLeafletError: 'Leaflet could not be loaded (offline?).',
    helpTitle: 'Help',
    helpHtml: `
      <h3>Basics</h3>
      <p><strong>New station:</strong> double-click or right-click the map (mobile: tap an empty spot or long-press). Drag stations to move them; "Edit" in the popup opens name, link and image.</p>
      <h3>Export &amp; import</h3>
      <p><strong>GeoJSON</strong> saves the complete tour including images and can be re-imported here. <strong>GPX</strong> contains stations and track and also works in other apps (e.g. Komoot). <strong>Single-file HTML</strong> is a self-contained map that also works offline. <strong>HTML+images (ZIP)</strong> stores images as separate files in a folder — better for large tours.</p>
      <h3>iPhone &amp; iPad</h3>
      <p>Exported files end up in the Files app. GeoJSON/GPX can be re-imported from there via "Share". The exported <strong>HTML file</strong> cannot be handed to Safari directly — the Files app preview shows the map only partially. Recommendation: use an app with a built-in browser (e.g. "Documents" by Readdle) or upload the file to a cloud and open the link in Safari.</p>
      <h3>WebDAV / Nextcloud</h3>
      <p>Under "WebDAV images" you can point to a cloud folder; "Import images" reads all photos, creates stations at the <strong>GPS positions from the photos' EXIF data</strong> and numbers them by capture date. Photos without GPS data are skipped. For Nextcloud: copy the folder URL from the Files settings (ends in <code>/remote.php/dav/files/USER/folder/</code>) and create an <strong>app password</strong> (Settings → Security) instead of your real password. <strong>Technical requirement:</strong> the file <code>webdav-proxy.php</code> must be uploaded together with the other files on PHP-capable web hosting — it forwards the request server-side to the cloud so the browser doesn't have to contact it directly (which CORS would block).</p>
      <h3>Map layers &amp; image metadata</h3>
      <p>All map layers are freely licensed (OSM, OpenTopoMap: CC-BY-SA; satellite: Sentinel-2 cloudless by EOX, <strong>CC BY-NC-SA</strong> — non-commercial use only). On ZIP export, the image files receive <strong>EXIF data</strong> with station name, date and GPS position.</p>
      <h3>DuckDuckGo (Android)</h3>
      <p>On export, a "Tap to download" note appears at the bottom — this is normal, the browser blocks automatic downloads.</p>
    `,
    creditsTitle: 'Credits',
    creditsHtml: `
      <p>Tourlocate stands on the shoulders of many free projects:</p>
      <ul>
        <li><strong>Map data:</strong> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors (ODbL).</li>
        <li><strong>Maps &amp; rendering:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Services:</strong> routing via <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> and <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; search via <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> and <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; "nearby places" via the <a href="https://overpass-api.de/" target="_blank" rel="noopener">Overpass API</a>.</li>
        <li><strong>Content:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Libraries:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; categories based on the <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Special thanks to <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): several OSM-related features — type-ahead search, the "More info" panel, the Overpass failover and the clickable vector map — are modelled on it.</li>
      </ul>
    `
  },

  // Französisch. helpHtml bewusst ausgelassen → fällt auf Deutsch zurück
  // (lange Hilfe-Prosa = eigener Schritt). Terminologie: Station→Point,
  // Route→Itinéraire; franz. Typografie (’, geschütztes Leerzeichen vor :?!).
  fr: {
    hint: 'Double-clic / clic droit (mobile : appui / appui long) = nouveau point',
    undoAction: 'Annuler',
    undo: 'Supprimer le dernier',
    clear: 'Tout supprimer',
    importGeo: 'Importer du GeoJSON…',
    importGpx: 'Importer du GPX…',
    importPhotos: 'Importer des photos…',
    takePhoto: 'Prendre une photo sur place',
    dropHint: 'Déposez les photos ici — les points sont créés automatiquement à partir des données GPS',
    photoLoading: 'Traitement des photos… ({done}/{total})',
    photoResult: '{imported} photo(s) importée(s), {skipped} ignorée(s) (sans données GPS ou erreur).',
    photoNone: 'Aucun fichier image trouvé.',
    locating: 'Localisation en cours…',
    photoAskGeo: 'Aucune donnée de localisation trouvée dans la photo. Tourlocate doit-il déterminer la position de votre appareil et y placer la photo ?\n\nLa première fois, le navigateur demande l’autorisation de localisation.',
    photoAdded: 'Point créé à votre position.',
    albumSaved: 'Photo enregistrée dans l’album « {album} ».',
    albumDontShow: 'Ne plus afficher',
    albumSaveError: 'Impossible d’enregistrer la photo dans l’album.',
    dcimExifTitle: 'À propos de l’enregistrement dans l’album de l’appareil',
    dcimExifBody: 'La photo est enregistrée dans l’album de l’appareil avec ses données GPS EXIF. Aucune synchronisation avec les réglages de l’appareil photo n’a lieu. Si vous ne souhaitez pas enregistrer de données EXIF, prenez la photo avec l’application appareil photo habituelle puis importez-la manuellement dans Tourlocate.',
    dcimExifOk: 'Compris',
    photoNoGeo: 'Position non déterminée — le point se trouve pour l’instant au centre de la carte. Veuillez le déplacer au bon endroit.',
    exportHtml: 'HTML (fichier unique)',
    exportZip: 'HTML + images (ZIP)',
    exportIms: 'Paquet IMS (Moodle)',
    sortPlaceholder: 'Trier…',
    sortNameAsc: 'Nom ↑',
    sortNameDesc: 'Nom ↓',
    sortDateAsc: 'Date ↑',
    sortDateDesc: 'Date ↓',
    connection: 'Tracé :',
    layerHiking: 'Sentiers de randonnée',
    layerCycling: 'Itinéraires cyclables',
    connRoute: 'Itinéraire',
    connStraight: 'Ligne droite',
    connTrack: 'Trace GPX (importée)',
    connNone: 'aucune',
    connectionHelp: 'Itinéraire = route routière réelle · Ligne droite = liaison directe · Trace GPX = suit un enregistrement importé (disponible uniquement après l’import d’un GPX avec trace) · aucune = pas de ligne',
    trackStart: 'Départ',
    trackEnd: 'Arrivée',
    lockedSegment: 'Tronçon fixe (enregistré)',
    reroute: 'Recalculer l’itinéraire',
    profile: 'Profil :',
    profCar: 'Voiture',
    profBike: 'Vélo',
    profFoot: 'À pied',
    imgQuality: 'Qualité d’image :',
    imgSmall: 'petite',
    imgMedium: 'moyenne',
    imgLarge: 'grande',
    imgOriginal: 'originale',
    imgDownloadLabel: 'Bouton de téléchargement pour les images individuelles',
    imgDownloadBtn: 'Télécharger l’image',
    language: 'Langue :',
    fullscreen: 'Plein écran',
    help: 'Aide',
    credits: 'Remerciements',
    appBack: '‹ Vue d’ensemble',
    appBackTitle: 'Retour à la vue d’ensemble',
    appCreatePh: 'Créer une présentation à partir de cette vue',
    appCreate: 'Créer',
    appUpsellHint: 'Astuce : « Créer » en haut convertit cette vue en présentation — avec en plus la recherche de lieux, les photos de rue, etc.',
    demoBannerText: 'Version de démonstration — sans compte, les tours ne sont pas enregistrés.',
    demoBannerCompare: 'Comparatif des versions',
    demoBannerHome: 'Accueil',
    demoBannerLogin: 'Se connecter à la version complète',
    demoBannerLink: 'Téléchargement de la version complète et code source',
    appNeedPoi: 'Veuillez d’abord placer au moins un point sur la carte.',
    appHandoffFull: 'Impossible de transférer les points (images trop nombreuses ou trop grandes). Veuillez choisir une qualité d’image inférieure dans les réglages et réessayer.',
    secStations: 'Points',
    secImport: 'Import',
    secExport: 'Export',
    secSettings: 'Réglages',
    secWebdav: 'Images WebDAV (p. ex. Nextcloud)',
    webdavUrlLabel: 'URL du dossier :',
    webdavUserLabel: 'Utilisateur :',
    webdavPassLabel: 'Mot de passe d’application :',
    webdavImport: 'Importer les images',
    webdavLoading: 'Chargement des images… ({done}/{total})',
    webdavResult: '{imported} image(s) importée(s), {skipped} ignorée(s) (sans données GPS ou erreur).',
    webdavNoUrl: 'Veuillez d’abord saisir une URL de dossier WebDAV.',
    webdavAuthError: 'Échec de la connexion — vérifiez le nom d’utilisateur et le mot de passe d’application.',
    webdavProxyError: 'Le composant serveur (webdav-proxy.php) n’a pas pu joindre le cloud. Causes fréquentes : URL de dossier incorrecte, problème de certificat du cloud ou pare-feu bloquant les connexions sortantes du serveur. Message du serveur :',
    webdavNoPhp: 'webdav-proxy.php n’a pas été exécuté en tant que PHP. Vérifiez que le fichier a bien été téléversé et que votre hébergement prend en charge PHP (avec cURL) — les hébergeurs statiques comme GitHub Pages ne peuvent pas l’exécuter. Détails :',
    webdavError: 'Erreur WebDAV : {msg}',
    total: 'Total : {km} km',
    routeError: 'Itinéraire actuellement indisponible',
    routeDegraded: 'Quota/erreur : certains tronçons en ligne droite',
    searchPlaceholder: 'Rechercher un lieu…',
    locate: 'Ma position',
    locateError: 'Impossible de déterminer la position. L’autorisation de localisation est-elle accordée dans le navigateur ?',
    locateTimeout: 'Impossible de déterminer la position – pas de réception GPS ?',
    station: 'Point',
    newStation: 'Nouveau point',
    edit: 'Modifier',
    nameLabel: 'Nom :',
    linkLabel: 'Lien (facultatif) :',
    linkTextLabel: 'Libellé du lien (facultatif) :',
    wikiNearby: 'Articles Wikipédia à proximité',
    wikiSearching: 'Recherche d’articles…',
    wikiNone: 'Aucun article à proximité.',
    wikiError: 'Échec de la recherche Wikipédia.',
    wikiRemove: 'Retirer le lien Wikipédia',
    wikiReplaceImage: 'Remplacer l’image existante par celle de Wikimedia Commons ?',
    commonsNearby: 'Image à proximité (Commons)',
    commonsSearching: 'Recherche d’images…',
    commonsNone: 'Aucune image à proximité.',
    commonsError: 'Échec de la recherche d’images.',
    commonsReplaceImage: 'Remplacer l’image existante par l’image Commons ?',
    streetOverlay: 'Photos de rue (Panoramax)',
    streetOverlayHint: 'Zoomer davantage pour les photos de rue',
    streetOpenOn: 'Voir sur Panoramax',
    ovpDiscover: 'Découvrir les lieux à proximité',
    ovpSearch: 'Rechercher',
    ovpSearching: 'Recherche …',
    ovpCancel: 'Annuler',
    ovpCancelled: 'Recherche annulée',
    ovpNone: 'Aucun résultat',
    ovpError: 'Overpass indisponible',
    ovpBadTag: 'Tag invalide (p. ex. amenity=cafe)',
    ovpFreeTag: 'Tag personnalisé, p. ex. amenity=cafe',
    ovpFreeHelp: 'ⓘ Exemples de tags',
    ovpFreeHelpIntro: 'Les objets OSM ont des tags « clé=valeur ». Tapez-en un ou cliquez un exemple :',
    ovpFreeHelpMore: 'Parcourir tous les tags (taginfo)',
    ovpAdd: 'Ajouter',
    ovpCategory: 'catégorie dans la vue',
    ovpFreeSearch: 'chercher dans la vue (nom/marque)',
    ovpCount: '{n} résultats',
    ovpCountCapped: '{n} résultats sur la carte · {shown} plus proches à ajouter',
    ovpCountMore: '{n}+ résultats (limite – zoomez pour plus) · {shown} plus proches à ajouter',
    osmInteractive: 'OSM interactif',
    osmiAddToTour: 'Ajouter au parcours',
    detailMore: 'Plus d’infos',
    osmiLoading: 'Chargement des détails…',
    osmiNoInfo: 'Pas d’autres infos',
    osmiObject: 'Objet OSM',
    panoNearby: 'Photo de rue (Panoramax)',
    panoSearching: 'Recherche de photos de rue …',
    panoNone: 'Aucune photo de rue à proximité',
    panoError: 'Panoramax indisponible',
    panoReplaceImage: 'Remplacer l’image existante par la photo de rue ?',
    mapillaryOverlay: 'Photos de rue (Mapillary)',
    mapillaryOpenOn: 'Voir sur Mapillary',
    chooseImage: 'Choisir une image…',
    newImage: 'Nouvelle image',
    deleteImage: 'Supprimer l’image',
    save: 'Enregistrer',
    cancel: 'Annuler',
    deleteStation: 'Supprimer le point',
    confirmClear: 'Supprimer tous les points ?',
    link: 'Lien',
    loadingImage: 'Chargement de l’image…',
    imageLoadError: 'Impossible de charger l’image.',
    imageError: 'Impossible de charger l’image : {msg}',
    invalidGeojson: 'Le fichier ne semble pas être un fichier GeoJSON valide. Les fichiers non valides sont ignorés à l’import.',
    invalidGpx: 'Le fichier ne semble pas être un fichier GPX valide. Les fichiers non valides sont ignorés à l’import.',
    geojsonError: 'Erreur GeoJSON : {msg}',
    gpxError: 'Erreur GPX : {msg}',
    needTogeojson: 'L’import GPX nécessite la bibliothèque togeojson (à inclure dans index.html).',
    creatingExport: 'Création de l’export…',
    downloadReady: 'Téléchargement prêt :',
    savedToDownloads: 'Enregistré dans « Download » :',
    shareFile: 'Partager',
    tapToDownload: 'Appuyer pour télécharger',
    exportTitle: 'Export Tourlocate',
    exportMapError: 'Erreur lors du chargement de la carte : ',
    exportLeafletError: 'Impossible de charger Leaflet (hors ligne ?).',
    helpTitle: 'Aide',
    helpHtml: `
      <h3>Utilisation</h3>
      <p><strong>Nouveau point :</strong> double-clic ou clic droit sur la carte (mobile : appui sur un endroit libre ou appui long). Les points se déplacent par glisser ; « Modifier » dans la popup ouvre le nom, le lien et l’image.</p>
      <h3>Export et import</h3>
      <p><strong>GeoJSON</strong> sauvegarde l’ensemble du parcours, images comprises, et peut être réimporté ici. <strong>GPX</strong> contient les points et le tracé et fonctionne aussi dans d’autres applications (p.&nbsp;ex. Komoot). <strong>HTML (fichier unique)</strong> est une carte autonome qui fonctionne même sans Internet. <strong>HTML + images (ZIP)</strong> place les images en fichiers séparés dans un dossier — préférable pour les grands parcours.</p>
      <h3>iPhone et iPad</h3>
      <p>Les fichiers exportés arrivent dans l’app Fichiers. GeoJSON/GPX peuvent y être réimportés via « Partager ». Le <strong>fichier HTML</strong> exporté ne peut pas être transmis directement à Safari — l’aperçu de l’app Fichiers n’affiche la carte que de façon limitée. Conseil : utiliser une application avec navigateur intégré (p.&nbsp;ex. « Documents » de Readdle) ou déposer le fichier dans un cloud et ouvrir le lien dans Safari.</p>
      <h3>WebDAV / Nextcloud</h3>
      <p>Sous « Images WebDAV », vous pouvez indiquer un dossier cloud ; « Importer les images » lit toutes les photos qui s’y trouvent, crée des points aux <strong>positions GPS issues des données EXIF des images</strong> et les numérote par date de prise de vue. Les photos sans données GPS sont ignorées. Pour Nextcloud : copiez l’URL du dossier depuis les réglages de Fichiers (elle se termine par <code>/remote.php/dav/files/UTILISATEUR/Dossier/</code>) et créez un <strong>mot de passe d’application</strong> (Paramètres → Sécurité) au lieu du vrai mot de passe. <strong>Prérequis technique :</strong> le fichier <code>webdav-proxy.php</code> doit se trouver avec les autres fichiers sur un hébergement compatible PHP — il relaie la requête côté serveur vers le cloud, afin que le navigateur n’ait pas à s’y adresser directement (ce que CORS bloquerait).</p>
      <h3>Couches de carte et métadonnées des images</h3>
      <p>Toutes les couches de carte sont sous licence libre (OSM, OpenTopoMap : CC-BY-SA ; satellite : Sentinel-2 cloudless d’EOX, <strong>CC BY-NC-SA</strong> — usage non commercial uniquement). Lors de l’export ZIP, les fichiers image reçoivent des <strong>données EXIF</strong> avec le nom du point, la date et la position GPS.</p>
      <h3>DuckDuckGo (Android)</h3>
      <p>Lors de l’export, une mention « Appuyer pour télécharger » apparaît en bas — c’est normal, le navigateur bloque les téléchargements automatiques.</p>
    `,
    creditsTitle: 'Remerciements',
    creditsHtml: `
      <p>Tourlocate repose sur de nombreux projets libres :</p>
      <ul>
        <li><strong>Données cartographiques :</strong> © les contributeurs d’<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> (ODbL).</li>
        <li><strong>Cartes &amp; rendu :</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Services :</strong> itinéraires via <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> et <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a> ; recherche via <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> et <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a> ; « lieux à proximité » via l’<a href="https://overpass-api.de/" target="_blank" rel="noopener">API Overpass</a>.</li>
        <li><strong>Contenus :</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipédia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliothèques :</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any ; catégories d’après l’<a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Un merci particulier à <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0) : plusieurs fonctions liées à OSM — la recherche avec autocomplétion, le panneau « Plus d’infos », le basculement Overpass et la carte vectorielle cliquable — s’en inspirent.</li>
      </ul>
    `
  },

  // Spanisch.
  es: {
    hint: 'Doble clic / clic derecho (móvil: tocar / mantener pulsado) = nuevo punto',
    undoAction: 'Deshacer',
    undo: 'Eliminar el último',
    clear: 'Eliminar todo',
    importGeo: 'Importar GeoJSON…',
    importGpx: 'Importar GPX…',
    importPhotos: 'Importar fotos…',
    takePhoto: 'Tomar una foto en el lugar',
    dropHint: 'Suelta las fotos aquí — los puntos se crean automáticamente a partir de los datos GPS',
    photoLoading: 'Procesando fotos… ({done}/{total})',
    photoResult: '{imported} foto(s) importada(s), {skipped} omitida(s) (sin datos GPS o con error).',
    photoNone: 'No se encontraron archivos de imagen.',
    locating: 'Determinando la ubicación…',
    photoAskGeo: 'No se encontraron datos de ubicación en la foto. ¿Debe Tourlocate determinar la ubicación de tu dispositivo y colocar ahí la foto?\n\nLa primera vez, el navegador pedirá permiso de ubicación.',
    photoAdded: 'Punto creado en tu ubicación.',
    albumSaved: 'Foto guardada en el álbum «{album}».',
    albumDontShow: 'No volver a mostrar',
    albumSaveError: 'No se pudo guardar la foto en el álbum.',
    dcimExifTitle: 'Aviso sobre guardar en el álbum del dispositivo',
    dcimExifBody: 'La foto se guarda en el álbum del dispositivo con datos GPS EXIF. No se realiza ninguna comparación con los ajustes de la cámara de tu dispositivo. Si no quieres guardar datos EXIF, toma la foto con la aplicación de cámara normal e impórtala luego manualmente en Tourlocate.',
    dcimExifOk: 'Entendido',
    photoNoGeo: 'No se pudo determinar la ubicación — el punto está por ahora en el centro del mapa. Arrástralo al lugar correcto.',
    exportHtml: 'HTML (archivo único)',
    exportZip: 'HTML + imágenes (ZIP)',
    exportIms: 'Paquete IMS (Moodle)',
    sortPlaceholder: 'Ordenar…',
    sortNameAsc: 'Nombre ↑',
    sortNameDesc: 'Nombre ↓',
    sortDateAsc: 'Fecha ↑',
    sortDateDesc: 'Fecha ↓',
    connection: 'Trazado:',
    layerHiking: 'Rutas de senderismo',
    layerCycling: 'Rutas ciclistas',
    connRoute: 'Ruta',
    connStraight: 'Línea recta',
    connTrack: 'Traza GPX (importada)',
    connNone: 'ninguno',
    connectionHelp: 'Ruta = ruta real por carretera · Línea recta = conexión directa · Traza GPX = sigue una grabación importada (disponible solo tras importar un GPX con traza) · ninguno = sin línea',
    trackStart: 'Inicio',
    trackEnd: 'Fin',
    lockedSegment: 'Tramo fijo (grabado)',
    reroute: 'Recalcular ruta',
    profile: 'Perfil:',
    profCar: 'Coche',
    profBike: 'Bici',
    profFoot: 'A pie',
    imgQuality: 'Calidad de imagen:',
    imgSmall: 'pequeña',
    imgMedium: 'media',
    imgLarge: 'grande',
    imgOriginal: 'original',
    imgDownloadLabel: 'Botón de descarga para imágenes individuales',
    imgDownloadBtn: 'Descargar la imagen',
    language: 'Idioma:',
    fullscreen: 'Pantalla completa',
    help: 'Ayuda',
    credits: 'Agradecimientos',
    appBack: '‹ Resumen',
    appBackTitle: 'Volver al resumen',
    appCreatePh: 'Crear una presentación a partir de esta vista',
    appCreate: 'Crear',
    appUpsellHint: 'Consejo: «Crear» arriba convierte esta vista en una presentación — que además ofrece búsqueda de lugares, fotos de calle, etc.',
    demoBannerText: 'Versión de demostración — sin cuenta, los tours no se guardan.',
    demoBannerCompare: 'Comparativa de versiones',
    demoBannerHome: 'Inicio',
    demoBannerLogin: 'Acceder a la versión completa',
    demoBannerLink: 'Descarga de la versión completa y código fuente',
    appNeedPoi: 'Primero coloca al menos un punto en el mapa.',
    appHandoffFull: 'No se pudieron transferir los puntos (imágenes demasiado numerosas o grandes). Elige una calidad de imagen menor en los ajustes e inténtalo de nuevo.',
    secStations: 'Puntos',
    secImport: 'Importar',
    secExport: 'Exportar',
    secSettings: 'Ajustes',
    secWebdav: 'Imágenes WebDAV (p. ej. Nextcloud)',
    webdavUrlLabel: 'URL de la carpeta:',
    webdavUserLabel: 'Usuario:',
    webdavPassLabel: 'Contraseña de aplicación:',
    webdavImport: 'Importar imágenes',
    webdavLoading: 'Cargando imágenes… ({done}/{total})',
    webdavResult: '{imported} imagen(es) importada(s), {skipped} omitida(s) (sin datos GPS o con error).',
    webdavNoUrl: 'Primero introduce una URL de carpeta WebDAV.',
    webdavAuthError: 'Error de inicio de sesión — comprueba el usuario y la contraseña de aplicación.',
    webdavProxyError: 'El componente del servidor (webdav-proxy.php) no pudo acceder a la nube. Causas frecuentes: URL de carpeta incorrecta, problema de certificado de la nube o un cortafuegos que bloquea las conexiones salientes del servidor. Mensaje del servidor:',
    webdavNoPhp: 'webdav-proxy.php no se ejecutó como PHP. Comprueba que el archivo se haya subido y que tu alojamiento admita PHP (con cURL) — los alojamientos estáticos como GitHub Pages no pueden ejecutarlo. Detalles:',
    webdavError: 'Error de WebDAV: {msg}',
    total: 'Total: {km} km',
    routeError: 'Ruta no disponible por ahora',
    routeDegraded: 'Cuota/error: algunos tramos en línea recta',
    searchPlaceholder: 'Buscar un lugar…',
    locate: 'Mi ubicación',
    locateError: 'No se pudo determinar la ubicación. ¿Está concedido el permiso de ubicación en el navegador?',
    locateTimeout: 'No se pudo determinar la ubicación: ¿sin recepción GPS?',
    station: 'Punto',
    newStation: 'Nuevo punto',
    edit: 'Editar',
    nameLabel: 'Nombre:',
    linkLabel: 'Enlace (opcional):',
    linkTextLabel: 'Etiqueta del enlace (opcional):',
    wikiNearby: 'Artículos de Wikipedia cercanos',
    wikiSearching: 'Buscando artículos…',
    wikiNone: 'No se encontraron artículos cercanos.',
    wikiError: 'Error en la búsqueda de Wikipedia.',
    wikiRemove: 'Quitar el enlace de Wikipedia',
    wikiReplaceImage: '¿Reemplazar la imagen existente por la de Wikimedia Commons?',
    commonsNearby: 'Imagen cercana (Commons)',
    commonsSearching: 'Buscando imágenes…',
    commonsNone: 'No se encontraron imágenes cercanas.',
    commonsError: 'Error en la búsqueda de imágenes.',
    commonsReplaceImage: '¿Reemplazar la imagen existente por la imagen de Commons?',
    streetOverlay: 'Fotos de calle (Panoramax)',
    streetOverlayHint: 'Acerca más para ver fotos de calle',
    streetOpenOn: 'Ver en Panoramax',
    ovpDiscover: 'Descubrir lugares cercanos',
    ovpSearch: 'Buscar',
    ovpSearching: 'Buscando …',
    ovpCancel: 'Cancelar',
    ovpCancelled: 'Búsqueda cancelada',
    ovpNone: 'Sin resultados',
    ovpError: 'Overpass no disponible',
    ovpBadTag: 'Etiqueta inválida (p. ej. amenity=cafe)',
    ovpFreeTag: 'Etiqueta propia, p. ej. amenity=cafe',
    ovpFreeHelp: 'ⓘ Ejemplos de etiquetas',
    ovpFreeHelpIntro: 'Los objetos OSM usan etiquetas «clave=valor». Escribe una o pulsa un ejemplo:',
    ovpFreeHelpMore: 'Ver todas las etiquetas (taginfo)',
    ovpAdd: 'Añadir',
    ovpCategory: 'categoría en la vista',
    ovpFreeSearch: 'buscar en la vista (nombre/marca)',
    ovpCount: '{n} resultados',
    ovpCountCapped: '{n} resultados en el mapa · {shown} más cercanos para añadir',
    ovpCountMore: '{n}+ resultados (límite – acerca para ver más) · {shown} más cercanos para añadir',
    osmInteractive: 'OSM interactivo',
    osmiAddToTour: 'Añadir a la ruta',
    detailMore: 'Más información',
    osmiLoading: 'Cargando detalles…',
    osmiNoInfo: 'Sin más información',
    osmiObject: 'Objeto OSM',
    panoNearby: 'Foto de calle (Panoramax)',
    panoSearching: 'Buscando fotos de calle …',
    panoNone: 'No hay fotos de calle cerca',
    panoError: 'Panoramax no disponible',
    panoReplaceImage: '¿Reemplazar la imagen existente por la foto de calle?',
    mapillaryOverlay: 'Fotos de calle (Mapillary)',
    mapillaryOpenOn: 'Ver en Mapillary',
    chooseImage: 'Elegir una imagen…',
    newImage: 'Nueva imagen',
    deleteImage: 'Eliminar la imagen',
    save: 'Guardar',
    cancel: 'Cancelar',
    deleteStation: 'Eliminar el punto',
    confirmClear: '¿Eliminar todos los puntos?',
    link: 'Enlace',
    loadingImage: 'Cargando imagen…',
    imageLoadError: 'No se pudo cargar la imagen.',
    imageError: 'No se pudo cargar la imagen: {msg}',
    invalidGeojson: 'El archivo no parece ser un archivo GeoJSON válido. Los archivos no válidos se descartan al importar.',
    invalidGpx: 'El archivo no parece ser un archivo GPX válido. Los archivos no válidos se descartan al importar.',
    geojsonError: 'Error de GeoJSON: {msg}',
    gpxError: 'Error de GPX: {msg}',
    needTogeojson: 'La importación GPX requiere la biblioteca togeojson (incluir el script en index.html).',
    creatingExport: 'Creando la exportación…',
    downloadReady: 'Descarga lista:',
    savedToDownloads: 'Guardado en «Download»:',
    shareFile: 'Compartir',
    tapToDownload: 'Toca para descargar',
    exportTitle: 'Exportación de Tourlocate',
    exportMapError: 'Error al construir el mapa: ',
    exportLeafletError: 'No se pudo cargar Leaflet (¿sin conexión?).',
    helpTitle: 'Ayuda',
    helpHtml: `
      <h3>Uso</h3>
      <p><strong>Nuevo punto:</strong> doble clic o clic derecho en el mapa (móvil: tocar en un lugar libre o mantener pulsado). Los puntos se pueden mover arrastrándolos; «Editar» en la ventana emergente abre el nombre, el enlace y la imagen.</p>
      <h3>Exportar e importar</h3>
      <p><strong>GeoJSON</strong> guarda todo el recorrido, imágenes incluidas, y puede reimportarse aquí. <strong>GPX</strong> contiene los puntos y el trazado y funciona también en otras aplicaciones (p. ej. Komoot). <strong>HTML (archivo único)</strong> es un mapa autónomo que funciona incluso sin Internet. <strong>HTML + imágenes (ZIP)</strong> coloca las imágenes como archivos separados en una carpeta — mejor para recorridos grandes.</p>
      <h3>iPhone e iPad</h3>
      <p>Los archivos exportados llegan a la app Archivos. GeoJSON/GPX pueden reimportarse desde ahí con «Compartir». El <strong>archivo HTML</strong> exportado no puede entregarse directamente a Safari — la vista previa de la app Archivos muestra el mapa solo de forma limitada. Recomendación: usa una aplicación con navegador integrado (p. ej. «Documents» de Readdle) o sube el archivo a una nube y abre el enlace en Safari.</p>
      <h3>WebDAV / Nextcloud</h3>
      <p>En «Imágenes WebDAV» puedes indicar una carpeta en la nube; «Importar imágenes» lee todas las fotos de ahí, crea puntos en las <strong>posiciones GPS de los datos EXIF de las imágenes</strong> y las numera por fecha de captura. Las fotos sin datos GPS se omiten. En Nextcloud: copia la URL de la carpeta desde los ajustes de Archivos (termina en <code>/remote.php/dav/files/USUARIO/Carpeta/</code>) y crea una <strong>contraseña de aplicación</strong> (Ajustes → Seguridad) en lugar de la contraseña real. <strong>Requisito técnico:</strong> el archivo <code>webdav-proxy.php</code> debe estar junto a los demás archivos en un alojamiento compatible con PHP — reenvía la petición al cloud del lado del servidor, para que el navegador no tenga que dirigirse a él directamente (lo que CORS bloquearía).</p>
      <h3>Capas del mapa y metadatos de las imágenes</h3>
      <p>Todas las capas del mapa tienen licencia libre (OSM, OpenTopoMap: CC-BY-SA; satélite: Sentinel-2 cloudless de EOX, <strong>CC BY-NC-SA</strong> — solo para uso no comercial). En la exportación ZIP, los archivos de imagen reciben <strong>datos EXIF</strong> con el nombre del punto, la fecha y la posición GPS.</p>
      <h3>DuckDuckGo (Android)</h3>
      <p>Al exportar aparece abajo un aviso «Toca para descargar» — es normal, el navegador bloquea las descargas automáticas.</p>
    `,
    creditsTitle: 'Agradecimientos',
    creditsHtml: `
      <p>Tourlocate se apoya en muchos proyectos libres:</p>
      <ul>
        <li><strong>Datos del mapa:</strong> © colaboradores de <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> (ODbL).</li>
        <li><strong>Mapas y representación:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> y <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Servicios:</strong> rutas mediante <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> y <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; búsqueda mediante <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> y <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; «lugares cercanos» mediante la <a href="https://overpass-api.de/" target="_blank" rel="noopener">API Overpass</a>.</li>
        <li><strong>Contenidos:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliotecas:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; categorías según el <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Un agradecimiento especial a <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): varias funciones relacionadas con OSM — la búsqueda con autocompletado, el panel «Más información», la conmutación de Overpass y el mapa vectorial interactivo — están inspiradas en él.</li>
      </ul>
    `
  }
};

export function getLang() {
  const l = getSetting('lang');
  return STRINGS[l] ? l : 'de';
}

export function setLang(lang) {
  if (STRINGS[lang]) setSetting('lang', lang);
  applyI18n();
}

// Übersetzung holen; {platzhalter} werden aus vars ersetzt
export function t(key, vars) {
  let s = STRINGS[getLang()][key] ?? STRINGS.de[key] ?? key;
  if (vars) {
    for (const [k, v] of Object.entries(vars)) s = s.replaceAll('{' + k + '}', v);
  }
  return s;
}

// Datum/Uhrzeit lokalisiert formatieren
export function formatDateTime(iso) {
  const d = new Date(iso);
  if (isNaN(d)) return '';
  return d.toLocaleString(getLang() === 'de' ? 'de-DE' : 'en-GB', {
    dateStyle: 'short',
    timeStyle: 'short'
  });
}

// Statische Elemente mit data-i18n / data-i18n-title übersetzen.
// Fehlt ein Schlüssel (t() gibt dann den Schlüssel selbst zurück), bleibt der
// im HTML stehende Text erhalten — so leckt bei veraltetem JS-Cache nie der
// rohe Schlüsselname ins UI (z. B. „demoBannerCompare").
export function applyI18n(root = document) {
  root.querySelectorAll('[data-i18n]').forEach(el => {
    const k = el.dataset.i18n, v = t(k);
    if (v !== k) el.textContent = v;
  });
  root.querySelectorAll('[data-i18n-title]').forEach(el => {
    const k = el.dataset.i18nTitle, v = t(k);
    if (v !== k) el.title = v;
  });
  root.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
    const k = el.dataset.i18nPlaceholder, v = t(k);
    if (v !== k) el.placeholder = v;
  });
}
