<?php
// CLI: legt EINMALIG das erste Admin-Konto aus Umgebungsvariablen an — nur,
// solange noch KEIN Admin existiert. Gedacht für automatisierte Deploys
// (Docker/Portainer, aufgerufen im Entrypoint). Variablen:
//   TOURLOCATE_ADMIN_USERNAME, TOURLOCATE_ADMIN_EMAIL, TOURLOCATE_ADMIN_PASSWORD
// Sind sie nicht (vollständig) gesetzt oder existiert bereits ein Admin,
// passiert nichts — idempotent, bei jedem Containerstart gefahrlos aufrufbar.
//
// Hinweis: Das Passwort steht als ENV sichtbar in der Stack-Konfiguration. Nach
// der Ersteinrichtung am besten entfernen und/oder das Passwort im Konto ändern.
// Wer das vermeiden will, nutzt stattdessen die GUI-Erst-Einrichtung (keine ENV).

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile/Cron ausführbar.\n");
}

require_once __DIR__ . '/../api/bootstrap.php';

function seedlog(string $m): void
{
    echo '[' . now_iso() . '] seed-admin: ' . $m . "\n";
}

$user  = trim((string) (getenv('TOURLOCATE_ADMIN_USERNAME') ?: ''));
$email = trim(strtolower((string) (getenv('TOURLOCATE_ADMIN_EMAIL') ?: '')));
$pass  = (string) (getenv('TOURLOCATE_ADMIN_PASSWORD') ?: '');

if ($user === '' && $email === '' && $pass === '') {
    seedlog('keine ADMIN-Variablen gesetzt — nichts zu tun.');
    exit(0);
}
if ($user === '' || $email === '' || $pass === '') {
    seedlog('unvollständig (brauche USERNAME, EMAIL und PASSWORD) — übersprungen.');
    exit(0);
}
if (tl_admin_exists()) {
    seedlog('Admin existiert bereits — nichts zu tun.');
    exit(0);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    seedlog('ungültige E-Mail-Adresse — abgebrochen.');
    exit(1);
}
if ($p = tl_username_problem($user)) {
    seedlog('Benutzername abgelehnt: ' . $p);
    exit(1);
}
if ($p = tl_password_problem($pass, $email)) {
    seedlog('Passwort abgelehnt: ' . $p);
    exit(1);
}

try {
    db()->prepare(
        'INSERT INTO users (email, username, password_hash, lang, is_admin, created_at) VALUES (?, ?, ?, ?, 1, ?)'
    )->execute([$email, $user, password_hash($pass, PASSWORD_DEFAULT), 'de', now_iso()]);
    $uid = (int) db()->lastInsertId();
    tl_audit($uid, 'seed_admin', $uid, null, $email);
    seedlog("Admin „{$user}\" <{$email}> angelegt.");
    exit(0);
} catch (Throwable $e) {
    // Z. B. UNIQUE-Verletzung (E-Mail/Name bereits vergeben, aber kein Admin) —
    // dann bitte GUI-Erst-Einrichtung oder make-admin.php nutzen.
    seedlog('Fehler: ' . $e->getMessage());
    exit(1);
}
