<?php
// PDO/SQLite-Verbindung und Schema-Migration.
// db() liefert eine gecachte PDO-Instanz; beim ersten Aufruf wird das
// Schema angelegt (idempotent via CREATE TABLE IF NOT EXISTS).

declare(strict_types=1);

function tl_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/config.php';
        if (!is_file($path)) {
            http_response_code(500);
            exit('config.php fehlt — bitte api/config.sample.php nach api/config.php kopieren und anpassen.');
        }
        $cfg = require $path;
    }
    return $cfg;
}

function tl_data_dir(): string
{
    $dir = tl_config()['data_dir'];
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    // Direktzugriff auf DB und Uploads per Apache unterbinden. data/ liegt
    // nicht im Repo (siehe app/.gitignore), daher hier zur Laufzeit anlegen.
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }
    return $dir;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $file = tl_data_dir() . '/tourlocate.sqlite';
    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    // Bei einer Schreib-Kollision (SQLite erlaubt nur EINEN Schreiber
    // gleichzeitig) bis zu 5 s warten, statt sofort „database is locked" zu
    // werfen. Wichtig für Mehrnutzerbetrieb (Autosave, Uploads, Live-Standort).
    $pdo->exec('PRAGMA busy_timeout = 5000');
    tl_migrate($pdo);
    return $pdo;
}

function tl_migrate(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            email         TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at    TEXT NOT NULL
        );
    SQL);

    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS presentations (
            id                  INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id             INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            title               TEXT NOT NULL,
            line_mode           TEXT NOT NULL DEFAULT 'route',
            profile             TEXT NOT NULL DEFAULT 'car',
            data_json           TEXT NOT NULL DEFAULT '{}',
            share_token         TEXT UNIQUE,
            share_password_hash TEXT,
            created_at          TEXT NOT NULL,
            updated_at          TEXT NOT NULL
        );
    SQL);

    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS images (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            presentation_id INTEGER NOT NULL REFERENCES presentations(id) ON DELETE CASCADE,
            user_id         INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            filename        TEXT NOT NULL,
            lat             REAL,
            lng             REAL,
            taken_at        TEXT,
            created_at      TEXT NOT NULL
        );
    SQL);

    // Nachträgliche Spalten (SQLite: ADD COLUMN wirft, wenn schon da)
    foreach (['is_admin INTEGER NOT NULL DEFAULT 0', 'blocked INTEGER NOT NULL DEFAULT 0',
              'totp_secret TEXT', 'totp_recovery_json TEXT',
              "lang TEXT NOT NULL DEFAULT 'de'",
              'is_dpo INTEGER NOT NULL DEFAULT 0',
              // Anmelde-Historie: last_login_at = aktuelle Sitzung, prev_login_at =
              // die davor. Dem Nutzer wird prev_login_at als „letzte Anmeldung"
              // gezeigt (Hinweis auf fremden Zugriff). Nur Zeitstempel, keine IP.
              'last_login_at TEXT', 'prev_login_at TEXT',
              // Optionaler Benutzername: Anmeldung per Name ODER E-Mail. Nullable
              // (Bestandskonten haben keinen); Eindeutigkeit über den Index unten.
              'username TEXT'] as $col) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN $col");
        } catch (PDOException $e) {
            // Spalte existiert bereits — ok
        }
    }
    // Benutzername case-insensitiv eindeutig (NULLs sind in SQLite verschieden →
    // beliebig viele Konten ohne Namen erlaubt).
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username ON users(username COLLATE NOCASE)');
    // reports: optionale Melder-Angaben (E-Mail für Rückfragen, Kategorie)
    foreach (['reporter_email TEXT', 'category TEXT'] as $col) {
        try {
            $pdo->exec("ALTER TABLE reports ADD COLUMN $col");
        } catch (PDOException $e) {
            // Spalte existiert bereits — ok (oder reports noch nicht da → unten erstellt)
        }
    }
    // images: Quell-Href des Cloud-Imports (für Dedup beim erneuten Einlesen —
    // so legt ein Rescan bereits importierte Dateien nicht doppelt an).
    try {
        $pdo->exec('ALTER TABLE images ADD COLUMN source_href TEXT');
    } catch (PDOException $e) {
        // Spalte existiert bereits — ok
    }
    // webdav_connections: auto_poll — läuft der Cron (alle 5 Min) auf dieser
    // Verbindung? Neue Verbindungen: Standard AUS (0). Bestandsverbindungen
    // liefen bisher automatisch → beim Hinzufügen der Spalte einmalig auf 1
    // setzen, damit sich ihr Verhalten nicht ändert.
    try {
        $pdo->exec('ALTER TABLE webdav_connections ADD COLUMN auto_poll INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('UPDATE webdav_connections SET auto_poll = 1');
    } catch (PDOException $e) {
        // Spalte existiert bereits oder Tabelle noch nicht da — ok
    }
    // live_shares: Pause-Flag (bestehende DBs; frische bekommen es im CREATE)
    try {
        $pdo->exec('ALTER TABLE live_shares ADD COLUMN paused INTEGER NOT NULL DEFAULT 0');
    } catch (PDOException $e) {
        // Spalte existiert bereits oder Tabelle noch nicht da — ok
    }
    // live_shares: Schreib-Secret für den nativen Upload-Dienst (App). Nur der
    // SHA-256-Hash; der Klartext wird beim Start einmalig zurückgegeben.
    try {
        $pdo->exec('ALTER TABLE live_shares ADD COLUMN upload_secret TEXT');
    } catch (PDOException $e) {
        // Spalte existiert bereits oder Tabelle noch nicht da — ok
    }
    // live_shares: Strecken-Aufzeichnung (opt-in beim Start). recording = 1 →
    // jede gemeldete Position wird zusätzlich in live_track_points abgelegt;
    // track_points zählt die abgelegten Punkte (Obergrenze + Anzeige ohne COUNT).
    try {
        $pdo->exec('ALTER TABLE live_shares ADD COLUMN recording INTEGER NOT NULL DEFAULT 0');
    } catch (PDOException $e) {
        // Spalte existiert bereits oder Tabelle noch nicht da — ok
    }
    try {
        $pdo->exec('ALTER TABLE live_shares ADD COLUMN track_points INTEGER NOT NULL DEFAULT 0');
    } catch (PDOException $e) {
        // Spalte existiert bereits oder Tabelle noch nicht da — ok
    }
    // live_shares: letzter AUFGEZEICHNETER Punkt (Referenz für die Ausreißer-
    // Glättung — unabhängig von last_* der Live-Anzeige, damit ein verworfener
    // Fix die Folgepunkte nicht mitreißt).
    foreach (['rec_last_lat REAL', 'rec_last_lng REAL', 'rec_last_at TEXT'] as $col) {
        try {
            $pdo->exec('ALTER TABLE live_shares ADD COLUMN ' . $col);
        } catch (PDOException $e) {
            // Spalte existiert bereits oder Tabelle noch nicht da — ok
        }
    }

    // Audit-Log: protokolliert Admin-Zugriffe auf fremde Inhalte (wer,
    // wann, was) — Beleg für anlassbezogene statt wahlloser Einsicht.
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS audit_log (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id        INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            action          TEXT NOT NULL,
            target_user_id  INTEGER,
            target_pres_id  INTEGER,
            detail          TEXT,
            created_at      TEXT NOT NULL
        );
    SQL);
    // Manipulationsschutz: Hash-Kette. Jeder Eintrag trägt prev_hash (Hash des
    // vorigen Eintrags) und entry_hash (SHA-256 über prev_hash + eigene Felder).
    // Wird eine Zeile nachträglich geändert oder gelöscht, bricht die Kette und
    // tl_audit_verify() meldet es. Altbestände (vor dieser Migration) haben NULL
    // und bilden die „Vor-Ketten-Ära"; die Kette beginnt beim ersten neuen Eintrag.
    foreach (['prev_hash TEXT', 'entry_hash TEXT'] as $col) {
        try {
            $pdo->exec("ALTER TABLE audit_log ADD COLUMN $col");
        } catch (PDOException $e) {
            // Spalte existiert bereits — ok
        }
    }

    // Globale Einstellungen (Key/Value), u. a. Registrierungsmodus
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS app_settings (
            key   TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
    SQL);

    // Einmal-Einladungen für den Registrierungsmodus "invite"
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS invites (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            token      TEXT UNIQUE NOT NULL,
            note       TEXT,
            created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            used_by    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL,
            used_at    TEXT
        );
    SQL);

    // Inhalts-Meldungen aus der öffentlichen Ansicht (Notice-and-Takedown)
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS reports (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            presentation_id INTEGER NOT NULL REFERENCES presentations(id) ON DELETE CASCADE,
            reason          TEXT NOT NULL,
            reporter_email  TEXT,
            category        TEXT,
            status          TEXT NOT NULL DEFAULT 'open',
            created_at      TEXT NOT NULL
        );
    SQL);

    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS rate_limits (
            key           TEXT PRIMARY KEY,
            fails         INTEGER NOT NULL DEFAULT 0,
            window_start  INTEGER NOT NULL,
            blocked_until INTEGER
        );
    SQL);

    // Passwort-Zurücksetzen: Einmal-Token (nur als SHA-256-Hash gespeichert,
    // damit ein DB-Leck keine Resets erlaubt), kurze Gültigkeit, einmalig.
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS password_resets (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            token_hash TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            used_at    TEXT,
            created_at TEXT NOT NULL
        );
    SQL);

    // „Eingeloggt bleiben": langlebiges Login-Token (30 Tage). Im Cookie liegt
    // der Klartext, hier nur dessen SHA-256-Hash (wie bei password_resets).
    // Beim Abmelden wird die Zeile gelöscht → lokal nichts Verwaistes.
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS remember_tokens (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            token_hash TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL
        );
    SQL);
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_remember_token_hash ON remember_tokens(token_hash)');

    // Live-Standort-Teilen: pro Sitzung ein unerratbarer Token (wie
    // share_token), ein öffentlicher Link zeigt die zuletzt gemeldete
    // Position. Bewusst NUR die letzte Position pro Zeile — keine
    // Bewegungshistorie auf dem Server. Pflicht-Ablauf (expires_at),
    // jederzeit abschaltbar (active = 0).
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS live_shares (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            token         TEXT UNIQUE NOT NULL,
            upload_secret TEXT,
            label         TEXT,
            last_lat   REAL,
            last_lng   REAL,
            last_acc   REAL,
            last_at    TEXT,
            expires_at TEXT NOT NULL,
            active       INTEGER NOT NULL DEFAULT 1,
            paused       INTEGER NOT NULL DEFAULT 0,
            recording    INTEGER NOT NULL DEFAULT 0,
            track_points INTEGER NOT NULL DEFAULT 0,
            rec_last_lat REAL,
            rec_last_lng REAL,
            rec_last_at  TEXT,
            created_at TEXT NOT NULL
        );
    SQL);

    // Aufgezeichnete Streckenpunkte einer live_shares-Sitzung (nur wenn
    // recording = 1). Hängen per CASCADE an der Freigabe: endet/verschwindet
    // die Freigabe, verschwindet auch die Spur (keine dauerhafte Bewegungs-
    // historie über die Teilen-Sitzung hinaus).
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS live_track_points (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            share_id INTEGER NOT NULL REFERENCES live_shares(id) ON DELETE CASCADE,
            lat      REAL NOT NULL,
            lng      REAL NOT NULL,
            acc      REAL,
            at       TEXT NOT NULL
        );
    SQL);
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_track_points_share ON live_track_points(share_id, id)');

    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS webdav_connections (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id         INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            presentation_id INTEGER NOT NULL REFERENCES presentations(id) ON DELETE CASCADE,
            url             TEXT NOT NULL,
            username        TEXT NOT NULL,
            secret_cipher   BLOB NOT NULL,
            secret_nonce    BLOB NOT NULL,
            active          INTEGER NOT NULL DEFAULT 1,
            last_poll_at    TEXT,
            last_error      TEXT,
            seen_files_json TEXT NOT NULL DEFAULT '[]',
            created_at      TEXT NOT NULL
        );
    SQL);
}
