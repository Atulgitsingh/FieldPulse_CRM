<?php require_once __DIR__.'/auth.php'; ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= h($page_title ?? 'FieldPulse CRM') ?></title><link rel="stylesheet" href="assets/style.css"></head><body>
<header class="topbar"><a class="brand" href="dashboard.php"><span class="brand-icon">▦</span><span><b>FieldPulse CRM</b><small>Field Sales Capture & Follow-up Workspace</small></span></a>
<?php if (!empty($_SESSION['user'])): ?><div class="top-actions"><span>Active User: <b><?= h($_SESSION['user']['name']) ?></b></span><a class="btn btn-light btn-sm" href="logout.php">Log out</a></div><?php endif; ?></header><main class="wrap">
