<?php
require_once 'config/database.php';require_once 'includes/auth.php';require_once 'includes/activity.php';require_login();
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
if ($q->rowCount() > 0) {
    log_activity($pdo,$id,current_user_id(),'status_change','Status changed to '.str_replace('_',' ',$status),'Lead #'.$id);
}
header('Location: '.(is_admin()?'admin.php#history':'dashboard.php'));
exit;
?>