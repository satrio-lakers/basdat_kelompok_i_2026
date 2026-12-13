<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuatDataGudang;
use Tests\TestCase;

class PetaZakatTest extends TestCase
{
    use BuatDataGudang;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'dw', '--path' => 'database/migrations/dw', '--force' => true]);
    }

    #[TestWith(['panitia'])]
    #[TestWith(['admin'])]
    public function test_panitia_and_admin_can_open_the_map(string $role): void
    {
        $this->withoutVite();
        $this->seedProvinsi();

        $this->actingAs($this->akun($role))->get(route('analitik.index', ['tab' => 'pemerataan']))->assertOk()->assertSee('id="peta-zakat"', false);
        $this->actingAs($this->akun($role))->get(route('analitik.peta'))->assertRedirect(route('analitik.index', ['tab' => 'pemerataan']));
        $this->actingAs($this->akun($role))->getJson(route('analitik.peta.data'))->assertOk();
    }

    public function test_muzakki_cannot_see_the_map_or_its_data(): void
    {
        $this->actingAs($this->akun('pemberi'))->get(route('analitik.index'))->assertForbidden();
        $this->actingAs($this->akun('pemberi'))->get(route('analitik.peta'))->assertForbidden();
        $this->actingAs($this->akun('pemberi'))->get(route('analitik.peta.data'))->assertForbidden();
    }

    public function test_data_sums_money_and_rice_per_province_and_regency_with_evenness_index(): void
    {
        $this->seedProvinsi();
        $surabaya = $this->buatPanti('Jawa Timur', 'Kota Surabaya', ['jumlah_mustahik_layak' => 10]);
        $gresik = $this->buatPanti('Jawa Timur', 'Kab. Gresik', ['jumlah_mustahik_layak' => 10]);
        $this->buatPanti('Jawa Timur', 'Kab. Tuban', ['jumlah_mustahik_layak' => 20]);
        $this->bayar($surabaya, 'mal', '900000.00', '2026-03-10 05:00:00', 'selesai');
        $this->bayar($gresik, 'mal', '100000.00', '2026-03-11 05:00:00');
        $fitrah = $this->bayar($gresik, 'fitrah', '60000.00', '2026-03-12 05:00:00', 'selesai', ['biaya_admin_snapshot' => '1000.00', 'ongkir_snapshot' => '9000.00']);
        DB::table('transaksi_fitrah')->insert(['transaksi_id' => $fitrah, 'katalog_beras_id' => $this->buatKatalog(), 'nama_beras_snapshot' => 'Medium', 'harga_per_kg_snapshot' => 13000, 'jumlah_jiwa' => 1, 'total_beras_kg' => '2.50', 'total_biaya_fitrah' => 50000]);
        $this->bayar($surabaya, 'mal', '5000000.00', '2026-03-13 05:00:00', 'menunggu_alokasi', ['status_pembayaran' => 'cancelled']);

        $this->artisan('app:etl-dw')->assertSuccessful();
        $data = $this->actingAs($this->akun('panitia'))->getJson(route('analitik.peta.data'))->assertOk()->json();

        $jatim = $data['provinsi']['Jawa Timur'];
        // fitrah dinilai dari berasnya saja: 60.000 - 1.000 - 9.000 = 50.000
        $this->assertEquals(1050000, $jatim['uang']);
        $this->assertEquals(950000, $jatim['uang_tersalur']);
        $this->assertEquals(2.5, $jatim['beras']);
        $this->assertEquals(2.5, $jatim['beras_tersalur']);
        $this->assertSame(3, $jatim['panti']);
        $this->assertSame(3, $jatim['wilayah_berpanti']);
        $this->assertSame(2, $jatim['wilayah_menerima']);
        $this->assertSame('Kota Surabaya', $jatim['ibu_kota']);

        $kab = $data['kabkota']['Jawa Timur'];
        // rata-rata provinsi 1.050.000 / 40 = 26.250 per mustahik
        $this->assertSame(100, $kab['Kota Surabaya']['indeks_uang']);
        $this->assertSame('sangat', $kab['Kota Surabaya']['kategori_uang']);
        $this->assertSame(57, $kab['Kab. Gresik']['indeks_uang']);
        $this->assertSame('cukup', $kab['Kab. Gresik']['kategori_uang']);
        $this->assertSame('belum', $kab['Kab. Tuban']['kategori_uang']);
        $this->assertArrayNotHasKey('Kab. Ngawi', $kab);
    }

    public function test_time_and_type_filters_use_western_indonesian_time(): void
    {
        $this->seedProvinsi();
        $panti = $this->buatPanti('Bali', 'Kota Denpasar');
        $this->bayar($panti, 'mal', '100.00', '2026-03-31 18:00:00'); // 1 April 01.00 WIB
        $this->bayar($panti, 'mal', '200.00', '2026-02-10 05:00:00');
        $this->bayar($panti, 'mal', '400.00', '2025-04-10 05:00:00');
        $this->artisan('app:etl-dw')->assertSuccessful();
        $panitia = $this->akun('panitia');
        $uang = fn (array $q) => (float) ($this->actingAs($panitia)->getJson(route('analitik.peta.data', $q))->json('provinsi.Bali.uang') ?? 0);

        $this->assertSame(700.0, $uang([]));
        $this->assertSame(300.0, $uang(['tahun' => 2026]));
        $this->assertSame(200.0, $uang(['tahun' => 2026, 'kuartal' => 1]));
        $this->assertSame(100.0, $uang(['tahun' => 2026, 'bulan' => 4]));
        $this->assertSame(100.0, $uang(['tahun' => 2026, 'bulan' => 4, 'hari' => 1]));
        $this->assertSame(0.0, $uang(['jenis' => 'fitrah']));
        $this->actingAs($panitia)->getJson(route('analitik.peta.data', ['bulan' => 13]))->assertUnprocessable();
    }

    private function akun(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $ubah
     */
    private function bayar(int $panti, string $jenis, string $total, string $dibayarUtc, string $salur = 'menunggu_alokasi', array $ubah = []): int
    {
        return DB::table('transaksi_zakat')->insertGetId([
            'kode_transaksi' => 'T-'.Str::ulid(),
            'user_id' => $this->akun('pemberi')->id,
            'yayasan_id' => $panti,
            'jenis_zakat' => $jenis,
            'total_nominal' => $total,
            'status_pembayaran' => 'simulated_paid',
            'status_penyaluran' => $salur,
            'paid_at' => $dibayarUtc,
            ...$ubah,
        ]);
    }
}
