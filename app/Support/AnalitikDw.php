<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Query OLAP untuk halaman analitik. Hanya membaca zakat_dw.
 * Fitrah selalu dalam kg beras, maal dalam rupiah; keduanya tidak dijumlahkan.
 */
class AnalitikDw
{
    /**
     * Ringkasan seluruh Indonesia (roll-up ke tingkat nasional).
     *
     * @return array<string, mixed>
     */
    public static function nasional(array $f = []): array
    {
        $dw = DB::connection('dw');
        $jenis = $dw->table('dim_jenis_zakat')->pluck('jenis_zakat_key', 'kode');
        $semua = fn () => OlapDw::wilayah(OlapDw::waktu($dw->table('fakta_penyaluran as f'), $f), $f);

        $fakta = $semua()
            ->groupBy('jenis_zakat_key')
            ->selectRaw('jenis_zakat_key, COUNT(*) AS transaksi, SUM(nilai_zakat_rp) AS rp, SUM(beras_kg) AS kg,
                SUM(CASE WHEN is_tersalur = 1 THEN nilai_zakat_rp ELSE 0 END) AS rp_tersalur,
                SUM(CASE WHEN is_tersalur = 1 THEN beras_kg ELSE 0 END) AS kg_tersalur,
                COUNT(DISTINCT yayasan_key) AS panti')
            ->get()->keyBy('jenis_zakat_key');
        $fitrah = $fakta[$jenis['fitrah'] ?? 0] ?? null;
        $maal = $fakta[$jenis['mal'] ?? 0] ?? null;

        $lokasi = $dw->table('dim_lokasi')
            ->when($f['pulau'] ?? null, fn ($q, $v) => $q->where('kelompok_wilayah', $v))
            ->when($f['provinsi'] ?? null, fn ($q, $v) => $q->where('provinsi', $v));

        return [
            'wilayah' => self::cakupan($lokasi, $f),
            'fitrah' => ['kg' => (float) ($fitrah->kg ?? 0), 'kg_tersalur' => (float) ($fitrah->kg_tersalur ?? 0), 'transaksi' => (int) ($fitrah->transaksi ?? 0)],
            'maal' => ['rp' => (float) ($maal->rp ?? 0), 'rp_tersalur' => (float) ($maal->rp_tersalur ?? 0), 'transaksi' => (int) ($maal->transaksi ?? 0)],
            'panti_menerima' => (int) $semua()->distinct()->count('f.yayasan_key'),
            'provinsi_menerima' => (int) $semua()->distinct()->count('l.provinsi'),
            'etl' => $dw->table('etl_log')->where('status', 'berhasil')->latest('id')->value('selesai_at'),
        ];
    }

    /**
     * Analisis satu provinsi (drill-down nasional → provinsi → kab/kota).
     *
     * @return array<string, mixed>|null null bila provinsi tidak dikenal
     */
    public static function provinsi(string $nama): ?array
    {
        $dw = DB::connection('dw');
        $lokasi = $dw->table('dim_lokasi')->where('provinsi', $nama);
        $daftar = (clone $lokasi)->orderBy('kab_kota')->get(['lokasi_key', 'kab_kota', 'is_ibu_kota']);
        if ($daftar->isEmpty()) {
            return null;
        }
        $kunci = $daftar->pluck('lokasi_key');
        $jenis = $dw->table('dim_jenis_zakat')->pluck('kode', 'jenis_zakat_key');

        // Per kab/kota: panti mitra (dim_yayasan) dan zakat yang diterima (fakta_penyaluran), fitrah dan maal terpisah.
        $panti = $dw->table('dim_yayasan')->where('status_verif', 'verified')->where('is_active', true)->whereIn('lokasi_key', $kunci)
            ->groupBy('lokasi_key')->selectRaw('lokasi_key, COUNT(*) AS panti, SUM(mustahik_layak) AS mustahik')->get()->keyBy('lokasi_key');
        $terima = $dw->table('fakta_penyaluran')->whereIn('lokasi_key', $kunci)
            ->groupBy('lokasi_key', 'jenis_zakat_key')
            ->selectRaw('lokasi_key, jenis_zakat_key, SUM(nilai_zakat_rp) AS rp, SUM(beras_kg) AS kg, COUNT(DISTINCT yayasan_key) AS panti_menerima')
            ->get();
        $kab = [];
        foreach ($daftar as $l) {
            $kab[$l->lokasi_key] = ['nama' => $l->kab_kota, 'ibu_kota' => (bool) $l->is_ibu_kota, 'panti' => (int) ($panti[$l->lokasi_key]->panti ?? 0),
                'mustahik' => (int) ($panti[$l->lokasi_key]->mustahik ?? 0), 'fitrah_kg' => 0.0, 'maal_rp' => 0.0];
        }
        foreach ($terima as $t) {
            if ($jenis[$t->jenis_zakat_key] === 'fitrah') {
                $kab[$t->lokasi_key]['fitrah_kg'] += (float) $t->kg;
            } else {
                $kab[$t->lokasi_key]['maal_rp'] += (float) $t->rp;
            }
        }
        foreach ($kab as &$k) {
            $k['status'] = $k['fitrah_kg'] > 0 || $k['maal_rp'] > 0 ? 'menerima' : ($k['panti'] > 0 ? 'belum' : 'tanpa_panti');
        }
        unset($k);

        // Total provinsi.
        $total = $dw->table('fakta_penyaluran')->whereIn('lokasi_key', $kunci)
            ->groupBy('jenis_zakat_key')
            ->selectRaw('jenis_zakat_key, COUNT(*) AS transaksi, SUM(nilai_zakat_rp) AS rp, SUM(beras_kg) AS kg,
                SUM(CASE WHEN is_tersalur = 1 THEN nilai_zakat_rp ELSE 0 END) AS rp_tersalur,
                SUM(CASE WHEN is_tersalur = 1 THEN beras_kg ELSE 0 END) AS kg_tersalur')
            ->get()->keyBy(fn ($b) => $jenis[$b->jenis_zakat_key]);

        // Per bulan dan per tahun (roll-up waktu).
        $bulanan = $dw->table('fakta_penyaluran')
            ->join('dim_waktu', 'dim_waktu.waktu_key', '=', 'fakta_penyaluran.waktu_key')
            ->whereIn('lokasi_key', $kunci)
            ->groupBy('dim_waktu.tahun', 'dim_waktu.bulan', 'jenis_zakat_key')
            ->selectRaw('dim_waktu.tahun, dim_waktu.bulan, jenis_zakat_key, SUM(nilai_zakat_rp) AS rp, SUM(beras_kg) AS kg')
            ->get();
        $tahunan = $dw->table('fakta_penyaluran')
            ->join('dim_waktu', 'dim_waktu.waktu_key', '=', 'fakta_penyaluran.waktu_key')
            ->whereIn('lokasi_key', $kunci)
            ->groupBy('dim_waktu.tahun')
            ->selectRaw("dim_waktu.tahun, COUNT(DISTINCT yayasan_key) AS panti, COUNT(DISTINCT lokasi_key) AS kab,
                SUM(CASE WHEN jenis_zakat_key = ? THEN beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN jenis_zakat_key = ? THEN nilai_zakat_rp ELSE 0 END) AS rp", [$jenis->search('fitrah'), $jenis->search('mal')])
            ->orderBy('dim_waktu.tahun')
            ->get();

        $seri = [];
        $akhir = now('Asia/Jakarta');
        for ($b = \Carbon\CarbonImmutable::create(2024, 1, 1, 0, 0, 0, 'Asia/Jakarta'); $b->lessThanOrEqualTo($akhir); $b = $b->addMonth()) {
            $seri[$b->format('Y-m')] = ['tahun' => $b->year, 'bulan' => $b->month, 'kg' => 0.0, 'rp' => 0.0];
        }
        foreach ($bulanan as $m) {
            $k = sprintf('%04d-%02d', $m->tahun, $m->bulan);
            if (! isset($seri[$k])) {
                continue;
            }
            if ($jenis[$m->jenis_zakat_key] === 'fitrah') {
                $seri[$k]['kg'] += (float) $m->kg;
            } else {
                $seri[$k]['rp'] += (float) $m->rp;
            }
        }

        $info = collect(require database_path('data/provinsi.php'))->firstWhere('provinsi', $nama);

        return [
            'nama' => $nama,
            'ibu_kota' => $info['ibu_kota'] ?? null,
            'kelompok' => $info['kelompok'] ?? null,
            'cakupan' => self::cakupan($lokasi),
            'kab' => array_values($kab),
            'fitrah' => ['kg' => (float) ($total['fitrah']->kg ?? 0), 'kg_tersalur' => (float) ($total['fitrah']->kg_tersalur ?? 0), 'transaksi' => (int) ($total['fitrah']->transaksi ?? 0)],
            'maal' => ['rp' => (float) ($total['mal']->rp ?? 0), 'rp_tersalur' => (float) ($total['mal']->rp_tersalur ?? 0), 'transaksi' => (int) ($total['mal']->transaksi ?? 0)],
            'bulanan' => array_values($seri),
            'tahunan' => $tahunan->map(fn ($t) => ['tahun' => (int) $t->tahun, 'kg' => (float) $t->kg, 'rp' => (float) $t->rp, 'panti' => (int) $t->panti, 'kab' => (int) $t->kab])->all(),
            'panti_total' => array_sum(array_column($kab, 'panti')),
            'etl' => $dw->table('etl_log')->where('status', 'berhasil')->latest('id')->value('selesai_at'),
        ];
    }

    /**
     * Analisis satu kabupaten/kota: panti di dalamnya dan zakat yang sudah diterima tiap panti (drill-down terakhir).
     *
     * @return array<string, mixed>|null
     */
    public static function kabkota(string $provinsi, string $kab): ?array
    {
        $dw = DB::connection('dw');
        $lokasi = $dw->table('dim_lokasi')->where('provinsi', $provinsi)->where('kab_kota', $kab)->first();
        if (! $lokasi) {
            return null;
        }
        $jenis = $dw->table('dim_jenis_zakat')->pluck('jenis_zakat_key', 'kode');

        $terima = $dw->table('fakta_penyaluran')
            ->where('lokasi_key', $lokasi->lokasi_key)
            ->groupBy('yayasan_key')
            ->selectRaw('yayasan_key, COUNT(*) AS transaksi, MIN(waktu_key) AS pertama, MAX(waktu_key) AS terakhir,
                SUM(CASE WHEN jenis_zakat_key = ? THEN beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN jenis_zakat_key = ? AND is_tersalur = 1 THEN beras_kg ELSE 0 END) AS kg_tersalur,
                SUM(CASE WHEN jenis_zakat_key = ? THEN nilai_zakat_rp ELSE 0 END) AS rp,
                SUM(CASE WHEN jenis_zakat_key = ? AND is_tersalur = 1 THEN nilai_zakat_rp ELSE 0 END) AS rp_tersalur',
                [$jenis['fitrah'], $jenis['fitrah'], $jenis['mal'], $jenis['mal']])
            ->get()->keyBy('yayasan_key');

        // Panti mitra aktif ditambah panti yang pernah menerima walau kini nonaktif.
        $panti = $dw->table('dim_yayasan')->where('lokasi_key', $lokasi->lokasi_key)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status_verif', 'verified')->where('is_active', true))->orWhereIn('yayasan_key', $terima->keys()))
            ->orderBy('nama')->get();

        $tanggal = fn ($kunci) => $kunci ? \Carbon\CarbonImmutable::createFromFormat('Ymd', (string) $kunci)->locale('id')->translatedFormat('j F Y') : null;
        $daftar = $panti->map(function ($y) use ($terima, $tanggal) {
            $t = $terima[$y->yayasan_key] ?? null;

            return [
                'nama' => $y->nama, 'mustahik' => (int) $y->mustahik_layak, 'aktif' => (bool) $y->is_active,
                'transaksi' => (int) ($t->transaksi ?? 0),
                'kg' => (float) ($t->kg ?? 0), 'kg_tersalur' => (float) ($t->kg_tersalur ?? 0),
                'rp' => (float) ($t->rp ?? 0), 'rp_tersalur' => (float) ($t->rp_tersalur ?? 0),
                'pertama' => $tanggal($t->pertama ?? null), 'terakhir' => $tanggal($t->terakhir ?? null),
            ];
        })->sortByDesc(fn ($p) => [$p['transaksi'] > 0, $p['rp'] + $p['kg'] * 15000])->values()->all();

        $jumlah = fn ($k) => array_sum(array_column($daftar, $k));

        return [
            'provinsi' => $provinsi, 'nama' => $kab, 'ibu_kota' => (bool) $lokasi->is_ibu_kota,
            'panti' => $daftar,
            'panti_menerima' => count(array_filter($daftar, fn ($p) => $p['transaksi'] > 0)),
            'mustahik' => $jumlah('mustahik'),
            'fitrah' => ['kg' => $jumlah('kg'), 'kg_tersalur' => $jumlah('kg_tersalur')],
            'maal' => ['rp' => $jumlah('rp'), 'rp_tersalur' => $jumlah('rp_tersalur')],
            'transaksi' => $jumlah('transaksi'),
            'etl' => $dw->table('etl_log')->where('status', 'berhasil')->latest('id')->value('selesai_at'),
        ];
    }

    /** Waktu selesai ETL terakhir yang berhasil (UTC), atau null. */
    public static function etlTerakhir(): ?string
    {
        return DB::connection('dw')->table('etl_log')->where('status', 'berhasil')->latest('id')->value('selesai_at');
    }

    /** 7265 → "7,3 ton"; di bawah 1 ton tetap kg. */
    public static function beras(float $kg): string
    {
        return $kg >= 1000 ? number_format($kg / 1000, 1, ',', '.').' ton' : number_format($kg, 0, ',', '.').' kg';
    }

    /** 7442966375 → "Rp7,44 miliar". */
    public static function rupiah(float $rp): string
    {
        return match (true) {
            $rp >= 1e12 => 'Rp'.number_format($rp / 1e12, 2, ',', '.').' triliun',
            $rp >= 1e9 => 'Rp'.number_format($rp / 1e9, 2, ',', '.').' miliar',
            $rp >= 1e6 => 'Rp'.number_format($rp / 1e6, 1, ',', '.').' juta',
            default => 'Rp'.number_format($rp, 0, ',', '.'),
        };
    }

    /**
     * Cakupan wilayah: kab/kota yang sudah menerima zakat, yang punya panti tapi belum, dan yang belum punya panti.
     * "Punya panti" diambil dari dim_yayasan (panti terverifikasi dan aktif).
     *
     * @return array{total: int, menerima: int, belum: int, tanpa_panti: int}
     */
    public static function cakupan($lokasi, array $f = []): array
    {
        $dw = DB::connection('dw');
        $kunci = (clone $lokasi)->pluck('lokasi_key');
        $menerima = OlapDw::waktu($dw->table('fakta_penyaluran as f'), $f)->whereIn('f.lokasi_key', $kunci)
            ->when($f['jenis'] ?? null, fn ($q, $kode) => $q->where('f.jenis_zakat_key', $dw->table('dim_jenis_zakat')->where('kode', $kode)->value('jenis_zakat_key') ?? 0))
            ->distinct()->pluck('f.lokasi_key');
        $berpanti = $dw->table('dim_yayasan')->where('status_verif', 'verified')->where('is_active', true)->whereIn('lokasi_key', $kunci)->distinct()->pluck('lokasi_key');
        $menerimaSet = $menerima->flip();
        $belum = $berpanti->reject(fn ($k) => isset($menerimaSet[$k]))->count();
        $total = $kunci->count();

        return ['total' => $total, 'menerima' => $menerima->count(), 'belum' => $belum, 'tanpa_panti' => $total - $menerima->count() - $belum];
    }
}
