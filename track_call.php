<?php
require_once 'config/database.php';require_once 'includes/auth.php';require_once 'includes/leads.php';require_once 'includes/activity.php';require_login();
$lead=load_accessible_lead($pdo,(int)($_GET['lead_id']??0));
if(!$lead){http_response_code(404);exit('Lead not found');}
log_activity($pdo,(int)$lead['id'],current_user_id(),'call','Phone dialer opened for '.$lead['mobile'],'Call to '.$lead['business_name'].' / '.$lead['person_name']);
header('Location: tel:'.preg_replace('/[^0-9+]/','',$lead['mobile']));exit;
