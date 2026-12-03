(() => {
    'use strict';
    let installPrompt=null;
    const standalone=()=>window.matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
    const update=()=>{
        document.querySelectorAll('[data-app-install]').forEach(button=>{button.hidden=standalone();});
        document.querySelectorAll('[data-app-install-status]').forEach(el=>{
            el.textContent=standalone()?'APP Alquileres está abierta como aplicación instalada.':!window.isSecureContext?'La instalación necesita HTTPS o localhost. Puedes seguir utilizando la web.':installPrompt?'Instala APP Alquileres en este dispositivo.':'Android/Chrome: menú del navegador → Instalar aplicación. iPhone/iPad: Safari → Compartir → Añadir a pantalla de inicio. La opción depende del navegador.';
        });
    };
    window.addEventListener('beforeinstallprompt',event=>{event.preventDefault();installPrompt=event;update();});
    window.addEventListener('appinstalled',()=>{installPrompt=null;update();});
    const init=()=>{
        update();
        document.querySelectorAll('[data-app-install]').forEach(button=>button.addEventListener('click',async()=>{
            if(!installPrompt){const status=document.querySelector('[data-app-install-status]');if(status)status.scrollIntoView({block:'nearest'});return;}
            const prompt=installPrompt;installPrompt=null;
            try{await prompt.prompt();await prompt.userChoice;}catch(e){}update();
        }));
        if(window.isSecureContext&&'serviceWorker' in navigator){
            navigator.serviceWorker.register('sw.js',{scope:'./',updateViaCache:'none'}).catch(()=>{});
        }
        // Local preview, without uploading or replacing the stored photo until save.
        document.querySelectorAll('[data-photo-editor]').forEach(editor=>{
            const input=editor.querySelector('input[type=file]'),avatar=editor.querySelector('.person-avatar'),remove=editor.querySelector('[name=quitar_foto]');
            if(!input||!avatar)return;
            const original=avatar.cloneNode(true);let preview=null;
            const reset=()=>{if(preview){URL.revokeObjectURL(preview);preview=null;}avatar.replaceChildren(...Array.from(original.childNodes).map(n=>n.cloneNode(true)));};
            input.addEventListener('change',()=>{reset();if(!input.files.length)return;if(remove)remove.checked=false;const file=input.files[0];if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024)return;preview=URL.createObjectURL(file);const img=document.createElement('img');img.alt='';img.src=preview;img.addEventListener('error',reset,{once:true});avatar.replaceChildren(img);});
            if(remove)remove.addEventListener('change',()=>{if(remove.checked){input.value='';reset();avatar.textContent='—';}else reset();});
        });
        // Enhance simple flat lists only. Keep the original cells, forms and handlers.
        const page=location.pathname.split('/').pop(),section=new URLSearchParams(location.search).get('page')||'dashboard';
        const allowed=['propietarios.php','documentos.php','incidencias.php','recibos.php','gastos_inmueble.php','recurrentes.php','cobros.php','calendario.php','categorias.php','contratos.php','devoluciones.php','ubicaciones.php'];
        if(!allowed.includes(page)&&!((page==='index.php'||page==='')&&['inquilinos','cargos','ingresos','fianzas','usuarios'].includes(section)))return;
        for(const table of document.querySelectorAll('.content .table-wrap > table')){
            if(table.closest('.mobile-wide-table,dialog,.modal-backdrop,#manual-payment-table'))continue;
            const head=table.tHead,bodies=Array.from(table.tBodies);
            if(!head||head.rows.length!==1||bodies.length!==1)continue;
            const cells=Array.from(head.rows[0].cells),rows=Array.from(bodies[0].rows);
            if(cells.length<2||cells.length>9||cells.some(c=>c.colSpan!==1||c.rowSpan!==1)||!rows.length||rows.some(r=>r.cells.length!==cells.length||Array.from(r.cells).some(c=>c.rowSpan!==1||c.colSpan!==1)))continue;
            const labels=cells.map(c=>c.textContent.trim()||(c.querySelector('input[type=checkbox]')?'Seleccionar':'Acciones'));
            table.classList.add('app-mobile-cards');table.setAttribute('role','table');
            head.setAttribute('role','rowgroup');head.rows[0].setAttribute('role','row');cells.forEach(c=>c.setAttribute('role','columnheader'));
            bodies[0].setAttribute('role','rowgroup');
            for(const row of rows){row.setAttribute('role','row');Array.from(row.cells).forEach((cell,i)=>{cell.dataset.mobileLabel=labels[i];cell.setAttribute('role','cell');});}
            if(head.querySelector('input,button,select,a'))table.classList.add('mobile-cards-interactive-head');
        }
    };
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
