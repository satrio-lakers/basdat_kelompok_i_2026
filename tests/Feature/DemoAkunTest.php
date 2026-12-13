<?php

namespace Tests\Feature;

use App\Support\DaftarAkunDemo;
use Database\Seeders\DemoAkunSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatDataGudang;
use Tests\TestCase;

class DemoAkunTest extends TestCase
{
    use BuatDataGudang;
    use LazilyRefreshDatabase;

    public function test_account_list_has_expected_counts_unique_emails_and_valid_regions(): void
    {
        $wilayah = require database_path('data/wilayah.php');
        $panti = DaftarAkunDemo::pantiTambahan();
        $muzakki = DaftarAkunDemo::muzakki();

        $this->assertCount(38, $wilayah);
        $this->assertCount(3, DaftarAkunDemo::panitia());
        $this->assertCount(162, $panti);
        $this->assertCount(1200, array_unique(array_column($muzakki, 'email')));
        foreach ([...$panti, ...$muzakki] as $akun) {
            $this->assertContains($akun['kota'], $wilayah[$akun['provinsi']]);
        }
        $perProvinsi = array_count_values(array_column($muzakki, 'provinsi'));
        $this->assertGreaterThan($perProvinsi['Papua'] * 5, $perProvinsi['Jawa Barat']);
        $this->assertCount(38, $perProvinsi);
    }

    public function test_document_lists_every_account(): void
    {
        $dokumen = file_get_contents(base_path('docs/DEMO_AKUN.md'));
        foreach ([...DaftarAkunDemo::panitia(), ...DaftarAkunDemo::pantiTambahan(), ...DaftarAkunDemo::muzakki()] as $akun) {
            $this->assertStringContainsString($akun['email'], $dokumen);
        }
    }

    public function test_seeder_creates_accounts_once(): void
    {
        config(['demo.skala' => 0.05]);
        $this->seedProvinsi();

        $this->seed(DemoAkunSeeder::class);
        $this->seed(DemoAkunSeeder::class);

        $this->assertSame(3, DB::table('user')->where('role', 'panitia')->count());
        $this->assertSame(60, DB::table('user')->where('role', 'pemberi')->count());
        $this->assertSame(38 + 8 + count(DaftarAkunDemo::pantiPelengkap(0.05)), DB::table('yayasan')->count());
    }

    public function test_orphanage_names_are_unique_without_numbers_and_old_names_get_renamed(): void
    {
        $nama = array_column([...DaftarAkunDemo::pantiTambahan(), ...DaftarAkunDemo::pantiPelengkap()], 'nama');
        $this->assertSame(count($nama), count(array_unique($nama)));
        $this->assertSame([], preg_grep('/\d/', $nama));

        config(['demo.skala' => 0.05]);
        $this->seedProvinsi();
        $this->seed(DemoAkunSeeder::class);
        DB::table('yayasan')->where('email', 'panti.0039@demo.test')->update(['nama' => 'Panti Asuhan Amanah Lama 39']);
        $this->seed(DemoAkunSeeder::class);

        $this->assertSame(DaftarAkunDemo::pantiTambahan(0.05)[0]['nama'], DB::table('yayasan')->where('email', 'panti.0039@demo.test')->value('nama'));
    }

    public function test_most_regencies_with_orphanages_have_five_or_six(): void
    {
        $per = collect(require database_path('data/provinsi.php'))->map(fn ($d) => $d['provinsi'].'|'.$d['ibu_kota'])
            ->concat(collect([...DaftarAkunDemo::pantiTambahan(), ...DaftarAkunDemo::pantiPelengkap()])->map(fn ($p) => $p['provinsi'].'|'.$p['kota']))
            ->countBy();

        $limaEnam = $per->filter(fn ($n) => $n >= 5 && $n <= 6)->count();
        $kecil = $per->filter(fn ($n) => $n <= 2)->count();
        $this->assertGreaterThan($per->count() * 0.7, $limaEnam);
        $this->assertGreaterThan(0, $kecil);
        $this->assertLessThan($per->count() * 0.3, $kecil);
    }
}
