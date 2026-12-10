<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_login();
$error=''; $duplicate=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 require_csrf();
 $business=trim($_POST['business_name']??'');$person=trim($_POST['person_name']??'');$mobile=preg_replace('/\s+/','',trim($_POST['mobile']??''));$address=trim($_POST['address']??'');$date=$_POST['followup_date']??'';$lat=$_POST['latitude']??'';$lng=$_POST['longitude']??'';$notes=trim($_POST['notes']??'');
 if($mobile!==''){$d=$pdo->prepare("SELECT l.*,u.name seller_name FROM leads l JOIN users u ON u.id=l.seller_id WHERE l.mobile=? ORDER BY l.created_at DESC LIMIT 1");$d->execute([$mobile]);$duplicate=$d->fetch();}
 $latValid=$lat!==''&&is_numeric($lat)&& (float)$lat>=-90&&(float)$lat<=90;
 $lngValid=$lng!==''&&is_numeric($lng)&& (float)$lng>=-180&&(float)$lng<=180;
 if(!$business||!$person||!$mobile||!$address||!$date) $error='Please required fields complete karein.';
 elseif(strlen($business)>180||strlen($person)>140||strlen($mobile)>30||strlen($address)>65535||strlen($notes)>65535) $error='One or more fields are too long.';
 elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d')) $error='Follow-up date must be today or in the future.';
 elseif(($lat!==''&&!$latValid)||($lng!==''&&!$lngValid)||($lat!==''&&$lng==='')||($lng!==''&&$lat==='')) $error='GPS coordinates are invalid.';
 elseif(empty($_FILES['photo']['tmp_name'])) $error='Submit se pehle business ki photo capture karna zaroori hai.';
 elseif(($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) $error='Photo upload failed.';
 elseif(($_FILES['photo']['size']??0)>5*1024*1024) $error='Photo must be smaller than 5 MB.';
 elseif(!is_uploaded_file($_FILES['photo']['tmp_name'])) $error='Photo upload valid nahi hai.';
 else {
   {
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['photo']['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
    if(!$ext)$error='Only JPG, PNG or WEBP photos allowed.';
    else { $dir=__DIR__.'/uploads/leads';if(!is_dir($dir))mkdir($dir,0755,true);$name=bin2hex(random_bytes(16)).'.'.$ext;$dest=$dir.'/'.$name;
      if(!move_uploaded_file($_FILES['photo']['tmp_name'],$dest))$error='Photo save nahi ho paayi.';
      else { $rel='uploads/leads/'.$name;$ins=$pdo->prepare("INSERT INTO leads(business_name,person_name,mobile,address,latitude,longitude,photo_path,followup_date,notes,seller_id,duplicate_of_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
        try {$pdo->beginTransaction();$ins->execute([$business,$person,$mobile,$address,$lat!==''?(float)$lat:null,$lng!==''?(float)$lng:null,$rel,$date,$notes!==''?$notes:null,current_user_id(),$duplicate?(int)$duplicate['id']:null]);$pdo->commit();header('Location: dashboard.php?saved=1');exit;}
        catch(PDOException $e){if($pdo->inTransaction())$pdo->rollBack();@unlink($dest);error_log('FieldPulse lead insert failed: '.$e->getMessage());$error='Lead could not be saved. Please try again.';}
      }
    }
   }
 }
}
$page_title='Add Lead · FieldPulse CRM';require 'includes/header.php'; ?>
<div class="row-between"><div><h2 class="section-title">New Business Lead</h2><p class="muted small">Photo capture + GPS location + follow-up details</p></div><a class="btn btn-light" href="dashboard.php">← Dashboard</a></div>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
<?php if($duplicate):?><div class="panel"><b>⚠ Existing lead found — new record will still be saved</b><p><?=h($duplicate['business_name'])?> · <?=h($duplicate['person_name'])?> · <?=h($duplicate['mobile'])?></p><p class="small">Earlier contact: <?=h($duplicate['person_name'])?> · Previously saved by <?=h($duplicate['seller_name'])?> on <?=h($duplicate['created_at'])?>. Your new lead will also be saved and linked.</p><a class="btn btn-light" href="dashboard.php">View CRM</a></div><?php endif;?>
<form method="post" enctype="multipart/form-data" id="leadForm"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>"><div class="layout"><section>
<div class="panel"><h2>1. Business Photo & Auto GPS</h2><p class="muted small">Photo khinchte hi GPS location fetch aur address search hoga. Camera/GPS ke liye HTTPS ya localhost required hai.</p><div class="camera-box"><video id="video" autoplay playsinline hidden></video><img id="preview" alt="Captured business photo" hidden><div id="cameraPlaceholder" class="muted" style="padding:35px 5px">Camera preview yahan dikhega</div><canvas id="canvas" hidden></canvas></div><input type="file" name="photo" id="photo" accept="image/*" capture="environment" hidden><div class="camera-actions"><button type="button" class="btn btn-primary" id="openCamera">Open Camera</button><button type="button" class="btn btn-green" id="capture" disabled>Capture Photo</button><button type="button" class="btn btn-light" id="retake" hidden>Retake</button></div><div id="gpsStatus" class="status">Photo capture ke baad GPS location fetch hogi.</div><div class="field"><label>Location Address *</label><textarea name="address" id="address" required placeholder="GPS se address auto-fill hoga; zarurat par edit karein"><?=h($_POST['address']??'')?></textarea></div><div class="row-between hint"><span id="coords">GPS: Not captured</span><span id="geoStatus"></span></div><input type="hidden" name="latitude" id="latitude"><input type="hidden" name="longitude" id="longitude"></div>
</section><section><div class="panel"><h2>2. Business & Follow-up Details</h2>
<div class="field"><label>Business Name *</label><input name="business_name" required placeholder="e.g. Gupta Hardware Store" value="<?=h($_POST['business_name']??'')?>"></div>
<div class="field"><label>Person Name *</label><input name="person_name" required value="<?=h($_POST['person_name']??'')?>"></div>
<div class="field"><label>Mobile Number *</label><input name="mobile" required inputmode="tel" value="<?=h($_POST['mobile']??'')?>"></div>
<div class="field"><label>Follow-up Date *</label><input type="date" name="followup_date" required min="<?=date('Y-m-d')?>" value="<?=h($_POST['followup_date']??date('Y-m-d'))?>"></div>
<div class="field"><label>Notes / Conversation</label><textarea name="notes" placeholder="Business owner ne kya kaha?"><?=h($_POST['notes']??'')?></textarea></div>
<button class="btn btn-primary btn-block" type="submit">Save Lead to CRM</button><p class="hint">Duplicate mobile par earlier lead aur seller ka naam show hoga. Naya record bhi save hoga aur earlier record se linked rahega.</p></div></section></div></form>
<script src="assets/capture.js"></script>
<?php require 'includes/footer.php'; ?>