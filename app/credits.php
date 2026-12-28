<?php
// Credits — eigene, prominent verlinkte Seite (statt nur im Impressum). Nennt die
// genutzten freien Daten/Dienste/Bibliotheken und dankt osmapp. Viersprachig
// (de/en/fr/es) — Texte wie im statischen Danke-Dialog (js/map-i18n.js).
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';

// Sprachumschaltung (?lang=…)
if (tl_handle_lang_switch()) {
    exit;
}

$loggedIn = current_user_id() !== null;
$home = $loggedIn ? 'dashboard.php' : 'index.php';
$lang = tl_lang();

$TITLE = ['de' => 'Credits', 'en' => 'Credits', 'fr' => 'Remerciements', 'es' => 'Agradecimientos'];
$LEAD  = [
    'de' => 'Tourlocate steht auf den Schultern vieler freier Projekte. Herzlichen Dank an alle Beteiligten.',
    'en' => 'Tourlocate stands on the shoulders of many free projects. Many thanks to everyone involved.',
    'fr' => 'Tourlocate repose sur de nombreux projets libres. Un grand merci à toutes et tous.',
    'es' => 'Tourlocate se apoya en muchos proyectos libres. Muchas gracias a todas las personas implicadas.',
];
$BODY = [
'de' => <<<'HTML'
      <ul>
        <li><strong>Kartendaten:</strong> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>-Mitwirkende (ODbL).</li>
        <li><strong>Karten &amp; Darstellung:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Dienste:</strong> Routing über <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a>-OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> und <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; Suche über <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> und <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; „Orte in der Nähe" über die <a href="https://overpass-api.de/" target="_blank" rel="noopener">Overpass-API</a>; Wander-/Radwege von <a href="https://waymarkedtrails.org/" target="_blank" rel="noopener">Waymarked Trails</a>.</li>
        <li><strong>Inhalte:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliotheken:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; Kategorien nach dem <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Besonderer Dank an <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): etliche OSM-nahe Funktionen — Suche mit Tippvervollständigung, das „Mehr Infos"-Panel, das Overpass-Failover und die klickbare Vektorkarte — sind daran angelehnt.</li>
      </ul>
HTML,
'en' => <<<'HTML'
      <ul>
        <li><strong>Map data:</strong> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors (ODbL).</li>
        <li><strong>Maps &amp; rendering:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Services:</strong> routing via <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> and <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; search via <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> and <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; "nearby places" via the <a href="https://overpass-api.de/" target="_blank" rel="noopener">Overpass API</a>; hiking/cycling routes from <a href="https://waymarkedtrails.org/" target="_blank" rel="noopener">Waymarked Trails</a>.</li>
        <li><strong>Content:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Libraries:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; categories based on the <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Special thanks to <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): several OSM-related features — type-ahead search, the "More info" panel, the Overpass failover and the clickable vector map — are modelled on it.</li>
      </ul>
HTML,
'fr' => <<<'HTML'
      <ul>
        <li><strong>Données cartographiques :</strong> © les contributeurs d’<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> (ODbL).</li>
        <li><strong>Cartes &amp; rendu :</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> &amp; <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Services :</strong> itinéraires via <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> et <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a> ; recherche via <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> et <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a> ; « lieux à proximité » via l’<a href="https://overpass-api.de/" target="_blank" rel="noopener">API Overpass</a> ; sentiers de randonnée/vélo de <a href="https://waymarkedtrails.org/" target="_blank" rel="noopener">Waymarked Trails</a>.</li>
        <li><strong>Contenus :</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipédia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliothèques :</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any ; catégories d’après l’<a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Un merci particulier à <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0) : plusieurs fonctions liées à OSM — la recherche avec autocomplétion, le panneau « Plus d’infos », le basculement Overpass et la carte vectorielle cliquable — s’en inspirent.</li>
      </ul>
HTML,
'es' => <<<'HTML'
      <ul>
        <li><strong>Datos del mapa:</strong> © colaboradores de <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> (ODbL).</li>
        <li><strong>Mapas y representación:</strong> <a href="https://leafletjs.com/" target="_blank" rel="noopener">Leaflet</a>, <a href="https://opentopomap.org/" target="_blank" rel="noopener">OpenTopoMap</a>, <a href="https://www.cyclosm.org/" target="_blank" rel="noopener">CyclOSM</a>, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a> y <a href="https://maplibre.org/" target="_blank" rel="noopener">MapLibre</a>, <a href="https://s2maps.eu/" target="_blank" rel="noopener">EOX Sentinel-2</a>.</li>
        <li><strong>Servicios:</strong> rutas mediante <a href="https://www.fossgis.de/" target="_blank" rel="noopener">FOSSGIS</a> OSRM, <a href="https://www.graphhopper.com/" target="_blank" rel="noopener">GraphHopper</a> y <a href="https://valhalla.github.io/valhalla/" target="_blank" rel="noopener">Valhalla</a>; búsqueda mediante <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a> y <a href="https://photon.komoot.io/" target="_blank" rel="noopener">Komoot Photon</a>; «lugares cercanos» mediante la <a href="https://overpass-api.de/" target="_blank" rel="noopener">API Overpass</a>; rutas de senderismo/ciclismo de <a href="https://waymarkedtrails.org/" target="_blank" rel="noopener">Waymarked Trails</a>.</li>
        <li><strong>Contenidos:</strong> <a href="https://www.wikipedia.org/" target="_blank" rel="noopener">Wikipedia</a> / <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>, <a href="https://www.wikidata.org/" target="_blank" rel="noopener">Wikidata</a>, <a href="https://panoramax.fr/" target="_blank" rel="noopener">Panoramax</a> (CC-BY-SA), <a href="https://www.mapillary.com/" target="_blank" rel="noopener">Mapillary</a>.</li>
        <li><strong>Bibliotecas:</strong> Leaflet.markercluster, @tmcw/togeojson, heic2any; categorías según el <a href="https://github.com/openstreetmap/id-tagging-schema" target="_blank" rel="noopener">iD Tagging Schema</a>.</li>
        <li>Un agradecimiento especial a <strong><a href="https://osmapp.org/" target="_blank" rel="noopener">osmapp</a></strong> (GPL-3.0): varias funciones relacionadas con OSM — la búsqueda con autocompletado, el panel «Más información», la conmutación de Overpass y el mapa vectorial interactivo — están inspiradas en él.</li>
      </ul>
HTML,
];

$title = $TITLE[$lang] ?? $TITLE['de'];
$lead  = $LEAD[$lang]  ?? $LEAD['de'];
$body  = $BODY[$lang]  ?? $BODY['de'];
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($title, ENT_QUOTES) ?> — Tourlocate</title>
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a}
  .wrap{max-width:720px;margin:32px auto;padding:0 16px 40px}
  .card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:24px 26px}
  h1{font-size:20px;margin:0 0 6px}
  .lead{color:#55697c;font-size:14px;margin:0 0 14px}
  p, li{font-size:14px;line-height:1.6;margin:6px 0}
  ul{margin:8px 0;padding-left:22px}
  a{color:#2b6cb0}
  .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 10px}
  .topbar a{font-weight:600;text-decoration:none}
  .topbar .lang{font-weight:400;font-size:12px;color:#888}
  .foot{margin-top:22px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="topbar">
      <a href="<?= $home ?>" id="backLink">&lsaquo; <?= L('Zurück', 'Back') ?></a>
      <span class="lang"><?= tl_lang_switcher_links() ?></span>
    </div>
    <h1><?= htmlspecialchars($title, ENT_QUOTES) ?></h1>
    <p class="lead"><?= htmlspecialchars($lead, ENT_QUOTES) ?></p>
<?= $body /* statische, vertrauenswürdige Vorlage */ ?>

    <p class="foot"><a href="impressum.php"><?= L('Impressum', 'Imprint') ?></a> ·
    <a href="datenschutz.php"><?= L('Datenschutzerklärung', 'Privacy policy') ?></a> ·
    <a href="serverregeln.php"><?= L('Serverregeln', 'Server rules') ?></a> ·
    <a href="<?= $home ?>"><?= $loggedIn ? L('Zum Dashboard', 'To the dashboard') : L('Zur Anmeldung', 'To the login') ?></a></p>
  </div>
</div>
<script>
  document.getElementById('backLink').onclick = function (e) {
    if (history.length > 1) { e.preventDefault(); history.back(); }
  };
</script>
</body>
</html>
