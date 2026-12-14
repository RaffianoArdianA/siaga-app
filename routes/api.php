<?php
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Route,DB,Hash,RateLimiter};
use Symfony\Component\HttpKernel\Exception\HttpException;

function me(){ $u=auth()->user(); abort_unless($u->aktif,403,'Akun nonaktif'); return $u; }
function role(...$r){ abort_unless(in_array(me()->role,$r),403,'Tidak berhak'); }
function catat($aksi,$ref=null){ DB::table('logs')->insert(['user_id'=>auth()->id(),'aksi'=>$aksi,'ref'=>$ref,'waktu'=>now()]); }
function req($id,$status){ $r=DB::table('requests')->lockForUpdate()->find($id); abort_unless($r && $r->status===$status,422,"Status harus $status"); return $r; }
function ubah($id,$d){ DB::table('requests')->where('id',$id)->update($d); }
function cek($d,$rules){ return validator($d,$rules)->validate(); }

/* Aksi yang boleh dibuat saat luring */
function luring($type,$d){
  $u=me();
  if($type=='family'){ role('petugas','relawan');
    $v=cek($d,['nama_kk'=>'required','no_kk'=>'nullable|digits:16','jiwa'=>'required|integer|min:1','rentan'=>'nullable|string']);
    abort_if(!empty($v['no_kk']) && DB::table('families')->where('no_kk',$v['no_kk'])->exists(),422,'No. KK sudah terdaftar');
    DB::table('families')->insert($v+['posko_id'=>$u->posko_id]); catat('DAFTAR_KELUARGA');
  } elseif($type=='request'){ role('petugas');
    $v=cek($d,['item_id'=>'required|exists:items,id','qty'=>'required|integer|min:1','hari'=>'required|integer|between:1,7','alasan'=>'nullable|string']);
    $jiwa=DB::table('families')->where(['posko_id'=>$u->posko_id,'status'=>'AKTIF'])->sum('jiwa');
    abort_unless($jiwa>0,422,'Tidak ada pengungsi aktif');
    $usul=max(1,(int)ceil(DB::table('items')->find($v['item_id'])->standar*$jiwa*$v['hari']));
    abort_if(abs($v['qty']-$usul)/$usul>0.2 && empty($v['alasan']),422,"Usulan $usul. Selisih >20% wajib beralasan");
    $id=DB::table('requests')->insertGetId($v+['posko_id'=>$u->posko_id,'batas'=>now()->addDays(2)]); catat('AJUKAN',$id);
  } elseif($type=='ship'){ role('relawan'); $r=req($d['id']??0,'DIALOKASIKAN'); abort_unless($r->relawan_id==$u->id,403,'Bukan tugas Anda');
    ubah($r->id,['status'=>'DIKIRIM']); catat('KIRIM',$r->id);
  } elseif($type=='receive'){ role('petugas'); $r=req($d['id']??0,'DIKIRIM'); abort_unless($r->posko_id==$u->posko_id,403,'Bukan posko Anda');
    $n=(int)cek($d,['terima'=>"required|integer|between:0,$r->dialokasikan"])['terima'];
    $kurang=$n<$r->dialokasikan; abort_if($kurang && empty($d['catatan']),422,'Selisih wajib diberi keterangan');
    $sisa=$n;
    foreach(json_decode($r->alloc,true) as $a){ $x=min($sisa,$a['n']); $sisa-=$x;
      DB::table('batches')->where('id',$a['batch'])->update(['sisa'=>DB::raw("sisa-$x"),'dipesan'=>DB::raw('dipesan-'.(int)$a['n'])]); }
    ubah($r->id,['terima'=>$n,'catatan'=>$d['catatan']??null,'status'=>$kurang?'DITERIMA_SELISIH':'SELESAI']); catat('TERIMA',$r->id);
  } elseif($type=='pulang'){ role('petugas');
    DB::table('families')->where(['id'=>$d['id'],'posko_id'=>$u->posko_id])->update(['status'=>'KEMBALI']); catat('KEMBALI',$d['id']);
  } else abort(422,'Jenis tidak dikenal');
}

/* Aksi wajib daring */
function daring($a,$d){
  if($a=='verify'){ role('koor'); $r=req($d['id'],'DIAJUKAN'); abort_if($r->batas<now(),422,'Sudah kedaluwarsa');
    $setuju=$d['setuju']=='1'; $n=(int)($d['disetujui']??$r->qty);
    abort_if($setuju && ($n<1||$n>$r->qty),422,'Jumlah tidak valid');
    abort_if((!$setuju||$n<$r->qty) && empty($d['catatan']),422,'Alasan wajib diisi');
    ubah($r->id,['status'=>$setuju?'DIVERIFIKASI':'DITOLAK','disetujui'=>$setuju?$n:0,'catatan'=>$d['catatan']??null]); catat('VERIFIKASI',$r->id);
  } elseif($a=='alloc'){ role('koor'); $r=req($d['id'],'DIVERIFIKASI');
    abort_unless(User::where(['id'=>$d['relawan_id']??0,'role'=>'relawan','aktif'=>1])->exists(),422,'Pilih relawan');
    $butuh=$r->disetujui; $alloc=[];
    $bs=DB::table('batches')->where('item_id',$r->item_id)->where(fn($w)=>$w->whereNull('exp')->orWhere('exp','>=',today()))->orderByRaw('exp is null, exp, masuk')->lockForUpdate()->get();
    foreach($bs as $b){ $x=min($butuh,$b->sisa-$b->dipesan); if($x<1) continue;
      DB::table('batches')->where('id',$b->id)->increment('dipesan',$x); $alloc[]=['batch'=>$b->id,'n'=>$x]; $butuh-=$x; if(!$butuh) break; }
    $total=$r->disetujui-$butuh; abort_unless($total,422,'Stok kosong');
    if($total<$r->disetujui/2) catat('ESKALASI',$r->id);
    ubah($r->id,['status'=>'DIALOKASIKAN','dialokasikan'=>$total,'relawan_id'=>$d['relawan_id'],'alloc'=>json_encode($alloc)]); catat('ALOKASI',$r->id);
  } elseif($a=='resolve'){ role('koor'); $r=req($d['id'],'DITERIMA_SELISIH'); abort_if(empty($d['catatan']),422,'Catatan wajib');
    ubah($r->id,['status'=>'SELESAI','catatan'=>$d['catatan']]); catat('SELESAI_SELISIH',$r->id);
  } elseif($a=='stock'){ role('koor');
    DB::table('batches')->insert(cek($d,['item_id'=>'required|exists:items,id','sisa'=>'required|integer|min:1','exp'=>'nullable|date'])+['masuk'=>now()]); catat('STOK_MASUK',$d['item_id']);
  } elseif($a=='user'){ role('admin');
    $v=cek($d,['username'=>'required|alpha_dash|unique:users','password'=>'required|min:8','role'=>'required|in:petugas,relawan,koor,pimpinan,admin','posko_id'=>'nullable|required_if:role,petugas,relawan|exists:poskos,id']);
    User::create(['name'=>$v['username'],'email'=>$v['username'].'@demo.test','password'=>Hash::make($v['password'])]+$v); catat('BUAT_AKUN',$v['username']);
  } elseif($a=='toggle'){ role('admin'); abort_if($d['id']==auth()->id(),422,'Tidak bisa menonaktifkan diri');
    $u=User::findOrFail($d['id']); $u->update(['aktif'=>!$u->aktif]); $u->tokens()->delete(); catat('UBAH_AKUN',$u->id);
  } else abort(404);
}

Route::post('/login', function(Request $q){
  $k='login:'.$q->input('username').$q->ip();
  abort_if(RateLimiter::tooManyAttempts($k,5),429,'Terlalu banyak gagal, coba 15 menit lagi');
  $u=User::where('username',$q->input('username'))->where('aktif',1)->first();
  if(!$u||!Hash::check((string)$q->input('password'),$u->password)){ RateLimiter::hit($k,900); abort(401,'Username atau password salah'); }
  RateLimiter::clear($k);
  return ['token'=>$u->createToken('pwa',['*'],now()->addHours(72))->plainTextToken,'user'=>$u];
});

Route::middleware('auth:sanctum')->group(function(){
  Route::post('/sync', function(Request $q){
    return collect($q->input('ops',[]))->map(function($o){
      try{ DB::transaction(function() use($o){
          if(DB::table('ops')->where('id',$o['opId'])->exists()) return;
          luring($o['type'],$o['data']); DB::table('ops')->insert(['id'=>$o['opId']]); });
        return ['opId'=>$o['opId'],'ok'=>true];
      }catch(\Throwable $e){
        $m=$e instanceof HttpException||$e instanceof \Illuminate\Validation\ValidationException?$e->getMessage():'Gagal diproses';
        return ['opId'=>$o['opId'],'ok'=>false,'error'=>$m];
      }
    });
  });
  Route::post('/act/{a}', function($a,Request $q){ DB::transaction(fn()=>daring($a,$q->all())); return ['ok'=>true]; });
  Route::get('/data', function(){
    $u=me(); $r=$u->role;
    DB::table('requests')->where('status','DIAJUKAN')->where('batas','<',now())->update(['status'=>'KEDALUWARSA']);
    $rq=DB::table('requests'); $f=DB::table('families');
    if($r=='petugas'){ $rq->where('posko_id',$u->posko_id); $f->where('posko_id',$u->posko_id); }
    if($r=='relawan'){ $rq->where('relawan_id',$u->id); $f->where('posko_id',$u->posko_id); }
    return [
      'poskos'=>DB::table('poskos')->get(),
      'items'=>DB::table('items')->get()->map(function($i){ $i->stok=(int)DB::table('batches')->where('item_id',$i->id)->sum(DB::raw('sisa-dipesan')); return $i; }),
      'families'=>in_array($r,['admin','pimpinan'])?[]:$f->get(),
      'requests'=>$r=='admin'?[]:$rq->orderByDesc('id')->get(),
      'users'=>$r=='admin'?User::all():($r=='koor'?User::where(['role'=>'relawan','aktif'=>1])->get():[]),
      'rekap'=>DB::table('families')->where('status','AKTIF')->groupBy('posko_id')->selectRaw('posko_id, count(*) kk, sum(jiwa) jiwa')->get(),
      'logs'=>in_array($r,['admin','koor'])?DB::table('logs')->orderByDesc('id')->limit(15)->get():[],
    ];
  });
});
