const C='siaga-v1';
const SHELL=['app.html','app.js','manifest.json','icon.svg','https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'];
self.addEventListener('install',e=>e.waitUntil(caches.open(C).then(c=>c.addAll(SHELL)).then(()=>self.skipWaiting())));
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x!==C).map(x=>caches.delete(x)))).then(()=>clients.claim())));
self.addEventListener('fetch',e=>{
  if(e.request.method!=='GET'||new URL(e.request.url).pathname.startsWith('/api')) return;
  e.respondWith(fetch(e.request).then(r=>{ if(r.ok){const k=r.clone();caches.open(C).then(c=>c.put(e.request,k))} return r }).catch(()=>caches.match(e.request)));
});
