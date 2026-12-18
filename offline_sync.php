<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/leads.php';
require_once 'includes/activity.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
try { require_csrf(); } catch (Throwable $e) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Session expired. Please log in again before syncing.']); exit; }

$ref = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['offline_ref'] ?? '');
if (strlen($ref) < 12 || strlen($ref) > 64) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Invalid offline record ID']); exit; }
$existing = $pdo->prepare("SELECT id FROM leads WHERE offline_ref=? AND seller_id=?");
$existing->execute([$ref, current_user_id()]);
if ($id = $existing->fetchColumn()) { echo json_encode(['ok'=>true,'id'=>(int)$id,'duplicate_sync'=>true]); exit; }

$business=trim($_POST['business_name']??''); $category=trim($_POST['business_category']??'Other'); if(!in_array($category,['Gym / Fitness','Salon / Beauty','Restaurant / Cafe','Retail Shop','Clinic / Healthcare','Education / Coaching','Office / Agency','Hotel','Automobile','Other'],true))$category='Other'; $person=trim($_POST['person_name']??'');
$mobile=preg_replace('/\s+/','',trim($_POST['mobile']??'')); $email=trim($_POST['email']??'');
$address=trim($_POST['address']??''); $date=$_POST['followup_date']??date('Y-m-d');
$lat=$_POST['latitude']??''; $lng=$_POST['longitude']??''; $notes=trim($_POST['notes']??'');
$placeType=($_POST['place_type']??'store')==='road'?'road':'store';
if(!$business||!$person||!preg_match('/^\d{7,15}$/',$mobile)||!$address||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d')||
   ($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||
   ($lat!==''&&(!is_numeric($lat)||(float)$lat < -90||(float)$lat > 90))||
   ($lng!==''&&(!is_numeric($lng)||(float)$lng < -180||(float)$lng > 180))||
   (($lat==='')!==($lng===''))) {
  http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Offline record has invalid or incomplete details.']); exit;
}
function offline_upload(string $key): string {
  if(empty($_FILES[$key]['tmp_name']) || ($_FILES[$key]['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('Both photos are required for sync.');
  if(($_FILES[$key]['size']??0)>5*1024*1024) throw new RuntimeException('Each photo must be smaller than 5 MB.');
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$key]['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
  if(!$ext) throw new RuntimeException('Only JPG, PNG or WEBP photos are allowed.');
  $dir=__DIR__.'/uploads/leads'; if(!is_dir($dir)) mkdir($dir,0755,true);
  $name=bin2hex(random_bytes(16)).'.'.$ext;
  if(!move_uploaded_file($_FILES[$key]['tmp_name'],$dir.'/'.$name)) throw new RuntimeException('Photo could not be stored.');
  return 'uploads/leads/'.$name;
}
$personPhoto=$placePhoto=null;
try {
  $personPhoto=offline_upload('person_photo'); $placePhoto=offline_upload('photo');
  $previous=find_previous_leads($pdo,$business,$address,$lat,$lng); $duplicate=$previous[0]??null;
  $ins=$pdo->prepare("INSERT INTO leads(business_name,business_category,person_name,mobile,email,address,latitude,longitude,photo_path,person_photo_path,place_type,followup_date,notes,seller_id,duplicate_of_id,offline_ref) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
  $ins->execute([$business,$category,$person,$mobile,$email?:null,$address,$lat!==''?(float)$lat:null,$lng!==''?(float)$lng:null,$placePhoto,$personPhoto,$placeType,$date,$notes?:null,current_user_id(),$duplicate?(int)$duplicate['id']:null,$ref]);
  $newId=(int)$pdo->lastInsertId();
  user_log_write(current_user_id(),'OFFLINE LEAD SYNCED | #'.$newId.' '.$business.' / '.$person.' | '.$mobile);
  if($notes!=='') log_activity($pdo,$newId,current_user_id(),'note',$notes,'Offline note');
  echo json_encode(['ok'=>true,'id'=>$newId]);
} catch(Throwable $e) {
  if($personPhoto) @unlink(__DIR__.'/'.$personPhoto); if($placePhoto) @unlink(__DIR__.'/'.$placePhoto);
  error_log('FieldPulse offline sync: '.$e->getMessage());
  http_response_code(422); echo json_encode(['ok'=>false,'error'=>$e instanceof RuntimeException?$e->getMessage():'Could not sync this record. It will remain saved on this device.']);
}
