(function(){
 const DB='fieldpulse-offline-v1', STORE='pending-leads';
 function openDB(){return new Promise((resolve,reject)=>{const r=indexedDB.open(DB,1);r.onupgradeneeded=()=>{if(!r.result.objectStoreNames.contains(STORE))r.result.createObjectStore(STORE,{keyPath:'ref'});};r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);});}
 async function all(){const db=await openDB();return new Promise((res,rej)=>{const r=db.transaction(STORE).objectStore(STORE).getAll();r.onsuccess=()=>res(r.result||[]);r.onerror=()=>rej(r.error);});}
 async function put(item){const db=await openDB();return new Promise((res,rej)=>{const r=db.transaction(STORE,'readwrite').objectStore(STORE).put(item);r.onsuccess=()=>res();r.onerror=()=>rej(r.error);});}
 async function del(ref){const db=await openDB();return new Promise((res,rej)=>{const r=db.transaction(STORE,'readwrite').objectStore(STORE).delete(ref);r.onsuccess=()=>res();r.onerror=()=>rej(r.error);});}
 const csrf=document.querySelector('input[name="csrf_token"]')?.value||document.getElementById('offlineCsrf')?.value||'';
 const form=document.getElementById('leadForm');
 let banner=document.getElementById('offlineStatus');
 if(!banner){banner=document.createElement('div');banner.id='offlineStatus';banner.className='offline-status';form?.before(banner);}
 function status(msg,kind){banner.textContent=msg;banner.className='offline-status '+(kind||'');banner.hidden=!msg;}
 async function refreshCount(){try{const n=(await all()).length;if(n)status('☁ '+n+' lead'+(n===1?'':'s')+' saved on this device · waiting to sync', 'pending');else if(!navigator.onLine)status('◉ Offline mode · your new lead will be saved on this device', 'offline');else status('✓ All offline records are synced', 'online');}catch(e){status('Offline storage is unavailable in this browser.','error');}}
 async function sync(){
  if(!navigator.onLine)return refreshCount();
  let items;try{items=await all();}catch(e){return;}
  for(const item of items){
   const fd=new FormData();Object.entries(item.fields).forEach(([k,v])=>fd.append(k,v??''));
   fd.append('offline_ref',item.ref);fd.append('csrf_token',csrf);
   if(item.person_photo)fd.append('person_photo',item.person_photo,item.person_name||'selfie.jpg');
   if(item.photo)fd.append('photo',item.photo,item.photo_name||'place.jpg');
   try{const r=await fetch('offline_sync.php',{method:'POST',body:fd,credentials:'same-origin'});const j=await r.json();if(!r.ok||!j.ok){status('Sync paused: '+(j.error||'Please retry later. Your data is safe on this device.'),'error');return;}await del(item.ref);}
   catch(e){status('Internet is unstable. Saved records will sync automatically when connection returns.','pending');return;}
  }
  await refreshCount();
 }
 if(form){
  form.addEventListener('submit',async e=>{
   if(!form.reportValidity())return;
   e.preventDefault();
   const btn=document.getElementById('saveBtn');if(btn){btn.disabled=true;btn.textContent='Saving…';}
   const fd=new FormData(form), fields={};
   for(const [k,v] of fd.entries())if(typeof v==='string'&&k!=='csrf_token')fields[k]=v;
   const selfie=fd.get('person_photo'), place=fd.get('photo');
   const ref='fp_'+Date.now()+'_'+Math.random().toString(36).slice(2,12);
   const queue=async()=>{
    if(!selfie?.size||!place?.size){status('Please capture both photos before saving offline.','error');if(btn){btn.disabled=false;btn.textContent='Save Lead to CRM';}return;}
    try{await put({ref,fields,person_photo:selfie,photo:place,person_name:selfie.name,photo_name:place.name,created:Date.now()});status('✓ Lead safely saved on this device. It will sync automatically when internet returns.','pending');form.reset();window.scrollTo({top:0,behavior:'smooth'});if(btn){btn.disabled=false;btn.textContent='Save Lead to CRM';}refreshCount();}
    catch(err){status('Could not save offline data. Please keep this page open and retry.','error');if(btn){btn.disabled=false;btn.textContent='Save Lead to CRM';}}
   };
   if(!navigator.onLine){await queue();return;}
   try{
    const r=await fetch(form.action||location.href,{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
    if(r.redirected){location.href=r.url;return;}
    const html=await r.text();
    if(r.ok && /Lead saved|dashboard/i.test(html)){location.href='dashboard.php?saved=1';return;}
    document.open();document.write(html);document.close();
   }catch(err){await queue();}
  });
 }
 window.addEventListener('online',sync);window.addEventListener('offline',refreshCount);
 refreshCount();sync();window.setInterval(sync,30000);
 if('serviceWorker' in navigator)navigator.serviceWorker.register('service-worker.js').catch(()=>{});
})();