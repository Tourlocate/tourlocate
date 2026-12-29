# Tourlocate — User-Version (Architektur & Sicherheitsmodell)

Ein **eigener, abgetrennter Bereich** neben der statischen App. Die statische
App (`/index.html`, `/js/…`) bleibt vollständig unberührt und läuft weiter ohne
Server. Die User-Version liegt komplett unter `/app/` und braucht ein
PHP-Backend mit SQLite. Betrieb/Installation beschreibt die
[Doku-Site](https://tourlocate.github.io/docs/); dieses Dokument ist die
Architektur- und **Sicherheits**-Referenz für Entwickler.

Angemeldete Nutzer bauen aus Bildern Touren („Präsentationen"), speichern sie
server-seitig, teilen sie per öffentlichem (optional passwortgeschütztem) Link,
hinterlegen eine WebDAV-Dauerverbindung (Cron-Import) und teilen optional ihren
Live-Standort. Die Karte ist derselbe wiederverwendete Code aus `/js/`.

## Stack

- **PHP**, kein Framework (schlanker Projektgeist) + **PDO/SQLite** (eine Datei,
  keine DB-Einrichtung; WAL, `foreign_keys=ON`, `busy_timeout=5000`).
- Frontend-Karte: Wiederverwendung der ES-Module aus `/js/` (der Editor schaltet
  per Hook auf serverseitiges Speichern/Hochladen um).
- Kein Bundler, kein Composer-Zwang. Krypto über die eingebaute `sodium`-/
  `openssl`-Erweiterung; Bildverarbeitung über `gd`.

## Verzeichnislayout

```
/app/
  index.php          Login / Registrierung / Server-wählen / 2FA-Abfrage
  dashboard.php      eigene Präsentationen; Konto (Passwort, 2FA, Live-Standort,
                     „letzte Anmeldung", DSGVO-Export/Löschen)
  editor.php + .js   Präsentation bearbeiten (bindet /js-Karte ein, Autosave)
  view.php           öffentliche Nur-Ansicht (Share-Token + optional Passwort)
  verfolgen.php      öffentliche Live-Standort-Ansicht
  live-share.js      Live-Standort-Motor (gemeinsam Dashboard/Editor)
  admin.php          Admin-Bereich (Nutzer/Rollen, Registrierung, Einladungen,
                     Grenzen, Rechtstexte, SMTP, Landing, Meldungen)
  audit.php          schreibgeschützte Audit-Log-Ansicht (Admin ODER DSB)
  reset.php          Passwort-Zurücksetzen (Token aus der Mail)
  hilfe/impressum/datenschutz/serverregeln.php   Info-/Rechtstexte (mehrsprachig)
  make-admin.php     CLI: ein Konto zum Admin machen
  api/
    bootstrap.php    Session, JSON, CSRF, Login-/Admin-Guard, Audit-Kette/Anker,
                     Remember-Token, app_settings, Passwort-Richtlinie
    db.php           PDO-SQLite + Schema/Migration
    config.php       Secrets — NICHT im Repo (siehe config.sample.php)
    i18n.php         L('de','en') + fr/es-Wörterbücher, tl_lang(), Umschalter
    crypto.php       sodium-Ver-/Entschlüsselung der WebDAV-Passwörter
    ratelimit.php    Fehlversuchs-Drossel (Brute-Force-Bremse)
    auth.php         register/login/logout/me/2FA/Passwort/Reset/DSGVO/setlang
    totp.php         TOTP: Einrichtung, Verifikation, Recovery-Codes
    presentations.php  list/get/save/delete
    upload.php       Bild-Upload (JPEG, Größen-/Zahl-Limits)
    image.php        Bild ausliefern (Rechteprüfung: Owner ODER gültiger Share)
    image-process.php  JPEG normalisieren (~200 KB, EXIF strippen, Orientierung)
    share.php        Share-Link erzeugen/aufheben/entsperren
    live.php         Live-Standort-API (start/ping/push/stop/status/read;
                     Aufzeichnung: trail/track/trackdelete)
    report.php       Inhalts-Meldung (Notice-and-Takedown)
    admin.php        Admin-API
    mail.php         SMTP-Versand (Passwort-Reset, Audit-Anker)
    webdav.php       WebDAV-Verbindung speichern/testen/löschen/„jetzt abrufen"
    webdav-client.php  WebDAV-HTTP (PROPFIND/GET)
    webdav-sync.php    Import-Logik (geteilt: Cron UND „Jetzt abrufen")
  cron/
    poll-webdav.php  WebDAV-Poller (nur Verbindungen mit auto_poll=1)
    audit-anchor.php täglicher externer Audit-Anker
  data/              NICHT im Repo (.htaccess „Require all denied")
    tourlocate.sqlite, uploads/<user>/<pres>/<bild>.jpg, sessions/,
    audit-chain.jsonl, audit-anchors.jsonl, landing-demo.flag
```

## Datenbank-Schema (SQLite)

Alle Fremdschlüssel `ON DELETE CASCADE` (bzw. `SET NULL` bei `invites`), sodass
eine Konto-/Präsentationslöschung sauber durchschlägt.

- **users** — `id`, `email` (UNIQUE), `password_hash` (bcrypt via
  `PASSWORD_DEFAULT`), `created_at`; nachmigriert: `is_admin`, `blocked`,
  `totp_secret`, `totp_recovery_json`, `lang`, `is_dpo`, `last_login_at`,
  `prev_login_at`, `username` (optional, über einen Index `COLLATE NOCASE`
  case-insensitiv eindeutig; NULLs erlaubt → Bestandskonten ohne Namen).
- **presentations** — `user_id`, `title`, `line_mode` (none|straight|route),
  `profile`, `data_json` (POIs **ohne** Bilddaten — Bilder sind Dateien),
  `share_token` (UNIQUE, NULL=nicht geteilt), `share_password_hash`, Zeitstempel.
- **images** — `presentation_id`, `user_id`, `filename` (relativ unter
  `data/uploads/`), `lat`/`lng`/`taken_at`, `source_href` (Cloud-Import-Dedupe).
- **webdav_connections** — `user_id`, `presentation_id`, `url`, `username`,
  `secret_cipher`/`secret_nonce` (BLOB, verschlüsseltes App-Passwort), `active`,
  `auto_poll`, `last_poll_at`, `last_error`, `seen_files_json`.
- **live_shares** — `user_id`, `token` (UNIQUE), `upload_secret` (SHA-256-Hash
  für den nativen Push), `label`, **nur die letzte** Position
  (`last_lat/lng/acc/at` — keine Bewegungshistorie), `expires_at` (Pflicht),
  `active`, `paused`, `recording` (opt-in Strecken-Aufzeichnung), `track_points`
  (Punkt-Zähler/Obergrenze).
- **live_track_points** — `share_id` (CASCADE an live_shares), `lat/lng/acc/at`:
  die aufgezeichnete Spur, NUR wenn `recording=1`. Hängt per CASCADE an der
  Freigabe → endet/verschwindet sie, verschwindet die Spur (keine dauerhafte
  Bewegungshistorie über die Teilen-Sitzung hinaus). Entprellt (≥5 m ODER ≥30 s,
  Cap 50000).
- **audit_log** — `admin_id`, `action`, `target_user_id`, `target_pres_id`,
  `detail`, `created_at`, `prev_hash`/`entry_hash` (Hash-Kette).
- **app_settings** — Key/Value (Registrierungsmodus, Grenzen, SMTP, Anker-Mail …).
- **invites** — Einmal-Token (`used_by`/`used_at`) für den Invite-Modus.
- **reports** — Inhalts-Meldungen (`reason`, `reporter_email?`, `category?`,
  `status`).
- **rate_limits** — `key`, `fails`, `window_start`, `blocked_until`.
- **password_resets** / **remember_tokens** — Einmal- bzw. 30-Tage-Token, in der
  DB **nur als SHA-256-Hash** (ein DB-Leck erlaubt keine Resets/Logins).

## Sicherheitsmodell

**Passwörter.** `password_hash()`/`password_verify()` (bcrypt). Nie Klartext, nie
geloggt. Richtlinie nach NIST 800-63B (`tl_password_problem`): 12–128 Zeichen,
alle Zeichen erlaubt, keine erzwungenen Zeichenklassen; kleine Sperrliste
trivialer Passwörter + Abweisung von „nur ein Zeichen" und der eigenen
E-Mail-Adresse.

**Sessions & Cookies.** PHP-Sessions, Cookie `HttpOnly` + `SameSite=Lax` +
`Secure` (unter HTTPS, via `cookie_secure`). Sitzungen liegen im **persistenten**
Datenverzeichnis (`data/sessions/`), damit ein Redeploy offene Sitzungen/CSRF
nicht invalidiert. `session_regenerate_id(true)` beim Übergang anonym →
angemeldet (Fixation-Härtung).

**Login-Guard.** `require_login()` für geschützte Endpunkte; **gesperrte Konten**
(`blocked=1`) werden selbst mit aktiver Session sofort ausgesperrt. `require_admin()`
= Login + `is_admin`; die sicherheitskritische Rollenprüfung lebt nur in
`is_admin_user()`/`is_dpo_user()` (je eine Stelle). Login gleicht die Laufzeit
unbekannter Konten an (Dummy-`password_hash`), um User-Enumeration per Timing zu
erschweren.

**CSRF.** Token in der Session; zustandsändernde POST-Aufrufe prüfen es
(`require_csrf`, `hash_equals`).

**SQL.** Ausschließlich PDO-Prepared-Statements, `ATTR_EMULATE_PREPARES=false`.

**Zwei-Faktor (TOTP).** Standard-TOTP (HMAC-SHA1, 6 Stellen, 30 s) via
`totp.php`. Das Secret liegt **verschlüsselt** (`tl_totp_pack`, sodium);
Recovery-Codes nur als Hash. Beim Login mit aktivem 2FA wird die Session erst
nach Code-Prüfung angemeldet (`$_SESSION['2fa_pending_uid']` als Zwischenschritt).

**„Eingeloggt bleiben".** 30-Tage-Token: Klartext nur im Cookie, in der DB nur
SHA-256-Hash; bei Logout gelöscht. Auto-Login meldet gesperrte Konten nicht an.

**Rate-Limiting** (`ratelimit.php`, 15-min-Fenster + 15-min-Sperre): Login
20/IP, 2FA 5, Passwort-Reset-Anforderung und Registrierung gedrosselt, Inhalts-
Meldungen 3/Schlüssel. Erfolg setzt den Zähler zurück.

**Uploads & Bildauslieferung.** Nur **JPEG**, Größenlimit (`max_upload_bytes`)
und Zahl-Limit pro Präsentation (`tl_max_images_per_presentation`); Ablage unter
`data/uploads/` (per `.htaccess` kein Direktzugriff). Beim Import/Upload
normalisiert `image-process.php` auf **~200 KB** (erst Qualität, dann Kantenlänge
≤1600 px) und **strippt dabei EXIF** (GD) — Position/Datum liegen in der DB.
Auslieferung nur über `image.php` mit Rechteprüfung: Owner-Session **oder**
gültiges Share (`$_SESSION['share_ok'][pid]`, bei Passwortschutz erst nach
Passwort-OK).

**WebDAV-Zugangsdaten (der heikelste Teil).** Das WebDAV-Passwort muss der Cron
entschlüsseln können, liegt also **reversibel verschlüsselt** auf dem Server
(`sodium_crypto_secretbox`, Serverschlüssel `secret_key_hex` aus `config.php`
außerhalb des Repos) — nicht nur gehasht. Darum die **dringende UI-Empfehlung,
ein App-Passwort zu verwenden** (einzeln widerrufbar, kein Hauptkonto-Zugriff):
bei Serverkompromiss sind die hinterlegten Passwörter entschlüsselbar.

**Share-Links.** 128-bit-Zufalls-Token (`bin2hex(random_bytes(16))`), optionales
Passwort separat gehasht (`PASSWORD_DEFAULT`). Öffentliche Ansicht strikt
nur-lesend; kein Zugriff auf Konto-/Editor-Funktionen ohne Session.

**Live-Standort.** Pro Sitzung ein unerratbarer `token`; der öffentliche Link
zeigt **nur die zuletzt gemeldete Position** — **keine Bewegungshistorie** auf
dem Server. Pflicht-Ablauf (`expires_at`), admin-begrenzte Maximaldauer
(`tl_live_max_hours`, Standard 24 h), jederzeit abschaltbar (`active=0`) oder
pausierbar. Der native App-Upload authentifiziert sich mit einem `upload_secret`,
das nur als **SHA-256-Hash** gespeichert und per `hash_equals` geprüft wird.

**Strecken-Aufzeichnung (opt-in).** Beim Start optional `recording=1`: dann legen
`ping`/`push` jede gemeldete Position zusätzlich in `live_track_points` ab
(entprellt, Obergrenze). Die wachsende Spur ist über `action=trail` (inkrementell
`?after=<id>`) **nur solange aktiv UND aufgezeichnet** öffentlich abrufbar — nach
dem Beenden nicht mehr. Der Besitzer holt die ganze Spur über `action=track`
(JSON oder GPX-Download) oder verwirft sie (`trackdelete`). Die Punkte hängen per
CASCADE an der Freigabe → keine dauerhafte Bewegungshistorie. Aus einer
Aufzeichnung wird direkt eine Präsentation (neu oder — mit fortlaufender
Nummerierung — an eine bestehende angehängt). Die angehängte Strecke ist eine
**unterteilbare Unter-Spur**: Doppelklick setzt Zwischenstationen (einrastend),
Einzelklick auf die gestrichelte Linie bietet „Teilstrecke routen" (dasselbe gilt
für GPX-Import in eine nicht-leere Präsentation). Technik: Segment-Lock in
`js/map-core.js`/`map-pois.js`, siehe CLAUDE.md.

**Audit-Log & Manipulationsschutz.** Jede Verwaltungsaktion/jeder Einblick in
fremde Inhalte wird protokolliert. Drei Schichten:
1. **Hash-Kette** (`prev_hash`/`entry_hash`, SHA-256) — Änderung/Löschung bricht
   die Kette; Insert via `BEGIN IMMEDIATE` serialisiert.
2. **Externes Append-only-Archiv** (`data/audit-chain.jsonl`) — zweite Kopie,
   macht gelöschte DB-Zeilen sichtbar.
3. **Externer Anker** (`cron/audit-anchor.php`, optional) — täglicher Tail-Hash
   per Mail außer Haus; schützt selbst dann, wenn jemand Kette **und** Archiv
   konsistent neu berechnet. `tl_audit_verify()` prüft alle drei und meldet
   `reason` chain/archive/anchor.

**Gewaltenteilung (DSB).** Die Rolle `is_dpo` darf das Audit-Log **nur lesen**
(`audit.php`), ohne Admin-Rechte — Aufsicht über das Admin-Handeln.

**DSGVO.** Selfservice im Dashboard: **Datenexport** (`exportdata` → JSON der
eigenen Konto-/Präsentations-/Bild-Metadaten, ohne Secrets) und **Kontolöschung**
(`deleteaccount`, Passwortbestätigung → CASCADE-Löschung + `tl_rrmdir` der
Bilddateien).

**Registrierung & Moderation.** Modus `open | invite | closed`
(`tl_registration_mode`); Registrierung verlangt einen **Benutzernamen**
(`tl_username_problem`: 3–30 Zeichen, `[A-Za-z0-9._-]`, kein `@`) und Zustimmung
zu den Serverregeln (`rules`). Invites sind Einmal-Token. Öffentliche Ansichten
haben einen „Inhalt melden"-Link (`report.php`, Notice-and-Takedown, gedrosselt).

**Anmeldung per Name oder E-Mail.** Das Login-Feld akzeptiert Benutzername ODER
E-Mail (enthält die Eingabe ein `@` → E-Mail, sonst Benutzername, case-insensitiv).
Die konstante Login-Zeit (Dummy-`password_hash`) und die Drosselung gelten
unverändert; Bestandskonten ohne Namen melden sich weiter per E-Mail an und
können einen Namen im Dashboard nachtragen (`setusername`, nur wenn noch keiner
gesetzt ist).

**Erster Administrator.** Zwei Wege (greifen nur, solange **kein** Admin
existiert — `tl_admin_exists()`): (a) **GUI-Erst-Einrichtung** — `index.php`
zeigt beim ersten Aufruf statt des Logins eine Maske, der erste Account wird
sofort Admin (`setup`-Aktion, nach Anlage dauerhaft 403); (b) **ENV-Seeding** —
`cron/seed-admin.php` legt aus `TOURLOCATE_ADMIN_USERNAME/EMAIL/PASSWORD` im
Entrypoint einmalig den Admin an (idempotent). Beide protokolliert
(`setup_admin` / `seed_admin`). Das alte „registrieren + CLI `make-admin`" bleibt
zusätzlich möglich.

## Dienste/Integrationen & Routing

Optionale Dienste werden im Admin-Bereich („Dienste/Integrationen") freigeschaltet
und als `app_settings` (key/value) persistiert. `tl_integrations()` (bootstrap.php)
baut daraus ein Config-Objekt, das `editor.php` als `window.TL_EDITOR.integrations`
in den Editor-Client injiziert (Phase-0-Muster). **Keys/Token werden nur ausgeliefert,
wenn der Dienst aktiv ist** (z. B. Mapillary-Token, GraphHopper-Key ohne Proxy).

- **Routing** — der Client-Adapter `js/map-routing.js` ersetzt Leaflet Routing
  Machine: Engines OSRM/GraphHopper/Valhalla, Default = FOSSGIS-OSRM (key-los).
  Admin wählt Engine + URL (+ Key). **Segment-Routing (P2):** pro POI-Paar eine
  2-Punkt-Anfrage mit Client-Cache → nur Geändertes neu routen, umgeht GraphHoppers
  5-Punkte-Limit; der Editor persistiert die Segment-Geometrie in der Präsentation.
  **Hybrid (P3):** `routing.coverage` (Bbox) + `routing.fallback` — ein Abschnitt
  nutzt die Primär-Engine nur, wenn beide Enden in der Abdeckung liegen, sonst die
  Fallback-Engine.
- **`app/api/route.php`** — Server-Proxy für den GraphHopper-Key (bleibt
  serverseitig, nicht im Editor-Quelltext). **Härtung wie `webdav-proxy.php`**:
  https-only, Ziel-IP-Prüfung (`NO_PRIV_RANGE|NO_RES_RANGE`, blockt auch die
  Cloud-Metadaten-IP), IP-Pinning gegen DNS-Rebinding, keine Redirects, Zeit-/
  Größenlimit; nur für angemeldete Nutzer. **Serverseitiger Cache** (Tabelle
  `route_cache`, Schlüssel `sha256(URL+Profil+Punkte)` ohne Key, TTL 30 Tage,
  best-effort) → weniger GraphHopper-Aufrufe, über Nutzer geteilt.
- **Overpass** („Orte in der Nähe", `js/map-overpass*.js`) — läuft **direkt aus
  dem Browser** an einen **admin-konfigurierbaren** Endpunkt (öffentliche Instanzen
  oft überlastet → eigener empfohlen); kein Proxy. Freie Tag-Eingaben werden mit
  `freeTagFilter` streng gegen Overpass-QL-Injection validiert.
- **Straßenfotos** (`map-streetview*`, `map-mapillary`, `map-photo-overlay`) —
  Panoramax key-los/CC-BY-SA, Mapillary token-pflichtig + nur Live-Anzeige;
  **Wikipedia/Commons** (`map-wikipedia.js`) key-los per GeoSearch, mit
  Pflicht-Attribution beim Übernehmen eines Bildes.

## Cron

Im Docker-Betrieb laufen beide als Hintergrundschleife im `docker/entrypoint.sh`
(kein System-Cron — der ist im Container fragil); bare-metal per Crontab/systemd
(siehe Doku-Site).

- **`poll-webdav.php`** (alle 5 Min): geht alle `active`+`auto_poll` WebDAV-
  Verbindungen durch, listet den Ordner (PROPFIND), lädt neue (noch nicht in
  `seen_files_json`/`source_href` vermerkte) JPEGs mit GPS, legt sie als
  Bilder/POIs der Ziel-Präsentation an, max. 20/Lauf. Läuft entkoppelt vom
  Browser. HEIC wird übersprungen (GD kann es nicht dekodieren).
- **`audit-anchor.php`** (täglich): schreibt/verschickt den externen Audit-Anker.

## Konventionen

- UI-Texte und Kommentare auf **Deutsch**; jede Oberfläche viersprachig über
  `L('de','en')` + `app/api/lang/{fr,es}.php` (deutscher Quelltext = Schlüssel,
  fehlt → Deutsch-Fallback), `tl_lang()` löst Konto→Cookie→Accept-Language auf.
- API-Fehlertexte bleiben bewusst deutsch (Konvention).
- Globale Schalter in `app_settings` (persistentes Volume → überleben Deploys).
  Ausnahme Startseiten-Modus: eine **Flag-Datei** (`landing-demo.flag`), die der
  Apache-Rewrite ohne DB-Zugriff prüfen kann.
- Externe PHP-Abhängigkeiten werden vermieden; kein Shell-Aufruf (kompatibel mit
  abgeschalteten Prozess-Funktionen).
