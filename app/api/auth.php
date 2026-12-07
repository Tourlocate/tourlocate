<?php
// Authentifizierungs-Endpunkte: register / login / logout / me
// Aufruf: POST api/auth.php  mit action=register|login|logout, bzw.
//         GET  api/auth.php?action=me

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ratelimit.php';
require_once __DIR__ . '/totp.php'; // nur Bibliotheksfunktionen (Guard in totp.php)

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// "me" darf per GET abgefragt werden (liefert Login-Status + CSRF-Token).
if ($action === 'me') {
    $uid = current_user_id();
    if ($uid === null) {
        json_out(['ok' => true, 'user' => null, 'csrf' => csrf_token()]);
    }
    $st = db()->prepare('SELECT id, email, username FROM users WHERE id = ?');
    $st->execute([$uid]);
    $user = $st->fetch() ?: null;
    json_out(['ok' => true, 'user' => $user, 'csrf' => csrf_token()]);
}

// Datenauskunft (DSGVO Art. 15): alle über das EIGENE Konto gespeicherten
// Daten als JSON-Datei zum Download. Login nötig; kein CSRF (reiner
// Lesezugriff auf die eigenen Daten per GET — die Antwort geht nur an den
// angemeldeten Nutzer selbst).
if ($action === 'exportdata') {
    $uid = require_login();
    export_account_data($uid); // setzt Header, gibt JSON aus, exit
}

require_post();
$input = read_input();

switch ($action) {
    case 'register':
        register($input);
        break;
    case 'login':
        login($input);
        break;
    case 'totp':
        totp_login($input);
        break;
    case 'logout':
        require_csrf($input);
        // Laufende Live-Standort-Sitzungen beim Abmelden sofort beenden
        // (sonst bliebe der geteilte Link mit eingefrorener Position aktiv).
        $uidLogout = current_user_id();
        if ($uidLogout !== null) {
            db()->prepare('UPDATE live_shares SET active = 0 WHERE user_id = ? AND active = 1')
                ->execute([$uidLogout]);
        }
        remember_clear(); // „Eingeloggt bleiben"-Token + Cookie entfernen
        logout_user();
        json_out(['ok' => true]);
        break;
    case 'setlang':
        // Sprache des angemeldeten Kontos ändern (Dashboard-Umschalter).
        require_csrf($input);
        $uidLang = require_login();
        $lang = (string) ($input['lang'] ?? '');
        if (!tl_lang_valid($lang)) {
            json_error('Ungültige Sprache.');
        }
        db()->prepare('UPDATE users SET lang = ? WHERE id = ?')->execute([$lang, $uidLang]);
        tl_set_lang_cookie($lang);
        json_out(['ok' => true]);
        break;
    case 'changepassword':
        require_csrf($input);
        change_password($input);
        break;
    case 'deleteaccount':
        require_csrf($input);
        delete_account($input);
        break;
    case 'forgotpassword':
        require_csrf($input);
        forgot_password($input);
        break;
    case 'resetpassword':
        require_csrf($input);
        reset_password($input);
        break;
    case 'setup':
        require_csrf($input);
        setup_first_admin($input);
        break;
    case 'setusername':
        require_csrf($input);
        set_username($input);
        break;
    default:
        json_error('Unbekannte Aktion.', 400);
}

// Datenauskunft: alle über das Konto gespeicherten Daten als JSON-Download.
// Verschlüsselte Geheimnisse (Passwort-Hash, WebDAV-Passwort, 2FA-Secret) sind
// bewusst NICHT enthalten.
function export_account_data(int $uid): void
{
    $pdo = db();
    $u = $pdo->prepare('SELECT id, email, created_at, lang, is_admin, blocked, (totp_secret IS NOT NULL) AS twofa FROM users WHERE id = ?');
    $u->execute([$uid]);
    $user = $u->fetch();
    if (!$user) {
        json_error('Konto nicht gefunden.', 404);
    }

    $ps = $pdo->prepare('SELECT id, title, line_mode, profile, data_json, (share_token IS NOT NULL) AS shared, created_at, updated_at FROM presentations WHERE user_id = ? ORDER BY id');
    $ps->execute([$uid]);
    $pres = [];
    foreach ($ps->fetchAll() as $p) {
        $pres[] = [
            'id'         => (int) $p['id'],
            'title'      => $p['title'],
            'line_mode'  => $p['line_mode'],
            'profile'    => $p['profile'],
            'shared'     => (bool) $p['shared'],
            'created_at' => $p['created_at'],
            'updated_at' => $p['updated_at'],
            'data'       => json_decode($p['data_json'] ?: '{}', true),
        ];
    }

    $im = $pdo->prepare('SELECT id, presentation_id, filename, lat, lng, taken_at, created_at FROM images WHERE user_id = ? ORDER BY id');
    $im->execute([$uid]);
    $images = $im->fetchAll();

    // WebDAV: bewusst OHNE secret_cipher/secret_nonce (verschlüsseltes Passwort)
    $wd = $pdo->prepare('SELECT id, presentation_id, url, username, auto_poll, last_poll_at, last_error FROM webdav_connections WHERE user_id = ? ORDER BY id');
    $wd->execute([$uid]);
    $webdav = $wd->fetchAll();

    // Live-Standort: nur Metadaten; es wird keine Bewegungshistorie gespeichert
    $ls = $pdo->prepare('SELECT id, token, label, expires_at, active, created_at FROM live_shares WHERE user_id = ? ORDER BY id');
    $ls->execute([$uid]);
    $live = $ls->fetchAll();

    $out = [
        'exportedAt' => now_iso(),
        'note' => 'Alle über dein Konto gespeicherten Daten. Verschlüsselte Geheimnisse '
                . '(Passwort-Hash, WebDAV-Passwort, 2FA-Secret) sind aus Sicherheitsgründen nicht '
                . 'enthalten. Die Bilddateien selbst lassen sich über die Export-Funktionen der '
                . 'jeweiligen Präsentation herunterladen.',
        'account' => [
            'id'            => (int) $user['id'],
            'email'         => $user['email'],
            'created_at'    => $user['created_at'],
            'lang'          => $user['lang'],
            'is_admin'      => (bool) $user['is_admin'],
            'blocked'       => (bool) $user['blocked'],
            'twofa_enabled' => (bool) $user['twofa'],
        ],
        'presentations'      => $pres,
        'images'             => $images,
        'webdav_connections' => $webdav,
        'live_shares'        => $live,
    ];

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="tourlocate-meine-daten.json"');
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Konto-Löschung (DSGVO Art. 17): löscht das EIGENE Konto mit allen Inhalten.
// Passwort-Bestätigung Pflicht. DB-Zeilen fallen per ON DELETE CASCADE weg;
// die Upload-Dateien werden hier zusätzlich vom Datenträger entfernt.
function delete_account(array $input): void
{
    $uid = require_login();
    $pw  = (string) ($input['password'] ?? '');
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$uid]);
    $hash = (string) $st->fetchColumn();
    if ($hash === '' || !password_verify($pw, $hash)) {
        json_error('Passwort falsch.', 403);
    }
    tl_rrmdir(tl_data_dir() . '/uploads/' . $uid); // Bilddateien entfernen
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
    remember_clear(); // „Eingeloggt bleiben"-Token + Cookie entfernen
    logout_user();
    json_out(['ok' => true]);
}

// Passwort-Reset anfordern (öffentlich). Antwortet IMMER generisch, damit
// nicht erkennbar wird, ob eine Adresse registriert ist (keine Enumeration).
function forgot_password(array $input): void
{
    require_once __DIR__ . '/mail.php';
    $email = trim(strtolower((string) ($input['email'] ?? '')));

    // Öffentlich erreichbar → pro IP drosseln (jeder Versuch zählt)
    $ipKey = 'forgot:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);
    tl_rate_fail($ipKey, 20);

    $generic = ['ok' => true, 'message' =>
        'Falls ein Konto mit dieser Adresse existiert, wurde eine E-Mail mit einem Link zum Zurücksetzen gesendet. '
        . 'Bitte sieh auch im Spam-Ordner nach.'];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !tl_mail_configured()) {
        if (!tl_mail_configured()) {
            error_log('forgot_password: SMTP nicht konfiguriert — es wird keine Mail versendet.');
        }
        json_out($generic);
    }

    $st = db()->prepare('SELECT id, email, blocked FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if ($user && (int) $user['blocked'] !== 1) {
        // Gelegentliches Aufräumen abgelaufener/verbrauchter Tokens (~10 %)
        if (random_int(1, 10) === 1) {
            db()->prepare('DELETE FROM password_resets WHERE expires_at < ? OR used_at IS NOT NULL')
                ->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 86400)]);
        }
        $token   = bin2hex(random_bytes(32));
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 3600); // 1 Stunde gültig
        db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([(int) $user['id'], hash('sha256', $token), $expires, now_iso()]);

        $link = tl_base_url() . '/app/reset.php?token=' . $token;
        $body = "Hallo,\n\n"
              . "für dein Tourlocate-Konto wurde das Zurücksetzen des Passworts angefordert.\n\n"
              . "Öffne dazu diesen Link (gültig für 1 Stunde):\n\n$link\n\n"
              . "Wenn du das nicht angefordert hast, kannst du diese E-Mail ignorieren — "
              . "dein Passwort bleibt dann unverändert.\n\n— Tourlocate";
        tl_send_mail($email, 'Tourlocate: Passwort zurücksetzen', $body);
    }

    json_out($generic);
}

// Neues Passwort per Reset-Token setzen (öffentlich).
function reset_password(array $input): void
{
    $token = (string) ($input['token'] ?? '');
    $new   = (string) ($input['new'] ?? '');

    $ipKey = 'reset:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        tl_rate_fail($ipKey, 20);
        json_error('Der Link ist ungültig oder abgelaufen.', 400);
    }

    $st = db()->prepare(
        'SELECT pr.id, pr.user_id, pr.expires_at, pr.used_at, u.email
           FROM password_resets pr JOIN users u ON u.id = pr.user_id
          WHERE pr.token_hash = ?'
    );
    $st->execute([hash('sha256', $token)]);
    $row = $st->fetch();

    if (!$row || $row['used_at'] !== null || $row['expires_at'] <= now_iso()) {
        tl_rate_fail($ipKey, 20);
        json_error('Der Link ist ungültig oder abgelaufen. Bitte fordere einen neuen an.', 400);
    }
    if ($problem = tl_password_problem($new, (string) $row['email'])) {
        json_error($problem);
    }

    // Passwort setzen, diesen UND alle weiteren offenen Tokens des Nutzers
    // verbrauchen (ein Reset invalidiert ältere Anforderungen).
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $row['user_id']]);
    db()->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')
        ->execute([now_iso(), (int) $row['user_id']]);
    tl_rate_clear($ipKey);

    json_out(['ok' => true]);
}

// Passwort selbst ändern (angemeldet): aktuelles Passwort muss stimmen.
function change_password(array $input): void
{
    $uid = require_login();
    $cur = (string) ($input['current'] ?? '');
    $new = (string) ($input['new'] ?? '');

    // Bremse gegen Durchprobieren des aktuellen Passworts (gekaperte Session)
    $rlKey = 'changepw:uid:' . $uid;
    tl_rate_guard($rlKey);

    $st = db()->prepare('SELECT email, password_hash FROM users WHERE id = ?');
    $st->execute([$uid]);
    $row = $st->fetch();
    $hash = (string) ($row['password_hash'] ?? '');

    if ($problem = tl_password_problem($new, (string) ($row['email'] ?? ''))) {
        json_error($problem);
    }
    if (!password_verify($cur, $hash)) {
        tl_rate_fail($rlKey, 5);
        json_error('Das aktuelle Passwort ist falsch.', 401);
    }
    tl_rate_clear($rlKey);

    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
    json_out(['ok' => true]);
}

function register(array $input): void
{
    // Konto-Anlage pro IP drosseln (gegen Massenregistrierung)
    $ipKey = 'register:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    // Registrierungsmodus prüfen (open/invite/closed)
    $mode = tl_registration_mode();
    if ($mode === 'closed') {
        json_error('Die Registrierung ist derzeit deaktiviert.', 403);
    }
    $invite = null;
    if ($mode === 'invite') {
        $token = trim((string) ($input['invite'] ?? ''));
        if ($token === '') {
            json_error('Für die Registrierung ist eine Einladung nötig.', 403);
        }
        $st = db()->prepare('SELECT * FROM invites WHERE token = ? AND used_by IS NULL');
        $st->execute([$token]);
        $invite = $st->fetch();
        if (!$invite) {
            tl_rate_fail($ipKey, 10);
            json_error('Einladung ungültig oder bereits verwendet.', 403);
        }
    }

    // Serverregeln müssen ausdrücklich akzeptiert werden (Pflicht-Häkchen im
    // Formular; hier serverseitig erzwungen, damit es nicht umgehbar ist).
    if (empty($input['rules'])) {
        json_error('Bitte akzeptiere die Serverregeln (Häkchen setzen).');
    }

    $email    = trim(strtolower((string) ($input['email'] ?? '')));
    $username = trim((string) ($input['username'] ?? ''));
    $pass     = (string) ($input['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('Bitte eine gültige E-Mail-Adresse angeben.');
    }
    if ($problem = tl_username_problem($username)) {
        json_error($problem);
    }
    if ($problem = tl_password_problem($pass, $email)) {
        json_error($problem);
    }
    // Benutzername schon vergeben? (case-insensitiv; der Unique-Index sichert
    // zusätzlich gegen gleichzeitige Anlage ab.)
    $chk = db()->prepare('SELECT 1 FROM users WHERE username = ? COLLATE NOCASE');
    $chk->execute([$username]);
    if ($chk->fetchColumn()) {
        json_error('Dieser Benutzername ist bereits vergeben.', 409);
    }

    // Sprache fürs Konto: aus dem Formular (gewählte Seitensprache), sonst die
    // per Cookie/Browser bestimmte. Steuert künftig Dashboard/Editor/Karte.
    $lang = (string) ($input['lang'] ?? '');
    if (!tl_lang_valid($lang)) {
        $lang = tl_lang();
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    try {
        $st = db()->prepare('INSERT INTO users (email, username, password_hash, lang, created_at) VALUES (?, ?, ?, ?, ?)');
        $st->execute([$email, $username, $hash, $lang, now_iso()]);
    } catch (PDOException $e) {
        // Nur eine echte UNIQUE-Verletzung heißt "vergeben"; andere DB-Fehler
        // (fehlender Treiber o. Ä.) nicht verschleiern.
        if (($e->getCode() === '23000')
            || stripos($e->getMessage(), 'UNIQUE') !== false) {
            tl_rate_fail($ipKey, 10); // auch Duplikat-Proben drosseln
            if (stripos($e->getMessage(), 'username') !== false) {
                json_error('Dieser Benutzername ist bereits vergeben.', 409);
            }
            json_error('Diese E-Mail-Adresse ist bereits registriert.', 409);
        }
        json_error('Datenbankfehler bei der Registrierung.', 500);
    }
    // ID SOFORT nach dem INSERT festhalten — spätere Schreibzugriffe (z. B.
    // tl_rate_fail auf rate_limits) würden lastInsertId() sonst überschreiben.
    $newUid = (int) db()->lastInsertId();
    tl_rate_fail($ipKey, 10); // jede Konto-Anlage zählt gegen das IP-Limit
    tl_set_lang_cookie($lang); // Cookie an die Kontosprache angleichen

    // Einladung als verbraucht markieren (einmalig)
    if ($invite) {
        db()->prepare('UPDATE invites SET used_by = ?, used_at = ? WHERE id = ?')
            ->execute([$newUid, now_iso(), (int) $invite['id']]);
    }
    login_user($newUid);
    if (!empty($input['remember'])) {
        remember_issue($newUid); // „Angemeldet bleiben" (30 Tage) nur auf Wunsch
    }
    json_out(['ok' => true, 'user' => ['email' => $email], 'csrf' => csrf_token()]);
}

// GUI-Erst-Einrichtung: legt das ERSTE Admin-Konto an — nur solange noch kein
// Admin existiert (danach dauerhaft 403). Ersetzt das „registrieren + CLI
// make-admin" beim ersten Aufruf einer frischen Instanz.
function setup_first_admin(array $input): void
{
    if (tl_admin_exists()) {
        json_error('Es existiert bereits ein Administrator.', 403);
    }
    $ipKey = 'setup:ip:' . tl_client_ip();
    tl_rate_guard($ipKey);

    $email    = trim(strtolower((string) ($input['email'] ?? '')));
    $username = trim((string) ($input['username'] ?? ''));
    $pass     = (string) ($input['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        tl_rate_fail($ipKey, 10);
        json_error('Bitte eine gültige E-Mail-Adresse angeben.');
    }
    if ($problem = tl_username_problem($username)) {
        json_error($problem);
    }
    if ($problem = tl_password_problem($pass, $email)) {
        json_error($problem);
    }
    $lang = (string) ($input['lang'] ?? '');
    if (!tl_lang_valid($lang)) {
        $lang = tl_lang();
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    try {
        $st = db()->prepare('INSERT INTO users (email, username, password_hash, lang, is_admin, created_at) VALUES (?, ?, ?, ?, 1, ?)');
        $st->execute([$email, $username, $hash, $lang, now_iso()]);
    } catch (PDOException $e) {
        if (stripos($e->getMessage(), 'UNIQUE') !== false) {
            if (stripos($e->getMessage(), 'username') !== false) {
                json_error('Dieser Benutzername ist bereits vergeben.', 409);
            }
            json_error('Diese E-Mail-Adresse ist bereits registriert.', 409);
        }
        json_error('Datenbankfehler bei der Einrichtung.', 500);
    }
    $uid = (int) db()->lastInsertId();
    tl_set_lang_cookie($lang);
    tl_audit($uid, 'setup_admin', $uid, null, $email);
    login_user($uid);
    json_out(['ok' => true, 'csrf' => csrf_token()]);
}

// Benutzername für das eigene Konto nachtragen — nur wenn noch keiner gesetzt
// ist (ein bestehender Name wird hier nicht geändert, das hält ihn stabil).
function set_username(array $input): void
{
    $uid = require_login();
    $username = trim((string) ($input['username'] ?? ''));
    if ($problem = tl_username_problem($username)) {
        json_error($problem);
    }
    $st = db()->prepare('SELECT username FROM users WHERE id = ?');
    $st->execute([$uid]);
    $cur = $st->fetchColumn();
    if ($cur !== null && $cur !== '') {
        json_error('Es ist bereits ein Benutzername gesetzt.', 409);
    }
    $chk = db()->prepare('SELECT 1 FROM users WHERE username = ? COLLATE NOCASE');
    $chk->execute([$username]);
    if ($chk->fetchColumn()) {
        json_error('Dieser Benutzername ist bereits vergeben.', 409);
    }
    try {
        db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$username, $uid]);
    } catch (PDOException $e) {
        json_error('Dieser Benutzername ist bereits vergeben.', 409);
    }
    json_out(['ok' => true, 'username' => $username]);
}

function login(array $input): void
{
    // Kennung kann Benutzername ODER E-Mail sein (das Formularfeld heißt aus
    // Kompatibilitätsgründen weiter 'email'). Enthält sie ein @, wird sie als
    // E-Mail behandelt (Benutzernamen dürfen kein @ enthalten, siehe
    // tl_username_problem), sonst als Benutzername (case-insensitiv).
    $ident = trim((string) ($input['login'] ?? $input['email'] ?? ''));
    $pass  = (string) ($input['password'] ?? '');
    $isEmail = strpos($ident, '@') !== false;
    $identNorm = $isEmail ? strtolower($ident) : $ident;

    // Brute-Force-Bremse: pro Kennung streng (5), pro IP großzügiger (20,
    // damit geteilte IPs nicht komplett aussperren)
    $acctKey = 'login:acct:' . strtolower($ident);
    $ipKey   = 'login:ip:' . tl_client_ip();
    tl_rate_guard($acctKey);
    tl_rate_guard($ipKey);

    if ($isEmail) {
        $st = db()->prepare('SELECT id, email, password_hash, blocked, totp_secret FROM users WHERE email = ?');
    } else {
        $st = db()->prepare('SELECT id, email, password_hash, blocked, totp_secret FROM users WHERE username = ? COLLATE NOCASE');
    }
    $st->execute([$identNorm]);
    $user = $st->fetch();

    // Konstante Login-Zeit gegen Konto-Enumeration: Bei unbekanntem Konto
    // würde das Überspringen von password_verify messbar schneller
    // antworten und so verraten, dass die Adresse NICHT existiert. Darum
    // auch dann eine gleich teure bcrypt-Operation ausführen
    // (password_hash kostet dasselbe wie ein verify und passt sich einem
    // künftig höheren Default-Cost automatisch an).
    if ($user) {
        $passOk = password_verify($pass, (string) $user['password_hash']);
    } else {
        password_hash($pass, PASSWORD_DEFAULT);
        $passOk = false;
    }

    // Konstante Antwort bei falschem Nutzer/Passwort (kein User-Enumeration).
    if (!$user || !$passOk) {
        tl_rate_fail($acctKey, 5);
        tl_rate_fail($ipKey, 20);
        json_error('Benutzername/E-Mail oder Passwort ist falsch.', 401);
    }
    if ((int) $user['blocked'] === 1) {
        json_error('Dieses Konto ist gesperrt.', 403);
    }
    tl_rate_clear($acctKey);

    // 2FA aktiv? Dann noch KEINE Session — erst den Code abfragen.
    if ($user['totp_secret'] !== null) {
        tl_session_start();
        session_regenerate_id(true);
        $_SESSION['2fa_pending_uid'] = (int) $user['id'];
        $_SESSION['2fa_pending_remember'] = !empty($input['remember']);
        json_out(['ok' => true, 'need2fa' => true]);
    }

    // Hash bei Bedarf auf aktuelles Verfahren anheben
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $new = password_hash($pass, PASSWORD_DEFAULT);
        $up = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $up->execute([$new, $user['id']]);
    }

    login_user((int) $user['id']);
    if (!empty($input['remember'])) {
        remember_issue((int) $user['id']); // „Angemeldet bleiben" (30 Tage) nur auf Wunsch
    }
    json_out(['ok' => true, 'user' => ['id' => (int) $user['id'], 'email' => $user['email']], 'csrf' => csrf_token()]);
}

// Zweiter Login-Schritt bei aktiver 2FA: TOTP-Code ODER Recovery-Code.
function totp_login(array $input): void
{
    tl_session_start();
    $uid = (int) ($_SESSION['2fa_pending_uid'] ?? 0);
    if ($uid === 0) {
        json_error('Kein Anmeldevorgang aktiv — bitte neu anmelden.', 400);
    }

    // Brute-Force-Bremse auch für den zweiten Faktor
    $rlKey = 'totp:uid:' . $uid;
    tl_rate_guard($rlKey);

    $st = db()->prepare('SELECT id, email, totp_secret, totp_recovery_json, blocked FROM users WHERE id = ?');
    $st->execute([$uid]);
    $user = $st->fetch();
    if (!$user || (int) $user['blocked'] === 1 || $user['totp_secret'] === null) {
        unset($_SESSION['2fa_pending_uid']);
        json_error('Anmeldung nicht möglich.', 403);
    }

    $code = trim((string) ($input['code'] ?? ''));
    $secret = tl_totp_unpack((string) $user['totp_secret']); // entschlüsseln (Legacy: Klartext)
    $okTotp = $secret !== null && tl_totp_verify($secret, $code);
    $okRecovery = false;
    if (!$okTotp) {
        // Recovery-Code? (Format XXXX-XXXX; wird bei Erfolg verbraucht)
        $hashes = json_decode($user['totp_recovery_json'] ?: '[]', true) ?: [];
        $rest = tl_use_recovery_code($hashes, $code);
        if ($rest !== null) {
            db()->prepare('UPDATE users SET totp_recovery_json = ? WHERE id = ?')
                ->execute([json_encode($rest), $uid]);
            $okRecovery = true;
        }
    }
    if (!$okTotp && !$okRecovery) {
        tl_rate_fail($rlKey, 5);
        json_error('Der Code ist nicht korrekt.', 401);
    }

    tl_rate_clear($rlKey);

    // Alt-Secret (noch Klartext) bei dieser Gelegenheit verschlüsselt nachziehen
    if ($okTotp && $secret !== null && !tl_totp_is_encrypted((string) $user['totp_secret'])) {
        db()->prepare('UPDATE users SET totp_secret = ? WHERE id = ?')
            ->execute([tl_totp_pack($secret), $uid]);
    }

    $remember = !empty($_SESSION['2fa_pending_remember']);
    unset($_SESSION['2fa_pending_uid'], $_SESSION['2fa_pending_remember']);
    login_user($uid);
    if ($remember) {
        remember_issue($uid); // „Angemeldet bleiben" (30 Tage) nur auf Wunsch
    }
    json_out(['ok' => true, 'user' => ['id' => $uid, 'email' => $user['email']],
              'csrf' => csrf_token(), 'usedRecovery' => $okRecovery]);
}
