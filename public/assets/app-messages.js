(() => {
 'use strict';
 let active=null;
 const approved=new WeakSet();
 function showMessage(message,{confirm=false,danger=false,buttonText='Confirmar'}={}){
  if(active)return Promise.resolve(false);
  return new Promise(resolve=>{
   const focusBefore=document.activeElement;
   const dialog=document.createElement('dialog');
   dialog.className='app-message-dialog';
   dialog.setAttribute('aria-labelledby','app-message-title');
   dialog.setAttribute('aria-describedby','app-message-text');
   dialog.innerHTML='<div class="app-message-heading"><span class="app-message-symbol" aria-hidden="true"></span><h2 id="app-message-title"></h2></div><p id="app-message-text"></p><form method="dialog" class="app-message-actions"><button type="submit" class="btn outline" value="cancel" autofocus>Cancelar</button><button type="submit" class="btn primary" value="accept"></button></form>';
   const title=dialog.querySelector('h2'),symbol=dialog.querySelector('.app-message-symbol'),text=dialog.querySelector('p'),cancel=dialog.querySelector('[value=cancel]'),accept=dialog.querySelector('[value=accept]');
   title.textContent=danger?'Confirmar eliminación':(confirm?'Confirmar acción':'Aviso');
   symbol.textContent=danger?'!':(confirm?'?':'i');
   if(danger)dialog.classList.add('app-message-danger');
   text.textContent=String(message);
   accept.textContent=confirm?buttonText:'Entendido';
   if(danger)accept.className='btn danger';
   if(!confirm){cancel.hidden=true;cancel.removeAttribute('autofocus');accept.setAttribute('autofocus','');}
   active=dialog;
   document.body.append(dialog);
   dialog.addEventListener('close',()=>{
    const accepted=dialog.returnValue==='accept';
    dialog.remove();active=null;
    if(focusBefore instanceof HTMLElement&&focusBefore.isConnected)focusBefore.focus({preventScroll:true});
    resolve(accepted);
   },{once:true});
   try{dialog.showModal();(confirm?cancel:accept).focus({preventScroll:true});}
   catch(e){
    dialog.remove();active=null;
    // Keep a safe confirmation if the browser cannot open an HTML dialog.
    if(confirm)resolve(window.confirm(String(message)));
    else{window.alert(String(message));resolve(true);}
   }
  });
 }
 window.appNotice=message=>showMessage(message);
 document.addEventListener('submit',event=>{
  const form=event.target;
  if(!(form instanceof HTMLFormElement)||!form.hasAttribute('data-app-confirm')||approved.has(form))return;
  event.preventDefault();
  // Do not run submit handlers until the user actually approves.
  event.stopImmediatePropagation();
  const submitter=event.submitter;
  const message=form.dataset.appConfirm;
  const danger=/^¿(?:Eliminar|Borrar)\b/i.test(message);
  const buttonText=danger?'Eliminar':'Confirmar';
  showMessage(message,{confirm:true,danger,buttonText}).then(ok=>{
   if(!ok||!form.isConnected)return;
   if(submitter&&(!submitter.isConnected||submitter.form!==form||submitter.disabled))return;
   approved.add(form);
   try{if(submitter)form.requestSubmit(submitter);else form.requestSubmit();}
   finally{approved.delete(form);}
  });
 },true);
})();
