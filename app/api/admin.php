<?php
// Admin-API: Nutzerverwaltung, Inhalts-Einblick, Audit-Log.
//   GET  api/admin.php?action=users
//   GET  api/admin.php?action=presentations&user_id=…
//   GET  api/admin.php?action=presentation&id=…      (nur-lesend, AUDITIERT)
//   GET  api/admin.php?action=audit
//   POST api/admin.php?action=block    {user_id, blocked: 0|1}
//   POST api/admin.php?action=deleteuser {user_id}
//   POST api/admin.php?action=deletepresentation {id}
//
// Jeder Einblick in fremde Inhalte und jede Verwaltungsaktion landet im
// Audit-Log (Beleg für anlassbezogene Einsicht, siehe DESIGN.md).

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// Lesezugriff aufs Dashboard: Admin ODER DSB. Schreibende Aktionen (weiter
// unten, nach require_post) sind zusätzlich auf Admins beschränkt.
$aid = require_admin_or_dpo();
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'users':
        $rows = db()->query(
            'SELECT u.id, u.email, u.username, u.created_at, u.is_admin, u.blocked, u.is_dpo,
                    (SELECT COUNT(*) FROM presentations p WHERE p.user_id = u.id) AS pres_count,
                    (SELECT COUNT(*) FROM images i WHERE i.user_id = u.id) AS image_count
               FROM users u ORDER BY u.id'
        )->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_admin'] = (bool) $r['is_admin'];
            $r['blocked'] = (bool) $r['blocked'];
            $r['is_dpo'] = (bool) $r['is_dpo'];
            $r['pres_count'] = (int) $r['pres_count'];
            $r['image_count'] = (int) $r['image_count'];
        }
        json_out(['ok' => true, 'users' => $rows]);
        break;

    case 'presentations':
        $uid = (int) ($_GET['user_id'] ?? 0);
        $st = db()->prepare(
            'SELECT id, title, updated_at, (share_token IS NOT NULL) AS shared,
                    (SELECT COUNT(*) FROM images i WHERE i.presentation_id = presentations.id) AS image_count
               FROM presentations WHERE user_id = ? ORDER BY updated_at DESC'
        );
        $st->execute([$uid]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['shared'] = (bool) $r['shared'];
            $r['image_count'] = (int) $r['image_count'];
        }
        json_out(['ok' => true, 'presentations' => $rows]);
        break;

    case 'presentation':
        // Nur-lesender Einblick in eine fremde Präsentation — AUDITIERT.
        $pid = (int) ($_GET['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM presentations WHERE id = ?');
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) {
            json_error('Präsentation nicht gefunden.', 404);
        }
        tl_audit($aid, 'view_presentation', (int) $p['user_id'], $pid,
            'Einblick in "' . $p['title'] . '"');
        json_out(['ok' => true, 'presentation' => [
            'id'       => (int) $p['id'],
            'user_id'  => (int) $p['user_id'],
            'title'    => $p['title'],
            'line_mode'=> $p['line_mode'],
            'shared'   => $p['share_token'] !== null,
            'data'     => json_decode($p['data_json'] ?: '{}', true),
        ]]);
        break;

    case 'settings':
        json_out([
            'ok'               => true,
            'registrationMode' => tl_registration_mode(),
            'maxImages'        => tl_max_images_per_presentation(),
            'landingMode'      => tl_landing_mode(),
            'liveMaxHours'     => tl_live_max_hours(),
            'liveLocation'     => tl_feature_live_location(),
        ]);
        break;

    case 'invites':
        $rows = db()->query(
            'SELECT i.id, i.token, i.note, i.created_at, i.used_at,
                    u.email AS used_by_email
               FROM invites i LEFT JOIN users u ON u.id = i.used_by
              ORDER BY (i.used_by IS NULL) DESC, i.id DESC LIMIT 200'
        )->fetchAll();
        json_out(['ok' => true, 'invites' => $rows]);
        break;

    case 'reports':
        $rows = db()->query(
            'SELECT r.id, r.presentation_id, r.reason, r.reporter_email, r.category,
                    r.status, r.created_at, p.title, p.user_id
               FROM reports r JOIN presentations p ON p.id = r.presentation_id
              ORDER BY (r.status = \'open\') DESC, r.id DESC LIMIT 200'
        )->fetchAll();
        json_out(['ok' => true, 'reports' => $rows]);
        break;

    case 'audit':
        $rows = db()->query(
            'SELECT a.id, a.action, a.target_user_id, a.target_pres_id, a.detail, a.created_at,
                    u.email AS admin_email
               FROM audit_log a JOIN users u ON u.id = a.admin_id
              ORDER BY a.id DESC LIMIT 200'
        )->fetchAll();
        json_out(['ok' => true, 'audit' => $rows]);
        break;

    case 'legal':
        // Rechtstexte (Impressum/Datenschutz/Serverregeln) liegen in
        // app_settings (DB, im persistenten Volume) → überleben jeden Deploy.
        json_out([
            'ok'           => true,
            'impressum'    => tl_setting('impressum_html', ''),
            'datenschutz'  => tl_setting('datenschutz_html', ''),
            'serverregeln' => tl_setting('serverregeln_html', ''),
        ]);
        break;

    case 'mailsettings':
        // SMTP-Einstellungen für die GUI. Zeigt die EFFEKTIVEN Werte
        // (DB → config.php → Env), aber NIE das Passwort (nur hasPass).
        require_once __DIR__ . '/mail.php';
        $m = tl_mail_config();
        json_out([
            'ok'         => true,
            'host'       => $m['host'],
            'port'       => $m['port'],
            'user'       => $m['user'],
            'from'       => $m['from'],
            'fromName'   => $m['from_name'],
            'secure'     => $m['secure'],
            'baseUrl'    => tl_setting('base_url', ''),
            'hasPass'    => $m['pass'] !== '',
            'configured' => tl_mail_configured(),
        ]);
        break;

    case 'integrations':
        // Dienste/Integrationen: Panoramax/Mapillary-Overlay + Layer-Auswahl.
        // mapillaryToken roh fürs Formular (tl_integrations() liefert ihn nur,
        // wenn Mapillary aktiv ist — fürs Admin-Feld brauchen wir ihn immer).
        json_out([
            'ok'             => true,
            'integrations'   => tl_integrations(),
            'mapillaryToken' => tl_setting('integ_mapillary_token', ''),
            'routingKey'     => tl_setting('routing_key', ''),
            // Roh fürs Formular (leer = öffentlicher Default); tl_integrations()
            // ersetzt Leer durch die Default-URL, hier soll der echte Wert stehen.
            'overpassUrl'    => tl_setting('integ_overpass_url', ''),
            // P3 (Hybrid): Roh-Werte fürs Formular (Bbox + Fallback).
            'coverage'       => [
                'n' => tl_setting('routing_cov_n', ''), 's' => tl_setting('routing_cov_s', ''),
                'e' => tl_setting('routing_cov_e', ''), 'w' => tl_setting('routing_cov_w', ''),
            ],
            'fbEngine'       => tl_setting('routing_fb_engine', ''),
            'fbUrl'          => tl_setting('routing_fb_url', ''),
            'fbKey'          => tl_setting('routing_fb_key', ''),
        ]);
        break;
}

// Ab hier nur noch schreibende Aktionen. Der reine DSB darf alles sehen,
// aber nichts verändern — hier ist Schluss.
if (!is_admin_user($aid)) {
    json_error('Als Datenschutzbeauftragte/r ist nur Lesezugriff erlaubt.', 403);
}

require_post();
$input = read_input();
require_csrf($input);

switch ($action) {
    case 'block':
        $uid = (int) ($input['user_id'] ?? 0);
        $blocked = ((int) ($input['blocked'] ?? 0)) === 1 ? 1 : 0;
        if ($uid === $aid) {
            json_error('Das eigene Konto kann nicht gesperrt werden.');
        }
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$uid]);
        $email = $st->fetchColumn();
        if ($email === false) {
            json_error('Konto nicht gefunden.', 404);
        }
        db()->prepare('UPDATE users SET blocked = ? WHERE id = ?')->execute([$blocked, $uid]);
        tl_audit($aid, $blocked ? 'block_user' : 'unblock_user', $uid, null, (string) $email);
        json_out(['ok' => true]);
        break;

    case 'setdpo':
        // Rolle „Datenschutzbeauftragte/r" (nur Lese-Zugriff aufs Audit-Log) setzen/entziehen.
        $uid = (int) ($input['user_id'] ?? 0);
        $dpo = ((int) ($input['dpo'] ?? 0)) === 1 ? 1 : 0;
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$uid]);
        $email = $st->fetchColumn();
        if ($email === false) {
            json_error('Konto nicht gefunden.', 404);
        }
        db()->prepare('UPDATE users SET is_dpo = ? WHERE id = ?')->execute([$dpo, $uid]);
        tl_audit($aid, $dpo ? 'grant_dpo' : 'revoke_dpo', $uid, null, (string) $email);
        json_out(['ok' => true]);
        break;

    case 'deleteuser':
        $uid = (int) ($input['user_id'] ?? 0);
        if ($uid === $aid) {
            json_error('Das eigene Konto kann hier nicht gelöscht werden.');
        }
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$uid]);
        $email = $st->fetchColumn();
        if ($email === false) {
            json_error('Konto nicht gefunden.', 404);
        }
        // Upload-Dateien des Nutzers entfernen (DB-Zeilen via CASCADE)
        tl_admin_rrmdir(tl_data_dir() . '/uploads/' . $uid);
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        tl_audit($aid, 'delete_user', $uid, null, (string) $email);
        json_out(['ok' => true]);
        break;

    case 'deletepresentation':
        $pid = (int) ($input['id'] ?? 0);
        $st = db()->prepare('SELECT user_id, title FROM presentations WHERE id = ?');
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) {
            json_error('Präsentation nicht gefunden.', 404);
        }
        tl_admin_rrmdir(tl_data_dir() . '/uploads/' . (int) $p['user_id'] . '/' . $pid);
        db()->prepare('DELETE FROM presentations WHERE id = ?')->execute([$pid]);
        tl_audit($aid, 'delete_presentation', (int) $p['user_id'], $pid, (string) $p['title']);
        json_out(['ok' => true]);
        break;

    case 'setmode':
        $mode = (string) ($input['mode'] ?? '');
        if (!in_array($mode, ['open', 'invite', 'closed'], true)) {
            json_error('Ungültiger Modus.');
        }
        tl_setting_set('registration_mode', $mode);
        tl_audit($aid, 'set_registration_mode', null, null, $mode);
        json_out(['ok' => true, 'registrationMode' => $mode]);
        break;

    case 'setmaximages':
        // Obergrenze Bilder pro Präsentation (Hardware-/Speicherschutz).
        $n = (int) ($input['maxImages'] ?? 0);
        if ($n < 1 || $n > 100000) {
            json_error('Bitte eine Zahl zwischen 1 und 100000 angeben.');
        }
        tl_setting_set('max_images_per_presentation', (string) $n);
        tl_audit($aid, 'set_max_images', null, null, (string) $n);
        json_out(['ok' => true, 'maxImages' => $n]);
        break;

    case 'setlanding':
        // Startseite: 'redirect' (→ /app/ Login) oder 'demo' (statische Demo).
        $mode = (string) ($input['mode'] ?? '');
        if (!in_array($mode, ['redirect', 'demo'], true)) {
            json_error('Ungültiger Modus.');
        }
        tl_set_landing_mode($mode);
        tl_audit($aid, 'set_landing_mode', null, null, $mode);
        json_out(['ok' => true, 'landingMode' => tl_landing_mode()]);
        break;

    case 'setfeaturelive':
        // Standort-Teilen (Live-Share) ein-/ausschalten. Ein per ENV/config.php
        // gesetzter Wert hat Vorrang vor diesem app_settings-Wert (siehe
        // tl_feature_live_location) — dann greift der Schalter hier nicht.
        $on = ((int) ($input['on'] ?? 0)) === 1 ? '1' : '0';
        tl_setting_set('feature_live_location', $on);
        tl_audit($aid, 'set_feature_live_location', null, null, $on === '1' ? 'on' : 'off');
        json_out(['ok' => true, 'liveLocation' => tl_feature_live_location()]);
        break;

    case 'setlivemax':
        // Maximale Gesamtdauer einer Standortfreigabe in Stunden (1..168).
        $h = (int) ($input['hours'] ?? 0);
        if ($h < 1 || $h > 168) {
            json_error('Bitte eine Zahl zwischen 1 und 168 (Stunden) angeben.');
        }
        tl_setting_set('live_max_hours', (string) $h);
        tl_audit($aid, 'set_live_max_hours', null, null, (string) $h);
        json_out(['ok' => true, 'liveMaxHours' => tl_live_max_hours()]);
        break;

    case 'createinvite':
        $note = tl_str_limit(trim((string) ($input['note'] ?? '')), 200);
        $token = bin2hex(random_bytes(16));
        db()->prepare('INSERT INTO invites (token, note, created_by, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$token, $note, $aid, now_iso()]);
        tl_audit($aid, 'create_invite', null, null, $note);
        json_out(['ok' => true, 'token' => $token]);
        break;

    case 'deleteinvite':
        $iid = (int) ($input['id'] ?? 0);
        // Nur unbenutzte Einladungen löschbar (benutzte bleiben als Beleg)
        $st = db()->prepare('DELETE FROM invites WHERE id = ? AND used_by IS NULL');
        $st->execute([$iid]);
        json_out(['ok' => true, 'deleted' => $st->rowCount()]);
        break;

    case 'createuser':
        $email = trim(strtolower((string) ($input['email'] ?? '')));
        $pass  = (string) ($input['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_error('Bitte eine gültige E-Mail-Adresse angeben.');
        }
        if ($problem = tl_password_problem($pass, $email)) {
            json_error($problem);
        }
        try {
            db()->prepare('INSERT INTO users (email, password_hash, created_at) VALUES (?, ?, ?)')
                ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), now_iso()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' || stripos($e->getMessage(), 'UNIQUE') !== false) {
                json_error('Diese E-Mail-Adresse ist bereits registriert.', 409);
            }
            json_error('Datenbankfehler beim Anlegen.', 500);
        }
        $newUid = (int) db()->lastInsertId();
        tl_audit($aid, 'create_user', $newUid, null, $email);
        json_out(['ok' => true, 'id' => $newUid, 'email' => $email]);
        break;

    case 'setpassword':
        // Admin setzt ein neues Passwort für ein Konto (z. B. Reset nach
        // Verlust). Auditiert; kein aktuelles Passwort nötig.
        $tuid = (int) ($input['user_id'] ?? 0);
        $new  = (string) ($input['password'] ?? '');
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$tuid]);
        $email = $st->fetchColumn();
        if ($email === false) {
            json_error('Konto nicht gefunden.', 404);
        }
        if ($problem = tl_password_problem($new, (string) $email)) {
            json_error($problem);
        }
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $tuid]);
        tl_audit($aid, 'set_password', $tuid, null, (string) $email);
        json_out(['ok' => true]);
        break;

    case 'closereport':
        $rid = (int) ($input['id'] ?? 0);
        $st = db()->prepare('SELECT presentation_id FROM reports WHERE id = ?');
        $st->execute([$rid]);
        $pid = $st->fetchColumn();
        if ($pid === false) {
            json_error('Meldung nicht gefunden.', 404);
        }
        db()->prepare('UPDATE reports SET status = ? WHERE id = ?')->execute(['closed', $rid]);
        tl_audit($aid, 'close_report', null, (int) $pid, 'Meldung #' . $rid . ' geschlossen');
        json_out(['ok' => true]);
        break;

    case 'setlegal':
        // Rechtstexte speichern (HTML vom Betreiber/Admin — höchste
        // Vertrauensstufe, wird auf den öffentlichen Seiten roh gerendert).
        $imp = tl_str_limit((string) ($input['impressum'] ?? ''), 20000);
        $dat = tl_str_limit((string) ($input['datenschutz'] ?? ''), 20000);
        $reg = tl_str_limit((string) ($input['serverregeln'] ?? ''), 20000);
        tl_setting_set('impressum_html', $imp);
        tl_setting_set('datenschutz_html', $dat);
        tl_setting_set('serverregeln_html', $reg);
        tl_audit($aid, 'edit_legal', null, null, 'Impressum/Datenschutz/Serverregeln bearbeitet');
        json_out(['ok' => true]);
        break;

    case 'setmailsettings':
        // SMTP-Einstellungen in app_settings (DB im Volume) speichern. Das
        // Passwort wird VERSCHLÜSSELT abgelegt (sodium), nie im Klartext.
        require_once __DIR__ . '/crypto.php';
        require_once __DIR__ . '/mail.php';
        tl_setting_set('smtp_host', tl_mail_clean_host((string) ($input['host'] ?? '')));
        $port = (int) ($input['port'] ?? 587);
        tl_setting_set('smtp_port', (string) (($port >= 1 && $port <= 65535) ? $port : 587));
        tl_setting_set('smtp_user', trim((string) ($input['user'] ?? '')));
        tl_setting_set('smtp_from', trim((string) ($input['from'] ?? '')));
        tl_setting_set('smtp_from_name', trim((string) ($input['fromName'] ?? '')));
        $secure = strtolower(trim((string) ($input['secure'] ?? 'tls')));
        tl_setting_set('smtp_secure', in_array($secure, ['tls', 'ssl', 'none'], true) ? $secure : 'tls');
        tl_setting_set('base_url', trim((string) ($input['baseUrl'] ?? '')));
        // Passwort: nur anfassen, wenn Feld gefüllt; "clearpass" löscht es.
        if (!empty($input['clearpass'])) {
            tl_setting_set('smtp_pass_enc', '');
        } elseif (($pw = (string) ($input['pass'] ?? '')) !== '') {
            tl_setting_set('smtp_pass_enc', tl_secret_pack($pw));
        }
        tl_audit($aid, 'edit_mailsettings', null, null, 'SMTP-Einstellungen geändert');
        json_out(['ok' => true]);
        break;

    case 'setintegrations':
        // Dienste/Integrationen speichern. Nur bool-Schalter → '1'/'0'.
        $b = static fn ($k) => !empty($input[$k]) ? '1' : '0';
        tl_setting_set('integ_panoramax', $b('panoramax'));
        tl_setting_set('integ_overpass', $b('overpass'));
        // Overpass-Endpunktliste (Failover-Abfolge, einer pro Zeile, nur https).
        $epLines = preg_split('/\r?\n/', (string) ($input['overpassEndpoints'] ?? ''));
        $epClean = [];
        foreach ($epLines as $u) {
            $u = trim($u);
            if ($u !== '' && stripos($u, 'https://') === 0) { $epClean[] = $u; }
        }
        tl_setting_set('overpass_endpoints', tl_str_limit(implode("\n", array_values(array_unique($epClean))), 1500));
        $ol = $input['overpassLimit'] ?? '';
        tl_setting_set('overpass_limit', (is_numeric($ol) && (int) $ol >= 1) ? (string) (int) $ol : '');
        tl_setting_set('integ_layer_topo', $b('topo'));
        tl_setting_set('integ_layer_satellite', $b('satellite'));
        // Eigene Basiskarten (Name | URL | Attribution [| maxZoom], eine pro Zeile).
        // Nur Zeilen mit https-URL + {z}/{x}/{y} behalten (sonst verwirft bootstrap sie).
        $lcLines = [];
        foreach (preg_split('/\r?\n/', (string) ($input['layersCustom'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $p = array_map('trim', explode('|', $line));
            $url = $p[1] ?? '';
            if (($p[0] ?? '') !== '' && stripos($url, 'https://') === 0
                && strpos($url, '{z}') !== false && strpos($url, '{x}') !== false && strpos($url, '{y}') !== false) {
                $lcLines[] = $line;
            }
        }
        tl_setting_set('layers_custom', tl_str_limit(implode("\n", $lcLines), 2000));
        tl_setting_set('integ_mapillary', $b('mapillary'));
        tl_setting_set('integ_mapillary_token', tl_str_limit(trim((string) ($input['mapillaryToken'] ?? '')), 500));
        // Routing: Engine (Whitelist), Basis-URL + optionaler Key.
        $re = (string) ($input['routingEngine'] ?? '');
        tl_setting_set('routing_engine', in_array($re, ['', 'osrm', 'graphhopper', 'valhalla', 'brouter', 'none'], true) ? $re : '');
        tl_setting_set('routing_url', tl_str_limit(trim((string) ($input['routingUrl'] ?? '')), 500));
        tl_setting_set('routing_key', tl_str_limit(trim((string) ($input['routingKey'] ?? '')), 500));
        tl_setting_set('integ_routing_proxy', $b('routingProxy'));
        // P3 (Hybrid): Abdeckungs-Bbox + Fallback-Engine. Leere/ungültige
        // Bbox-Werte werden als '' gespeichert → tl_integrations() wertet die
        // Abdeckung dann als „nicht gesetzt" (kein Hybrid).
        $num = static fn ($k) => is_numeric($input[$k] ?? null) ? (string) ($input[$k] + 0) : '';
        tl_setting_set('routing_cov_n', $num('covN'));
        tl_setting_set('routing_cov_s', $num('covS'));
        tl_setting_set('routing_cov_e', $num('covE'));
        tl_setting_set('routing_cov_w', $num('covW'));
        $fe = (string) ($input['fbEngine'] ?? '');
        tl_setting_set('routing_fb_engine', in_array($fe, ['', 'osrm', 'graphhopper', 'valhalla', 'brouter'], true) ? $fe : '');
        tl_setting_set('routing_fb_url', tl_str_limit(trim((string) ($input['fbUrl'] ?? '')), 500));
        tl_setting_set('routing_fb_key', tl_str_limit(trim((string) ($input['fbKey'] ?? '')), 500));
        // Effizienz/Kontingent: Blockgröße (leer/<2 = automatisch) + Fehlerverhalten.
        $mw = $input['routingMaxWaypoints'] ?? '';
        tl_setting_set('routing_max_waypoints', (is_numeric($mw) && (int) $mw >= 2) ? (string) (int) $mw : '');
        $oe = (string) ($input['routingOnError'] ?? 'straight');
        tl_setting_set('routing_on_error', in_array($oe, ['straight', 'fallback'], true) ? $oe : 'straight');
        // Geocoder (Suche): Engine (Whitelist) + optionaler eigener Endpunkt.
        $ge = (string) ($input['geocoderEngine'] ?? '');
        tl_setting_set('geocoder_engine', in_array($ge, ['', 'nominatim', 'photon'], true) ? $ge : '');
        tl_setting_set('geocoder_url', tl_str_limit(trim((string) ($input['geocoderUrl'] ?? '')), 500));
        tl_audit($aid, 'edit_integrations', null, null, 'Dienste/Integrationen geändert');
        json_out(['ok' => true]);
        break;

    case 'testmail':
        // Testnachricht an die eigene Admin-Adresse mit der AKTUELL
        // gespeicherten Konfiguration.
        require_once __DIR__ . '/mail.php';
        if (!tl_mail_configured()) {
            json_error('SMTP ist noch nicht vollständig konfiguriert (Host und Absender nötig).', 400);
        }
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$aid]);
        $to = (string) $st->fetchColumn();
        $ok = tl_send_mail(
            $to,
            'Tourlocate: Testnachricht',
            "Dies ist eine Testnachricht von Tourlocate.\n\n"
            . "Wenn du sie erhältst, funktioniert der E-Mail-Versand (z. B. fuer die Passwort-vergessen-Funktion).\n\n-- Tourlocate"
        );
        if ($ok) {
            json_out(['ok' => true, 'to' => $to]);
        }
        json_out(['ok' => false, 'error' => 'Versand fehlgeschlagen: ' . (tl_mail_last_error() ?: 'unbekannter Fehler')]);
        break;

    default:
        json_error('Unbekannte Aktion.', 400);
}

function tl_admin_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? tl_admin_rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}
