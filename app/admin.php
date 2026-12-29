<?php
// Admin-Panel: Nutzerverwaltung, Inhalts-Einblick (nur-lesend, auditiert),
// Audit-Log. Zugang nur für Konten mit is_admin (siehe make-admin.php).
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';

$uid = current_user_id();
$isAdmin = is_admin_user($uid);
$isDpo   = is_dpo_user($uid);
// Admins verwalten; der/die DSB sieht dasselbe Dashboard im Nur-Lese-Modus.
if ($uid === null || (!$isAdmin && !$isDpo)) {
    header('Location: index.php');
    exit;
}
$readonly = !$isAdmin; // reiner DSB: alles sichtbar, nichts veränderbar
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tourlocate — <?= L('Administration', 'Administration') ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a}
  .bar{display:flex;align-items:center;justify-content:space-between;padding:14px 20px;
       background:#fff;border-bottom:1px solid #e2e8f0}
  .brand{display:flex;align-items:center;gap:10px}
  .brand img{width:32px;height:32px;border-radius:50%}
  .bar-right{display:flex;align-items:center;gap:14px}
  .lang{font-size:12px}
  .lang a{color:#889;text-decoration:none}
  .wrap{max-width:960px;margin:24px auto;padding:0 16px}
  h1{font-size:20px;margin:0 0 4px}
  .note{font-size:12px;color:#8a5a00;background:#fff7e6;border:1px solid #f0d9a8;
        border-radius:8px;padding:8px 12px;margin:10px 0 18px}
  h2{font-size:16px;margin:26px 0 10px}
  table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e8f0;
        border-radius:10px;overflow:hidden;font-size:13px}
  th,td{padding:8px 10px;text-align:left;border-bottom:1px solid #eef2f6;vertical-align:top}
  th{background:#f8fafc;font-weight:600}
  tr:last-child td{border-bottom:0}
  button{padding:5px 10px;border:1px solid #cbd2d9;border-radius:6px;background:#fff;
         cursor:pointer;font:inherit;font-size:12px}
  button.danger{color:#c0392b;border-color:#e3b0ab}
  .badge{display:inline-block;font-size:11px;border-radius:20px;padding:1px 8px;margin-left:4px}
  .badge.admin{background:#e6f0fb;color:#2b6cb0}
  .badge.blocked{background:#fdecea;color:#c0392b}
  .badge.dpo{background:#eaf6ec;color:#1e7d34}
  .badge.shared{background:#e8f6ec;color:#1e7d34}
  .msg{font-size:13px;color:#c0392b;min-height:1em;margin-top:10px}
  #presPanel{display:none;background:#fff;border:1px solid #e2e8f0;border-radius:10px;
             padding:14px 16px;margin-top:10px}
  #viewMap{height:340px;border-radius:8px;margin-top:10px;display:none}
  .poi-num{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;
           background:#2b6cb0;color:#fff;font-weight:700;font-size:13px;border:2px solid #fff;
           box-shadow:0 0 4px rgba(0,0,0,.3)}
  a.plain{color:#2b6cb0}
  /* Einklappbare Abschnitte: die Zusammenfassung ersetzt die alten h1/h2. */
  details.sec{margin:16px 0 0}
  details.sec>summary{list-style:none;cursor:pointer;font-size:17px;font-weight:600;color:#1a1a1a;
    display:flex;align-items:center;gap:8px;user-select:none;padding:8px 0}
  details.sec>summary::-webkit-details-marker{display:none}
  details.sec>summary::before{content:"\25B8";color:#8a97a8;font-size:13px;transition:transform .15s;flex:none}
  details.sec[open]>summary::before{transform:rotate(90deg)}
  details.sec>summary:hover{color:#2b6cb0}
  details.sec .count{font-size:12px;font-weight:600;color:#667;background:#eef2f6;
    border-radius:20px;padding:1px 9px}
  details.sec .count.alert{background:#fdecea;color:#c0392b}
  details.sec .count:empty{display:none}
  /* Untergeordnete Einstellungs-Blöcke tragen kleinere Überschriften. */
  details.sec h3{font-size:15px;margin:0 0 4px}
  details.sec h3:not(:first-child){margin-top:22px}
  /* Nur-Lese-Modus (DSB): Hinweisbanner + abgeblendete, gesperrte Elemente. */
  .ro-banner{display:flex;align-items:center;gap:8px;background:#eef6fb;color:#2b6cb0;
    border:1px solid #c3ddf0;border-radius:10px;padding:10px 14px;margin:0 0 6px;font-size:13px}
  :disabled{opacity:.55;cursor:not-allowed}
</style>
</head>
<body class="<?= $readonly ? 'ro' : '' ?>">
<div class="bar">
  <div class="brand">
    <img src="../img/logo.png" alt="" onerror="this.style.display='none'">
    <strong>Tourlocate — <?= L('Administration', 'Administration') ?><?= $readonly ? ' · ' . L('DSB-Einsicht', 'DPO view') : '' ?></strong>
  </div>
  <div class="bar-right">
    <span class="lang"><?= tl_lang_switcher_setlang() ?></span>
    <a class="plain" href="dashboard.php"><?= L('Zum Dashboard', 'To the dashboard') ?></a>
  </div>
</div>

<div class="wrap">
<?php if ($readonly): ?>
  <div class="ro-banner">👁️ <?= L('Nur-Lese-Modus als Datenschutzbeauftragte/r: alle Übersichten und Einstellungen sind einsehbar, aber nicht veränderbar.', 'Read-only mode as data protection officer: all overviews and settings are visible but cannot be changed.') ?></div>
<?php endif; ?>
  <details class="sec admin-only">
  <summary><?= L('Einstellungen', 'Settings') ?></summary>

  <h3><?= L('Registrierung &amp; Zugang', 'Registration &amp; access') ?></h3>
  <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:10px">
    <label style="font-size:14px"><?= L('Wer darf sich registrieren?', 'Who may register?') ?>
      <select id="regMode" style="margin-left:8px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
        <option value="open"><?= L('Offen — jeder kann sich registrieren', 'Open — anyone can register') ?></option>
        <option value="invite"><?= L('Nur mit Einladung', 'Invitation only') ?></option>
        <option value="closed"><?= L('Geschlossen — nur Admin legt Konten an', 'Closed — only the admin creates accounts') ?></option>
      </select>
    </label>
    <span id="regModeSaved" style="font-size:12px;color:#1e7d34;margin-left:10px"></span>

    <div id="inviteBlock" style="margin-top:14px;border-top:1px solid #eef2f6;padding-top:12px">
      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
        <input id="inviteNote" type="text" placeholder="<?= L('Notiz (optional, z. B. Name)', 'Note (optional, e.g. name)') ?>" style="flex:1;min-width:160px;padding:7px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
        <button id="createInviteBtn"><?= L('Einladungslink erzeugen', 'Create invitation link') ?></button>
      </div>
      <table id="invitesTable" style="margin-top:10px">
        <thead><tr><th><?= L('Erstellt', 'Created') ?></th><th><?= L('Notiz', 'Note') ?></th><th><?= L('Status', 'Status') ?></th><th><?= L('Link', 'Link') ?></th><th></th></tr></thead>
        <tbody></tbody>
      </table>
    </div>

    <div style="margin-top:14px;border-top:1px solid #eef2f6;padding-top:12px">
      <strong style="font-size:14px"><?= L('Konto manuell anlegen', 'Create account manually') ?></strong>
      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:8px">
        <input id="newUserEmail" type="email" placeholder="<?= L('E-Mail', 'Email') ?>" style="flex:1;min-width:160px;padding:7px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
        <input id="newUserPass" type="text" placeholder="<?= L('Passwort (min. 12)', 'Password (min. 12)') ?>" style="flex:1;min-width:140px;padding:7px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
        <button id="createUserBtn"><?= L('Anlegen', 'Create') ?></button>
      </div>
      <div id="createUserMsg" style="font-size:13px;min-height:1em;margin-top:6px"></div>
    </div>
  </div>

  <h3><?= L('Grenzen', 'Limits') ?></h3>
  <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:10px">
    <label style="font-size:14px"><?= L('Maximale Fotos pro Präsentation', 'Maximum photos per presentation') ?>
      <input id="maxImages" type="number" min="1" max="100000" style="margin-left:8px;width:100px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
    </label>
    <button id="maxImagesSave" style="margin-left:8px"><?= L('Speichern', 'Save') ?></button>
    <span id="maxImagesSaved" style="font-size:12px;color:#1e7d34;margin-left:10px"></span>
    <p class="note" style="margin-top:8px"><?= L('Begrenzt die Hardware- und Speicherauslastung (≈ 200 KB je Bild — z. B. 500 Fotos ≈ 100 MB). Gilt für Foto-Upload und Cloud-Import. Bestehende Präsentationen über dem Limit nehmen keine weiteren Bilder mehr auf.', 'Limits hardware and storage load (≈ 200 KB per image — e.g. 500 photos ≈ 100 MB). Applies to photo upload and cloud import. Existing presentations over the limit accept no further images.') ?></p>

    <div style="margin-top:14px;border-top:1px solid #eef2f6;padding-top:12px">
      <label style="font-size:14px"><?= L('Maximale Dauer der Standortfreigabe (Stunden)', 'Maximum duration of a location share (hours)') ?>
        <input id="liveMaxHours" type="number" min="1" max="168" style="margin-left:8px;width:90px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
      </label>
      <button id="liveMaxSave" style="margin-left:8px"><?= L('Speichern', 'Save') ?></button>
      <span id="liveMaxSaved" style="font-size:12px;color:#1e7d34;margin-left:10px"></span>
      <p class="note" style="margin-top:8px"><?= L('Ab Start gerechnet. „Verlängern" kann die Freigabe nicht über dieses Maximum hinaus verlängern (Standard 24 Stunden).', 'Counted from the start. "Extend" cannot prolong a share beyond this maximum (default 24 hours).') ?></p>
    </div>
  </div>

  <h3><?= L('Startseite', 'Landing page') ?></h3>
  <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:10px">
    <label style="font-size:14px"><?= L('Was sehen Besucher unter der nackten Adresse („/")?', 'What do visitors see at the bare address ("/")?') ?>
      <select id="landingMode" style="margin-left:8px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
        <option value="redirect"><?= L('Direkt zur Anmeldung (Standard)', 'Straight to the login (default)') ?></option>
        <option value="demo"><?= L('Demoversion zeigen (mit Link zur Vollversion)', 'Show the demo (with a link to the full version)') ?></option>
      </select>
    </label>
    <span id="landingModeSaved" style="font-size:12px;color:#1e7d34;margin-left:10px"></span>
    <p class="note" style="margin-top:8px"><?= L('Betrifft nur das nackte „/". Die angemeldete App und die direkten Adressen (z. B. /app/) bleiben unverändert erreichbar.', 'Affects only the bare "/". The logged-in app and direct addresses (e.g. /app/) remain reachable unchanged.') ?></p>
  </div>

  <h3><?= L('Funktionen', 'Features') ?></h3>
  <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:10px">
    <label style="font-size:14px;display:flex;align-items:center;gap:8px">
      <input type="checkbox" id="featLive" style="width:auto;margin:0;flex:none">
      <span><?= L('Standort-Teilen (Live-Standort über einen Link) aktiv', 'Location sharing (live location via a link) enabled') ?></span>
    </label>
    <span id="featLiveSaved" style="font-size:12px;color:#1e7d34;margin-left:10px"></span>
    <p class="note" style="margin-top:8px"><?= L('Aus = „Basisversion": das Teilen des eigenen Live-Standorts entfällt (die reine Standortanzeige auf der Karte bleibt). Ist der Wert per Server-Einstellung (ENV/config) festgelegt, greift dieser Schalter nicht.', 'Off = “basic version”: sharing your own live location is removed (showing your location on the map stays). If the value is set via server configuration (ENV/config), this toggle has no effect.') ?></p>
  </div>

  </details>

  <details class="sec" open>
  <summary><?= L('Nutzerverwaltung', 'User management') ?> <span class="count" id="usersCount"></span></summary>
  <div class="note"><?= L('Jeder Einblick in fremde Präsentationen und jede Verwaltungsaktion wird im Audit-Log protokolliert. Einsicht nur anlassbezogen vornehmen (z. B. bei einer Meldung wegen rechtswidriger Inhalte).', 'Every look into other users\' presentations and every administrative action is recorded in the audit log. Only inspect content when there is a specific reason (e.g. a report about unlawful content).') ?></div>

  <table id="usersTable">
    <thead><tr><th><?= L('ID', 'ID') ?></th><th><?= L('E-Mail', 'Email') ?></th><th><?= L('Registriert', 'Registered') ?></th><th><?= L('Präsentationen', 'Presentations') ?></th>
    <th><?= L('Bilder', 'Images') ?></th><th><?= L('Status', 'Status') ?></th><th><?= L('Aktionen', 'Actions') ?></th></tr></thead>
    <tbody></tbody>
  </table>

  <div id="presPanel">
    <strong id="presTitle"></strong>
    <table id="presTable" style="margin-top:8px">
      <thead><tr><th><?= L('ID', 'ID') ?></th><th><?= L('Titel', 'Title') ?></th><th><?= L('Bilder', 'Images') ?></th><th><?= L('Geteilt', 'Shared') ?></th><th><?= L('Geändert', 'Modified') ?></th><th><?= L('Aktionen', 'Actions') ?></th></tr></thead>
      <tbody></tbody>
    </table>
    <div id="viewMap"></div>
  </div>
  </details>

  <details class="sec" open>
  <summary><?= L('Meldungen (Inhalt melden)', 'Reports (report content)') ?> <span class="count" id="reportsCount"></span></summary>
  <table id="reportsTable">
    <thead><tr><th><?= L('Zeit', 'Time') ?></th><th><?= L('Präsentation', 'Presentation') ?></th><th><?= L('Kategorie', 'Category') ?></th><th><?= L('Begründung', 'Reason') ?></th><th><?= L('Melder', 'Reporter') ?></th><th><?= L('Status', 'Status') ?></th><th><?= L('Aktionen', 'Actions') ?></th></tr></thead>
    <tbody></tbody>
  </table>
  </details>

  <details class="sec">
  <summary><?= L('Audit-Log (letzte 200 Einträge)', 'Audit log (last 200 entries)') ?> <span class="count" id="auditCount"></span></summary>
  <table id="auditTable">
    <thead><tr><th><?= L('Zeit', 'Time') ?></th><th><?= L('Admin', 'Admin') ?></th><th><?= L('Aktion', 'Action') ?></th><th><?= L('Nutzer', 'User') ?></th><th><?= L('Präs.', 'Pres.') ?></th><th><?= L('Detail', 'Detail') ?></th></tr></thead>
    <tbody></tbody>
  </table>
  </details>

  <details class="sec admin-only">
  <summary><?= L('E-Mail-Versand (SMTP)', 'Email delivery (SMTP)') ?></summary>
  <p style="font-size:13px;color:#667;margin:0 0 10px"><?= L('Für „Passwort vergessen". Wird in der Datenbank gespeichert (Passwort verschlüsselt) und bleibt bei einem Neu-Deploy erhalten. Empfehlung: ein SMTP-Relay / Transaktions-Mail-Dienst (gute Zustellbarkeit, nicht direkt von der Server-IP). Diese Werte haben Vorrang vor Umgebungsvariablen / config.php.', 'For "forgot password". Stored in the database (password encrypted) and preserved across redeploys. Recommended: an SMTP relay / transactional mail service (good deliverability, not directly from the server IP). These values take precedence over environment variables / config.php.') ?></p>
  <style>
    #mailForm{display:grid;grid-template-columns:150px 1fr;gap:8px 10px;max-width:540px;align-items:center;font-size:13px}
    #mailForm input, #mailForm select{padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit;width:100%;box-sizing:border-box}
    @media (max-width:520px){ #mailForm{grid-template-columns:1fr} #mailForm label{margin-top:6px} }
  </style>
  <div id="mailForm">
    <label for="mHost"><?= L('Host', 'Host') ?></label><input id="mHost" type="text" autocomplete="off" placeholder="smtp.example.org">
    <label for="mPort"><?= L('Port', 'Port') ?></label><input id="mPort" type="number" min="1" max="65535" placeholder="587">
    <label for="mSecure"><?= L('Verschlüsselung', 'Encryption') ?></label>
    <select id="mSecure">
      <option value="tls"><?= L('STARTTLS (Port 587)', 'STARTTLS (port 587)') ?></option>
      <option value="ssl"><?= L('SSL/TLS (Port 465)', 'SSL/TLS (port 465)') ?></option>
      <option value="none"><?= L('keine', 'none') ?></option>
    </select>
    <label for="mUser"><?= L('Benutzer', 'User') ?></label><input id="mUser" type="text" autocomplete="off">
    <label for="mPass"><?= L('Passwort', 'Password') ?></label><input id="mPass" type="password" autocomplete="new-password">
    <label for="mFrom"><?= L('Absender (From)', 'Sender (from)') ?></label><input id="mFrom" type="email" placeholder="noreply@example.org">
    <label for="mFromName"><?= L('Absender-Name', 'Sender name') ?></label><input id="mFromName" type="text" placeholder="Tourlocate">
    <label for="mBaseUrl"><?= L('Basis-URL', 'Base URL') ?></label><input id="mBaseUrl" type="url" placeholder="https://tourlocate.example.org">
  </div>
  <div style="margin-top:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <button id="mailSaveBtn"><?= L('Speichern', 'Save') ?></button>
    <button id="mailTestBtn"><?= L('Testmail an mich senden', 'Send test email to me') ?></button>
    <label style="font-size:12px;color:#667"><input type="checkbox" id="mClearPass"> <?= L('Passwort löschen', 'Delete password') ?></label>
    <span id="mailMsg" style="font-size:13px"></span>
  </div>
  </details>

  <details class="sec admin-only">
  <summary><?= L('Rechtstexte (Impressum, Datenschutz &amp; Serverregeln)', 'Legal texts (imprint, privacy &amp; server rules)') ?></summary>
  <p style="font-size:13px;color:#667;margin:0 0 10px"><?= L('Diese Texte werden in der Datenbank gespeichert und bleiben bei einem Neu-Deploy erhalten. HTML ist erlaubt (z. B. &lt;h2&gt;, &lt;p&gt;, &lt;a&gt;, &lt;ul&gt;/&lt;li&gt;). Leer lassen zeigt wieder die Platzhalter-Vorlage (bei den Serverregeln: das eingebaute Standard-Regelwerk). Die Überschrift und die Fußzeilen-Links setzt die Seite selbst.', 'These texts are stored in the database and preserved across redeploys. HTML is allowed (e.g. &lt;h2&gt;, &lt;p&gt;, &lt;a&gt;, &lt;ul&gt;/&lt;li&gt;). Leaving a field empty shows the placeholder template again (for the server rules: the built-in default ruleset). The page itself sets the heading and footer links.') ?></p>
  <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:12px">
    <label style="font-size:13px;font-weight:600"><?= L('Impressum', 'Imprint') ?> (<a href="impressum.php" target="_blank" rel="noopener"><?= L('ansehen', 'view') ?></a>)</label>
    <textarea id="legalImpressum" rows="8" style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:13px/1.45 ui-monospace,monospace"></textarea>
  </div>
  <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px">
    <label style="font-size:13px;font-weight:600"><?= L('Datenschutzerklärung', 'Privacy policy') ?> (<a href="datenschutz.php" target="_blank" rel="noopener"><?= L('ansehen', 'view') ?></a>)</label>
    <textarea id="legalDatenschutz" rows="10" style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:13px/1.45 ui-monospace,monospace"></textarea>
  </div>
  <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px">
    <label style="font-size:13px;font-weight:600"><?= L('Serverregeln', 'Server rules') ?> (<a href="serverregeln.php" target="_blank" rel="noopener"><?= L('ansehen', 'view') ?></a>) — <?= L('werden bei der Registrierung akzeptiert', 'are accepted during registration') ?></label>
    <textarea id="legalServerregeln" rows="10" style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:13px/1.45 ui-monospace,monospace"></textarea>
  </div>
  <div style="display:flex;align-items:center;gap:10px">
    <button id="legalSaveBtn"><?= L('Rechtstexte speichern', 'Save legal texts') ?></button>
    <span id="legalSaved" style="font-size:12px;color:#1e7d34"></span>
  </div>
  </details>

  <style>
    #integ input:not([type=checkbox]), #integ select{width:100%;box-sizing:border-box}
    #integ input[type=text]:not([style*="max-width"]){max-width:460px}
    #integ span[style*="color:#8a6d00"]{display:block}
  </style>
  <details class="sec admin-only" id="integ">
  <summary><?= L('Dienste / Integrationen', 'Services / integrations') ?></summary>
  <p style="font-size:13px;color:#667;margin:0 0 6px"><?= L('Zusätzliche Karten-Layer und Dienste für den Editor. Die Einstellungen werden in der Datenbank gespeichert und bleiben bei einem Neu-Deploy erhalten.', 'Additional map layers and services for the editor. Settings are stored in the database and preserved across redeploys.') ?></p>
  <p style="font-size:13px;color:#8a6d00;margin:0 0 12px;padding:8px 10px;background:#fff8e6;border:1px solid #f0d890;border-radius:7px">⚠️ <?= L('Jede Quelle hat eigene Nutzungsbedingungen und Lizenzen. <strong>Du als Betreiber musst selbst prüfen</strong>, ob die jeweilige Nutzung — auch das Einbetten in exportierte Dateien — für deinen Einsatz erlaubt ist. Alle Lizenz-, Quellen- und Fair-Use-Hinweise in diesem Bereich (und in der Dokumentation) sind nur eine unverbindliche Orientierung <strong>ohne jede Gewähr</strong>: Sie können unvollständig oder veraltet sein, und die Bedingungen der Anbieter können sich jederzeit ändern. Die rechtliche Verantwortung für den Betrieb liegt <strong>allein bei dir</strong>.', 'Each source has its own terms of use and licenses. <strong>As the operator you must verify this yourself</strong> — including whether embedding into exported files is permitted for your scenario. All license, attribution and fair-use notes in this area (and in the documentation) are only non-binding guidance <strong>without any warranty</strong>: they may be incomplete or outdated, and providers’ terms can change at any time. The legal responsibility for operation rests <strong>solely with you</strong>.') ?></p>

  <div style="font-size:13px;font-weight:600;margin:8px 0 4px"><?= L('Karten-Layer im Editor', 'Map layers in the editor') ?></div>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px;color:#889"><input type="checkbox" checked disabled> OSM (<?= L('immer aktiv', 'always on') ?>)</label>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px"><input type="checkbox" id="integTopo"> OpenTopoMap (CC-BY-SA)</label>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px"><input type="checkbox" id="integSat"> <?= L('Satellit — Sentinel-2 (EOX, CC&nbsp;BY-NC-SA, nur nicht-kommerziell)', 'Satellite — Sentinel-2 (EOX, CC&nbsp;BY-NC-SA, non-commercial only)') ?></label>
  <div style="display:flex;flex-direction:column;gap:4px;max-width:820px;margin-top:6px">
    <label style="font-size:12px;color:#667"><?= L('Eigene Basiskarten (optional, eine pro Zeile): <code>Name | URL | Attribution [| maxZoom]</code>', 'Custom base maps (optional, one per line): <code>Name | URL | Attribution [| maxZoom]</code>') ?></label>
    <textarea id="integLayersCustom" rows="3" autocomplete="off" spellcheck="false" placeholder="Luftbild | https://tiles.example.org/{z}/{x}/{y}.jpg | © Anbieter | 20" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace;resize:vertical"></textarea>
    <span style="font-size:12px;color:#8a6d00"><?= L('XYZ-Kacheln mit <code>{z}/{x}/{y}</code> (nur <code>https://</code>). Der Kachel-Server muss <strong>CORS</strong> erlauben — sonst werden die Kacheln in manchen Browsern nicht angezeigt und nicht in den Offline-Export übernommen. <strong>Lizenz/Attribution selbst prüfen</strong> und als drittes Feld angeben (ohne Gewähr).', 'XYZ tiles with <code>{z}/{x}/{y}</code> (<code>https://</code> only). The tile server must allow <strong>CORS</strong> — otherwise tiles may not display in some browsers and are not included in the offline export. <strong>Check license/attribution yourself</strong> and put it in the third field (no warranty).') ?></span>
  </div>

  <div style="font-size:13px;font-weight:600;margin:14px 0 4px"><?= L('Straßenfotos', 'Street photos') ?></div>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px"><input type="checkbox" id="integPano"> <?= L('Panoramax-Overlay (Kamera-Marker, CC-BY-SA) im Editor anbieten', 'Offer Panoramax overlay (camera markers, CC-BY-SA) in the editor') ?></label>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px"><input type="checkbox" id="integMap"> <?= L('Mapillary-Overlay (Kamera-Marker) im Editor anbieten', 'Offer Mapillary overlay (camera markers) in the editor') ?></label>
  <div style="display:flex;flex-direction:column;gap:3px;margin:4px 0 0 26px;max-width:820px">
    <label style="font-size:12px;color:#667"><?= L('Mapillary-Zugriffstoken (Client-Token, erforderlich)', 'Mapillary access token (client token, required)') ?></label>
    <input id="integMapToken" type="text" autocomplete="off" spellcheck="false" placeholder="MLY|…" style="max-width:420px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    <span style="font-size:12px;color:#8a6d00"><?= L('Hinweis: Mapillary-Bilder dürfen laut Nutzungsbedingungen nur <strong>live angezeigt</strong> werden (kein Übernehmen als POI-Bild, kein Export). Der Token ist ein öffentlicher read-only Client-Token und im Editor-Quelltext sichtbar. Token erstellen unter mapillary.com → Developer.', 'Note: per the terms, Mapillary images may only be <strong>displayed live</strong> (no use as a POI image, no export). The token is a public read-only client token and visible in the editor source. Create one at mapillary.com → Developer.') ?></span>
  </div>

  <div style="font-size:13px;font-weight:600;margin:14px 0 4px"><?= L('Orte in der Nähe (OSM)', 'Nearby places (OSM)') ?></div>
  <label style="display:flex;align-items:center;gap:8px;margin:5px 0;font-size:13px"><input type="checkbox" id="integOverpass"> <?= L('„Orte in der Nähe" über Overpass im Editor anbieten (OSM-Orte als Station übernehmen, inkl. Wikipedia-Tag)', 'Offer “nearby places” via Overpass in the editor (add OSM places as stations, incl. Wikipedia tag)') ?></label>
  <div style="display:flex;flex-direction:column;gap:3px;margin:4px 0 0 26px;max-width:820px">
    <label style="font-size:12px;color:#667"><?= L('Overpass-Endpunkte (Reihenfolge, einer pro Zeile)', 'Overpass endpoints (in order, one per line)') ?></label>
    <textarea id="integOverpassEndpoints" rows="3" autocomplete="off" spellcheck="false" placeholder="https://overpass.private.coffee/api/interpreter&#10;https://overpass-api.de/api/interpreter" style="max-width:560px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace;resize:vertical"></textarea>
    <span style="font-size:12px;color:#8a6d00"><?= L('Die <strong>Abfolge der Overpass-Instanzen</strong> für die Suche: der <strong>erste</strong> wird bevorzugt, die weiteren dienen als automatischer <strong>Ausweich (Failover)</strong>, falls einer überlastet/nicht erreichbar ist. Eine <strong>eigene Instanz</strong> gehört nach oben (am zuverlässigsten). Nur <code>https://</code>-URLs; jeder Endpunkt muss <strong>CORS</strong> erlauben (die Abfrage läuft direkt aus dem Browser). Das Feld ist mit der aktuell genutzten Liste vorbelegt — frei editierbar. <strong>Fair-Use der öffentlichen Instanzen selbst beachten.</strong>', 'The <strong>sequence of Overpass instances</strong> used for search: the <strong>first</strong> is preferred, the rest act as automatic <strong>failover</strong> if one is overloaded/unreachable. Put your <strong>own instance</strong> at the top (most reliable). Only <code>https://</code> URLs; each endpoint must allow <strong>CORS</strong> (the query runs directly from the browser). The field is pre-filled with the list currently in use — freely editable. <strong>Mind the fair use of the public instances yourself.</strong>') ?></span>
    <label style="font-size:12px;color:#667;margin-top:4px"><?= L('Max. Treffer pro Suche', 'Max. results per search') ?> <span title="<?= htmlspecialchars(L('Obergrenze, wie viele Objekte eine Suche zurückgibt. Höher = mehr gefunden (die Marker werden zu Clustern gebündelt), aber etwas langsamer und mehr Last. Leer = 500. Für eine eigene Instanz kann man den Wert deutlich erhöhen.', 'Upper bound for how many objects a search returns. Higher = more found (markers are bundled into clusters), but a bit slower and more load. Empty = 500. With your own instance you can raise this considerably.'), ENT_QUOTES) ?>" style="cursor:help;color:#2b6cb0;font-weight:700">&#9432;</span></label>
    <input id="integOverpassLimit" type="number" min="1" step="1" inputmode="numeric" placeholder="500" style="max-width:160px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
  </div>

  <div style="font-size:13px;font-weight:600;margin:14px 0 4px"><?= L('Suche (Geocoder)', 'Search (geocoder)') ?></div>
  <div style="display:flex;flex-direction:column;gap:6px;max-width:820px">
    <label style="font-size:12px;color:#667"><?= L('Suchmaschine', 'Search engine') ?> <span title="<?= htmlspecialchars(L('Nominatim (Standard): präzise Adress-/Ortssuche, Treffer erst mit Enter. Photon (Komoot): Tippvervollständigung schon beim Tippen (flüssiger, tippfehlertolerant) — so wie osmapp es macht. Für intensiven Betrieb eine eigene Instanz einsetzen (unten eintragen); die öffentlichen Endpunkte haben Fair-Use-Grenzen.', 'Nominatim (default): precise address/place search, results on Enter. Photon (Komoot): type-ahead autocomplete while typing (smoother, typo-tolerant) — like osmapp does. For heavy use run your own instance (enter below); the public endpoints have fair-use limits.'), ENT_QUOTES) ?>" style="cursor:help;color:#2b6cb0;font-weight:700">&#9432;</span></label>
    <select id="integGeocoderEngine" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit;max-width:280px">
      <option value="photon"><?= L('Photon (Standard, Autocomplete)', 'Photon (default, autocomplete)') ?></option>
      <option value="nominatim"><?= L('Nominatim (Adresssuche)', 'Nominatim (address search)') ?></option>
    </select>
    <label style="font-size:12px;color:#667"><?= L('Eigener Endpunkt (optional)', 'Own endpoint (optional)') ?></label>
    <input id="integGeocoderUrl" type="text" autocomplete="off" spellcheck="false" placeholder="https://…" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    <span style="font-size:12px;color:#8a6d00"><?= L('Leer = öffentliche Instanz (Nominatim: <code>nominatim.openstreetmap.org</code>, Photon: <code>photon.komoot.io</code>). Eigene Photon-Instanz: Basis-URL <strong>ohne</strong> <code>/api</code>. <strong>Lizenz/Fair-Use selbst prüfen</strong> (ohne Gewähr).', 'Empty = public instance (Nominatim: <code>nominatim.openstreetmap.org</code>, Photon: <code>photon.komoot.io</code>). Own Photon instance: base URL <strong>without</strong> <code>/api</code>. <strong>Check license / fair use yourself</strong> (no warranty).') ?></span>
  </div>

  <div style="font-size:13px;font-weight:600;margin:14px 0 4px"><?= L('Routing (Straßenroute)', 'Routing (road route)') ?></div>
  <div style="display:flex;flex-direction:column;gap:6px;max-width:820px">
    <label style="font-size:12px;color:#667"><?= L('Engine', 'Engine') ?></label>
    <select id="integRoutingEngine" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
      <option value=""><?= L('Standard (FOSSGIS-OSRM-Demo)', 'Default (FOSSGIS OSRM demo)') ?></option>
      <option value="osrm"><?= L('Eigener OSRM-Server', 'Own OSRM server') ?></option>
      <option value="graphhopper">GraphHopper</option>
      <option value="valhalla">Valhalla</option>
      <option value="brouter"><?= L('BRouter (Rad/Wandern)', 'BRouter (bike/hiking)') ?></option>
      <option value="none"><?= L('Kein Routing (Option „Route" ausblenden)', 'No routing (hide the “Route” option)') ?></option>
    </select>
    <div id="rtUrlWrap" style="display:flex;flex-direction:column;gap:6px">
      <label style="font-size:12px;color:#667"><?= L('Basis-URL', 'Base URL') ?></label>
      <input id="integRoutingUrl" type="text" autocomplete="off" spellcheck="false" placeholder="https://…" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
      <div id="rtUrlHint" style="display:none;font-size:12px;color:#8a5a00;background:#fff7e6;border:1px solid #f0d9a8;border-radius:6px;padding:6px 8px"><?= L('Für diese Engine ist eine Basis-URL nötig — sonst wird der Standard (FOSSGIS-OSRM-Demo) verwendet.', 'This engine needs a base URL — otherwise the default (FOSSGIS OSRM demo) is used.') ?></div>
    </div>
    <div id="rtKeyWrap" style="display:flex;flex-direction:column;gap:6px">
      <label style="font-size:12px;color:#667"><?= L('API-Key (GraphHopper, optional bei eigener Instanz)', 'API key (GraphHopper, optional for own instance)') ?></label>
      <input id="integRoutingKey" type="text" autocomplete="off" spellcheck="false" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin-top:2px"><input type="checkbox" id="integRoutingProxy"> <?= L('Server-Proxy für den Key verwenden — Key bleibt serverseitig, nicht im Editor-Quelltext', 'Use the server proxy for the key — the key stays server-side, not in the editor source') ?></label>
    </div>
    <label style="font-size:12px;color:#667"><?= L('Max. Wegpunkte pro Routing-Anfrage (Blockgröße)', 'Max. waypoints per routing request (batch size)') ?> <span title="<?= htmlspecialchars(L('Mehrere Abschnitte werden zu EINER Anfrage gebündelt → weniger Anfragen, weniger Rechenlast/Credits. Leer = sinnvoller Standard je Engine (GraphHopper-Free max. 5, eigener Server mehr). Höher spart mehr; ein fehlgeschlagener Block betrifft dafür mehr Abschnitte auf einmal. Beim Bearbeiten bleibt es günstig, da nur geänderte Abschnitte neu geroutet werden.', 'Several segments are bundled into ONE request → fewer requests, less load/credits. Empty = sensible per-engine default (GraphHopper free max. 5, own server more). Higher saves more; but one failed block then affects more segments at once. Editing stays cheap since only changed segments are re-routed.'), ENT_QUOTES) ?>" style="cursor:help;color:#2b6cb0;font-weight:700">&#9432;</span></label>
    <input id="integRoutingMaxWp" type="number" min="2" step="1" inputmode="numeric" placeholder="<?= L('automatisch', 'automatic') ?>" style="max-width:160px;padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    <label style="font-size:12px;color:#667"><?= L('Verhalten bei Fehler / erschöpftem Kontingent', 'Behavior on error / exhausted quota') ?> <span title="<?= htmlspecialchars(L('Lehnt die Engine einen Abschnitt ab (z. B. Tages-Kontingent aufgebraucht): „Luftlinie" zeichnet die betroffenen Abschnitte gerade (transparent, kein fremder Dienst wird ungefragt belastet). „Fallback-Engine" versucht sie über die unten konfigurierte Fallback-Engine. Bereits berechnete Abschnitte bleiben als echte Route erhalten; nach dem Kontingent-Reset wird automatisch wieder normal geroutet.', 'If the engine rejects a segment (e.g. daily quota used up): “Straight line” draws the affected segments straight (transparent, no other service is used unasked). “Fallback engine” tries them via the fallback engine configured below. Already computed segments keep their real route; after the quota resets, normal routing resumes automatically.'), ENT_QUOTES) ?>" style="cursor:help;color:#2b6cb0;font-weight:700">&#9432;</span></label>
    <select id="integRoutingOnError" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit;max-width:280px">
      <option value="straight"><?= L('Luftlinie (transparent, Standard)', 'Straight line (transparent, default)') ?></option>
      <option value="fallback"><?= L('Fallback-Engine verwenden', 'Use fallback engine') ?></option>
    </select>
    <span style="font-size:12px;color:#8a6d00"><?= L('URL-Formate: OSRM z. B. <code>https://host/routed-{profile}/route/v1</code> (<code>{profile}</code> wird durch car/bike/foot ersetzt) oder eine feste Instanz; GraphHopper die Basis vor <code>/route</code> (z. B. <code>https://graphhopper.com/api/1</code>); Valhalla die Basis vor <code>/route</code>; BRouter der Endpunkt (z.&nbsp;B. <code>https://brouter.de/brouter</code>; car→<code>car-fast</code>, bike→<code>trekking</code>, foot→<code>hiking-mountain</code>). <strong>Lizenz/Fair-Use selbst prüfen.</strong> Ein hier eingetragener GraphHopper-Key ist im Editor-Quelltext sichtbar — für echte Geheimhaltung wäre ein Server-Proxy nötig.', 'URL formats: OSRM e.g. <code>https://host/routed-{profile}/route/v1</code> (<code>{profile}</code> is replaced by car/bike/foot) or a fixed instance; GraphHopper the base before <code>/route</code> (e.g. <code>https://graphhopper.com/api/1</code>); Valhalla the base before <code>/route</code>; BRouter the endpoint (e.g. <code>https://brouter.de/brouter</code>; car→<code>car-fast</code>, bike→<code>trekking</code>, foot→<code>hiking-mountain</code>). <strong>Check license / fair use yourself.</strong> A GraphHopper key entered here is visible in the editor source — real secrecy would need a server proxy.') ?></span>
  </div>

  <div style="font-size:13px;font-weight:600;margin:14px 0 4px"><?= L('Hybrid-Routing (Region + Fallback)', 'Hybrid routing (region + fallback)') ?></div>
  <div style="display:flex;flex-direction:column;gap:6px;max-width:820px">
    <label style="font-size:12px;color:#667"><?= L('Abdeckungsbereich der oben gewählten Engine (Bounding-Box). Abschnitte, die ganz darin liegen, nutzen die obige Engine; alle anderen die Fallback-Engine. Alle vier Felder leer = kein Hybrid.', 'Coverage of the engine chosen above (bounding box). Segments fully inside use the engine above; all others use the fallback engine. All four empty = no hybrid.') ?></label>
    <div style="display:grid;grid-template-columns:auto 1fr auto 1fr;gap:6px;align-items:center;max-width:380px">
      <span style="font-size:12px;color:#667"><?= L('Nord', 'North') ?></span><input id="integCovN" type="number" step="any" placeholder="z. B. 48.9" style="padding:5px 7px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
      <span style="font-size:12px;color:#667"><?= L('Süd', 'South') ?></span><input id="integCovS" type="number" step="any" style="padding:5px 7px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
      <span style="font-size:12px;color:#667"><?= L('Ost', 'East') ?></span><input id="integCovE" type="number" step="any" style="padding:5px 7px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
      <span style="font-size:12px;color:#667"><?= L('West', 'West') ?></span><input id="integCovW" type="number" step="any" style="padding:5px 7px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    </div>
    <label style="font-size:12px;color:#667"><?= L('Fallback-Engine (außerhalb der Abdeckung)', 'Fallback engine (outside coverage)') ?></label>
    <select id="integFbEngine" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:inherit">
      <option value=""><?= L('Standard (FOSSGIS-OSRM-Demo)', 'Default (FOSSGIS OSRM demo)') ?></option>
      <option value="osrm"><?= L('Eigener OSRM-Server', 'Own OSRM server') ?></option>
      <option value="graphhopper">GraphHopper</option>
      <option value="valhalla">Valhalla</option>
      <option value="brouter">BRouter</option>
    </select>
    <input id="integFbUrl" type="text" autocomplete="off" spellcheck="false" placeholder="<?= L('Fallback-Basis-URL (https://…)', 'Fallback base URL (https://…)') ?>" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    <input id="integFbKey" type="text" autocomplete="off" spellcheck="false" placeholder="<?= L('Fallback-API-Key (nur GraphHopper)', 'Fallback API key (GraphHopper only)') ?>" style="padding:6px 8px;border:1px solid #cbd2d9;border-radius:6px;font:12px/1.4 ui-monospace,monospace">
    <span style="font-size:12px;color:#8a6d00"><?= L('Der Fallback läuft <strong>ohne</strong> Server-Proxy — ein GraphHopper-Fallback-Key wäre im Editor-Quelltext sichtbar. Üblicher Fallback ist der FOSSGIS-OSRM-Standard (key-los, global).', 'The fallback runs <strong>without</strong> the server proxy — a GraphHopper fallback key would be visible in the editor source. The usual fallback is the FOSSGIS OSRM default (key-less, global).') ?></span>
  </div>

  <div style="display:flex;align-items:center;gap:10px;margin-top:12px">
    <button id="integSaveBtn"><?= L('Speichern', 'Save') ?></button>
    <span id="integSaved" style="font-size:12px;color:#1e7d34"></span>
  </div>
  </details>

  <div class="msg" id="msg"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const CSRF = <?= json_encode($csrf) ?>;
const LOCALE = <?= json_encode(tl_lang() === 'en' ? 'en-GB' : 'de-DE') ?>;
// Nur-Lese-Modus für den/die Datenschutzbeauftragte/n: verändernde Buttons
// werden in den Tabellen weggelassen, die Einstellungs-Elemente deaktiviert.
// Zusätzlich lehnt der Server jede schreibende Aktion ab (api/admin.php).
const RO = <?= $readonly ? 'true' : 'false' ?>;
// Dynamische (per JS gebaute) Texte — zweisprachig aus PHP. {platzhalter}
// werden unten ersetzt.
const T = {
  err:            <?= json_encode(L('Fehler.', 'Error.')) ?>,
  badgeAdmin:     <?= json_encode(L('Admin', 'Admin')) ?>,
  badgeDpo:       <?= json_encode(L('DSB', 'DPO')) ?>,
  btnDpoOn:       <?= json_encode(L('Zum DSB machen', 'Make DPO')) ?>,
  btnDpoOff:      <?= json_encode(L('DSB entfernen', 'Remove DPO')) ?>,
  blocked:        <?= json_encode(L('gesperrt', 'blocked')) ?>,
  active:         <?= json_encode(L('aktiv', 'active')) ?>,
  btnContents:    <?= json_encode(L('Inhalte', 'Content')) ?>,
  btnPassword:    <?= json_encode(L('Passwort', 'Password')) ?>,
  btnBlock:       <?= json_encode(L('Sperren', 'Block')) ?>,
  btnUnblock:     <?= json_encode(L('Entsperren', 'Unblock')) ?>,
  btnDelete:      <?= json_encode(L('Löschen', 'Delete')) ?>,
  presOf:         <?= json_encode(L('Präsentationen von {email}', 'Presentations of {email}')) ?>,
  yes:            <?= json_encode(L('ja', 'yes')) ?>,
  no:             <?= json_encode(L('nein', 'no')) ?>,
  btnView:        <?= json_encode(L('Ansehen (auditiert)', 'View (audited)')) ?>,
  presEmpty:      <?= json_encode(L('Keine Präsentationen.', 'No presentations.')) ?>,
  pwPrompt:       <?= json_encode(L('Neues Passwort für {email} (mind. 12 Zeichen):', 'New password for {email} (min. 12 characters):')) ?>,
  pwTooShort:     <?= json_encode(L('Das Passwort muss mindestens 12 Zeichen lang sein.', 'The password must be at least 12 characters long.')) ?>,
  pwSet:          <?= json_encode(L('Passwort für {email} gesetzt ✓', 'Password for {email} set ✓')) ?>,
  blockConfirm:   <?= json_encode(L('{action}: {email}?', '{action}: {email}?')) ?>,
  delUser1:       <?= json_encode(L('Konto {email} MIT ALLEN INHALTEN endgültig löschen?', 'Permanently delete account {email} WITH ALL CONTENT?')) ?>,
  delUser2:       <?= json_encode(L('Wirklich sicher? Das kann nicht rückgängig gemacht werden.', 'Are you really sure? This cannot be undone.')) ?>,
  station:        <?= json_encode(L('Station', 'Station')) ?>,
  osmAttr:        <?= json_encode(L('© OpenStreetMap-Mitwirkende', '© OpenStreetMap contributors')) ?>,
  btnShowMap:     <?= json_encode(L('Karte zeigen', 'Show map')) ?>,
  delPresConfirm: <?= json_encode(L('Präsentation #{id} mit allen Bildern löschen?', 'Delete presentation #{id} with all images?')) ?>,
  auditEmpty:     <?= json_encode(L('Noch keine Einträge.', 'No entries yet.')) ?>,
  catUrheberrecht:   <?= json_encode(L('Urheberrecht', 'Copyright')) ?>,
  catPersoenlichkeit:<?= json_encode(L('Persönlichkeitsrecht', 'Personal rights')) ?>,
  catGewaltHass:     <?= json_encode(L('Gewalt / Hass', 'Violence / hate')) ?>,
  catSpam:           <?= json_encode(L('Spam', 'Spam')) ?>,
  catSonstiges:      <?= json_encode(L('Sonstiges', 'Other')) ?>,
  reportUser:     <?= json_encode(L('Nutzer', 'User')) ?>,
  reportOpen:     <?= json_encode(L('offen', 'open')) ?>,
  reportDone:     <?= json_encode(L('erledigt', 'resolved')) ?>,
  btnResolve:     <?= json_encode(L('Erledigt', 'Resolve')) ?>,
  reportsEmpty:   <?= json_encode(L('Keine Meldungen.', 'No reports.')) ?>,
  reportedPres:   <?= json_encode(L('Gemeldete Präsentation #{id} — {title}', 'Reported presentation #{id} — {title}')) ?>,
  saved:          <?= json_encode(L('Gespeichert ✓', 'Saved ✓')) ?>,
  usedBy:         <?= json_encode(L('verwendet ({email})', 'used ({email})')) ?>,
  invitesEmpty:   <?= json_encode(L('Noch keine Einladungen.', 'No invitations yet.')) ?>,
  userCreated:    <?= json_encode(L('Konto angelegt: {email}', 'Account created: {email}')) ?>,
  mailPassPh:     <?= json_encode(L('•••••• (gespeichert — leer = unverändert)', '•••••• (saved — empty = unchanged)')) ?>,
  saving:         <?= json_encode(L('Speichere…', 'Saving…')) ?>,
  sendingTest:    <?= json_encode(L('Sende Testmail…', 'Sending test email…')) ?>,
  testSent:       <?= json_encode(L('Testmail an {to} gesendet ✓ (auch Spam-Ordner prüfen)', 'Test email sent to {to} ✓ (check the spam folder too)')) ?>,
  sendFail:       <?= json_encode(L('Versand fehlgeschlagen.', 'Sending failed.')) ?>,
};
const fill = (tpl, vars) => Object.entries(vars || {}).reduce((s, [k, v]) => s.replaceAll('{' + k + '}', v), tpl);

const msg = document.getElementById('msg');
const esc = s => String(s==null?'':s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const fmt = iso => { const d=new Date(iso); return isNaN(d)?'':d.toLocaleString(LOCALE,{dateStyle:'short',timeStyle:'short'}); };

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

async function api(action, body, params='') {
  const opts = { headers: { 'X-CSRF-Token': CSRF } };
  if (body) {
    opts.method='POST';
    opts.headers['Content-Type']='application/json';
    opts.body=JSON.stringify({ ...body, csrf: CSRF });
  }
  const res = await fetch('api/admin.php?action='+action+params, opts);
  return res.json().catch(()=>({}));
}

async function loadUsers() {
  const d = await api('users');
  if (!d.ok) { msg.textContent = d.error || T.err; return; }
  document.querySelector('#usersTable tbody').innerHTML = d.users.map(u => `
    <tr data-id="${u.id}" data-email="${esc(u.email)}">
      <td>${u.id}</td>
      <td>${u.username?`<strong>${esc(u.username)}</strong> · `:''}${esc(u.email)}${u.is_admin?`<span class="badge admin">${T.badgeAdmin}</span>`:''}${u.is_dpo?`<span class="badge dpo">${T.badgeDpo}</span>`:''}${u.blocked?`<span class="badge blocked">${T.blocked}</span>`:''}</td>
      <td>${fmt(u.created_at)}</td>
      <td>${u.pres_count}</td>
      <td>${u.image_count}</td>
      <td>${u.blocked?T.blocked:T.active}</td>
      <td>
        <button data-act="pres">${T.btnContents}</button>
        ${RO ? '' : `<button data-act="setpw">${T.btnPassword}</button>
        <button data-act="dpo">${u.is_dpo?T.btnDpoOff:T.btnDpoOn}</button>
        ${u.is_admin?'':`<button data-act="block">${u.blocked?T.btnUnblock:T.btnBlock}</button>
        <button class="danger" data-act="del">${T.btnDelete}</button>`}`}
      </td>
    </tr>`).join('');
  document.getElementById('usersCount').textContent = d.users.length;
}

document.querySelector('#usersTable tbody').addEventListener('click', async e => {
  const btn = e.target.closest('button'); if (!btn) return;
  const tr = e.target.closest('tr'); const id = Number(tr.dataset.id); const email = tr.dataset.email;
  msg.textContent = ''; msg.style.color = '#c0392b';
  if (btn.dataset.act === 'pres') {
    const d = await api('presentations', null, '&user_id='+id);
    if (!d.ok) { msg.textContent = d.error||T.err; return; }
    document.getElementById('presPanel').style.display='block';
    document.getElementById('presTitle').textContent = fill(T.presOf, { email });
    document.getElementById('viewMap').style.display='none';
    document.querySelector('#presTable tbody').innerHTML = d.presentations.map(p => `
      <tr data-id="${p.id}">
        <td>${p.id}</td><td>${esc(p.title)}</td><td>${p.image_count}</td>
        <td>${p.shared?`<span class="badge shared">${T.yes}</span>`:T.no}</td>
        <td>${fmt(p.updated_at)}</td>
        <td><button data-act="view">${T.btnView}</button>
            ${RO ? '' : `<button class="danger" data-act="delpres">${T.btnDelete}</button>`}</td>
      </tr>`).join('') || `<tr><td colspan="6">${T.presEmpty}</td></tr>`;
    document.getElementById('presPanel').scrollIntoView({behavior:'smooth'});
  } else if (btn.dataset.act === 'setpw') {
    const pw = prompt(fill(T.pwPrompt, { email }));
    if (pw === null) return;
    if (pw.length < 12) { msg.textContent = T.pwTooShort; return; }
    const d = await api('setpassword', { user_id: id, password: pw });
    if (d.ok) { msg.style.color = '#1e7d34'; msg.textContent = fill(T.pwSet, { email }); loadAudit(); }
    else { msg.style.color = '#c0392b'; msg.textContent = d.error || T.err; }
  } else if (btn.dataset.act === 'block') {
    const blocked = btn.textContent.trim() === T.btnBlock ? 1 : 0;
    if (!confirm(fill(T.blockConfirm, { action: btn.textContent.trim(), email }))) return;
    const d = await api('block', { user_id: id, blocked });
    if (d.ok) { loadUsers(); loadAudit(); } else msg.textContent = d.error||T.err;
  } else if (btn.dataset.act === 'dpo') {
    const dpo = btn.textContent.trim() === T.btnDpoOn ? 1 : 0;
    const d = await api('setdpo', { user_id: id, dpo });
    if (d.ok) { loadUsers(); loadAudit(); } else msg.textContent = d.error||T.err;
  } else if (btn.dataset.act === 'del') {
    if (!confirm(fill(T.delUser1, { email }))) return;
    if (!confirm(T.delUser2)) return;
    const d = await api('deleteuser', { user_id: id });
    if (d.ok) { document.getElementById('presPanel').style.display='none'; loadUsers(); loadAudit(); }
    else msg.textContent = d.error||T.err;
  }
});

let viewMap = null, viewLayer = null;
document.querySelector('#presTable tbody').addEventListener('click', async e => {
  const btn = e.target.closest('button'); if (!btn) return;
  const id = Number(e.target.closest('tr').dataset.id);
  msg.textContent = '';
  if (btn.dataset.act === 'view') {
    const d = await api('presentation', null, '&id='+id);
    if (!d.ok) { msg.textContent = d.error||T.err; return; }
    const el = document.getElementById('viewMap');
    el.style.display='block';
    if (!viewMap) { viewMap = L.map('viewMap'); L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:T.osmAttr}).addTo(viewMap); }
    if (viewLayer) viewLayer.remove();
    viewLayer = L.featureGroup().addTo(viewMap);
    (d.presentation.data.pois||[]).forEach((p,i) => {
      const icon = L.divIcon({className:'poi-num', html:String(i+1), iconSize:[26,26], iconAnchor:[13,13]});
      L.marker([p.lat,p.lng],{icon}).addTo(viewLayer)
        .bindPopup('<strong>'+esc((i+1)+'. '+(p.name||T.station))+'</strong>'
          + (p.img ? '<br><img src="'+esc(p.img)+'" style="max-width:150px;max-height:110px;margin-top:6px;border-radius:6px">' : ''));
    });
    setTimeout(() => {
      viewMap.invalidateSize();
      const b = viewLayer.getBounds();
      if (b.isValid()) viewMap.fitBounds(b.pad(0.2)); else viewMap.setView([51,10],5);
    }, 50);
    loadAudit(); // der Einblick ist soeben protokolliert worden
  } else if (btn.dataset.act === 'delpres') {
    if (!confirm(fill(T.delPresConfirm, { id }))) return;
    const d = await api('deletepresentation', { id });
    if (d.ok) { loadUsers(); loadAudit(); document.getElementById('viewMap').style.display='none'; }
    else msg.textContent = d.error||T.err;
  }
});

async function loadAudit() {
  const d = await api('audit');
  if (!d.ok) return;
  document.querySelector('#auditTable tbody').innerHTML = d.audit.map(a => `
    <tr><td>${fmt(a.created_at)}</td><td>${esc(a.admin_email)}</td><td>${esc(a.action)}</td>
    <td>${a.target_user_id??''}</td><td>${a.target_pres_id??''}</td><td>${esc(a.detail)}</td></tr>`).join('')
    || `<tr><td colspan="6">${T.auditEmpty}</td></tr>`;
  document.getElementById('auditCount').textContent = d.audit.length;
}

async function loadReports() {
  const d = await api('reports');
  if (!d.ok) return;
  const catLabels = { urheberrecht:T.catUrheberrecht, persoenlichkeit:T.catPersoenlichkeit, gewalt_hass:T.catGewaltHass, spam:T.catSpam, sonstiges:T.catSonstiges };
  document.querySelector('#reportsTable tbody').innerHTML = d.reports.map(r => `
    <tr>
      <td>${fmt(r.created_at)}</td>
      <td>#${r.presentation_id} ${esc(r.title)} (${T.reportUser} ${r.user_id})</td>
      <td>${r.category ? esc(catLabels[r.category] || r.category) : '—'}</td>
      <td style="max-width:260px">${esc(r.reason)}</td>
      <td>${r.reporter_email ? `<a href="mailto:${esc(r.reporter_email)}">${esc(r.reporter_email)}</a>` : '—'}</td>
      <td>${r.status === 'open' ? `<span class="badge blocked">${T.reportOpen}</span>` : T.reportDone}</td>
      <td>
        <button data-view="${r.presentation_id}">${T.btnView}</button>
        ${(!RO && r.status === 'open') ? `<button data-close="${r.id}">${T.btnResolve}</button>` : ''}
      </td>
    </tr>`).join('') || `<tr><td colspan="7">${T.reportsEmpty}</td></tr>`;
  const open = d.reports.filter(r => r.status === 'open').length;
  const rc = document.getElementById('reportsCount');
  rc.textContent = open > 0 ? `${open} ${T.reportOpen}` : d.reports.length;
  rc.classList.toggle('alert', open > 0);
}

document.querySelector('#reportsTable tbody').addEventListener('click', async e => {
  const btn = e.target.closest('button'); if (!btn) return;
  msg.textContent = '';
  if (btn.dataset.view) {
    // gleicher auditierter Einblick wie im Präsentations-Panel
    const d = await api('presentation', null, '&id=' + btn.dataset.view);
    if (!d.ok) { msg.textContent = d.error || T.err; return; }
    const panel = document.getElementById('presPanel');
    panel.style.display = 'block';
    document.getElementById('presTitle').textContent =
      fill(T.reportedPres, { id: d.presentation.id, title: d.presentation.title });
    document.querySelector('#presTable tbody').innerHTML =
      `<tr data-id="${d.presentation.id}"><td>${d.presentation.id}</td><td>${esc(d.presentation.title)}</td>
       <td>-</td><td>${d.presentation.shared?T.yes:T.no}</td><td>-</td>
       <td><button data-act="view">${T.btnShowMap}</button>
           <button class="danger" data-act="delpres">${T.btnDelete}</button></td></tr>`;
    panel.scrollIntoView({behavior:'smooth'});
    loadAudit();
  } else if (btn.dataset.close) {
    const d = await api('closereport', { id: Number(btn.dataset.close) });
    if (d.ok) { loadReports(); loadAudit(); } else msg.textContent = d.error || T.err;
  }
});

// ==================== Registrierung & Zugang ====================
const regMode = document.getElementById('regMode');
const inviteBlock = document.getElementById('inviteBlock');

async function loadRegSettings() {
  const s = await api('settings');
  if (!s.ok) return;
  regMode.value = s.registrationMode;
  inviteBlock.style.display = s.registrationMode === 'invite' ? 'block' : 'none';
  document.getElementById('maxImages').value = s.maxImages;
  document.getElementById('landingMode').value = s.landingMode;
  document.getElementById('liveMaxHours').value = s.liveMaxHours;
  document.getElementById('featLive').checked = !!s.liveLocation;
}

document.getElementById('featLive').onchange = async (e) => {
  const saved = document.getElementById('featLiveSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setfeaturelive', { on: e.target.checked ? 1 : 0 });
  if (s.ok) {
    e.target.checked = !!s.liveLocation;   // tatsächlichen Stand spiegeln (ENV/config kann vorgehen)
    saved.textContent = T.saved;
    setTimeout(() => saved.textContent = '', 1800);
  } else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

document.getElementById('liveMaxSave').onclick = async () => {
  const saved = document.getElementById('liveMaxSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setlivemax', { hours: Number(document.getElementById('liveMaxHours').value) });
  if (s.ok) {
    document.getElementById('liveMaxHours').value = s.liveMaxHours;
    saved.textContent = T.saved;
    setTimeout(() => saved.textContent = '', 1800);
  } else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

document.getElementById('landingMode').onchange = async (e) => {
  const saved = document.getElementById('landingModeSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setlanding', { mode: e.target.value });
  if (s.ok) {
    document.getElementById('landingMode').value = s.landingMode;
    saved.textContent = T.saved;
    setTimeout(() => saved.textContent = '', 1800);
  } else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

document.getElementById('maxImagesSave').onclick = async () => {
  const saved = document.getElementById('maxImagesSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setmaximages', { maxImages: Number(document.getElementById('maxImages').value) });
  if (s.ok) {
    document.getElementById('maxImages').value = s.maxImages;
    saved.textContent = T.saved;
    setTimeout(() => saved.textContent = '', 1800);
  } else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

regMode.onchange = async () => {
  const s = await api('setmode', { mode: regMode.value });
  if (s.ok) {
    inviteBlock.style.display = s.registrationMode === 'invite' ? 'block' : 'none';
    const saved = document.getElementById('regModeSaved');
    saved.textContent = T.saved;
    setTimeout(() => saved.textContent = '', 1800);
    if (s.registrationMode === 'invite') loadInvites();
  } else msg.textContent = s.error || T.err;
};

async function loadInvites() {
  const d = await api('invites');
  if (!d.ok) return;
  document.querySelector('#invitesTable tbody').innerHTML = d.invites.map(i => {
    const url = new URL('index.php?invite=' + i.token, location.href).href;
    const used = i.used_at
      ? fill(T.usedBy, { email: esc(i.used_by_email || '') })
      : `<span class="badge blocked">${T.reportOpen}</span>`;
    return `<tr data-id="${i.id}">
      <td>${fmt(i.created_at)}</td>
      <td>${esc(i.note || '')}</td>
      <td>${used}</td>
      <td>${i.used_at ? '' : `<input readonly value="${esc(url)}" style="width:230px;font-size:11px;padding:3px 5px;border:1px solid #cbd2d9;border-radius:5px" onclick="this.select()">`}</td>
      <td>${i.used_at ? '' : `<button data-del="1">${T.btnDelete}</button>`}</td>
    </tr>`;
  }).join('') || `<tr><td colspan="5">${T.invitesEmpty}</td></tr>`;
}

document.getElementById('createInviteBtn').onclick = async () => {
  const s = await api('createinvite', { note: document.getElementById('inviteNote').value });
  if (s.ok) { document.getElementById('inviteNote').value = ''; loadInvites(); }
  else msg.textContent = s.error || T.err;
};

document.querySelector('#invitesTable tbody').addEventListener('click', async e => {
  const btn = e.target.closest('button[data-del]'); if (!btn) return;
  const id = Number(e.target.closest('tr').dataset.id);
  const s = await api('deleteinvite', { id });
  if (s.ok) loadInvites(); else msg.textContent = s.error || T.err;
});

document.getElementById('createUserBtn').onclick = async () => {
  const m = document.getElementById('createUserMsg');
  m.style.color = '#c0392b'; m.textContent = '';
  const s = await api('createuser', {
    email: document.getElementById('newUserEmail').value,
    password: document.getElementById('newUserPass').value
  });
  if (s.ok) {
    m.style.color = '#1e7d34';
    m.textContent = fill(T.userCreated, { email: s.email });
    document.getElementById('newUserEmail').value = '';
    document.getElementById('newUserPass').value = '';
    loadUsers();
  } else m.textContent = s.error || T.err;
};

// ---- Rechtstexte (Impressum/Datenschutz) ----
async function loadLegal() {
  const s = await api('legal');
  if (!s.ok) return;
  document.getElementById('legalImpressum').value = s.impressum || '';
  document.getElementById('legalDatenschutz').value = s.datenschutz || '';
  document.getElementById('legalServerregeln').value = s.serverregeln || '';
}
document.getElementById('legalSaveBtn').onclick = async () => {
  const saved = document.getElementById('legalSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setlegal', {
    impressum: document.getElementById('legalImpressum').value,
    datenschutz: document.getElementById('legalDatenschutz').value,
    serverregeln: document.getElementById('legalServerregeln').value
  });
  if (s.ok) { saved.textContent = T.saved; setTimeout(() => { saved.textContent=''; }, 2500); }
  else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

// ---- E-Mail-Versand (SMTP) ----
async function loadMailSettings() {
  const s = await api('mailsettings');
  if (!s.ok) return;
  document.getElementById('mHost').value = s.host || '';
  document.getElementById('mPort').value = s.port || 587;
  document.getElementById('mUser').value = s.user || '';
  document.getElementById('mFrom').value = s.from || '';
  document.getElementById('mFromName').value = s.fromName || '';
  document.getElementById('mBaseUrl').value = s.baseUrl || '';
  document.getElementById('mSecure').value = s.secure || 'tls';
  document.getElementById('mPass').placeholder = s.hasPass ? T.mailPassPh : '';
}
document.getElementById('mailSaveBtn').onclick = async () => {
  const mm = document.getElementById('mailMsg');
  mm.style.color = '#1e7d34'; mm.textContent = T.saving;
  const s = await api('setmailsettings', {
    host: document.getElementById('mHost').value,
    port: Number(document.getElementById('mPort').value) || 587,
    user: document.getElementById('mUser').value,
    pass: document.getElementById('mPass').value,
    clearpass: document.getElementById('mClearPass').checked ? 1 : 0,
    from: document.getElementById('mFrom').value,
    fromName: document.getElementById('mFromName').value,
    secure: document.getElementById('mSecure').value,
    baseUrl: document.getElementById('mBaseUrl').value
  });
  if (s.ok) {
    mm.style.color = '#1e7d34'; mm.textContent = T.saved;
    document.getElementById('mPass').value = '';
    document.getElementById('mClearPass').checked = false;
    loadMailSettings();
  } else { mm.style.color = '#c0392b'; mm.textContent = s.error || T.err; }
};
document.getElementById('mailTestBtn').onclick = async () => {
  const mm = document.getElementById('mailMsg');
  mm.style.color = '#667'; mm.textContent = T.sendingTest;
  const s = await api('testmail', {});
  if (s.ok) { mm.style.color = '#1e7d34'; mm.textContent = fill(T.testSent, { to: s.to }); }
  else { mm.style.color = '#c0392b'; mm.textContent = s.error || T.sendFail; }
};

// ---- Dienste / Integrationen ----
async function loadIntegrations() {
  const s = await api('integrations');
  if (!s.ok) return;
  const g = s.integrations || {}, layers = g.layers || {};
  document.getElementById('integTopo').checked = !!layers.Topo;
  document.getElementById('integSat').checked = !!layers.Satellit;
  document.getElementById('integLayersCustom').value = (layers.custom || [])
    .map(c => [c.name, c.url, c.attribution || '', c.maxZoom].join(' | ')).join('\n');
  document.getElementById('integPano').checked = !!g.panoramax;
  document.getElementById('integOverpass').checked = !!(g.overpass && g.overpass.enabled);
  document.getElementById('integOverpassEndpoints').value = ((g.overpass && g.overpass.endpoints) || []).join('\n');
  document.getElementById('integOverpassLimit').value = (g.overpass && g.overpass.limit && g.overpass.limit !== 500) ? g.overpass.limit : '';
  document.getElementById('integMap').checked = !!(g.mapillary && g.mapillary.enabled);
  document.getElementById('integMapToken').value = s.mapillaryToken || '';
  const r = g.routing || {};
  document.getElementById('integRoutingEngine').value = r.engine || '';
  document.getElementById('integRoutingUrl').value = r.url || '';
  document.getElementById('integRoutingKey').value = s.routingKey || '';
  document.getElementById('integRoutingProxy').checked = !!r.proxy;
  document.getElementById('integRoutingMaxWp').value = (r.maxWaypoints && r.maxWaypoints >= 2) ? r.maxWaypoints : '';
  document.getElementById('integRoutingOnError').value = r.onError || 'straight';
  const gc = g.geocoder || {};
  document.getElementById('integGeocoderEngine').value = (gc.engine === 'nominatim') ? 'nominatim' : 'photon';
  document.getElementById('integGeocoderUrl').value = gc.url || '';
  // P3 Hybrid: Roh-Werte (Bbox + Fallback)
  const cov = s.coverage || {};
  document.getElementById('integCovN').value = cov.n || '';
  document.getElementById('integCovS').value = cov.s || '';
  document.getElementById('integCovE').value = cov.e || '';
  document.getElementById('integCovW').value = cov.w || '';
  document.getElementById('integFbEngine').value = s.fbEngine || '';
  document.getElementById('integFbUrl').value = s.fbUrl || '';
  document.getElementById('integFbKey').value = s.fbKey || '';
  updateRoutingFields();
}

// Routing-Felder je nach Engine: Key-Feld nur bei GraphHopper; Basis-URL nur bei
// den Nicht-Standard-Engines; Hinweis, wenn dort die URL fehlt (sonst stiller
// Rückfall auf den FOSSGIS-OSRM-Standard).
function updateRoutingFields() {
  const eng = document.getElementById('integRoutingEngine').value;
  const url = document.getElementById('integRoutingUrl').value.trim();
  const needsUrl = ['osrm', 'graphhopper', 'valhalla', 'brouter'].includes(eng);
  document.getElementById('rtUrlWrap').style.display = needsUrl ? '' : 'none';
  document.getElementById('rtKeyWrap').style.display = (eng === 'graphhopper') ? '' : 'none';
  document.getElementById('rtUrlHint').style.display = (needsUrl && !url) ? '' : 'none';
}
document.getElementById('integRoutingEngine').addEventListener('change', updateRoutingFields);
document.getElementById('integRoutingUrl').addEventListener('input', updateRoutingFields);

document.getElementById('integSaveBtn').onclick = async () => {
  const saved = document.getElementById('integSaved');
  saved.style.color = '#1e7d34'; saved.textContent = '';
  const s = await api('setintegrations', {
    topo: document.getElementById('integTopo').checked ? 1 : 0,
    satellite: document.getElementById('integSat').checked ? 1 : 0,
    layersCustom: document.getElementById('integLayersCustom').value,
    panoramax: document.getElementById('integPano').checked ? 1 : 0,
    overpass: document.getElementById('integOverpass').checked ? 1 : 0,
    overpassEndpoints: document.getElementById('integOverpassEndpoints').value,
    overpassLimit: document.getElementById('integOverpassLimit').value,
    mapillary: document.getElementById('integMap').checked ? 1 : 0,
    mapillaryToken: document.getElementById('integMapToken').value,
    routingEngine: document.getElementById('integRoutingEngine').value,
    routingUrl: document.getElementById('integRoutingUrl').value,
    routingKey: document.getElementById('integRoutingKey').value,
    routingProxy: document.getElementById('integRoutingProxy').checked ? 1 : 0,
    routingMaxWaypoints: document.getElementById('integRoutingMaxWp').value,
    routingOnError: document.getElementById('integRoutingOnError').value,
    geocoderEngine: document.getElementById('integGeocoderEngine').value,
    geocoderUrl: document.getElementById('integGeocoderUrl').value,
    covN: document.getElementById('integCovN').value,
    covS: document.getElementById('integCovS').value,
    covE: document.getElementById('integCovE').value,
    covW: document.getElementById('integCovW').value,
    fbEngine: document.getElementById('integFbEngine').value,
    fbUrl: document.getElementById('integFbUrl').value,
    fbKey: document.getElementById('integFbKey').value
  });
  if (s.ok) { saved.textContent = T.saved; setTimeout(() => { saved.textContent = ''; }, 2500); }
  else { saved.style.color = '#c0392b'; saved.textContent = s.error || T.err; }
};

loadRegSettings(); loadInvites();
loadUsers(); loadAudit(); loadReports(); loadLegal(); loadMailSettings(); loadIntegrations();

// Nur-Lese-Modus (DSB): alle Einstell-/Verwaltungs-Elemente sperren. Die
// Lese-Buttons in den Tabellen (Inhalte/Einblick) bleiben nutzbar; der
// Server weist schreibende Aktionen ohnehin ab.
if (RO) {
  document.querySelectorAll('.admin-only input, .admin-only select, .admin-only textarea, .admin-only button')
    .forEach(el => { el.disabled = true; });
}
</script>
</body>
</html>
