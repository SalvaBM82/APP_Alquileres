/* Network-only. Never store authenticated content, downloads or submitted data. */
'use strict';
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));
self.addEventListener('fetch',event=>{
    const request=event.request;
    if(request.method!=='GET'||request.mode!=='navigate'||new URL(request.url).origin!==self.location.origin)return;
    event.respondWith(fetch(request,{cache:'no-store'}).catch(()=>new Response(
        '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>APP Alquileres · Sin conexión</title><style>body{font:16px system-ui;background:#111827;color:#e7edf7;margin:0;padding:24px;min-height:80vh;display:grid;place-items:center}main{max-width:390px}a{display:inline-block;background:#2859a6;color:white;padding:13px 20px;border-radius:10px;text-decoration:none}</style><main><h1>Sin conexión</h1><p>APP Alquileres necesita conectarse al servidor para consultar y guardar tus datos. Comprueba tu conexión e inténtalo de nuevo.</p><a href="'+new URL('index.php?page=dashboard',self.registration.scope).href+'">Volver a intentar</a></main></html>',
        {status:503,headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store','Content-Security-Policy':"default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'"}}
    )));
});
