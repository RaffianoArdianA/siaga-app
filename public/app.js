const $=s=>document.querySelector(s);
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>`&#${c.charCodeAt(0)};`);
let S=JSON.parse(localStorage.getItem('sesi')||'null'), D=null, pending=[], busy=false;

/* IndexedDB */
const idb=new Promise((ok,no)=>{const r=indexedDB.open('siaga',1);r.onupgradeneeded=()=>{r.result.createObjectStore('cache');r.result.createObjectStore('outbox',{keyPath:'opId'})};r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error)});
const db=async(s,m,f)=>{const d=await idb;return new Promise((ok,no)=>{const t=d.transaction(s,m),q=f(t.objectStore(s));t.oncomplete=()=>ok(q.result);t.onerror=()=>no(t.error)})};
const mine=async()=>(await db('outbox','readonly',s=>s.getAll())).filter(o=>o.user===S.user.id);

async function api(path,body){
  const r=await fetch('/api'+path,{method:body?'POST':'GET',headers:{Accept:'application/json','Content-Type':'application/json',...(S&&{Authorization:'Bearer '+S.token})},body:body&&JSON.stringify(body)});
  const j=await r.json();
  if(r.status===401&&S){keluar(true)}
  if(!r.ok) throw new Error(j.message||'Permintaan gagal');
  return j;
}
const say=(t,c='danger')=>$('#msg').innerHTML=t?`<div class="alert alert-${c}">${esc(t)}</div>`:'';
function keluar(paksa){
  if(!paksa&&pending.length) return say('Masih ada data belum terkirim. Sinkronkan dulu.');
  localStorage.removeItem('sesi'); if(!paksa) db('cache','readwrite',s=>s.delete(S.user.id)); S=D=null; render();
}
async function sync(){
  if(!S||busy) return; busy=true;
  try{
    pending=await mine();
    if(navigator.onLine){
      if(pending.length) for(const h of await api('/sync',{ops:pending})){
        const o=pending.find(x=>x.opId===h.opId);
        await db('outbox','readwrite',s=>h.ok?s.delete(h.opId):s.put({...o,error:h.error}));
      }
      D=await api('/data'); await db('cache','readwrite',s=>s.put(D,S.user.id));
    }
  }catch(e){ if(!(e instanceof TypeError)) say(e.message) }
  finally{ busy=false }
  if(!S) return;
  D=D||await db('cache','readonly',s=>s.get(S.user.id)); pending=await mine();
  if(!document.activeElement?.closest('form')) render(); else status();
}
async function queue(type,data){
  await db('outbox','readwrite',s=>s.put({opId:crypto.randomUUID(),user:S.user.id,type,data}));
  say('Tersimpan di perangkat'+(navigator.onLine?', sedang dikirim.':', dikirim saat daring.'),'success');
  document.activeElement.blur(); await sync();
}

/* Tampilan */
const inp=(n,l,a='')=>`<label class="col-sm-6">${l}<input class="form-control" name="${n}" ${a}></label>`;
const sel=(n,l,o)=>`<label class="col-sm-6">${l}<select class="form-select" name="${n}">${o.map(([v,t])=>`<option value="${v}">${esc(t)}</option>`).join('')}</select></label>`;
const form=(kind,name,fields,btn,hidden={})=>`<form class="row g-2 mb-2" data-${kind}="${name}">${Object.entries(hidden).map(([k,v])=>`<input type="hidden" name="${k}" value="${esc(v)}">`).join('')}${fields}<div class="col-12"><button class="btn btn-primary">${btn}</button></div></form>`;
const box=(t,b)=>`<section><h2 class="h5">${t}</h2>${b||'<p class="text-secondary mb-0">Belum ada data.</p>'}</section>`;
const nama=(list,id)=>D[list].find(x=>x.id==id)?.nama||'-';

function card(r){
  const role=S.user.role, st=r.status, h={id:r.id}; let act='';
  if(role==='koor'&&st==='DIAJUKAN') act=form('a','verify',inp('disetujui','Jumlah disetujui',`type="number" value="${r.qty}"`)+inp('catatan','Alasan (jika dikurangi/ditolak)')+sel('setuju','Keputusan',[[1,'Setujui'],[0,'Tolak']]),'Simpan keputusan',h);
  if(role==='koor'&&st==='DIVERIFIKASI') act=form('a','alloc',sel('relawan_id','Relawan',D.users.map(u=>[u.id,u.username])),'Alokasikan stok',h);
  if(role==='koor'&&st==='DITERIMA_SELISIH') act=form('a','resolve',inp('catatan','Tindak lanjut','required'),'Selesaikan selisih',h);
  if(role==='relawan'&&st==='DIALOKASIKAN') act=form('q','ship','','Tandai dikirim',h);
  if(role==='petugas'&&st==='DIKIRIM') act=form('q','receive',inp('terima','Jumlah diterima',`type="number" min="0" value="${r.dialokasikan}"`)+inp('catatan','Keterangan jika kurang'),'Konfirmasi penerimaan',h);
  return `<div class="border-bottom py-2"><b>REQ-${r.id}</b> ${esc(nama('items',r.item_id))} × ${r.qty} <span class="badge text-bg-secondary">${st}</span><div class="small">${esc(nama('poskos',r.posko_id))}, ${r.hari} hari. Dialokasikan: ${r.dialokasikan??'-'}, diterima: ${r.terima??'-'}<br>${esc(r.alasan)} ${esc(r.catatan)}</div>${act}</div>`;
}
function status(){
  $('#bar').innerHTML=S?`<span class="badge text-bg-${navigator.onLine?'success':'warning'}">${navigator.onLine?'Daring':'Luring'}</span> <span class="badge text-bg-light">${pending.length} antre</span> ${esc(S.user.username)} <button class="btn btn-sm btn-outline-light" onclick="keluar()">Keluar</button>`:'';
}
function render(){
  status();
  if(!S) return $('#app').innerHTML=box('Masuk',form('a','login',inp('username','Username','required')+inp('password','Password','type="password" required'),'Masuk'));
  if(!D) return $('#app').innerHTML='<p>Memuat data… Sambungkan internet untuk pertama kali.</p>';
  const role=S.user.role, items=D.items.map(i=>[i.id,`${i.nama} (tersedia ${i.stok} ${i.satuan})`]); let h='';
  if(pending.length) h+=box('Belum terkirim',pending.map(o=>`<div>${o.type}: ${esc(o.error||'menunggu')} ${o.error?`<button class="btn btn-sm btn-link" data-del="${o.opId}">Hapus</button>`:''}</div>`).join(''));
  if(role==='petugas') h+=box('Ajukan permintaan',form('q','request',sel('item_id','Barang',items)+inp('qty','Jumlah','type="number" min="1" required')+inp('hari','Untuk berapa hari','type="number" min="1" max="7" value="1"')+inp('alasan','Alasan (wajib jika beda >20% dari usulan)'),'Kirim permintaan'));
  if(['petugas','relawan'].includes(role)) h+=box('Daftarkan keluarga',form('q','family',inp('nama_kk','Nama kepala keluarga','required')+inp('no_kk','No. KK (16 digit, boleh kosong)')+inp('jiwa','Jumlah jiwa','type="number" min="1" required')+inp('rentan','Kelompok rentan'),'Simpan keluarga'));
  if(role!=='admin') h+=box(role==='relawan'?'Tugas antar':'Permintaan',D.requests.map(card).join(''));
  if(['petugas','relawan','koor'].includes(role)) h+=box('Keluarga pengungsi',D.families.map(f=>`<div class="border-bottom py-1">${esc(f.nama_kk)}, ${f.jiwa} jiwa ${esc(f.rentan)} <span class="badge text-bg-light">${f.status}</span>${role==='petugas'&&f.status==='AKTIF'?`<form class="d-inline" data-q="pulang"><input type="hidden" name="id" value="${f.id}"><button class="btn btn-sm btn-link">Sudah kembali</button></form>`:''}</div>`).join(''));
  if(role==='koor') h+=box('Stok masuk',form('a','stock',sel('item_id','Barang',items)+inp('sisa','Jumlah','type="number" min="1" required')+inp('exp','Kedaluwarsa','type="date"'),'Tambah stok'));
  if(['koor','pimpinan'].includes(role)) h+=box('Rekap',D.rekap.map(x=>`<div>${esc(nama('poskos',x.posko_id))}: ${x.kk} KK, ${x.jiwa} jiwa</div>`).join('')+D.items.map(i=>`<div>${esc(i.nama)}: ${i.stok} ${i.satuan}</div>`).join('')+'<button class="btn btn-primary mt-2" data-csv>Unduh CSV</button>');
  if(role==='admin') h+=box('Buat akun',form('a','user',inp('username','Username','required')+inp('password','Password (min. 8)','type="password" required')+sel('role','Peran',['petugas','relawan','koor','pimpinan','admin'].map(x=>[x,x]))+sel('posko_id','Posko (petugas/relawan)',[['','-'],...D.poskos.map(p=>[p.id,p.nama])]),'Buat akun'))
    +box('Akun',D.users.map(u=>`<form data-a="toggle" class="border-bottom py-1"><input type="hidden" name="id" value="${u.id}">${esc(u.username)} (${u.role}) <button class="btn btn-sm btn-link">${u.aktif?'Nonaktifkan':'Aktifkan'}</button></form>`).join(''));
  if(['admin','koor'].includes(role)) h+=box('Log aktivitas',D.logs.map(l=>`<div class="small">${l.waktu} user ${l.user_id} ${l.aksi} ${esc(l.ref)}</div>`).join(''));
  $('#app').innerHTML=h;
}

document.addEventListener('submit',async e=>{
  e.preventDefault(); const f=e.target, d=Object.fromEntries(new FormData(f));
  try{
    if(f.dataset.q) return await queue(f.dataset.q,d);
    if(!navigator.onLine) return say('Aksi ini butuh koneksi internet.');
    if(f.dataset.a==='login'){ S=await api('/login',d); localStorage.setItem('sesi',JSON.stringify(S)); }
    else await api('/act/'+f.dataset.a,d);
    say(''); document.activeElement.blur(); await sync();
  }catch(x){ say(x instanceof TypeError?'Server tidak terjangkau.':x.message) }
});
document.addEventListener('click',async e=>{
  if(e.target.dataset.del){ await db('outbox','readwrite',s=>s.delete(e.target.dataset.del)); sync(); }
  if('csv' in e.target.dataset){
    const rows=[['id','posko','barang','diminta','diterima','status'],...D.requests.map(r=>[r.id,nama('poskos',r.posko_id),nama('items',r.item_id),r.qty,r.terima??'',r.status])];
    const a=document.createElement('a'); a.href=URL.createObjectURL(new Blob([rows.map(r=>r.join(',')).join('\n')],{type:'text/csv'})); a.download='rekap.csv'; a.click();
  }
});
addEventListener('online',sync); addEventListener('offline',status); setInterval(sync,15000);
if('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js');
render(); sync();
