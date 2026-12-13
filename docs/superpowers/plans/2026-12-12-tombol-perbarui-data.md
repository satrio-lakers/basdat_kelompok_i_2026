# Tombol "Perbarui data" Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Panitia dan admin bisa menjalankan ETL `zakat_dw` dari dashboard `/analitik` dengan satu tombol, aman dari klik ganda dan tanpa membuat dashboard kosong.

**Architecture:** ETL di `EtlDw::jalankan()` dibungkus transaksi koneksi `dw`. Controller baru `AnalitikController::perbarui` (POST) dan perintah `app:etl-dw` sama-sama memakai `Cache::lock('etl-dw', 300)` dan mengambil `EtlDw` dari container supaya bisa diganti saat test. Tombol berupa form POST kecil di kepala dashboard, dan hasilnya ditampilkan lewat pesan flash.

**Tech Stack:** Laravel 13, Blade, CSS sendiri (`public/css/dashboard.css`), PHPUnit (koneksi `dw` = SQLite `:memory:` di test).

**Spec:** `docs/superpowers/specs/2026-12-12-tombol-perbarui-data-design.md`

## Global Constraints

- PHP Laragon: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe` (jangan pakai `php` di PATH).
- Rute `POST /analitik/perbarui`, nama `analitik.perbarui`, di grup `analitik` yang sudah ber-middleware `role:panitia,admin`.
- Kunci: `Cache::lock('etl-dw', 300)`.
- Teks UI: tombol "Perbarui data", saat proses "Memperbarui…", sukses "Data diperbarui (2,1 dtk)" (1 desimal, koma), terkunci "Pembaruan data sedang berjalan", gagal "Gagal memperbarui data. Coba lagi atau cek log."
- Pesan flash: `etl_jenis` (`sukses` | `info` | `gagal`) dan `etl_pesan` (string).
- Gaya dashboard BI: tanpa teks penjelasan teori. Tombol sekunder putih membulat seperti dropdown filter.
- Commit lokal per task, **tanpa** trailer Co-Authored-By. Jangan push.

## Review Focus

- Tombol ditekan saat tab/filter aktif → setelah selesai harus kembali ke URL yang sama (filter tetap). Test: POST dengan header `Referer` berfilter, lalu `assertRedirect` ke URL itu (Task 2).
- ETL gagal di tengah → data DW lama tetap utuh dan `etl_log` tercatat `gagal`, bukan hilang ikut rollback (Task 1).
- Terminal menjalankan `app:etl-dw` saat tombol sedang jalan → perintah menolak, tidak jalan dobel (Task 1).
- Muzakki mengirim POST langsung → 403, ETL tidak jalan (Task 2).
- DW kosong tetapi tabel sudah ada → tombol tetap muncul di tampilan "belum diisi" supaya bisa mengisi pertama kali (Task 3).

---

### Task 1: ETL transaksional + kunci di perintah artisan

**Files:**
- Modify: `app/Support/EtlDw.php` (method `jalankan`, `dimensi` jadi `protected`)
- Modify: `app/Console/Commands/EtlDataWarehouse.php`
- Test: `tests/Feature/EtlDwTest.php`

**Interfaces:**
- Produces: `EtlDw::jalankan(): array<string,int>` (tidak berubah); `protected function dimensi(): void` (bisa di-override di test); `EtlDw` diambil lewat `app(EtlDw::class)`; nama kunci `'etl-dw'`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_failed_etl_keeps_old_data_and_logs_failure(): void
{
    // siapkan 1 panti + 1 transaksi seperti test_etl_is_a_full_refresh_without_duplicates, lalu:
    $this->artisan('app:etl-dw')->assertSuccessful();
    $dw = DB::connection('dw');
    $sebelum = $dw->table('fakta_penyaluran')->count();

    $this->app->bind(EtlDw::class, fn () => new class extends EtlDw {
        protected function dimensi(): void { throw new \RuntimeException('uji gagal'); }
    });
    $this->artisan('app:etl-dw')->assertFailed();

    $this->assertSame($sebelum, $dw->table('fakta_penyaluran')->count());
    $this->assertGreaterThan(0, $dw->table('dim_lokasi')->count());
    $this->assertSame('gagal', $dw->table('etl_log')->latest('id')->value('status'));
}

public function test_etl_command_refuses_while_locked(): void
{
    $kunci = Cache::lock('etl-dw', 300);
    $this->assertTrue($kunci->get());
    $this->artisan('app:etl-dw')->assertFailed();
    $this->assertSame(0, DB::connection('dw')->table('etl_log')->count());
    $kunci->release();
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test --filter="test_failed_etl_keeps_old_data|test_etl_command_refuses_while_locked"`
Expected: FAIL (data terhapus / perintah tetap jalan).

- [ ] **Step 3: Implementasi**
  - `jalankan()`: insert `etl_log` tetap di luar; `kosongkan()`, `dimensi()`, `fakta()` dibungkus `$this->dw->transaction(function () { ... })`. Update log `berhasil`/`gagal` di luar transaksi. Exception tetap dilempar ulang.
  - `dimensi()` diubah dari `private` ke `protected`.
  - Perintah: `$kunci = Cache::lock('etl-dw', 300); if (! $kunci->get()) { $this->error('Pembaruan data sedang berjalan.'); return self::FAILURE; }`. ETL diambil lewat `app(EtlDw::class)->jalankan()` dalam `try/finally { $kunci->release(); }`. Kalau exception, tampilkan pesannya dan `return self::FAILURE`.

- [ ] **Step 4: Jalankan, pastikan lulus (termasuk test ETL lama)**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test --filter=EtlDwTest`
Expected: semua PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/EtlDw.php app/Console/Commands/EtlDataWarehouse.php tests/Feature/EtlDwTest.php
git commit -m "feat: ETL dalam transaksi dan dikunci agar tidak jalan dobel"
```

### Task 2: Rute dan aksi `perbarui`

**Files:**
- Modify: `routes/web.php` (grup `analitik`, setelah rute `index`)
- Modify: `app/Http/Controllers/AnalitikController.php`
- Test: `tests/Feature/PerbaruiDataTest.php` (baru; pakai `LazilyRefreshDatabase` dan `setUp` migrate `dw` seperti `EtlDwTest`)

**Interfaces:**
- Consumes: `app(EtlDw::class)->jalankan()`, kunci `'etl-dw'` (Task 1).
- Produces: rute `analitik.perbarui`; flash `etl_jenis` + `etl_pesan`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_panitia_and_admin_can_refresh_and_return_to_same_url(): void
{
    foreach (['panitia', 'admin'] as $role) {
        $akun = User::factory()->create(['role' => $role, 'is_active' => true]);
        $asal = route('analitik.index', ['tab' => 'pembayaran', 'jenis' => 'mal']);
        $this->actingAs($akun)->from($asal)->post(route('analitik.perbarui'))
            ->assertRedirect($asal)
            ->assertSessionHas('etl_jenis', 'sukses');
        $this->assertStringStartsWith('Data diperbarui (', session('etl_pesan'));
    }
    $this->assertSame(2, DB::connection('dw')->table('etl_log')->where('status', 'berhasil')->count());
}

public function test_muzakki_is_forbidden_and_guest_redirected(): void
{
    $muzakki = User::factory()->create(['role' => 'pemberi', 'is_active' => true]);
    $this->actingAs($muzakki)->post(route('analitik.perbarui'))->assertForbidden();
    auth()->logout();
    $this->post(route('analitik.perbarui'))->assertRedirect(route('login'));
    $this->assertSame(0, DB::connection('dw')->table('etl_log')->count());
}

public function test_refresh_while_locked_shows_info(): void
{
    $kunci = Cache::lock('etl-dw', 300); $kunci->get();
    $panitia = User::factory()->create(['role' => 'panitia', 'is_active' => true]);
    $this->actingAs($panitia)->post(route('analitik.perbarui'))
        ->assertSessionHas('etl_jenis', 'info')
        ->assertSessionHas('etl_pesan', 'Pembaruan data sedang berjalan');
    $kunci->release();
}

public function test_failed_refresh_shows_error(): void
{
    $this->app->bind(EtlDw::class, fn () => new class extends EtlDw {
        protected function dimensi(): void { throw new \RuntimeException('uji'); }
    });
    $panitia = User::factory()->create(['role' => 'panitia', 'is_active' => true]);
    $this->actingAs($panitia)->post(route('analitik.perbarui'))
        ->assertSessionHas('etl_jenis', 'gagal')
        ->assertSessionHas('etl_pesan', 'Gagal memperbarui data. Coba lagi atau cek log.');
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test --filter=PerbaruiDataTest`
Expected: FAIL (rute `analitik.perbarui` belum ada).

- [ ] **Step 3: Implementasi**
  - Rute: `Route::post('/perbarui', [AnalitikController::class, 'perbarui'])->name('perbarui');`
  - `public function perbarui(): RedirectResponse`: ambil kunci (gagal → `info`). Ukur `microtime(true)` di sekitar `app(EtlDw::class)->jalankan()`. Sukses → `sukses` dengan `sprintf('Data diperbarui (%s dtk)', number_format($detik, 1, ',', '.'))`. `Throwable` → `report($e)` lalu `gagal`. Kunci dilepas di `finally`. Redirect `back(fallback: route('analitik.index'))`.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test --filter=PerbaruiDataTest`
Expected: 4 PASS.

- [ ] **Step 5: Commit**

```bash
git add routes/web.php app/Http/Controllers/AnalitikController.php tests/Feature/PerbaruiDataTest.php
git commit -m "feat: aksi Perbarui data menjalankan ETL dari dashboard"
```

### Task 3: Tombol dan pesan di dashboard

**Files:**
- Modify: `resources/views/analitik/index.blade.php` (blok `.dash-judul` dan tampilan "Data warehouse belum diisi")
- Modify: `public/css/dashboard.css` (setelah aturan `.dash-judul`)
- Test: `tests/Feature/PerbaruiDataTest.php`

**Interfaces:**
- Consumes: rute `analitik.perbarui`, flash `etl_jenis`/`etl_pesan` (Task 2).

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_dashboard_shows_refresh_button_and_flash(): void
{
    $panitia = User::factory()->create(['role' => 'panitia', 'is_active' => true]);
    $this->actingAs($panitia)->get(route('analitik.index'))
        ->assertOk()
        ->assertSee('action="'.route('analitik.perbarui').'"', false)
        ->assertSee('Perbarui data');   // DW kosong: tombol tetap ada

    $this->actingAs($panitia)->withSession(['etl_jenis' => 'sukses', 'etl_pesan' => 'Data diperbarui (2,1 dtk)'])
        ->get(route('analitik.index'))
        ->assertSee('Data diperbarui (2,1 dtk)');
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test --filter=test_dashboard_shows_refresh_button_and_flash`
Expected: FAIL.

- [ ] **Step 3: Implementasi**
  - Di `.dash-judul`, bungkus teks "Data per … WIB" dan form dalam `<div class="dash-segar">`. Isinya `<form method="POST" action="{{ route('analitik.perbarui') }}">@csrf<button class="tombol-segar">` + SVG ikon putar inline + `<span>Perbarui data</span></button></form>`. Tampil walau `$etl` null.
  - Pesan flash: `@if (session('etl_pesan'))<div class="etl-pesan etl-{{ session('etl_jenis') }}" role="status">…</div>@endif` di dalam `.dash-segar`. Pesan hilang sendiri setelah ±4 dtk lewat animasi CSS (`animation: … forwards`).
  - JS inline kecil: saat submit, tombol `disabled`, beri kelas `.berputar`, dan label jadi "Memperbarui…".
  - Di tampilan "Data warehouse belum diisi", sertakan form/tombol yang sama di bawah perintah migrate (pakai `@include` partial `analitik/_perbarui.blade.php` supaya tidak dobel kode).
  - CSS: tombol putih, border `var(--garis)`, radius membulat, tinggi dan font sama dengan dropdown filter. Hover border hijau. `.berputar svg { animation: putar 1s linear infinite }`. Warna pesan: sukses hijau, info abu, gagal merah lembut.

- [ ] **Step 4: Jalankan seluruh test**

Run: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe artisan test`
Expected: semua PASS (128 lama + 7 baru).

- [ ] **Step 5: Cek visual di browser**

Buka `/analitik` sebagai panitia di Laragon. Tekan tombol, pastikan ikon berputar, halaman kembali dengan filter yang sama, pesan muncul lalu hilang. Ambil screenshot.

- [ ] **Step 6: Commit**

```bash
git add resources/views/analitik/index.blade.php resources/views/analitik/_perbarui.blade.php public/css/dashboard.css tests/Feature/PerbaruiDataTest.php
git commit -m "feat: tombol Perbarui data dan pesan hasil di dashboard analitik"
```
