<?php
declare(strict_types=1);
require_once __DIR__.'/config/database.php'; require_once __DIR__.'/includes/auth.php';
if (!empty($_SESSION['user'])) { header('Location: dashboard.php'); exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 require_csrf();
 $name=trim($_POST['name']??''); $username=trim($_POST['username']??''); $pass=$_POST['password']??''; $confirm=$_POST['confirm_password']??'';
 if ($name==='' || strlen($username)<3 || strlen($pass)<8) $error='Name, username (min 3 characters) and password (min 8 characters) required.';
 elseif ($pass!==$confirm) $error='Passwords do not match.';
 else { try { $q=$pdo->prepare("INSERT INTO users(name,username,password_hash,role,active) VALUES(?,?,?,'seller',1)"); $q->execute([$name,$username,password_hash($pass,PASSWORD_DEFAULT)]);
 $id=(int)$pdo->lastInsertId(); session_regenerate_id(true); $_SESSION['user']=['id'=>$id,'name'=>$name,'role'=>'seller']; header('Location: dashboard.php'); exit;
 } catch(PDOException $e) { $error='Username already exists. Choose another.'; } }
}
$page_title='Create User ID · FieldPulse'; $body_class='auth-page'; require __DIR__.'/includes/header.php'; ?>
<div class="signup-only"><div class="login-box"><div class="panel login-panel"><div class="login-mark">FP</div><h2>Create your user ID</h2><p class="muted">Your leads and follow-ups will remain private to your account.</p>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><div class="field"><label>Full Name</label><input name="name" required maxlength="120"></div><div class="field"><label>Username</label><input name="username" required minlength="3" maxlength="80"></div><div class="field"><label>Password</label><input type="password" name="password" required minlength="8"></div><div class="field"><label>Confirm Password</label><input type="password" name="confirm_password" required></div><button class="btn btn-primary btn-block">Create My User ID</button></form>
<p class="login-note"><a href="login.php">Already have an account? Login</a></p></div></div></div><?php require __DIR__.'/includes/footer.php';?>
