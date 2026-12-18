<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/leads.php'; require_login();
$lead=load_accessible_lead($pdo,(int)($_GET['lead_id']??0));
if(!$lead || empty($lead['latitude']) || empty($lead['longitude'])){http_response_code(404);exit('Lead or GPS location not found.');}
$category=(string)($lead['business_category']??'Other');$uid=current_user_id();
$q=$pdo->prepare("SELECT business_name,latitude,longitude FROM leads WHERE seller_id=? AND latitude IS NOT NULL AND longitude IS NOT NULL");$q->execute([$uid]);$existing=$q->fetchAll(PDO::FETCH_ASSOC);
$page_title='Business Radar · FieldPulse CRM';require 'includes/header.php';
?>
<div class="row-between section"><div><span class="eyebrow dark-eyebrow">BUSINESS RADAR</span><h2 class="section-title">Find similar businesses nearby</h2><p class="muted small">Based on <?=h($lead['business_name'])?> · <?=h($category)?> · <?=h($lead['address'])?></p></div><a class="btn btn-light" href="lead_details.php?id=<?=(int)$lead['id']?>">← Back to lead</a></div>
<section class="panel radar-panel">
 <div class="radar-controls">
  <label>Business category <select id="radarCategory"><?php foreach(['Gym / Fitness','Salon / Beauty','Restaurant / Cafe','Retail Shop','Clinic / Healthcare','Education / Coaching','Office / Agency','Hotel','Automobile','Other'] as $cat):?><option value="<?=h($cat)?>" <?=$category===$cat?'selected':''?>><?=h($cat)?></option><?php endforeach;?></select></label>
  <label>Search radius <select id="radarRadius"><option value="500">500 metres</option><option value="1000" selected>1 kilometre</option><option value="2000">2 kilometres</option><option value="5000">5 kilometres</option></select></label>
  <button class="btn btn-primary" id="radarSearch" type="button">Search nearby</button>
 </div>
 <div id="radarStatus" class="alert" role="status">Ready to discover nearby businesses. Internet is required for live search.</div>
 <div id="radarMap" class="radar-map"></div>
 <div class="row-between" style="margin:18px 0 10px"><h3>Discovered prospects</h3><b id="radarCount">0 results</b></div>
 <div id="radarResults" class="radar-results"><p class="muted">Press Search nearby to find businesses in this category.</p></div>
</section>
<script>
(()=>{
 const center={lat:<?=json_encode((float)$lead['latitude'])?>,lon:<?=json_encode((float)$lead['longitude'])?>};
 const leadName=<?=json_encode($lead['business_name'])?>;
 const existing=<?=json_encode($existing,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const $=id=>document.getElementById(id),esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const rad=x=>x*Math.PI/180,dist=(a,b)=>{const d1=rad(b.lat-a.lat),d2=rad(b.lon-a.lon),v=Math.sin(d1/2)**2+Math.cos(rad(a.lat))*Math.cos(rad(b.lat))*Math.sin(d2/2)**2;return 6371000*2*Math.atan2(Math.sqrt(v),Math.sqrt(1-v));};
 const status=(m,k='')=>{$('radarStatus').textContent=m;$('radarStatus').className='alert '+k;};
 let map=null,layer=null;
 function initMap(){if(!window.L)return;map=L.map('radarMap').setView([center.lat,center.lon],15);L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© OpenStreetMap'}).addTo(map);layer=L.layerGroup().addTo(map);L.marker([center.lat,center.lon]).addTo(layer).bindPopup('Visited: '+leadName);}
 function queryFor(cat,r){
  const base='nwr(around:'+r+','+center.lat+','+center.lon+')';
  const tags={
   'Gym / Fitness':base+'["leisure"~"fitness_centre|sports_centre|gym"];',
   'Salon / Beauty':base+'["shop"~"beauty|hairdresser"];'+base+'["beauty"];',
   'Restaurant / Cafe':base+'["amenity"~"restaurant|cafe|fast_food"];',
   'Retail Shop':base+'["shop"];',
   'Clinic / Healthcare':base+'["amenity"~"clinic|doctors|dentist|hospital"];',
   'Education / Coaching':base+'["amenity"~"school|college|university|language_school"];',
   'Office / Agency':base+'["office"];',
   'Hotel':base+'["tourism"~"hotel|guest_house|hostel"];',
   'Automobile':base+'["shop"~"car|car_repair|motorcycle"];'+base+'["amenity"="car_repair"];',
   'Other':base+'["shop"];'+base+'["amenity"~"restaurant|cafe|clinic|school"];'
  };
  return '[out:json][timeout:25];('+ (tags[cat]||tags.Other) +');out center tags;';
 }
 function saved(x){
  const name=(x.tags.name||'').trim().toLowerCase();
  return existing.some(e=>(name&&e.business_name.trim().toLowerCase()===name)||(e.latitude&&e.longitude&&dist({lat:+e.latitude,lon:+e.longitude},{lat:x.lat,lon:x.lon})<35));
 }
 function createUrl(x){
  const address=[x.tags['addr:street'],x.tags['addr:suburb'],x.tags['addr:city']].filter(Boolean).join(', ');
  return 'add_lead.php?'+new URLSearchParams({business_name:x.tags.name||'',business_category:$('radarCategory').value,address,latitude:x.lat,longitude:x.lon}).toString();
 }
 function render(rows){
  $('radarCount').textContent=rows.length+' results';
  $('radarResults').innerHTML=rows.length?rows.map(x=>{
   const name=x.tags.name||x.tags.brand||x.tags.operator||'Unnamed business',metres=Math.round(dist(center,x)),addr=[x.tags['addr:street'],x.tags['addr:suburb'],x.tags['addr:city']].filter(Boolean).join(', ');
   return '<article class="radar-result"><div class="radar-result-main"><b>'+esc(name)+'</b><small>'+esc(addr||x.tags.amenity||x.tags.shop||x.tags.leisure||'Nearby business')+' · '+metres+' m away</small></div>'+(saved(x)?'<span class="radar-saved">Already in CRM</span>':'<a class="btn btn-primary btn-sm" href="'+esc(createUrl(x))+'">Create lead</a>')+'<a class="radar-map-link" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat='+x.lat+'&mlon='+x.lon+'#map=18/'+x.lat+'/'+x.lon+'">Map</a></article>';
  }).join(''):'<p class="muted">No matching businesses found. Try a larger radius or another category.</p>';
  if(layer){layer.clearLayers();L.marker([center.lat,center.lon]).addTo(layer).bindPopup('Visited: '+leadName);rows.forEach(x=>L.marker([x.lat,x.lon]).addTo(layer).bindPopup(esc(x.tags.name||'Nearby business')));if(rows.length)map.fitBounds(layer.getBounds().pad(.15));}
 }
 async function search(){
  if(!navigator.onLine){status('You are offline. Business discovery needs internet; saved leads remain available.','error');return;}
  const r=+$('radarRadius').value,query=queryFor($('radarCategory').value,r);
  $('radarSearch').disabled=true;status('Searching OpenStreetMap business data…');
  try{
   let response=null;
   for(const endpoint of ['https://overpass-api.de/api/interpreter','https://overpass.kumi.systems/api/interpreter']){
    try{response=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:'data='+encodeURIComponent(query)});if(response.ok)break;}catch(_){}
   }
   if(!response||!response.ok)throw new Error('Business search provider is busy. Please try again shortly.');
   const data=await response.json(),seen=new Set(),rows=[];
   for(const el of data.elements||[]){const lat=el.lat??el.center?.lat,lon=el.lon??el.center?.lon;if(!Number.isFinite(lat)||!Number.isFinite(lon))continue;const key=(el.tags?.name||'')+'|'+lat.toFixed(4)+'|'+lon.toFixed(4);if(seen.has(key))continue;seen.add(key);rows.push({lat,lon,tags:el.tags||{}});}
   rows.sort((a,b)=>dist(center,a)-dist(center,b));render(rows);status(rows.length+' nearby businesses found. Verify details before creating a lead.','success');
  }catch(e){status(e.message||'Could not search businesses.','error');}finally{$('radarSearch').disabled=false;}
 }
 const link=document.createElement('link');link.rel='stylesheet';link.href='https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';document.head.appendChild(link);
 const sc=document.createElement('script');sc.src='https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';sc.onload=()=>{initMap();search();};document.head.appendChild(sc);
 $('radarSearch').addEventListener('click',search);
})();
</script>
<?php require 'includes/footer.php'; ?>
