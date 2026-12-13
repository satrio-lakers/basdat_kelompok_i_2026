<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel dimensi data warehouse zakat_dw (skema bintang).
 * Dijalankan terpisah dari migration website:
 *   php artisan migrate --database=dw --path=database/migrations/dw
 *
 * Setiap dimensi punya surrogate key (…_key) dan natural key dari database website.
 */
return new class extends Migration
{
    protected $connection = 'dw';

    public function up(): void
    {
        // Satu baris per tanggal. Kuncinya angka YYYYMMDD agar mudah dibaca, misalnya 20260320.
        Schema::connection('dw')->create('dim_waktu', function (Blueprint $t) {
            $t->unsignedInteger('waktu_key')->primary();
            $t->date('tanggal')->unique();
            $t->unsignedTinyInteger('hari');
            $t->string('nama_hari', 10);
            $t->unsignedTinyInteger('minggu');
            $t->unsignedTinyInteger('bulan');
            $t->string('nama_bulan', 12);
            $t->unsignedTinyInteger('kuartal');
            $t->unsignedSmallInteger('tahun');
            $t->boolean('is_akhir_pekan');
            $t->boolean('is_ramadan');
            $t->smallInteger('hari_menuju_idulfitri')->nullable();
            $t->index(['tahun', 'kuartal', 'bulan']);
        });

        // Hierarki wilayah: kelompok pulau → provinsi → kabupaten/kota. Semua kab/kota masuk, termasuk yang belum punya panti.
        Schema::connection('dw')->create('dim_lokasi', function (Blueprint $t) {
            $t->id('lokasi_key');
            $t->string('kelompok_wilayah', 40);
            $t->string('provinsi', 100);
            $t->string('kab_kota', 100);
            $t->boolean('is_ibu_kota');
            $t->unique(['provinsi', 'kab_kota']);
            $t->index('kelompok_wilayah');
        });

        Schema::connection('dw')->create('dim_jenis_zakat', function (Blueprint $t) {
            $t->id('jenis_zakat_key');
            $t->string('kode', 10)->unique();
            $t->string('nama', 30);
            $t->string('satuan_salur', 10);
        });

        // Panti/yayasan penerima.
        Schema::connection('dw')->create('dim_yayasan', function (Blueprint $t) {
            $t->id('yayasan_key');
            $t->unsignedBigInteger('yayasan_id')->unique();
            $t->string('nama');
            $t->foreignId('lokasi_key')->constrained('dim_lokasi', 'lokasi_key');
            $t->string('gudang', 255)->nullable();
            $t->unsignedInteger('mustahik_layak');
            $t->string('status_verif', 20);
            $t->boolean('is_active');
        });

        // Muzakki tanpa data pribadi: tidak ada nama, NIK, email, atau telepon.
        Schema::connection('dw')->create('dim_muzakki', function (Blueprint $t) {
            $t->id('muzakki_key');
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('kode_samaran', 12)->unique();
            $t->string('gender', 12);
            $t->string('kelompok_umur', 20);
            $t->foreignId('lokasi_key')->nullable()->constrained('dim_lokasi', 'lokasi_key');
        });

        // Hierarki kanal → penyedia. Satu baris "Belum dipilih" untuk pesanan tanpa metode.
        Schema::connection('dw')->create('dim_metode_pembayaran', function (Blueprint $t) {
            $t->id('metode_key');
            $t->string('kode', 30)->unique();
            $t->string('kanal', 20);
            $t->string('nama_kanal', 30);
            $t->string('penyedia', 100);
        });

        Schema::connection('dw')->create('dim_status_pembayaran', function (Blueprint $t) {
            $t->id('status_key');
            $t->string('kode', 25)->unique();
            $t->string('nama', 40);
            $t->boolean('is_berhasil');
        });
    }

    public function down(): void
    {
        foreach (['dim_status_pembayaran', 'dim_metode_pembayaran', 'dim_muzakki', 'dim_yayasan', 'dim_jenis_zakat', 'dim_lokasi', 'dim_waktu'] as $tabel) {
            Schema::connection('dw')->dropIfExists($tabel);
        }
    }
};
