<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel fakta tiga data warehouse dan log ETL.
 *
 * DW 1 fakta_penyaluran   : panti mana menerima berapa, kapan, fitrah atau maal.
 * DW 2 fakta_aliran_zakat : daerah muzakki → daerah panti.
 *      fakta_pemerataan   : penerimaan per kab/kota × bulan × jenis zakat dibanding mustahiknya.
 * DW 3 fakta_pembayaran   : metode bayar, status, dan waktu setiap pesanan.
 *
 * nilai_zakat_rp: fitrah = nilai berasnya saja (tanpa biaya admin dan ongkir); maal = total.
 */
return new class extends Migration
{
    protected $connection = 'dw';

    public function up(): void
    {
        $s = Schema::connection('dw');

        // Grain: satu baris per transaksi yang sudah dibayar. Tanggal = tanggal bayar (WIB).
        $s->create('fakta_penyaluran', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transaksi_id')->unique();
            $t->unsignedInteger('waktu_key');
            $t->foreignId('yayasan_key')->constrained('dim_yayasan', 'yayasan_key');
            $t->foreignId('jenis_zakat_key')->constrained('dim_jenis_zakat', 'jenis_zakat_key');
            $t->foreignId('lokasi_key')->constrained('dim_lokasi', 'lokasi_key');
            $t->decimal('nilai_zakat_rp', 18, 2);
            $t->decimal('beras_kg', 12, 2)->default(0);
            $t->unsignedInteger('jumlah_jiwa')->default(0);
            $t->boolean('is_tersalur');
            $t->string('status_penyaluran', 30);
            $t->unsignedSmallInteger('lama_hari_salur')->nullable();
            $t->foreign('waktu_key')->references('waktu_key')->on('dim_waktu');
            $t->index(['waktu_key', 'jenis_zakat_key']);
        });

        // Grain: satu baris per transaksi yang sudah dibayar, dengan lokasi asal (muzakki) dan tujuan (panti).
        $s->create('fakta_aliran_zakat', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transaksi_id')->unique();
            $t->unsignedInteger('waktu_key');
            $t->foreignId('muzakki_key')->constrained('dim_muzakki', 'muzakki_key');
            $t->foreignId('lokasi_muzakki_key')->nullable()->constrained('dim_lokasi', 'lokasi_key');
            $t->foreignId('lokasi_panti_key')->constrained('dim_lokasi', 'lokasi_key');
            $t->foreignId('yayasan_key')->constrained('dim_yayasan', 'yayasan_key');
            $t->foreignId('jenis_zakat_key')->constrained('dim_jenis_zakat', 'jenis_zakat_key');
            $t->decimal('nilai_zakat_rp', 18, 2);
            $t->decimal('beras_kg', 12, 2)->default(0);
            $t->boolean('is_lintas_provinsi');
            $t->foreign('waktu_key')->references('waktu_key')->on('dim_waktu');
            $t->index(['lokasi_muzakki_key', 'waktu_key']);
        });

        // Grain: kab/kota yang punya panti × bulan × jenis zakat (baris nol tetap ada agar "belum tersentuh" terlihat).
        $s->create('fakta_pemerataan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lokasi_key')->constrained('dim_lokasi', 'lokasi_key');
            $t->unsignedInteger('waktu_key'); // tanggal 1 bulan itu
            $t->foreignId('jenis_zakat_key')->constrained('dim_jenis_zakat', 'jenis_zakat_key');
            $t->unsignedSmallInteger('jumlah_panti');
            $t->unsignedInteger('mustahik_layak');
            $t->decimal('uang_diterima_rp', 18, 2)->default(0);
            $t->decimal('uang_tersalur_rp', 18, 2)->default(0);
            $t->decimal('beras_diterima_kg', 12, 2)->default(0);
            $t->decimal('beras_tersalur_kg', 12, 2)->default(0);
            $t->decimal('rp_per_mustahik', 18, 2)->default(0);
            $t->decimal('kg_per_mustahik', 10, 3)->default(0);
            $t->unsignedTinyInteger('indeks_pemerataan')->default(0);
            $t->string('kategori', 20);
            $t->foreign('waktu_key')->references('waktu_key')->on('dim_waktu');
            $t->unique(['lokasi_key', 'waktu_key', 'jenis_zakat_key']);
        });

        // Grain: satu baris per pesanan (semua status). Tanggal = tanggal pesanan dibuat (WIB).
        $s->create('fakta_pembayaran', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transaksi_id')->unique();
            $t->unsignedInteger('waktu_key');
            $t->unsignedTinyInteger('jam');
            $t->foreignId('metode_key')->constrained('dim_metode_pembayaran', 'metode_key');
            $t->foreignId('jenis_zakat_key')->constrained('dim_jenis_zakat', 'jenis_zakat_key');
            $t->foreignId('status_key')->constrained('dim_status_pembayaran', 'status_key');
            $t->foreignId('lokasi_muzakki_key')->nullable()->constrained('dim_lokasi', 'lokasi_key');
            $t->decimal('total_dibayar_rp', 18, 2);
            $t->decimal('nilai_zakat_rp', 18, 2);
            $t->boolean('is_berhasil');
            $t->unsignedInteger('menit_sampai_bayar')->nullable();
            $t->foreign('waktu_key')->references('waktu_key')->on('dim_waktu');
            $t->index(['waktu_key', 'metode_key']);
        });

        $s->create('etl_log', function (Blueprint $t) {
            $t->id();
            $t->timestamp('mulai_at');
            $t->timestamp('selesai_at')->nullable();
            $t->string('status', 10);
            $t->json('jumlah_baris')->nullable();
            $t->text('pesan')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['etl_log', 'fakta_pembayaran', 'fakta_pemerataan', 'fakta_aliran_zakat', 'fakta_penyaluran'] as $tabel) {
            Schema::connection('dw')->dropIfExists($tabel);
        }
    }
};
