<?php
// Cron: externer Anker für die Audit-Log-Hash-Kette.
//
// Einrichtung (System-Cron, z. B. täglich um 3 Uhr):
//   0 3 * * * php /pfad/zu/tourlocate/app/cron/audit-anchor.php
//
// Zweck: Die Hash-Kette macht Manipulation nur ERKENNBAR. Wer DB + Server
// kontrolliert, kann die Kette (und das lokale Archiv) komplett neu rechnen.
// Dagegen hilft ein Anker AUSSER HAUS: wir verschicken regelmäßig nur den
// aktuellen Tail-Hash + die Eintragszahl per Mail an eine fremde Adresse.
// Dieser winzige Prüfwert „versiegelt" den gesamten bisherigen Stand — wird
// später ein alter Eintrag umgeschrieben, passt die Kette nicht mehr zu den
// archivierten Anker-Mails, und tl_audit_verify() meldet reason='anchor'.
//
// Zieladresse: app_settings 'audit_anchor_email', sonst config.php
// ('audit_anchor_email') bzw. ENV TOURLOCATE_AUDIT_ANCHOR_EMAIL. Ist keine
// gesetzt (oder kein SMTP konfiguriert), wird nur die lokale Anker-Datei
// fortgeschrieben — der echte Schutz fehlt dann aber.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile/Cron ausführbar.\n");
}

require_once __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/../api/mail.php';

function logline(string $msg): void
{
    echo '[' . now_iso() . '] ' . $msg . "\n";
}

$anchor = tl_audit_write_anchor();
$n      = (int) $anchor['count'];
$tail   = (string) $anchor['tail_hash'];
$ok     = (bool) $anchor['verify_ok'];

logline("Audit-Anker: N={$n}, tail={$tail}, verify=" . ($ok ? 'ok' : 'FEHLER') . '.');

if ($n < 1) {
    logline('Noch keine verketteten Einträge — kein Mailversand nötig.');
    exit(0);
}

$to = tl_audit_anchor_email();
if ($to === '') {
    logline('Keine audit_anchor_email gesetzt → nur lokale Anker-Datei geschrieben, keine Mail.');
    exit(0);
}
if (!tl_mail_configured()) {
    logline('SMTP nicht konfiguriert → Anker konnte NICHT per Mail verschickt werden.');
    exit(1);
}

$date    = now_iso();
$flag    = $ok ? 'OK' : 'MANIPULATION ERKANNT';
$subject = "[Tourlocate] Audit-Anker {$date} — N={$n} {$flag}";
$body =
    "Externer Anker der Tourlocate-Audit-Hash-Kette.\n" .
    "Bitte diese Mail unverändert aufbewahren — sie ist der außer Haus liegende\n" .
    "Nachweis des Protokollstands zu diesem Zeitpunkt.\n\n" .
    "Zeitpunkt:   {$date}\n" .
    "Einträge N:  {$n}\n" .
    "Tail-Hash:   {$tail}\n" .
    "Selbsttest:  " . ($ok ? 'Kette intakt' : 'MANIPULATION ERKANNT (' . (string) ($anchor['verify']['reason'] ?? '?') . ')') . "\n\n" .
    "JSON (maschinenlesbar):\n" .
    json_encode([
        'created_at' => $date, 'count' => $n, 'tail_hash' => $tail, 'verify_ok' => $ok,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

if (tl_send_mail($to, $subject, $body)) {
    logline("Anker per Mail an {$to} verschickt.");
    exit(0);
}
logline('Mailversand fehlgeschlagen: ' . tl_mail_last_error());
exit(1);
