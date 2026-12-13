<?php

namespace App\Http\Controllers;

use App\Support\AnalitikDw;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Halaman analisis satu provinsi: drill-down dari peta Indonesia. Data dari zakat_dw.
 */
class AnalitikProvinsiController extends Controller
{
    public function show(string $slug): View
    {
        $nama = collect(require database_path('data/provinsi.php'))->pluck('provinsi')->first(fn ($p) => Str::slug($p) === $slug);
        abort_unless($nama, 404);
        $data = AnalitikDw::provinsi($nama);
        abort_unless($data, 404, 'Data warehouse belum diisi. Jalankan php artisan app:etl-dw.');

        return view('analitik.provinsi', ['p' => $data, 'slug' => $slug]);
    }

    /** Drill-down terakhir: satu kabupaten/kota dan panti di dalamnya. */
    public function kabkota(string $slug, string $kabSlug): View
    {
        $nama = collect(require database_path('data/provinsi.php'))->pluck('provinsi')->first(fn ($p) => Str::slug($p) === $slug);
        abort_unless($nama, 404);
        $kab = collect((require database_path('data/wilayah.php'))[$nama] ?? [])->first(fn ($k) => Str::slug($k) === $kabSlug);
        abort_unless($kab, 404);
        $data = AnalitikDw::kabkota($nama, $kab);
        abort_unless($data, 404, 'Data warehouse belum diisi. Jalankan php artisan app:etl-dw.');

        return view('analitik.kabkota', ['k' => $data, 'slug' => $slug]);
    }
}
