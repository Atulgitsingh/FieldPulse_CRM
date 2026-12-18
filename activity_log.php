<?php
declare(strict_types=1);
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/activity.php'; require_login();

// A user always sees their own log. An admin can open any employee's log.
$target = current_user_id();
if (is_admin()) { $target = (int)($_GET['user'] ?? 0); }
$employees = [];
if (is_admin()) { $employees = $pdo->query("SELECT id,name,username,role FROM users ORDER BY role ASC,name ASC")->fetchAll(); }
$owner = null;
if ($target > 0) { $q = $pdo->prepare("SELECT id,name,username,role FROM users WHERE id=?"); $q->execute([$target]); $owner = $q->fetch() ?: null; }

$items = []; $counts = ['whatsapp' => 0, 'email' => 0, 'call' => 0, 'other' => 0, 'login' => 0];
if ($owner) {
    $uid = (int)$owner['id'];
    $a = $pdo->prepare("SELECT a.id,a.activity_type type,a.message_text,a.created_at,l.id lead_id,l.business_name,l.person_name,l.mobile FROM lead_activities a JOIN leads l ON l.id=a.lead_id WHERE a.user_id=? ORDER BY a.created_at DESC LIMIT 600");
    $a->execute([$uid]);
    foreach ($a->fetchAll() as $r) { $r['kind'] = 'activity'; $items[] = $r; }
    $e = $pdo->prepare("SELECT id,event_type type,ip_address,created_at FROM user_events WHERE user_id=? ORDER BY created_at DESC LIMIT 300");
    $e->execute([$uid]);
    foreach ($e->fetchAll() as $r) { $r['kind'] = 'event'; $items[] = $r; }
    $l = $pdo->prepare("SELECT id lead_id,business_name,person_name,mobile,created_at FROM leads WHERE seller_id=? ORDER BY created_at DESC LIMIT 300");
    $l->execute([$uid]);
    foreach ($l->fetchAll() as $r) { $r['kind'] = 'lead'; $r['type'] = 'lead_created'; $items[] = $r; }
    usort($items, fn($x, $y) => strcmp($y['created_at'], $x['created_at']) ?: ($y['id'] ?? $y['lead_id']) <=> ($x['id'] ?? $x['lead_id']));
    $items = array_slice($items, 0, 600);
    foreach ($items as $it) {
        $t = $it['type'];
        if ($t === 'whatsapp') $counts['whatsapp']++; elseif ($t === 'email') $counts['email']++; elseif ($t === 'call') $counts['call']++;
        elseif ($t === 'login') $counts['login']++; else $counts['other']++;
    }
}
$groups = [];
foreach ($items as $it) { $groups[date('Y-m-d', strtotime($it['created_at']))][] = $it; }
function day_label(string $d): string {
    $today = date('Y-m-d'); $yest = date('Y-m-d', strtotime('-1 day'));
    return ($d === $today ? 'Today' : ($d === $yest ? 'Yesterday' : date('l', strtotime($d)))) . ' · ' . date('d M Y', strtotime($d));
}
// KPI counts cover the full database history, not only the latest 600 timeline rows.
if ($owner) {
    $fullCounts = $pdo->prepare("SELECT SUM(activity_type='whatsapp') whatsapp, SUM(activity_type='email') email, SUM(activity_type='call') calls FROM lead_activities WHERE user_id=?");
    $fullCounts->execute([(int)$owner['id']]);
    $fc = $fullCounts->fetch() ?: [];
    $counts['whatsapp'] = (int)($fc['whatsapp'] ?? 0);
    $counts['email'] = (int)($fc['email'] ?? 0);
    $counts['call'] = (int)($fc['calls'] ?? 0);
}
$messagesSent = $counts['whatsapp'] + $counts['email'];
$page_title = 'Activity Log · FieldPulse CRM'; require 'includes/header.php'; ?>

<?php if (is_admin() && !$owner): ?>
<div class="row-between section"><div><span class="eyebrow dark-eyebrow">ACTIVITY LOGS</span><h2 class="section-title">Choose an employee</h2><p class="muted small">Every user has their own activity log: messages sent, calls, status changes, new leads, logins and logouts, in date and time order.</p></div><div class="log-actions"><a class="btn btn-primary" href="export_log.php?user=all">⬇ Excel: all users</a><a class="btn btn-light" href="admin.php">← Admin</a></div></div>
<div class="emp-grid"><?php foreach ($employees as $u): ?><a class="emp-card" href="activity_log.php?user=<?= (int)$u['id'] ?>"><span class="team-avatar"><?= h(strtoupper(substr((string)$u['name'], 0, 1))) ?></span><div><b><?= h($u['name']) ?></b><small>@<?= h($u['username']) ?> · <?= h(ucfirst($u['role'])) ?></small></div><span class="emp-arrow">→</span></a><?php endforeach; ?></div>
<?php elseif (!$owner): ?>
<div class="alert error">Account not found.</div>
<?php else: ?>
<div class="row-between section"><div><span class="eyebrow dark-eyebrow"><?= is_admin() ? 'EMPLOYEE ACTIVITY LOG' : 'MY ACTIVITY LOG' ?></span><h2 class="section-title"><?= h($owner['name']) ?></h2><p class="muted small">Newest first. Every message, call, status change, new lead, login and logout with its date and time.</p></div>
<div class="log-actions"><?php if (is_admin()): ?><a class="btn btn-light" href="activity_log.php">← All employees</a><?php endif; ?><a class="btn btn-primary" href="export_log.php<?= is_admin() ? '?user=' . (int)$owner['id'] : '' ?>">⬇ Download Excel log</a></div></div>

<div class="log-stats">
  <div class="stat"><span>Messages sent</span><strong><?= $messagesSent ?></strong></div>
  <div class="stat"><span>WhatsApp</span><strong><?= $counts['whatsapp'] ?></strong></div>
  <div class="stat"><span>Emails</span><strong><?= $counts['email'] ?></strong></div>
  <div class="stat"><span>Calls</span><strong><?= $counts['call'] ?></strong></div>
  <div class="stat"><span>Logins</span><strong><?= $counts['login'] ?></strong></div>
</div>

<div class="log-filters" id="logFilters"><button type="button" class="chip is-on" data-f="">Everything</button><button type="button" class="chip" data-f="msg">Messages</button><button type="button" class="chip" data-f="call">Calls</button><button type="button" class="chip" data-f="lead">New leads</button><button type="button" class="chip" data-f="status">Status changes</button><button type="button" class="chip" data-f="session">Logins &amp; logouts</button></div>

<?php if (!$items): ?><div class="empty-state"><strong>No activity yet</strong><p>Messages, calls and logins will appear here as they happen.</p></div><?php else: ?>
<div class="timeline" id="timeline">
<?php $n = 0; foreach ($groups as $day => $rows): ?>
  <div class="tl-day"><span><?= h(day_label($day)) ?></span><em><?= count($rows) ?> event<?= count($rows) === 1 ? '' : 's' ?></em></div>
  <?php foreach ($rows as $it): [$label, $icon, $cls] = activity_label($it['type']);
    $group = in_array($it['type'], ['whatsapp', 'email', 'message'], true) ? 'msg' : ($it['type'] === 'call' ? 'call' : ($it['type'] === 'lead_created' ? 'lead' : (in_array($it['type'], ['login', 'logout'], true) ? 'session' : ($it['type'] === 'status_change' ? 'status' : 'other'))));
    $body = (string)($it['message_text'] ?? '');
    if (in_array($it['type'], ['whatsapp', 'email'], true) && strpos($body, "\n") !== false) $body = explode("\n", $body, 2)[1];
    $n++; ?>
  <article class="tl-item tl-<?= h($cls) ?>" data-g="<?= h($group) ?>" style="--i:<?= min($n, 14) ?>">
    <span class="tl-dot"><?= $icon ?></span>
    <div class="tl-card">
      <div class="tl-top"><b><?= h($label) ?></b><time datetime="<?= h($it['created_at']) ?>"><?= h(date('h:i:s A', strtotime($it['created_at']))) ?> · <?= h(date('d M Y', strtotime($it['created_at']))) ?></time></div>
      <?php if ($it['kind'] === 'event'): ?>
        <div class="tl-who muted small">Session <?= $it['type'] === 'login' ? 'started' : 'ended' ?><?= !empty($it['ip_address']) ? ' · ' . h($it['ip_address']) : '' ?></div>
      <?php else: ?>
        <div class="tl-who"><span class="tl-to"><?= in_array($it['type'], ['whatsapp', 'email', 'message'], true) ? 'To' : 'Contact' ?></span> <b><?= h($it['person_name']) ?></b> · <?= h($it['business_name']) ?> · <a href="tel:<?= h($it['mobile']) ?>"><?= h($it['mobile']) ?></a></div>
        <?php if (trim($body) !== ''): ?><div class="tl-msg <?= $it['type'] === 'whatsapp' ? 'is-wa' : ($it['type'] === 'email' ? 'is-mail' : '') ?>"><?= nl2br(h($body)) ?></div><?php endif; ?>
      <?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
<?php endforeach; ?>
</div>
<p class="hint">Showing the latest 600 events. Email entries mean the mail server accepted the message. WhatsApp entries record that WhatsApp was opened for sending; the CRM cannot confirm WhatsApp delivery. The Excel log has the full history, not just the latest 600.</p>
<script>
document.getElementById('logFilters').addEventListener('click', e => {
  const b = e.target.closest('.chip'); if (!b) return;
  document.querySelectorAll('#logFilters .chip').forEach(c => c.classList.toggle('is-on', c === b));
  const f = b.dataset.f; let shown = 0;
  document.querySelectorAll('.tl-item').forEach(i => { const ok = !f || i.dataset.g === f; i.hidden = !ok; if (ok) shown++; });
  document.querySelectorAll('.tl-day').forEach(d => { let n = d.nextElementSibling, any = false; while (n && n.classList.contains('tl-item')) { if (!n.hidden) any = true; n = n.nextElementSibling; } d.hidden = !any; });
});
</script>
<?php endif; endif; ?>
<?php require 'includes/footer.php'; ?>
