<?php

namespace App\Http\Controllers;

use App\Support\AnalitikDw;
use App\Support\EtlDw;
use App\Support\OlapDw;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Dashboard OLAP /analitik: satu halaman bertab, semuanya membaca data warehouse zakat_dw.
 * Ringkasan · Penyaluran (sudah sampai, berapa lama) · Pemerataan (ke mana, adil atau tidak)
 * · Muzakki (siapa dan dari mana) · Pembayaran (lewat kanal apa).
 */
class AnalitikController extends Controller
{
    public const TAB = ['ringkasan' => 'Ringkasan', 'penyaluran' => 'Penyaluran', 'pemerataan' => 'Pemerataan', 'muzakki' => 'Muzakki', 'pembayaran' => 'Pembayaran'];

    public function index(Request $request): View
    {
        $q = $request->validate([
            'tab' => ['nullable', 'in:'.implode(',', array_keys(self::TAB))],
            'periode' => ['nullable', 'regex:/^(12-bulan|tahun-\d{4}|ramadan-\d{4})$/'],
            'dari' => ['nullable', 'date_format:Y-m'],
            'sampai' => ['nullable', 'date_format:Y-m'],
            'per' => ['nullable', 'in:'.implode(',', array_keys(OlapDw::BUTIR))],
            'jenis' => ['nullable', 'in:fitrah,mal'],
            'pulau' => ['nullable', 'string', 'max:40'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kanal' => ['nullable', 'in:qris,va_bank,ewallet'],
            'pivot' => ['nullable', 'in:wilayah-waktu,waktu-wilayah'],
            'wil' => ['nullable', 'in:pulau,provinsi,kab'],
        ]);
        $tab = $q['tab'] ?? 'ringkasan';
        if ($tab !== 'pembayaran') {
            unset($q['kanal']); // kanal hanya ada di fakta pembayaran
        }

        try {
            $f = OlapDw::filter($q);
            $data = match ($tab) {
                'ringkasan' => ['nasional' => AnalitikDw::nasional($f), 'penyaluran' => OlapDw::penyaluran($f), 'pembayaran' => OlapDw::pembayaran($f)],
                'penyaluran' => ['penyaluran' => OlapDw::penyaluran($f)],
                'pemerataan' => ['merata' => OlapDw::pemerataan($f), 'penyaluran' => OlapDw::penyaluran($f, $q['pivot'] ?? 'wilayah-waktu', $q['wil'] ?? null)],
                'muzakki' => ['muzakki' => OlapDw::muzakki($f), 'aliran' => OlapDw::aliran($f)],
                'pembayaran' => ['pembayaran' => OlapDw::pembayaran($f)],
            };
            $pilihan = [
                'bulan' => OlapDw::daftarBulan(),
                'tahun' => OlapDw::daftarTahun(),
                'wilayah' => OlapDw::daftarWilayah($f['pulau'] ?? null),
            ];
            $etl = AnalitikDw::etlTerakhir();
        } catch (QueryException) {
            [$f, $data, $pilihan, $etl] = [[], null, null, null]; // zakat_dw belum dibuat atau belum diisi ETL
        }

        return view('analitik.index', compact('tab', 'q', 'f', 'data', 'pilihan', 'etl'));
    }

    /** Tombol "Perbarui data": jalankan ETL (full refresh) lalu kembali ke tampilan yang sama. */
    public function perbarui(): RedirectResponse
    {
        // ETL bisa > 30 dtk: batas waktu PHP disamakan dengan umur kunci, supaya request tidak mati di tengah lalu kunci tertahan.
        @set_time_limit(300);
        $kembali = back(fallback: route('analitik.index'));
        $kunci = Cache::lock('etl-dw', 300); // sama dengan perintah app:etl-dw
        if (! $kunci->get()) {
            return $kembali->with(['etl_jenis' => 'info', 'etl_pesan' => 'Pembaruan data sedang berjalan']);
        }

        try {
            $mulai = microtime(true);
            app(EtlDw::class)->jalankan();
            $pesan = sprintf('Data diperbarui (%s dtk)', number_format(microtime(true) - $mulai, 1, ',', '.'));

            return $kembali->with(['etl_jenis' => 'sukses', 'etl_pesan' => $pesan]);
        } catch (\Throwable $e) {
            report($e);

            return $kembali->with(['etl_jenis' => 'gagal', 'etl_pesan' => 'Gagal memperbarui data. Coba lagi atau cek log.']);
        } finally {
            $kunci->release();
        }
    }
}
