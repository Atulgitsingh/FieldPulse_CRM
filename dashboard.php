<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/ui.php'; require_once 'includes/leads.php'; require_login();
if(is_admin()){header('Location: admin.php');exit;}
$uid=current_user_id();
$q=$pdo->prepare("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status='completed') completed FROM leads WHERE seller_id=?");$q->execute([$uid]);$stats=$q->fetch();
$sql="SELECT l.*,u.name seller_name,pu.name previous_seller,pl.person_name previous_person,pl.business_name previous_business,
(SELECT COUNT(*) FROM lead_activities a WHERE a.lead_id=l.id AND a.activity_type IN ('follow_up','call','whatsapp','email','message')) followup_count,
(SELECT COUNT(*) FROM lead_activities a WHERE a.lead_id=l.id AND a.activity_type IN ('message','whatsapp','email')) message_count,
(SELECT MAX(a.created_at) FROM lead_activities a WHERE a.lead_id=l.id AND a.activity_type IN ('follow_up','call','whatsapp','email','message')) last_followup
FROM leads l JOIN users u ON u.id=l.seller_id LEFT JOIN leads pl ON pl.id=l.duplicate_of_id LEFT JOIN users pu ON pu.id=pl.seller_id
WHERE l.seller_id=? ORDER BY (l.followup_date < CURDATE()) DESC,l.followup_date ASC,l.created_at DESC LIMIT 100";
$q=$pdo->prepare($sql);$q->execute([$uid]);$leads=$q->fetchAll();
$t=$pdo->prepare("SELECT COUNT(*) FROM leads WHERE followup_date=CURDATE() AND status='pending' AND seller_id=?");$t->execute([$uid]);$todayCount=(int)$t->fetchColumn();
// Only remind about due clients who have not had any meaningful contact/action today.
// Once the seller messages, emails, calls, or records a follow-up for a client,
// that client is removed from today's popup. This is per seller and per lead.
$reminderQ=$pdo->prepare("SELECT l.id,l.business_name,l.person_name,l.mobile,l.followup_date,l.status
    FROM leads l
    WHERE l.seller_id=? AND l.status='pending' AND l.followup_date<=CURDATE()
      AND NOT EXISTS (
        SELECT 1 FROM lead_activities a
        JOIN leads touched ON touched.id=a.lead_id
        WHERE a.user_id=? AND touched.seller_id=l.seller_id
          AND a.activity_type IN ('follow_up','call','whatsapp','email','message')
          AND DATE(a.created_at)=CURDATE()
          AND (
              touched.id=l.id
              OR (l.mobile<>'' AND touched.mobile=l.mobile)
              OR (LOWER(TRIM(touched.person_name))=LOWER(TRIM(l.person_name))
                  AND LOWER(TRIM(touched.business_name))=LOWER(TRIM(l.business_name)))
          )
      )
    ORDER BY l.followup_date ASC,l.created_at ASC LIMIT 30");
$reminderQ->execute([$uid,$uid]);$dueReminders=$reminderQ->fetchAll();
$week=ui_week_counts($pdo,$uid);$weekTotal=array_sum(array_column($week,'v'));$donePct=(int)$stats['total']>0?(int)round(100*(int)$stats['completed']/(int)$stats['total']):0;
$page_title='Dashboard · FieldPulse CRM'; require 'includes/header.php'; ?>
<input type="hidden" id="offlineCsrf" name="csrf_token" value="<?=h(csrf_token())?>"><section class="welcome-hero" data-spot><div class="wh-copy"><span class="eyebrow">Today's plan</span><h1><span class="wh-hi">Welcome,</span> <span class="wh-name"><?=h(explode(' ',trim($_SESSION['user']['name']))[0])?></span></h1><p><?= $todayCount>0 ? '<b>'.$todayCount.'</b> follow-up'.($todayCount>1?'s are':' is').' due today. Let\'s get started!' : 'No follow-ups are due today. A great day to add a new lead.' ?></p><a class="btn btn-primary" href="add_lead.php">＋ Capture a new lead</a></div><div class="wh-orbs" aria-hidden="true"><i></i><i></i><i></i></div></section>
<div class="row-between section" id="followup-queue"><div><span class="eyebrow dark-eyebrow">Your workspace</span><h2 class="section-title">CRM Follow-up Queue</h2><div class="muted small">Nearest follow-up date first · overdue leads highlighted</div></div><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn-primary" href="add_lead.php">＋ Add New Lead</a></div></div>
<?php if(!empty($_GET['saved'])):?><div class="toast-src" data-toast="Lead saved. Both photos recorded ✓" data-confetti></div><?php endif;?>
<div class="stats"><div class="stat"><span>Total Leads</span><strong><?= (int)$stats['total']?></strong></div><div class="stat"><span>Pending Follow-ups</span><strong><?= (int)$stats['pending']?></strong></div><div class="stat"><span>Completed</span><strong><?= (int)$stats['completed']?></strong></div><div class="stat"><span>Today</span><strong><?=$todayCount?></strong></div></div>
<div class="insights"><section class="panel ring-card"><?=ui_ring($donePct,'Completion rate',(int)$stats['completed'].' of '.(int)$stats['total'].' leads done')?></section><section class="panel trend-card"><div class="row-between"><div><b>Last 7 days</b><div class="muted small">How many leads you captured</div></div><div class="trend-total"><strong data-count="<?=$weekTotal?>">0</strong><small>leads</small></div></div><?=ui_spark($week)?></section></div>
<div class="queue-grid"><?php foreach($leads as $l): ?>
<article class="lead-card" id="lead-<?= (int)$l['id']?>">
<div class="row-between"><h3><?=h($l['business_name'])?></h3><span class="date-pill"><?=date('d M',strtotime($l['followup_date']))?></span></div>
<div class="muted small"><?=h($l['person_name'])?> · <?=h($l['mobile'])?></div>
<p class="small">⌖ <?=h($l['address'])?></p>
<div class="lead-photo-strip"><?php if(!empty($l['person_photo_path'])):?><a class="shot" data-lightbox target="_blank" href="<?=h($l['person_photo_path'])?>"><img src="<?=h($l['person_photo_path'])?>" alt="Person photo" loading="lazy"><span>🤳 Person</span></a><?php endif;?><?php if($l['photo_path']):?><a class="shot" data-lightbox target="_blank" href="<?=h($l['photo_path'])?>"><img src="<?=h($l['photo_path'])?>" alt="<?=($l['place_type']??'store')==='road'?'Road':'Store'?> photo" loading="lazy"><span><?=($l['place_type']??'store')==='road'?'🛣️ Road':'🏪 Store'?></span></a><?php endif;?><?php if($l['area_photo_path']):?><a class="shot" data-lightbox target="_blank" href="<?=h($l['area_photo_path'])?>"><img src="<?=h($l['area_photo_path'])?>" alt="Area photo" loading="lazy"><span>🌆 Area</span></a><?php endif;?></div>
<?php if($l['latitude']):?><a class="map-link small" target="_blank" rel="noopener" href="https://www.google.com/maps?q=<?=$l['latitude']?>,<?=$l['longitude']?>">Open GPS location</a><a class="map-link small" href="business_radar.php?lead_id=<?=(int)$l['id']?>">⌕ Find similar nearby businesses</a><?php endif;?>
<?php if(!empty($l['duplicate_of_id'])): ?><div class="duplicate-tag">↻ Already followed up before · Earlier: <?=h($l['previous_business']??'')?> / <?=h($l['previous_person']??'')?> (<?=h($l['previous_seller']??'')?>)</div><?php endif;?>
<div class="activity-metrics"><span>↻ <?= (int)$l['followup_count']?> follow-ups<?=$l['last_followup']?' · last '.h(date('d M, h:i A',strtotime($l['last_followup']))):''?></span><span>✉ <?= (int)$l['message_count']?> messages sent</span></div>
<div class="row-between small"><span>◉ <?=h(ucfirst(str_replace('_',' ',$l['status'])))?></span><span><?=h($l['seller_name'])?></span></div>
<div class="card-actions"><a class="btn btn-light" href="lead_details.php?id=<?=(int)$l['id']?>">▤ View Full History</a><?php if($l['status']==='pending'):?>
<a class="btn btn-green" href="compose.php?lead_id=<?=(int)$l['id']?>">✉ Send Message</a><a class="btn btn-light" href="track_call.php?lead_id=<?=(int)$l['id']?>">☎ Call</a>
<form method="post" action="update_status.php"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?= (int)$l['id']?>"><input type="hidden" name="status" value="completed"><button class="btn btn-light" type="submit">✓ Done</button></form>
<?php else:?><form method="post" action="update_status.php"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?= (int)$l['id']?>"><input type="hidden" name="status" value="pending"><button class="btn btn-light" type="submit">Reopen</button></form><?php endif;?></div>
</article><?php endforeach;?></div>
<?php if(!$leads):?><div class="panel muted">You have no leads yet. Use “Add New Lead” to save your first one.</div><?php endif; ?>
<?php if($dueReminders): ?>
<aside class="follow-reminder" id="followReminder" role="dialog" aria-label="Follow-up reminders" aria-live="polite">
  <div class="fr-head"><span class="fr-pulse">●</span><div><b>Follow-up Reminder</b><small><?=count($dueReminders)?> pending follow-up<?=count($dueReminders)!==1?'s':''?> need attention</small></div><button type="button" id="closeReminder" aria-label="Close reminder">×</button></div>
  <div class="fr-body"><p class="fr-intro">Don't miss these follow-ups today.</p>
  <?php foreach(array_slice($dueReminders,0,8) as $r): $late=$r['followup_date']<date('Y-m-d'); ?>
    <a class="fr-item" href="lead_details.php?id=<?=(int)$r['id']?>"><span class="fr-date"><?= $late?'OVERDUE':'TODAY' ?><small><?=h(date('d M',strtotime($r['followup_date'])))?></small></span><span class="fr-info"><b><?=h($r['business_name'])?></b><small><?=h($r['person_name'])?> · <?=h($r['mobile'])?></small></span><span class="fr-arrow">›</span></a>
  <?php endforeach; ?>
  <?php if(count($dueReminders)>8): ?><p class="fr-more">+ <?=count($dueReminders)-8?> more follow-ups due</p><?php endif; ?>
  </div><a class="fr-all" href="#followup-queue">View follow-up queue →</a>
</aside>
<script>
(function(){
 const box=document.getElementById('followReminder'),close=document.getElementById('closeReminder');
 if(!box)return;
 const userId='<?= (int)$uid ?>', key='fp_reminder_'+userId;
 const read=()=>{try{return JSON.parse(localStorage.getItem(key)||'{}')}catch(e){return {}}};
 const TWO_HOURS=2*60*60*1000;
 // Closing the popup or opening a client snoozes the remaining queue for 2 hours.
 function snoozeTwoHours(){const state=read();state.lastShown=Date.now();localStorage.setItem(key,JSON.stringify(state));box.classList.add('is-hidden');}
 function show(){box.classList.remove('is-hidden');box.classList.remove('fr-enter');void box.offsetWidth;box.classList.add('fr-enter');const state=read();state.lastShown=Date.now();localStorage.setItem(key,JSON.stringify(state));}
 function check(){const state=read();if(!state.lastShown||Date.now()-Number(state.lastShown)>=TWO_HOURS)show();}
 close.addEventListener('click',snoozeTwoHours);
 box.querySelectorAll('a').forEach(a=>a.addEventListener('click',snoozeTwoHours));
 check();window.setInterval(check,60000);
})();
</script>
<?php endif; ?>
<script src="assets/offline.js?v=2"></script><?php require 'includes/footer.php'; ?>
