<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/leads.php'; require_once 'includes/activity.php'; require_login();
$error=''; $duplicate=null;
function save_lead_upload(string $key, bool $required, string &$error, string $label='Photo'): ?string {
    if (empty($_FILES[$key]['tmp_name'])) {
        if ($required) $error=$label.' is required.';
        return null;
    }
    if (($_FILES[$key]['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) { $error='Photo upload failed.'; return null; }
    if (($_FILES[$key]['size']??0)>5*1024*1024) { $error='Each photo must be smaller than 5 MB.'; return null; }
    if (!is_uploaded_file($_FILES[$key]['tmp_name'])) { $error='The photo upload is not valid.'; return null; }
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$key]['tmp_name']);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
    if (!$ext) { $error='Only JPG, PNG or WEBP photos allowed.'; return null; }
    $dir=__DIR__.'/uploads/leads'; if(!is_dir($dir)) mkdir($dir,0755,true);
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($_FILES[$key]['tmp_name'],$dir.'/'.$name)){ $error='The photo could not be saved.'; return null; }
    return 'uploads/leads/'.$name;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 require_csrf();
 $business=trim($_POST['business_name']??'');$category=trim($_POST['business_category']??'Other');if(!in_array($category,['Gym / Fitness','Salon / Beauty','Restaurant / Cafe','Retail Shop','Clinic / Healthcare','Education / Coaching','Office / Agency','Hotel','Automobile','Other'],true))$category='Other';$person=trim($_POST['person_name']??'');$mobile=preg_replace('/\s+/','',trim($_POST['mobile']??''));$mobileOk=(bool)preg_match('/^\d{7,15}$/',$mobile);$email=trim($_POST['email']??'');$address=trim($_POST['address']??'');$date=$_POST['followup_date']??'';$lat=$_POST['latitude']??'';$lng=$_POST['longitude']??'';$notes=trim($_POST['notes']??'');
 $placeType=($_POST['place_type']??'store')==='road'?'road':'store';
 $previous=find_previous_leads($pdo,$business,$address,$lat,$lng);$duplicate=$previous[0]??null;
 $latValid=$lat!==''&&is_numeric($lat)&&(float)$lat>=-90&&(float)$lat<=90;
 $lngValid=$lng!==''&&is_numeric($lng)&&(float)$lng>=-180&&(float)$lng<=180;
 if(!$business||!$person||!$mobile||!$address||!$date) $error='Please complete all required fields.';
 elseif($email!==''&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)) $error='Please enter a valid email address or leave it empty.';
 elseif(!$mobileOk) $error='The mobile number must contain digits only (7 to 15 digits), with no letters or symbols.';
 elseif(strlen($business)>180||strlen($person)>140||strlen($mobile)>30||strlen($address)>65535||strlen($notes)>65535) $error='One or more fields are too long.';
 elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d')) $error='Follow-up date must be today or in the future.';
 elseif(($lat!==''&&!$latValid)||($lng!==''&&!$lngValid)||($lat!==''&&$lng==='')||($lng!==''&&$lat==='')) $error='GPS coordinates are invalid.';
 else {
   // Step 1: the person's own photo (selfie). Step 2: photo of the store or road. Both are mandatory.
   $personPhoto=save_lead_upload('person_photo',true,$error,'Your photo');
   $placePhoto=null;
   if(!$error) $placePhoto=save_lead_upload('photo',true,$error,($placeType==='road'?'Road':'Store').' photo');
   if(!$error && $personPhoto && $placePhoto) {
     $ins=$pdo->prepare("INSERT INTO leads(business_name,business_category,person_name,mobile,email,address,latitude,longitude,photo_path,person_photo_path,place_type,followup_date,notes,seller_id,duplicate_of_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
     try {$ins->execute([$business,$category,$person,$mobile,$email!==''?$email:null,$address,$lat!==''?(float)$lat:null,$lng!==''?(float)$lng:null,$placePhoto,$personPhoto,$placeType,$date,$notes!==''?$notes:null,current_user_id(),$duplicate?(int)$duplicate['id']:null]);$newId=(int)$pdo->lastInsertId();user_log_write(current_user_id(),'LEAD CREATED | #'.$newId.' '.$business.' / '.$person.' | '.$mobile);header('Location: dashboard.php?saved=1');exit;}
     catch(PDOException $e){error_log('FieldPulse lead insert failed: '.$e->getMessage());$error='Lead could not be saved. Please try again.';}
   }
   if($error){ // do not leave orphan files behind when validation or insert fails
     foreach([$personPhoto??null,$placePhoto] as $f){ if($f) @unlink(__DIR__.'/'.$f); }
   }
 }
}
$page_title='New Lead · FieldPulse CRM';require 'includes/header.php';
$v=fn($k)=>h($_POST[$k]??$_GET[$k]??'');
$hasErr=$_SERVER['REQUEST_METHOD']==='POST'; ?>
<div class="row-between section"><div><span class="eyebrow dark-eyebrow">NEW ENTRY</span><h2 class="section-title">New Business Lead</h2><p class="muted small">Fill in the details first, then take the photos. GPS is captured automatically.</p></div><a class="btn btn-light" href="dashboard.php">← Dashboard</a></div>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
<?php if($duplicate):?><div class="panel dup-panel"><b>⚠ This business is already in the CRM at this place — a new record will still be saved</b>
<?php foreach($previous as $pv):?><p class="small"><b><?=h($pv['business_name'])?></b> · <?=h($pv['person_name'])?> · <?=h($pv['mobile'])?> <em>(<?=h($pv['reason'])?>)</em><br>Saved by <?=h($pv['seller_name'])?> on <?=h(date('d M Y',strtotime($pv['created_at'])))?> · <?=(int)$pv['followups']?> follow-up<?=(int)$pv['followups']===1?'':'s'?> so far<?=$pv['last_followup']?' · last on '.h(date('d M Y, h:i A',strtotime($pv['last_followup']))):''?></p><?php endforeach;?></div><?php endif;?>
<form method="post" enctype="multipart/form-data" id="leadForm" class="lead-flow"><input type="hidden" name="csrf_token" value="<?=h(csrf_token())?>">
<section class="panel flow-panel">
<ol class="stepper" id="stepper"><li class="is-active" data-step="1"><span>1</span><b>Details</b></li><li data-step="2"><span>2</span><b>Your photo</b></li><li data-step="3"><span>3</span><b>Store / Road</b></li></ol>

<div id="stepDetails">
<h2>1. Business &amp; Follow-up Details</h2>
<div class="grid-2">
<div class="field"><label for="business_name">Business Name *</label><input id="business_name" name="business_name" required placeholder="e.g. Gupta Hardware Store" value="<?=$v('business_name')?>"></div>
<div class="field"><label for="business_category">Business Category *</label><select id="business_category" name="business_category" required>
<option value="">Select category</option>
<?php foreach(['Gym / Fitness','Salon / Beauty','Restaurant / Cafe','Retail Shop','Clinic / Healthcare','Education / Coaching','Office / Agency','Hotel','Automobile','Other'] as $cat): ?>
<option value="<?=h($cat)?>" <?=($_POST['business_category']??$_GET['business_category']??'')===$cat?'selected':''?>><?=h($cat)?></option>
<?php endforeach; ?></select></div>
<div class="field"><label for="person_name">Person Name *</label><input id="person_name" name="person_name" required value="<?=$v('person_name')?>"></div>
<div class="field"><label for="mobile">Mobile Number *</label><input id="mobile" name="mobile" required type="tel" inputmode="numeric" pattern="[0-9]{7,15}" minlength="7" maxlength="15" autocomplete="tel-national" data-numeric placeholder="Digits only, e.g. 9876543210" title="Digits only (7 to 15)" value="<?=h(preg_replace('/\D/','',(string)($_POST['mobile']??'')))?>"><small class="num-hint" hidden>Digits only</small></div>
<div class="field"><label for="email">Email <span class="muted">(optional, needed to send email)</span></label><input id="email" name="email" type="email" maxlength="190" placeholder="name@example.com" value="<?=$v('email')?>"></div>
<div class="field"><label for="followup_date">Follow-up Date *</label><input id="followup_date" type="date" name="followup_date" required min="<?=date('Y-m-d')?>" value="<?=h($_POST['followup_date']??date('Y-m-d'))?>"></div>
</div>
<div class="status is-wait" id="gpsStatus">📍 Fetching your location automatically…</div>
<div class="field"><label for="address">Location Address *</label><textarea name="address" id="address" required data-auto="0" placeholder="The GPS address fills in automatically; you can edit it"><?=$v('address')?></textarea></div>
<div class="gps-coordinate-row"><span id="coords">GPS: Not captured</span><button type="button" class="btn btn-primary btn-sm" id="refreshGps">📍 Get location</button></div>
<input type="hidden" name="latitude" id="latitude" value="<?=h($_POST["latitude"]??$_GET["latitude"]??"")?>"><input type="hidden" name="longitude" id="longitude" value="<?=h($_POST["longitude"]??$_GET["longitude"]??"")?>">
<div class="field"><label for="notes">Notes / Conversation</label><textarea id="notes" name="notes" placeholder="What did the business owner say?"><?=$v('notes')?></textarea></div>

<div class="dup-live" id="dupBox" hidden></div>
<button type="button" class="btn btn-primary btn-block" id="nextBtn">Next: Take Photos →</button>
<p class="hint">Photos come next. You will take your own photo first, then a photo of the store or road.</p>
</div>

<div id="stepCamera" hidden>
<button type="button" class="btn btn-light btn-sm" id="backBtn">← Edit details</button>
<div class="cam-step is-active" id="step1">
<h2>2. Your Photo (Selfie)</h2><p class="muted small">Take a clear photo of yourself with the front camera. Your face must be visible.</p>
<div class="camera-box is-selfie"><video id="personVideo" autoplay playsinline muted hidden></video><img id="personPreview" alt="Your photo preview" hidden><div id="personPlaceholder" class="camera-placeholder"><span class="ph-ico">🤳</span>Selfie camera preview</div><canvas id="personCanvas" hidden></canvas><div class="shutter-flash"></div></div>
<input type="file" name="person_photo" id="personPhoto" accept="image/*" capture="user" hidden>
<div class="camera-actions"><button type="button" class="btn btn-primary" id="personOpen">Open Selfie Camera</button><button type="button" class="btn btn-green" id="personCapture" disabled>Capture Photo</button><button type="button" class="btn btn-light" id="personRetake" hidden>Retake</button></div>
<div class="cam-msg" id="personMsg" role="alert" hidden></div>
</div>

<div class="cam-step is-locked" id="step2">
<h2>3. Store or Road Photo</h2><p class="muted small" id="step2Hint">Take your own photo first. This camera opens right after.</p>
<div class="seg" role="radiogroup" aria-label="Photo type"><label><input type="radio" name="place_type" value="store" checked><span>🏪 Store / Shop</span></label><label><input type="radio" name="place_type" value="road"><span>🛣️ Road / Area</span></label></div>
<div class="camera-box"><video id="video" autoplay playsinline muted hidden></video><img id="preview" alt="Store or road photo preview" hidden><div id="cameraPlaceholder" class="camera-placeholder"><span class="ph-ico">🏪</span><span id="placeLabel">Store / Shop camera preview</span></div><canvas id="canvas" hidden></canvas><div class="shutter-flash"></div></div>
<input type="file" name="photo" id="photo" accept="image/*" capture="environment" hidden>
<div class="camera-actions"><button type="button" class="btn btn-primary" id="openCamera" disabled>Open Back Camera</button><button type="button" class="btn btn-green" id="capture" disabled>Capture Photo</button><button type="button" class="btn btn-light" id="retake" hidden>Retake</button></div>
<div class="cam-msg" id="camMsg" role="alert" hidden></div>
</div>

<button class="btn btn-primary btn-block" type="submit" id="saveBtn" disabled>Save Lead to CRM</button>
<p class="hint">Both photos are required: (1) your own photo, (2) the store or road. GPS depends on browser permission.</p>
</div>
</section>
</form>
<script>
(()=>{const p=sessionStorage.getItem('fx_card_person'),m=sessionStorage.getItem('fx_card_mobile');if(p){const e=document.getElementById('person_name');if(e&&!e.value)e.value=p;sessionStorage.removeItem('fx_card_person')}if(m){const e=document.getElementById('mobile');if(e&&!e.value)e.value=m;sessionStorage.removeItem('fx_card_mobile')}})();
</script><script src="assets/capture.js?v=9"></script><script src="assets/offline.js?v=2"></script>
<?php require 'includes/footer.php'; ?>
