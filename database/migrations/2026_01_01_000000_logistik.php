<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up(): void {
    Schema::table('users', function(B $t){ $t->string('username')->unique(); $t->string('role'); $t->unsignedBigInteger('posko_id')->nullable(); $t->boolean('aktif')->default(true); });
    Schema::create('poskos', function(B $t){ $t->id(); $t->string('nama'); });
    Schema::create('families', function(B $t){ $t->id(); $t->foreignId('posko_id'); $t->string('nama_kk'); $t->string('no_kk',16)->nullable(); $t->integer('jiwa'); $t->string('rentan')->nullable(); $t->string('status')->default('AKTIF'); });
    Schema::create('items', function(B $t){ $t->id(); $t->string('nama'); $t->string('satuan'); $t->decimal('standar',8,3); });
    Schema::create('batches', function(B $t){ $t->id(); $t->foreignId('item_id'); $t->integer('sisa'); $t->integer('dipesan')->default(0); $t->date('masuk'); $t->date('exp')->nullable(); });
    Schema::create('requests', function(B $t){ $t->id(); $t->foreignId('posko_id'); $t->foreignId('item_id'); $t->integer('qty'); $t->integer('disetujui')->nullable(); $t->integer('dialokasikan')->nullable(); $t->integer('terima')->nullable(); $t->integer('hari'); $t->string('alasan')->nullable(); $t->string('catatan')->nullable(); $t->string('status')->default('DIAJUKAN'); $t->foreignId('relawan_id')->nullable(); $t->json('alloc')->nullable(); $t->dateTime('batas'); });
    Schema::create('logs', function(B $t){ $t->id(); $t->foreignId('user_id'); $t->string('aksi'); $t->string('ref')->nullable(); $t->dateTime('waktu'); });
    Schema::create('ops', function(B $t){ $t->uuid('id')->primary(); });
  }
};
