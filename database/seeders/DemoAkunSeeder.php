<?php

namespace Database\Seeders;

use App\Support\DaftarAkunDemo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Akun DEMO: 3 panitia, 1.200 muzakki, dan sekitar 700 panti (38 dari DemoPantiSeeder + 162 + pelengkap
 * agar kebanyakan kab/kota berisi 5–6 panti). Aman diulang: akun yang sudah ada dilewati.
 * php artisan db:seed --class=DemoAkunSeeder
 */
class DemoAkunSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoPantiSeeder::class);

        $skala = (float) config('demo.skala', 1.0);
        $now = now();
        $hash = Hash::make(DaftarAkunDemo::KATA_SANDI);
        $ada = DB::table('user')->where('email', 'like', '%@demo.test')->pluck('email')->flip();
        $akun = fn (array $data, string $role): array => [
            'nama' => $data['nama'],
            'email' => $data['email'],
            'pass_hash' => $hash,
            'role' => $role,
            'provinsi' => $data['provinsi'] ?? null,
            'kota_kabupaten' => $data['kota'] ?? null,
            'gender' => $data['gender'] ?? null,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        DB::transaction(function () use ($skala, $now, $ada, $akun): void {
            $baru = [];
            foreach (DaftarAkunDemo::panitia() as $data) {
                if (! isset($ada[$data['email']])) {
                    $baru[] = $akun($data, 'panitia');
                }
            }
            foreach (DaftarAkunDemo::muzakki($skala) as $data) {
                if (! isset($ada[$data['email']])) {
                    $baru[] = $akun($data, 'pemberi');
                }
            }
            foreach (array_chunk($baru, 200) as $kelompok) {
                DB::table('user')->insert($kelompok);
            }

            $wilayah = DB::table('wilayah_layanan')->pluck('id', 'provinsi');
            $bank = DB::table('bank')->where('kode', 'BSI')->first();
            foreach ([...DaftarAkunDemo::pantiTambahan($skala), ...DaftarAkunDemo::pantiPelengkap($skala)] as $p) {
                if (isset($ada[$p['email']])) {
                    // Panti demo lama: samakan namanya dengan daftar terbaru (tanpa nomor).
                    DB::table('yayasan')->where('email', $p['email'])->where('nama', '!=', $p['nama'])
                        ->update(['nama' => $p['nama'], 'atas_nama_rek' => $p['nama'], 'updated_at' => $now]);
                    continue;
                }
                $pj = DB::table('user')->insertGetId($akun(['nama' => $p['pj'], 'email' => $p['email'], 'provinsi' => $p['provinsi'], 'kota' => $p['kota']], 'pj'));
                $mustahik = 20 + (($p['nomor'] * 13) % 140);
                DB::table('yayasan')->insert([
                    'nama' => $p['nama'],
                    'nomor_izin' => 'DEMO-PANTI-'.str_pad((string) $p['nomor'], 3, '0', STR_PAD_LEFT),
                    'telp' => '080000000000',
                    'email' => $p['email'],
                    'provinsi' => $p['provinsi'],
                    'kota_kabupaten' => $p['kota'],
                    'alamat_lengkap' => 'Jl. Contoh Demo No. '.$p['nomor'],
                    'bank_id' => $bank?->id,
                    'nama_bank' => $bank?->nama,
                    'no_rek' => '99900000'.str_pad((string) $p['nomor'], 4, '0', STR_PAD_LEFT),
                    'atas_nama_rek' => $p['nama'],
                    'status_verif' => 'verified',
                    'is_active' => true,
                    'pj_user_id' => $pj,
                    'wilayah_layanan_id' => $wilayah[$p['provinsi']] ?? null,
                    'jarak_jalan_km' => 5 + (($p['nomor'] * 11) % 80),
                    'jumlah_mustahik_diajukan' => $mustahik,
                    'jumlah_mustahik_layak' => $mustahik,
                    'kapasitas_diajukan_kg' => 500,
                    'kapasitas_penerimaan_kg' => 500,
                    'kebutuhan_saat_ini' => 'Kebutuhan pangan harian dan santunan penerima zakat.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }
}
