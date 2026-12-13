<?php

namespace App\Http\Controllers;

use App\Support\IndeksPemerataan;
use App\Support\OlapDw;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Data warna peta 3D (JSON) untuk tab DW 2 dashboard /analitik. Hanya membaca data warehouse zakat_dw.
 */
class PetaZakatController extends Controller
{
    public function data(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'kuartal' => ['nullable', 'integer', 'between:1,4'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'hari' => ['nullable', 'integer', 'between:1,31'],
            'jenis' => ['nullable', 'in:fitrah,mal'],
            'dari' => ['nullable', 'date_format:Y-m'],
            'sampai' => ['nullable', 'date_format:Y-m'],
            'ramadan' => ['nullable', 'boolean'],
        ]);

        // Semua dari data warehouse: panti dari dim_yayasan, zakat dari fakta_penyaluran (tanggal bayar WIB di dim_waktu).
        $dw = DB::connection('dw');
        $panti = $dw->table('dim_yayasan as y')
            ->join('dim_lokasi as l', 'l.lokasi_key', '=', 'y.lokasi_key')
            ->where('y.status_verif', 'verified')
            ->where('y.is_active', true)
            ->groupBy('l.provinsi', 'l.kab_kota')
            ->selectRaw('l.provinsi, l.kab_kota, COUNT(*) AS panti, SUM(y.mustahik_layak) AS mustahik')
            ->get();

        $jenis = $dw->table('dim_jenis_zakat')->pluck('jenis_zakat_key', 'kode');
        // nilai_zakat_rp sudah tanpa biaya admin dan ongkos kirim untuk fitrah (diatur ETL).
        $masuk = OlapDw::waktu($dw->table('fakta_penyaluran as f'), $filter)
            ->join('dim_lokasi as l', 'l.lokasi_key', '=', 'f.lokasi_key')
            ->when($filter['jenis'] ?? null, fn ($q, $kode) => $q->where('f.jenis_zakat_key', $jenis[$kode] ?? 0))
            ->groupBy('l.provinsi', 'l.kab_kota')
            ->selectRaw('l.provinsi, l.kab_kota,
                SUM(f.nilai_zakat_rp) AS uang,
                SUM(CASE WHEN f.is_tersalur = 1 THEN f.nilai_zakat_rp ELSE 0 END) AS uang_tersalur,
                SUM(f.beras_kg) AS beras,
                SUM(CASE WHEN f.is_tersalur = 1 THEN f.beras_kg ELSE 0 END) AS beras_tersalur,
                COUNT(*) AS transaksi')
            ->get();

        $kosong = ['panti' => 0, 'mustahik' => 0, 'uang' => 0.0, 'uang_tersalur' => 0.0, 'beras' => 0.0, 'beras_tersalur' => 0.0, 'transaksi' => 0];
        $kabkota = [];
        foreach ($panti as $b) {
            $kabkota[$b->provinsi][$b->kab_kota] = [...$kosong, 'panti' => (int) $b->panti, 'mustahik' => (int) $b->mustahik];
        }
        // Zakat ke panti yang kini nonaktif tetap dihitung.
        foreach ($masuk as $b) {
            $baris = $kabkota[$b->provinsi][$b->kab_kota] ?? $kosong;
            foreach (['uang', 'uang_tersalur', 'beras', 'beras_tersalur'] as $kolom) {
                $baris[$kolom] = round((float) $b->{$kolom}, 2);
            }
            $baris['transaksi'] = (int) $b->transaksi;
            $kabkota[$b->provinsi][$b->kab_kota] = $baris;
        }

        $provinsi = [];
        foreach (require database_path('data/provinsi.php') as $info) {
            $nama = $info['provinsi'];
            $wilayah = collect($kabkota[$nama] ?? []);
            $jumlah = collect($kosong)->map(fn ($nol, $kolom) => $wilayah->sum($kolom))->all();
            $provinsi[$nama] = [
                ...$jumlah,
                'ibu_kota' => $info['ibu_kota'],
                'wilayah_berpanti' => $wilayah->where('panti', '>', 0)->count(),
                'wilayah_menerima' => $wilayah->filter(fn ($w) => $w['transaksi'] > 0)->count(),
            ];
            foreach (['uang', 'beras'] as $dasar) {
                $rata = IndeksPemerataan::rataProvinsi($wilayah->map(fn ($w) => [$w[$dasar], $w['mustahik']]));
                foreach ($wilayah as $namaWilayah => $w) {
                    $indeks = IndeksPemerataan::hitung($w[$dasar], $w['mustahik'], $rata);
                    $kabkota[$nama][$namaWilayah]['indeks_'.$dasar] = $indeks;
                    $kabkota[$nama][$namaWilayah]['kategori_'.$dasar] = $this->kategoriPeta($indeks, $w['panti']);
                }
            }
        }

        return response()->json(['provinsi' => $provinsi, 'kabkota' => (object) $kabkota]);
    }

    /** Kategori dari IndeksPemerataan, dengan nama kunci warna di resources/js/peta/data.js. */
    private function kategoriPeta(int $indeks, int $panti): string
    {
        if ($indeks === 0) {
            return $panti > 0 ? 'belum' : 'tanpa_panti';
        }

        $kategori = IndeksPemerataan::kategori($indeks); // cukup, kurang, sangat_kurang dipakai apa adanya

        return $kategori === 'sangat_terjangkau' ? 'sangat' : $kategori;
    }
}
