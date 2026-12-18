<?php require_once __DIR__.'/auth.php'; ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#ffffff"><title><?= h($page_title ?? 'FieldPulse CRM') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=22"></head><body class="<?= h($body_class ?? '') ?>">
<header class="topbar"><a class="brand" href="<?= is_admin() ? 'admin.php' : 'dashboard.php' ?>"><span class="brand-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg></span><span><b>FieldPulse CRM</b><small>Field sales workspace</small></span></a>
<?php if (!empty($_SESSION['user'])): ?>
<button class="mobile-menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="mainNavigation" onclick="toggleMobileMenu(this)"><span></span><span></span><span></span></button>
<nav class="top-nav" id="mainNavigation" aria-label="Main navigation"><?php if (is_admin()): ?><a href="admin.php">Admin</a><a href="admin.php#team">Team</a><?php else: ?><a href="dashboard.php">Dashboard</a><a href="add_lead.php">New Lead</a><a href="activity_log.php">My Activity Log</a><?php endif; ?><a class="mobile-logout" href="logout.php">↪ Log out</a></nav>
<?php $__n=trim((string)$_SESSION['user']['name']); $__p=preg_split('/\s+/',$__n); $__ini=strtoupper(mb_substr($__p[0]??'',0,1).(count($__p)>1?mb_substr(end($__p),0,1):'')); ?>
<div class="top-actions"><span class="user-chip"><i class="user-av"><?= h($__ini ?: 'U') ?></i><span><b><?= h($__n) ?></b><small><?= is_admin() ? 'Administrator' : 'Seller' ?></small></span></span><a class="btn btn-light btn-sm" href="logout.php">Log out</a></div><?php endif; ?></header>
<?php if (!empty($_SESSION['user'])): ?>
<script src="assets/gps-guard.js?v=1" defer></script>
<?php endif; ?>
<main class="wrap">
<script>
function toggleMobileMenu(button){
  const header=button.closest('.topbar');
  const isOpen=header.classList.toggle('menu-open');
  button.setAttribute('aria-expanded',isOpen?'true':'false');
  button.setAttribute('aria-label',isOpen?'Close navigation menu':'Open navigation menu');
}
document.addEventListener('click',function(event){
  const header=document.querySelector('.topbar');
  if(header && header.classList.contains('menu-open') && !header.contains(event.target)){
    header.classList.remove('menu-open');
    const button=header.querySelector('.mobile-menu-toggle');
    if(button){button.setAttribute('aria-expanded','false');button.setAttribute('aria-label','Open navigation menu');}
  }
});
</script>
