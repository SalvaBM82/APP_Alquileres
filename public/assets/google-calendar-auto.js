(() => {
 'use strict';
 const meta=document.querySelector('meta[name="gc-auto-csrf"]');if(!meta)return;
 let busy=false,disabled=false,attempt=0,force=meta.dataset.pending==='1',refreshing=false,stale=false,submitting=false,retryAt=0;
 const isCalendar=location.pathname.split('/').pop()==='calendario.php';
 const fast=()=>isCalendar&&document.visibilityState==='visible';
 const options=[15,30,60,120,300,600,900];
 let seconds=options.includes(Number(meta.dataset.interval))?Number(meta.dataset.interval):15;
 const interval=()=>1000*(fast()?seconds:Math.max(60,seconds));

 const revision=document.querySelector('[data-gc-calendar-revision]');
 const safeToRefresh=()=>{
  if(document.visibilityState!=='visible'||submitting||document.querySelector('dialog[open],.modal-backdrop:not([hidden])'))return false;
  const focused=document.activeElement;
  if(focused&&focused.matches('input,textarea,select,[contenteditable="true"]'))return false;
  return !Array.from(document.querySelectorAll('input[type="month"]')).some(input=>input.value!==input.defaultValue);
 };
 function applyRefresh(){
  if(stale&&safeToRefresh()){submitting=true;location.reload();}
 }
 async function refreshCalendar(){
  if(!revision||refreshing||submitting||document.visibilityState==='hidden')return;
  refreshing=true;
  try{
   const res=await fetch(revision.dataset.gcRefreshUrl,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
   if(!res.ok||res.redirected)return;
   const data=await res.json();
   if(typeof data.revision==='string'){stale=data.revision!==revision.dataset.gcCalendarRevision;applyRefresh();}
  }catch(e){}finally{refreshing=false;}
 }
 document.addEventListener('submit',event=>{queueMicrotask(()=>{if(!event.defaultPrevented&&event.target.getAttribute('method')!=='dialog')submitting=true;});},true);
 document.addEventListener('close',()=>setTimeout(applyRefresh,0),true);
 document.addEventListener('focusout',()=>setTimeout(applyRefresh,0),true);

 function update(data){
  const status=document.querySelector('[data-gc-auto-status]'),last=document.querySelector('[data-gc-last-sync]'),error=document.querySelector('[data-gc-auto-error]');
  if(data.last_sync&&last)last.textContent=data.last_sync;
  if(error&&Object.prototype.hasOwnProperty.call(data,'last_error')){error.textContent=data.last_error||'';error.hidden=!data.last_error;}
  if(status){
   if(data.status==='synced'||data.status==='recent')status.textContent='Activa';
   else if(data.status==='retry')status.textContent='Reintentando automáticamente';
   else if(data.status==='disabled')status.textContent='Sin conexión activa';
  }
  if(error&&data.status==='retry'){error.textContent=data.message||'No se pudo sincronizar.';error.hidden=false;}
 }
 async function tick(returning=false){
  if(disabled||busy||submitting)return;
  if(!force&&Date.now()<retryAt)return;
  const minimum=interval();
  if(!force&&Date.now()-attempt<minimum){if(returning)await refreshCalendar();return;}
  busy=true;attempt=Date.now();force=false;
  try{
   const body=new URLSearchParams({action:'auto_sync',csrf:meta.content,interval:fast()?'calendar':'normal'});
   const res=await fetch('google_calendar.php',{method:'POST',credentials:'same-origin',cache:'no-store',body});
   if(res.redirected||res.status===403||res.status===419){disabled=true;return;}
   const data=await res.json();
   if(options.includes(Number(data.interval)))seconds=Number(data.interval);
   if(data.status==='disabled')disabled=true;
   if(data.ok){retryAt=0;}else{retryAt=Date.now()+60000;}
   update(data);
   if(data.ok&&data.status!=='disabled')await refreshCalendar();
  }catch(e){retryAt=Date.now()+60000;update({status:'retry'});}
  finally{attempt=Date.now();busy=false;}
 }
 tick();setInterval(()=>tick(),5000);
 document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'){applyRefresh();tick(true);}});
 window.addEventListener('focus',()=>tick(true));
})();
