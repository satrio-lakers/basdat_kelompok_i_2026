<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Query OLAP untuk dashboard /analitik. Hanya membaca zakat_dw.
 *
 * Filter $f (semua opsional, sudah dinormalkan oleh filter()):
 *  - dari, sampai  : rentang bulan 'YYYY-MM' (slice waktu)
 *  - ramadan       : hanya hari-hari Ramadan (dim_waktu.is_ramadan)
 *  - per           : butir waktu grafik: tahun | kuartal | bulan | hari (roll-up / drill-down)
 *  - jenis         : 'fitrah' atau 'mal'
 *  - pulau, provinsi : wilayah (dim_lokasi)
 *  - kanal         : kanal pembayaran (khusus DW 3)
 * Fitrah selalu dalam kg beras, maal dalam rupiah; keduanya tidak pernah dijumlahkan.
 */
class OlapDw
{
    public const BUTIR = ['tahun' => 'Tahun', 'kuartal' => 'Kuartal', 'bulan' => 'Bulan', 'hari' => 'Hari'];

    /**
     * Normalkan masukan dashboard: preset periode → dari/sampai, butir waktu otomatis, dsb.
     *
     * @param  array<string, mixed>  $q
     * @return array<string, mixed>
     */
    public static function filter(array $q): array
    {
        [$awal, $akhir] = self::rentangData();
        $f = array_filter([
            'jenis' => $q['jenis'] ?? null, 'pulau' => $q['pulau'] ?? null, 'provinsi' => $q['provinsi'] ?? null,
            'kanal' => $q['kanal'] ?? null, 'periode' => $q['periode'] ?? null,
        ]);

        $periode = $q['periode'] ?? null;
        if ($periode === '12-bulan') {
            [$dari, $sampai] = [CarbonImmutable::parse($akhir.'-01')->subMonths(11)->format('Y-m'), $akhir];
        } elseif ($periode && preg_match('/^(tahun|ramadan)-(\d{4})$/', $periode, $m)) {
            if ($m[1] === 'tahun') {
                [$dari, $sampai] = ["$m[2]-01", "$m[2]-12"];
            } else {
                $idul = CarbonImmutable::parse(EtlDw::IDULFITRI[$m[2]] ?? "$m[2]-04-01");
                [$dari, $sampai] = [$idul->subDays(30)->format('Y-m'), $idul->format('Y-m')];
                $f['ramadan'] = true;
            }
        } else {
            [$dari, $sampai] = [$q['dari'] ?? $awal, $q['sampai'] ?? $akhir];
            unset($f['periode']);
        }
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $f['dari'] = max($dari, $awal);
        $f['sampai'] = min($sampai, $akhir);

        // Butir waktu: pilihan pengguna, atau otomatis menurut panjang rentang.
        $bulan = (int) CarbonImmutable::parse($f['dari'].'-01')->diffInMonths(CarbonImmutable::parse($f['sampai'].'-01')) + 1;
        $f['per'] = $q['per'] ?? match (true) {
            $bulan > 24 => 'tahun',
            $bulan > 3 => 'bulan',
            default => 'hari',
        };
        // Grafik per hari hanya masuk akal untuk rentang pendek.
        if ($f['per'] === 'hari' && $bulan > 3) {
            $f['per'] = 'bulan';
        }

        return $f;
    }

    /** Bulan pertama dan terakhir yang punya data. @return array{0: string, 1: string} 'YYYY-MM' */
    public static function rentangData(): array
    {
        $r = DB::connection('dw')->table('fakta_pembayaran')->selectRaw('MIN(waktu_key) AS a, MAX(waktu_key) AS b')->first();
        $ubah = fn ($k, $cadangan) => $k ? substr((string) $k, 0, 4).'-'.substr((string) $k, 4, 2) : $cadangan;

        return [$ubah($r->a ?? null, '2024-01'), $ubah($r->b ?? null, now('Asia/Jakarta')->format('Y-m'))];
    }

    /** Daftar bulan untuk dropdown Dari/Sampai. @return array<string, string> 'YYYY-MM' → 'Jan 2024' */
    public static function daftarBulan(): array
    {
        [$awal, $akhir] = self::rentangData();
        $hasil = [];
        for ($b = CarbonImmutable::parse($awal.'-01'); $b->format('Y-m') <= $akhir; $b = $b->addMonth()) {
            $hasil[$b->format('Y-m')] = $b->locale('id')->translatedFormat('M Y');
        }

        return $hasil;
    }

    /** Gabungkan fakta dengan dim_waktu dan terapkan rentang waktu. Kunci lama tahun/kuartal/bulan/hari tetap didukung (endpoint peta). */
    public static function waktu(Builder $q, array $f, string $kolom = 'f.waktu_key'): Builder
    {
        $q->join('dim_waktu as w', 'w.waktu_key', '=', $kolom);
        foreach (['tahun', 'kuartal', 'bulan', 'hari'] as $k) {
            if (! empty($f[$k])) {
                $q->where("w.$k", (int) $f[$k]);
            }
        }
        if (! empty($f['dari'])) {
            $q->where('w.waktu_key', '>=', (int) (str_replace('-', '', $f['dari']).'01'));
        }
        if (! empty($f['sampai'])) {
            $q->where('w.waktu_key', '<=', (int) (str_replace('-', '', $f['sampai']).'31'));
        }
        if (! empty($f['ramadan'])) {
            $q->where('w.is_ramadan', true);
        }

        return $q;
    }

    /** Gabungkan dim_lokasi (alias l) dan terapkan filter pulau/provinsi. */
    public static function wilayah(Builder $q, array $f, string $kolom = 'f.lokasi_key'): Builder
    {
        return $q->join('dim_lokasi as l', 'l.lokasi_key', '=', $kolom)
            ->when($f['pulau'] ?? null, fn ($q, $v) => $q->where('l.kelompok_wilayah', $v))
            ->when($f['provinsi'] ?? null, fn ($q, $v) => $q->where('l.provinsi', $v));
    }

    /** @return array<string, int> kode → jenis_zakat_key */
    public static function jenis(): array
    {
        return DB::connection('dw')->table('dim_jenis_zakat')->pluck('jenis_zakat_key', 'kode')->all();
    }

    private static function sliceJenis(Builder $q, array $f, array $jenis, string $kolom = 'f.jenis_zakat_key'): Builder
    {
        return $q->when($f['jenis'] ?? null, fn ($q, $kode) => $q->where($kolom, $jenis[$kode] ?? 0));
    }

    /** Ekspresi SQL kunci periode untuk butir waktu. */
    private static function kunciPeriode(string $per): string
    {
        return match ($per) {
            'tahun' => 'w.tahun',
            'kuartal' => 'w.tahun * 10 + w.kuartal',
            'bulan' => 'w.tahun * 100 + w.bulan',
            default => 'w.waktu_key',
        };
    }

    /**
     * Label periode dan filter untuk drill-down ke periode itu.
     *
     * @return array{label: string, turun: array<string, string>|null}
     */
    private static function periode(string $per, int $k): array
    {
        $bulan = fn (int $th, int $b) => CarbonImmutable::create($th, $b, 1)->locale('id');

        return match ($per) {
            'tahun' => ['label' => (string) $k, 'turun' => ['dari' => "$k-01", 'sampai' => "$k-12", 'per' => 'bulan']],
            'kuartal' => ['label' => 'K'.($k % 10).' '.intdiv($k, 10), 'turun' => ['dari' => $bulan(intdiv($k, 10), ($k % 10) * 3 - 2)->format('Y-m'), 'sampai' => $bulan(intdiv($k, 10), ($k % 10) * 3)->format('Y-m'), 'per' => 'bulan']],
            'bulan' => ['label' => $bulan(intdiv($k, 100), $k % 100)->translatedFormat('M Y'), 'turun' => ['dari' => $bulan(intdiv($k, 100), $k % 100)->format('Y-m'), 'sampai' => $bulan(intdiv($k, 100), $k % 100)->format('Y-m'), 'per' => 'hari']],
            default => ['label' => CarbonImmutable::createFromFormat('Ymd', (string) $k)->locale('id')->translatedFormat('j M'), 'turun' => null],
        };
    }

    /**
     * DW 1 Penyaluran: berapa yang dibayar, berapa yang sudah sampai di panti, dan ke panti mana.
     *
     * @return array<string, mixed>
     */
    public static function penyaluran(array $f, string $pivot = 'wilayah-waktu', ?string $wil = null): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        $kodeDari = array_flip($jenis);
        $dasar = fn () => self::wilayah(self::sliceJenis(self::waktu($dw->table('fakta_penyaluran as f'), $f), $f, $jenis), $f);

        $total = $dasar()->groupBy('f.jenis_zakat_key')
            ->selectRaw('f.jenis_zakat_key, COUNT(*) AS transaksi, SUM(f.beras_kg) AS kg, SUM(f.nilai_zakat_rp) AS rp,
                SUM(CASE WHEN f.is_tersalur = 1 THEN f.beras_kg ELSE 0 END) AS kg_tersalur,
                SUM(CASE WHEN f.is_tersalur = 1 THEN f.nilai_zakat_rp ELSE 0 END) AS rp_tersalur,
                AVG(f.lama_hari_salur) AS lama, COUNT(DISTINCT f.yayasan_key) AS panti')
            ->get()->keyBy(fn ($b) => $kodeDari[$b->jenis_zakat_key]);
        $ringkas = fn (string $kode) => [
            'transaksi' => (int) ($total[$kode]->transaksi ?? 0),
            'kg' => (float) ($total[$kode]->kg ?? 0), 'kg_tersalur' => (float) ($total[$kode]->kg_tersalur ?? 0),
            'rp' => (float) ($total[$kode]->rp ?? 0), 'rp_tersalur' => (float) ($total[$kode]->rp_tersalur ?? 0),
            'lama' => $total[$kode]->lama ?? null, 'panti' => (int) ($total[$kode]->panti ?? 0),
        ];

        $kunci = self::kunciPeriode($f['per']);
        $periode = $dasar()->groupByRaw($kunci)
            ->selectRaw("$kunci AS k,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.nilai_zakat_rp ELSE 0 END) AS rp", [$jenis['fitrah'] ?? 0, $jenis['mal'] ?? 0])
            ->orderByRaw($kunci)->get()
            ->map(fn ($p) => [...self::periode($f['per'], (int) $p->k), 'kg' => (float) $p->kg, 'rp' => (float) $p->rp])->all();

        $teratas = fn (string $kode, string $ukuran) => $dasar()
            ->where('f.jenis_zakat_key', $jenis[$kode] ?? 0)
            ->join('dim_yayasan as y', 'y.yayasan_key', '=', 'f.yayasan_key')
            ->groupBy('f.yayasan_key', 'y.nama', 'l.kab_kota', 'l.provinsi')
            ->selectRaw("y.nama, l.kab_kota, l.provinsi, SUM(f.$ukuran) AS nilai, COUNT(*) AS transaksi")
            ->orderByDesc('nilai')->limit(8)->get()->map(fn ($r) => (array) $r)->all();

        $status = $dasar()->groupBy('f.status_penyaluran')->selectRaw('f.status_penyaluran AS status, COUNT(*) AS jumlah')
            ->pluck('jumlah', 'status')->map(fn ($n) => (int) $n)->all();

        return [
            'fitrah' => $ringkas('fitrah'), 'maal' => $ringkas('mal'),
            'periode' => $periode,
            'teratas' => ['fitrah' => $teratas('fitrah', 'beras_kg'), 'maal' => $teratas('mal', 'nilai_zakat_rp')],
            'status' => $status,
            'pivot' => self::pivot($f, $pivot, $wil),
        ];
    }

    /** Tingkat wilayah bawaan pivot: satu tingkat di bawah filter wilayah (drill-down wilayah). */
    public static function wilayahBawaan(array $f): string
    {
        return ! empty($f['provinsi']) ? 'kab' : (! empty($f['pulau']) ? 'provinsi' : 'pulau');
    }

    /**
     * Tabel pivot DW 1: wilayah × waktu (atau ditukar). Sel memuat kg fitrah dan rupiah maal.
     *
     * @return array<string, mixed>
     */
    public static function pivot(array $f, string $arah = 'wilayah-waktu', ?string $wil = null): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        $wil ??= self::wilayahBawaan($f);
        $kolomWil = ['pulau' => 'l.kelompok_wilayah', 'provinsi' => 'l.provinsi', 'kab' => 'l.kab_kota'][$wil];
        // Kolom waktu tabel dibatasi: butir dinaikkan (roll-up) bila rentangnya terlalu panjang.
        $bulan = (int) CarbonImmutable::parse($f['dari'].'-01')->diffInMonths(CarbonImmutable::parse($f['sampai'].'-01')) + 1;
        $per = $f['per'];
        if ($per === 'hari' && $bulan > 1) {
            $per = 'bulan';
        }
        if ($per === 'bulan' && $bulan > 12) {
            $per = 'kuartal';
        }
        if ($per === 'kuartal' && $bulan > 36) {
            $per = 'tahun';
        }
        $kunci = self::kunciPeriode($per);

        $hasil = self::wilayah(self::sliceJenis(self::waktu($dw->table('fakta_penyaluran as f'), $f), $f, $jenis), $f)
            ->groupByRaw("$kolomWil, $kunci")
            ->selectRaw("$kolomWil AS wilayah, $kunci AS k,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.nilai_zakat_rp ELSE 0 END) AS rp", [$jenis['fitrah'] ?? 0, $jenis['mal'] ?? 0])
            ->get();

        $daftarWil = $hasil->pluck('wilayah')->unique()->sort()->values()->all();
        $daftarWaktu = $hasil->pluck('k')->unique()->sort()->values()->map(fn ($k) => self::periode($per, (int) $k)['label'])->all();
        $sel = [];
        foreach ($hasil as $h) {
            $waktu = self::periode($per, (int) $h->k)['label'];
            [$b, $k] = $arah === 'wilayah-waktu' ? [$h->wilayah, $waktu] : [$waktu, $h->wilayah];
            $sel[$b][$k] = ['kg' => (float) $h->kg, 'rp' => (float) $h->rp];
        }
        $namaWil = ['pulau' => 'Pulau', 'provinsi' => 'Provinsi', 'kab' => 'Kabupaten/kota'][$wil];

        return $arah === 'wilayah-waktu'
            ? ['baris' => $daftarWil, 'kolom' => $daftarWaktu, 'sel' => $sel, 'judul_baris' => $namaWil, 'wil' => $wil]
            : ['baris' => $daftarWaktu, 'kolom' => $daftarWil, 'sel' => $sel, 'judul_baris' => self::BUTIR[$per], 'wil' => $wil];
    }

    /**
     * DW 2 Aliran: dari provinsi mana muzakki membayar dan ke provinsi mana zakatnya sampai (wilayah = lokasi panti).
     *
     * @return array<string, mixed>
     */
    public static function aliran(array $f): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        $dasar = fn () => self::wilayah(self::sliceJenis(self::waktu($dw->table('fakta_aliran_zakat as f'), $f), $f, $jenis), $f, 'f.lokasi_panti_key');

        $jumlah = (int) $dasar()->count();
        $lintas = (int) $dasar()->where('f.is_lintas_provinsi', true)->count();
        $arus = $dasar()->where('f.is_lintas_provinsi', true)
            ->join('dim_lokasi as asal', 'asal.lokasi_key', '=', 'f.lokasi_muzakki_key')
            ->groupBy('asal.provinsi', 'l.provinsi')
            ->selectRaw('asal.provinsi AS asal, l.provinsi AS tujuan, COUNT(*) AS transaksi,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.nilai_zakat_rp ELSE 0 END) AS rp', [$jenis['fitrah'] ?? 0, $jenis['mal'] ?? 0])
            ->orderByDesc('transaksi')->limit(8)->get()->map(fn ($r) => (array) $r)->all();

        return ['transaksi' => $jumlah, 'lintas' => $lintas, 'arus' => $arus];
    }

    /**
     * DW 2 Pemerataan: indeks per kab/kota berpanti untuk seluruh rentang filter, dari fakta_pemerataan (butir bulan).
     * Rumus indeks dan kategorinya ada di IndeksPemerataan (sama dengan ETL dan peta). Fitrah dalam kg, maal dalam rupiah.
     *
     * @return array<string, array<string, mixed>|null> 'fitrah' / 'maal'; null bila jenis itu tidak dipilih di filter
     */
    public static function pemerataan(array $f): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        // Fakta ini berbutir bulan (kunci = tanggal 1), jadi irisan hari Ramadan tidak berlaku; rentang bulan tetap.
        $baris = self::wilayah(self::waktu($dw->table('fakta_pemerataan as f'), array_diff_key($f, ['ramadan' => 1])), $f)
            ->groupBy('f.jenis_zakat_key', 'f.lokasi_key', 'l.provinsi', 'l.kab_kota')
            ->selectRaw('f.jenis_zakat_key, l.provinsi, l.kab_kota, MAX(f.jumlah_panti) AS panti, MAX(f.mustahik_layak) AS mustahik,
                SUM(f.beras_diterima_kg) AS kg, SUM(f.uang_diterima_rp) AS rp')
            ->get()->groupBy('jenis_zakat_key');

        $hasil = [];
        foreach (['fitrah' => ['fitrah', 'kg'], 'maal' => ['mal', 'rp']] as $nama => [$kode, $ukuran]) {
            if (! empty($f['jenis']) && $f['jenis'] !== $kode) {
                $hasil[$nama] = null;

                continue;
            }
            $kab = collect($baris[$jenis[$kode] ?? 0] ?? [])->filter(fn ($r) => $r->panti > 0 && $r->mustahik > 0)->values();
            $provinsi = $kab->groupBy('provinsi')->map(fn ($g) => IndeksPemerataan::rataProvinsi(
                $g->map(fn ($r) => [(float) $r->{$ukuran}, (int) $r->mustahik])
            ));
            $kab = $kab->map(function ($r) use ($provinsi, $ukuran) {
                $indeks = IndeksPemerataan::hitung((float) $r->{$ukuran}, (int) $r->mustahik, $provinsi[$r->provinsi]);

                return ['provinsi' => $r->provinsi, 'kab_kota' => $r->kab_kota, 'panti' => (int) $r->panti, 'mustahik' => (int) $r->mustahik,
                    'diterima' => (float) $r->{$ukuran}, 'per_mustahik' => $r->{$ukuran} / $r->mustahik, 'indeks' => $indeks,
                    'kategori' => IndeksPemerataan::kategori($indeks)];
            });
            $hasil[$nama] = [
                'berpanti' => $kab->count(),
                'merata' => $kab->where('indeks', '>=', 50)->count(),
                'rata_indeks' => (int) round($kab->avg('indeks') ?? 0),
                'kategori' => collect(array_keys(IndeksPemerataan::KATEGORI))
                    ->mapWithKeys(fn ($k) => [$k => $kab->where('kategori', $k)->count()])->all(),
                'tertinggal' => $kab->sortBy([['indeks', 'asc'], ['mustahik', 'desc']])->take(8)->values()->all(),
            ];
        }

        return $hasil;
    }

    /**
     * DW 2 Muzakki: siapa yang berzakat, dari provinsi mana, dan seberapa sering (wilayah = lokasi panti, sama dengan arus).
     *
     * @return array<string, mixed>
     */
    public static function muzakki(array $f): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        $dasar = fn () => self::wilayah(self::sliceJenis(self::waktu($dw->table('fakta_aliran_zakat as f'), $f), $f, $jenis), $f, 'f.lokasi_panti_key');

        $kali = $dasar()->groupBy('f.muzakki_key')->selectRaw('COUNT(*) AS kali')->pluck('kali');
        $frekuensi = ['1×' => 0, '2×' => 0, '3×' => 0, '4× atau lebih' => 0];
        foreach ($kali as $n) {
            $frekuensi[$n >= 4 ? '4× atau lebih' : $n.'×']++;
        }

        $asal = $dasar()
            ->join('dim_lokasi as asal', 'asal.lokasi_key', '=', 'f.lokasi_muzakki_key')
            ->groupBy('asal.provinsi')
            ->selectRaw('asal.provinsi, COUNT(DISTINCT f.muzakki_key) AS muzakki, COUNT(*) AS transaksi,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.beras_kg ELSE 0 END) AS kg,
                SUM(CASE WHEN f.jenis_zakat_key = ? THEN f.nilai_zakat_rp ELSE 0 END) AS rp,
                SUM(CASE WHEN f.is_lintas_provinsi = 0 THEN 1 ELSE 0 END) AS sendiri', [$jenis['fitrah'] ?? 0, $jenis['mal'] ?? 0])
            ->orderByDesc('muzakki')->orderByDesc('transaksi')->limit(8)->get()
            ->map(fn ($r) => ['provinsi' => $r->provinsi, 'muzakki' => (int) $r->muzakki, 'transaksi' => (int) $r->transaksi,
                'kg' => (float) $r->kg, 'rp' => (float) $r->rp, 'sendiri' => (int) $r->sendiri])->all();

        return ['aktif' => $kali->count(), 'berulang' => $kali->filter(fn ($n) => $n > 1)->count(), 'frekuensi' => $frekuensi, 'asal' => $asal];
    }

    /**
     * DW 3 Pembayaran: kanal yang dipakai muzakki, berapa yang berhasil, dan kapan mereka membayar (wilayah = lokasi muzakki).
     *
     * @return array<string, mixed>
     */
    public static function pembayaran(array $f): array
    {
        $dw = DB::connection('dw');
        $jenis = self::jenis();
        $pakaiWilayah = ! empty($f['pulau']) || ! empty($f['provinsi']);
        $dasar = fn () => self::sliceJenis(self::waktu($dw->table('fakta_pembayaran as f'), $f), $f, $jenis)
            ->when($pakaiWilayah, fn ($q) => self::wilayah($q, $f, 'f.lokasi_muzakki_key'))
            ->join('dim_metode_pembayaran as m', 'm.metode_key', '=', 'f.metode_key')
            ->join('dim_status_pembayaran as s', 's.status_key', '=', 'f.status_key')
            ->when($f['kanal'] ?? null, fn ($q, $kanal) => $q->where('m.kanal', $kanal));

        $kanal = $dasar()->groupBy('m.kanal', 'm.nama_kanal')
            ->selectRaw('m.kanal, m.nama_kanal AS nama, COUNT(*) AS pesanan, SUM(f.is_berhasil) AS berhasil,
                SUM(CASE WHEN f.is_berhasil = 1 THEN f.total_dibayar_rp ELSE 0 END) AS rp,
                AVG(f.menit_sampai_bayar) AS menit')
            ->orderByDesc('berhasil')->get()
            ->map(fn ($k) => ['kanal' => $k->kanal, 'nama' => $k->nama, 'pesanan' => (int) $k->pesanan, 'berhasil' => (int) $k->berhasil,
                'rp' => (float) $k->rp, 'menit' => $k->menit !== null ? (float) $k->menit : null])->all();

        $status = $dasar()->groupBy('s.kode', 's.nama')->selectRaw('s.kode, s.nama, COUNT(*) AS jumlah')
            ->orderByDesc('jumlah')->get()->map(fn ($s) => ['kode' => $s->kode, 'nama' => $s->nama, 'jumlah' => (int) $s->jumlah])->all();

        $penyedia = $dasar()->where('f.is_berhasil', true)->groupBy('m.penyedia', 'm.kanal')
            ->selectRaw('m.penyedia AS nama, m.kanal, COUNT(*) AS jumlah')->orderByDesc('jumlah')->get()
            ->map(fn ($p) => ['nama' => $p->nama, 'kanal' => $p->kanal, 'jumlah' => (int) $p->jumlah])->all();

        $kunci = self::kunciPeriode($f['per']);
        $periode = [];
        foreach ($dasar()->where('f.is_berhasil', true)->groupByRaw("$kunci, m.kanal")
            ->selectRaw("$kunci AS k, m.kanal, COUNT(*) AS jumlah")->orderByRaw($kunci)->get() as $r) {
            $periode[(int) $r->k] ??= [...self::periode($f['per'], (int) $r->k), 'kanal' => [], 'total' => 0];
            $periode[(int) $r->k]['kanal'][$r->kanal] = (int) $r->jumlah;
            $periode[(int) $r->k]['total'] += (int) $r->jumlah;
        }

        $jam = array_fill(0, 24, 0);
        foreach ($dasar()->where('f.is_berhasil', true)->groupBy('f.jam')->selectRaw('f.jam, COUNT(*) AS jumlah')->get() as $r) {
            $jam[(int) $r->jam] = (int) $r->jumlah;
        }

        $menit = $dasar()->where('f.is_berhasil', true)->avg('f.menit_sampai_bayar');

        return [
            'pesanan' => array_sum(array_column($kanal, 'pesanan')),
            'berhasil' => array_sum(array_column($kanal, 'berhasil')),
            'rp' => array_sum(array_column($kanal, 'rp')),
            'menit' => $menit !== null ? (float) $menit : null,
            'kanal' => $kanal, 'status' => $status, 'penyedia' => $penyedia,
            'periode' => array_values($periode), 'jam' => $jam,
        ];
    }

    /** Pilihan dropdown wilayah. @return array{pulau: list<string>, provinsi: list<string>} */
    public static function daftarWilayah(?string $pulau = null): array
    {
        $dw = DB::connection('dw');

        return [
            'pulau' => $dw->table('dim_lokasi')->distinct()->orderBy('kelompok_wilayah')->pluck('kelompok_wilayah')->all(),
            'provinsi' => $dw->table('dim_lokasi')->when($pulau, fn ($q) => $q->where('kelompok_wilayah', $pulau))
                ->distinct()->orderBy('provinsi')->pluck('provinsi')->all(),
        ];
    }

    /** Tahun yang punya data (untuk preset periode). @return list<int> */
    public static function daftarTahun(): array
    {
        [$awal, $akhir] = self::rentangData();

        return range((int) substr($akhir, 0, 4), (int) substr($awal, 0, 4));
    }
}
