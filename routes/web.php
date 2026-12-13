<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BankChangeRequestController;
use App\Http\Controllers\DemoMailboxController;
use App\Http\Controllers\DistributionController;
use App\Http\Controllers\FitrahCheckoutController;
use App\Http\Controllers\HandoverEvidenceController;
use App\Http\Controllers\InAppNotificationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MaalCheckoutController;
use App\Http\Controllers\MuzakkiController;
use App\Http\Controllers\OperationalReportController;
use App\Http\Controllers\PanitiaController;
use App\Http\Controllers\PantiVerificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PermintaanPantiController;
use App\Http\Controllers\AnalitikController;
use App\Http\Controllers\AnalitikProvinsiController;
use App\Http\Controllers\PetaZakatController;
use App\Http\Controllers\SimulationPaymentController;
use App\Http\Controllers\YayasanController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.post');
    Route::get('/lupa-kata-sandi', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/lupa-kata-sandi', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1,lupa-sandi')->name('password.email');
    Route::get('/reset-kata-sandi/{token}', [PasswordResetController::class, 'showReset'])->where('token', '[A-Za-z0-9]{64}')->name('password.reset');
    Route::post('/reset-kata-sandi/{token}', [PasswordResetController::class, 'reset'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:5,1,reset-sandi')->name('password.update');
});

Route::get('/kotak-surat-demo', [DemoMailboxController::class, 'index'])->name('kotak-surat.index');

Route::get('/muzakki/bayar-uji/{token}', [SimulationPaymentController::class, 'scan'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('muzakki.payment.scan');
Route::post('/muzakki/bayar-uji/{token}', [SimulationPaymentController::class, 'pay'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:5,1')
    ->name('muzakki.payment.pay');

Route::middleware('auth')->group(function () {
    Route::post('/notifikasi/{id}/dibaca', [InAppNotificationController::class, 'markRead'])->whereNumber('id')->name('notifikasi.read');
    Route::get('/home', function () {
        if (Auth::user()->must_change_password) {
            return redirect()->route('password.change');
        }

        $role = Auth::user()->role;
        if ($role === 'pemberi' || $role === 'muzakki') {
            return redirect()->route('muzakki.dashboard');
        } elseif ($role === 'panitia') {
            return redirect()->route('panitia.dashboard');
        } elseif ($role === 'pj' || $role === 'yayasan') {
            return redirect()->route('yayasan.dashboard');
        } elseif ($role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        abort(403);
    })->name('home');

    Route::get('/ganti-kata-sandi', [AuthController::class, 'showChangePassword'])->name('password.change');
    Route::post('/ganti-kata-sandi', [AuthController::class, 'changePassword'])->name('password.change.store');
    Route::get('/panti/foto/{id}', [PantiVerificationController::class, 'foto'])->whereNumber('id')->name('panti.foto');
    Route::get('/bukti/foto/{id}', [HandoverEvidenceController::class, 'foto'])->whereNumber('id')->name('bukti.foto');

    // Analitik persebaran zakat (panitia dan admin)
    Route::prefix('analitik')->name('analitik.')->middleware('role:panitia,admin')->group(function () {
        Route::get('/', [AnalitikController::class, 'index'])->name('index');
        Route::post('/perbarui', [AnalitikController::class, 'perbarui'])->name('perbarui');
        // Alamat lama peta: sekarang tab DW 2 di dashboard analitik.
        Route::get('/peta', fn () => redirect()->route('analitik.index', ['tab' => 'pemerataan']))->name('peta');
        Route::get('/peta/data', [PetaZakatController::class, 'data'])->name('peta.data');
        Route::get('/provinsi/{slug}', [AnalitikProvinsiController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('provinsi');
        Route::get('/provinsi/{slug}/{kab}', [AnalitikProvinsiController::class, 'kabkota'])->where(['slug' => '[a-z0-9-]+', 'kab' => '[a-z0-9-]+'])->name('kabkota');
    });

    // Group Route Muzakki
    Route::prefix('muzakki')->name('muzakki.')->middleware('role:pemberi')->group(function () {
        Route::get('/dashboard', [MuzakkiController::class, 'index'])->name('dashboard');
        Route::get('/zakat-fitrah', [FitrahCheckoutController::class, 'index'])->name('fitrah');
        Route::post('/zakat-fitrah', [FitrahCheckoutController::class, 'store'])->name('fitrah.store');
        Route::get('/zakat-maal', [MaalCheckoutController::class, 'index'])->name('maal');
        Route::post('/zakat-maal', [MaalCheckoutController::class, 'store'])->name('maal.store');
        Route::post('/zakat-maal/draft', [MaalCheckoutController::class, 'saveDraft'])->name('maal.draft');
        Route::delete('/zakat-maal/draft', [MaalCheckoutController::class, 'destroyDraft'])->name('maal.draft.destroy');
        Route::get('/pembayaran/{id}', [SimulationPaymentController::class, 'show'])->whereNumber('id')->name('payment.show');
        Route::post('/pembayaran/{id}/batalkan', [SimulationPaymentController::class, 'cancel'])->whereNumber('id')->name('payment.cancel');
        Route::post('/pembayaran/{id}/metode', [SimulationPaymentController::class, 'chooseMethod'])->whereNumber('id')->name('payment.method');
        Route::post('/pembayaran/{id}/bayar', [SimulationPaymentController::class, 'confirm'])->whereNumber('id')->middleware('throttle:10,1')->name('payment.confirm');
        Route::get('/riwayat', [MuzakkiController::class, 'riwayat'])->name('riwayat');
        Route::get('/profil', [MuzakkiController::class, 'profil'])->name('profil');
        Route::post('/profil', [MuzakkiController::class, 'updateProfil'])->name('profil.update');
        Route::post('/profil/preferensi-notifikasi', [MuzakkiController::class, 'updateNotificationPreferences'])->name('profil.notifikasi');
    });

    // Group Route Panitia
    Route::prefix('panitia')->name('panitia.')->middleware('role:panitia')->group(function () {
        Route::get('/dashboard', [PanitiaController::class, 'index'])->name('dashboard');
        Route::get('/panti', [PantiVerificationController::class, 'index'])->name('panti.index');
        Route::patch('/panti/{id}', [PantiVerificationController::class, 'update'])->whereNumber('id')->name('panti.update');
        Route::get('/rekening', [BankChangeRequestController::class, 'index'])->name('rekening.index');
        Route::patch('/rekening/{id}', [BankChangeRequestController::class, 'review'])->whereNumber('id')->name('rekening.review');
        Route::get('/gudang', [InventoryController::class, 'index'])->name('gudang.index');
        Route::patch('/permintaan/{id}', [PermintaanPantiController::class, 'review'])->whereNumber('id')->name('permintaan.review');
        Route::get('/stok-gudang', [InventoryController::class, 'stockByWarehouse'])->name('stok.index');
        Route::post('/vendor', [InventoryController::class, 'storeVendor'])->name('vendor.store');
        Route::patch('/vendor/{id}', [InventoryController::class, 'updateVendor'])->whereNumber('id')->name('vendor.update');
        Route::delete('/vendor/{id}', [InventoryController::class, 'destroyVendor'])->whereNumber('id')->name('vendor.destroy');
        Route::post('/katalog', [InventoryController::class, 'storeKatalog'])->name('katalog.store');
        Route::delete('/katalog/{id}', [InventoryController::class, 'destroyKatalog'])->whereNumber('id')->name('katalog.destroy');
        Route::post('/pembelian/terima', [InventoryController::class, 'receive'])->name('pembelian.receive');
        Route::post('/pembelian/{id}/faktur', [InventoryController::class, 'uploadInvoice'])->whereNumber('id')->name('pembelian.faktur.store');
        Route::get('/pembelian/{id}/faktur', [InventoryController::class, 'invoice'])->whereNumber('id')->name('pembelian.faktur.show');
        Route::patch('/lot/{id}/koreksi', [InventoryController::class, 'adjust'])->whereNumber('id')->name('lot.adjust');
        Route::get('/distribusi', [DistributionController::class, 'index'])->name('distribusi.index');
        Route::post('/perjalanan', [DistributionController::class, 'createTrip'])->name('perjalanan.store');
        Route::delete('/perjalanan/{id}', [DistributionController::class, 'destroyTrip'])->whereNumber('id')->name('perjalanan.destroy');
        Route::post('/perjalanan/{id}/berangkat', [DistributionController::class, 'dispatch'])->whereNumber('id')->name('perjalanan.dispatch');
        Route::get('/perjalanan/{id}/manifest', [DistributionController::class, 'manifest'])->whereNumber('id')->name('perjalanan.manifest');
        Route::post('/titik', [DistributionController::class, 'addStop'])->name('titik.store');
        Route::patch('/titik/{id}/ongkir', [DistributionController::class, 'setActualShipping'])->whereNumber('id')->name('titik.ongkir');
        Route::post('/maal/{id}/alokasi', [DistributionController::class, 'allocateMaal'])->whereNumber('id')->name('maal.allocate');
        Route::get('/bukti', [HandoverEvidenceController::class, 'index'])->name('bukti.index');
        Route::post('/bukti/{id}', [HandoverEvidenceController::class, 'submitPanitia'])->whereNumber('id')->name('bukti.store');
        Route::get('/laporan', [OperationalReportController::class, 'index'])->name('laporan.index');
    });

    // Group Route Yayasan
    Route::prefix('yayasan')->name('yayasan.')->middleware('role:pj')->group(function () {
        Route::get('/dashboard', [YayasanController::class, 'dashboard'])->name('dashboard');
        Route::post('/daftar-panti', [YayasanController::class, 'storePanti'])->name('panti.store');
        Route::patch('/daftar-panti', [YayasanController::class, 'resubmitPanti'])->name('panti.resubmit');
        Route::post('/rekening', [BankChangeRequestController::class, 'store'])->name('rekening.store');
        Route::post('/permintaan', [PermintaanPantiController::class, 'store'])->name('permintaan.store');
        Route::post('/permintaan/{id}/tutup', [PermintaanPantiController::class, 'close'])->whereNumber('id')->name('permintaan.close');
        Route::post('/bukti/{id}', [HandoverEvidenceController::class, 'submitPj'])->whereNumber('id')->name('bukti.store');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('dashboard');
        Route::get('/audit', [AdminController::class, 'auditLog'])->name('audit.index');
        Route::post('/panitia', [AdminController::class, 'storePanitia'])->name('panitia.store');
        Route::patch('/panitia/{user}/aktif', [AdminController::class, 'setPanitiaActive'])->name('panitia.active');
        Route::post('/bank', [AdminController::class, 'storeBank'])->name('bank.store');
        Route::patch('/bank/{id}/aktif', [AdminController::class, 'setBankActive'])->whereNumber('id')->name('bank.active');
        Route::put('/pengaturan', [AdminController::class, 'setOperationalSettings'])->name('pengaturan.update');
        Route::post('/wilayah/aktifkan-semua', [AdminController::class, 'activateAllRegions'])->name('wilayah.activate-all');
        Route::put('/wilayah/{id}', [AdminController::class, 'setRegion'])->whereNumber('id')->name('wilayah.update');
        Route::post('/harga-emas', [AdminController::class, 'storeGoldPrice'])->name('harga-emas.store');
        Route::put('/konten-publik', [AdminController::class, 'setLandingContent'])->name('konten.update');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
