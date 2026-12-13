<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EtlDw;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerbaruiDataTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'dw', '--path' => 'database/migrations/dw', '--force' => true]);
    }

    private function akun(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_panitia_and_admin_can_refresh_and_return_to_same_url(): void
    {
        foreach (['panitia', 'admin'] as $role) {
            $asal = route('analitik.index', ['tab' => 'pembayaran', 'jenis' => 'mal']);
            $this->actingAs($this->akun($role))->from($asal)->post(route('analitik.perbarui'))
                ->assertRedirect($asal)
                ->assertSessionHas('etl_jenis', 'sukses');
            $this->assertStringStartsWith('Data diperbarui (', session('etl_pesan'));
        }

        $this->assertSame(2, DB::connection('dw')->table('etl_log')->where('status', 'berhasil')->count());
    }

    public function test_muzakki_is_forbidden_and_guest_redirected(): void
    {
        $this->actingAs($this->akun('pemberi'))->post(route('analitik.perbarui'))->assertForbidden();
        auth()->logout();
        $this->post(route('analitik.perbarui'))->assertRedirect(route('login'));

        $this->assertSame(0, DB::connection('dw')->table('etl_log')->count());
    }

    public function test_refresh_while_locked_shows_info(): void
    {
        $kunci = Cache::lock('etl-dw', 300);
        $this->assertTrue($kunci->get());

        $this->actingAs($this->akun('panitia'))->post(route('analitik.perbarui'))
            ->assertSessionHas('etl_jenis', 'info')
            ->assertSessionHas('etl_pesan', 'Pembaruan data sedang berjalan');

        $this->assertSame(0, DB::connection('dw')->table('etl_log')->count());
        $kunci->release();
    }

    public function test_failed_refresh_shows_error(): void
    {
        $this->app->bind(EtlDw::class, fn () => new class extends EtlDw
        {
            protected function dimensi(): void
            {
                throw new \RuntimeException('uji');
            }
        });

        $this->actingAs($this->akun('panitia'))->post(route('analitik.perbarui'))
            ->assertSessionHas('etl_jenis', 'gagal')
            ->assertSessionHas('etl_pesan', 'Gagal memperbarui data. Coba lagi atau cek log.');

        $this->assertSame('gagal', DB::connection('dw')->table('etl_log')->latest('id')->value('status'));
    }

    public function test_dashboard_shows_refresh_button_and_flash(): void
    {
        $panitia = $this->akun('panitia');
        $this->actingAs($panitia)->get(route('analitik.index'))
            ->assertOk()
            ->assertSee('action="'.route('analitik.perbarui').'"', false)
            ->assertSee('Perbarui data');

        $this->actingAs($panitia)->withSession(['etl_jenis' => 'sukses', 'etl_pesan' => 'Data diperbarui (2,1 dtk)'])
            ->get(route('analitik.index'))
            ->assertSee('Data diperbarui (2,1 dtk)')
            ->assertSee('etl-sukses', false);
    }

    public function test_refresh_raises_php_time_limit_to_lock_ttl(): void
    {
        $semula = ini_get('max_execution_time');
        set_time_limit(30);

        $this->actingAs($this->akun('panitia'))->post(route('analitik.perbarui'))->assertSessionHas('etl_jenis', 'sukses');

        $this->assertSame('300', ini_get('max_execution_time'));
        set_time_limit((int) $semula);
    }
}
