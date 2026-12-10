<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_login();
$uid=current_user_id(); $admin=is_admin(); if($admin){ header('Location: admin.php'); exit; }
$where=$admin?'':'WHERE seller_id=?'; $args=$admin?[]:[$uid];
$q=$pdo->prepare("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status='completed') completed FROM leads $where");$q->execute($args);$stats=$q->fetch();
$sql="SELECT l.*,u.name seller_name,pu.name previous_seller,pl.person_name previous_person,pl.business_name previous_business FROM leads l JOIN users u ON u.id=l.seller_id LEFT JOIN leads pl ON pl.id=l.duplicate_of_id LEFT JOIN users pu ON pu.id=pl.seller_id ".($admin?'':'WHERE l.seller_id=?')." ORDER BY (l.followup_date < CURDATE()) DESC,l.followup_date ASC,l.created_at DESC LIMIT 100";
$q=$pdo->prepare($sql);$q->execute($args);$leads=$q->fetchAll();
$todaySql="SELECT COUNT(*) FROM leads WHERE followup_date=CURDATE() AND status='pending'".($admin?'':' AND seller_id=?');
$todayStmt=$pdo->prepare($todaySql);
$todayStmt->execute($admin?[]:[$uid]);
$todayCount=(int)$todayStmt->fetchColumn();
$page_title='Dashboard · FieldPulse CRM'; require 'includes/header.php'; ?>
<div class="row-between section"><div><h2 class="section-title">CRM Follow-up Queue</h2><div class="muted small">Nearest follow-up date sabse upar · overdue leads highlighted</div></div><div class="tabs"><a class="btn btn-primary" href="add_lead.php">＋ Add New Lead</a><?php if($admin):?><a class="btn btn-light" href="admin.php">Admin Panel</a><?php endif;?></div></div>
<div class="stats"><div class="stat"><span>Total Leads</span><strong><?= (int)$stats['total']?></strong></div><div class="stat"><span>Pending Follow-ups</span><strong><?= (int)$stats['pending']?></strong></div><div class="stat"><span>Completed</span><strong><?= (int)$stats['completed']?></strong></div><div class="stat"><span>Today</span><strong><?=$todayCount?></strong></div></div>
<div class="queue-grid"><?php foreach($leads as $l): $wa='https://wa.me/'.preg_replace('/\D/','',$l['mobile']).'?text='.rawurlencode("Namaste ".$l['person_name']." ji, aapne apne business promotion ke baare mein follow-up karne ko kaha tha. Aapka next plan kya hai? Kya hum is par aage baat kar sakte hain?"); ?>
<article class="lead-card"><div class="row-between"><h3><?=h($l['business_name'])?></h3><span class="date-pill"><?=date('d M',strtotime($l['followup_date']))?></span></div><div class="muted small"><?=h($l['person_name'])?> · <?=h($l['mobile'])?></div><p class="small">⌖ <?=h($l['address'])?></p><?php if($l['latitude']):?><a class="map-link small" target="_blank" href="https://www.google.com/maps?q=<?=$l['latitude']?>,<?=$l['longitude']?>">Open GPS location</a><?php endif;?>
<?php if(!empty($l['duplicate_of_id'])): ?><div class="duplicate-tag">↻ Duplicate record · Earlier lead: <?=h($l['previous_business']??'')?> / <?=h($l['previous_person']??'')?> (<?=h($l['previous_seller']??'')?>)</div><?php endif;?>
<div class="row-between small"><span>Saved by: <?=h($l['seller_name'])?></span><span><?= $l['status']==='pending'?'◉ Pending':'✓ '.h(ucfirst($l['status']))?></span></div>
<div class="card-actions"><?php if($l['status']==='pending'):?>
<a class="btn btn-green" target="_blank" rel="noopener" href="<?=h($wa)?>">▣ WhatsApp Follow-up</a>
<form method="post" action="update_status.php"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?= (int)$l['id']?>"><input type="hidden" name="status" value="completed"><button class="btn btn-light" type="submit">✓ Done</button></form>
<form method="post" action="update_status.php"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?= (int)$l['id']?>"><input type="hidden" name="status" value="not_interested"><button class="btn btn-light" type="submit">× Not interested</button></form>
<?php else:?><form method="post" action="update_status.php"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?= (int)$l['id']?>"><input type="hidden" name="status" value="pending"><button class="btn btn-light" type="submit">Reopen</button></form><?php endif;?></div></article><?php endforeach;?></div>
<?php if(!$leads):?><div class="panel muted">Abhi koi lead nahi hai. “Add New Lead” se pehli lead save karein.</div><?php endif; require 'includes/footer.php'; ?>