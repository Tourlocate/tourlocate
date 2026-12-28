<?php
// Öffentliche Nur-Ansicht einer geteilten Präsentation.
//   view.php?t=<share_token>
// Kein Login nötig. Bei Passwortschutz erst ein Gate; nach korrekter
// Eingabe (api/share.php?action=unlock) merkt die Session die Freigabe.
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';
tl_session_start();

// DE·EN-Umschaltung (?lang=…) — Token in ?t=… bleibt erhalten.
if (tl_handle_lang_switch()) {
    exit;
}

$token = (string) ($_GET['t'] ?? '');

$st = db()->prepare(
    'SELECT id, title, line_mode, data_json, share_password_hash
       FROM presentations WHERE share_token = ?'
);
$st->execute([$token]);
$P = $token !== '' ? $st->fetch() : false;

// Kleine Fehlerseite
function view_message(string $html): void
{
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="' . tl_lang() . '"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Tourlocate</title><style>body{margin:0;font-family:system-ui,sans-serif;'
       . 'background:#f4f6f8;color:#1a1a1a;display:flex;min-height:100vh;align-items:center;'
       . 'justify-content:center;padding:20px;text-align:center}</style></head><body><div>'
       . $html . '</div></body></html>';
    exit;
}

if (!$P) {
    view_message('<h1>' . L('Nicht gefunden', 'Not found') . '</h1><p>'
        . L('Dieser Link ist ungültig oder wurde deaktiviert.',
             'This link is invalid or has been deactivated.') . '</p>');
}

$pid = (int) $P['id'];
$needsPassword = $P['share_password_hash'] !== null;
$unlocked = !empty($_SESSION['share_ok'][$pid]);

// ---- Passwort-Gate ---------------------------------------------------
if ($needsPassword && !$unlocked) {
    $csrf = csrf_token();
    ?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($P['title'], ENT_QUOTES) ?> — Tourlocate</title>
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  body{margin:0;font-family:system-ui,sans-serif;background:#f4f6f8;color:#1a1a1a;
       display:flex;min-height:100vh;align-items:center;justify-content:center;padding:16px}
  .card{background:#fff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.1);
        padding:26px;width:100%;max-width:340px;text-align:center}
  h1{font-size:17px;margin:0 0 6px}
  p{font-size:13px;color:#555;margin:0 0 16px}
  input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd2d9;border-radius:7px;font:inherit}
  button{width:100%;margin-top:12px;padding:10px;border:0;border-radius:7px;background:#2b6cb0;
         color:#fff;font:inherit;font-weight:600;cursor:pointer}
  .msg{margin-top:10px;font-size:13px;color:#c0392b;min-height:1em}
</style>
</head>
<body>
<div class="card">
  <h1><?= htmlspecialchars($P['title'], ENT_QUOTES) ?></h1>
  <p><?= L('Diese Präsentation ist passwortgeschützt.', 'This presentation is password-protected.') ?></p>
  <form id="f">
    <input id="pw" type="password" placeholder="<?= L('Passwort', 'Password') ?>" autocomplete="off" autofocus>
    <button type="submit"><?= L('Ansehen', 'View') ?></button>
  </form>
  <div class="msg" id="msg"></div>
</div>
<script>
const TOKEN = <?= json_encode($token) ?>, CSRF = <?= json_encode($csrf) ?>;
const ERR = <?= json_encode(L('Fehler.', 'Error.')) ?>;
document.getElementById('f').addEventListener('submit', async (e) => {
  e.preventDefault();
  const msg = document.getElementById('msg'); msg.textContent = '';
  const res = await fetch('api/share.php?action=unlock', {
    method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF},
    body: JSON.stringify({ token: TOKEN, password: document.getElementById('pw').value })
  });
  const data = await res.json().catch(()=>({}));
  if (data.ok) location.reload();
  else msg.textContent = data.error || ERR;
});
</script>
</body>
</html>
    <?php
    exit;
}

// ---- Freigegebene Ansicht -------------------------------------------
$data = json_decode($P['data_json'] ?: '{}', true) ?: [];
$viewData = [
    'title'    => $P['title'],
    'lineMode' => $P['line_mode'],
    'pois'     => $data['pois'] ?? [],
    'route'    => $data['route'] ?? [],
    'allowDownload' => !empty($data['allowDownload']),
];
$json = json_encode($viewData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$json = str_replace('<', '\\u003c', $json); // nie </script> in der Payload

// Strings für das Client-JS (als T-Objekt eingebettet) + Datums-Locale.
$T = [
    'myLocation'    => L('Mein Standort', 'My location'),
    'locError'      => L('Standort konnte nicht ermittelt werden. Ist die Ortungsfreigabe im Browser erteilt?',
                         'Could not determine your location. Is location access allowed in the browser?'),
    'download'      => L('⤓ Bild herunterladen', '⤓ Download image'),
    'station'       => L('Station', 'Stop'),
    'link'          => L('Link', 'Link'),
    'total'         => L('Gesamt', 'Total'),
    'reportThanks'  => L('Danke — die Meldung wurde übermittelt.', 'Thank you — your report has been submitted.'),
    'error'         => L('Fehler.', 'Error.'),
    'connError'     => L('Verbindungsfehler.', 'Connection error.'),
];
$locale = tl_lang() === 'en' ? 'en-GB' : 'de-DE';
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($P['title'], ENT_QUOTES) ?> — Tourlocate</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<link rel="icon" type="image/png" href="../img/logo.png">
<style>
  html,body{height:100%;margin:0;font-family:system-ui,sans-serif}
  #bar{display:flex;align-items:center;gap:10px;padding:8px 14px;background:#fff;border-bottom:1px solid #e2e8f0}
  #bar img{width:26px;height:26px;border-radius:50%}
  #bar strong{font-size:16px}
  /* dvh = sichtbare Viewporthöhe (ohne mobile Browserleiste); vh als Fallback,
     sonst ragt der untere Kartenrand (und die Steuerelemente) hinter die Leiste. */
  #map{height:calc(100vh - 45px);height:calc(100dvh - 45px)}
  .poi-num{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;background:#2b6cb0;
           color:#fff;font-weight:700;font-size:13px;border:2px solid #fff;box-shadow:0 0 4px rgba(0,0,0,.3)}
  .tl-card{font:12px/1.3 system-ui,sans-serif;display:flex;flex-direction:column;gap:6px}
  .tl-date{color:#777;font-size:11px}
  button.thumb{padding:0;border:0;background:none;cursor:zoom-in}
  .tl-thumb{width:120px;height:90px;background:#fff;border:1px solid #e6e6e6;border-radius:6px;
            display:inline-flex;align-items:center;justify-content:center;overflow:hidden}
  .tl-thumb>img{width:100%;height:100%;object-fit:contain;display:block}
  .tl-credit{font-size:10px;color:#777;max-width:200px}
  .tl-credit a{color:#777}
</style>
</head>
<body>
<div id="bar">
  <img src="../img/logo.png" alt="" onerror="this.style.display='none'">
  <strong style="flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($P['title'], ENT_QUOTES) ?></strong>
  <span style="font-size:12px;color:#888;white-space:nowrap"><?= tl_lang_switcher_links() ?></span>
  <a href="#" id="reportLink" style="font-size:12px;color:#888;white-space:nowrap"><?= L('Inhalt melden', 'Report content') ?></a>
  <a href="credits.php" style="font-size:12px;color:#888;white-space:nowrap"><?= L('Credits', 'Credits') ?></a>
  <a href="impressum.php" style="font-size:12px;color:#888;white-space:nowrap"><?= L('Impressum', 'Imprint') ?></a>
</div>
<div id="map"></div>

<!-- Melde-Dialog -->
<div id="reportModal" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px">
  <div style="background:#fff;border-radius:12px;padding:20px;max-width:420px;width:100%">
    <strong><?= L('Inhalt melden', 'Report content') ?></strong>
    <p style="font-size:13px;color:#555;margin:8px 0"><?= L(
      'Du hältst Inhalte dieser Seite für rechtswidrig oder unangemessen? Beschreibe kurz das Problem — der Betreiber prüft die Meldung.',
      'Do you consider content on this page unlawful or inappropriate? Briefly describe the problem — the operator will review the report.') ?></p>
    <textarea id="reportReason" rows="4" style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:inherit" placeholder="<?= L('Was ist das Problem? (mind. 10 Zeichen)', 'What is the problem? (min. 10 characters)') ?>"></textarea>
    <select id="reportCategory" style="width:100%;box-sizing:border-box;margin-top:8px;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
      <option value=""><?= L('Kategorie wählen (optional) …', 'Choose a category (optional) …') ?></option>
      <option value="urheberrecht"><?= L('Urheberrecht', 'Copyright') ?></option>
      <option value="persoenlichkeit"><?= L('Persönlichkeitsrecht / Privatsphäre', 'Personal rights / privacy') ?></option>
      <option value="gewalt_hass"><?= L('Gewalt / Hass', 'Violence / hate') ?></option>
      <option value="spam"><?= L('Spam / Irreführung', 'Spam / misleading') ?></option>
      <option value="sonstiges"><?= L('Sonstiges', 'Other') ?></option>
    </select>
    <input id="reportEmail" type="email" placeholder="<?= L('Deine E-Mail für Rückfragen (optional)', 'Your email for follow-up questions (optional)') ?>" autocomplete="email" style="width:100%;box-sizing:border-box;margin-top:8px;padding:8px;border:1px solid #cbd2d9;border-radius:7px;font:inherit">
    <div style="display:flex;gap:8px;margin-top:10px;justify-content:flex-end">
      <button id="reportCancel" style="padding:8px 12px;border:1px solid #cbd2d9;border-radius:7px;background:#fff;cursor:pointer"><?= L('Abbrechen', 'Cancel') ?></button>
      <button id="reportSend" style="padding:8px 12px;border:0;border-radius:7px;background:#c0392b;color:#fff;font-weight:600;cursor:pointer"><?= L('Melden', 'Report') ?></button>
    </div>
    <div id="reportMsg" style="font-size:13px;min-height:1em;margin-top:8px"></div>
  </div>
</div>

<script id="tl-data" type="application/json"><?= $json ?></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
  var D = JSON.parse(document.getElementById('tl-data').textContent);
  var T = <?= json_encode($T, JSON_UNESCAPED_UNICODE) ?>;
  var LOCALE = <?= json_encode($locale) ?>;
  function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
  // Nutzer-Link entschärfen: javascript:/data: usw. als href blockieren
  function safeUrl(u){ u=String(u==null?'':u).replace(/[\u0000-\u001F]/g,'').trim(); if(!u) return ''; if(/^(https?:|mailto:|tel:)/i.test(u)) return u; if(/^[a-z][a-z0-9+.-]*:/i.test(u)) return ''; return u; }

  var map = L.map('map').setView([0,0],2);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom:19, attribution:'© OpenStreetMap-Mitwirkende'
  }).addTo(map);

  // "Mein Standort": blauer Punkt + Genauigkeitskreis, folgt mit; erneuter
  // Klick stoppt. Hilft beim Folgen der Tour unterwegs. Nur über HTTPS.
  (function(){
    var active=false, dot=null, ring=null, firstFix=true;
    var svg='<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2b6cb0" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3.5"/><line x1="12" y1="1.5" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="22.5"/><line x1="1.5" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="22.5" y2="12"/></svg>';
    var btn=L.DomUtil.create('a'); btn.href='#'; btn.title=T.myLocation;
    btn.setAttribute('role','button'); btn.setAttribute('aria-label',T.myLocation);
    btn.innerHTML=svg; btn.style.cssText='display:flex;align-items:center;justify-content:center;width:30px;height:30px';
    function stop(){ active=false; map.stopLocate(); btn.style.background='';
      if(dot){map.removeLayer(dot);dot=null;} if(ring){map.removeLayer(ring);ring=null;} }
    function start(){ active=true; firstFix=true; btn.style.background='#d2e3f7';
      map.locate({watch:true,enableHighAccuracy:true,maxZoom:16}); }
    L.DomEvent.on(btn,'click',function(e){ L.DomEvent.stop(e); active?stop():start(); });
    map.on('locationfound', function(e){
      if(!active) return;
      if(!dot){
        dot=L.circleMarker(e.latlng,{radius:7,color:'#fff',weight:2,fillColor:'#2b6cb0',fillOpacity:1,interactive:false}).addTo(map);
        ring=L.circle(e.latlng,{radius:e.accuracy,color:'#2b6cb0',weight:1,fillColor:'#2b6cb0',fillOpacity:0.12,interactive:false}).addTo(map);
      } else { dot.setLatLng(e.latlng); ring.setLatLng(e.latlng).setRadius(e.accuracy); }
      if(firstFix){ map.setView(e.latlng, Math.max(map.getZoom(),15)); firstFix=false; }
    });
    map.on('locationerror', function(){ if(!active) return; stop();
      alert(T.locError); });
    var ctrl=L.control({position:'bottomright'});
    ctrl.onAdd=function(){ var d=L.DomUtil.create('div','leaflet-bar'); d.appendChild(btn);
      // Etwas höher und mit Rand-Abstand, damit der Knopf auf Handys nicht
      // hinter Browserleiste / iOS-Home-Indikator rutscht (Safe-Area beachten).
      d.style.marginBottom='calc(16px + env(safe-area-inset-bottom, 0px))';
      d.style.marginRight='12px';
      L.DomEvent.disableClickPropagation(d); return d; };
    ctrl.addTo(map);
  })();

  // Mini-Lightbox
  var W=document.createElement('div');
  W.style.cssText='position:fixed;inset:0;display:none;flex-direction:column;align-items:center;justify-content:center;gap:12px;background:rgba(0,0,0,.92);z-index:99999;padding:4vh';
  var I=document.createElement('img'); I.style.cssText='max-width:92vw;max-height:86vh;border-radius:10px';
  W.appendChild(I);
  // Bild-Attribution als Bildunterschrift (CC-BY(-SA)-Pflicht, auch im Vollbild)
  var C=document.createElement('div'); C.style.cssText='color:#ddd;font:500 12px/1.4 system-ui,sans-serif;text-align:center;max-width:92vw';
  W.appendChild(C);
  if (D.allowDownload) {
    var DLB=document.createElement('button');
    DLB.type='button'; DLB.textContent=T.download;
    DLB.style.cssText='padding:7px 14px;border:0;border-radius:6px;background:#2b6cb0;color:#fff;font:600 13px/1 system-ui,sans-serif;cursor:pointer';
    DLB.addEventListener('click', function(ev){
      ev.stopPropagation();
      if(!I.src) return;
      var a=document.createElement('a'); a.href=I.src;
      var nm=(I.alt||'tourlocate-bild').replace(/[^\w.-]+/g,'_').slice(0,60)||'tourlocate-bild';
      if(!/\.(jpe?g|png|webp)$/i.test(nm)) nm+='.jpg';
      a.download=nm; document.body.appendChild(a); a.click(); a.remove();
    });
    W.appendChild(DLB);
  }
  document.body.appendChild(W);
  W.addEventListener('click', function(){ W.style.display='none'; I.removeAttribute('src'); });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape'){ W.style.display='none'; } });
  document.addEventListener('click', function(e){
    var b=e.target.closest && e.target.closest('button.thumb'); if(!b) return;
    I.src=b.getAttribute('data-img'); I.alt=b.getAttribute('data-title')||''; C.textContent=b.getAttribute('data-credit')||''; W.style.display='flex';
  }, true);

  var markers=L.featureGroup().addTo(map);
  (D.pois||[]).forEach(function(p,i){
    var icon=L.divIcon({className:'poi-num', html:String(i+1), iconSize:[26,26], iconAnchor:[13,13]});
    var m=L.marker([p.lat,p.lng],{icon:icon}).addTo(markers);
    var title=(i+1)+'. '+(p.name||T.station);
    var dateHtml='';
    if (p.createdAt){ var d=new Date(p.createdAt); if(!isNaN(d)) dateHtml='<div class="tl-date">'+esc(d.toLocaleString(LOCALE))+'</div>'; }
    var _lu=safeUrl(p.link);
    var linkHtml=_lu?'<div><a href="'+esc(_lu)+'" target="_blank" rel="noopener">'+esc(p.linkText||T.link)+'</a></div>':'';
    var _wu=safeUrl(p.wikipedia);
    var wikiHtml=_wu?'<div><a href="'+esc(_wu)+'" target="_blank" rel="noopener">'+esc('📖 '+(p.wikipediaText||'Wikipedia'))+'</a></div>':'';
    var imgHtml=p.img?'<div><button type="button" class="thumb" data-img="'+esc(p.img)+'" data-title="'+esc(title)+'" data-credit="'+esc(p.imgAttribution||'')+'"><span class="tl-thumb"><img src="'+esc(p.img)+'" alt=""></span></button></div>':'';
    // Bild-Attribution (CC-BY(-SA)-Pflicht, auch in der geteilten Ansicht)
    var creditHtml='';
    if (p.img && p.imgAttribution){ var _cu=safeUrl(p.imgAttributionUrl); creditHtml=_cu?'<div class="tl-credit"><a href="'+esc(_cu)+'" target="_blank" rel="noopener">'+esc(p.imgAttribution)+'</a></div>':'<div class="tl-credit">'+esc(p.imgAttribution)+'</div>'; }
    m.bindPopup('<div class="tl-card"><strong>'+esc(title)+'</strong>'+dateHtml+linkHtml+wikiHtml+imgHtml+creditHtml+'</div>');
  });

  // Verbindung gemäß Einstellung: keine / Linie / Route
  if (D.lineMode !== 'none') {
    // Geometrie-Quelle: Neue Präsentationen speichern bei "Route" nur die
    // Abschnitte (routeSegments) und lassen `route` leer (keine Doppelung) — die
    // Linie wird hier daraus zusammengesetzt, die km-Summe aus den Abschnitts-km
    // (exakt). Ältere Präsentationen haben `route` gefüllt → wie bisher.
    var segs = D.routeSegments && D.routeSegments.segments;
    var line, kmFromSegs = null;
    if ((!Array.isArray(D.route) || !D.route.length) && Array.isArray(segs) && segs.length) {
      line = []; kmFromSegs = 0;
      segs.forEach(function(s){
        if (!Array.isArray(s.coords)) return;
        if (typeof s.km === 'number') kmFromSegs += s.km;
        for (var j = (line.length ? 1 : 0); j < s.coords.length; j++) line.push(s.coords[j]);
      });
    } else {
      line = (Array.isArray(D.route) && D.route.length>1)
        ? D.route
        : (D.pois||[]).map(function(p){ return [p.lat,p.lng]; });
    }
    if (line.length>1) {
      L.polyline(line, {weight:4, color:'#d33'}).addTo(map);
      // Gesamtstrecke entlang der Verbindung (Route-Geometrie bzw. Luftlinie)
      // als kleines Feld unten links — wie im Editor („Gesamt: X.X km").
      var km = 0;
      if (kmFromSegs != null) km = kmFromSegs;
      else for (var k = 1; k < line.length; k++) km += haversineKm(line[k-1], line[k]);
      if (km > 0) {
        var dc = L.control({ position: 'bottomleft' });
        dc.onAdd = function () {
          var el = L.DomUtil.create('div');
          el.style.cssText = 'background:#fff;border-radius:16px;padding:5px 12px;'
            + 'font:13px/1.2 system-ui,sans-serif;font-weight:600;color:#1a1a1a;'
            + 'box-shadow:0 1px 6px rgba(0,0,0,.25)';
          el.textContent = T.total + ': ' + km.toFixed(1) + ' km';
          return el;
        };
        dc.addTo(map);
      }
    }
  }

  // Haversine-Distanz (km) zwischen zwei [lat,lng]-Punkten.
  function haversineKm(a, b) {
    var R = 6371, toR = Math.PI / 180;
    var dLat = (b[0] - a[0]) * toR, dLng = (b[1] - a[1]) * toR;
    var s = Math.sin(dLat/2)*Math.sin(dLat/2)
          + Math.cos(a[0]*toR) * Math.cos(b[0]*toR) * Math.sin(dLng/2)*Math.sin(dLng/2);
    return 2 * R * Math.asin(Math.sqrt(s));
  }

  var b=markers.getBounds();
  if (b.isValid()) map.fitBounds(b.pad(0.15));

  // Inhalts-Meldung (Notice-and-Takedown)
  var TOKEN = <?= json_encode($token) ?>;
  var modal = document.getElementById('reportModal');
  document.getElementById('reportLink').onclick = function(e){ e.preventDefault(); modal.style.display='flex'; };
  document.getElementById('reportCancel').onclick = function(){ modal.style.display='none'; };
  document.getElementById('reportSend').onclick = async function(){
    var m = document.getElementById('reportMsg');
    m.style.color = '#c0392b'; m.textContent = '';
    try {
      var res = await fetch('api/report.php', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({
          token: TOKEN,
          reason: document.getElementById('reportReason').value,
          category: document.getElementById('reportCategory').value,
          email: document.getElementById('reportEmail').value
        })
      });
      var d = await res.json();
      if (d.ok) {
        m.style.color = '#1e7d34';
        m.textContent = T.reportThanks;
        setTimeout(function(){ modal.style.display='none'; m.textContent='';
          document.getElementById('reportReason').value='';
          document.getElementById('reportCategory').value='';
          document.getElementById('reportEmail').value=''; }, 1800);
      } else m.textContent = d.error || T.error;
    } catch(e) { m.textContent = T.connError; }
  };
})();
</script>
</body>
</html>
