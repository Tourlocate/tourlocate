<?php
// Server-Proxy für keyed Routing-Engines (aktuell GraphHopper): hält den
// API-Key SERVERSEITIG, damit er nicht im Editor-Quelltext steht. Der Browser
// spricht nur mit dieser Datei (gleiche Herkunft); Ziel-URL + Key kommen aus
// den Admin-Einstellungen (app_settings). Nur für angemeldete Nutzer (Editor).
//
// Härtung wie webdav-proxy.php (die Ziel-URL setzt zwar der Admin, nicht der
// Nutzer — trotzdem defensiv): nur https, Ziel-IP darf nicht privat/intern
// sein (SSRF), IP-Pinning gegen DNS-Rebinding, keine Umleitungen, Zeit-/
// Größenlimit. Verarbeitet N Wegpunkte (points=lat,lng;…): map-core bündelt
// mehrere Abschnitte zu einer Anfrage (Blockgröße ≤ routing.maxWaypoints; bei
// GraphHopper-Free bleibt das innerhalb des 5-Punkte-Limits).
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
tl_session_start();

if (current_user_id() === null) {
    http_response_code(403);
    exit;
}

define('ROUTE_MAX_BYTES', 4 * 1024 * 1024); // 4 MB reichen für eine Route
define('ROUTE_TIMEOUT', 20);

function route_fail(int $status, string $message): void
{
    http_response_code($status);
    header('X-Proxy-Error: 1');
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

$engine = (string) tl_setting('routing_engine', '');
$base   = (string) tl_setting('routing_url', '');
$key    = (string) tl_setting('routing_key', '');
if ($engine !== 'graphhopper' || $base === '') {
    route_fail(400, 'Routing-Proxy ist nicht für GraphHopper konfiguriert.');
}

// --- Eingaben (vom Adapter): points=lat,lng;lat,lng;… + profile ---
$profile = (string) ($_GET['profile'] ?? 'car');
$GH_PROFILE = ['car' => 'car', 'bike' => 'bike', 'foot' => 'foot'];
$ghProfile = $GH_PROFILE[$profile] ?? 'car';

$pointsRaw = (string) ($_GET['points'] ?? '');
$ghPoints = [];
foreach (array_filter(explode(';', $pointsRaw), static fn ($p) => $p !== '') as $p) {
    [$la, $lo] = array_pad(explode(',', $p, 2), 2, '');
    if (!is_numeric($la) || !is_numeric($lo)) {
        route_fail(400, 'Ungültige Punkte.');
    }
    $ghPoints[] = 'point=' . rawurlencode($la . ',' . $lo);
}
if (count($ghPoints) < 2) {
    route_fail(400, 'Mindestens zwei Punkte nötig.');
}

// --- Serverseitiger Routing-Cache (P2) ---
// Schlüssel aus Instanz + Profil + Punkten (OHNE Key — dieselbe Route ist
// unabhängig vom Key). Mit dem Abschnitts-Routing sind das 2-Punkt-Anfragen,
// die sich über Nutzer/Sitzungen hinweg stark wiederholen → hoher Cache-Nutzen
// und weniger GraphHopper-API-Aufrufe (Rate-/Kontingent-Schonung). Best-effort:
// Fehler im Cache dürfen das Routing nie blockieren.
define('ROUTE_CACHE_TTL', 30 * 24 * 3600); // 30 Tage
$cacheKey = hash('sha256', rtrim($base, '/') . "\n" . $ghProfile . "\n" . $pointsRaw);
$cacheNow = time();
$db = null;
try {
    $db = db();
    $db->exec('CREATE TABLE IF NOT EXISTS route_cache ('
        . 'cache_key TEXT PRIMARY KEY, body TEXT NOT NULL, '
        . 'content_type TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $st = $db->prepare('SELECT body, content_type, created_at FROM route_cache WHERE cache_key = ?');
    $st->execute([$cacheKey]);
    $hit = $st->fetch(PDO::FETCH_ASSOC);
    if ($hit && ($cacheNow - (int) $hit['created_at']) < ROUTE_CACHE_TTL) {
        header('Content-Type: ' . $hit['content_type']);
        header('X-Route-Cache: hit');
        echo $hit['body'];
        exit;
    }
} catch (\Throwable $e) {
    $db = null; // Cache nicht verfügbar → ohne Cache weiter
}

$targetUrl = rtrim($base, '/') . '/route?' . implode('&', $ghPoints)
    . '&profile=' . rawurlencode($ghProfile)
    . '&points_encoded=false&instructions=false'
    . ($key !== '' ? '&key=' . rawurlencode($key) : '');

// --- Ziel-URL härten (SSRF; vgl. webdav-proxy.php) ---
$parts = parse_url($targetUrl);
if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
    route_fail(400, 'Die Routing-URL muss mit https:// beginnen.');
}
$host = $parts['host'];
$port = (int) ($parts['port'] ?? 443);

$ip_allowed = static function (string $ip): bool {
    if ($ip === '169.254.169.254') {
        return false;
    }
    return filter_var($ip, FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
};

if (filter_var($host, FILTER_VALIDATE_IP)) {
    $ips = [$host];
} else {
    $ips = [];
    $v4 = @gethostbynamel($host);
    if (is_array($v4)) {
        $ips = $v4;
    }
    if (function_exists('dns_get_record')) {
        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $rec) {
                if (!empty($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }
    }
    $ips = array_values(array_unique($ips));
}
if (!$ips) {
    route_fail(400, 'Ziel-Host konnte nicht aufgelöst werden.');
}
foreach ($ips as $checkIp) {
    if (!$ip_allowed($checkIp)) {
        route_fail(400, 'Ziel-Adresse ist nicht erlaubt (privates/internes Netz).');
    }
}
$pinnedResolve = $host . ':' . $port . ':' . $ips[0];

// --- Anfrage an GraphHopper ---
$ch = curl_init($targetUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_TIMEOUT        => ROUTE_TIMEOUT,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_RESOLVE        => [$pinnedResolve],
]);

$raw = curl_exec($ch);
if ($raw === false) {
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    curl_close($ch);
    route_fail(502, 'curl-Fehler ' . $errno . ': ' . ($err !== '' ? $err : 'Verbindung fehlgeschlagen'));
}
$headerSize  = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$status      = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/json';
curl_close($ch);

$responseBody = substr($raw, $headerSize);
if (strlen($responseBody) > ROUTE_MAX_BYTES) {
    route_fail(502, 'Antwort zu groß.');
}

// Erfolgreiche Antwort in den Cache legen (best-effort) + gelegentlich alte
// Einträge wegräumen. Nur Status 200 wird gecacht (keine Fehler/Rate-Limits).
if ($db !== null && $status === 200) {
    try {
        $db->prepare('INSERT OR REPLACE INTO route_cache (cache_key, body, content_type, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$cacheKey, $responseBody, $contentType, $cacheNow]);
        if (random_int(1, 50) === 1) {
            $db->prepare('DELETE FROM route_cache WHERE created_at < ?')
                ->execute([$cacheNow - ROUTE_CACHE_TTL]);
        }
    } catch (\Throwable $e) {
        /* Cache ist best-effort — Fehler ignorieren */
    }
}

// Antwort der Engine 1:1 durchreichen (ohne X-Proxy-Error → der Client
// erkennt daran, dass der Fehler von GraphHopper kommt, nicht vom Proxy).
http_response_code($status);
header('Content-Type: ' . $contentType);
header('X-Route-Cache: miss');
echo $responseBody;
