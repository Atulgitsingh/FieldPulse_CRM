<?php
require_once 'config/database.php';require_once 'includes/auth.php';require_login();
require_csrf();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed.');}
$id=(int)($_POST['id']??0);
$status=$_POST['status']??'';
if($id<=0||!in_array($status,['pending','completed','not_interested'],true)){http_response_code(400);exit('Invalid status update.');}
$sql="UPDATE leads SET status=? WHERE id=?".(is_admin()?'':' AND seller_id=?');
$args=[$status,$id];
if(!is_admin())$args[]=current_user_id();
$q=$pdo->prepare($sql);
$q->execute($args);
header('Location: dashboard.php');
exit;
?>