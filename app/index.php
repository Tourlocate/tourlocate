<?php
// Einstiegsseite der User-Version: angemeldet → weiter zum Dashboard,
// sonst Login-/Registrierungsformular.
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';

// Sprachumschaltung (?lang=de|en) für nicht angemeldete Besucher: Cookie
// setzen + sauber neu laden.
if (tl_handle_lang_switch()) {
    exit;
}

if (current_user_id() !== null) {
    header('Location: dashboard.php');
    exit;
}
$csrf = csrf_token();

// Frische Instanz ohne Admin → GUI-Erst-Einrichtung (statt Login/Registrierung).
// Das erste hier angelegte Konto wird sofort Administrator; danach greift der
// normale Ablauf, und die Einrichtungsmaske ist dauerhaft weg.
$setupNeeded = !tl_admin_exists();

// Registrierung: Modus + ggf. mitgeschickter Einladungs-Token
$regMode = tl_registration_mode();
$inviteToken = trim((string) ($_GET['invite'] ?? ''));
$inviteValid = false;
if ($regMode === 'invite' && $inviteToken !== '') {
    $st = db()->prepare('SELECT 1 FROM invites WHERE token = ? AND used_by IS NULL');
    $st->execute([$inviteToken]);
    $inviteValid = (bool) $st->fetchColumn();
}
// Selbstregistrierung möglich? (offen; oder Einladung mit gültigem Token)
$canRegister = $regMode === 'open' || ($regMode === 'invite' && $inviteValid);
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tourlocate — <?= L('Anmelden', 'Sign in') ?></title>
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a;
       display:flex;min-height:100vh;align-items:center;justify-content:center;padding:16px}
  .card{background:#fff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.1);
        padding:28px 26px;width:100%;max-width:360px}
  .lang{text-align:right;font-size:12px;margin-bottom:4px}
  .lang a{color:#889;text-decoration:none}
  .brand{display:flex;align-items:center;gap:10px;margin-bottom:18px}
  .brand img{width:36px;height:36px;border-radius:50%}
  .brand strong{font-size:20px}
  h1{font-size:16px;margin:0 0 14px;font-weight:600}
  label{display:block;font-size:13px;margin:10px 0 4px;color:#444}
  input{width:100%;box-sizing:border-box;padding:9px 10px;border:1px solid #cbd2d9;
        border-radius:7px;font:inherit}
  button{width:100%;margin-top:16px;padding:10px;border:0;border-radius:7px;
         background:#2b6cb0;color:#fff;font:inherit;font-weight:600;cursor:pointer}
  button:disabled{opacity:.6;cursor:not-allowed}
  .switch{margin-top:14px;font-size:13px;text-align:center;color:#555}
  .switch a{color:#2b6cb0;cursor:pointer;text-decoration:underline}
  .msg{margin-top:12px;font-size:13px;min-height:1em}
  .msg.err{color:#c0392b}
  .msg.ok{color:#1e7d34}
</style>
</head>
<body>
<div class="card">
  <div class="lang"><?= tl_lang_switcher_links() ?></div>
  <div class="brand">
    <img src="../img/logo.png" alt="" onerror="this.style.display='none'">
    <strong>Tourlocate</strong>
  </div>
  <h1 id="formTitle"><?= L('Anmelden', 'Sign in') ?></h1>
  <p id="setupNote" style="display:none;font-size:13px;color:#555;margin:0 0 12px">
    <?= L('Erstes Konto dieser Instanz — es wird automatisch Administrator.', 'First account on this instance — it becomes the administrator automatically.') ?>
  </p>
  <form id="authForm" autocomplete="on">
    <label id="usernameLabel" for="username" style="display:none"><?= L('Benutzername', 'Username') ?></label>
    <input id="username" name="username" type="text" autocomplete="username"
           minlength="3" maxlength="30" style="display:none">
    <label id="emailLabel" for="email"><?= L('Benutzername oder E-Mail', 'Username or email') ?></label>
    <input id="email" name="email" type="text" required autocomplete="username">
    <label for="password"><?= L('Passwort', 'Password') ?></label>
    <input id="password" name="password" type="password" required
           autocomplete="current-password" minlength="8">
    <div id="totpRow" style="display:none">
      <label for="totpCode"><?= L('Code aus der Authenticator-App (oder Recovery-Code)', 'Code from your authenticator app (or a recovery code)') ?></label>
      <input id="totpCode" type="text" inputmode="numeric" autocomplete="one-time-code"
             placeholder="123456">
    </div>
    <label id="rememberRow" style="display:flex;align-items:center;gap:8px;font-weight:normal;margin:6px 0">
      <input type="checkbox" id="rememberChk" style="width:auto;margin:0;flex:none"> <?= L('Angemeldet bleiben', 'Stay signed in') ?>
    </label>
    <!-- Nur im Registrieren-Modus sichtbar; Pflicht (required + Server-Prüfung) -->
    <label id="rulesRow" style="display:none;align-items:center;gap:8px;font-weight:normal;margin:6px 0">
      <input type="checkbox" id="rulesChk" style="width:auto;margin:0;flex:none">
      <span><?= L('Ich akzeptiere die', 'I accept the') ?> <a href="serverregeln.php" target="_blank" rel="noopener"><?= L('Serverregeln', 'server rules') ?></a></span>
    </label>
    <button type="submit" id="submitBtn"><?= L('Anmelden', 'Sign in') ?></button>
  </form>
  <div class="switch" id="switchLine">
    <?php if ($canRegister): ?><?= L('Noch kein Konto?', 'No account yet?') ?> <a id="switchLink"><?= L('Registrieren', 'Sign up') ?></a>
    <?php elseif ($regMode === 'invite'): ?><span style="color:#889"><?= L('Registrierung nur mit Einladung.', 'Registration by invitation only.') ?></span>
    <?php endif; ?>
  </div>
  <div class="switch" id="forgotLine"><a id="forgotLink"><?= L('Passwort vergessen?', 'Forgot password?') ?></a></div>
  <!-- Produkt-/Empfangsseite (instanz-unabhängig, auf GitHub Pages): erklärt
       Tourlocate, verlinkt Demo, Doku und Versionsvergleich. -->
  <div class="switch" id="aboutLine"><a href="https://tourlocate.github.io/tourlocate/start.html" target="_blank" rel="noopener"><?= L('Was ist Tourlocate?', 'What is Tourlocate?') ?> →</a></div>
  <!-- Kostenlose, konten­lose Demo (statische Planer-App auf GitHub Pages). -->
  <div class="switch" id="demoLine"><a href="https://tourlocate.github.io/tourlocate/" target="_blank" rel="noopener"><?= L('Ohne Konto ausprobieren', 'Try it without an account') ?> →</a></div>
  <!-- Online-Dokumentation (Starlight auf GitHub Pages): Anleitung + Betrieb. -->
  <div class="switch" id="docLine"><a href="https://tourlocate.github.io/docs/" target="_blank" rel="noopener"><?= L('Auf eigenem Server einrichten', 'Set up on your own server') ?> →</a></div>
  <div id="forgotBox" style="display:none;margin-top:12px;border-top:1px solid #eef2f6;padding-top:12px">
    <label for="forgotEmail"><?= L('E-Mail für den Link zum Zurücksetzen', 'Email for the reset link') ?></label>
    <input id="forgotEmail" type="email" autocomplete="email">
    <button type="button" id="forgotSendBtn"><?= L('Link senden', 'Send link') ?></button>
    <div class="msg" id="forgotMsg"></div>
  </div>
  <div class="msg" id="msg"></div>
  <div style="margin-top:16px;text-align:center;font-size:12px">
    <a href="credits.php" style="color:#889"><?= L('Credits', 'Credits') ?></a> ·
    <a href="impressum.php" style="color:#889"><?= L('Impressum', 'Legal notice') ?></a> ·
    <a href="datenschutz.php" style="color:#889"><?= L('Datenschutz', 'Privacy') ?></a> ·
    <a href="serverregeln.php" style="color:#889"><?= L('Serverregeln', 'Server rules') ?></a>
    <span id="serverSwitchWrap" style="display:none"> ·
      <a id="serverSwitchLink" style="color:#889;cursor:pointer"><?= L('Server wechseln', 'Switch server') ?></a></span>
  </div>
</div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
const LANG = <?= json_encode(tl_lang()) ?>; // bei der Registrierung ans Konto
// Übersetzte JS-Texte (serverseitig passend zur Seitensprache gewählt)
const T = {
  login:        <?= json_encode(L('Anmelden', 'Sign in')) ?>,
  createAcct:   <?= json_encode(L('Konto erstellen', 'Create account')) ?>,
  register:     <?= json_encode(L('Registrieren', 'Sign up')) ?>,
  noAcct:       <?= json_encode(L('Noch kein Konto?', 'No account yet?')) ?>,
  haveAcct:     <?= json_encode(L('Schon ein Konto?', 'Already have an account?')) ?>,
  minChars:     <?= json_encode(L('mind. 12 Zeichen', 'at least 12 characters')) ?>,
  moment:       <?= json_encode(L('Moment…', 'One moment…')) ?>,
  sent:         <?= json_encode(L('Gesendet.', 'Sent.')) ?>,
  error:        <?= json_encode(L('Fehler.', 'Error.')) ?>,
  connErr:      <?= json_encode(L('Verbindungsfehler: ', 'Connection error: ')) ?>,
  success:      <?= json_encode(L('Erfolgreich — weiter…', 'Success — continuing…')) ?>,
  confirmCode:  <?= json_encode(L('Code bestätigen', 'Confirm code')) ?>,
  switchServer: <?= json_encode(L('Verbindung zu diesem Server trennen und einen anderen wählen?', 'Disconnect from this server and choose a different one?')) ?>,
  emailLabel:      <?= json_encode(L('E-Mail', 'Email')) ?>,
  usernameOrEmail: <?= json_encode(L('Benutzername oder E-Mail', 'Username or email')) ?>,
  setupTitle:      <?= json_encode(L('Administrator einrichten', 'Set up administrator')) ?>,
  setupBtn:        <?= json_encode(L('Einrichten & anmelden', 'Set up & sign in')) ?>,
};
let mode = 'login'; // 'login' | 'register'

const title = document.getElementById('formTitle');
const submitBtn = document.getElementById('submitBtn');
const switchLine = document.getElementById('switchLine');
const switchLink = document.getElementById('switchLink');
const pwInput = document.getElementById('password');
const msg = document.getElementById('msg');
const rememberChk = document.getElementById('rememberChk');
// In der nativen App standardmäßig angehakt (Komfort). Im Browser bewusst AUS
// (Opt-in): Das Dauer-Login-Cookie wird nur auf aktiven Wunsch gesetzt — so ist
// kein Einwilligungs-Banner nötig.
if (window.Capacitor && window.Capacitor.isNativePlatform && window.Capacitor.isNativePlatform()) {
  rememberChk.checked = true;
}

const rulesRow = document.getElementById('rulesRow');
const rulesChk = document.getElementById('rulesChk');
const usernameInput = document.getElementById('username');
const usernameLabel = document.getElementById('usernameLabel');
const emailInput = document.getElementById('email');
const emailLabel = document.getElementById('emailLabel');
const setupNote = document.getElementById('setupNote');
const rememberRow = document.getElementById('rememberRow');

const CAN_REGISTER = <?= $canRegister ? 'true' : 'false' ?>;

// m: 'login' | 'register' | 'setup'
function setMode(m) {
  mode = m;
  const isReg = (m === 'register');
  const isSetup = (m === 'setup');
  const wantsName = isReg || isSetup;    // Benutzername-Feld sichtbar + Pflicht
  const strictEmail = isReg || isSetup;  // Kennungsfeld ist dann strikt E-Mail

  usernameInput.style.display = wantsName ? '' : 'none';
  usernameLabel.style.display = wantsName ? '' : 'none';
  usernameInput.required = wantsName;

  emailLabel.textContent = strictEmail ? T.emailLabel : T.usernameOrEmail;
  emailInput.type = strictEmail ? 'email' : 'text';
  emailInput.autocomplete = strictEmail ? 'email' : 'username';

  // Serverregeln-Häkchen nur bei normaler Registrierung (dort Pflicht)
  rulesRow.style.display = isReg ? 'flex' : 'none';
  rulesChk.required = isReg;

  setupNote.style.display = isSetup ? '' : 'none';
  rememberRow.style.display = isSetup ? 'none' : '';

  if (m === 'login') {
    title.textContent = T.login;
    submitBtn.textContent = T.login;
    pwInput.autocomplete = 'current-password';
    pwInput.minLength = 8;         // Bestandskonten (8–11 Zeichen) nicht aussperren
    pwInput.placeholder = '';
  } else {
    title.textContent = isSetup ? T.setupTitle : T.createAcct;
    submitBtn.textContent = isSetup ? T.setupBtn : T.register;
    pwInput.autocomplete = 'new-password';
    pwInput.minLength = 12;        // neue Passwörter mind. 12 Zeichen
    pwInput.placeholder = T.minChars;
  }

  // Umschalt-Link zwischen Login/Registrierung — im Setup ausgeblendet
  switchLine.style.display = isSetup ? 'none' : '';
  if (!isSetup && CAN_REGISTER) {
    switchLine.innerHTML = (m === 'login')
      ? T.noAcct + ' <a id="switchLink">' + T.register + '</a>'
      : T.haveAcct + ' <a id="switchLink">' + T.login + '</a>';
    const sl = document.getElementById('switchLink');
    if (sl) sl.onclick = () => setMode(m === 'login' ? 'register' : 'login');
  }
  msg.textContent = '';
  // „Passwort vergessen?" + Demo-Link nur im Login-Modus / nicht im Setup
  const fl = document.getElementById('forgotLine');
  if (fl) fl.style.display = (m === 'login') ? '' : 'none';
  const dl = document.getElementById('demoLine');
  if (dl) dl.style.display = isSetup ? 'none' : '';
  document.getElementById('forgotBox').style.display = 'none';
}
const INVITE_TOKEN = <?= json_encode($inviteToken) ?>;
const SETUP_NEEDED = <?= $setupNeeded ? 'true' : 'false' ?>;
if (switchLink) switchLink.onclick = () => setMode('register');
// Startmodus: Erst-Einrichtung > Einladungs-Registrierung > normaler Login.
if (SETUP_NEEDED) setMode('setup');
else if (CAN_REGISTER && INVITE_TOKEN) setMode('register');

let awaiting2fa = false;

// Nur in der nativen App mit Server-Picker: zurück zur Server-Auswahl.
// (Löscht die gespeicherte Instanz-Wahl auf dem Gerät und startet die
// App-Oberfläche neu — Konten/Daten auf dem Server bleiben unberührt.)
(function () {
  const Cap = window.Capacitor;
  const SC = Cap && Cap.isNativePlatform && Cap.isNativePlatform()
    && Cap.Plugins && Cap.Plugins.ServerConfig;
  if (!SC) return;
  document.getElementById('serverSwitchWrap').style.display = '';
  document.getElementById('serverSwitchLink').onclick = () => {
    if (confirm(T.switchServer)) {
      SC.clear();
    }
  };
})();

// ---- Passwort vergessen ----
document.getElementById('forgotLink').onclick = () => {
  const box = document.getElementById('forgotBox');
  box.style.display = box.style.display === 'none' ? 'block' : 'none';
  if (box.style.display === 'block') {
    const fe = document.getElementById('forgotEmail');
    fe.value = document.getElementById('email').value;
    fe.focus();
  }
};
document.getElementById('forgotSendBtn').onclick = async () => {
  const fm = document.getElementById('forgotMsg');
  const btn = document.getElementById('forgotSendBtn');
  fm.className = 'msg';
  fm.textContent = T.moment;
  btn.disabled = true;
  try {
    const res = await fetch('api/auth.php?action=forgotpassword', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ email: document.getElementById('forgotEmail').value, csrf: CSRF })
    });
    const data = await res.json().catch(() => ({}));
    fm.className = data.ok ? 'msg ok' : 'msg err';
    fm.textContent = data.ok ? (data.message || T.sent) : (data.error || T.error);
  } catch (err) {
    fm.className = 'msg err';
    fm.textContent = T.connErr + err.message;
  } finally {
    btn.disabled = false;
  }
};

document.getElementById('authForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  submitBtn.disabled = true;
  msg.className = 'msg';
  msg.textContent = T.moment;
  try {
    // Zweiter Schritt: nur den 2FA-Code schicken
    const action = awaiting2fa ? 'totp' : mode;
    let body;
    if (awaiting2fa) {
      body = { code: document.getElementById('totpCode').value.trim(), csrf: CSRF };
    } else if (mode === 'setup') {
      body = { username: usernameInput.value.trim(), email: emailInput.value,
               password: pwInput.value, csrf: CSRF, lang: LANG };
    } else {
      body = { email: emailInput.value, password: pwInput.value, csrf: CSRF,
               remember: rememberChk.checked,
               username: (mode === 'register' ? usernameInput.value.trim() : undefined),
               rules: (mode === 'register' ? rulesChk.checked : undefined),
               lang: (mode === 'register' ? LANG : undefined),
               invite: (mode === 'register' ? INVITE_TOKEN : undefined) };
    }
    const res = await fetch('api/auth.php?action=' + action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify(body)
    });
    const data = await res.json();
    if (data.ok && data.need2fa) {
      // Passwort ok, Konto hat 2FA → Code-Eingabe zeigen
      awaiting2fa = true;
      document.getElementById('totpRow').style.display = 'block';
      document.getElementById('rememberRow').style.display = 'none';
      document.getElementById('email').disabled = true;
      pwInput.disabled = true;
      submitBtn.textContent = T.confirmCode;
      msg.textContent = '';
      document.getElementById('totpCode').focus();
    } else if (data.ok) {
      msg.className = 'msg ok';
      msg.textContent = T.success;
      location.href = 'dashboard.php';
    } else {
      msg.className = 'msg err';
      msg.textContent = data.error || T.error;
    }
  } catch (err) {
    msg.className = 'msg err';
    msg.textContent = T.connErr + err.message;
  } finally {
    submitBtn.disabled = false;
  }
});
</script>
</body>
</html>
