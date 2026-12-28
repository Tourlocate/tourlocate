<?php
// Gemeinsame Basis für alle API-Endpunkte und Seiten:
// Session-Start, JSON-Helfer, CSRF-Schutz, Login-Guard.

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/i18n.php'; // tl_lang(), L('de','en') für alle Seiten

function tl_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Sessions im persistenten Datenverzeichnis ablegen (nicht im flüchtigen
    // Container-/tmp). Sonst sind nach jedem Redeploy alle Sitzungen weg und
    // der CSRF-Token in einem offenen Tab passt nicht mehr → „Ungültiges
    // CSRF-Token" bis zum Neuladen. Scheitert das Anlegen, bleibt der
    // PHP-Standardpfad (funktioniert, nur eben nicht persistent).
    $sdir = tl_data_dir() . '/sessions';
    if (is_dir($sdir) || @mkdir($sdir, 0700, true)) {
        session_save_path($sdir);
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (bool) tl_config()['cookie_secure'],
        'path'     => '/',
    ]);
    session_start();
}

// ---- JSON-Antworten -------------------------------------------------

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $message], $status);
}

// Liest den Request-Body: JSON-Body ODER klassisches POST-Formular.
function read_input(): array
{
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ctype, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: 'null', true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        json_error('Nur POST erlaubt.', 405);
    }
}

// ---- CSRF -----------------------------------------------------------

function csrf_token(): string
{
    tl_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function require_csrf(array $input): void
{
    tl_session_start();
    $sent = $input['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string) $sent)) {
        json_error('Ungültiges oder fehlendes CSRF-Token.', 403);
    }
}

// ---- Authentifizierung ---------------------------------------------

function current_user_id(): ?int
{
    tl_session_start();
    if (isset($_SESSION['uid'])) {
        return (int) $_SESSION['uid'];
    }
    // Kein aktiver Login → „Eingeloggt bleiben"-Cookie prüfen (Auto-Login).
    return remember_try_login();
}

function require_login(): int
{
    $uid = current_user_id();
    if ($uid === null) {
        json_error('Nicht angemeldet.', 401);
    }
    // Gesperrte Konten sofort aussperren (auch mit noch aktiver Session)
    $st = db()->prepare('SELECT blocked FROM users WHERE id = ?');
    $st->execute([$uid]);
    $blocked = $st->fetchColumn();
    if ($blocked === false || (int) $blocked === 1) {
        logout_user();
        json_error('Dieses Konto ist gesperrt.', 403);
    }
    return $uid;
}

// Admin-Guard: wie require_login, zusätzlich is_admin-Pflicht. Die
// eigentliche Admin-Prüfung lebt nur in is_admin_user() (eine Stelle für
// die sicherheitskritische Logik).
function require_admin(): int
{
    $uid = require_login();
    if (!is_admin_user($uid)) {
        json_error('Keine Berechtigung.', 403);
    }
    return $uid;
}

function is_admin_user(?int $uid): bool
{
    if ($uid === null) {
        return false;
    }
    $st = db()->prepare('SELECT is_admin FROM users WHERE id = ?');
    $st->execute([$uid]);
    return (int) $st->fetchColumn() === 1;
}

// Datenschutzbeauftragte/r: darf das Audit-Log NUR LESEN (Aufsicht über das
// Admin-Handeln, Gewaltenteilung). Keine Admin-Rechte.
function is_dpo_user(?int $uid): bool
{
    if ($uid === null) {
        return false;
    }
    try {
        $st = db()->prepare('SELECT is_dpo FROM users WHERE id = ?');
        $st->execute([$uid]);
        return (int) $st->fetchColumn() === 1;
    } catch (Throwable $e) {
        return false; // Spalte evtl. noch nicht migriert
    }
}

// Guard für das Admin-Dashboard im Nur-Lese-Modus: Admin ODER DSB. Der DSB
// (Datenschutzbeauftragte/r) darf alle Übersichten und Einstellungen SEHEN,
// aber nichts ändern — schreibende Aktionen prüfen zusätzlich is_admin_user().
function require_admin_or_dpo(): int
{
    $uid = require_login();
    if (!is_admin_user($uid) && !is_dpo_user($uid)) {
        json_error('Keine Berechtigung.', 403);
    }
    return $uid;
}

// Pfad des externen Append-only-Archivs (zweite Kopie der Kette, JSON-Zeilen).
// Liegt im data/-Verzeichnis (per .htaccess vor Web-Zugriff geschützt). Macht
// nachträgliches Löschen von DB-Zeilen sichtbar, selbst wenn jemand die
// DB-interne Kette komplett neu berechnet — das Archiv ist davon unabhängig.
function tl_audit_archive_path(): string
{
    return tl_data_dir() . '/audit-chain.jsonl';
}

// Kanonische Darstellung der protokollierten Felder (für die Hash-Bildung).
// MUSS in tl_audit() und tl_audit_verify() identisch gebildet werden.
function tl_audit_canon(int $adminId, string $action, ?int $targetUser, ?int $targetPres, string $detail, string $createdAt): string
{
    return implode("\x1f", [
        (string) $adminId, $action,
        (string) ($targetUser ?? ''), (string) ($targetPres ?? ''),
        $detail, $createdAt,
    ]);
}

// Audit-Log-Eintrag (Admin-Zugriffe auf fremde Inhalte / Verwaltung), in eine
// SHA-256-Hash-Kette eingebettet und zusätzlich extern mitgeschrieben.
function tl_audit(int $adminId, string $action, ?int $targetUser = null, ?int $targetPres = null, string $detail = ''): void
{
    $createdAt = now_iso();
    $pdo = db();

    // Read-last + Insert serialisieren, damit nebenläufige Einträge nicht auf
    // denselben prev_hash zweigen (BEGIN IMMEDIATE nimmt die Schreibsperre
    // sofort). Schlägt es fehl (z. B. Aufrufer hat schon eine Transaktion
    // offen), läuft der Insert ohne eigene Transaktion — bei den seltenen,
    // meist seriellen Admin-Aktionen unkritisch.
    $ownTx = false;
    try { $pdo->exec('BEGIN IMMEDIATE'); $ownTx = true; } catch (Throwable $e) { /* evtl. schon in Transaktion */ }

    try {
        $prev = $pdo->query(
            'SELECT entry_hash FROM audit_log WHERE entry_hash IS NOT NULL ORDER BY id DESC LIMIT 1'
        )->fetchColumn();
        $prev = ($prev === false || $prev === null) ? 'GENESIS' : (string) $prev;

        $canon = tl_audit_canon($adminId, $action, $targetUser, $targetPres, $detail, $createdAt);
        $entryHash = hash('sha256', $prev . "\x1e" . $canon);

        $st = $pdo->prepare(
            'INSERT INTO audit_log (admin_id, action, target_user_id, target_pres_id, detail, created_at, prev_hash, entry_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$adminId, $action, $targetUser, $targetPres, $detail, $createdAt, $prev, $entryHash]);
        $id = (int) $pdo->lastInsertId();
        if ($ownTx) { $pdo->exec('COMMIT'); $ownTx = false; }
    } catch (Throwable $e) {
        if ($ownTx) { try { $pdo->exec('ROLLBACK'); } catch (Throwable $e2) {} }
        throw $e;
    }

    // Externes Archiv (nach dem Commit; ein Schreibfehler darf den Eintrag nicht
    // verhindern). Fehlende Tail-Zeilen hier lösen KEINEN Fehlalarm aus — die
    // Kreuzprüfung meldet nur im DB fehlende Archiv-Einträge.
    $line = json_encode([
        'id' => $id, 'admin_id' => $adminId, 'action' => $action,
        'target_user_id' => $targetUser, 'target_pres_id' => $targetPres,
        'detail' => $detail, 'created_at' => $createdAt,
        'prev_hash' => $prev, 'entry_hash' => $entryHash,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($line !== false) {
        @file_put_contents(tl_audit_archive_path(), $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

// Prüft die Unversehrtheit der Hash-Kette. Gibt zurück:
//   ['ok' => true,  'checked' => N]
//   ['ok' => false, 'reason' => 'chain'|'archive', 'brokenId' => int, 'checked' => N]
// 'chain'   = ein DB-Eintrag wurde geändert/entfernt (Kette rechnet nicht auf).
// 'archive' = ein im externen Archiv belegter Eintrag fehlt in der DB.
// 'anchor'  = die Kette widerspricht einem extern verankerten Prüfwert (ein
//             alter Stand wurde nachträglich umgeschrieben; siehe tl_audit_write_anchor).
function tl_audit_verify(): array
{
    $rows = db()->query(
        'SELECT id, admin_id, action, target_user_id, target_pres_id, detail, created_at, prev_hash, entry_hash
           FROM audit_log WHERE entry_hash IS NOT NULL ORDER BY id ASC'
    )->fetchAll();

    $prev = 'GENESIS';
    $checked = 0;
    $dbHashes = [];
    $ordered = []; // entry_hash in Ketten-Reihenfolge (Position 1..N) — für die Anker-Prüfung
    foreach ($rows as $r) {
        $canon = tl_audit_canon(
            (int) $r['admin_id'], (string) $r['action'],
            isset($r['target_user_id']) ? (int) $r['target_user_id'] : null,
            isset($r['target_pres_id']) ? (int) $r['target_pres_id'] : null,
            (string) ($r['detail'] ?? ''), (string) $r['created_at']
        );
        $calc = hash('sha256', $prev . "\x1e" . $canon);
        if (!hash_equals($calc, (string) $r['entry_hash']) || !hash_equals($prev, (string) $r['prev_hash'])) {
            return ['ok' => false, 'reason' => 'chain', 'brokenId' => (int) $r['id'], 'checked' => $checked];
        }
        $prev = (string) $r['entry_hash'];
        $dbHashes[$prev] = true;
        $ordered[] = $prev;
        $checked++;
    }

    // Kreuzvergleich mit dem externen Archiv: jeder dort belegte entry_hash muss
    // in der DB vorhanden sein. Zusätzliche (noch nicht archivierte) DB-Einträge
    // sind erlaubt → kein Fehlalarm bei Schreibaussetzern des Archivs.
    $path = tl_audit_archive_path();
    if (is_file($path) && ($fh = @fopen($path, 'r'))) {
        while (($ln = fgets($fh)) !== false) {
            $ln = trim($ln);
            if ($ln === '') continue;
            $o = json_decode($ln, true);
            if (!is_array($o) || !isset($o['entry_hash'])) continue;
            if (!isset($dbHashes[(string) $o['entry_hash']])) {
                fclose($fh);
                return ['ok' => false, 'reason' => 'archive', 'brokenId' => (int) ($o['id'] ?? 0), 'checked' => $checked];
            }
        }
        fclose($fh);
    }

    // Abgleich mit den externen Ankern: jeder Anker hält fest, dass die Kette zu
    // einem Zeitpunkt N Einträge hatte und an Position N der Hash H stand. Weil
    // die Kette nur wächst, MUSS der heutige N-te Eintrag denselben Hash H haben.
    // Wurde ein alter Eintrag (Position ≤ N) geändert und die Kette neu gerechnet,
    // ändert sich Position N → Widerspruch zum außer Haus liegenden Anker.
    $anchors = tl_audit_anchors_path();
    if (is_file($anchors) && ($fh = @fopen($anchors, 'r'))) {
        while (($ln = fgets($fh)) !== false) {
            $ln = trim($ln);
            if ($ln === '') continue;
            $a = json_decode($ln, true);
            if (!is_array($a) || !isset($a['count'], $a['tail_hash'])) continue;
            $n = (int) $a['count'];
            if ($n < 1) continue;
            if ($n > count($ordered) || !hash_equals((string) $a['tail_hash'], (string) $ordered[$n - 1])) {
                fclose($fh);
                return ['ok' => false, 'reason' => 'anchor', 'brokenId' => $n, 'checked' => $checked,
                        'anchorAt' => (string) ($a['created_at'] ?? '')];
            }
        }
        fclose($fh);
    }

    return ['ok' => true, 'checked' => $checked];
}

// Lokale Anker-Datei (JSON-Zeilen) im data/-Verzeichnis. Nur ein Cache/Spiegel —
// der eigentliche Schutz ist der per Mail außer Haus verschickte Anker.
function tl_audit_anchors_path(): string
{
    return tl_data_dir() . '/audit-anchors.jsonl';
}

// Empfängeradresse für den externen Anker: app_settings → config.php → ENV.
// Leer = kein Mailversand (es wird dann nur die lokale Anker-Datei fortgeschrieben).
function tl_audit_anchor_email(): string
{
    $v = function_exists('tl_setting') ? (string) tl_setting('audit_anchor_email', '') : '';
    if ($v === '') {
        $cfg = function_exists('tl_config') ? tl_config() : [];
        $v = (string) ($cfg['audit_anchor_email'] ?? (getenv('TOURLOCATE_AUDIT_ANCHOR_EMAIL') ?: ''));
    }
    return trim($v);
}

// Externen Anker setzen: aktuellen Ketten-Stand (Anzahl N + Tail-Hash) prüfen,
// in die lokale Anker-Datei schreiben und als „Siegel" zurückgeben. Der Aufrufer
// (Cron) verschickt ihn zusätzlich per Mail an eine außer Haus liegende Adresse.
// Erst prüfen (gegen bereits vorhandene Anker), dann den neuen Anker anhängen.
function tl_audit_write_anchor(): array
{
    $verify = tl_audit_verify();
    $row = db()->query(
        'SELECT COUNT(*) AS c FROM audit_log WHERE entry_hash IS NOT NULL'
    )->fetch();
    $n = (int) ($row['c'] ?? 0);
    $tail = (string) (db()->query(
        'SELECT entry_hash FROM audit_log WHERE entry_hash IS NOT NULL ORDER BY id DESC LIMIT 1'
    )->fetchColumn() ?: 'GENESIS');

    $anchor = [
        'created_at' => now_iso(),
        'count'      => $n,
        'tail_hash'  => $tail,
        'verify_ok'  => (bool) $verify['ok'],
    ];
    $line = json_encode($anchor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($line !== false) {
        @file_put_contents(tl_audit_anchors_path(), $line . "\n", FILE_APPEND | LOCK_EX);
    }
    $anchor['verify'] = $verify; // Vollstatus für den Aufrufer (nicht in der Datei)
    return $anchor;
}

// Anmeldung protokollieren: die bisherige „letzte Anmeldung" nach prev schieben
// und auf jetzt setzen. Dem Nutzer wird später prev_login_at als „letzte
// Anmeldung" angezeigt — ein unerwarteter Zeitpunkt deutet auf Fremdzugriff.
// Feuert pro Sitzung genau einmal (login_user bzw. remember_try_login beim
// Wiederherstellen aus dem Cookie); DB-/Migrationsfehler blockieren den Login nicht.
function tl_record_login(int $uid): void
{
    try {
        db()->prepare(
            'UPDATE users SET prev_login_at = last_login_at, last_login_at = ? WHERE id = ?'
        )->execute([now_iso(), $uid]);
    } catch (Throwable $e) {
        // Spalten evtl. noch nicht migriert / DB nicht verfügbar — ignorieren
    }
}

function login_user(int $uid): void
{
    tl_session_start();
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    tl_record_login($uid);
}

function logout_user(): void
{
    tl_session_start();
    $_SESSION = [];
    session_destroy();
}

// ---- „Eingeloggt bleiben" (persistentes Login per Cookie) -------------
// 30-Tage-Token: im Cookie der Klartext, in der DB nur dessen SHA-256-Hash.
// Ausgegeben bei jedem erfolgreichen Login; gelöscht beim Abmelden.

function remember_issue(int $uid): void
{
    $raw = bin2hex(random_bytes(32));           // 64 Hex-Zeichen
    $expiresTs = time() + 30 * 86400;           // 30 Tage
    // Housekeeping: abgelaufene Tokens entfernen
    db()->prepare('DELETE FROM remember_tokens WHERE expires_at <= ?')->execute([now_iso()]);
    db()->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)'
    )->execute([$uid, hash('sha256', $raw), gmdate('Y-m-d\TH:i:s\Z', $expiresTs), now_iso()]);
    tl_remember_setcookie($raw, $expiresTs);
}

// Prüft das Cookie und stellt bei gültigem Token die Session wieder her.
// Erneuert das Remember-Cookie selbst nicht; einzig session_regenerate_id
// (Fixation-Härtung) sendet einen Header — das ist in current_user_id()
// unkritisch, weil dort immer noch kein Output gestartet ist. Gibt die
// User-ID zurück oder null.
function remember_try_login(): ?int
{
    $raw = $_COOKIE['tl_remember'] ?? '';
    if (!is_string($raw) || !preg_match('/^[a-f0-9]{64}$/', $raw)) {
        return null;
    }
    $hash = hash('sha256', $raw);
    $st = db()->prepare('SELECT user_id, expires_at FROM remember_tokens WHERE token_hash = ?');
    $st->execute([$hash]);
    $row = $st->fetch();
    if (!$row || strcmp((string) $row['expires_at'], now_iso()) <= 0) {
        return null; // unbekannt oder abgelaufen
    }
    $uid = (int) $row['user_id'];
    // Gesperrte Konten NICHT automatisch anmelden.
    $chk = db()->prepare('SELECT blocked FROM users WHERE id = ?');
    $chk->execute([$uid]);
    $blocked = $chk->fetchColumn();
    if ($blocked === false || (int) $blocked === 1) {
        return null;
    }
    // Session-Fixation-Härtung: beim Übergang anonym → angemeldet eine
    // frische Session-ID ziehen (sendet einen Set-Cookie-Header — läuft
    // hier immer vor jeglichem Output, daher unproblematisch).
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid; // Session wiederherstellen
    tl_record_login($uid);   // auch die Cookie-Wiederanmeldung ist eine Anmeldung
    return $uid;
}

// Beim Abmelden: Token löschen (DB) + Cookie entfernen → nichts bleibt zurück.
function remember_clear(): void
{
    $raw = $_COOKIE['tl_remember'] ?? '';
    if (is_string($raw) && preg_match('/^[a-f0-9]{64}$/', $raw)) {
        db()->prepare('DELETE FROM remember_tokens WHERE token_hash = ?')
            ->execute([hash('sha256', $raw)]);
    }
    tl_remember_setcookie('', time() - 3600);
    unset($_COOKIE['tl_remember']);
}

function tl_remember_setcookie(string $raw, int $expiresTs): void
{
    setcookie('tl_remember', $raw, [
        'expires'  => $expiresTs,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (bool) tl_config()['cookie_secure'],
    ]);
}

function now_iso(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

// ---- Globale Einstellungen (app_settings) ---------------------------

function tl_setting(string $key, ?string $default = null): ?string
{
    $st = db()->prepare('SELECT value FROM app_settings WHERE key = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string) $v;
}

function tl_setting_set(string $key, string $value): void
{
    db()->prepare(
        'INSERT INTO app_settings (key, value) VALUES (?, ?)
         ON CONFLICT(key) DO UPDATE SET value = ?'
    )->execute([$key, $value, $value]);
}

// ---- Dienste/Integrationen (Phase 0) --------------------------------
// Admin-konfigurierbare Integrationen (app_settings → persistentes Volume,
// überleben Deploys). Wird in editor.php an die JS-Karte durchgereicht
// (window.TL_EDITOR.integrations). Jeder Betreiber muss selbst prüfen, ob die
// jeweilige Datenquelle/Lizenz zu seiner Nutzung passt (Hinweis im Admin-UI).
function tl_integration_bool(string $key, bool $default): bool
{
    $v = tl_setting($key, null);
    return $v === null ? $default : ($v === '1');
}

function tl_integrations(): array
{
    // Mapillary: Token NUR ausliefern, wenn aktiviert (sonst gar nicht im
    // Client sichtbar). Token ist ein read-only Client-Token (wie bei osmapp),
    // liegt aber nur im Editor (angemeldete Nutzer), nicht in der Nur-Ansicht.
    $mapillary = tl_integration_bool('integ_mapillary', false);
    // Routing: engine '' = FOSSGIS-OSRM-Standard (unverändert), 'none' = aus.
    // GraphHopper-Key nur ausliefern, wenn diese Engine aktiv ist (begrenzt die
    // Client-Sichtbarkeit; für echte Geheimhaltung ist ein Proxy nötig, s. P1).
    $rEngine = (string) tl_setting('routing_engine', '');
    if (!in_array($rEngine, ['', 'osrm', 'graphhopper', 'valhalla', 'brouter', 'none'], true)) {
        $rEngine = '';
    }
    $rProxy = tl_integration_bool('integ_routing_proxy', false);
    // P3 (Hybrid) — Abdeckungs-Bbox (nur gültig, wenn alle 4 Werte numerisch) +
    // Fallback-Engine für Abschnitte außerhalb der Abdeckung. Fallback nutzt
    // KEINEN Proxy; ein GraphHopper-Fallback-Key läge daher im Client (wie der
    // nicht-proxied Primär-Key) — üblicher Fallback ist FOSSGIS-OSRM (key-los).
    $cn = tl_setting('routing_cov_n', ''); $cs = tl_setting('routing_cov_s', '');
    $ce = tl_setting('routing_cov_e', ''); $cw = tl_setting('routing_cov_w', '');
    $coverage = (is_numeric($cn) && is_numeric($cs) && is_numeric($ce) && is_numeric($cw))
        ? ['north' => (float) $cn, 'south' => (float) $cs, 'east' => (float) $ce, 'west' => (float) $cw]
        : null;
    $fbEngine = (string) tl_setting('routing_fb_engine', '');
    if (!in_array($fbEngine, ['', 'osrm', 'graphhopper', 'valhalla', 'brouter'], true)) {
        $fbEngine = '';
    }
    // Verhalten bei Fehler/erschöpftem Kontingent: 'straight' (Luftlinie,
    // Standard) oder 'fallback' (über die Fallback-Engine). Die Fallback-Engine
    // wird daher nicht nur fürs Hybrid-Routing (coverage) gebraucht, sondern auch
    // für den Fehler-Fallback → auch dann bereitstellen.
    $onError = (string) tl_setting('routing_on_error', 'straight');
    if (!in_array($onError, ['straight', 'fallback'], true)) {
        $onError = 'straight';
    }
    $fallback = ($coverage || $onError === 'fallback') ? [
        'engine' => $fbEngine,
        'url'    => tl_setting('routing_fb_url', ''),
        'key'    => ($fbEngine === 'graphhopper') ? tl_setting('routing_fb_key', '') : '',
        'proxy'  => false,
    ] : null;
    // Blockgröße (max. Wegpunkte pro Anfrage): leer/0 = automatisch je Engine.
    $maxWp = (int) tl_setting('routing_max_waypoints', '0');
    return [
        // Routing-Engine (Server-Version). Ohne Config: FOSSGIS-OSRM-Standard.
        // Key NUR in den Client, wenn GraphHopper UND KEIN Proxy; mit Proxy
        // (app/api/route.php) bleibt der Key serverseitig.
        'routing' => [
            'engine' => $rEngine,
            'url'    => tl_setting('routing_url', ''),
            'proxy'  => $rProxy,
            'key'    => ($rEngine === 'graphhopper' && !$rProxy) ? tl_setting('routing_key', '') : '',
            // P3: null = kein Hybrid; sonst Primär-Engine innerhalb coverage,
            // sonst fallback.
            'coverage' => $coverage,
            'fallback' => $fallback,
            // Effizienz/Kontingent: Bündelung + Fehlerverhalten (Client-seitig
            // in map-core.js ausgewertet). maxWaypoints 0 = automatisch je Engine.
            'maxWaypoints' => $maxWp,
            'onError'      => $onError,
        ],
        // Geocoder (Suche): 'photon' = Komoot-Photon (Autocomplete) ist Standard,
        // 'nominatim' = präzise Adresssuche (Enter). url leer = öffentliche Instanz.
        'geocoder' => [
            'engine' => (static function () {
                // Standard Photon (auch bei leerem/unbekanntem Wert); nur ein
                // ausdrückliches 'nominatim' wählt Nominatim.
                return tl_setting('geocoder_engine', '') === 'nominatim' ? 'nominatim' : 'photon';
            })(),
            'url' => tl_setting('geocoder_url', ''),
        ],
        // Panoramax-Straßenfoto-Overlay im Editor (Standard an; key-los, CC-BY-SA)
        'panoramax' => tl_integration_bool('integ_panoramax', true),
        // Overpass „Orte in der Nähe" (opt-in). Endpunkt admin-konfigurierbar,
        // Default die öffentliche Instanz (oft überlastet → eigener empfohlen).
        'overpass' => [
            'enabled' => tl_integration_bool('integ_overpass', false),
            'url'     => tl_setting('integ_overpass_url', ''),
            // Geordnete Endpunkt-Liste (Failover-Abfolge, erster = bevorzugt),
            // admin-editierbar & transparent. Leer → Rückfall: alter Einzel-
            // Endpunkt (falls gesetzt) zuerst, dann die eingebauten EU-Instanzen.
            'endpoints' => (static function () {
                $defaults = [
                    'https://overpass.private.coffee/api/interpreter',
                    'https://overpass-api.de/api/interpreter',
                ];
                $raw = (string) tl_setting('overpass_endpoints', '');
                $eps = array_values(array_filter(
                    array_map('trim', preg_split('/\r?\n/', $raw)),
                    static fn ($u) => $u !== '' && stripos($u, 'https://') === 0
                ));
                if ($eps) {
                    return array_values(array_unique($eps));
                }
                $single = trim((string) tl_setting('integ_overpass_url', ''));
                return array_values(array_unique(array_merge(
                    ($single !== '' && stripos($single, 'https://') === 0) ? [$single] : [],
                    $defaults
                )));
            })(),
            // Max. Treffer pro Suche (Overpass-Ausgabegrenze). Höher findet mehr
            // (Marker werden geclustert); leer/0 = Default 500.
            'limit'   => (static function () {
                $n = (int) tl_setting('overpass_limit', '0');
                return ($n >= 1) ? $n : 500;
            })(),
        ],
        // Mapillary-Overlay (token-pflichtig, opt-in, nur live)
        'mapillary' => [
            'enabled' => $mapillary,
            'token'   => $mapillary ? tl_setting('integ_mapillary_token', '') : '',
        ],
        // Welche optionalen Basiskarten-Layer der Editor anbietet (OSM immer)
        'layers' => [
            'OSM'      => true,
            'Topo'     => tl_integration_bool('integ_layer_topo', true),
            'Satellit' => tl_integration_bool('integ_layer_satellite', true),
            // Eigene Basiskarten (andockbar): je Zeile „Name | URL | Attribution
            // [| maxZoom]". Nur https-URLs mit {z}/{x}/{y}-Platzhaltern.
            'custom'   => (static function () {
                $out = [];
                foreach (preg_split('/\r?\n/', (string) tl_setting('layers_custom', '')) as $line) {
                    $p = array_map('trim', explode('|', $line));
                    $name = $p[0] ?? ''; $url = $p[1] ?? '';
                    if ($name === '' || $url === '') { continue; }
                    if (stripos($url, 'https://') !== 0) { continue; }
                    if (strpos($url, '{z}') === false || strpos($url, '{x}') === false || strpos($url, '{y}') === false) { continue; }
                    $out[] = [
                        'name'        => $name, // Gesamtlänge ist api-seitig (layers_custom) begrenzt
                        'url'         => $url,
                        'attribution' => $p[2] ?? '',
                        'maxZoom'     => (isset($p[3]) && is_numeric($p[3])) ? max(1, min(23, (int) $p[3])) : 19,
                    ];
                }
                return $out;
            })(),
        ],
    ];
}

// Registrierungsmodus: open | invite | closed (Standard: open)
function tl_registration_mode(): string
{
    $m = tl_setting('registration_mode', 'open');
    return in_array($m, ['open', 'invite', 'closed'], true) ? $m : 'open';
}

// Obergrenze Bilder pro Präsentation. Admin-konfigurierbar (app_settings,
// im persistenten Volume → überlebt Deploys); fehlt der Wert, gilt der
// config.php-Default (max_images_per_presentation, i. d. R. 500). Begrenzt die
// Hardware-/Speicherauslastung (≈ 200 KB je Bild). Harte Plausibilitätsgrenzen
// gegen Vertipper: mind. 1, höchstens 100000.
function tl_max_images_per_presentation(): int
{
    $cfg = (int) (tl_config()['max_images_per_presentation'] ?? 500);
    $v = tl_setting('max_images_per_presentation', null);
    if ($v === null || !ctype_digit($v)) {
        return $cfg;
    }
    return max(1, min(100000, (int) $v));
}

// Maximale Gesamtdauer einer Standortfreigabe (ab Start), admin-konfigurierbar
// (app_settings); Standard 24 Stunden. Begrenzt das endlose Verlängern.
// Plausible Grenzen: 1 Stunde bis 7 Tage.
function tl_live_max_hours(): int
{
    $v = tl_setting('live_max_hours', null);
    if ($v === null || !ctype_digit($v)) {
        return 24;
    }
    return max(1, min(168, (int) $v));
}

// Feature-Schalter: ist das Standort-TEILEN (Live-Share über einen Link) aktiv?
// Quelle: app_settings('feature_live_location') → config.php → ENV
// TOURLOCATE_FEATURE_LIVE_LOCATION. Default AN. Betrifft NUR das Teilen des
// eigenen Live-Standorts — die reine Standortanzeige auf der eigenen Karte
// (blauer Punkt) bleibt immer verfügbar. „Basisversion" = Schalter AUS.
function tl_feature_live_location(): bool
{
    $isOff = static function (string $v): bool {
        $v = strtolower(trim($v));
        return $v === '0' || $v === 'false' || $v === 'off' || $v === 'no';
    };
    $s = tl_setting('feature_live_location', null);
    if ($s !== null && $s !== '') {
        return !$isOff($s);
    }
    $cfg = tl_config();
    if (isset($cfg['feature_live_location']) && $cfg['feature_live_location'] !== '') {
        return !$isOff((string) $cfg['feature_live_location']);
    }
    $env = getenv('TOURLOCATE_FEATURE_LIVE_LOCATION');
    if ($env !== false && $env !== '') {
        return !$isOff((string) $env);
    }
    return true;
}

// Verzeichnis rekursiv löschen (für Konto-/Inhaltslöschung). Robust gegen
// fehlende Pfade; nutzt kein Shell-Kommando (disable_functions-kompatibel).
function tl_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (@scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? tl_rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

// ---- Startseiten-Modus (nacktes „/") --------------------------------
//
// 'redirect' (Standard): Apache leitet „/" auf /app/ (Login) um.
// 'demo': die statische Demo wird angezeigt (mit Link zur Vollversion).
//
// Als EINZIGE Quelle der Wahrheit dient eine Flag-Datei im Datenverzeichnis:
// Der Apache-Rewrite prüft sie per RewriteCond (-f) und kann so OHNE DB-Zugriff
// und ohne Neustart umschalten (siehe docker/apache-tourlocate.conf). Die
// Datei liegt im persistenten Volume, überlebt also Deploys.
function tl_landing_flag_path(): string
{
    return tl_data_dir() . '/landing-demo.flag';
}
function tl_landing_mode(): string
{
    return is_file(tl_landing_flag_path()) ? 'demo' : 'redirect';
}
function tl_set_landing_mode(string $mode): void
{
    $flag = tl_landing_flag_path();
    if ($mode === 'demo') {
        @touch($flag);
    } else {
        @unlink($flag);
    }
}

// ---- Passwort-Richtlinie --------------------------------------------
//
// Moderne Linie (NIST 800-63B): Länge zählt, nicht erzwungene Zeichen-
// klassen. ALLE Zeichen sind erlaubt (Buchstaben, Ziffern, Leerzeichen,
// Satzzeichen, Umlaute, Emoji …) — bewusst KEINE Vorschrift "muss Groß-
// buchstabe/Ziffer/Sonderzeichen enthalten", die nur zu schwachen Mustern
// und Frust führt. Zusätzlich werden offensichtlich schwache Passwörter
// abgewiesen. Rückgabe: null wenn ok, sonst ein Fehlertext.
function tl_password_problem(string $pw, string $email = ''): ?string
{
    $len = strlen($pw); // Byte-Länge genügt (Unicode erhöht sie nur)
    if ($len < 12) {
        return 'Das Passwort muss mindestens 12 Zeichen lang sein.';
    }
    if ($len > 128) {
        return 'Das Passwort darf höchstens 128 Zeichen lang sein.';
    }

    $lower = strtolower($pw);

    // Häufige / triviale Passwörter (kleine, kuratierte Sperrliste)
    $common = [
        'passwort', 'password', 'passwort123', 'password123',
        '123456789', '1234567890', '12345678', '123456789012',
        'qwertz', 'qwerty', 'qwertzuiop', 'qwertyuiop', 'asdfghjkl',
        'letmein', 'willkommen', 'willkommen1', 'tourlocate',
        'iloveyou', 'admin123', 'administrator', 'geheim123',
    ];
    if (in_array($lower, $common, true)) {
        return 'Dieses Passwort ist zu gebräuchlich — bitte ein anderes wählen.';
    }

    // Nur ein einziges wiederholtes Zeichen (z. B. "aaaaaaaaaaaa")
    if (preg_match('/^(.)\1+$/u', $pw)) {
        return 'Bitte kein Passwort aus nur einem wiederholten Zeichen.';
    }

    // Nicht die E-Mail-Adresse bzw. deren lokaler Teil als Passwort
    if ($email !== '') {
        $local = strtolower(explode('@', $email)[0]);
        if (strlen($local) >= 4 && str_contains($lower, $local)) {
            return 'Das Passwort darf nicht die E-Mail-Adresse enthalten.';
        }
    }

    return null;
}

// Benutzername-Richtlinie: 3–30 Zeichen, nur Buchstaben/Ziffern/._-, Beginn mit
// Buchstabe oder Ziffer, KEIN @ — damit der Login „Name vs. E-Mail" eindeutig
// unterscheiden kann. Rückgabe: null wenn ok, sonst ein Fehlertext.
function tl_username_problem(string $u): ?string
{
    $len = strlen($u);
    if ($len < 3 || $len > 30) {
        return 'Der Benutzername muss 3 bis 30 Zeichen lang sein.';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $u)) {
        return 'Der Benutzername darf nur Buchstaben, Ziffern und . _ - enthalten und muss mit einem Buchstaben oder einer Ziffer beginnen.';
    }
    return null;
}

// Existiert mindestens ein Admin-Konto? Steuert die GUI-Erst-Einrichtung
// (fehlt ein Admin → Einrichtungsmaske statt Login). Fail-safe: im Zweifel true,
// damit die Maske nicht fälschlich jedem gezeigt wird.
function tl_admin_exists(): bool
{
    try {
        return (bool) db()->query('SELECT 1 FROM users WHERE is_admin = 1 LIMIT 1')->fetchColumn();
    } catch (Throwable $e) {
        return true;
    }
}

// UTF-8-sichere Kürzung auf max. $max Zeichen — nutzt mbstring, wenn
// vorhanden, sonst PCRE-Fallback (kein mbstring als Pflicht-Abhängigkeit).
function tl_str_limit(string $s, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $max, 'UTF-8');
    }
    if (preg_match_all('/./us', $s, $m) && count($m[0]) > $max) {
        return implode('', array_slice($m[0], 0, $max));
    }
    return $s;
}
