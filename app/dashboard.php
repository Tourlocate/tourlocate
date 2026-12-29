<?php
// Dashboard: Liste der eigenen Präsentationen mit Anlegen/Öffnen/
// Umbenennen/Löschen. Dynamik über api/presentations.php.
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';

$uid = current_user_id();
if ($uid === null) {
    header('Location: index.php');
    exit;
}
$st = db()->prepare('SELECT email, username, is_admin, is_dpo, prev_login_at FROM users WHERE id = ?');
$st->execute([$uid]);
$me = $st->fetch();
$email = (string) ($me['email'] ?? '');
$username = (string) ($me['username'] ?? '');
$liveEnabled = tl_feature_live_location(); // Standort-Teilen-UI nur zeigen, wenn aktiv
$isAdmin = (int) ($me['is_admin'] ?? 0) === 1;
$isDpo = (int) ($me['is_dpo'] ?? 0) === 1;
$prevLogin = (string) ($me['prev_login_at'] ?? ''); // Zeitpunkt der vorigen Anmeldung (ISO/UTC), '' bei Erstanmeldung
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tourlocate — <?= L('Meine Präsentationen', 'My presentations') ?></title>
<link rel="icon" type="image/png" href="../img/logo.png">
<script>
// Kontosprache an die JS-Karte durchreichen (wie im Editor) — VOR der
// Start-Ansicht-Umleitung, damit die freie Karte (../index.html?app=1) die
// Sprache des Kontos übernimmt und nicht beim zuletzt dort gesetzten Wert bleibt.
try { localStorage.setItem('tl-lang', <?= json_encode(tl_lang()) ?>); } catch(e){}
</script>
<script>
// Start-Ansicht: nur beim ERSTEN Laden pro App-Start (sessionStorage-Flag)
// gemäß Nutzer-Einstellung früh umleiten — läuft im <head>, damit das
// Dashboard bei „Karte"/„Zuletzt" gar nicht erst aufblitzt.
(function(){
  try {
    if (sessionStorage.getItem('tlStartDone')) return;
    sessionStorage.setItem('tlStartDone', '1');
    var sv = localStorage.getItem('tlStartView') || 'dashboard';
    // href (nicht replace): so bleibt das Dashboard in der Historie und die
    // Hardware-Zurück-Taste führt dorthin zurück — sonst säße man auf der Karte
    // ohne Weg zum Konto fest.
    if (sv === 'map') { location.href = '../index.html?app=1'; return; }
    if (sv === 'last') {
      var last = localStorage.getItem('tlLast');
      if (last && last.indexOf('dashboard.php') === -1) location.href = last;
    }
  } catch (e) {}
})();
</script>
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a}
  .bar{display:flex;align-items:center;justify-content:space-between;
       padding:14px 20px;background:#fff;border-bottom:1px solid #e2e8f0}
  .brand{display:flex;align-items:center;gap:10px}
  .brand img{width:32px;height:32px;border-radius:50%}
  .brand strong{font-size:18px}
  .who{font-size:13px;color:#555;margin-right:12px}
  .lang{font-size:12px;margin-right:10px}
  .lang a{color:#889;text-decoration:none}
  .wrap{max-width:820px;margin:24px auto;padding:0 16px}
  .lastlogin{font-size:12px;color:#888;margin:-10px 0 20px;cursor:help}
  .head{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}
  h1{font-size:20px;margin:0}
  button{padding:8px 14px;border:1px solid #cbd2d9;border-radius:7px;background:#fff;
         cursor:pointer;font:inherit}
  button.primary, a.primary{background:#2b6cb0;color:#fff;border:1px solid #2b6cb0;font-weight:600}
  a.primary{display:inline-block;text-decoration:none;padding:8px 14px;border-radius:7px}
  button.danger{color:#c0392b;border-color:#e3b0ab}
  .list{display:flex;flex-direction:column;gap:10px}
  .card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;
        display:flex;align-items:center;justify-content:space-between;gap:12px}
  .card .meta{min-width:0}
  .card .title{font-weight:600;font-size:15px;white-space:nowrap;overflow:hidden;
               text-overflow:ellipsis}
  .card .sub{font-size:12px;color:#667;margin-top:3px}
  .badge{display:inline-block;font-size:11px;background:#e6f0fb;color:#2b6cb0;
         border-radius:20px;padding:1px 8px;margin-left:6px}
  .actions{display:flex;gap:6px;flex:0 0 auto}
  .empty{color:#667;background:#fff;border:1px dashed #cbd2d9;border-radius:10px;
         padding:28px;text-align:center}
  .msg{font-size:13px;color:#c0392b;min-height:1em;margin-top:10px}

  /* Schmale Screens: Karte vertikal stapeln, damit der Titel die volle
     Breite bekommt und die Buttons nicht hineinragen. */
  @media (max-width: 560px){
    .card{flex-direction:column;align-items:stretch;gap:10px}
    .card .title{white-space:normal}      /* langer Name darf umbrechen */
    .actions{flex-wrap:wrap}
    .actions button{flex:1 1 auto}        /* Buttons füllen die Breite */
    .bar{flex-wrap:wrap;gap:8px}
  }
</style>
</head>
<body>
<div class="bar">
  <div class="brand">
    <img src="../img/logo.png" alt="" onerror="this.style.display='none'">
    <strong>Tourlocate</strong>
  </div>
  <div>
    <span class="who" title="<?= htmlspecialchars($email, ENT_QUOTES) ?>"><?= htmlspecialchars($username !== '' ? $username : $email, ENT_QUOTES) ?></span>
    <span class="lang"><?= tl_lang_switcher_setlang() ?></span>
    <a href="hilfe.php" style="margin-right:10px;color:#2b6cb0"><?= L('Hilfe', 'Help') ?></a>
    <?php if ($isAdmin): ?><a href="admin.php" style="margin-right:10px;color:#2b6cb0"><?= L('Administration', 'Administration') ?></a><?php endif; ?>
    <?php if ($isDpo && !$isAdmin): ?><a href="admin.php" style="margin-right:10px;color:#2b6cb0"><?= L('Administration (Einsicht)', 'Administration (view)') ?></a><?php endif; ?>
    <button id="logoutBtn"><?= L('Abmelden', 'Sign out') ?></button>
  </div>
</div>

<div class="wrap">
  <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px">
    <span style="display:flex;flex-direction:column;gap:3px">
      <a href="../index.html?app=1" id="mapBtn" class="primary" style="align-self:flex-start"><?= L('Karte kompakt', 'Compact map') ?></a>
      <span style="font-size:11px;color:#8a94a6;max-width:220px;line-height:1.35"><?= L('(Demoversion; Vollversion nach Konvertierung in Präsentation)', '(Demo version; full version after converting to a presentation)') ?></span>
    </span>
    <label style="font-size:13px;color:#555"><?= L('Beim Start zeigen:', 'Show at startup:') ?>
      <select id="startViewSel" style="margin-left:4px;padding:4px 6px">
        <option value="dashboard"><?= L('Dashboard', 'Dashboard') ?></option>
        <option value="map"><?= L('Karte kompakt', 'Compact map') ?></option>
        <option value="last"><?= L('Zuletzt geöffnet', 'Last opened') ?></option>
      </select>
    </label>
  </div>
<?php if ($prevLogin !== ''): ?>
  <p class="lastlogin" title="<?= L('Zeitpunkt deiner vorherigen Anmeldung. Warst du das nicht, ändere bitte dein Passwort.', 'Time of your previous sign-in. If that was not you, please change your password.') ?>">
    <?= L('Letzte Anmeldung:', 'Last sign-in:') ?>
    <time datetime="<?= htmlspecialchars($prevLogin, ENT_QUOTES) ?>"><?= htmlspecialchars(str_replace('T', ' ', rtrim($prevLogin, 'Z'))) ?> UTC</time>
  </p>
  <script>
  // Serverseitig steht UTC; hier in lokale Zeit/Sprache umformen (Fallback: Rohwert).
  (function () {
    var el = document.querySelector('.lastlogin time');
    if (!el) return;
    var d = new Date(el.getAttribute('datetime'));
    if (!isNaN(d)) el.textContent = d.toLocaleString(<?= json_encode(tl_lang()) ?>);
  })();
  </script>
<?php endif; ?>
  <!-- Nur in der nativen App sichtbar (per JS eingeblendet): EXIF-Hinweis beim
       Speichern von Fotos ins Geräte-Album -->
  <div id="nativeSettings" style="display:none;margin:-10px 0 22px">
    <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#555">
      <input type="checkbox" id="dcimExifChk" style="width:auto;margin:0;flex:none">
      <span><?= L('Beim Speichern von Fotos ins Geräte-Album den EXIF-Hinweis anzeigen', 'Show the EXIF notice when saving photos to the device album') ?></span>
    </label>
  </div>
  <div class="head">
    <h1><?= L('Meine Präsentationen', 'My presentations') ?></h1>
    <button class="primary" id="newBtn"><?= L('+ Neue Präsentation', '+ New presentation') ?></button>
  </div>
  <div class="list" id="list"></div>
  <div class="msg" id="msg"></div>

<?php if ($liveEnabled): ?>
  <h1 style="margin-top:34px;font-size:18px"><?= L('Live-Standort teilen', 'Share live location') ?></h1>
  <div class="card" style="display:block" id="liveCard">
    <!-- Inaktiv: Sitzung starten -->
    <div id="liveStart">
      <div class="sub" style="margin-bottom:10px"><?= L(
        'Teile deinen aktuellen Standort über einen Link — der Empfänger braucht keinen Account. Funktioniert, solange diese Seite geöffnet und im Vordergrund ist (im Hintergrund oder bei gesperrtem Display pausiert die Ortung).',
        'Share your current location via a link — the recipient needs no account. Works while this page is open and in the foreground (location pauses in the background or when the screen is locked).'
      ) ?></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <input id="liveLabel" type="text" maxlength="80" placeholder="<?= L('Bezeichnung (optional)', 'Label (optional)') ?>"
               style="flex:1 1 180px;padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
        <select id="liveTtl" style="padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
          <option value="15"><?= L('15 Minuten', '15 minutes') ?></option>
          <option value="60" selected><?= L('1 Stunde', '1 hour') ?></option>
          <option value="480"><?= L('8 Stunden', '8 hours') ?></option>
        </select>
        <button class="primary" id="liveStartBtn"><?= L('Standort teilen', 'Share location') ?></button>
      </div>
      <label style="display:flex;gap:8px;align-items:flex-start;margin-top:12px;font-size:13px;color:#555;cursor:pointer">
        <input type="checkbox" id="liveRecord" style="margin-top:2px;flex:0 0 auto">
        <span><?= L(
          'Strecke dabei aufzeichnen — der zurückgelegte Weg wird mitgeschrieben und lässt sich am Ende als GPX herunterladen (daraus wird mit einem Import eine Tour). Die Aufzeichnung gehört nur dir und verschwindet mit der Teilen-Sitzung.',
          'Record the track too — the path you travel is logged and can be downloaded as GPX at the end (importing it turns it into a tour). The recording is yours only and is removed together with the sharing session.'
        ) ?></span>
      </label>
      <!-- Nach dem Beenden: die zuletzt aufgezeichnete Strecke noch holen/verwerfen -->
      <div id="liveRecDone" style="display:none;margin-top:14px;padding:12px;border:1px solid #d7e3ef;border-radius:8px;background:#f7fafc">
        <div class="sub" style="margin-bottom:8px" id="liveRecDoneText"><?= L('Zuletzt aufgezeichnete Strecke', 'Last recorded track') ?></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button class="primary" id="liveRecToEditor"><?= L('Als neue Präsentation öffnen', 'Open as new presentation') ?></button>
          <button id="liveRecAppend"><?= L('An bestehende anhängen', 'Append to existing') ?></button>
          <button id="liveRecDownload2"><?= L('Als GPX herunterladen', 'Download as GPX') ?></button>
          <button class="danger" id="liveRecDiscard"><?= L('Verwerfen', 'Discard') ?></button>
        </div>
        <div id="liveRecAppendRow" style="display:none;margin-top:8px;gap:8px;flex-wrap:wrap;align-items:center">
          <select id="liveRecAppendSel" style="flex:1 1 200px;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:inherit"></select>
          <button class="primary" id="liveRecAppendGo"><?= L('Anhängen', 'Append') ?></button>
        </div>
      </div>
    </div>
    <!-- Aktiv: läuft -->
    <div id="liveActive" style="display:none">
      <div class="title"><?= L('Du teilst gerade deinen Standort', 'You are currently sharing your location') ?> <span class="badge">live</span></div>
      <div class="sub" id="liveExpiry" style="margin:4px 0 10px"></div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <input id="liveUrl" type="text" readonly
               style="flex:1 1 220px;padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit;background:#f7f9fb">
        <button id="liveCopyBtn"><?= L('Kopieren', 'Copy') ?></button>
        <button id="liveShareBtn" style="display:none"><?= L('Teilen', 'Share') ?></button>
        <button id="livePreviewBtn"><?= L('Ansicht öffnen', 'Open view') ?></button>
        <button class="danger" id="liveStopBtn"><?= L('Teilen beenden', 'Stop sharing') ?></button>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:8px">
        <span class="sub"><?= L('Verlängern um', 'Extend by') ?></span>
        <select id="liveExtendTtl" style="padding:7px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
          <option value="15"><?= L('15 Minuten', '15 minutes') ?></option>
          <option value="60" selected><?= L('1 Stunde', '1 hour') ?></option>
          <option value="480"><?= L('8 Stunden', '8 hours') ?></option>
        </select>
        <button id="liveExtendBtn"><?= L('Verlängern', 'Extend') ?></button>
      </div>
      <div class="sub" id="liveStatus" style="margin-top:10px"></div>
      <!-- Aufzeichnung läuft (nur sichtbar, wenn beim Start angehakt) -->
      <div id="liveRecRow" style="display:none;margin-top:10px;padding:10px;border:1px solid #d7e3ef;border-radius:8px;background:#f7fafc">
        <div class="sub" style="margin-bottom:8px" id="liveRecInfo"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button class="primary" id="liveRecView"><?= L('Spur live auf Karte ansehen', 'View track live on map') ?></button>
          <button id="liveRecDownload"><?= L('Als GPX herunterladen', 'Download as GPX') ?></button>
        </div>
      </div>
    </div>
    <!-- Auf dem Konto läuft eine Freigabe von einem ANDEREN Gerät -->
    <div id="liveForeign" style="display:none">
      <div class="title"><?= L('Standortfreigabe von einem anderen Gerät', 'Location sharing from another device') ?></div>
      <div class="sub" style="margin:6px 0 12px"><?= L(
        'Auf deinem Konto läuft gerade eine Standortfreigabe, die von einem anderen Gerät aus gestartet wurde. Eine Freigabe wird nie ohne deine Bestätigung von einem Gerät gestartet, an dem du sie nicht aktiv anstößt. Wie möchtest du vorgehen?',
        'Your account currently has a location share that was started from another device. A share is never started without your confirmation from a device where you did not actively initiate it. How would you like to proceed?'
      ) ?></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button id="liveForeignView" class="primary"><?= L('Standort des anderen Geräts anzeigen', 'Show the other device\'s location') ?></button>
        <button id="liveForeignStop" class="danger"><?= L('Freigabe des anderen Geräts beenden', 'Stop the other device\'s sharing') ?></button>
        <button id="liveForeignTakeover"><?= L('Stattdessen dieses Gerät teilen', 'Share this device instead') ?></button>
      </div>
    </div>
    <div class="msg" id="liveMsg"></div>
  </div>

  <!-- Weckruf bei Fremd-Freigabe: einmal pro Freigabe (Token) auffällig, danach
       über „Für diese Freigabe ignorieren" wegklickbar. Die Inline-Karte oben
       bleibt als ruhiger Dauerhinweis. -->
  <div id="liveForeignModal" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px">
    <div role="dialog" aria-modal="true" style="background:#fff;border-radius:12px;padding:22px;max-width:440px;width:100%;box-shadow:0 10px 40px rgba(0,0,0,.3)">
      <div style="font-size:30px;line-height:1;margin-bottom:8px">⚠️</div>
      <strong style="font-size:16px"><?= L('Standortfreigabe von einem anderen Gerät', 'Location sharing from another device') ?></strong>
      <p style="font-size:14px;color:#444;line-height:1.5;margin:8px 0 16px"><?= L(
        'Auf deinem Konto läuft gerade eine Standortfreigabe, die von einem anderen Gerät gestartet wurde. Hast du das nicht selbst getan, hat möglicherweise jemand anderes Zugriff auf dein Konto — beende die Freigabe und ändere dein Passwort.',
        'Your account currently has a location share that was started from another device. If you did not do this yourself, someone else may have access to your account — stop the share and change your password.'
      ) ?></p>
      <div style="display:flex;flex-direction:column;gap:8px">
        <button id="lfmView" class="primary"><?= L('Standort des anderen Geräts anzeigen', 'Show the other device\'s location') ?></button>
        <button id="lfmStop" class="danger"><?= L('Freigabe des anderen Geräts beenden', 'Stop the other device\'s sharing') ?></button>
        <button id="lfmTakeover"><?= L('Stattdessen dieses Gerät teilen', 'Share this device instead') ?></button>
        <button id="lfmIgnore" style="background:none;border:0;color:#667;text-decoration:underline;cursor:pointer;padding:6px;font:inherit"><?= L('Für diese Freigabe ignorieren', 'Ignore for this share') ?></button>
      </div>
    </div>
  </div>
<?php endif; ?>

  <h1 style="margin-top:34px;font-size:18px"><?= L('Sicherheit', 'Security') ?></h1>

<?php if ($username === ''): ?>
  <div class="card" style="display:block;margin-bottom:10px">
    <div class="title"><?= L('Benutzername festlegen', 'Set a username') ?></div>
    <p style="font-size:13px;color:#555;margin:8px 0">
      <?= L('Dein Konto hat noch keinen Benutzernamen. Mit einem Namen kannst du dich künftig per Name ODER E-Mail anmelden.', 'Your account has no username yet. With a username you can sign in by name OR email from now on.') ?>
    </p>
    <div style="display:flex;flex-direction:column;gap:8px;max-width:360px">
      <input id="unNew" type="text" autocomplete="username" minlength="3" maxlength="30"
             placeholder="<?= L('Benutzername (3–30 Zeichen)', 'Username (3–30 characters)') ?>"
             style="padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <div><button class="primary" id="unSaveBtn"><?= L('Benutzername speichern', 'Save username') ?></button></div>
      <div id="unMsg" style="font-size:13px;min-height:1em"></div>
    </div>
  </div>
<?php endif; ?>

  <div class="card" style="display:block;margin-bottom:10px">
    <div class="title"><?= L('Passwort ändern', 'Change password') ?></div>
    <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px;max-width:360px">
      <input id="pwCurrent" type="password" autocomplete="current-password" placeholder="<?= L('Aktuelles Passwort', 'Current password') ?>"
             style="padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <input id="pwNew" type="password" autocomplete="new-password" placeholder="<?= L('Neues Passwort (mind. 12 Zeichen)', 'New password (at least 12 characters)') ?>"
             style="padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <input id="pwNew2" type="password" autocomplete="new-password" placeholder="<?= L('Neues Passwort wiederholen', 'Repeat new password') ?>"
             style="padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <div><button class="primary" id="pwSaveBtn"><?= L('Passwort ändern', 'Change password') ?></button></div>
      <div id="pwMsg" style="font-size:13px;min-height:1em"></div>
    </div>
  </div>

  <div class="card" style="display:block" id="twofaCard">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
      <div class="meta">
        <div class="title"><?= L('Zwei-Faktor-Authentifizierung (2FA)', 'Two-factor authentication (2FA)') ?></div>
        <div class="sub" id="twofaState"><?= L('Lade…', 'Loading…') ?></div>
      </div>
      <div class="actions">
        <button id="twofaEnableBtn" style="display:none"><?= L('Einrichten', 'Set up') ?></button>
        <button id="twofaDisableBtn" class="danger" style="display:none"><?= L('Abschalten', 'Disable') ?></button>
      </div>
    </div>
    <div id="twofaSetup" style="display:none;margin-top:14px;border-top:1px solid #eef2f6;padding-top:14px">
      <p style="font-size:13px;margin:0 0 10px"><?= L(
        'Scanne den QR-Code mit einer Authenticator-App (z. B. Aegis, FreeOTP, Google Authenticator) und bestätige dann unten mit dem <strong>6-stelligen Code</strong>, den die App anzeigt.',
        'Scan the QR code with an authenticator app (e.g. Aegis, FreeOTP, Google Authenticator), then confirm below with the <strong>6-digit code</strong> it shows.'
      ) ?></p>
      <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start">
        <div style="width:180px;height:180px;border:1px solid #e2e8f0;border-radius:8px;display:flex;align-items:center;justify-content:center;overflow:hidden">
          <img id="twofaQr" alt="QR-Code" style="width:100%;height:100%;image-rendering:pixelated;display:none">
          <span id="twofaQrFallback" style="display:none;font-size:12px;color:#92400e;text-align:center;padding:8px"><?= L('QR-Code konnte nicht geladen werden. Bitte das Secret rechts von Hand in der App eingeben.', 'The QR code could not be loaded. Please enter the secret on the right into the app by hand.') ?></span>
        </div>
        <div style="min-width:220px">
          <div style="font-size:12px;color:#667"><?= L('Kannst du nicht scannen? Dann gib diesen Schlüssel <strong>in der App</strong> von Hand ein (nicht in das Feld unten):', 'Can\'t scan? Then enter this key <strong>into the app</strong> by hand (not into the field below):') ?></div>
          <code id="twofaSecret" style="font-size:13px;user-select:all;word-break:break-all"></code>
          <div style="font-size:11px;color:#8a94a0;margin-top:4px"><?= L('Enthält keine Null und keine Eins — nur Buchstaben und die Ziffern 2–7.', 'Contains no zero or one — only letters and the digits 2–7.') ?></div>
          <div style="font-size:12px;color:#667;margin-top:14px"><?= L('6-stelligen Code <strong>aus der App</strong> hier eingeben:', 'Enter the 6-digit code <strong>from the app</strong> here:') ?></div>
          <div style="margin-top:6px;display:flex;gap:6px">
            <input id="twofaCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456"
                   style="width:110px;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
            <button class="primary" id="twofaConfirmBtn"><?= L('Aktivieren', 'Activate') ?></button>
          </div>
          <div id="twofaMsg" style="font-size:13px;color:#c0392b;min-height:1em;margin-top:6px"></div>
        </div>
      </div>
    </div>
    <div id="twofaRecovery" style="display:none;margin-top:14px;border-top:1px solid #eef2f6;padding-top:14px">
      <strong style="color:#1e7d34"><?= L('2FA ist aktiv.', '2FA is active.') ?></strong>
      <p style="font-size:13px;margin:6px 0"><?= L(
        'Bewahre diese Recovery-Codes sicher auf (Passwort-Manager, Ausdruck). Jeder Code funktioniert genau einmal, falls die Authenticator-App verloren geht. <strong>Sie werden nur jetzt angezeigt.</strong>',
        'Keep these recovery codes safe (password manager, printout). Each code works exactly once if the authenticator app is lost. <strong>They are shown only now.</strong>'
      ) ?></p>
      <pre id="twofaCodes" style="background:#f7f9fb;border:1px solid #e2e8f0;border-radius:8px;padding:12px;font-size:14px;user-select:all"></pre>
    </div>
  </div>

  <div class="card" style="display:block" id="privacyCard">
    <div class="title"><?= L('Meine Daten &amp; Konto', 'My data &amp; account') ?></div>
    <p class="sub" style="margin-top:6px"><?= L(
      'Du kannst alle über dich gespeicherten Daten als Datei herunterladen (Auskunft) oder dein Konto mit allen Inhalten endgültig löschen.',
      'You can download all data stored about you as a file (access request) or permanently delete your account with all its content.') ?></p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
      <a class="primary" href="api/auth.php?action=exportdata"><?= L('Meine Daten exportieren', 'Export my data') ?></a>
      <button class="danger" id="deleteAccountBtn"><?= L('Konto löschen', 'Delete account') ?></button>
    </div>
    <div id="deleteAccountBox" style="display:none;margin-top:14px;border-top:1px solid #eef2f6;padding-top:14px;max-width:360px">
      <p style="font-size:13px;color:#c0392b;margin:0 0 8px"><?= L(
        'Das löscht dein Konto und ALLE Präsentationen, Bilder und Verbindungen unwiderruflich.',
        'This permanently deletes your account and ALL presentations, images and connections.') ?></p>
      <input id="deletePw" type="password" autocomplete="current-password" placeholder="<?= L('Aktuelles Passwort zur Bestätigung', 'Current password to confirm') ?>"
             style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
        <button class="danger" id="deleteConfirmBtn"><?= L('Endgültig löschen', 'Delete permanently') ?></button>
        <button id="deleteCancelBtn"><?= L('Abbrechen', 'Cancel') ?></button>
      </div>
      <div id="deleteMsg" style="font-size:13px;color:#c0392b;min-height:1em;margin-top:6px"></div>
    </div>
  </div>
</div>

<footer style="max-width:820px;margin:0 auto 28px;padding:0 16px;text-align:center;font-size:12px;color:#99a2ad">
  <a href="credits.php" style="color:#99a2ad"><?= L('Credits', 'Credits') ?></a> ·
  <a href="impressum.php" style="color:#99a2ad"><?= L('Impressum', 'Legal notice') ?></a> ·
  <a href="datenschutz.php" style="color:#99a2ad"><?= L('Datenschutz', 'Privacy') ?></a> ·
  <a href="serverregeln.php" style="color:#99a2ad"><?= L('Serverregeln', 'Server rules') ?></a>
</footer>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js" defer></script>
<?php if ($liveEnabled): ?>
<script>window.TL_LIVE_CSRF = <?= json_encode($csrf) ?>;</script>
<script src="live-share.js"></script>
<?php endif; ?>
<script>
const CSRF = <?= json_encode($csrf) ?>;
const IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
const LOCALE = <?= json_encode(tl_lang() === 'en' ? 'en-GB' : 'de-DE') ?>;
const LANG = <?= json_encode(tl_lang()) ?>;
// Übersetzte JS-Texte (serverseitig passend zur Kontosprache gewählt)
const T = {
  loadErr:       <?= json_encode(L('Fehler beim Laden.', 'Error while loading.')) ?>,
  error:         <?= json_encode(L('Fehler.', 'Error.')) ?>,
  emptyList:     <?= json_encode(L('Noch keine Präsentation. Leg mit „+ Neue Präsentation“ los.', 'No presentations yet. Start with “+ New presentation”.')) ?>,
  shared:        <?= json_encode(L('geteilt', 'shared')) ?>,
  open:          <?= json_encode(L('Öffnen', 'Open')) ?>,
  rename:        <?= json_encode(L('Umbenennen', 'Rename')) ?>,
  del:           <?= json_encode(L('Löschen', 'Delete')) ?>,
  imgOne:        <?= json_encode(L('Bild', 'image')) ?>,
  imgMany:       <?= json_encode(L('Bilder', 'images')) ?>,
  changedAt:     <?= json_encode(L('geändert', 'changed')) ?>,
  renamePrompt:  <?= json_encode(L('Neuer Name:', 'New name:')) ?>,
  confirmDelete: <?= json_encode(L('Diese Präsentation und ihre Bilder wirklich löschen?', 'Really delete this presentation and its images?')) ?>,
  newPrompt:     <?= json_encode(L('Name der neuen Präsentation:', 'Name of the new presentation:')) ?>,
  newDefault:    <?= json_encode(L('Neue Präsentation', 'New presentation')) ?>,
  logoutShare:   <?= json_encode(L('Du teilst gerade deinen Standort — mit dem Abmelden wird das Teilen beendet. Fortfahren?', 'You are currently sharing your location — signing out will stop sharing. Continue?')) ?>,
  twofaUnavail:  <?= json_encode(L('Status nicht abrufbar.', 'Status unavailable.')) ?>,
  twofaActive:   <?= json_encode(L('Aktiv — beim Anmelden wird zusätzlich ein Code abgefragt.', 'Active — an extra code is required at sign-in.')) ?>,
  twofaLeft1:    <?= json_encode(L('Recovery-Code übrig.', 'recovery code left.')) ?>,
  twofaLeftN:    <?= json_encode(L('Recovery-Codes übrig.', 'recovery codes left.')) ?>,
  twofaAdmin:    <?= json_encode(L('<strong style="color:#b45309">Dringend empfohlen für Admin-Konten.</strong> Dein Konto kann Nutzer verwalten und fremde Inhalte einsehen — sichere es mit 2FA zusätzlich zum Passwort ab.', '<strong style="color:#b45309">Strongly recommended for admin accounts.</strong> Your account can manage users and view others’ content — secure it with 2FA in addition to the password.')) ?>,
  twofaInactive: <?= json_encode(L('Nicht aktiv. Empfohlen — schützt dein Konto zusätzlich zum Passwort.', 'Not active. Recommended — protects your account in addition to the password.')) ?>,
  twofaWrong:    <?= json_encode(L('Der Code stimmt nicht — bitte den aktuellen 6-stelligen Code aus der App eingeben.', 'The code is incorrect — please enter the current 6-digit code from the app.')) ?>,
  twofaDisPw:    <?= json_encode(L('Zum Abschalten der 2FA bitte dein Passwort eingeben:', 'To disable 2FA, please enter your password:')) ?>,
  pwMinLen:      <?= json_encode(L('Das neue Passwort muss mindestens 12 Zeichen lang sein.', 'The new password must be at least 12 characters long.')) ?>,
  pwMismatch:    <?= json_encode(L('Die beiden neuen Passwörter stimmen nicht überein.', 'The two new passwords do not match.')) ?>,
  pwChanged:     <?= json_encode(L('Passwort geändert ✓', 'Password changed ✓')) ?>,
  liveSending:   <?= json_encode(L('Dein Standort wird gesendet, solange diese Seite oder der Editor geöffnet ist.', 'Your location is sent while this page or the editor is open.')) ?>,
  liveEnded:     <?= json_encode(L('Teilen beendet.', 'Sharing stopped.')) ?>,
  recOn:         <?= json_encode(L('Strecke wird aufgezeichnet', 'Recording track')) ?>,
  recPoints:     <?= json_encode(L('Punkte', 'points')) ?>,
  recWaiting:    <?= json_encode(L('warte auf erste Position…', 'waiting for first position…')) ?>,
  recDoneText:   <?= json_encode(L('Zuletzt aufgezeichnete Strecke — jetzt noch sichern, sonst verschwindet sie.', 'Last recorded track — save it now, otherwise it will be gone.')) ?>,
  recDiscardAsk: <?= json_encode(L('Aufgezeichnete Strecke wirklich verwerfen?', 'Really discard the recorded track?')) ?>,
  recEmpty:      <?= json_encode(L('Es wurden keine Punkte aufgezeichnet.', 'No points were recorded.')) ?>,
  recSaved:      <?= json_encode(L('In „Download" gespeichert:', 'Saved to “Download”:')) ?>,
  recShare:      <?= json_encode(L('Teilen', 'Share')) ?>,
  recAppendNone: <?= json_encode(L('Du hast noch keine Präsentation zum Anhängen.', 'You have no presentation to append to yet.')) ?>,
  extended:      <?= json_encode(L('Verlängert ✓', 'Extended ✓')) ?>,
  liveMaxReached:<?= json_encode(L('Maximale Dauer erreicht — nicht weiter verlängerbar.', 'Maximum duration reached — cannot extend further.')) ?>,
  copied:        <?= json_encode(L('Kopiert ✓', 'Copied ✓')) ?>,
  shareTitle:    <?= json_encode(L('Mein Live-Standort', 'My live location')) ?>,
  hours:         <?= json_encode(L('Std.', 'h')) ?>,
  mins:          <?= json_encode(L('Min.', 'min')) ?>,
};

// Sprach-Umschalter (persistiert users.lang, dann Seite neu laden)
document.querySelectorAll('[data-setlang]').forEach(a => {
  a.onclick = async (e) => {
    e.preventDefault();
    await fetch('api/auth.php?action=setlang', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ lang: a.dataset.setlang, csrf: CSRF })
    });
    location.reload();
  };
});

async function api(action, body) {
  const opts = { headers: { 'X-CSRF-Token': CSRF } };
  if (body) {
    opts.method = 'POST';
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify({ ...body, csrf: CSRF });
  }
  const res = await fetch('api/presentations.php?action=' + action, opts);
  return res.json();
}

const msg = document.getElementById('msg');
const listEl = document.getElementById('list');

function fmtDate(iso) {
  const d = new Date(iso);
  return isNaN(d) ? '' : d.toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' });
}
function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }

async function load() {
  msg.textContent = '';
  const data = await api('list');
  if (!data.ok) { msg.textContent = data.error || T.loadErr; return; }
  const items = data.presentations;
  if (!items.length) {
    listEl.innerHTML = '<div class="empty">' + esc(T.emptyList) + '</div>';
    return;
  }
  listEl.innerHTML = items.map(p => `
    <div class="card" data-id="${p.id}">
      <div class="meta">
        <div class="title">${esc(p.title)}${p.shared ? '<span class="badge">' + esc(T.shared) + '</span>' : ''}</div>
        <div class="sub">${p.image_count} ${p.image_count === 1 ? esc(T.imgOne) : esc(T.imgMany)} · ${esc(T.changedAt)} ${esc(fmtDate(p.updated_at))}</div>
      </div>
      <div class="actions">
        <button data-act="open">${esc(T.open)}</button>
        <button data-act="rename">${esc(T.rename)}</button>
        <button class="danger" data-act="delete">${esc(T.del)}</button>
      </div>
    </div>`).join('');
}

listEl.addEventListener('click', async (e) => {
  const btn = e.target.closest('button'); if (!btn) return;
  const card = e.target.closest('.card'); const id = card.dataset.id;
  const act = btn.dataset.act;
  if (act === 'open') {
    location.href = 'editor.php?id=' + id;
  } else if (act === 'rename') {
    const cur = card.querySelector('.title').textContent.replace(T.shared,'').trim();
    const title = prompt(T.renamePrompt, cur);
    if (title === null) return;
    const r = await api('save', { id: Number(id), title });
    if (r.ok) load(); else msg.textContent = r.error || T.error;
  } else if (act === 'delete') {
    if (!confirm(T.confirmDelete)) return;
    const r = await api('delete', { id: Number(id) });
    if (r.ok) load(); else msg.textContent = r.error || T.error;
  }
});

document.getElementById('newBtn').onclick = async () => {
  const title = prompt(T.newPrompt, T.newDefault);
  if (title === null) return;
  const r = await api('create', { title });
  if (r.ok) location.href = 'editor.php?id=' + r.id;
  else msg.textContent = r.error || T.error;
};

document.getElementById('logoutBtn').onclick = async () => {
  // Warnen, wenn gerade geteilt wird — Abmelden beendet das Teilen.
  if (window.TLLiveShare && TLLiveShare.getState().active && !confirm(T.logoutShare)) {
    return;
  }
  await fetch('api/auth.php?action=logout', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
    body: JSON.stringify({ csrf: CSRF })
  });
  location.href = 'index.php';
};

load();

// ==================== 2FA (TOTP) ====================
async function totpApi(action, body) {
  const opts = { headers: { 'X-CSRF-Token': CSRF } };
  if (body) {
    opts.method = 'POST';
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify({ ...body, csrf: CSRF });
  }
  const res = await fetch('api/totp.php?action=' + action, opts);
  return res.json().catch(() => ({}));
}

const twofaState = document.getElementById('twofaState');
const twofaCard = document.getElementById('twofaCard');
const enableBtn = document.getElementById('twofaEnableBtn');
const disableBtn = document.getElementById('twofaDisableBtn');

async function loadTwofa() {
  const s = await totpApi('status');
  if (!s.ok) { twofaState.textContent = T.twofaUnavail; return; }
  if (s.enabled) {
    twofaState.textContent = T.twofaActive + ' ' + s.recoveryLeft + ' '
      + (s.recoveryLeft === 1 ? T.twofaLeft1 : T.twofaLeftN);
    twofaCard.style.borderColor = '';
    twofaCard.style.background = '';
    enableBtn.style.display = 'none';
    disableBtn.style.display = '';
  } else {
    if (IS_ADMIN) {
      // Admin-Konten können fremde Inhalte einsehen und Nutzer verwalten —
      // hier nachdrücklich zur 2FA raten und die Karte hervorheben.
      twofaState.innerHTML = T.twofaAdmin;
      twofaCard.style.borderColor = '#f0b429';
      twofaCard.style.background = '#fffbeb';
    } else {
      twofaState.textContent = T.twofaInactive;
      twofaCard.style.borderColor = '';
      twofaCard.style.background = '';
    }
    enableBtn.style.display = '';
    disableBtn.style.display = 'none';
  }
}

enableBtn.onclick = async () => {
  const s = await totpApi('setup', {});
  if (!s.ok) { msg.textContent = s.error || T.error; return; }
  document.getElementById('twofaSetup').style.display = 'block';
  document.getElementById('twofaSecret').textContent = s.secret.replace(/(.{4})/g, '$1 ').trim();
  // QR aus der otpauth-URI zeichnen (qrcode-generator). Scheitert die
  // Bibliothek, bleibt die manuelle Secret-Eingabe als Fallback.
  const qrImg = document.getElementById('twofaQr');
  const qrFallback = document.getElementById('twofaQrFallback');
  let drawn = false;
  if (window.qrcode) {
    try {
      const qr = qrcode(0, 'M');      // Typ 0 = automatisch, Fehlerkorrektur M
      qr.addData(s.uri);
      qr.make();
      qrImg.src = qr.createDataURL(6, 8); // Zellgröße, Rand
      qrImg.style.display = '';
      qrFallback.style.display = 'none';
      drawn = true;
    } catch (e) { /* unten Fallback */ }
  }
  if (!drawn) {
    qrImg.style.display = 'none';
    qrFallback.style.display = '';
  }
  document.getElementById('twofaCode').focus();
};

document.getElementById('twofaConfirmBtn').onclick = async () => {
  const tm = document.getElementById('twofaMsg');
  tm.textContent = '';
  const s = await totpApi('confirm', { code: document.getElementById('twofaCode').value.trim() });
  if (!s.ok) { tm.textContent = s.error || T.twofaWrong; return; }
  document.getElementById('twofaSetup').style.display = 'none';
  document.getElementById('twofaRecovery').style.display = 'block';
  document.getElementById('twofaCodes').textContent = s.recoveryCodes.join('\n');
  loadTwofa();
};

disableBtn.onclick = async () => {
  const pw = prompt(T.twofaDisPw);
  if (pw === null) return;
  const s = await totpApi('disable', { password: pw });
  if (!s.ok) { msg.textContent = s.error || T.error; return; }
  document.getElementById('twofaRecovery').style.display = 'none';
  loadTwofa();
};

loadTwofa();

// ==================== Passwort ändern ====================
document.getElementById('pwSaveBtn').onclick = async () => {
  const m = document.getElementById('pwMsg');
  m.style.color = '#c0392b'; m.textContent = '';
  const cur = document.getElementById('pwCurrent').value;
  const nw  = document.getElementById('pwNew').value;
  const nw2 = document.getElementById('pwNew2').value;
  if (nw.length < 12) { m.textContent = T.pwMinLen; return; }
  if (nw !== nw2)    { m.textContent = T.pwMismatch; return; }
  const res = await fetch('api/auth.php?action=changepassword', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
    body: JSON.stringify({ current: cur, new: nw, csrf: CSRF })
  });
  const d = await res.json().catch(() => ({}));
  if (d.ok) {
    m.style.color = '#1e7d34';
    m.textContent = T.pwChanged;
    document.getElementById('pwCurrent').value = '';
    document.getElementById('pwNew').value = '';
    document.getElementById('pwNew2').value = '';
  } else {
    m.textContent = d.error || T.error;
  }
};

// Benutzername nachtragen (Karte nur sichtbar, wenn noch keiner gesetzt ist)
const unBtn = document.getElementById('unSaveBtn');
if (unBtn) unBtn.onclick = async () => {
  const m = document.getElementById('unMsg');
  m.style.color = '#c0392b'; m.textContent = '';
  const name = document.getElementById('unNew').value.trim();
  const res = await fetch('api/auth.php?action=setusername', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
    body: JSON.stringify({ username: name, csrf: CSRF })
  });
  const d = await res.json().catch(() => ({}));
  if (d.ok) {
    m.style.color = '#1e7d34';
    m.textContent = <?= json_encode(L('Gespeichert.', 'Saved.')) ?>;
    setTimeout(() => location.reload(), 800);
  } else {
    m.textContent = d.error || T.error;
  }
};

// ==================== Konto löschen (DSGVO) ====================
document.getElementById('deleteAccountBtn').onclick = () => {
  const box = document.getElementById('deleteAccountBox');
  box.style.display = box.style.display === 'none' ? 'block' : 'none';
};
document.getElementById('deleteCancelBtn').onclick = () => {
  document.getElementById('deleteAccountBox').style.display = 'none';
  document.getElementById('deletePw').value = '';
  document.getElementById('deleteMsg').textContent = '';
};
document.getElementById('deleteConfirmBtn').onclick = async () => {
  const m = document.getElementById('deleteMsg'); m.textContent = '';
  const pw = document.getElementById('deletePw').value;
  if (!pw) { m.textContent = <?= json_encode(L('Bitte Passwort eingeben.', 'Please enter your password.')) ?>; return; }
  if (!confirm(<?= json_encode(L('Konto und alle Daten wirklich endgültig löschen?', 'Really delete your account and all data permanently?')) ?>)) return;
  const res = await fetch('api/auth.php?action=deleteaccount', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
    body: JSON.stringify({ password: pw, csrf: CSRF })
  });
  const d = await res.json().catch(() => ({}));
  if (d.ok) { location.href = 'index.php'; }
  else { m.textContent = d.error || T.error; }
};

<?php if ($liveEnabled): ?>
// ==================== Live-Standort teilen ====================
// watchPosition/Ping/Hinweis-Banner/Fortsetzen liegen im gemeinsamen
// Motor live-share.js (window.TLLiveShare). Hier nur die Dashboard-UI.
const liveStartEl   = document.getElementById('liveStart');
const liveActiveEl  = document.getElementById('liveActive');
const liveForeignEl = document.getElementById('liveForeign');
const liveMsg      = document.getElementById('liveMsg');
const liveStatus   = document.getElementById('liveStatus');
const liveUrlInp   = document.getElementById('liveUrl');

// Teilen über die native App ODER den Browser. In der Capacitor-App stellt die
// Android-WebView `navigator.share` NICHT bereit → dort das native Share-Plugin
// nutzen (öffnet die System-App-Auswahl). Im echten Mobil-Browser (iOS-Safari,
// DuckDuckGo-Android) greift die Web-Share-API. Auf dem Desktop: keins von beiden.
function tlNativeShare() {
  const Cap = window.Capacitor;
  return (Cap && Cap.isNativePlatform && Cap.isNativePlatform()
    && Cap.Plugins && Cap.Plugins.Share) ? Cap.Plugins.Share : null;
}
function tlCanShare() { return !!tlNativeShare() || !!navigator.share; }
async function tlShare(opts) {
  const S = tlNativeShare();
  if (S) { await S.share(opts); return; }
  await navigator.share(opts);
}

function liveTickExpiry() {
  const st = TLLiveShare.getState();
  if (!st.active || !st.expiresAt) return;
  const ms = new Date(st.expiresAt).getTime() - Date.now();
  if (ms <= 0) return; // Auto-Stopp erledigt der Motor
  const min = Math.ceil(ms / 60000);
  const end = new Date(st.expiresAt).toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' });
  const rest = (min >= 60 ? Math.round(min/60) + ' ' + T.hours : min + ' ' + T.mins);
  document.getElementById('liveExpiry').textContent = (LANG === 'en')
    ? ('Expires at ' + end + ' (' + rest + ' left).')
    : ('Läuft ab um ' + end + ' Uhr (noch ' + rest + ').');
}

// Fremd-Freigabe-Weckruf: einmal pro Freigabe (Token) auffällig als Popup,
// danach über „Für diese Freigabe ignorieren" (localStorage) wegklickbar. Eine
// NEUE Freigabe hat einen neuen Token und ploppt wieder auf (Sicherheitssignal).
const FOREIGN_DISMISS_KEY = 'tlForeignDismissToken';
const liveForeignModal = document.getElementById('liveForeignModal');
function foreignDismissed(tok) {
  try { return localStorage.getItem(FOREIGN_DISMISS_KEY) === tok; } catch (e) { return false; }
}
function openForeignModal()  { liveForeignModal.style.display = 'flex'; }
function closeForeignModal() { liveForeignModal.style.display = 'none'; }

// ---- Strecken-Aufzeichnung (Ergänzung zum Teilen) ----
const LAST_REC_KEY = 'tlLiveLastRec'; // Token der zuletzt aufgezeichneten Spur
const liveRecRow      = document.getElementById('liveRecRow');
const liveRecInfo     = document.getElementById('liveRecInfo');
const liveRecDoneEl   = document.getElementById('liveRecDone');
function lastRecToken() { try { return localStorage.getItem(LAST_REC_KEY) || ''; } catch (e) { return ''; } }
function setLastRec(tok) { try { tok ? localStorage.setItem(LAST_REC_KEY, tok) : localStorage.removeItem(LAST_REC_KEY); } catch (e) {} }
async function liveApi(action, body) {
  const opts = { headers: { 'X-CSRF-Token': CSRF } };
  if (body) { opts.method = 'POST'; opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify({ ...body, csrf: CSRF }); }
  const res = await fetch('api/live.php?action=' + action, opts);
  return res.json().catch(() => ({}));
}
function trackGpxUrl(tok) { return 'api/live.php?action=track&t=' + encodeURIComponent(tok) + '&format=gpx'; }
function gpxFilename() { return 'tourlocate-strecke-' + new Date().toISOString().slice(0, 10) + '.gpx'; }
function blobToBase64(blob) {
  return new Promise((resolve, reject) => {
    const r = new FileReader();
    r.onload = () => resolve(String(r.result).split(',')[1] || '');
    r.onerror = reject; r.readAsDataURL(blob);
  });
}
// Teilen der gespeicherten Datei (Filesystem-CACHE + Share-Plugin der App).
async function nativeShareGpx(fn, blob) {
  const { Filesystem, Share } = window.Capacitor.Plugins;
  const b64 = await blobToBase64(blob);
  const res = await Filesystem.writeFile({ path: fn, data: b64, directory: 'CACHE' });
  await Share.share({ title: fn, files: [res.uri] });
}
// Bestätigungs-Overlay „In Downloads gespeichert" mit „Teilen" (wie die Exporte).
function showGpxSaved(fn, blob) {
  document.getElementById('tl-recdl')?.remove();
  const box = document.createElement('div');
  box.id = 'tl-recdl';
  box.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:99999;background:#111;color:#fff;border-radius:10px;padding:12px;font:14px/1.35 system-ui,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.4);display:flex;flex-direction:column;gap:8px';
  const msg = document.createElement('div');
  msg.innerHTML = '<strong>' + T.recSaved + '</strong> ' + fn;
  const row = document.createElement('div');
  row.style.cssText = 'display:flex;gap:8px;align-items:center';
  const mk = (label, bg, ml) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = label; b.style.cssText = 'padding:8px 12px;border:0;border-radius:8px;background:' + (bg || '#2b6cb0') + ';color:#fff;font:inherit;cursor:pointer' + (ml ? ';margin-left:auto' : ''); return b; };
  const canShare = !!(window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.Filesystem && window.Capacitor.Plugins.Share);
  if (canShare) { const sb = mk(T.recShare); sb.onclick = () => nativeShareGpx(fn, blob).catch(() => {}); row.appendChild(sb); }
  const cb = mk('×', '#444', true); cb.onclick = () => box.remove(); row.appendChild(cb);
  box.append(msg, row); document.body.appendChild(box);
  setTimeout(() => box.remove(), 12000);
}
// GPX herunterladen — in der nativen App in den Download-Ordner (die WebView
// kann blob-/<a download>-Exporte nicht speichern), sonst normaler Browser-Download.
async function downloadTrack(tok) {
  if (!tok) return;
  const cap = window.Capacitor;
  const native = cap && cap.isNativePlatform && cap.isNativePlatform() && cap.Plugins;
  if (native && cap.Plugins.SaveToDownloads) {
    try {
      const res = await fetch(trackGpxUrl(tok), { cache: 'no-store' });
      const blob = await res.blob();
      const fn = gpxFilename();
      await cap.Plugins.SaveToDownloads.save({ fileName: fn, data: await blobToBase64(blob), mimeType: 'application/gpx+xml' });
      showGpxSaved(fn, blob);
      return;
    } catch (e) { /* Rückfall: Browser-Download */ }
  }
  const a = document.createElement('a');
  a.href = trackGpxUrl(tok); a.download = gpxFilename();
  document.body.appendChild(a); a.click(); a.remove();
}
function recCountText(points, km) {
  const n = points || 0;
  const kmTxt = (km != null && km > 0) ? (' · ' + km.toFixed(1) + ' km') : '';
  return n > 0 ? (T.recOn + ' · ' + n + ' ' + T.recPoints + kmTxt) : (T.recOn + ' · ' + T.recWaiting);
}

// Karte an den Motor-Zustand anpassen (aktiv / fremd / inaktiv)
TLLiveShare.onChange((st) => {
  if (st.foreign) {
    // Auf dem Konto läuft eine Freigabe eines ANDEREN Geräts → fragen.
    liveStartEl.style.display = 'none';
    liveActiveEl.style.display = 'none';
    liveForeignEl.style.display = 'block';
    liveRecDoneEl.style.display = 'none';
    // Einmaliger Weckruf pro Freigabe, sofern nicht schon weggeklickt.
    if (!foreignDismissed(st.foreign.token)) openForeignModal(); else closeForeignModal();
  } else if (st.active) {
    closeForeignModal();
    liveForeignEl.style.display = 'none';
    liveStartEl.style.display = 'none';
    liveActiveEl.style.display = 'block';
    liveRecDoneEl.style.display = 'none';
    liveUrlInp.value = TLLiveShare.urlFor(st.token);
    if (tlCanShare()) document.getElementById('liveShareBtn').style.display = '';
    liveStatus.textContent = T.liveSending;
    // Aufzeichnung: Zeile zeigen und Token merken (für „nach dem Beenden")
    if (st.recording) {
      setLastRec(st.token);
      liveRecRow.style.display = 'block';
      liveRecInfo.textContent = recCountText(0, 0);
      refreshRecCount();
    } else {
      liveRecRow.style.display = 'none';
    }
    liveTickExpiry();
  } else {
    closeForeignModal();
    liveForeignEl.style.display = 'none';
    liveActiveEl.style.display = 'none';
    liveRecRow.style.display = 'none';
    liveStartEl.style.display = 'block';
    // Gibt es eine frisch beendete, noch nicht gesicherte Aufzeichnung? → anbieten.
    liveRecDoneEl.style.display = lastRecToken() ? 'block' : 'none';
  }
});

// Punktzahl der laufenden Aufzeichnung aktualisieren (leichtes Polling).
async function refreshRecCount() {
  const st = TLLiveShare.getState();
  if (!st.active || !st.recording) return;
  try {
    const d = await liveApi('status');
    if (d && d.ok && d.share && d.share.recording) {
      liveRecInfo.textContent = recCountText(d.share.points, 0);
    }
  } catch (e) {}
}
setInterval(() => { const st = TLLiveShare.getState(); if (st.active && st.recording) refreshRecCount(); }, 8000);

// GPX-Downloads (laufend / zuletzt) + Verwerfen
// „Spur live ansehen" öffnet dieselbe Live-Ansicht wie „Ansicht öffnen"
// (dort wird bei aktiver Aufzeichnung die wachsende Spur mitgezeichnet) —
// an den vorhandenen Knopf delegieren, damit die native-App-Logik greift.
document.getElementById('liveRecView').onclick = () => document.getElementById('livePreviewBtn').click();
document.getElementById('liveRecDownload').onclick = () => { const st = TLLiveShare.getState(); if (st.token) downloadTrack(st.token); };
document.getElementById('liveRecDownload2').onclick = () => downloadTrack(lastRecToken());
// Aufzeichnung als neue Präsentation im Editor öffnen (Track-Übergabe per
// sessionStorage; der Editor holt die Punkte selbst vom Server und legt
// Start-/Ziel-Station + die Spur als Verbindung an).
document.getElementById('liveRecToEditor').onclick = () => {
  const tok = lastRecToken();
  if (!tok) return;
  try { sessionStorage.setItem('tlTrackHandoff', JSON.stringify({ token: tok })); }
  catch (e) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = T.error; return; }
  location.href = 'editor.php?new=1';
};
// An bestehende Präsentation anhängen: Auswahlliste einblenden …
document.getElementById('liveRecAppend').onclick = async () => {
  liveMsg.textContent = '';
  const row = document.getElementById('liveRecAppendRow');
  const sel = document.getElementById('liveRecAppendSel');
  const data = await api('list');
  const items = (data && data.ok && Array.isArray(data.presentations)) ? data.presentations : [];
  if (!items.length) { liveMsg.style.color = '#667'; liveMsg.textContent = T.recAppendNone; return; }
  sel.innerHTML = items.map(p => `<option value="${p.id}">${esc(p.title)}</option>`).join('');
  row.style.display = 'flex';
};
// … und ausgewählte Präsentation im Editor um die Strecke ergänzen.
document.getElementById('liveRecAppendGo').onclick = () => {
  const tok = lastRecToken();
  const id = document.getElementById('liveRecAppendSel').value;
  if (!tok || !id) return;
  try { sessionStorage.setItem('tlTrackHandoff', JSON.stringify({ token: tok, mode: 'append', targetId: Number(id) })); }
  catch (e) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = T.error; return; }
  location.href = 'editor.php?id=' + id;
};
document.getElementById('liveRecDiscard').onclick = async () => {
  const tok = lastRecToken();
  if (!tok || !confirm(T.recDiscardAsk)) return;
  try { await liveApi('trackdelete', { token: tok }); } catch (e) {}
  setLastRec('');
  liveRecDoneEl.style.display = 'none';
};
document.getElementById('liveRecDoneText').textContent = T.recDoneText;

// Popup-Aktionen (spiegeln die Inline-Knöpfe). „Anzeigen" öffnet nur einen Tab
// und lässt das Popup offen; die anderen lösen den Zustand auf und schließen.
document.getElementById('lfmView').onclick = () => {
  const st = TLLiveShare.getState();
  if (st.foreign) window.open(TLLiveShare.urlFor(st.foreign.token), '_blank', 'noopener');
};
document.getElementById('lfmStop').onclick = async () => {
  closeForeignModal();
  await TLLiveShare.stopForeign();
  liveMsg.style.color = '#667'; liveMsg.textContent = T.liveEnded;
};
document.getElementById('lfmTakeover').onclick = async () => {
  closeForeignModal();
  const label = document.getElementById('liveLabel').value.trim();
  const ttl = Number(document.getElementById('liveTtl').value);
  const record = document.getElementById('liveRecord').checked;
  const d = await TLLiveShare.start(label, ttl, { replace: true, record });
  if (!d.ok) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = d.error || T.error; }
};
document.getElementById('lfmIgnore').onclick = () => {
  const st = TLLiveShare.getState();
  if (st.foreign) { try { localStorage.setItem(FOREIGN_DISMISS_KEY, st.foreign.token); } catch (e) {} }
  closeForeignModal();
};
// Klick auf den abgedunkelten Hintergrund schließt das Popup (bleibt aber bis
// zum nächsten Laden „nicht ignoriert" — die Inline-Karte zeigt es weiter an).
liveForeignModal.addEventListener('click', (e) => { if (e.target === liveForeignModal) closeForeignModal(); });

// Fremd-Sitzung (anderes Gerät): a) anzeigen  b) beenden  c) übernehmen
document.getElementById('liveForeignView').onclick = () => {
  const st = TLLiveShare.getState();
  if (st.foreign) window.open(TLLiveShare.urlFor(st.foreign.token), '_blank', 'noopener');
};
document.getElementById('liveForeignStop').onclick = async () => {
  liveMsg.textContent = '';
  await TLLiveShare.stopForeign();
  liveMsg.style.color = '#667'; liveMsg.textContent = T.liveEnded;
};
document.getElementById('liveForeignTakeover').onclick = async () => {
  liveMsg.textContent = '';
  const label = document.getElementById('liveLabel').value.trim();
  const ttl = Number(document.getElementById('liveTtl').value);
  const record = document.getElementById('liveRecord').checked;
  const d = await TLLiveShare.start(label, ttl, { replace: true, record });
  if (!d.ok) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = d.error || T.error; }
};
setInterval(liveTickExpiry, 1000);

document.getElementById('liveStartBtn').onclick = async () => {
  liveMsg.textContent = '';
  const label = document.getElementById('liveLabel').value.trim();
  const ttl = Number(document.getElementById('liveTtl').value);
  const record = document.getElementById('liveRecord').checked;
  const d = await TLLiveShare.start(label, ttl, { record });
  if (!d.ok) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = d.error || T.error; }
};

document.getElementById('liveStopBtn').onclick = async () => {
  await TLLiveShare.stop();
  liveMsg.style.color = '#667';
  liveMsg.textContent = T.liveEnded;
};

document.getElementById('liveExtendBtn').onclick = async () => {
  const ttl = Number(document.getElementById('liveExtendTtl').value);
  const d = await TLLiveShare.extend(ttl);
  if (!d.ok) { liveMsg.style.color = '#c0392b'; liveMsg.textContent = d.error || T.error; return; }
  liveTickExpiry();
  if (d.capped) { liveMsg.style.color = '#8a5a00'; liveMsg.textContent = T.liveMaxReached; }
  const b = document.getElementById('liveExtendBtn');
  const t = b.textContent; b.textContent = T.extended;
  setTimeout(() => { b.textContent = t; }, 1500);
};

document.getElementById('liveCopyBtn').onclick = async () => {
  try { await navigator.clipboard.writeText(liveUrlInp.value); }
  catch (e) { liveUrlInp.select(); document.execCommand('copy'); }
  const b = document.getElementById('liveCopyBtn');
  const t = b.textContent; b.textContent = T.copied;
  setTimeout(() => { b.textContent = t; }, 1500);
};

document.getElementById('liveShareBtn').onclick = async () => {
  try { await tlShare({ title: T.shareTitle, url: liveUrlInp.value }); }
  catch (e) { /* Nutzer hat abgebrochen — ignorieren */ }
};

// Dieselbe Ansicht wie der Empfänger (mit Zurück-Link).
// - In der nativen App: im SYSTEM-Browser öffnen (LiveShare.openExternal) —
//   die App bleibt auf der Teilen-Seite, der native Upload-Dienst sendet
//   weiter, und der Eigencheck zeigt die echten Live-Updates.
// - Im Browser: wie bisher in derselben Seite navigieren. Hinweis: Dort
//   pausiert währenddessen das Senden der eigenen Position — beim Zurück-
//   kehren zum Dashboard läuft es automatisch wieder an.
document.getElementById('livePreviewBtn').onclick = () => {
  const st = TLLiveShare.getState();
  if (!st.active) return;
  const url = TLLiveShare.urlFor(st.token) + '&preview=1';
  const Cap = window.Capacitor;
  const LS = Cap && Cap.isNativePlatform && Cap.isNativePlatform()
    && Cap.Plugins && Cap.Plugins.LiveShare;
  if (LS && LS.openExternal) {
    LS.openExternal({ url }).catch(() => { location.href = url; });
  } else {
    location.href = url;
  }
};
<?php endif; ?>

// Start-Ansicht-Auswahl: speichern/laden (localStorage, pro Gerät).
(function(){
  var sel = document.getElementById('startViewSel');
  if (!sel) return;
  try { sel.value = localStorage.getItem('tlStartView') || 'dashboard'; } catch(e){}
  sel.onchange = function(){ try { localStorage.setItem('tlStartView', sel.value); } catch(e){} };
})();

// Native-App-Einstellung: EXIF-Hinweis beim Album-Speichern (dcimExifInfo in
// map-settings, Schlüssel tl-dcimExifInfo). Nur in der Capacitor-App zeigen.
(function(){
  var Cap = window.Capacitor;
  if (!(Cap && Cap.isNativePlatform && Cap.isNativePlatform())) return;
  document.getElementById('nativeSettings').style.display = '';
  var chk = document.getElementById('dcimExifChk');
  try { chk.checked = (localStorage.getItem('tl-dcimExifInfo') || 'on') !== 'off'; }
  catch(e){ chk.checked = true; }
  chk.onchange = function(){
    try { localStorage.setItem('tl-dcimExifInfo', chk.checked ? 'on' : 'off'); } catch(e){}
  };
})();
// Diese Seite als „zuletzt geöffnet" merken (für die Start-Ansicht „Zuletzt").
try { localStorage.setItem('tlLast', location.pathname + location.search); } catch(e){}
</script>
</body>
</html>
