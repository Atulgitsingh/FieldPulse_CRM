<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/leads.php';
require_once 'includes/activity.php';
require_login();
$id=(int)($_GET['id']??0);
$lead=load_accessible_lead($pdo,$id);
if(!$lead){http_response_code(404);exit('Lead not found or access denied.');}
$q=$pdo->prepare("SELECT a.id,a.activity_type,a.message_text,a.created_at,u.name actor,u.username
 FROM lead_activities a JOIN users u ON u.id=a.user_id WHERE a.lead_id=? ORDER BY a.created_at DESC,a.id DESC");
$q->execute([$id]);$history=$q->fetchAll();
$ownerQ=$pdo->prepare("SELECT name,username FROM users WHERE id=?");$ownerQ->execute([(int)$lead['seller_id']]);$leadOwner=$ownerQ->fetch() ?: ['name'=>'Unknown','username'=>''];
array_unshift($history,['id'=>0,'activity_type'=>'lead_created','message_text'=>$lead['notes']??'','created_at'=>$lead['created_at'],'actor'=>$leadOwner['name'],'username'=>$leadOwner['username']]);
usort($history,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']) ?: ((int)$b['id']<=>(int)$a['id']));
$counts=['follow_up'=>0,'call'=>0,'whatsapp'=>0,'email'=>0,'message'=>0,'note'=>0,'status_change'=>0];
foreach($history as $a){if(isset($counts[$a['activity_type']]))$counts[$a['activity_type']]++;}
$totalFollowups=$counts['follow_up']+$counts['call']+$counts['whatsapp']+$counts['email']+$counts['message'];
$last=$history[0]['created_at']??null;
$page_title='Lead History · FieldPulse CRM';require 'includes/header.php';
$back=is_admin()?'admin.php':'dashboard.php';
?>
<div class="row-between section">
 <div><span class="eyebrow dark-eyebrow">INDIVIDUAL LEAD HISTORY</span><h2 class="section-title"><?=h($lead['business_name'])?></h2><p class="muted small"><?=h($lead['person_name'])?> · <?=h($lead['mobile'])?></p></div>
 <a class="btn btn-light" href="<?=h($back)?>">← Back to dashboard</a>
</div>
<section class="panel lead-detail-overview">
 <div class="row-between"><div><span class="muted small">Follow-up date</span><h3><?=h(date('d M Y',strtotime($lead['followup_date'])))?></h3></div><span class="date-pill"><?=h(ucfirst(str_replace('_',' ',$lead['status'])))?></span></div>
 <p class="small">📍 <?=h($lead['address'])?></p>
 <p class="small muted">Lead created <?=h(date('d M Y, h:i A',strtotime($lead['created_at'])))?> · Owner: <?=h($leadOwner['name'])?></p>
 <?php if($last && $totalFollowups>0):?><p class="small muted">Last recorded follow-up: <?=h(date('d M Y, h:i A',strtotime($last)))?></p><?php else:?><p class="small muted">No follow-up activity has been recorded yet.</p><?php endif;?>
 <div class="lead-detail-actions"><a class="btn btn-green" href="compose.php?lead_id=<?=$id?>">✉ Send Message</a><a class="btn btn-light" href="track_call.php?lead_id=<?=$id?>">☎ Call</a></div>
</section>
<div class="stats lead-detail-stats">
 <div class="stat"><span>Total follow-up actions</span><strong><?=$totalFollowups?></strong></div>
 <div class="stat"><span>Calls</span><strong><?=$counts['call']?></strong></div>
 <div class="stat"><span>WhatsApp</span><strong><?=$counts['whatsapp']?></strong></div>
 <div class="stat"><span>Emails</span><strong><?=$counts['email']?></strong></div>
 <div class="stat"><span>Notes</span><strong><?=$counts['note']?></strong></div>
</div>
<section class="panel lead-history-panel">
 <div class="row-between"><div><span class="eyebrow dark-eyebrow">COMPLETE RECORD</span><h2>Activity Timeline</h2><p class="muted small">Every recorded action for this lead, newest first.</p></div><span class="optional-tag"><?=count($history)?> records</span></div>
 <?php if(!$history):?><div class="empty-state"><strong>No activity recorded yet</strong><p>Calls, messages, notes and follow-up actions will appear here.</p></div>
 <?php else:?><div class="lead-history-list">
 <?php foreach($history as $a):[$label,$icon,$cls]=activity_label($a['activity_type']);?>
 <article class="lead-history-entry">
  <span class="lhe-icon lhe-<?=h($cls)?>"><?=$icon?></span>
  <div class="lhe-content"><div class="row-between"><b><?=h($label)?></b><time><?=h(date('d M Y, h:i A',strtotime($a['created_at'])))?></time></div>
   <small class="muted">By <?=h($a['actor'])?> (@<?=h($a['username'])?>)</small>
   <?php if(trim((string)$a['message_text'])!==''):?><p><?=nl2br(h($a['message_text']))?></p><?php endif;?>
  </div>
 </article>
 <?php endforeach;?></div><?php endif;?>
</section>
<?php require 'includes/footer.php'; ?>
