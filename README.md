# Tourlocate

Tourlocate ist ein einfaches, clientseitiges Web-Tool, um Reise- und Tourenberichte auf einer Karte darzustellen: Doppelklick auf die Karte genügt, um eine nummerierte Station anzulegen, mit Name, Bild und Link zu versehen und automatisch mit den anderen Stationen zu einer Route zu verbinden. Die fertige Tour lässt sich als GeoJSON, GPX oder als eigenständige HTML-Datei exportieren, die auch offline funktioniert.

Es gibt keinen Build-Schritt und keine Abhängigkeiten außerhalb des Browsers — die Seite besteht fast vollständig aus reinem HTML/CSS/JavaScript (ES-Module) und lädt alle Bibliotheken über CDN. Darüber hinaus gibt es eine **Mehrbenutzer-Version mit Konten** unter `/app/` (PHP + SQLite); deren Installation und Betrieb beschreibt die **[Dokumentation](https://tourlocate.github.io/docs/)**.

## Funktionen

- **Stationen anlegen**: Doppelklick oder Rechtsklick auf die Karte (mobil: Tippen bzw. langes Drücken); ein Dialog fragt Bezeichnung, Link (mit optionaler Beschriftung) und ein Bild ab.
- **Automatisches Routing**: Verbindung per OSRM (FOSSGIS) — als echte Route, Luftlinie, entlang einer importierten GPX-Aufzeichnung oder ohne Verbindung; Profil zwischen Auto, Rad und zu Fuß umschaltbar, Gesamtdistanz live.
- **Bilder**: Fotos werden beim Anhängen automatisch verkleinert, HEIC-Dateien nach JPEG konvertiert; Anklicken öffnet eine Lightbox.
- **Import/Export**: **GeoJSON** (vollständig, inkl. Bildern), **GPX** (Komoot-kompatibel), **Ein-Datei-HTML** (eigenständig, offline-fähig), **HTML + Bilder (ZIP)** und **IMS-Paket (Moodle)**.
- **Foto-Import (lokal)**: Mehrere Fotos per Dateiauswahl oder Drag & Drop auf die Karte — anhand der GPS-Metadaten automatisch als Stationen platziert und nach Aufnahmedatum nummeriert (JPEG und HEIC; läuft rein im Browser).
- **Unterwegs**: eigener Standort als blauer Punkt (Browser-Ortung, HTTPS) und **Foto vom aktuellen Standort aufnehmen** (Station an der Live-Position).
- **WebDAV/Nextcloud-Import**: ein WebDAV-Ordner als Bildquelle — Fotos werden geladen und nach GPS/Datum als Stationen platziert. Benötigt PHP-fähiges Hosting (Details: [Dokumentation → WebDAV-/Cloud-Import](https://tourlocate.github.io/docs/betrieb/webdav-import/)).
- **Kartenlayer**: OpenStreetMap, CyclOSM, OpenTopoMap (CC-BY-SA) und ein Satellitenlayer (Sentinel-2 cloudless von EOX, CC BY-NC-SA — nicht-kommerziell). Bewusst keine proprietären Anbieter.
- **Viersprachig**: komplette Oberfläche auf Deutsch, Englisch, Französisch und Spanisch (Umschalter in der Seitenleiste).
- **Sonstiges**: Vollbildmodus, eingebaute Hilfe (inkl. iPhone/iPad-Hinweisen), Undo/Alles-löschen.

## Schnellstart (statische App)

ES-Module funktionieren nicht über `file://` — ein einfacher HTTP-Server genügt:

```bash
python3 -m http.server 8000
```

Dann `http://localhost:8000/` im Browser öffnen. Für alle Funktionen außer dem WebDAV-Import reicht das bereits. Für den WebDAV-Import wird zusätzlich PHP mit `php-curl` benötigt (lokal z. B. `php -S localhost:8000`) — siehe [Dokumentation → WebDAV-/Cloud-Import](https://tourlocate.github.io/docs/betrieb/webdav-import/).

## User-Version (`/app`) — Mehrbenutzer mit Konten

Neben der statischen App gibt es unter `/app/` eine Mehrbenutzer-Version (PHP + SQLite). Sie nutzt denselben Karten-/Editor-Code, speichert die Daten aber serverseitig und bietet zusätzlich: **Konten & Präsentationen**, öffentliche (optional passwortgeschützte) **Teilen-Links**, **Live-Standort teilen**, eine **dauerhafte WebDAV-Verbindung** (Cron), **Registrierungssteuerung**, **2FA**, sowie **Moderation** (Admin-Bereich, Audit-Log, „Inhalt melden").

**Installation, Betrieb und Administration** sind vollständig in der Dokumentation beschrieben:

### 📖 [tourlocate.github.io/docs](https://tourlocate.github.io/docs/)

- [Deployment (Docker)](https://tourlocate.github.io/docs/betrieb/deployment/) · [Ohne Docker](https://tourlocate.github.io/docs/betrieb/ohne-docker/) · [Reverse-Proxy & HTTPS](https://tourlocate.github.io/docs/betrieb/reverse-proxy/)
- [E-Mail (SMTP)](https://tourlocate.github.io/docs/administration/smtp/) · [Rollen & Datenschutzbeauftragte/r](https://tourlocate.github.io/docs/administration/rollen-und-dpo/) · [Audit-Log & externer Anker](https://tourlocate.github.io/docs/administration/audit-anker/)
- [Härtung & Grenzen](https://tourlocate.github.io/docs/betrieb/haertung/) · [Backups](https://tourlocate.github.io/docs/betrieb/backups/)

Schnellster Weg (Docker):

```bash
git clone https://github.com/Tourlocate/tourlocate.git && cd tourlocate
docker compose up -d --build
# danach ein Konto registrieren und zum Admin machen:
docker compose exec tourlocate php app/make-admin.php deine@mail.de
```

Erreichbar unter `http://localhost:8080/` (statische App) bzw. `http://localhost:8080/app/` (User-Version). Architektur und Sicherheitsmodell der User-Version: [app/DESIGN.md](app/DESIGN.md).

## Architektur

Der komplette Client-Code liegt in `js/` als ES-Module, eingebunden über `<script type="module" src="js/main.js">` in `index.html`:

| Datei | Verantwortung |
|---|---|
| `main.js` | Einstiegspunkt, initialisiert Karte, POIs, UI und Import/Export |
| `map-config.js` | Konstanten: Kartenansicht, Layer, Routing-Profile, Bildqualitäten |
| `map-settings.js` | Nutzereinstellungen (Sprache, Routing, Bildqualität, WebDAV) mit localStorage |
| `map-i18n.js` | Alle Oberflächentexte (de/en/fr/es) |
| `map-core.js` | Grundkarte, Layer-Steuerung, Routing-Logik, eigener Standort, Track-Modus |
| `map-pois.js` | Stationen anlegen, nummerieren, sortieren, Erstellungsgesten |
| `map-ui.js` | Seitenleiste, Anlegen-/Bearbeiten-Dialog, Lightbox, Hilfe, Dateiauswahl |
| `map-io.js` | GeoJSON-/GPX-Import und -Export, Ein-Datei-HTML-, ZIP- und IMS-Export |
| `map-exif.js` | Lesen/Schreiben von EXIF-Metadaten (GPS, Datum) in JPEG/HEIC |
| `map-photos.js` | Lokaler Foto-Import (Dateiauswahl/Drag & Drop) mit EXIF-Platzierung |
| `map-webdav.js` | Import aus einem WebDAV-/Nextcloud-Ordner (via `webdav-proxy.php`) |
| `map-utils.js` | Allgemeine Helfer: Dateizugriff, Bildverarbeitung, Downloads, ZIP |

Einzige Ausnahme von „alles ist statisches JS" ist **`webdav-proxy.php`** (CORS-Umgehung für den WebDAV-Import der statischen App). Die **User-Version** unter `app/` baut auf denselben `js/`-Modulen auf und ergänzt eigenen Servercode (PHP-API unter `app/api/`, PDO/SQLite, Auth/CSRF, Teilen-Links, Uploads, 2FA, WebDAV). Es gibt keinen Bundler, Transpiler oder Test-Framework — Änderungen werden manuell im Browser geprüft. Details zu Entscheidungen und Konventionen: [CLAUDE.md](CLAUDE.md) und [app/DESIGN.md](app/DESIGN.md).

## Verwendete Bibliotheken

[Leaflet](https://leafletjs.com/), [Leaflet Routing Machine](https://github.com/perliedman/leaflet-routing-machine), [Leaflet Control Geocoder](https://github.com/perliedman/leaflet-control-geocoder), [@tmcw/togeojson](https://github.com/placemark/togeojson), [heic2any](https://github.com/alexcorvi/heic2any) — alle über jsDelivr eingebunden. Die User-Version nutzt zusätzlich [qrcode](https://github.com/soldair/node-qrcode) (QR-Code bei der 2FA-Einrichtung).

## Lizenz

Siehe [LICENSE](LICENSE) (GNU GPLv3).
