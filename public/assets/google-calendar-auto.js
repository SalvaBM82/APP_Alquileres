(() => {
 'use strict';
 const meta=document.querySelector('meta[name="gc-auto-csrf"]');if(!meta)return;
 let busy=false,disabled=false,attempt=0,force=meta.dataset.pending==='1';
 function update(data){
  const status=document.querySelector('[data-gc-auto-status]'),last=document.querySelector('[data-gc-last-sync]'),error=document.querySelector('[data-gc-auto-error]');
  if(data.last_sync&&last)last.textContent=data.last_sync;
  if(error&&Object.prototype.hasOwnProperty.call(data,'last_error')){error.textContent=data.last_error||'';error.hidden=!data.last_error;}
  if(status){
   if(data.status==='synced'||data.status==='recent')status.textContent='Activa · comprobación cada minuto';
   else if(data.status==='retry')status.textContent='Reintentando automáticamente';
   else if(data.status==='disabled')status.textContent='Sin conexión activa';
  }
  if(error&&data.status==='retry'){error.textContent=data.message||'No se pudo sincronizar.';error.hidden=false;}
 }
 async function tick(){
  if(disabled||busy||document.visibilityState==='hidden')return;
  if(!force&&Date.now()-attempt<55000)return;
  busy=true;attempt=Date.now();force=false;
  try{
   const body=new URLSearchParams({action:'auto_sync',csrf:meta.content});
   const res=await fetch('google_calendar.php',{method:'POST',credentials:'same-origin',cache:'no-store',body});
   if(res.redirected||res.status===403||res.status===419){disabled=true;return;}
   const data=await res.json();
   if(data.status==='disabled')disabled=true;
   update(data);
  }catch(e){update({status:'retry'});}
  finally{busy=false;}
 }
 tick();setInterval(tick,60000);
 document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')tick();});
})();
