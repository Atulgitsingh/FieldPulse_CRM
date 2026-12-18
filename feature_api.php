<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_login();
header('Content-Type: application/json; charset=utf-8');
function out($ok,$data=[],$code=200){http_response_code($code);echo json_encode(['ok'=>$ok]+$data);exit;}
$uid=current_user_id();
try {
 $cols=['pipeline_stage'=>"ENUM('new','contacted','meeting','proposal','won','lost') NOT NULL DEFAULT 'new'",'deal_value'=>'DECIMAL(12,2) NOT NULL DEFAULT 0','lost_reason'=>'VARCHAR(80) NULL'];
 foreach($cols as $col=>$definition){$check=$pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='leads' AND COLUMN_NAME=?");$check->execute([$col]);if(!(int)$check->fetchColumn())$pdo->exec("ALTER TABLE leads ADD COLUMN `$col` $definition");}
 $pdo->exec("CREATE TABLE IF NOT EXISTS seller_targets (user_id INT UNSIGNED PRIMARY KEY, daily_target INT NOT NULL DEFAULT 5, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_target_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
} catch(Throwable $e){error_log('FieldPulse feature schema: '.$e->getMessage());out(false,['error'=>'Database update required. Please import the latest database.sql.'],500);}
$action=$_POST['action']??$_GET['action']??'';
if($_SERVER['REQUEST_METHOD']==='POST'&&!verify_csrf())out(false,['error'=>'Security token expired. Refresh and retry.'],403);
function owned(PDO $pdo,int $id,int $uid): array {$s=$pdo->prepare('SELECT * FROM leads WHERE id=? AND seller_id=?');$s->execute([$id,$uid]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)out(false,['error'=>'Lead not found.'],404);return $r;}
if($action==='list'){
 $q=trim($_GET['q']??'');$stage=$_GET['stage']??'';$area=trim($_GET['area']??'');$from=$_GET['from']??'';$to=$_GET['to']??'';
 $sql="SELECT id,business_name,person_name,mobile,address,latitude,longitude,followup_date,status,pipeline_stage,deal_value,lost_reason,notes FROM leads WHERE seller_id=?";$p=[$uid];
 if($q!==''){$sql.=' AND (business_name LIKE ? OR person_name LIKE ? OR mobile LIKE ?)';array_push($p,"%$q%","%$q%","%$q%");}
 if(in_array($stage,['new','contacted','meeting','proposal','won','lost'],true)){$sql.=' AND pipeline_stage=?';$p[]=$stage;}
 if($area!==''){$sql.=' AND address LIKE ?';$p[]="%$area%";}
 if($from!==''){$sql.=' AND followup_date>=?';$p[]=$from;}if($to!==''){$sql.=' AND followup_date<=?';$p[]=$to;}
 $sql.=' ORDER BY followup_date ASC,id DESC LIMIT 500';$s=$pdo->prepare($sql);$s->execute($p);out(true,['leads'=>$s->fetchAll(PDO::FETCH_ASSOC)]);
}
if($action==='update'){
 $id=(int)($_POST['id']??0);owned($pdo,$id,$uid);$stage=$_POST['pipeline_stage']??'new';$allowed=['new','contacted','meeting','proposal','won','lost'];if(!in_array($stage,$allowed,true))out(false,['error'=>'Invalid pipeline stage.'],422);
 $value=max(0,(float)($_POST['deal_value']??0));$reason=trim($_POST['lost_reason']??'');if($stage==='lost'&&!in_array($reason,['Price','Competitor','Wrong person','No response','Not interested','Other'],true))out(false,['error'=>'Select a valid lost reason.'],422);
 $s=$pdo->prepare('UPDATE leads SET pipeline_stage=?,deal_value=?,lost_reason=? WHERE id=? AND seller_id=?');$s->execute([$stage,$value,$stage==='lost'?$reason:null,$id,$uid]);out(true,['message'=>'Lead updated.']);
}
if($action==='edit'){
 $id=(int)($_POST['id']??0);owned($pdo,$id,$uid);$business=trim($_POST['business_name']??'');$person=trim($_POST['person_name']??'');$mobile=preg_replace('/\s+/','',trim($_POST['mobile']??''));$address=trim($_POST['address']??'');$date=$_POST['followup_date']??'';$notes=trim($_POST['notes']??'');
 if(!$business||!$person||!preg_match('/^\d{7,15}$/',$mobile)||!$address||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))out(false,['error'=>'Check required fields.'],422);
 $s=$pdo->prepare('UPDATE leads SET business_name=?,person_name=?,mobile=?,address=?,followup_date=?,notes=? WHERE id=? AND seller_id=?');$s->execute([$business,$person,$mobile,$address,$date,$notes,$id,$uid]);out(true,['message'=>'Lead details saved.']);
}
if($action==='quickdate'){$id=(int)($_POST['id']??0);owned($pdo,$id,$uid);$date=$_POST['date']??'';if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d'))out(false,['error'=>'Invalid follow-up date.'],422);$s=$pdo->prepare('UPDATE leads SET followup_date=? WHERE id=? AND seller_id=?');$s->execute([$date,$id,$uid]);out(true,['message'=>'Follow-up rescheduled.']);}
if($action==='note'){$id=(int)($_POST['id']??0);owned($pdo,$id,$uid);$note=trim($_POST['note']??'');if($note==='')out(false,['error'=>'Voice note is empty.'],422);$s=$pdo->prepare("INSERT INTO lead_activities(lead_id,user_id,activity_type,message_text) VALUES(?,?,'note',?)");$s->execute([$id,$uid,$note]);$u=$pdo->prepare('UPDATE leads SET notes=CONCAT(COALESCE(notes,\'\'),IF(COALESCE(notes,\'\')=\'\',\'\',\'\\n\'),?) WHERE id=? AND seller_id=?');$u->execute(['[Voice note] '.$note,$id,$uid]);out(true,['message'=>'Voice note saved.']);}
if($action==='target'){$target=max(1,min(100,(int)($_POST['target']??5)));$s=$pdo->prepare('INSERT INTO seller_targets(user_id,daily_target) VALUES(?,?) ON DUPLICATE KEY UPDATE daily_target=VALUES(daily_target)');$s->execute([$uid,$target]);out(true,['message'=>'Daily target saved.']);}
if($action==='stats'){$s=$pdo->prepare('SELECT daily_target FROM seller_targets WHERE user_id=?');$s->execute([$uid]);$target=(int)($s->fetchColumn()?:5);$s=$pdo->prepare('SELECT COUNT(*) FROM leads WHERE seller_id=? AND DATE(created_at)=CURDATE()');$s->execute([$uid]);$today=(int)$s->fetchColumn();$startOffset=$today>=$target?0:1;$streak=0;for($i=$startOffset;$i<60;$i++){$d=date('Y-m-d',strtotime('-'.$i.' days'));$c=$pdo->prepare('SELECT COUNT(*) FROM leads WHERE seller_id=? AND DATE(created_at)=?');$c->execute([$uid,$d]);if((int)$c->fetchColumn()>=$target)$streak++;else break;}out(true,['target'=>$target,'today'=>$today,'streak'=>$streak]);}
out(false,['error'=>'Unknown action.'],400);
