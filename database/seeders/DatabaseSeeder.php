<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB,Hash};
class DatabaseSeeder extends Seeder {
  public function run(): void {
    foreach(['Posko Balai Desa','Posko SDN 2','Posko Masjid Agung'] as $n) DB::table('poskos')->insert(['nama'=>$n]);
    foreach([['petugas1','petugas',1],['petugas2','petugas',2],['relawan1','relawan',1],['relawan2','relawan',2],['koor1','koor',null],['koor2','koor',null],['admin','admin',null],['pimpinan','pimpinan',null]] as [$u,$r,$p])
      DB::table('users')->insert(['name'=>ucfirst($u),'email'=>"$u@demo.test",'username'=>$u,'role'=>$r,'posko_id'=>$p,'password'=>Hash::make('password123')]);
    foreach([[1,'Slamet Riyadi',4,'balita'],[1,'Sri Wahyuni',3,'lansia'],[1,'Agus Santoso',5,null],[2,'Dewi Lestari',2,'ibu hamil'],[2,'Bambang Hadi',6,'disabilitas'],[3,'Siti Aminah',4,'balita']] as $i=>[$p,$n,$j,$v])
      DB::table('families')->insert(['posko_id'=>$p,'nama_kk'=>$n,'no_kk'=>'000000000000000'.($i+1),'jiwa'=>$j,'rentan'=>$v]);
    foreach([['Aqua galon','galon',0.1],['Beras','kg',0.4],['Mie instan','bungkus',2],['Selimut','lembar',0.15]] as [$n,$s,$d]) DB::table('items')->insert(['nama'=>$n,'satuan'=>$s,'standar'=>$d]);
    foreach([[1,10,'+30 days'],[1,20,'+180 days'],[2,200,'+200 days'],[3,500,'+90 days'],[4,40,null]] as [$i,$q,$e])
      DB::table('batches')->insert(['item_id'=>$i,'sisa'=>$q,'masuk'=>now(),'exp'=>$e?date('Y-m-d',strtotime($e)):null]);
    foreach([[1,1,1,'DIAJUKAN'],[2,2,10,'DIAJUKAN'],[1,3,30,'DIVERIFIKASI'],[2,1,2,'SELESAI']] as [$p,$i,$q,$s])
      DB::table('requests')->insert(['posko_id'=>$p,'item_id'=>$i,'qty'=>$q,'hari'=>1,'status'=>$s,'disetujui'=>$s=='DIAJUKAN'?null:$q,'terima'=>$s=='SELESAI'?$q:null,'batas'=>now()->addDays(2)]);
  }
}
