<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';

if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';
$firstRun = false;

try {
    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $firstRun = ($count === 0);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database tables are missing. Please import the project database.sql file in phpMyAdmin, then refresh this page.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($firstRun && ($_POST['action'] ?? '') === 'create_admin') {
        $name = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($name === '' || $username === '' || $password === '') {
            $error = 'Please fill in all fields.';
        } elseif (strlen($username) < 3) {
            $error = 'Username must be at least 3 characters.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            try {
                // First account is always the administrator. Transaction and re-check
                // prevent a second first-admin account being created simultaneously.
                $pdo->beginTransaction();
                $lock = $pdo->query("SELECT GET_LOCK('fieldpulse_create_first_admin', 10)")->fetchColumn();
                if (!(int)$lock) {
                    $pdo->rollBack();
                    $error = 'Account setup is busy. Please try again.';
                } else {
                    $currentCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
                if ($currentCount !== 0) {
                    $pdo->rollBack();
                    $firstRun = false;
                    $error = 'An account has already been created. Please sign in.';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO users (name, username, password_hash, role, active) VALUES (?, ?, ?, 'admin', 1)");
                    $stmt->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT)]);
                    $newId = (int)$pdo->lastInsertId();
                    $pdo->commit();
                    $pdo->query("DO RELEASE_LOCK('fieldpulse_create_first_admin')");

                    session_regenerate_id(true);
                    $_SESSION['user'] = ['id' => $newId, 'name' => $name, 'role' => 'admin'];
                    log_user_event($pdo, $newId, 'login');
                    header('Location: dashboard.php');
                    exit;
                }
                $pdo->query("DO RELEASE_LOCK('fieldpulse_create_first_admin')");
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'This username is already in use. Please choose another one.';
            }
        }
    } else {
        $username = trim($_POST['username'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND active = 1 LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'role' => $user['role']];
            log_user_event($pdo, (int)$user['id'], 'login');
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Username or password is incorrect, or this account is inactive.';
    }
}

$page_title = $firstRun ? 'Create your account · FieldPulse' : 'Sign in · FieldPulse';
$body_class='auth-page';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-split">
  <aside class="auth-brand">
    <div class="auth-logo"><span class="brand-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg></span><div><b>FieldPulse CRM</b><small>Field sales workspace</small></div></div>
    <div class="stage-3d" aria-hidden="true"><canvas id="globe"></canvas></div>
    <div class="float-card fc-1" aria-hidden="true"><i>◉</i><div>Photo verified<small>Selfie + store captured</small></div></div>
    <div class="float-card fc-2" aria-hidden="true"><i>⌖</i><div>GPS locked<small>Accuracy ±6 m</small></div></div>
    <div class="float-card fc-3" aria-hidden="true"><i>◷</i><div>3 follow-ups today<small>Next at 11:30 AM</small></div></div>
    <div class="auth-copy">
      <h1>Every visit captured. Every follow-up on time.</h1>
      <p>Record leads in the field with photo and GPS proof, and let your team follow up without anything slipping through.</p>
      <ul class="auth-points">
        <li><i>◉</i><div><b>Verified lead capture</b><span>Selfie, store photo and location in one flow</span></div></li>
        <li><i>↻</i><div><b>Smart follow-ups</b><span>Reminders, messages and call logs in one place</span></div></li>
        <li><i>⇅</i><div><b>Works offline</b><span>Leads sync automatically when you are back online</span></div></li>
      </ul>
    </div>
    <div class="auth-foot">© <?= date('Y') ?> FieldPulse CRM</div>
  </aside>
  <main class="auth-form-side">
  <div class="login-box">
  <div class="panel login-panel">
    <div class="login-mark">FP</div>
    <?php if ($firstRun): ?>
      <h2>Create your administrator account</h2>
      <p class="muted">Welcome to FieldPulse. Set up your name and login details to get started.</p>
      <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <input type="hidden" name="action" value="create_admin">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <div class="field"><label for="name">Your name</label><input id="name" name="name" maxlength="120" placeholder="Enter your full name" required autofocus></div>
        <div class="field"><label for="username">Create username</label><input id="username" name="username" minlength="3" maxlength="80" placeholder="Choose a username" required autocomplete="username"></div>
        <div class="field"><label for="password">Create password</label><input id="password" type="password" name="password" minlength="8" placeholder="At least 8 characters" required autocomplete="new-password"></div>
        <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" placeholder="Enter password again" required autocomplete="new-password"></div>
        <button class="btn btn-primary btn-block" type="submit">Create account and continue</button>
      </form>
      <p class="login-note">Your account will have administrator access. Only you (and other admins) can add team members later.</p>
    <?php else: ?>
      <h2>Welcome back</h2>
      <p class="muted">Sign in to your field sales workspace.</p>
      <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <div class="field"><label for="username">Username</label><input id="username" name="username" placeholder="Enter your username" required autofocus autocomplete="username"></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" placeholder="Enter your password" required autocomplete="current-password"></div>
        <button class="btn btn-primary btn-block" type="submit">Log in</button>
        <p class="login-note">Accounts are created by your administrator. Need access? Ask your admin.</p>
      </form>
    <?php endif; ?>
  </div>
  </div>
  </main>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
