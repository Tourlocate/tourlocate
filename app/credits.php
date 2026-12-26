<?php
// Danke / Credits — eigene, prominent verlinkte Seite (statt nur im Impressum).
// Nennt die genutzten freien Daten/Dienste/Bibliotheken und dankt osmapp.
// Reiner statischer Inhalt; bootstrap nur für den kontextpassenden Home-Link.
declare(strict_types=1);
$loggedIn = false;
try {
    require_once __DIR__ . '/api/bootstrap.php';
    $loggedIn = current_user_id() !== null;
} catch (Throwable $e) {
    $loggedIn = false;
}
$home = $loggedIn ? 'dashboard.php' : 'index.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Danke — Tourlocate</title>
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a}
  .wrap{max-width:720px;margin:32px auto;padding:0 16px 40px}
  .card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:24px 26px}
  h1{font-size:20px;margin:0 0 6px}
  .lead{color:#55697c;font-size:14px;margin:0 0 16px}
  h2{font-size:15px;margin:20px 0 6px}
  p{font-size:14px;line-height:1.6;margin:6px 0}
  a{color:#2b6cb0}
  .topbar{margin:0 0 10px}
  .topbar a{font-weight:600;text-decoration:none}
  .foot{margin-top:22px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="topbar"><a href="<?= $home ?>" id="backLink">‹ Zurück</a></div>
    <h1>Danke</h1>
    <p class="lead">Tourlocate steht auf den Schultern vieler freier Projekte. Herzlichen Dank an alle Beteiligten.</p>

    <h2>Kartendaten</h2>
    <p>© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap-Mitwirkende</a> (ODbL).</p>

    <h2>Karten &amp; Darstellung</h2>
    <p><a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a> (CC BY-NC-SA).</p>

    <h2>Dienste</h2>
    <p>Routing über <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a>-OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> und <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; Suche über <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> und <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; „Orte in der Nähe" über die <a href="https://overpass-api.de/" target="_blank" rel="noopener">Overpass-API</a>; Wander-/Radwege von <a href="https://waymarkedtrails.org/" target="_blank" rel="noopener">Waymarked Trails</a>.</p>

    <h2>Inhalte</h2>
    <p><a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</p>

    <h2>Bibliotheken &amp; Schema</h2>
    <p>Leaflet.markercluster, @tmcw/togeojson, heic2any; Kategorien nach dem <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a> (ISC).</p>

    <h2>Besonderer Dank</h2>
    <p>An <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0, von Jan Zbyszyński): etliche OSM-nahe Funktionen — Suche mit Tippvervollständigung, das „Mehr Infos"-Panel, das Overpass-Failover und die klickbare Vektorkarte — sind daran angelehnt.</p>

    <p class="foot"><a href="impressum.php">Impressum</a> ·
    <a href="datenschutz.php">Datenschutzerklärung</a> ·
    <a href="serverregeln.php">Serverregeln</a> ·
    <a href="<?= $home ?>"><?= $loggedIn ? 'Zum Dashboard' : 'Zur Anmeldung' ?></a></p>
  </div>
</div>
<script>
  document.getElementById('backLink').onclick = function (e) {
    if (history.length > 1) { e.preventDefault(); history.back(); }
  };
</script>
</body>
</html>
