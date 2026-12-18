<?php
declare(strict_types=1);
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/ui.php';
require_once 'includes/activity.php';
require_admin();

$msg=''; $err='';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='create_user') {
    require_csrf();
    $name=trim($_POST['name']??''); $username=trim($_POST['username']??''); $pass=$_POST['password']??'';
    $role=($_POST['role']??'seller')==='admin'?'admin':'seller';
    if ($name==='' || strlen($username)<3 || strlen($pass)<8) {
        $err='Name, username (minimum 3 characters) and password (minimum 8 characters) are required.';
    } else {
        try {
            $q=$pdo->prepare("INSERT INTO users(name,username,password_hash,role,active) VALUES(?,?,?,?,1)");
            $q->execute([$name,$username,password_hash($pass,PASSWORD_DEFAULT),$role]);
            $newId=(int)$pdo->lastInsertId();
            user_log_write(current_user_id(),'USER CREATED | '.$username.' ('.$role.')');
            user_log_write($newId,'ACCOUNT CREATED by '.$_SESSION['user']['name'].' as '.$role);
            $msg=($role==='admin'?'Admin':'User').' account "'.$username.'" created. Share the username and password with them.';
        } catch(PDOException $e) { $err='Username already exists. Choose another.'; }
    }
}

function area_from_address(string $address): string {
    $parts=array_values(array_filter(array_map('trim',explode(',',$address)),fn($v)=>$v!==''));
    if (!$parts) return 'Area not specified';
    // Nominatim-style addresses are usually "street, locality, city, state, country".
    if (count($parts)>=3) return $parts[1];
    if (count($parts)>=2) return $parts[0];
    return $parts[0];
}

$total=(int)$pdo->query("SELECT COUNT(*) FROM leads")->fetchColumn();
$userTotal=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='seller'")->fetchColumn();
$adminTotal=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
$pending=(int)$pdo->query("SELECT COUNT(*) FROM leads WHERE status='pending'")->fetchColumn();
$completed=(int)$pdo->query("SELECT COUNT(*) FROM leads WHERE status='completed'")->fetchColumn();
try { $adminCols=['pipeline_stage'=>"ENUM('new','contacted','meeting','proposal','won','lost') NOT NULL DEFAULT 'new'",'deal_value'=>'DECIMAL(12,2) NOT NULL DEFAULT 0','lost_reason'=>'VARCHAR(80) NULL']; foreach($adminCols as $col=>$definition){$cq=$pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='leads' AND COLUMN_NAME=?");$cq->execute([$col]);if(!(int)$cq->fetchColumn())$pdo->exec("ALTER TABLE leads ADD COLUMN `$col` $definition");} } catch(Throwable $e) { error_log('FieldPulse admin feature migration: '.$e->getMessage()); }
$lostReasons=[]; try { $lostReasons=$pdo->query("SELECT COALESCE(NULLIF(lost_reason,''),'Not specified') reason,COUNT(*) total FROM leads WHERE pipeline_stage='lost' GROUP BY lost_reason ORDER BY total DESC")->fetchAll(); } catch(Throwable $e) { /* Older database before Smart Workspace migration. */ }

$allAreas=[];
$areaRows=$pdo->query("SELECT address FROM leads")->fetchAll();
foreach($areaRows as $ar) { $a=area_from_address((string)$ar['address']); if($a!=='Area not specified') $allAreas[$a]=($allAreas[$a]??0)+1; }
arsort($allAreas);
$maxArea=max(1,$allAreas?max($allAreas):1);
$week=ui_week_counts($pdo);$weekTotal=array_sum(array_column($week,'v'));$donePct=$total>0?(int)round(100*$completed/$total):0;
$topSellers=$pdo->query("SELECT u.name,COUNT(l.id) c FROM users u JOIN leads l ON l.seller_id=u.id GROUP BY u.id ORDER BY c DESC LIMIT 5")->fetchAll();$maxSeller=max(1,$topSellers?(int)$topSellers[0]['c']:1);

$usersList=$pdo->query("SELECT u.id,u.name,u.username,u.role,u.active,u.created_at,COUNT(DISTINCT l.id) lead_count,MAX(l.created_at) last_lead,
(SELECT COUNT(*) FROM lead_activities a WHERE a.user_id=u.id AND a.activity_type IN ('follow_up','call')) followup_count,
(SELECT COUNT(*) FROM lead_activities a WHERE a.user_id=u.id AND a.activity_type IN ('message','whatsapp','email')) message_count
FROM users u LEFT JOIN leads l ON l.seller_id=u.id GROUP BY u.id ORDER BY u.role ASC,u.created_at DESC")->fetchAll();

$search=trim($_GET['q']??'');
$area=trim($_GET['area']??'');
$userFilter=(int)($_GET['user']??0);
$status=trim($_GET['status']??'');
$conditions=[]; $params=[];
if($search!=='') {
    $conditions[]="(l.business_name LIKE ? OR l.person_name LIKE ? OR l.mobile LIKE ? OR l.address LIKE ? OR l.notes LIKE ? OR u.name LIKE ?)";
    $like='%'.$search.'%'; array_push($params,$like,$like,$like,$like,$like,$like);
}
if($area!=='') { $conditions[]="l.address LIKE ?"; $params[]='%'.$area.'%'; }
if($userFilter>0) { $conditions[]="l.seller_id=?"; $params[]=$userFilter; }
if(in_array($status,['pending','completed','not_interested'],true)) { $conditions[]="l.status=?"; $params[]=$status; }
$where=$conditions?'WHERE '.implode(' AND ',$conditions):'';
$countStmt=$pdo->prepare("SELECT COUNT(*) FROM leads l JOIN users u ON u.id=l.seller_id $where");
$countStmt->execute($params); $filteredTotal=(int)$countStmt->fetchColumn();
$leadStmt=$pdo->prepare("SELECT l.*,u.name seller_name,u.username seller_username,pl.business_name previous_business,pl.person_name previous_person,pu.name previous_seller FROM leads l JOIN users u ON u.id=l.seller_id LEFT JOIN leads pl ON pl.id=l.duplicate_of_id LEFT JOIN users pu ON pu.id=pl.seller_id $where ORDER BY l.created_at DESC");
$leadStmt->execute($params); $leads=$leadStmt->fetchAll();
$historyType=trim($_GET['history_type']??'');
$historyUser=(int)($_GET['history_user']??0);
$historyConditions=[];$historyParams=[];
if(in_array($historyType,['follow_up','whatsapp','email','call','message','note','status_change'],true)){ $historyConditions[]='a.activity_type=?';$historyParams[]=$historyType; }
if($historyUser>0){ $historyConditions[]='a.user_id=?';$historyParams[]=$historyUser; }
$historyWhere=$historyConditions?'WHERE '.implode(' AND ',$historyConditions):'';
$historyStmt=$pdo->prepare("SELECT a.id,a.activity_type,a.message_text,a.created_at,l.id lead_id,l.business_name,l.person_name,l.mobile,u.id user_id,u.name actor_name FROM lead_activities a JOIN leads l ON l.id=a.lead_id JOIN users u ON u.id=a.user_id $historyWhere ORDER BY a.created_at DESC LIMIT 500");
$historyStmt->execute($historyParams);$allHistory=$historyStmt->fetchAll();
$activityUser=(int)($_GET['activity_user']??0);
$activityOwner=null;$activityRows=[];
if($activityUser>0){
  $uq=$pdo->prepare("SELECT id,name,username,role FROM users WHERE id=?");$uq->execute([$activityUser]);$activityOwner=$uq->fetch();
  if($activityOwner){
    $aq=$pdo->prepare("SELECT a.*,l.business_name,l.person_name,l.mobile,u.name actor_name FROM lead_activities a JOIN leads l ON l.id=a.lead_id JOIN users u ON u.id=a.user_id WHERE a.user_id=? ORDER BY a.created_at DESC LIMIT 250");
    $aq->execute([$activityUser]);$activityRows=$aq->fetchAll();
  }
}


$page_title='Admin Control Center · FieldPulse CRM';
require 'includes/header.php';
?>
<section class="admin-shell">
  <div class="admin-hero-v2" data-spot><div class="aurora" aria-hidden="true"><i></i><i></i><i></i></div>
    <div class="hero-copy">
      <span class="eyebrow">FIELDPULSE · CONTROL CENTER</span><span class="live-pill"><i></i>LIVE</span>
      <h1>Admin Dashboard</h1>
      <p>Every team member, every business lead — organized in one place.</p>
      <div class="hero-chips"><span>✦ Live record overview</span><span>⌖ Area intelligence</span><span>▣ Team activity</span></div>
    </div>
    <div class="hero-visual"><img src="assets/admin-visual.png" alt="" aria-hidden="true"></div>
  </div>
  <?php if($msg):?><div class="alert success"><?=h($msg)?></div><?php endif;?>
  <?php if($err):?><div class="alert error"><?=h($err)?></div><?php endif;?>

  <div class="admin-stat-grid">
    <article class="admin-stat stat-indigo"><div class="stat-icon">▦</div><span>Total Business Records</span><strong><?=number_format($total)?></strong><small>Across all user accounts</small></article>
    <article class="admin-stat stat-cyan"><div class="stat-icon">♙</div><span>Registered Users</span><strong><?=number_format($userTotal)?></strong><small>Field user accounts</small></article>
    <article class="admin-stat stat-violet"><div class="stat-icon">✧</div><span>Administrators</span><strong><?=number_format($adminTotal)?></strong><small>Admin accounts</small></article>
    <article class="admin-stat stat-amber"><div class="stat-icon">◷</div><span>Pending Follow-ups</span><strong><?=number_format($pending)?></strong><small><?=number_format($completed)?> completed records</small></article>
  </div>

  <?php if($lostReasons): ?><section class="admin-section" style="margin:18px 0"><div class="section-heading"><div><span class="eyebrow dark-eyebrow">SALES INTELLIGENCE</span><h2>Why deals are being lost</h2><p>Reasons selected by sellers in the pipeline.</p></div></div><div class="area-grid"><?php foreach($lostReasons as $lr): ?><div class="area-tile"><span class="area-name"><?=h($lr['reason'])?></span><strong><?= (int)$lr['total'] ?></strong><small>lost deals</small></div><?php endforeach; ?></div></section><?php endif; ?>

  <div class="admin-insights">
    <section class="admin-section ring-card"><?=ui_ring($donePct,'Completion rate',number_format($completed).' of '.number_format($total).' records done')?></section>
    <section class="admin-section trend-card"><div class="row-between"><div><b>Leads captured · last 7 days</b><div class="muted small">Whole team activity</div></div><div class="trend-total"><strong data-count="<?=$weekTotal?>">0</strong><small>leads</small></div></div><?=ui_spark($week)?></section>
    <section class="admin-section bars-card"><b>Top team members</b><div class="muted small">By number of leads</div>
      <?php if($topSellers): foreach($topSellers as $ts):?><div class="bar-row"><span><?=h($ts['name'])?></span><div class="bar"><i style="--w:<?=round(100*(int)$ts['c']/$maxSeller)?>%"></i></div><em><?=(int)$ts['c']?></em></div><?php endforeach; else:?><div class="empty-state">No leads yet.</div><?php endif;?></section>
  </div>

  <section class="admin-section">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">GEOGRAPHIC BREAKDOWN</span><h2>Explore by Area</h2><p>Choose an area to instantly filter its business records.</p></div><span class="section-count"><?=count($allAreas)?> areas found</span></div>
    <?php if($allAreas):?><div class="area-grid">
      <?php $shownAreas=0; foreach($allAreas as $areaName=>$areaCount): if($shownAreas++>=12) break; ?>
      <a class="area-tile <?=($area===$areaName?'selected':'')?>" href="admin.php?area=<?=rawurlencode($areaName)?>#records">
        <span class="area-pin">⌖</span><span class="area-name"><?=h($areaName)?></span><strong><?=number_format($areaCount)?></strong><small>records</small><span class="area-arrow">↗</span><div class="bar tile-bar"><i style="--w:<?=round(100*$areaCount/$maxArea)?>%"></i></div>
      </a>
      <?php endforeach;?>
    </div><?php else:?><div class="empty-state">Area summary will appear when users save business addresses.</div><?php endif;?>
  </section>

  <section class="admin-section" id="records">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">COMPLETE DATABASE</span><h2>All Business Records</h2><p>Admin can inspect every lead, including the user who created it.</p></div><span class="section-count"><?=number_format($filteredTotal)?> matching records</span></div>
    <form class="admin-filter-bar" method="get" action="admin.php#records">
      <div class="filter-search"><span>⌕</span><input name="q" value="<?=h($search)?>" placeholder="Search business, contact, mobile, address, notes..."></div>
      <select name="area"><option value="">All areas</option><?php foreach($allAreas as $areaName=>$areaCount):?><option value="<?=h($areaName)?>" <?=$area===$areaName?'selected':''?>><?=h($areaName)?> (<?=$areaCount?>)</option><?php endforeach;?></select>
      <select name="user"><option value="0">All users</option><?php foreach($usersList as $u):?><option value="<?=$u['id']?>" <?=$userFilter===(int)$u['id']?'selected':''?>><?=h($u['name'])?> · <?=h(ucfirst($u['role']))?></option><?php endforeach;?></select>
      <select name="status"><option value="">All statuses</option><option value="pending" <?=$status==='pending'?'selected':''?>>Pending</option><option value="completed" <?=$status==='completed'?'selected':''?>>Completed</option><option value="not_interested" <?=$status==='not_interested'?'selected':''?>>Not interested</option></select>
      <button class="btn btn-primary">Apply Filters</button><a class="btn btn-light" href="admin.php#records">Reset</a>
    </form>

    <?php if($leads):?><div class="admin-record-grid">
      <?php foreach($leads as $l): $loc=trim((string)$l['latitude'])!=='' && trim((string)$l['longitude'])!==''; $badgeClass=$l['status']==='completed'?'status-done':($l['status']==='not_interested'?'status-no':'status-pending'); ?>
      <article class="record-card">
        <div class="record-photo-wrap">
          <?php $hasPlace=!empty($l['photo_path']) && is_file(__DIR__.'/'.$l['photo_path']); $hasPerson=!empty($l['person_photo_path']) && is_file(__DIR__.'/'.$l['person_photo_path']); $pt=($l['place_type']??'store')==='road'?'Road':'Store'; ?>
          <?php if($hasPlace):?><a data-lightbox target="_blank" href="<?=h($l['photo_path'])?>"><img class="record-photo" src="<?=h($l['photo_path'])?>" alt="<?=h($l['business_name'])?>" loading="lazy"></a><span class="photo-tag tag-place"><?=$pt==='Road'?'🛣️':'🏪'?> <?=$pt?></span><?php else:?><div class="record-photo-placeholder">▦</div><?php endif;?>
          <?php if($hasPerson):?><a class="person-badge" data-lightbox target="_blank" href="<?=h($l['person_photo_path'])?>" title="Person photo"><img src="<?=h($l['person_photo_path'])?>" alt="Person photo" loading="lazy"></a><?php endif;?>
          <span class="record-status <?=$badgeClass?>"><?=h(ucwords(str_replace('_',' ',$l['status'])))?></span>
        </div>
        <div class="record-body">
          <div class="record-topline"><div><span class="record-area">⌖ <?=h(area_from_address((string)$l['address']))?></span><h3><?=h($l['business_name'])?></h3></div><span class="record-id">#<?= (int)$l['id']?></span></div>
          <div class="record-contact"><span>♙</span><div><b><?=h($l['person_name'])?></b><a href="tel:<?=h($l['mobile'])?>"><?=h($l['mobile'])?></a></div></div>
          <div class="record-detail"><span>⌖</span><p><?=h($l['address'])?></p></div>
          <?php if(!empty($l['area_photo_path']) && is_file(__DIR__.'/'.$l['area_photo_path'])):?><a class="area-photo-link" data-lightbox target="_blank" href="<?=h($l['area_photo_path'])?>"><img src="<?=h($l['area_photo_path'])?>" alt="Area photo"><span>View surrounding area photo</span></a><?php endif;?>
          <div class="record-meta-grid">
            <div><small>FOLLOW-UP</small><b><?=date('d M Y',strtotime($l['followup_date']))?></b></div>
            <div><small>CREATED</small><b><?=date('d M Y',strtotime($l['created_at']))?></b></div>
          </div>
          <?php if(trim((string)$l['notes'])!==''):?><div class="record-notes"><small>NOTES / CONVERSATION</small><p><?=nl2br(h($l['notes']))?></p></div><?php endif;?>
          <?php if(!empty($l['duplicate_of_id'])):?><div class="record-duplicate">↻ Duplicate of <?=h($l['previous_business']??'earlier record')?> · <?=h($l['previous_person']??'')?> (<?=h($l['previous_seller']??'')?>)</div><?php endif;?>
          <div class="record-owner"><div class="owner-avatar"><?=h(strtoupper(substr((string)$l['seller_name'],0,1)))?></div><div><small>ADDED BY</small><b><?=h($l['seller_name'])?></b><span>@<?=h($l['seller_username'])?></span></div></div>
          <div class="record-actions"><?php if($loc):?><a class="btn btn-map" target="_blank" rel="noopener" href="https://www.google.com/maps?q=<?=rawurlencode((string)$l['latitude'])?>,<?=rawurlencode((string)$l['longitude'])?>">↗ View GPS Map</a><?php endif;?><a class="btn btn-call" href="tel:<?=h($l['mobile'])?>">☎ Call Contact</a></div>
        </div>
      </article>
      <?php endforeach;?>
    </div>
    <?php else:?><div class="empty-state"><strong>No records found</strong><p>Try another area, user, status or search term.</p></div><?php endif;?>
  </section>

  <section class="admin-section" id="history">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">FULL TEAM AUDIT TRAIL</span><h2>All Employee Activity History</h2><p>Every recorded follow-up, call, WhatsApp message, email and status change across the team.</p></div><span class="section-count"><?=number_format(count($allHistory))?> recent actions</span></div>
    <form class="admin-filter-bar history-filter" method="get" action="admin.php#history">
      <select name="history_user"><option value="0">All employees</option><?php foreach($usersList as $u):?><option value="<?=$u['id']?>" <?=$historyUser===(int)$u['id']?'selected':''?>><?=h($u['name'])?></option><?php endforeach;?></select>
      <select name="history_type"><option value="">All activity types</option><option value="follow_up" <?=$historyType==='follow_up'?'selected':''?>>Follow-up</option><option value="whatsapp" <?=$historyType==='whatsapp'?'selected':''?>>WhatsApp</option><option value="email" <?=$historyType==='email'?'selected':''?>>Email</option><option value="call" <?=$historyType==='call'?'selected':''?>>Call</option><option value="message" <?=$historyType==='message'?'selected':''?>>Message record</option><option value="note" <?=$historyType==='note'?'selected':''?>>Note</option><option value="status_change" <?=$historyType==='status_change'?'selected':''?>>Status change</option></select>
      <button class="btn btn-primary">Filter History</button><a class="btn btn-light" href="admin.php#history">Clear</a>
    </form>
    <?php if($allHistory):?><div class="audit-list">
      <?php foreach($allHistory as $a): $kind=str_replace('_',' ',$a['activity_type']);?>
      <article class="audit-item">
        <div class="audit-marker"></div><div class="audit-main">
          <div class="audit-top"><div><b><?=h(ucwords($kind))?></b><span class="audit-employee"><?=h($a['actor_name'])?></span></div><time><?=date('d M Y · h:i A',strtotime($a['created_at']))?></time></div>
          <div class="audit-business"><b><?=h($a['business_name'])?></b><span><?=h($a['person_name'])?> · <?=h($a['mobile'])?></span></div>
          <?php if(trim((string)$a['message_text'])!==''):?><p><?=nl2br(h($a['message_text']))?></p><?php endif;?>
        </div>
      </article>
      <?php endforeach;?>
    </div><?php else:?><div class="empty-state"><strong>No activity recorded yet</strong><p>Employee activity will appear here as team members save follow-ups, calls, messages and status updates.</p></div><?php endif;?>
    <p class="hint">Showing latest 500 recorded actions. WhatsApp and email entries record that the message was opened in the app for sending; they do not prove it was delivered or read.</p>
  </section>

  <section class="admin-section team-section" id="team">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">TEAM MANAGEMENT</span><h2>Users & Account Activity</h2><p>View registered account details and each user's record count.</p></div><span class="section-count"><?=count($usersList)?> accounts</span></div>
    <div class="team-table-wrap"><table class="team-table"><thead><tr><th>ACCOUNT</th><th>USERNAME</th><th>ROLE</th><th>LEADS CREATED</th><th>FOLLOW-UPS</th><th>MESSAGES</th><th>REGISTERED</th><th>LAST LEAD</th><th>STATUS</th><th>LOG</th></tr></thead><tbody>
    <?php foreach($usersList as $u):?><tr><td><div class="team-person"><span class="team-avatar"><?=h(strtoupper(substr((string)$u['name'],0,1)))?></span><b><a class="activity-user-link" href="activity_log.php?user=<?=(int)$u['id']?>" title="Open this user's activity log"><?=h($u['name'])?></a></b></div></td><td>@<?=h($u['username'])?></td><td><span class="role-pill role-<?=h($u['role'])?>"><?=h(ucfirst($u['role']))?></span></td><td><b class="lead-count"><?=number_format((int)$u['lead_count'])?></b></td><td><?=number_format((int)$u['followup_count'])?></td><td><?=number_format((int)$u['message_count'])?></td><td><?=date('d M Y',strtotime($u['created_at']))?></td><td><?=$u['last_lead']?date('d M Y',strtotime($u['last_lead'])):'—'?></td><td><span class="account-state <?=$u['active']?'is-active':'is-inactive'?>"><?=$u['active']?'Active':'Inactive'?></span></td><td><a class="btn btn-light btn-sm" href="activity_log.php?user=<?=(int)$u['id']?>">Open log</a></td></tr><?php endforeach;?>
    </tbody></table></div>
  </section>

  <?php if($activityOwner):?>
  <section class="admin-section" id="activity">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">EMPLOYEE ACTIVITY AUDIT</span><h2><?=h($activityOwner['name'])?> · Activity History</h2><p>@<?=h($activityOwner['username'])?> — latest 250 recorded actions.</p></div><a class="btn btn-primary" href="export_log.php?user=<?=(int)$activityOwner['id']?>">⬇ Excel log</a> <a class="btn btn-light" href="admin.php#team">Close details</a></div>
    <?php if($activityRows):?><div class="activity-timeline">
      <?php foreach($activityRows as $a):?><article class="activity-row"><span class="activity-dot"></span><div><div class="row-between"><b><?=h(ucwords(str_replace('_',' ',$a['activity_type'])))?></b><time><?=date('d M Y, h:i A',strtotime($a['created_at']))?></time></div><div class="muted small"><?=h($a['business_name'])?> · <?=h($a['person_name'])?> · <?=h($a['mobile'])?></div><?php if($a['message_text']):?><p><?=nl2br(h($a['message_text']))?></p><?php endif;?></div></article><?php endforeach;?>
    </div><?php else:?><div class="empty-state">No activity has been recorded for this employee yet. It will appear here as they follow up and send messages.</div><?php endif;?>
  </section>
  <?php elseif($activityUser):?><div class="alert error">Employee account not found.</div><?php endif;?>
  <section class="admin-section create-admin-section" id="create-user">
    <div class="create-admin-copy"><span class="eyebrow dark-eyebrow">SECURE ACCESS</span><h2>Create a User</h2><p>Only administrators can create accounts. There is no public sign-up. Choose Seller for field staff or Admin for another administrator.</p></div>
    <form method="post" class="create-admin-form" autocomplete="off"><input type="hidden" name="action" value="create_user"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>">
      <div class="field"><label>Full Name</label><input name="name" required maxlength="120" placeholder="Full name"></div>
      <div class="field"><label>Username</label><input name="username" required minlength="3" maxlength="80" placeholder="Unique username" autocomplete="off"></div>
      <div class="field"><label>Password · min. 8 characters</label><input type="password" name="password" required minlength="8" placeholder="Create a secure password" autocomplete="new-password"></div>
      <div class="field"><label>Role</label><select name="role"><option value="seller">Seller (field user)</option><option value="admin">Admin</option></select></div>
      <button class="btn btn-primary btn-block">＋ Create Account</button>
    </form>
  </section>
</section>

<?php require 'includes/footer.php';?>
