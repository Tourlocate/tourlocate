<?php
// Impressum. Der Inhalt liegt – sobald im Admin-Bereich gepflegt – in
// app_settings (DB, persistentes Volume) und überlebt damit jeden Deploy.
// Ist nichts hinterlegt, erscheint die Platzhalter-Vorlage.
declare(strict_types=1);
$impressum = '';
$loggedIn = false;
try {
    require_once __DIR__ . '/api/bootstrap.php';
    $impressum = trim((string) tl_setting('impressum_html', ''));
    $loggedIn = current_user_id() !== null; // für sinnvollen „Zurück"/Home-Link
} catch (Throwable $e) {
    $impressum = ''; // DB/Config nicht verfügbar → Vorlage zeigen
}
$home = $loggedIn ? 'dashboard.php' : 'index.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Impressum — Tourlocate</title>
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a}
  .wrap{max-width:720px;margin:32px auto;padding:0 16px 40px}
  .card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:24px 26px}
  h1{font-size:20px;margin:0 0 16px}
  h2{font-size:15px;margin:20px 0 6px}
  p{font-size:14px;line-height:1.55;margin:6px 0}
  .todo{background:#fff7e6;border:1px solid #f0d9a8;border-radius:8px;padding:10px 12px;
        font-size:13px;color:#8a5a00;margin:0 0 18px}
  a{color:#2b6cb0}
  .topbar{margin:0 0 10px}
  .topbar a{font-weight:600;text-decoration:none}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="topbar"><a href="<?= $home ?>" id="backLink">‹ Zurück</a></div>
    <h1>Impressum</h1>
<?php if ($impressum !== ''): ?>
    <?= $impressum /* vom Admin gepflegt (vertrauenswürdig) */ ?>
<?php else: ?>
    <p class="todo"><strong>TODO (Betreiber):</strong> Diese Seite ist eine Vorlage. Bitte im
    Admin-Bereich unter „Rechtstexte" die eigenen Angaben eintragen (sie werden in der Datenbank
    gespeichert und bleiben bei einem Neu-Deploy erhalten).
    Für einen in Deutschland öffentlich betriebenen Dienst sind Impressumsangaben nach
    § 5 DDG verpflichtend.</p>

    <h2>Angaben gemäß § 5 DDG</h2>
    <p>[Vorname Nachname]<br>[Straße Hausnummer]<br>[PLZ Ort]<br>Deutschland</p>

    <h2>Kontakt</h2>
    <p>E-Mail: [kontakt@example.org]</p>

    <h2>Inhalte Dritter</h2>
    <p>Auf dieser Plattform veröffentlichen registrierte Nutzerinnen und Nutzer eigene
    Inhalte (Fotos, Ortsangaben, Texte). Für diese Inhalte sind die jeweiligen
    Nutzer verantwortlich. Rechtsverletzende Inhalte können über den Link
    „Inhalt melden" auf der jeweiligen Seite oder per E-Mail an die oben genannte
    Adresse gemeldet werden; gemeldete Inhalte werden geprüft und bei
    Rechtsverstößen entfernt.</p>

    <h2>Kartenmaterial</h2>
    <p>Kartendaten © <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap-Mitwirkende</a> (ODbL).</p>
<?php endif; ?>

    <!-- Kurz-Attribution hier; die vollständige Danksagung steht auf credits.php. -->
    <h2 style="margin-top:26px">Verwendete Dienste &amp; Daten</h2>
    <p>Kartendaten © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap-Mitwirkende</a> (ODbL). Die vollständige Liste der genutzten freien Dienste, Daten und Bibliotheken steht unter <a href="credits.php">Credits</a>.</p>

    <p style="margin-top:22px"><a href="credits.php">Credits</a> ·
    <a href="datenschutz.php">Datenschutzerklärung</a> ·
    <a href="serverregeln.php">Serverregeln</a> ·
    <a href="<?= $home ?>"><?= $loggedIn ? 'Zum Dashboard' : 'Zur Anmeldung' ?></a></p>
  </div>
</div>
<script>
  // „Zurück" bevorzugt zur vorigen Seite (woher man kam); sonst zur
  // kontextpassenden Startseite (Dashboard, wenn angemeldet, sonst Anmeldung).
  document.getElementById('backLink').onclick = function (e) {
    if (history.length > 1) { e.preventDefault(); history.back(); }
  };
</script>
</body>
</html>
