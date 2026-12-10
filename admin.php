<?php
declare(strict_types=1);
require_once 'config/database.php';
require_once 'includes/auth.php';
require_admin();

$msg=''; $err='';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='create_admin') {
    require_csrf();
    $name=trim($_POST['name']??''); $username=trim($_POST['username']??''); $pass=$_POST['password']??'';
    if ($name==='' || strlen($username)<3 || strlen($pass)<8) {
        $err='Name, username (minimum 3 characters) and password (minimum 8 characters) are required.';
    } else {
        try {
            $q=$pdo->prepare("INSERT INTO users(name,username,password_hash,role,active) VALUES(?,?,?,'admin',1)");
            $q->execute([$name,$username,password_hash($pass,PASSWORD_DEFAULT)]);
            $msg='New admin account created successfully.';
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

$allAreas=[];
$areaRows=$pdo->query("SELECT address FROM leads")->fetchAll();
foreach($areaRows as $ar) { $a=area_from_address((string)$ar['address']); if($a!=='Area not specified') $allAreas[$a]=($allAreas[$a]??0)+1; }
arsort($allAreas);

$usersList=$pdo->query("SELECT u.id,u.name,u.username,u.role,u.active,u.created_at,COUNT(l.id) lead_count,MAX(l.created_at) last_lead FROM users u LEFT JOIN leads l ON l.seller_id=u.id GROUP BY u.id ORDER BY u.role ASC,u.created_at DESC")->fetchAll();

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

$page_title='Admin Control Center · FieldPulse CRM';
require 'includes/header.php';
?>
<section class="admin-shell">
  <div class="admin-hero-v2">
    <div class="hero-copy">
      <span class="eyebrow">FIELDPULSE · CONTROL CENTER</span>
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
    <article class="admin-stat stat-cyan"><div class="stat-icon">♙</div><span>Registered Users</span><strong><?=number_format($userTotal)?></strong><small>Independent user IDs</small></article>
    <article class="admin-stat stat-violet"><div class="stat-icon">✧</div><span>Administrators</span><strong><?=number_format($adminTotal)?></strong><small>Admin accounts</small></article>
    <article class="admin-stat stat-amber"><div class="stat-icon">◷</div><span>Pending Follow-ups</span><strong><?=number_format($pending)?></strong><small><?=number_format($completed)?> completed records</small></article>
  </div>

  <section class="admin-section">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">GEOGRAPHIC BREAKDOWN</span><h2>Explore by Area</h2><p>Choose an area to instantly filter its business records.</p></div><span class="section-count"><?=count($allAreas)?> areas found</span></div>
    <?php if($allAreas):?><div class="area-grid">
      <?php $shownAreas=0; foreach($allAreas as $areaName=>$areaCount): if($shownAreas++>=12) break; ?>
      <a class="area-tile <?=($area===$areaName?'selected':'')?>" href="admin.php?area=<?=rawurlencode($areaName)?>#records">
        <span class="area-pin">⌖</span><span class="area-name"><?=h($areaName)?></span><strong><?=number_format($areaCount)?></strong><small>records</small><span class="area-arrow">↗</span>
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
          <?php if(!empty($l['photo_path']) && is_file(__DIR__.'/'.$l['photo_path'])):?><img class="record-photo" src="<?=h($l['photo_path'])?>" alt="<?=h($l['business_name'])?>"><?php else:?><div class="record-photo-placeholder">▦</div><?php endif;?>
          <span class="record-status <?=$badgeClass?>"><?=h(ucwords(str_replace('_',' ',$l['status'])))?></span>
        </div>
        <div class="record-body">
          <div class="record-topline"><div><span class="record-area">⌖ <?=h(area_from_address((string)$l['address']))?></span><h3><?=h($l['business_name'])?></h3></div><span class="record-id">#<?= (int)$l['id']?></span></div>
          <div class="record-contact"><span>♙</span><div><b><?=h($l['person_name'])?></b><a href="tel:<?=h($l['mobile'])?>"><?=h($l['mobile'])?></a></div></div>
          <div class="record-detail"><span>⌖</span><p><?=h($l['address'])?></p></div>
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

  <section class="admin-section team-section">
    <div class="section-heading"><div><span class="eyebrow dark-eyebrow">TEAM MANAGEMENT</span><h2>Users & Account Activity</h2><p>View registered account details and each user's record count.</p></div><span class="section-count"><?=count($usersList)?> accounts</span></div>
    <div class="team-table-wrap"><table class="team-table"><thead><tr><th>ACCOUNT</th><th>USERNAME</th><th>ROLE</th><th>LEADS CREATED</th><th>REGISTERED</th><th>LAST LEAD</th><th>STATUS</th></tr></thead><tbody>
    <?php foreach($usersList as $u):?><tr><td><div class="team-person"><span class="team-avatar"><?=h(strtoupper(substr((string)$u['name'],0,1)))?></span><b><?=h($u['name'])?></b></div></td><td>@<?=h($u['username'])?></td><td><span class="role-pill role-<?=h($u['role'])?>"><?=h(ucfirst($u['role']))?></span></td><td><b class="lead-count"><?=number_format((int)$u['lead_count'])?></b></td><td><?=date('d M Y',strtotime($u['created_at']))?></td><td><?=$u['last_lead']?date('d M Y',strtotime($u['last_lead'])):'—'?></td><td><span class="account-state <?=$u['active']?'is-active':'is-inactive'?>"><?=$u['active']?'Active':'Inactive'?></span></td></tr><?php endforeach;?>
    </tbody></table></div>
  </section>

  <section class="admin-section create-admin-section">
    <div class="create-admin-copy"><span class="eyebrow dark-eyebrow">SECURE ACCESS</span><h2>Create Another Admin</h2><p>Only an existing administrator can grant administrator access.</p></div>
    <form method="post" class="create-admin-form"><input type="hidden" name="action" value="create_admin"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>">
      <div class="field"><label>Full Name</label><input name="name" required maxlength="120" placeholder="Admin full name"></div>
      <div class="field"><label>Username</label><input name="username" required minlength="3" maxlength="80" placeholder="Unique username"></div>
      <div class="field"><label>Password · min. 8 characters</label><input type="password" name="password" required minlength="8" placeholder="Create secure password"></div>
      <button class="btn btn-primary btn-block">＋ Create Admin Account</button>
    </form>
  </section>
</section>
<script>
document.addEventListener('DOMContentLoaded',function(){
  const cards=document.querySelectorAll('.record-card,.admin-stat,.area-tile');
  if('IntersectionObserver' in window){
    const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
      if(entry.isIntersecting){entry.target.classList.add('is-visible');observer.unobserve(entry.target);}
    }),{threshold:.08});
    cards.forEach(card=>{card.classList.add('reveal');observer.observe(card);});
  }
});
</script>
<?php require 'includes/footer.php';?>
