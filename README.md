# Tourlocate

Tourlocate ist ein einfaches, clientseitiges Web-Tool, um Reise- und Tourenberichte auf einer Karte darzustellen: Doppelklick auf die Karte genügt, um eine nummerierte Station anzulegen, mit Name, Bild und Link zu versehen und automatisch mit den anderen Stationen zu einer Route zu verbinden. Die fertige Tour lässt sich als GeoJSON, GPX oder als eigenständige HTML-Datei exportieren, die auch offline und ohne Internetverbindung funktioniert.

Es gibt keinen Build-Schritt und keine Abhängigkeiten außerhalb des Browsers — die Seite besteht fast vollständig aus reinem HTML/CSS/JavaScript (ES-Module) und lädt alle Bibliotheken über CDN. Einzige Ausnahme ist der WebDAV/Nextcloud-Import (siehe unten), der ein kleines PHP-Skript auf dem Server voraussetzt.

## Funktionen

- **Stationen anlegen**: Doppelklick oder Rechtsklick auf die Karte (mobil: Tippen bzw. langes Drücken); ein Dialog fragt Bezeichnung, Link (mit optionaler Beschriftung) und ein Bild ab.
- **Automatisches Routing**: Die Stationen werden per OSRM (FOSSGIS-Instanz) verbunden — wahlweise als echte Route, als Luftlinie, entlang einer importierten GPX-Aufzeichnung („Aufgezeichnete Strecke") oder ganz ohne Verbindung; das Routing-Profil ist zwischen Auto, Rad und zu Fuß umschaltbar. Die Gesamtdistanz wird live angezeigt.
- **Bilder**: Fotos werden beim Anhängen automatisch verkleinert (Qualitätsstufe wählbar), HEIC-Dateien werden nach JPEG konvertiert. Anklicken eines Bildes öffnet eine Lightbox.
- **Sortierung**: Stationen lassen sich nach Name oder Anlage-/Aufnahmedatum auf- oder absteigend ordnen.
- **Import/Export**:
  - **GeoJSON** — vollständiger Export inkl. Bildern, Links und Datum; auf der Seite wieder importierbar.
  - **GPX** — kompatibel mit Komoot & Co. (Track + Wegpunkte mit Zeitstempel); beim Import wird eine reine Track-Aufzeichnung als „Aufgezeichnete Strecke" übernommen.
  - **Ein-Datei-HTML** — ein eigenständiges HTML-Dokument mit eingebetteter Karte, das auch ganz ohne Internetverbindung funktioniert (der zuletzt sichtbare Kartenausschnitt wird als Bild mit eingebettet).
  - **HTML + Bilder (ZIP)** — wie oben, aber die Bilder liegen als einzelne JPEG-Dateien in einem Ordner statt eingebettet zu sein (sinnvoll bei großen Touren); die JPEGs erhalten dabei EXIF-Metadaten mit Stationsname, Datum und GPS-Position.
  - **IMS-Paket (Moodle)** — die Tour als IMS-Content-Package (offener Standard) für Moodle und andere Lernplattformen.
- **Foto-Import (lokal)**: Mehrere Fotos auf einmal per Dateiauswahl oder Drag & Drop auf die Karte ablegen — sie werden anhand ihrer GPS-Metadaten automatisch als Stationen platziert und nach Aufnahmedatum nummeriert. Unterstützt **JPEG und HEIC** (iPhone-Format), Fotos ohne Positionsdaten werden übersprungen. Läuft rein im Browser, ohne Server.
- **Unterwegs / eigener Standort**: Ein Knopf zeigt den **eigenen Standort** als blauen Punkt mit Genauigkeitskreis auf der Karte (Browser-Ortung, nur über HTTPS). Zusätzlich lässt sich direkt **ein Foto vom aktuellen Standort aufnehmen** — die Station wird an der per GPS ermittelten Live-Position angelegt (umgeht so den häufigen Verlust der EXIF-GPS-Daten beim Weitergeben von Fotos).
- **WebDAV/Nextcloud-Import**: Ein WebDAV-Ordner (z. B. ein Nextcloud-Album) lässt sich als Bildquelle hinterlegen. Beim Import werden alle Fotos geladen, anhand ihrer GPS-Metadaten automatisch als Stationen platziert und nach Aufnahmedatum nummeriert. **Benötigt PHP-fähiges Hosting** (siehe Abschnitt „Voraussetzungen" unten); ohne PHP funktioniert der Rest der Seite unverändert, nur dieser Import steht dann nicht zur Verfügung.
- **Kartenlayer**: OpenStreetMap, CyclOSM und OpenTopoMap (alle CC-BY-SA) sowie ein Satellitenlayer (Sentinel-2 cloudless von EOX, CC BY-NC-SA — nur für nicht-kommerzielle Nutzung). Es kommen bewusst keine proprietär lizenzierten Kartenanbieter zum Einsatz.
- **Zweisprachig**: Die komplette Oberfläche ist auf Deutsch und Englisch verfügbar (Umschalter in der Seitenleiste).
- **Sonstiges**: Vollbildmodus, eingebaute Hilfe (u. a. mit Hinweisen für iPhone/iPad-Nutzung), Undo/Alles-löschen.

## Verwendung

Die Seite braucht immer einen einfachen HTTP-Server (ES-Module funktionieren nicht über `file://`):

```bash
python3 -m http.server 8000
```

Anschließend `http://localhost:8000/` im Browser öffnen. Für alle Funktionen außer dem WebDAV-Import reicht das bereits aus.

**Für den WebDAV/Nextcloud-Import** wird zusätzlich PHP benötigt (siehe „Voraussetzungen" unten) — lokal zum Testen statt des Python-Servers z. B. PHPs eingebauten Server verwenden:

```bash
php -S localhost:8000
```

### Voraussetzungen für den WebDAV-Import

Nur relevant, wenn Bilder automatisch aus einem WebDAV-/Nextcloud-Ordner importiert werden sollen (`webdav-proxy.php`). Der Rest der Seite ist komplett statisch und läuft auf jedem Webspace, auch ohne diese Voraussetzungen.

- **PHP** auf dem Webhosting (nahezu jedes klassische Webhosting bringt das mit).
- Die **PHP-cURL-Erweiterung** muss aktiviert sein (`php-curl`, ebenfalls Standard bei den meisten Hostern; im Zweifel beim Provider nachfragen oder testweise die WebDAV-Import-Funktion ausprobieren — bei fehlender Erweiterung erscheint eine Fehlermeldung statt eines stillen Fehlschlags).
- `webdav-proxy.php` muss zusammen mit den übrigen Dateien im selben Verzeichnis wie `index.html` hochgeladen sein.
- Der in `webdav-proxy.php` und `js/map-config.js` hinterlegte `PROXY_KEY` sollte vor dem produktiven Einsatz in beiden Dateien auf einen eigenen, zufälligen Wert geändert werden (siehe Kommentare in beiden Dateien).

## User-Version (`/app`)

Neben der statischen App gibt es unter `/app/` eine Mehrbenutzer-Version mit Konten (in Betrieb, wird weiterentwickelt). Sie nutzt denselben Karten-/Editor-Code wie die statische App, speichert die Daten aber serverseitig (PHP + SQLite) und bietet darüber hinaus:

- **Konten & Präsentationen**: Registrierung/Login, Touren serverseitig speichern und im Editor bearbeiten; Bilder werden hochgeladen und automatisch auf ~200 KB verkleinert.
- **Teilen-Links**: öffentliche, optional passwortgeschützte Links auf eine Nur-Ansicht der Tour — kein Konto beim Empfänger nötig.
- **Live-Standort teilen**: den eigenen Standort über einen öffentlichen Link live mitteilen (wählbare Laufzeit, jederzeit abschaltbar, verlängerbar; der Punkt wird als „potentiell veraltet" markiert, wenn keine Updates mehr kommen). Nutzt die Browser-Ortung und läuft, solange die Tourlocate-Seite im Vordergrund ist; ein optionaler Bildschirm-Wachhalter (Wake-Lock) verhindert das automatische Sperren.
- **Dauerhafte WebDAV-/Nextcloud-Verbindung**: ein hinterlegter Ordner ergänzt neue Fotos automatisch als Stationen (per Cron, siehe unten).
- **Registrierungssteuerung**: offen / nur per Einladung / geschlossen; Admins können Einladungen und Konten anlegen.
- **Kontosicherheit**: Passwort ändern (Selfservice + Admin-Reset), Passwort-Richtlinie, optional Zwei-Faktor-Authentifizierung (TOTP).
- **Moderation**: Admin-Bereich mit Nutzerverwaltung, Audit-Log und einem „Inhalt melden"-Link in der öffentlichen Ansicht.

Details zu Architektur und Sicherheitsmodell in [app/DESIGN.md](app/DESIGN.md).

**Zusätzliche Voraussetzungen** (nur für die User-Version; die statische App bleibt davon unberührt):

- PHP-Erweiterungen **`php-sqlite3`**, **`php-gd`**, **`php-exif`** und **`php-sodium`** (unter Ubuntu/Debian: `sudo apt install php-sqlite3 php-gd php-exif php-sodium`; `php-exif` und `php-sodium` sind oft schon in `php-cli`/`php-fpm` enthalten). `sodium` wird für die verschlüsselte Ablage der WebDAV-Zugangsdaten und der 2FA-Secrets gebraucht.
- Einmalig `app/api/config.sample.php` nach `app/api/config.php` kopieren und die Werte anpassen (Schlüssel erzeugen mit `php -r "echo bin2hex(random_bytes(32));"`). `config.php` und das Datenverzeichnis `app/data/` gehören nicht ins Repo.
- Für den automatischen Cloud-Import einen **Cron-Job** einrichten, der den Poller alle paar Minuten aufruft — per Crontab (`crontab -e`):

  ```
  */5 * * * * php /pfad/zu/tourlocate/app/cron/poll-webdav.php
  ```

  Alternativ als systemd-Timer (`systemctl edit --force --full tourlocate-webdav.timer`):

  ```ini
  # /etc/systemd/system/tourlocate-webdav.service
  [Unit]
  Description=Tourlocate WebDAV-Import

  [Service]
  Type=oneshot
  ExecStart=/usr/bin/php /pfad/zu/tourlocate/app/cron/poll-webdav.php

  # /etc/systemd/system/tourlocate-webdav.timer
  [Unit]
  Description=Tourlocate WebDAV-Import alle 5 Minuten

  [Timer]
  OnBootSec=2min
  OnUnitActiveSec=5min

  [Install]
  WantedBy=timers.target
  ```

  Danach aktivieren mit `sudo systemctl enable --now tourlocate-webdav.timer`.
- **Optional: externer Anker fürs Audit-Log.** Das Audit-Log ist über eine Hash-Kette manipulationssicher *erkennbar* gemacht; wer Server und Datenbank kontrolliert, könnte die Kette aber neu berechnen. Dagegen schickt ein täglicher Lauf nur den aktuellen Tail-Hash per Mail an eine **außer Haus** liegende Adresse (am besten ein Postfach bei einem anderen Anbieter). Dieser archivierte Prüfwert versiegelt den Protokollstand — ein nachträglich umgeschriebener alter Eintrag passt dann nicht mehr dazu (die Audit-Ansicht meldet es). Voraussetzung: konfiguriertes SMTP (siehe oben).

  **Mit Docker (empfohlen, nichts weiter einzurichten):** in der `.env` / im Stack nur `TOURLOCATE_AUDIT_ANCHOR_EMAIL` auf die Zieladresse setzen — der Container verschickt den Anker dann **automatisch einmal täglich** (kein eigener Cron nötig). Leer lassen = aus.

  **Ohne Docker (Bare-Metal):** `audit_anchor_email` in `config.php` (oder per `app_settings`) setzen und einen täglichen Cron eintragen:

  ```
  0 3 * * * php /pfad/zu/tourlocate/app/cron/audit-anchor.php
  ```
- In der Cloud (z. B. Nextcloud: Einstellungen → Sicherheit) ein **App-Passwort** erzeugen und dieses im Editor hinterlegen — nie das Konto-Passwort. Es wird auf dem Server verschlüsselt gespeichert, muss aber für den Cron entschlüsselbar bleiben; ein App-Passwort lässt sich im Zweifel einzeln widerrufen.
- Nach dem ersten Start ein Konto registrieren und es auf dem Server per Kommandozeile zum Admin machen (Nutzerverwaltung/Moderation, siehe `app/admin.php`):

  ```bash
  php app/make-admin.php deine@mail.de
  ```

### Cloud-Import (WebDAV/Nextcloud): Verhalten & Grenzen

Ein pro Präsentation hinterlegter Ordner wird als Bildquelle ausgewertet. Neue Fotos darin werden automatisch als Stationen ergänzt — Position aus den **GPS-EXIF-Daten**, Reihenfolge nach Aufnahmedatum.

- **Automatischer Abruf (Cron):** standardmäßig **alle 5 Minuten**, höchstens **20 neue Bilder pro Lauf und Verbindung** (ein großer Ordner wird also über mehrere Läufe nachgezogen).
- **Nur einmal pro Foto:** Jedes Cloud-Foto wird genau einmal als Station übernommen. Wird diese Station gelöscht, bleibt sie gelöscht — weder der Cron noch **„Jetzt abrufen"** holen sie zurück (sonst kämen entfernte Fotos ständig wieder). Erneut holen: über **„Fotos importieren"** oder, zum Einrichten/Testen, den Knopf **„Gelöschte erneut einlesen"** im Editor.
- **„Jetzt abrufen" (manuell im Editor):** stößt den Import sofort an (in 10er-Schritten, bis der Ordner durch ist) und verhält sich dabei wie der Cron (nur neue Fotos). Der aktuelle Editor-Stand wird vorher gespeichert.
- **Nur GPS-Fotos:** Bilder ohne GPS-Daten werden übersprungen. **Nur JPEG** — HEIC kann der Server nicht dekodieren (HEIC importiert der Browser-Weg „Fotos importieren" im Editor).
- **Keine Unterordner:** es wird nur der angegebene Ordner selbst gelistet (Tiefe 1).
- **Grenzen (Schutz vor Überlastung):** max. **30 MB pro Datei** (20 s Timeout je Abruf), und max. **500 Bilder pro Präsentation** (`max_images_per_presentation` in `config.php`). Jedes importierte Bild wird serverseitig auf **~200 KB** verkleinert und von Metadaten befreit (Position/Datum stehen in der Datenbank).
- **App-Passwort:** verschlüsselt gespeichert (sodium); der Cron entschlüsselt es zum Anmelden. Bei 2FA auf dem Cloud-Konto ist ein App-Passwort ohnehin Pflicht.

### Empfohlene Systemvoraussetzungen

Tourlocate ist bewusst genügsam (SQLite statt Datenbankserver, kein Build-Prozess, keine Hintergrund-Dienste außer dem optionalen Cron) — für den Privat-/Vereinsbetrieb mit einer Handvoll Nutzern reicht der kleinste übliche VPS:

| | Minimum | Empfohlen |
|---|---|---|
| CPU | 1 vCPU (x86_64 oder arm64) | 2 vCPU |
| RAM | 512 MB | 1–2 GB (Spitzen entstehen kurzzeitig bei der serverseitigen Bildverkleinerung per GD) |
| Speicher | ~200 MB für Image/Code | plus Fotobestand: hochgeladene Bilder werden auf ~200 KB verkleinert, d. h. ≈ 5000 Bilder pro GB |
| Software | Docker Engine + Compose v2 — oder PHP ≥ 8.1 mit den oben genannten Erweiterungen | aktuelles Debian/Ubuntu LTS, HTTPS-Reverse-Proxy (z. B. Caddy, nginx, Traefik) davor |

Browser-seitig werden aktuelle Versionen von Firefox, Chrome/Chromium, Safari (macOS/iOS) und DuckDuckGo (Android) unterstützt; die Ortungs-Funktionen (eigener Standort, Live-Teilen, Foto vom Standort) setzen HTTPS voraus.

### Als Docker-Container (Alternative zur manuellen Installation)

Statt PHP-Erweiterungen manuell zu installieren, kann die User-Version als fertiges Docker-Image gebaut werden (Basis: `php:8.3-apache`) — `php-sqlite3`, `php-gd`, `php-exif` und `sodium` sind darin bereits enthalten, ebenso der automatische WebDAV-Poller (als Hintergrund-Schleife im Container, alle 5 Minuten — Log unter `/var/lib/tourlocate/webdav-cron.log` im Volume). Die statische App (`index.html`, `js/`) läuft im selben Container automatisch mit. Auch `app/api/config.php` muss im Docker-Fall **nicht** von Hand angelegt werden — der Container erzeugt sie (inkl. Verschlüsselungsschlüssel) beim ersten Start selbst im Daten-Volume.

**Vor dem ersten Start:**

1. Repo holen und hineinwechseln:

   ```bash
   git clone https://github.com/Tourlocate/tourlocate.git
   cd tourlocate
   ```

2. Einen Blick in `docker-compose.yml` werfen und bei Bedarf anpassen — alle Werte lassen sich auch ohne Änderung der Datei über eine `.env` daneben (bzw. in Portainer über „Environment variables") setzen:
   - **Port**: Standard ist `8080:80` — bei Konflikt die linke Seite ändern.
   - **`TOURLOCATE_COOKIE_SECURE`**: Standard `true` (richtig hinter einem HTTPS-Reverse-Proxy). Läuft der Container nur zum Testen **ohne** HTTPS davor, auf `false` setzen — sonst verwirft der Browser den Session-Cookie und der Login schlägt wortlos fehl.
   - Optional **`TOURLOCATE_PROXY_KEY`** (eigener Schlüssel für den WebDAV-Proxy der statischen App) und die **`TOURLOCATE_SMTP_*`**-Variablen für „Passwort vergessen" (siehe unten; geht später auch bequemer über den Admin-Bereich).

3. Dann bauen und starten:

   ```bash
   docker compose up -d --build
   ```

Danach ist die Seite unter `http://localhost:8080/` (statische App) bzw. `http://localhost:8080/app/` (User-Version) erreichbar. Anschließend ein Konto registrieren und zum Admin machen (Schritt „Erster Admin" unten). Details:

- **Persistenz**: Das Volume `tourlocate_data` (→ `app/data/` im Container) enthält die SQLite-Datenbank, alle hochgeladenen Bilder **und** den beim ersten Start automatisch erzeugten Verschlüsselungsschlüssel für die WebDAV-Passwörter. Dieses Volume niemals löschen, sonst sind Konten, Präsentationen und gespeicherte WebDAV-Zugangsdaten unwiderruflich weg.
- **Erster Admin**: nach dem ersten Registrieren im Container ausführen: `docker compose exec tourlocate php app/make-admin.php deine@mail.de`.
- **Hinter einem Reverse-Proxy mit HTTPS** (empfohlen) läuft `TOURLOCATE_COOKIE_SECURE=true` (Standard in `docker-compose.yml`) problemlos. Läuft der Container (nur zum Testen) ohne HTTPS davor, auf `"false"` setzen — sonst verwirft der Browser den Session-Cookie und der Login funktioniert nicht.
- **In Portainer**: unter „Stacks" → „Add stack" → „Web editor" den Inhalt von `docker-compose.yml` einfügen (Build-Kontext muss dabei auf das Repo zeigen, z. B. über „Repository" statt „Web editor" direkt aus Git deployen) und den Stack starten.
- **`webdav-proxy.php`** (die ältere, proxy-basierte WebDAV-Anbindung der statischen App) funktioniert im Container ebenfalls, ganz ohne Zusatzkonfiguration — `php-curl` ist im Image enthalten.

### Fertiges Image ziehen statt auf dem Server bauen (empfohlen)

Statt das Image bei jedem Deploy auf dem Server zu bauen (`build: .`), kann ein von GitHub Actions **vorgebautes Image** aus der GitHub Container Registry (GHCR) gezogen werden. Das ist schneller, belastet den Server nicht mit Builds und erlaubt sauberes Pinnen/Zurückrollen über Versions-Tags.

- Der Workflow [`.github/workflows/docker-image.yml`](.github/workflows/docker-image.yml) baut und pusht bei jedem Push auf `main` die Tags **`:latest`** und **`:main-<sha>`**, bei einem Git-Tag `vX.Y.Z` zusätzlich **`:vX.Y.Z`** (unveränderlich).
- Einmalig: nach dem ersten Lauf das GHCR-Paket auf **public** stellen (GitHub → Repo → „Packages" → „Package settings" → „Change visibility"), damit Portainer ohne Zugangsdaten ziehen kann.
- In `docker-compose.yml` `build: .` auskommentieren und `image: ghcr.io/tourlocate/tourlocate:latest` aktivieren. In Portainer lässt sich der Stack dann über den **Web-Editor** (editierbares YAML) fahren; „Image neu ziehen & neu deployen" holt den gewünschten Stand.
- **Nicht jeder Merge ist eine Version:** `main`/`:latest` ist der laufende Stand; eine „Version" ist bewusst ein Git-Tag `vX.Y.Z`. Produktiv entweder `:latest` (immer neuester `main`, wie der bisherige Git-Build) **oder** einen festen `:vX.Y.Z` pinnen (du bestimmst, wann umgestellt wird, und kannst zurückrollen).
- **Daten bleiben erhalten:** DB, Uploads und Schlüssel liegen im Volume `tourlocate_data` — unabhängig davon, ob das Image gebaut oder gezogen wird. Beim Umstieg einfach dasselbe Volume weiterverwenden.

### Systemstabilität & stabiler Betrieb (Mehrnutzer-/Schulbetrieb)

Tourlocate ist für mehrere hundert Konten mit bursthafter Nutzung (z. B. eine Schule) ausgelegt. Was dafür eingebaut ist und worauf man achten sollte:

**Datenbank (SQLite).** Für diese Größenordnung reicht SQLite; Flaschenhals ist nicht die Nutzerzahl, sondern gleichzeitige *Schreibvorgänge* (SQLite erlaubt nur einen Schreiber zur Zeit). Darum:
- **WAL-Modus** aktiv (Leser und Schreiber blockieren sich nicht) und **`busy_timeout = 5000`** (eine Schreib-Kollision wartet bis zu 5 s statt sofort „database is locked" zu werfen) — beides in `app/api/db.php`.
- Eine eigene DB (PostgreSQL/MySQL) lohnt erst bei dauerhaft tausenden *gleichzeitig sehr aktiven Schreibern*. Schreibintensiv sind vor allem Live-Standort-Teilen, Foto-Uploads und das Editor-Autosave.

**Container-Grenzen (Host-Schutz).** Falls der Container einmal „explodiert" (Speicherleck, Fork-Bombe, Lastspitze), begrenzen Grenzen in `docker-compose.yml` den Schaden auf den Container — der Host bleibt unberührt:
- `mem_limit` (Standard `1g`, per `TOURLOCATE_MEM_LIMIT` überschreibbar), `cpus` (`TOURLOCATE_CPUS`, Standard `2`), `pids_limit: 512`, `security_opt: no-new-privileges`.
- `restart: unless-stopped` + **Healthcheck** → ein hängender Container wird erkannt und neu gestartet.
- **Log-Begrenzung**: Container-Logs via `logging`-Optionen gedeckelt; das `webdav-cron.log` im Volume wird bei > 5 MB automatisch gekürzt (Entrypoint).

**PHP & Apache.** `docker/php-hardening.ini` setzt `memory_limit = 256M`, `max_execution_time = 60`, sowie Upload-Grenzen (`upload_max_filesize = 25M`, knapp über dem App-Limit `max_upload_bytes = 20 MB`, damit die App eine klare Fehlermeldung liefert). `docker/apache-tourlocate.conf` begrenzt die gleichzeitigen Worker (`MaxRequestWorkers 25`), damit Worker × `memory_limit` im Rahmen des `mem_limit` bleiben. Zusätzlich sind Shell-/Prozess-Funktionen in PHP abgeschaltet (Tiefenverteidigung).

**Obergrenzen gegen Volllaufen.** Im **Admin-Bereich → „Grenzen"** lässt sich die **maximale Fotozahl pro Präsentation** festlegen (Standard 500 ≈ 100 MB) — begrenzt die Speicher-/Hardwareauslastung. Die Registrierung kann auf „nur mit Einladung" oder „geschlossen" gestellt werden.

**Empfehlungen für den Produktivbetrieb:**
- **HTTPS-Reverse-Proxy** davor (Caddy/nginx/Traefik), `TOURLOCATE_COOKIE_SECURE=true` (Standard).
- **Daten-Volume isolieren**: `tourlocate_data` (SQLite + Uploads + Schlüssel) liegt zwar außerhalb des Web-Roots, aber als benanntes Volume standardmäßig auf der **Host-Root-Platte**. Für echte physische Trennung (volle Daten-Platte kann den Host nicht lahmlegen) in `docker-compose.yml` den auskommentierten **Bind-Mount** auf eine eigene, separat gemountete Partition aktivieren. Freien Platz überwachen.
- **Backups** des Volumes einrichten **und den Restore einmal proben** (z. B. regelmäßig `sqlite3 tourlocate.sqlite ".backup …"` plus die `uploads/`, oder kontinuierlich via Litestream). Ohne Backup des Volumes sind Konten/Präsentationen/Schlüssel bei Verlust unwiderruflich weg.
- **`mem_limit`/`cpus`** an die tatsächliche Hardware und erwartete Gleichzeitigkeit anpassen (per ENV, ohne die Datei zu ändern).

### E-Mail-Versand (optional, für „Passwort vergessen")

Für die Selfservice-Funktion „Passwort vergessen" muss ein **SMTP-Zugang** hinterlegt werden — am besten ein **Transaktions-Mail-Dienst / SMTP-Relay** (gute Zustellbarkeit); nicht direkt von der VPS-IP senden. Ohne Konfiguration ist die Funktion einfach inaktiv (das Formular antwortet trotzdem neutral, verrät also nicht, ob eine Adresse existiert).

Drei gleichwertige Konfigurationswege (erster nicht-leerer gewinnt in dieser Reihenfolge):

1. **Admin-Bereich → „E-Mail-Versand (SMTP)"** (empfohlen): Host/Port/Verschlüsselung/Benutzer/Passwort/Absender/Basis-URL im Browser eintragen, mit „Testmail an mich senden" prüfen. Die Werte liegen in der Datenbank (persistentes Volume, überleben Deploys), das **Passwort wird verschlüsselt** gespeichert (sodium).
2. **Umgebungsvariablen** (`docker-compose.yml` / Portainer → „Environment variables"): `TOURLOCATE_SMTP_HOST`, `_PORT` (587 STARTTLS / 465 SSL), `_USER`, `_PASS`, `_FROM`, `_FROM_NAME`, `_SECURE` (`tls`/`ssl`/`none`), `TOURLOCATE_BASE_URL`. Optional `TOURLOCATE_AUDIT_ANCHOR_EMAIL` für den täglichen Audit-Anker (siehe oben).
3. **`app/api/config.php`**: dieselben Werte als `smtp_*` / `base_url`.

Der Reset-Link ist eine Stunde gültig und nur einmal verwendbar; die Tokens liegen nur als Hash in der Datenbank.

## Architektur

Der komplette Programmcode liegt in `js/` als ES-Module, eingebunden über `<script type="module" src="js/main.js">` in `index.html`:

| Datei | Verantwortung |
|---|---|
| `main.js` | Einstiegspunkt, initialisiert Karte, POIs, UI und Import/Export |
| `map-config.js` | Konstanten: Kartenansicht, Layer, Routing-Profile, Bildqualitäten |
| `map-settings.js` | Nutzereinstellungen (Sprache, Routing, Bildqualität, WebDAV-Zugangsdaten) mit localStorage |
| `map-i18n.js` | Alle Oberflächentexte auf Deutsch/Englisch |
| `map-core.js` | Grundkarte, Layer-Steuerung, Routing-Logik, eigener Standort, Track-Modus |
| `map-pois.js` | Stationen anlegen, nummerieren, sortieren, Erstellungsgesten |
| `map-ui.js` | Seitenleiste, Anlegen-/Bearbeiten-Dialog, Lightbox, Hilfe, Dateiauswahl, Foto vom Standort |
| `map-io.js` | GeoJSON-/GPX-Import und -Export, Ein-Datei-HTML-, ZIP- und IMS-Export |
| `map-exif.js` | Lesen und Schreiben von EXIF-Metadaten (GPS, Datum) in JPEG-/HEIC-Dateien |
| `map-photos.js` | Lokaler Foto-Import (Dateiauswahl/Drag & Drop) mit EXIF-Platzierung |
| `map-webdav.js` | Import von Bildern aus einem WebDAV-/Nextcloud-Ordner (spricht mit `webdav-proxy.php`) |
| `map-utils.js` | Allgemeine Helfer: Dateizugriff, Bildverarbeitung, Downloads, ZIP-Erzeugung |

Einzige Ausnahme von „alles ist statisches JS" ist **`webdav-proxy.php`** im Wurzelverzeichnis: Browser dürfen aus Sicherheitsgründen (CORS) keine Anfragen an einen fremden WebDAV-Server schicken. Das PHP-Skript läuft auf demselben Server wie Tourlocate und reicht die Anfrage serverseitig weiter (dafür gilt CORS nicht) — enthält außerdem Schutzmaßnahmen gegen Missbrauch als offenen Proxy (nur https-Ziele, keine privaten/internen Adressen, Zeit- und Größenlimits).

Die **User-Version** unter `app/` baut auf denselben `js/`-Modulen auf (der Editor bindet sie ein und schaltet per Hook auf serverseitiges Speichern/Hochladen um) und ergänzt eigenen Servercode: ein PHP-API unter `app/api/` (PDO/SQLite, Auth/CSRF, Teilen-Links, Uploads, 2FA, WebDAV), die öffentlichen Seiten `app/view.php` (Tour-Ansicht) und `app/verfolgen.php` (Live-Standort) sowie `app/live-share.js` für das Standort-Teilen. Details dazu in [app/DESIGN.md](app/DESIGN.md).

Es gibt keinen Bundler, keinen Transpiler und kein Test-Framework — Änderungen werden manuell im Browser geprüft. Weitere Details zu Architektur-Entscheidungen und Konventionen stehen in [CLAUDE.md](CLAUDE.md).

## Verwendete Bibliotheken

[Leaflet](https://leafletjs.com/), [Leaflet Routing Machine](https://github.com/perliedman/leaflet-routing-machine), [Leaflet Control Geocoder](https://github.com/perliedman/leaflet-control-geocoder), [@tmcw/togeojson](https://github.com/placemark/togeojson), [heic2any](https://github.com/alexcorvi/heic2any) — alle über jsDelivr eingebunden, keine lokale Installation nötig. Die User-Version nutzt zusätzlich [qrcode](https://github.com/soldair/node-qrcode) (QR-Code bei der 2FA-Einrichtung).

## Lizenz

Siehe [LICENSE](LICENSE) (GNU GPLv3).
