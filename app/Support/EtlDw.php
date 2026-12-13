<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * ETL full refresh: zakat_uas (website) → zakat_dw (data warehouse).
 *
 * Extract  : baca tabel website.
 * Transform: ubah ke WIB, cari surrogate key dimensi, hitung nilai zakat dan pemerataan.
 * Load     : kosongkan tabel DW lalu isi ulang berkelompok.
 */
class EtlDw
{
    public const IDULFITRI = ['2024' => '2024-04-10', '2025' => '2025-03-31', '2026' => '2026-03-20', '2027' => '2027-03-10'];

    private const NAMA_HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private const NAMA_BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private Connection $dw;

    /** @var array<string, int> "provinsi|kab_kota" => lokasi_key */
    private array $lokasi = [];

    /** @var array<string, int> */
    private array $jenis = [];

    /** @var array<int, int> yayasan_id => yayasan_key */
    private array $yayasan = [];

    /** @var array<int, int> user_id => muzakki_key */
    private array $muzakki = [];

    /** @var array<string, int> kode => metode_key ('' = belum dipilih) */
    private array $metode = [];

    /** @var array<string, int> */
    private array $status = [];

    /** @var array<string, int> jumlah baris per tabel */
    private array $jumlah = [];

    public function __construct()
    {
        $this->dw = DB::connection('dw');
    }

    /** @return array<string, int> */
    public function jalankan(): array
    {
        $logId = $this->dw->table('etl_log')->insertGetId(['mulai_at' => now(), 'status' => 'berjalan']);
        try {
            // Satu transaksi: pembaca tetap melihat data lama sampai data baru siap, dan gagal = data lama utuh.
            $this->dw->transaction(function () {
                $this->kosongkan();
                $this->dimensi();
                $this->fakta();
            });
            $this->dw->table('etl_log')->where('id', $logId)->update(['selesai_at' => now(), 'status' => 'berhasil', 'jumlah_baris' => json_encode($this->jumlah)]);
        } catch (\Throwable $e) {
            $this->dw->table('etl_log')->where('id', $logId)->update(['selesai_at' => now(), 'status' => 'gagal', 'pesan' => mb_substr($e->getMessage(), 0, 2000)]);
            throw $e;
        }

        return $this->jumlah;
    }

    private function kosongkan(): void
    {
        foreach (['fakta_pembayaran', 'fakta_pemerataan', 'fakta_aliran_zakat', 'fakta_penyaluran',
            'dim_muzakki', 'dim_yayasan', 'dim_lokasi', 'dim_waktu', 'dim_jenis_zakat', 'dim_metode_pembayaran', 'dim_status_pembayaran'] as $tabel) {
            $this->dw->table($tabel)->delete();
        }
    }

    // ---------------------------------------------------------------- dimensi

    protected function dimensi(): void
    {
        $this->dimWaktu();
        $this->dimLokasi();

        foreach ([['fitrah', 'Zakat fitrah', 'kg'], ['mal', 'Zakat maal', 'rupiah']] as [$kode, $nama, $satuan]) {
            $this->jenis[$kode] = $this->dw->table('dim_jenis_zakat')->insertGetId(['kode' => $kode, 'nama' => $nama, 'satuan_salur' => $satuan], 'jenis_zakat_key');
        }

        foreach ([['simulated_paid', 'Berhasil dibayar', true], ['pending', 'Menunggu pembayaran', false], ['cancelled', 'Dibatalkan', false], ['expired', 'Kedaluwarsa', false]] as [$kode, $nama, $ok]) {
            $this->status[$kode] = $this->dw->table('dim_status_pembayaran')->insertGetId(['kode' => $kode, 'nama' => $nama, 'is_berhasil' => $ok], 'status_key');
        }

        $namaKanal = ['qris' => 'QRIS', 'va_bank' => 'Virtual Account', 'ewallet' => 'E-wallet'];
        $this->metode[''] = $this->dw->table('dim_metode_pembayaran')->insertGetId(['kode' => 'BELUM', 'kanal' => 'belum', 'nama_kanal' => 'Belum dipilih', 'penyedia' => 'Belum dipilih'], 'metode_key');
        foreach (DB::table('metode_pembayaran')->orderBy('urutan')->orderBy('id')->get() as $m) {
            $this->metode[$m->kode] = $this->dw->table('dim_metode_pembayaran')->insertGetId([
                'kode' => $m->kode, 'kanal' => $m->kanal, 'nama_kanal' => $namaKanal[$m->kanal] ?? $m->kanal, 'penyedia' => $m->nama,
            ], 'metode_key');
        }

        $gudang = DB::table('wilayah_layanan')->join('gudang', 'gudang.id', '=', 'wilayah_layanan.gudang_id')->pluck('gudang.nama', 'wilayah_layanan.id');
        $baris = [];
        foreach (DB::table('yayasan')->orderBy('id')->get() as $y) {
            $baris[] = [
                'yayasan_id' => $y->id, 'nama' => $y->nama, 'lokasi_key' => $this->kunciLokasi($y->provinsi, $y->kota_kabupaten),
                'gudang' => $gudang[$y->wilayah_layanan_id] ?? null, 'mustahik_layak' => (int) $y->jumlah_mustahik_layak,
                'status_verif' => $y->status_verif, 'is_active' => (bool) $y->is_active,
            ];
        }
        $this->sisip('dim_yayasan', $baris);
        $this->yayasan = $this->dw->table('dim_yayasan')->pluck('yayasan_key', 'yayasan_id')->all();

        $sekarang = now('Asia/Jakarta');
        $baris = [];
        foreach (DB::table('user')->where('role', 'pemberi')->orderBy('id')->get(['id', 'gender', 'tggl_lahir', 'provinsi', 'kota_kabupaten']) as $u) {
            $umur = $u->tggl_lahir ? CarbonImmutable::parse($u->tggl_lahir)->diffInYears($sekarang) : null;
            $baris[] = [
                'user_id' => $u->id,
                'kode_samaran' => sprintf('MZK-%06d', $u->id),
                'gender' => ['L' => 'Laki-laki', 'P' => 'Perempuan'][$u->gender] ?? 'Tidak diisi',
                'kelompok_umur' => match (true) {
                    $umur === null => 'Tidak diketahui',
                    $umur < 25 => '< 25 tahun',
                    $umur < 40 => '25–39 tahun',
                    $umur < 55 => '40–54 tahun',
                    default => '55+ tahun',
                },
                'lokasi_key' => $u->provinsi && $u->kota_kabupaten ? $this->kunciLokasi($u->provinsi, $u->kota_kabupaten) : null,
            ];
        }
        $this->sisip('dim_muzakki', $baris);
        $this->muzakki = $this->dw->table('dim_muzakki')->pluck('muzakki_key', 'user_id')->all();

        foreach (['dim_jenis_zakat', 'dim_status_pembayaran', 'dim_metode_pembayaran', 'dim_lokasi'] as $tabel) {
            $this->jumlah[$tabel] = $this->dw->table($tabel)->count();
        }
    }

    /** Satu baris per tanggal dari Januari 2024 (atau transaksi pertama) sampai akhir tahun berjalan. */
    private function dimWaktu(): void
    {
        $pertama = collect([DB::table('transaksi_zakat')->min('created_at'), DB::table('transaksi_zakat')->min('paid_at')])->filter()->min();
        $awal = CarbonImmutable::parse('2024-01-01', 'Asia/Jakarta');
        if ($pertama && CarbonImmutable::parse($pertama, 'UTC')->timezone('Asia/Jakarta')->lessThan($awal)) {
            $awal = CarbonImmutable::parse($pertama, 'UTC')->timezone('Asia/Jakarta')->startOfYear();
        }
        $akhir = now('Asia/Jakarta')->endOfYear();
        $baris = [];
        for ($h = $awal->startOfDay(); $h->lessThanOrEqualTo($akhir); $h = $h->addDay()) {
            $idul = isset(self::IDULFITRI[(string) $h->year]) ? CarbonImmutable::parse(self::IDULFITRI[(string) $h->year], 'Asia/Jakarta') : null;
            $menuju = $idul && $h->lessThan($idul) ? (int) $h->diffInDays($idul) : null;
            $baris[] = [
                'waktu_key' => (int) $h->format('Ymd'), 'tanggal' => $h->toDateString(), 'hari' => $h->day,
                'nama_hari' => self::NAMA_HARI[$h->dayOfWeekIso], 'minggu' => $h->isoWeek, 'bulan' => $h->month,
                'nama_bulan' => self::NAMA_BULAN[$h->month], 'kuartal' => $h->quarter, 'tahun' => $h->year,
                'is_akhir_pekan' => $h->isWeekend(), 'is_ramadan' => $menuju !== null && $menuju <= 30,
                'hari_menuju_idulfitri' => $menuju !== null && $menuju <= 60 ? $menuju : null,
            ];
        }
        $this->sisip('dim_waktu', $baris);
    }

    /** Semua kab/kota dari form registrasi, termasuk yang belum punya panti. */
    private function dimLokasi(): void
    {
        $info = collect(require database_path('data/provinsi.php'))->keyBy('provinsi');
        $baris = [];
        foreach (require database_path('data/wilayah.php') as $provinsi => $daftar) {
            foreach ($daftar as $kab) {
                $baris[] = ['kelompok_wilayah' => $info[$provinsi]['kelompok'] ?? 'Lainnya', 'provinsi' => $provinsi, 'kab_kota' => $kab, 'is_ibu_kota' => ($info[$provinsi]['ibu_kota'] ?? null) === $kab];
            }
        }
        $this->sisip('dim_lokasi', $baris);
        foreach ($this->dw->table('dim_lokasi')->get(['lokasi_key', 'provinsi', 'kab_kota']) as $l) {
            $this->lokasi[$l->provinsi.'|'.$l->kab_kota] = $l->lokasi_key;
        }
    }

    /** Lokasi yang tidak ada di daftar form (data lama) ditambahkan agar tidak hilang dari DW. */
    private function kunciLokasi(string $provinsi, string $kab): int
    {
        return $this->lokasi[$provinsi.'|'.$kab] ??= $this->dw->table('dim_lokasi')->insertGetId([
            'kelompok_wilayah' => collect(require database_path('data/provinsi.php'))->firstWhere('provinsi', $provinsi)['kelompok'] ?? 'Lainnya',
            'provinsi' => $provinsi, 'kab_kota' => $kab, 'is_ibu_kota' => false,
        ], 'lokasi_key');
    }

    private function sisip(string $tabel, array $baris): void
    {
        foreach (array_chunk($baris, 500) as $kelompok) {
            $this->dw->table($tabel)->insert($kelompok);
        }
        $this->jumlah[$tabel] = count($baris);
    }

    private function wib(?string $utc): ?CarbonImmutable
    {
        return $utc ? CarbonImmutable::parse($utc, 'UTC')->timezone('Asia/Jakarta') : null;
    }

    private function kunciWaktu(CarbonImmutable $wib): int
    {
        return (int) $wib->format('Ymd');
    }

    // ---------------------------------------------------------------- fakta (bagian 2)

    private function fakta(): void
    {
        // Tanggal penyaluran selesai per transaksi (bukti kedua pihak lengkap).
        $selesaiAt = DB::table('penyaluran')
            ->join('alokasi_transaksi', 'alokasi_transaksi.id', '=', 'penyaluran.alokasi_transaksi_id')
            ->groupBy('alokasi_transaksi.transaksi_id')
            ->selectRaw('alokasi_transaksi.transaksi_id, MAX(penyaluran.created_at) AS selesai_at')
            ->pluck('selesai_at', 'transaksi_id');

        $transaksi = DB::table('transaksi_zakat')
            ->join('yayasan', 'yayasan.id', '=', 'transaksi_zakat.yayasan_id')
            ->join('user', 'user.id', '=', 'transaksi_zakat.user_id')
            ->leftJoin('transaksi_fitrah', 'transaksi_fitrah.transaksi_id', '=', 'transaksi_zakat.id')
            ->orderBy('transaksi_zakat.id')
            ->get([
                'transaksi_zakat.*', 'yayasan.provinsi AS panti_provinsi', 'yayasan.kota_kabupaten AS panti_kab',
                'user.provinsi AS muzakki_provinsi', 'user.kota_kabupaten AS muzakki_kab', 'user.role AS user_role',
                'transaksi_fitrah.total_beras_kg', 'transaksi_fitrah.jumlah_jiwa',
            ]);

        $penyaluran = $aliran = $pembayaran = [];
        foreach ($transaksi as $t) {
            $fitrah = $t->jenis_zakat === 'fitrah';
            // Fitrah dinilai dari berasnya saja; maal = total yang dibayar.
            $nilai = $fitrah ? (float) $t->total_nominal - (float) $t->biaya_admin_snapshot - (float) $t->ongkir_snapshot : (float) $t->total_nominal;
            $kg = $fitrah ? (float) $t->total_beras_kg : 0.0;
            $lokasiPanti = $this->kunciLokasi($t->panti_provinsi, $t->panti_kab);
            $lokasiMuzakki = $t->muzakki_provinsi && $t->muzakki_kab ? $this->kunciLokasi($t->muzakki_provinsi, $t->muzakki_kab) : null;
            $dibayar = $this->wib($t->paid_at);
            $dibuat = $this->wib($t->created_at) ?? $dibayar ?? now('Asia/Jakarta');
            $berhasil = $t->status_pembayaran === 'simulated_paid';

            $pembayaran[] = [
                'transaksi_id' => $t->id, 'waktu_key' => $this->kunciWaktu($dibuat), 'jam' => $dibuat->hour,
                'metode_key' => $this->metode[$t->metode_pembayaran ?? ''] ?? $this->metode[''],
                'jenis_zakat_key' => $this->jenis[$t->jenis_zakat], 'status_key' => $this->status[$t->status_pembayaran] ?? $this->status['pending'],
                'lokasi_muzakki_key' => $lokasiMuzakki, 'total_dibayar_rp' => $t->total_nominal, 'nilai_zakat_rp' => round($nilai, 2),
                'is_berhasil' => $berhasil, 'menit_sampai_bayar' => $berhasil && $dibayar ? max(0, (int) $dibuat->diffInMinutes($dibayar)) : null,
            ];
            if (! $berhasil || ! $dibayar) {
                continue;
            }

            $selesai = $this->wib($selesaiAt[$t->id] ?? null);
            $penyaluran[] = [
                'transaksi_id' => $t->id, 'waktu_key' => $this->kunciWaktu($dibayar), 'yayasan_key' => $this->yayasan[$t->yayasan_id],
                'jenis_zakat_key' => $this->jenis[$t->jenis_zakat], 'lokasi_key' => $lokasiPanti, 'nilai_zakat_rp' => round($nilai, 2),
                'beras_kg' => $kg, 'jumlah_jiwa' => (int) ($t->jumlah_jiwa ?? 0), 'is_tersalur' => $t->status_penyaluran === 'selesai',
                'status_penyaluran' => $t->status_penyaluran, 'lama_hari_salur' => $selesai ? (int) $dibayar->startOfDay()->diffInDays($selesai->startOfDay()) : null,
            ];
            if (isset($this->muzakki[$t->user_id])) {
                $aliran[] = [
                    'transaksi_id' => $t->id, 'waktu_key' => $this->kunciWaktu($dibayar), 'muzakki_key' => $this->muzakki[$t->user_id],
                    'lokasi_muzakki_key' => $lokasiMuzakki, 'lokasi_panti_key' => $lokasiPanti, 'yayasan_key' => $this->yayasan[$t->yayasan_id],
                    'jenis_zakat_key' => $this->jenis[$t->jenis_zakat], 'nilai_zakat_rp' => round($nilai, 2), 'beras_kg' => $kg,
                    'is_lintas_provinsi' => $t->muzakki_provinsi !== null && $t->muzakki_provinsi !== $t->panti_provinsi,
                ];
            }
        }
        $this->sisip('fakta_pembayaran', $pembayaran);
        $this->sisip('fakta_penyaluran', $penyaluran);
        $this->sisip('fakta_aliran_zakat', $aliran);
        $this->pemerataan($penyaluran);
        $this->jumlah['dim_lokasi'] = $this->dw->table('dim_lokasi')->count();
    }

    /**
     * Pemerataan per kab/kota (yang punya panti aktif) × bulan × jenis zakat.
     * Rumus indeks dan kategorinya ada di IndeksPemerataan.
     */
    private function pemerataan(array $penyaluran): void
    {
        $panti = DB::table('yayasan')->where('status_verif', 'verified')->where('is_active', true)
            ->groupBy('provinsi', 'kota_kabupaten')
            ->selectRaw('provinsi, kota_kabupaten, COUNT(*) AS jumlah, SUM(jumlah_mustahik_layak) AS mustahik')
            ->get();
        $kab = [];
        foreach ($panti as $p) {
            $kab[$this->kunciLokasi($p->provinsi, $p->kota_kabupaten)] = ['provinsi' => $p->provinsi, 'panti' => (int) $p->jumlah, 'mustahik' => (int) $p->mustahik];
        }

        $isi = []; // [lokasi][bulan][jenis] => [rp, rp_salur, kg, kg_salur]
        foreach ($penyaluran as $f) {
            $bulan = intdiv($f['waktu_key'], 100) * 100 + 1;
            $sel = &$isi[$f['lokasi_key']][$bulan][$f['jenis_zakat_key']];
            $sel ??= [0.0, 0.0, 0.0, 0.0];
            $sel[0] += $f['nilai_zakat_rp'];
            $sel[2] += $f['beras_kg'];
            if ($f['is_tersalur']) {
                $sel[1] += $f['nilai_zakat_rp'];
                $sel[3] += $f['beras_kg'];
            }
            unset($sel);
            // Panti yang kini nonaktif tetap dihitung penerimaannya.
            $kab[$f['lokasi_key']] ??= ['provinsi' => $this->dw->table('dim_lokasi')->where('lokasi_key', $f['lokasi_key'])->value('provinsi'), 'panti' => 0, 'mustahik' => 0];
        }

        $bulanList = $this->dw->table('dim_waktu')->where('hari', 1)->where('tanggal', '<=', now('Asia/Jakarta')->toDateString())->orderBy('waktu_key')->pluck('waktu_key');
        $baris = [];
        foreach ($bulanList as $bulan) {
            foreach ($this->jenis as $kodeJenis => $jenisKey) {
                $ukuran = $kodeJenis === 'fitrah' ? 2 : 0; // fitrah: kg, maal: Rp
                $perProvinsi = [];
                foreach ($kab as $lokasi => $k) {
                    $perProvinsi[$k['provinsi']][] = [$isi[$lokasi][$bulan][$jenisKey][$ukuran] ?? 0, $k['mustahik']];
                }
                $rata = array_map(IndeksPemerataan::rataProvinsi(...), $perProvinsi);
                foreach ($kab as $lokasi => $k) {
                    $sel = $isi[$lokasi][$bulan][$jenisKey] ?? [0.0, 0.0, 0.0, 0.0];
                    $indeks = IndeksPemerataan::hitung($sel[$ukuran], $k['mustahik'], $rata[$k['provinsi']]);
                    $baris[] = [
                        'lokasi_key' => $lokasi, 'waktu_key' => $bulan, 'jenis_zakat_key' => $jenisKey,
                        'jumlah_panti' => $k['panti'], 'mustahik_layak' => $k['mustahik'],
                        'uang_diterima_rp' => round($sel[0], 2), 'uang_tersalur_rp' => round($sel[1], 2),
                        'beras_diterima_kg' => round($sel[2], 2), 'beras_tersalur_kg' => round($sel[3], 2),
                        'rp_per_mustahik' => $k['mustahik'] > 0 ? round($sel[0] / $k['mustahik'], 2) : 0,
                        'kg_per_mustahik' => $k['mustahik'] > 0 ? round($sel[2] / $k['mustahik'], 3) : 0,
                        'indeks_pemerataan' => $indeks, 'kategori' => IndeksPemerataan::kategori($indeks),
                    ];
                }
            }
        }
        $this->sisip('fakta_pemerataan', $baris);
    }
}
