<?php
// Live-Standort teilen.
//   POST api/live.php?action=start   {label?, ttl?}       → Sitzung starten
//   POST api/live.php?action=ping     {token, lat, lng, acc} → Position melden
//   POST api/live.php?action=stop     {token}              → Teilen beenden
//   GET  api/live.php?action=status                        → eigene aktive Sitzung
//   GET  api/live.php?action=read&t=…                      → öffentl. Position lesen
//
// start/ping/stop/status sind Besitzer-Aktionen (Login + CSRF nötig).
// read ist öffentlich (nur Token) — die Betrachterseite verfolgen.php
// fragt sie im Takt ab. Es wird nur die ZULETZT gemeldete Position
// gespeichert, keine Spur-Historie.

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ratelimit.php';

$action = $_GET['action'] ?? '';

// Feature-Schalter: ist das Standort-Teilen deaktiviert, werden NEUE Freigaben
// und Positions-Updates abgelehnt. stop/status/read bleiben erreichbar, damit
// eine evtl. noch laufende Sitzung sauber beendet werden kann.
if (!tl_feature_live_location() && in_array($action, ['start', 'ping', 'push'], true)) {
    json_error('Das Standort-Teilen ist auf dieser Instanz deaktiviert.', 403);
}

// Erlaubte Ablaufzeiten in Minuten (15 min / 1 h / 8 h)
const TL_LIVE_TTLS = [15, 60, 480];

// Strecken-Aufzeichnung: Punkte werden nur abgelegt, wenn die neue Position
// mind. TL_TRACK_MIN_MOVE_M von der zuletzt gemeldeten entfernt ist ODER
// TL_TRACK_MIN_GAP_S seit der letzten Meldung vergangen sind (hält die Spur
// schlank, wenn man steht). TL_TRACK_MAX_POINTS begrenzt eine Sitzung hart.
const TL_TRACK_MIN_MOVE_M = 5.0;
const TL_TRACK_MIN_GAP_S  = 30;
const TL_TRACK_MAX_POINTS = 50000;

// Ausreißer-Glättung (bewusst konservativ, um KEINE echten Punkte zu verlieren):
//  - Genauigkeits-Gate: Fixes mit gemeldeter Genauigkeit schlechter als
//    TL_TRACK_MAX_ACC_M verwerfen (offensichtlich unsicher).
//  - Sprung-Gate: NUR bei kurzem Abstand zum letzten aufgezeichneten Punkt;
//    impliziert der Fix mehr als TL_TRACK_MAX_SPEED_MS, ist es ein GPS-Ausreißer
//    (Mehrwege-Empfang) → verwerfen.
//  - Lücken-Reset: ist seit dem letzten Punkt mehr als TL_TRACK_GAP_RESET_S
//    vergangen (echte Lücke, z. B. Tunnel / anderer App-Wechsel), NICHT filtern
//    — sonst würde ein legitimer Sprung nach einer Pause fälschlich gelöscht.
const TL_TRACK_MAX_ACC_M    = 50.0;  // m
const TL_TRACK_MAX_SPEED_MS = 55.0;  // m/s ≈ 198 km/h
const TL_TRACK_GAP_RESET_S  = 60;    // s

// Entfernung zweier Punkte in Metern (Haversine) — für die Punkt-Entprellung.
function tl_haversine_m(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

// Einen Streckenpunkt ablegen, falls die Aufzeichnung läuft und der Punkt die
// Entprell-/Glättungs-/Obergrenzen-Kriterien erfüllt. $rec* ist der zuletzt
// AUFGEZEICHNETE Punkt (nicht die Live-Anzeige). Gibt true zurück, wenn
// eingefügt wurde (dann track_points bereits inkrementiert, rec_last_* gesetzt).
function tl_live_record_point(
    int $shareId, int $points,
    $recLat, $recLng, ?string $recAt,
    float $lat, float $lng, ?float $acc
): bool {
    if ($points >= TL_TRACK_MAX_POINTS) {
        return false;
    }
    // Genauigkeits-Gate: offensichtlich unsichere Fixes gar nicht erst ablegen.
    if ($acc !== null && $acc > TL_TRACK_MAX_ACC_M) {
        return false;
    }
    if ($recLat !== null && $recLng !== null) {
        $moved = tl_haversine_m((float) $recLat, (float) $recLng, $lat, $lng);
        $dt    = $recAt !== null ? max(1, time() - strtotime((string) $recAt)) : PHP_INT_MAX;
        // Entprellung: zu nah dran und zu kurz her → nicht doppeln.
        if ($moved < TL_TRACK_MIN_MOVE_M && $dt < TL_TRACK_MIN_GAP_S) {
            return false;
        }
        // Sprung-/Ausreißer-Gate: unplausible Geschwindigkeit bei KURZEM Abstand.
        // Bei langer Lücke (Tunnel/App-Wechsel) bewusst NICHT filtern.
        if ($dt < TL_TRACK_GAP_RESET_S && ($moved / $dt) > TL_TRACK_MAX_SPEED_MS) {
            return false;
        }
    }
    $now = now_iso();
    db()->prepare('INSERT INTO live_track_points (share_id, lat, lng, acc, at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$shareId, $lat, $lng, $acc, $now]);
    db()->prepare('UPDATE live_shares SET track_points = track_points + 1, rec_last_lat = ?, rec_last_lng = ?, rec_last_at = ? WHERE id = ?')
        ->execute([$lat, $lng, $now, $shareId]);
    return true;
}

// Liefert den Zustand einer Zeile als öffentlich unbedenkliches Array
// (keine user_id, keine internen Felder).
function live_public(array $row): array
{
    $expired = $row['expires_at'] <= now_iso();
    $active  = ((int) $row['active'] === 1) && !$expired;
    $paused  = $active && (int) ($row['paused'] ?? 0) === 1;
    $recording = $active && (int) ($row['recording'] ?? 0) === 1;
    $out = ['ok' => true, 'active' => $active, 'expired' => $expired, 'paused' => $paused, 'recording' => $recording];
    if ($active && $row['last_at'] !== null) {
        $out['lat'] = (float) $row['last_lat'];
        $out['lng'] = (float) $row['last_lng'];
        $out['acc'] = $row['last_acc'] !== null ? (float) $row['last_acc'] : null;
        $out['at']  = $row['last_at'];
    }
    if ($row['label'] !== null && $row['label'] !== '') {
        $out['label'] = $row['label'];
    }
    return $out;
}

// ---- Öffentlich: Position lesen -------------------------------------
if ($action === 'read') {
    $token = (string) ($_GET['t'] ?? '');

    // Token-Raten drosseln: NICHT jeden Lesezugriff (legitimes Polling),
    // sondern nur fehlschlagende (unbekannte) Token pro IP.
    $ipKey = 'live-read:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    $st = db()->prepare('SELECT label, last_lat, last_lng, last_acc, last_at, expires_at, active, paused, recording FROM live_shares WHERE token = ?');
    $st->execute([$token]);
    $row = $st->fetch();
    if (!$row) {
        tl_rate_fail($ipKey, 30); // viele unbekannte Token von einer IP = Raten
        json_error('Link nicht gefunden.', 404);
    }
    json_out(live_public($row));
}

// ---- Öffentlich: aufgezeichnete Spur inkrementell lesen -------------
// Nur wenn die Freigabe AKTIV ist und der Teilende das Aufzeichnen aktiviert
// hat (dann ist die wachsende Spur Teil des bewusst Geteilten). ?after=<id>
// liefert nur neue Punkte → der Betrachter hängt sie an die Linie an.
if ($action === 'trail') {
    $token = (string) ($_GET['t'] ?? '');
    $after = (int) ($_GET['after'] ?? 0);

    $ipKey = 'live-read:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    $st = db()->prepare('SELECT id, active, expires_at, recording FROM live_shares WHERE token = ?');
    $st->execute([$token]);
    $row = $st->fetch();
    if (!$row) {
        tl_rate_fail($ipKey, 30);
        json_error('Link nicht gefunden.', 404);
    }
    $active = ((int) $row['active'] === 1) && $row['expires_at'] > now_iso();
    if (!$active || (int) $row['recording'] !== 1) {
        json_out(['ok' => true, 'recording' => false, 'points' => [], 'maxId' => $after]);
    }
    $ps = db()->prepare('SELECT id, lat, lng FROM live_track_points WHERE share_id = ? AND id > ? ORDER BY id LIMIT 5000');
    $ps->execute([(int) $row['id'], $after]);
    $maxId = $after;
    $out = [];
    foreach ($ps->fetchAll() as $p) {
        $out[] = ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng']];
        if ((int) $p['id'] > $maxId) {
            $maxId = (int) $p['id'];
        }
    }
    json_out(['ok' => true, 'recording' => true, 'points' => $out, 'maxId' => $maxId]);
}

// Positions-Upload vom NATIVEN Dienst der App (läuft außerhalb der WebView,
// hat also keine Session/Cookie). Authentifiziert per Token + Secret.
if ($action === 'push') {
    $input  = read_input();
    $token  = (string) ($input['token'] ?? '');
    $secret = (string) ($input['secret'] ?? '');
    $lat = $input['lat'] ?? null;
    $lng = $input['lng'] ?? null;
    $acc = $input['acc'] ?? null;

    // Fehlversuche pro IP drosseln (Token+Secret sind unerratbar; Vorsorge).
    $ipKey = 'live-push:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    if (!is_numeric($lat) || !is_numeric($lng)
        || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180
        || !preg_match('/^[a-f0-9]{64}$/', $secret)) {
        tl_rate_fail($ipKey, 60);
        json_error('Ungültige Anfrage.', 400);
    }
    $acc = is_numeric($acc) ? max(0.0, (float) $acc) : null;

    $st = db()->prepare('SELECT id, upload_secret, active, expires_at, recording, track_points, rec_last_lat, rec_last_lng, rec_last_at FROM live_shares WHERE token = ?');
    $st->execute([$token]);
    $row = $st->fetch();

    $secretOk = $row && $row['upload_secret'] !== null
        && hash_equals((string) $row['upload_secret'], hash('sha256', $secret));
    if (!$secretOk) {
        tl_rate_fail($ipKey, 60);
        json_error('Nicht autorisiert.', 403);
    }
    // Secret stimmt → Sitzung noch aktiv? (abgelaufen/beendet ist KEIN Fehler,
    // der Dienst soll sich dann sauber beenden.)
    if ((int) $row['active'] !== 1 || $row['expires_at'] <= now_iso()) {
        json_out(['ok' => true, 'active' => false]);
    }
    // Aufzeichnung: VOR dem Update den Streckenpunkt anhand der bisherigen
    // Position entprellen (sonst wäre prev == aktuell).
    if ((int) $row['recording'] === 1) {
        tl_live_record_point((int) $row['id'], (int) $row['track_points'],
            $row['rec_last_lat'], $row['rec_last_lng'], $row['rec_last_at'],
            (float) $lat, (float) $lng, $acc);
    }
    db()->prepare(
        'UPDATE live_shares SET last_lat = ?, last_lng = ?, last_acc = ?, last_at = ? WHERE token = ?'
    )->execute([(float) $lat, (float) $lng, $acc, now_iso(), $token]);
    json_out(['ok' => true, 'active' => true]);
}

// ---- Ab hier: Besitzer-Aktionen -------------------------------------
$uid = require_login();

if ($action === 'status') {
    $st = db()->prepare(
        'SELECT token, label, expires_at, paused, recording, track_points FROM live_shares
          WHERE user_id = ? AND active = 1 AND expires_at > ?
          ORDER BY id DESC LIMIT 1'
    );
    $st->execute([$uid, now_iso()]);
    $row = $st->fetch();
    json_out([
        'ok'    => true,
        'share' => $row ? [
            'token'     => $row['token'],
            'label'     => $row['label'],
            'expiresAt' => $row['expires_at'],
            'paused'    => (int) $row['paused'] === 1,
            'recording' => (int) $row['recording'] === 1,
            'points'    => (int) $row['track_points'],
        ] : null,
    ]);
}

// Aufgezeichnete Spur einer EIGENEN Sitzung lesen — als JSON (für die Anzeige)
// oder als GPX-Download (?format=gpx). Funktioniert auch nach dem Beenden der
// Sitzung, solange die Punkte noch nicht aufgeräumt wurden.
if ($action === 'track') {
    $token = (string) ($_GET['t'] ?? '');
    $st = db()->prepare('SELECT id, label FROM live_shares WHERE token = ? AND user_id = ?');
    $st->execute([$token, $uid]);
    $row = $st->fetch();
    if (!$row) {
        json_error('Aufzeichnung nicht gefunden.', 404);
    }
    $ps = db()->prepare('SELECT lat, lng, acc, at FROM live_track_points WHERE share_id = ? ORDER BY id');
    $ps->execute([(int) $row['id']]);
    $pts = $ps->fetchAll();

    // Gesamtstrecke (km) aus den Punkten
    $km = 0.0;
    for ($i = 1; $i < count($pts); $i++) {
        $km += tl_haversine_m(
            (float) $pts[$i - 1]['lat'], (float) $pts[$i - 1]['lng'],
            (float) $pts[$i]['lat'], (float) $pts[$i]['lng']
        ) / 1000.0;
    }

    if (($_GET['format'] ?? '') === 'gpx') {
        // Komoot-kompatibles GPX: die Spur als <trk> mit Zeitstempeln, Start-
        // und Endpunkt zusätzlich als <wpt> (der GPX-Import in Tourlocate legt
        // daraus Start-/End-Station an und setzt die Spur als Verbindung fest).
        $name = $row['label'] !== null && $row['label'] !== '' ? (string) $row['label'] : 'Tourlocate';
        $esc  = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $gpx  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
              . '<gpx version="1.1" creator="Tourlocate" xmlns="http://www.topografix.com/GPX/1/1">' . "\n";
        if ($pts) {
            $first = $pts[0];
            $last  = $pts[count($pts) - 1];
            $gpx .= '  <wpt lat="' . (float) $first['lat'] . '" lon="' . (float) $first['lng'] . '">'
                  . '<time>' . $esc((string) $first['at']) . '</time><name>Start</name></wpt>' . "\n";
            $gpx .= '  <wpt lat="' . (float) $last['lat'] . '" lon="' . (float) $last['lng'] . '">'
                  . '<time>' . $esc((string) $last['at']) . '</time><name>Ziel</name></wpt>' . "\n";
            $gpx .= '  <trk>' . "\n    <name>" . $esc($name) . "</name>\n    <trkseg>\n";
            foreach ($pts as $p) {
                $gpx .= '      <trkpt lat="' . (float) $p['lat'] . '" lon="' . (float) $p['lng'] . '">'
                      . '<time>' . $esc((string) $p['at']) . '</time></trkpt>' . "\n";
            }
            $gpx .= "    </trkseg>\n  </trk>\n";
        }
        $gpx .= '</gpx>' . "\n";
        header('Content-Type: application/gpx+xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="tourlocate-strecke-' . gmdate('Y-m-d') . '.gpx"');
        echo $gpx;
        exit;
    }

    json_out([
        'ok'     => true,
        'label'  => $row['label'],
        'count'  => count($pts),
        'km'     => round($km, 2),
        'points' => array_map(static fn($p) => [
            'lat' => (float) $p['lat'], 'lng' => (float) $p['lng'],
            'acc' => $p['acc'] !== null ? (float) $p['acc'] : null, 'at' => $p['at'],
        ], $pts),
    ]);
}

require_post();
$input = read_input();
require_csrf($input);

switch ($action) {
    case 'start': {
        $pdo = db();
        $replace = !empty($input['replace']);

        // Läuft schon eine aktive Sitzung dieses Kontos (evtl. von einem ANDEREN
        // Gerät gestartet)? Dann NICHT ungefragt übernehmen, sondern zurückmelden
        // — der Client fragt den Nutzer (anzeigen / stoppen / übernehmen). Erst
        // mit ausdrücklichem replace wird die bestehende Sitzung ersetzt.
        $exSt = $pdo->prepare(
            'SELECT token, label, expires_at FROM live_shares
              WHERE user_id = ? AND active = 1 AND expires_at > ?
              ORDER BY id DESC LIMIT 1'
        );
        $exSt->execute([$uid, now_iso()]);
        $existing = $exSt->fetch();
        if ($existing && !$replace) {
            json_out(['ok' => true, 'existing' => true, 'session' => [
                'token'     => $existing['token'],
                'label'     => $existing['label'],
                'expiresAt' => $existing['expires_at'],
            ]]);
        }

        $label = tl_str_limit(trim((string) ($input['label'] ?? '')), 80);
        $ttl   = (int) ($input['ttl'] ?? 60);
        if (!in_array($ttl, TL_LIVE_TTLS, true)) {
            $ttl = 60;
        }
        // Gesamt-Obergrenze (admin-konfigurierbar) auch schon beim Start wahren
        // — falls das Maximum unter der größten Start-Dauer (8 h) liegt.
        $ttl = min($ttl, tl_live_max_hours() * 60);
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + $ttl * 60);

        // Frühere Sitzungen desselben Nutzers beenden — eine neue Sitzung
        // macht alte Links sofort ungültig (Datenschutz).
        $pdo->prepare('UPDATE live_shares SET active = 0 WHERE user_id = ? AND active = 1')
            ->execute([$uid]);

        // Gelegentliches Aufräumen längst abgelaufener Zeilen (~5 %),
        // damit die Tabelle nicht unbegrenzt wächst.
        if (random_int(1, 20) === 1) {
            $pdo->prepare('DELETE FROM live_shares WHERE expires_at < ?')
                ->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 86400)]);
        }

        $token = bin2hex(random_bytes(16));
        // Strecken-Aufzeichnung ist opt-in pro Sitzung (Haken im Dashboard).
        $recording = !empty($input['record']) ? 1 : 0;
        // Schreib-Secret für den nativen Upload-Dienst (App): unerratbare
        // Berechtigung, Position zu dieser Sitzung zu melden — OHNE Login/Cookie.
        // Nur der Hash wird gespeichert; der Klartext geht einmalig an den
        // Besitzer zurück und wird dort vom nativen Dienst gehalten.
        $uploadSecret = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO live_shares (user_id, token, upload_secret, label, expires_at, active, recording, created_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
        )->execute([$uid, $token, hash('sha256', $uploadSecret), $label !== '' ? $label : null, $expires, $recording, now_iso()]);

        json_out(['ok' => true, 'token' => $token, 'uploadSecret' => $uploadSecret,
                  'label' => $label, 'expiresAt' => $expires, 'recording' => $recording === 1]);
    }

    case 'ping': {
        $token = (string) ($input['token'] ?? '');
        $lat = $input['lat'] ?? null;
        $lng = $input['lng'] ?? null;
        $acc = $input['acc'] ?? null;

        if (!is_numeric($lat) || !is_numeric($lng)
            || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            json_error('Ungültige Koordinaten.', 400);
        }
        $acc = is_numeric($acc) ? max(0.0, (float) $acc) : null;

        // Eigene, aktive, nicht abgelaufene Sitzung holen (inkl. bisheriger
        // Position für die Aufzeichnungs-Entprellung).
        $sel = db()->prepare(
            'SELECT id, recording, track_points, rec_last_lat, rec_last_lng, rec_last_at FROM live_shares
              WHERE token = ? AND user_id = ? AND active = 1 AND expires_at > ?'
        );
        $sel->execute([$token, $uid, now_iso()]);
        $row = $sel->fetch();
        if (!$row) {
            // Keine passende Sitzung → abgelaufen/beendet/fremd.
            json_out(['ok' => true, 'active' => false]);
        }

        // Aufzeichnung: Punkt VOR dem Update entprellen (prev = bisherige Pos).
        $added = false;
        if ((int) $row['recording'] === 1) {
            $added = tl_live_record_point((int) $row['id'], (int) $row['track_points'],
                $row['rec_last_lat'], $row['rec_last_lng'], $row['rec_last_at'],
                (float) $lat, (float) $lng, $acc);
        }
        db()->prepare(
            'UPDATE live_shares SET last_lat = ?, last_lng = ?, last_acc = ?, last_at = ? WHERE id = ?'
        )->execute([(float) $lat, (float) $lng, $acc, now_iso(), (int) $row['id']]);

        json_out(['ok' => true, 'active' => true,
                  'points' => (int) $row['track_points'] + ($added ? 1 : 0)]);
    }

    case 'extend': {
        $ttl = (int) ($input['ttl'] ?? 60);
        if (!in_array($ttl, TL_LIVE_TTLS, true)) {
            $ttl = 60;
        }
        // Aktive, nicht abgelaufene Sitzung des Nutzers holen und die
        // gewählte Dauer auf die RESTLAUFZEIT aufschlagen (gleicher Token,
        // damit der verschickte Link gültig bleibt).
        $st = db()->prepare(
            'SELECT token, expires_at, created_at FROM live_shares
              WHERE user_id = ? AND active = 1 AND expires_at > ?
              ORDER BY id DESC LIMIT 1'
        );
        $st->execute([$uid, now_iso()]);
        $row = $st->fetch();
        if (!$row) {
            json_error('Keine aktive Sitzung zum Verlängern.', 404);
        }
        $base    = max(strtotime($row['expires_at']), time());
        $want    = $base + $ttl * 60;
        // Harte Gesamt-Obergrenze: NIE über Start + Maximaldauer hinaus
        // verlängern (verhindert das endlose +8-h-Stapeln).
        $cap     = strtotime($row['created_at']) + tl_live_max_hours() * 3600;
        $capped  = $want > $cap;
        $expires = gmdate('Y-m-d\TH:i:s\Z', min($want, $cap));
        db()->prepare('UPDATE live_shares SET expires_at = ? WHERE token = ? AND user_id = ?')
            ->execute([$expires, $row['token'], $uid]);
        json_out(['ok' => true, 'token' => $row['token'], 'expiresAt' => $expires,
                  'capped' => $capped, 'maxHours' => tl_live_max_hours()]);
    }

    case 'pause': {
        $token = (string) ($input['token'] ?? '');
        db()->prepare('UPDATE live_shares SET paused = 1 WHERE token = ? AND user_id = ? AND active = 1')
            ->execute([$token, $uid]);
        json_out(['ok' => true, 'paused' => true]);
    }

    case 'resume': {
        $token = (string) ($input['token'] ?? '');
        db()->prepare('UPDATE live_shares SET paused = 0 WHERE token = ? AND user_id = ? AND active = 1')
            ->execute([$token, $uid]);
        json_out(['ok' => true, 'paused' => false]);
    }

    case 'stop': {
        $token = (string) ($input['token'] ?? '');
        db()->prepare('UPDATE live_shares SET active = 0 WHERE token = ? AND user_id = ?')
            ->execute([$token, $uid]);
        json_out(['ok' => true]);
    }

    case 'trackdelete': {
        // Aufgezeichnete Spur ausdrücklich verwerfen (Punkte + Zähler). Die
        // Freigabe-Zeile selbst bleibt; nur die Bewegungsdaten verschwinden.
        $token = (string) ($input['token'] ?? '');
        $st = db()->prepare('SELECT id FROM live_shares WHERE token = ? AND user_id = ?');
        $st->execute([$token, $uid]);
        $row = $st->fetch();
        if ($row) {
            db()->prepare('DELETE FROM live_track_points WHERE share_id = ?')->execute([(int) $row['id']]);
            db()->prepare('UPDATE live_shares SET track_points = 0, recording = 0 WHERE id = ?')->execute([(int) $row['id']]);
        }
        json_out(['ok' => true]);
    }

    default:
        json_error('Unbekannte Aktion.', 400);
}
