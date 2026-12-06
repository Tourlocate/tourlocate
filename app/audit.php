<?php
// Schreibgeschützte Audit-Log-Ansicht für die/den Datenschutzbeauftragte/n
// (Rolle is_dpo) UND Admins. Zeigt NUR das Protokoll der Admin-Aktionen —
// keine Inhalte, keine Verwaltungsfunktionen. Gewaltenteilung: die Aufsicht
// kann sehen, was Admins tun, ohne selbst Admin-Rechte zu haben.
declare(strict_types=1);
require_once __DIR__ . '/api/bootstrap.php';

$uid = current_user_id();
if ($uid === null) {
    header('Location: index.php');
    exit;
}
// Zugang: Admin ODER Datenschutzbeauftragte/r
if (!is_admin_user($uid) && !is_dpo_user($uid)) {
    header('Location: dashboard.php');
    exit;
}
$csrf = csrf_token();
$locale = tl_lang() === 'en' ? 'en-GB' : 'de-DE';

$rows = db()->query(
    'SELECT a.id, a.action, a.target_user_id, a.target_pres_id, a.detail, a.created_at,
            u.email AS admin_email
       FROM audit_log a JOIN users u ON u.id = a.admin_id
      ORDER BY a.id DESC LIMIT 500'
)->fetchAll();

// Unversehrtheit der Hash-Kette prüfen (Manipulationsnachweis).
$chain = tl_audit_verify();
?>
<!DOCTYPE html>
<html lang="<?= tl_lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tourlocate — <?= L('Audit-Log', 'Audit log') ?></title>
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
  a.plain{color:#2b6cb0}
  .wrap{max-width:960px;margin:24px auto;padding:0 16px 40px}
  h1{font-size:20px;margin:0 0 4px}
  .note{font-size:12px;color:#8a5a00;background:#fff7e6;border:1px solid #f0d9a8;
        border-radius:8px;padding:8px 12px;margin:10px 0 18px}
  .chain{font-size:12px;border-radius:8px;padding:8px 12px;margin:0 0 18px}
  .chain-ok{color:#1a7a3a;background:#eafbf0;border:1px solid #b7e4c7}
  .chain-bad{color:#9b1c1c;background:#fdecec;border:1px solid #f5c2c2;font-weight:600}
  table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e8f0;
        border-radius:10px;overflow:hidden;font-size:13px}
  th,td{padding:8px 10px;text-align:left;border-bottom:1px solid #eef2f6;vertical-align:top}
  th{background:#f8fafc;font-weight:600}
  tr:last-child td{border-bottom:0}
</style>
</head>
<body>
<div class="bar">
  <div class="brand">
    <img src="../img/logo.png" alt="" onerror="this.style.display='none'">
    <strong>Tourlocate — <?= L('Audit-Log', 'Audit log') ?></strong>
  </div>
  <div class="bar-right">
    <span class="lang"><?= tl_lang_switcher_setlang() ?></span>
    <a class="plain" href="dashboard.php"><?= L('Zum Dashboard', 'To the dashboard') ?></a>
  </div>
</div>

<div class="wrap">
  <h1><?= L('Audit-Log — Admin-Aktionen', 'Audit log — admin actions') ?></h1>
  <div class="note"><?= L(
    'Schreibgeschützte Aufsichtsansicht (Datenschutzbeauftragte/r). Jede Verwaltungsaktion und jeder Einblick in fremde Inhalte wird hier protokolliert. Angezeigt werden die letzten 500 Einträge.',
    'Read-only oversight view (data protection officer). Every administrative action and every look into other users\' content is logged here. The last 500 entries are shown.') ?></div>

<?php if ($chain['ok']): ?>
  <div class="chain chain-ok">✓ <?= sprintf(L('Protokollkette intakt — %d Einträge kryptografisch verkettet und geprüft.', 'Log chain intact — %d entries cryptographically chained and verified.'), (int) $chain['checked']) ?></div>
<?php elseif (($chain['reason'] ?? '') === 'archive'): ?>
  <div class="chain chain-bad">⚠ <?= sprintf(L('Manipulation erkannt: Eintrag #%d ist im externen Archiv belegt, fehlt aber in der Datenbank. Es wurden vermutlich Protokollzeilen gelöscht.', 'Tampering detected: entry #%d is recorded in the external archive but missing from the database. Log rows were likely deleted.'), (int) $chain['brokenId']) ?></div>
<?php elseif (($chain['reason'] ?? '') === 'anchor'): ?>
  <div class="chain chain-bad">⚠ <?= sprintf(L('Manipulation erkannt: Die Kette widerspricht einem extern verankerten Prüfwert (Stand: %1$d Einträge, verankert am %2$s). Ein früherer Protokollstand wurde nachträglich umgeschrieben.', 'Tampering detected: the chain contradicts an externally anchored checksum (state: %1$d entries, anchored on %2$s). An earlier log state was rewritten afterwards.'), (int) $chain['brokenId'], htmlspecialchars((string) ($chain['anchorAt'] ?? ''), ENT_QUOTES)) ?></div>
<?php else: ?>
  <div class="chain chain-bad">⚠ <?= sprintf(L('Manipulation erkannt: Die Protokollkette bricht bei Eintrag #%d — ein Eintrag wurde nachträglich verändert oder entfernt.', 'Tampering detected: the log chain breaks at entry #%d — an entry was modified or removed afterwards.'), (int) $chain['brokenId']) ?></div>
<?php endif; ?>

  <table>
    <thead><tr>
      <th><?= L('Zeit', 'Time') ?></th>
      <th><?= L('Admin', 'Admin') ?></th>
      <th><?= L('Aktion', 'Action') ?></th>
      <th><?= L('Nutzer', 'User') ?></th>
      <th><?= L('Präs.', 'Pres.') ?></th>
      <th><?= L('Detail', 'Detail') ?></th>
    </tr></thead>
    <tbody>
<?php if (!$rows): ?>
      <tr><td colspan="6"><?= L('Noch keine Einträge.', 'No entries yet.') ?></td></tr>
<?php else: foreach ($rows as $r):
        $t = '';
        $d = date_create($r['created_at'] ?? '');
        if ($d) { $t = $d->format('Y-m-d H:i'); }
?>
      <tr>
        <td><?= htmlspecialchars($t, ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars((string) $r['admin_email'], ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars((string) $r['action'], ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars((string) ($r['target_user_id'] ?? ''), ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars((string) ($r['target_pres_id'] ?? ''), ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars((string) ($r['detail'] ?? ''), ENT_QUOTES) ?></td>
      </tr>
<?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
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
</script>
</body>
</html>
