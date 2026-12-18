<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/leads.php'; require_once 'includes/templates.php'; require_login();
$lead = load_accessible_lead($pdo, (int)($_GET['lead_id'] ?? 0));
if (!$lead) { http_response_code(404); exit('Lead not found'); }
$vars = ['person' => $lead['person_name'], 'business' => $lead['business_name'], 'sender' => $_SESSION['user']['name']];
$templates = message_templates();
$cats = []; foreach ($templates as $t) $cats[$t['cat']] = true;
$prepared = array_map(fn($t) => ['id' => $t['id'], 'cat' => $t['cat'], 'title' => $t['title'], 'subject' => fill_template($t['subject'], $vars), 'body' => fill_template($t['body'], $vars)], $templates);
$hist = $pdo->prepare("SELECT a.activity_type,a.message_text,a.created_at,u.name actor FROM lead_activities a JOIN users u ON u.id=a.user_id WHERE a.lead_id=? AND a.activity_type IN ('whatsapp','email','message') ORDER BY a.created_at DESC LIMIT 5");
$hist->execute([$lead['id']]); $history = $hist->fetchAll();
$back = is_admin() ? 'admin.php#records' : 'dashboard.php';
$page_title = 'Send Message · FieldPulse CRM'; require 'includes/header.php'; ?>
<div class="row-between section"><div><span class="eyebrow dark-eyebrow">MESSAGE CENTER</span><h2 class="section-title">Message <?= h($lead['person_name']) ?></h2><p class="muted small"><?= h($lead['business_name']) ?> · <?= h($lead['mobile']) ?><?= $lead['email'] ? ' · ' . h($lead['email']) : '' ?></p></div><a class="btn btn-light" href="<?= h($back) ?>">← Back</a></div>

<div class="compose-grid">
  <aside class="panel packets">
    <div class="row-between"><b>Message packets</b><span class="muted small" id="pktCount"></span></div>
    <input class="pkt-search" id="pktSearch" type="search" placeholder="Search messages…" autocomplete="off">
    <div class="pkt-cats" id="pktCats"><button type="button" class="chip is-on" data-cat="">All</button><?php foreach (array_keys($cats) as $c): ?><button type="button" class="chip" data-cat="<?= h($c) ?>"><?= h($c) ?></button><?php endforeach; ?></div>
    <div class="pkt-list" id="pktList"></div>
  </aside>

  <section class="panel composer">
    <form method="post" action="send_message.php" id="sendForm">
      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="lead_id" value="<?= (int)$lead['id'] ?>"><input type="hidden" name="channel" id="channel" value="whatsapp">
      <div class="chan-tabs" role="tablist"><button type="button" class="chan is-on" data-chan="whatsapp" role="tab">💬 WhatsApp</button><button type="button" class="chan" data-chan="email" role="tab">✉️ Email</button></div>

      <div class="mail-fields" id="mailFields" hidden>
        <div class="field"><label for="to_email">To</label><input id="to_email" name="to_email" type="email" maxlength="190" placeholder="customer@example.com" value="<?= h($lead['email'] ?? '') ?>"></div>
        <div class="field"><label for="subject">Subject</label><input id="subject" name="subject" maxlength="200" placeholder="Subject"></div>
      </div>
      <div class="field"><label for="message">Message <span class="muted" id="charCount"></span></label><textarea id="message" name="message" rows="8" maxlength="4000" required placeholder="Pick a message packet on the left, or write your own…"></textarea></div>

      <div class="preview-wrap">
        <div class="wa-phone" id="waPreview">
          <div class="wa-head"><span class="wa-av"><?= h(strtoupper(mb_substr($lead['person_name'], 0, 1))) ?></span><div><b><?= h($lead['person_name']) ?></b><small>+<?= h(wa_number($lead['mobile'])) ?></small></div></div>
          <div class="wa-body"><div class="wa-bubble" id="waBubble"><span class="wa-empty">Your message appears here</span><span class="wa-meta"><span id="waTime"></span> <i class="ticks">✓✓</i></span></div></div>
        </div>
        <div class="mail-card" id="mailPreview" hidden>
          <div class="mail-bar"><i></i><i></i><i></i></div>
          <div class="mail-row"><small>From</small><span><?= h($_SESSION['user']['name']) ?></span></div>
          <div class="mail-row"><small>To</small><span id="mpTo">—</span></div>
          <div class="mail-row"><small>Subject</small><b id="mpSubject">—</b></div>
          <div class="mail-body" id="mpBody"><span class="wa-empty">Your email appears here</span></div>
        </div>
      </div>

      <div class="send-row"><button class="btn btn-green btn-block" type="submit" id="sendBtn">Send on WhatsApp</button></div>
      <p class="hint" id="sendHint">WhatsApp opens with this message ready. Press Send inside WhatsApp. The action is saved to your activity log.</p>
    </form>
    <?php if ($history): ?><div class="sent-history"><b>Earlier messages to this contact</b>
      <?php foreach ($history as $h): ?><div class="sh-item"><span class="sh-type"><?= $h['activity_type'] === 'email' ? '✉️ Email' : '💬 WhatsApp' ?></span><time><?= h(date('d M Y, h:i A', strtotime($h['created_at']))) ?></time><small>by <?= h($h['actor']) ?></small></div><?php endforeach; ?></div><?php endif; ?>
  </section>
</div>
<div class="send-done" id="sendDone" hidden><div class="sd-card"><div class="sd-check" id="sdCheck">✓</div><h3 id="sdTitle">Saved to your activity log</h3><p class="muted" id="sdText">Finish sending in the app that opened.</p><div class="row-between" style="gap:.6rem;justify-content:center"><button type="button" class="btn btn-light" id="sdClose">Close</button><a class="btn btn-primary" href="<?= h($back) ?>">Back to dashboard</a></div></div></div>
<script>window.FP_PACKETS = <?= json_encode($prepared, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="assets/compose.js?v=8"></script>
<?php require 'includes/footer.php'; ?>
