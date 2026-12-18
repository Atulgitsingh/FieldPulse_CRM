<?php
require_once 'config/database.php';require_once 'includes/auth.php';require_once 'includes/activity.php';require_login();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed');}
require_csrf();
$leadId=(int)($_POST['lead_id']??0);$type=$_POST['activity_type']??'note';$message=trim($_POST['message_text']??'');
$allowed=['follow_up','call','message','note','email'];
if($leadId<1||!in_array($type,$allowed,true)){http_response_code(400);exit('Invalid activity');}
$q=$pdo->prepare("SELECT id FROM leads WHERE id=?".(is_admin()?'':' AND seller_id=?'));
$q->execute(is_admin()?[$leadId]:[$leadId,current_user_id()]);
if(!$q->fetch()){http_response_code(404);exit('Lead not found');}
if(strlen($message)>10000){http_response_code(400);exit('Message too long');}
log_activity($pdo,$leadId,current_user_id(),$type,$message?:null,'Lead #'.$leadId);
header('Location: '.(is_admin()?'admin.php#records':'dashboard.php').'#lead-'.$leadId);exit;
