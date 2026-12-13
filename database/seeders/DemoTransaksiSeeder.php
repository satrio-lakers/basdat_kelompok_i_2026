<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Sekitar 2.500 transaksi DEMO Januari 2024 – November 2026 beserta stok beras, harga emas, dan penyalurannya.
 *
 * php artisan db:seed --class=DemoTransaksiSeeder
 *
 * - Deterministik (seed tetap): setiap laptop mendapat angka yang sama.
 * - Semua baris demo berkode DEMO-… sehingga bisa dihapus dengan php artisan app:demo-reset.
 * - Data milik pengguna tidak diubah.
 */
class DemoTransaksiSeeder extends Seeder
{
    public const SEED = 20261129;

    public const AKHIR = '2026-11-29 20:00:00';

    public const IDULFITRI = ['2024' => '2024-04-10', '2025' => '2025-03-31', '2026' => '2026-03-20'];

    public const KATALOG = ['Beras Medium' => 0, 'Beras Premium' => 1750, 'Beras Pandan Wangi' => 2500];

    public const BUKTI = 'bukti-serah-terima/demo-placeholder.svg';

    private const JUMLAH = 2500;

    /** Minimal transaksi per provinsi supaya semua provinsi terisi. */
    private const MINIMAL_PER_PROVINSI = 12;

    /** Harga emas Antam per gram (titik acuan), bulan di antaranya diinterpolasi. */
    private const EMAS = [
        '2024-01' => 1130000, '2024-12' => 1500000, '2025-02' => 1705000, '2025-05' => 1930000,
        '2025-08' => 1933000, '2025-11' => 2340000, '2026-01' => 2488000, '2026-02' => 2918000, '2026-11' => 2514000,
    ];

    /** Porsi kanal pembayaran per tahun: e-wallet naik. */
    private const KANAL = [
        2024 => ['qris' => 35, 'va_bank' => 45, 'ewallet' => 20],
        2025 => ['qris' => 35, 'va_bank' => 35, 'ewallet' => 30],
        2026 => ['qris' => 30, 'va_bank' => 28, 'ewallet' => 42],
    ];

    private Randomizer $acak;

    private CarbonImmutable $akhir;

    /** @var array<int, float> yayasan_id => bobot popularitas (0 = belum pernah menerima) */
    private array $bobotPanti = [];

    /** @var array<string, int> id berikutnya per tabel */
    private array $id = [];

    /** @var array<string, list<array<string, mixed>>> baris yang akan disisipkan */
    private array $baris = [];

    public function run(): void
    {
        if (DB::table('transaksi_zakat')->where('kode_transaksi', 'like', 'DEMO-%')->exists()) {
            throw new RuntimeException('Data demo sudah ada. Jalankan php artisan app:demo-reset terlebih dahulu.');
        }
        $this->call(DemoAkunSeeder::class);

        $this->acak = new Randomizer(new Mt19937(self::SEED));
        $this->akhir = CarbonImmutable::parse(self::AKHIR, 'Asia/Jakarta');
        $skala = (float) config('demo.skala', 1.0);

        $panitia = DB::table('user')->where('role', 'panitia')->where('email', 'like', '%@demo.test')->orderBy('id')->pluck('id')->all()
            ?: DB::table('user')->whereIn('role', ['panitia', 'admin'])->orderBy('id')->pluck('id')->all();
        $muzakki = DB::table('user')->where('role', 'pemberi')->where('email', 'like', 'muzakki.%@demo.test')->orderBy('id')->get(['id', 'provinsi'])->all();
        $panti = DB::table('yayasan')
            ->join('wilayah_layanan', 'wilayah_layanan.id', '=', 'yayasan.wilayah_layanan_id')
            ->where('yayasan.email', 'like', '%@demo.test')
            ->where('yayasan.status_verif', 'verified')
            ->orderBy('yayasan.id')
            ->get(['yayasan.id', 'yayasan.email', 'yayasan.provinsi', 'yayasan.pj_user_id', 'yayasan.jarak_jalan_km', 'yayasan.wilayah_layanan_id', 'wilayah_layanan.gudang_id', 'wilayah_layanan.hari_batas_fitrah'])
            ->all();
        if (! $panitia || ! $muzakki || ! $panti) {
            throw new RuntimeException('Akun demo belum lengkap. Jalankan OperationalSeeder dan DemoAkunSeeder dulu.');
        }
        $pantiPerProvinsi = [];
        foreach ($panti as $p) {
            $pantiPerProvinsi[$p->provinsi][] = $p;
            // Popularitas panti: sebagian ramai, sebagian sedikit, sekitar 15% belum pernah menerima.
            // Panti di ibu kota provinsi (panti.<provinsi>@demo.test) selalu menerima.
            $u = $this->acak->getFloat(0, 1);
            $bobot = match (true) { $u < 0.15 => 0.0, $u < 0.45 => 0.25, $u < 0.85 => 1.0, default => 3.0 };
            $this->bobotPanti[$p->id] = preg_match('/^panti\.[a-z-]+@demo\.test$/', $p->email) ? max(1.0, $bobot) : $bobot;
        }
        $tarif = DB::table('tarif_pengiriman')->whereNull('berlaku_sampai')->orderBy('id')->get()->keyBy('wilayah_layanan_id');
        $metode = DB::table('metode_pembayaran')->where('is_active', true)->orderBy('urutan')->orderBy('id')->get()->groupBy('kanal');
        $atur = DB::table('pengaturan_operasional')->pluck('nilai', 'kunci');
        $admin = (float) ($atur['biaya_admin_rupiah'] ?? 1000);
        $margin = (float) ($atur['persen_keuntungan_beras'] ?? 5);
        $bobotJiwa = (float) ($atur['bobot_fitrah_per_jiwa_kg'] ?? 2.5);
        $zona = collect(require database_path('data/provinsi.php'))->pluck('zona_het', 'provinsi');

        foreach (['transaksi_zakat', 'transaksi_fitrah', 'transaksi_mal', 'subjek_zakat_maal', 'percobaan_pembayaran', 'reservasi_stok', 'alokasi_transaksi',
            'perjalanan_pengiriman', 'titik_pengiriman', 'bukti_serah_terima', 'penyaluran', 'mutasi_stok', 'lot_beras', 'pembelian_beras', 'harga_emas', 'vendor'] as $tabel) {
            $this->id[$tabel] = (int) DB::table($tabel)->max('id') + 1;
        }

        DB::transaction(function () use ($skala, $panitia, $muzakki, $panti, $pantiPerProvinsi, $tarif, $metode, $admin, $margin, $bobotJiwa, $zona): void {
            $emas = $this->hargaEmas();
            $katalog = $this->katalog();
            $vendor = $this->vendor(array_keys($zona->all()));

            // 1. Kerangka transaksi: tanggal, muzakki, panti, jenis, status.
            $kerangka = [];
            $jumlah = max(40, (int) round(self::JUMLAH * $skala));
            $hariMaal = $this->bobotHariMaal();
            $daftarProvinsi = array_keys($pantiPerProvinsi);
            sort($daftarProvinsi);
            $wajib = min($jumlah, count($daftarProvinsi) * max(1, (int) round(self::MINIMAL_PER_PROVINSI * min(1, $skala * 4))));
            for ($i = 0; $i < $jumlah; $i++) {
                $m = $muzakki[$this->acak->getInt(0, count($muzakki) - 1)];
                if ($i < $wajib) {
                    // Putaran awal: setiap provinsi mendapat jatah minimal.
                    $p = $this->pilihPanti($pantiPerProvinsi[$daftarProvinsi[$i % count($daftarProvinsi)]]);
                } else {
                    $p = isset($pantiPerProvinsi[$m->provinsi]) && $this->acak->getFloat(0, 1) < 0.65
                        ? $this->pilihPanti($pantiPerProvinsi[$m->provinsi])
                        : $this->pilihPanti($panti);
                }
                $fitrah = $this->acak->getFloat(0, 1) < 0.58;
                $dibuat = $fitrah ? $this->tanggalFitrah((int) $p->hari_batas_fitrah) : $this->ambilBerbobot($hariMaal);
                $dibuat = $dibuat->setTime($this->acak->getInt(6, 21), $this->acak->getInt(0, 59), $this->acak->getInt(0, 59));
                if ($dibuat->greaterThan($this->akhir->subHour())) {
                    $dibuat = $this->akhir->subHours($this->acak->getInt(2, 300));
                }
                $u = $this->acak->getFloat(0, 1);
                $kerangka[] = [
                    'muzakki' => $m, 'panti' => $p, 'fitrah' => $fitrah, 'dibuat' => $dibuat,
                    'status' => $u < 0.06 ? 'cancelled' : ($u < 0.125 ? 'expired' : 'simulated_paid'),
                    'katalog' => $this->ambilBerbobot(['Beras Medium' => 55, 'Beras Premium' => 35, 'Beras Pandan Wangi' => 10]),
                    'jiwa' => $this->ambilBerbobot([1 => 10, 2 => 16, 3 => 20, 4 => 22, 5 => 15, 6 => 9, 7 => 5, 8 => 3]),
                ];
            }
            usort($kerangka, fn ($a, $b) => $a['dibuat'] <=> $b['dibuat']);

            // 2. Stok: pembelian tiap gudang sebelum Ramadan sesuai kebutuhan + cadangan, lalu stok akhir Oktober 2026.
            $kebutuhan = [];
            foreach ($kerangka as $k) {
                if ($k['fitrah']) {
                    $kunci = $k['panti']->gudang_id.'|'.$k['dibuat']->year.'|'.$k['katalog'];
                    $kebutuhan[$kunci] = ($kebutuhan[$kunci] ?? 0) + $k['jiwa'] * $bobotJiwa;
                }
            }
            $gudang = DB::table('gudang')->get(['id', 'provinsi'])->keyBy('id');
            $lot = []; // [gudang|katalog] => list of lot (array by reference via index)
            foreach ($kebutuhan as $kunci => $kg) {
                [$g, $tahun, $nama] = explode('|', $kunci);
                $tanggal = CarbonImmutable::parse(self::IDULFITRI[$tahun], 'Asia/Jakarta')->subDays(45);
                $this->beli((int) $g, $nama, (int) ceil($kg * 1.3 / 50) * 50 + 100, $tanggal, $katalog, $vendor, $gudang, $zona, $panitia, $lot);
            }
            foreach ($gudang as $g) {
                foreach (array_keys(self::KATALOG) as $nama) {
                    $kg = (in_array($g->provinsi, ['Jawa Barat', 'Jawa Timur', 'Jawa Tengah', 'DKI Jakarta'], true) ? 1500 : 500) * ($nama === 'Beras Pandan Wangi' ? 0.4 : 1);
                    $this->beli($g->id, $nama, (int) $kg, CarbonImmutable::parse('2026-10-15', 'Asia/Jakarta'), $katalog, $vendor, $gudang, $zona, $panitia, $lot);
                }
            }
            foreach ($lot as &$daftar) {
                usort($daftar, fn ($a, $b) => [$a['tanggal'], $a['id']] <=> [$b['tanggal'], $b['id']]);
            }
            unset($daftar);

            // 3. Transaksi, pembayaran, reservasi (FIFO per gudang), dan penyaluran.
            $kirim = []; // [gudang|tanggal kirim] => list of [transaksi id, panti, kg, reservasi]
            $nomor = ['fitrah' => 0, 'mal' => 0];
            foreach ($kerangka as $k) {
                $id = $this->id['transaksi_zakat']++;
                $p = $k['panti'];
                $jenis = $k['fitrah'] ? 'fitrah' : 'mal';
                $kode = sprintf('DEMO-%s-%05d', $k['fitrah'] ? 'ZF' : 'ZM', ++$nomor[$jenis]);
                $dibuat = $k['dibuat'];
                $dibayar = $k['status'] === 'simulated_paid' ? $dibuat->addMinutes($this->acak->getInt(1, 25))->addSeconds($this->acak->getInt(0, 59)) : null;
                $kanal = $this->ambilBerbobot(self::KANAL[$dibuat->year]);
                $m = $k['status'] === 'cancelled' && $this->acak->getFloat(0, 1) < 0.4 ? null : $this->pilih($metode[$kanal]->all());
                $pokok = $untung = $ongkir = 0.0;
                $reservasi = [];

                if ($k['fitrah']) {
                    $kg = $k['jiwa'] * $bobotJiwa;
                    $sisa = $kg;
                    foreach ($lot[$p->gudang_id.'|'.$k['katalog']] as $j => $l) {
                        if ($l['tanggal']->greaterThan($dibuat) || $l['sisa'] <= 0) {
                            continue;
                        }
                        $ambil = min($l['sisa'], $sisa);
                        $reservasi[] = ['lot' => $l['id'], 'kg' => $ambil, 'harga' => $l['harga'], 'kunci' => $p->gudang_id.'|'.$k['katalog'], 'j' => $j];
                        $pokok += $ambil * $l['harga'];
                        $sisa -= $ambil;
                        if ($k['status'] === 'simulated_paid') {
                            $lot[$p->gudang_id.'|'.$k['katalog']][$j]['sisa'] -= $ambil;
                        }
                        if ($sisa <= 0) {
                            break;
                        }
                    }
                    $pokok = round($pokok, 2);
                    $untung = round($pokok * $margin / 100, 2);
                    $t = $tarif[$p->wilayah_layanan_id] ?? (object) ['biaya_tetap' => 3000, 'biaya_per_km_kg' => 8];
                    $ongkir = round($t->biaya_tetap + $t->biaya_per_km_kg * (float) $p->jarak_jalan_km * $kg);
                    $total = $pokok + $untung + $admin + $ongkir;
                    $this->tambah('transaksi_fitrah', [
                        'id' => $this->id['transaksi_fitrah']++, 'transaksi_id' => $id, 'katalog_beras_id' => $katalog[$k['katalog']],
                        'nama_beras_snapshot' => $k['katalog'], 'harga_per_kg_snapshot' => round(($pokok + $untung) / $kg, 2),
                        'bobot_per_jiwa_kg' => $bobotJiwa, 'jumlah_jiwa' => $k['jiwa'], 'total_beras_kg' => $kg,
                        'total_biaya_fitrah' => $pokok + $untung, 'jarak_jalan_km_snapshot' => $p->jarak_jalan_km,
                        'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($dibuat),
                    ]);
                } else {
                    [$emasId, $hargaEmas] = $emas[$dibuat->format('Y-m')];
                    $nisab = 85 * $hargaEmas;
                    $harta = round($nisab * (1 + -log(max(1e-9, $this->acak->getFloat(0, 1))) * 2.2), -3);
                    $total = round($harta * 0.025, 2);
                    $this->tambah('transaksi_mal', [
                        'id' => $this->id['transaksi_mal']++, 'transaksi_id' => $id, 'harga_emas_id' => $emasId,
                        'nilai_tabungan' => $harta, 'emas_gram' => 0, 'harga_emas_per_gram_snapshot' => $hargaEmas,
                        'sumber_harga_emas_snapshot' => 'DEMO Referensi Logam Mulia (data demo)', 'nilai_investasi' => 0, 'nilai_aset_dagang' => 0,
                        'nilai_piutang' => 0, 'nilai_utang' => 0, 'total_harta_bersih' => $harta, 'nilai_nisab' => $nisab,
                        'wajib_zakat' => true, 'persentase_zakat' => 2.5, 'total_zakat_wajib' => $total,
                        'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($dibuat),
                    ]);
                    $this->tambah('subjek_zakat_maal', [
                        'id' => $this->id['subjek_zakat_maal']++, 'user_id' => $k['muzakki']->id, 'transaksi_id' => $id, 'hubungan' => 'diri',
                        'nama_tampilan' => 'Hamba Allah', 'tabungan' => $harta, 'emas_gram' => 0, 'investasi' => 0, 'aset_dagang' => 0, 'piutang' => 0, 'utang' => 0,
                        'harga_emas_snapshot' => $hargaEmas, 'nisab_snapshot' => $nisab, 'harta_bersih' => $harta, 'zakat_wajib' => $total,
                        'tanggal_haul' => $dibuat->subYear()->toDateString(), 'sudah_haul' => true, 'is_snapshot' => true,
                        'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($dibuat),
                    ]);
                }

                $selesaiBayar = $dibayar ?? $dibuat->addMinutes($k['status'] === 'expired' ? 30 : $this->acak->getInt(2, 25));
                $statusSalur = 'menunggu_alokasi';
                if ($dibayar) {
                    $statusSalur = $k['fitrah']
                        ? 'selesai'
                        : $this->salurMaal($id, $p, $total, $dibayar, $panitia);
                    if ($k['fitrah']) {
                        $hariKirim = $this->hariKirim($dibayar, $dibuat->year);
                        $kirim[$p->gudang_id.'|'.$hariKirim->toDateString()][] = ['id' => $id, 'panti' => $p, 'kg' => $k['jiwa'] * $bobotJiwa, 'reservasi' => $reservasi, 'hari' => $hariKirim];
                    }
                }
                foreach ($reservasi as $r) {
                    $this->tambah('reservasi_stok', [
                        'id' => $this->id['reservasi_stok']++, 'transaksi_id' => $id, 'lot_beras_id' => $r['lot'], 'jumlah_kg' => $r['kg'],
                        'harga_beli_per_kg_snapshot' => $r['harga'],
                        'status' => $dibayar ? 'fulfilled' : $k['status'], 'released_at' => $dibayar ? null : $this->utc($selesaiBayar),
                        'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($selesaiBayar),
                    ]);
                }
                $this->tambah('percobaan_pembayaran', [
                    'id' => $this->id['percobaan_pembayaran']++, 'transaksi_id' => $id, 'token_hash' => bin2hex($this->acak->getBytes(32)),
                    'status' => $k['status'], 'expired_at' => $this->utc($dibuat->addMinutes(30)), 'completed_at' => $dibayar ? $this->utc($dibayar) : null,
                    'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($selesaiBayar),
                ]);
                $this->tambah('transaksi_zakat', [
                    'id' => $id, 'kode_transaksi' => $kode, 'user_id' => $k['muzakki']->id, 'yayasan_id' => $p->id, 'jenis_zakat' => $jenis,
                    'harga_pokok_snapshot' => $pokok, 'keuntungan_snapshot' => $untung, 'biaya_admin_snapshot' => $k['fitrah'] ? $admin : 0,
                    'ongkir_snapshot' => $ongkir, 'total_nominal' => $total, 'mode_pembayaran' => 'simulation',
                    'metode_pembayaran' => $m?->kode, 'metode_pembayaran_id' => $m?->id,
                    'status_pembayaran' => $k['status'], 'status_penyaluran' => $statusSalur,
                    'payment_gateway_ref' => $m && $m->kanal === 'va_bank' ? sprintf('9%03d%012d', $m->id, $id) : null,
                    'qr_payload' => null, 'catatan_doa' => null, 'expired_at' => $this->utc($dibuat->addMinutes(30)),
                    'paid_at' => $dibayar ? $this->utc($dibayar) : null,
                    'created_at' => $this->utc($dibuat), 'updated_at' => $this->utc($selesaiBayar),
                ]);
            }

            $this->kirimFitrah($kirim, $panitia, $lot);
            $this->tulis();
            $this->rapikanKatalog($katalog, $margin, $panitia[0]);
            if (! Storage::disk('local')->exists(self::BUKTI)) {
                Storage::disk('local')->put(self::BUKTI, '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="420"><rect width="640" height="420" fill="#eef4e9"/><text x="320" y="200" text-anchor="middle" font-family="sans-serif" font-size="26" fill="#325c1c">Foto bukti serah terima</text><text x="320" y="240" text-anchor="middle" font-family="sans-serif" font-size="18" fill="#5b6b52">(gambar pengganti data demo)</text></svg>');
            }
        });
    }

    /** Hari pengiriman fitrah: 1–3 hari setelah dibayar, paling lambat sehari sebelum Idulfitri. */
    private function hariKirim(CarbonImmutable $dibayar, int $tahun): CarbonImmutable
    {
        $batas = CarbonImmutable::parse(self::IDULFITRI[$tahun], 'Asia/Jakarta')->subDays(2);
        $hari = $dibayar->startOfDay()->addDays(2);
        while (! in_array($hari->dayOfWeekIso, [1, 3, 5], true) && $hari->lessThan($batas)) {
            $hari = $hari->addDay();
        }

        return $hari->greaterThan($batas) ? $batas : $hari;
    }

    /**
     * Penyaluran zakat maal. Yang dibayar 3 minggu terakhir masih di berbagai tahap.
     */
    private function salurMaal(int $transaksiId, object $panti, float $nominal, CarbonImmutable $dibayar, array $panitia): string
    {
        $baru = $dibayar->greaterThan($this->akhir->subDays(21));
        $tahap = $baru ? $this->ambilBerbobot(['menunggu_alokasi' => 30, 'menunggu_bukti' => 35, 'selesai' => 35]) : 'selesai';
        if ($tahap === 'menunggu_alokasi') {
            return $tahap;
        }
        $alokasiAt = $dibayar->addHours($this->acak->getInt(6, 60));
        $buktiPanitia = $alokasiAt->addHours($this->acak->getInt(12, 96));
        $buktiPj = $buktiPanitia->addHours($this->acak->getInt(1, 48));
        if ($buktiPj->greaterThan($this->akhir)) {
            $tahap = 'menunggu_bukti';
        }
        $alokasiId = $this->id['alokasi_transaksi']++;
        $selesai = $tahap === 'selesai';
        $this->tambah('alokasi_transaksi', [
            'id' => $alokasiId, 'transaksi_id' => $transaksiId, 'yayasan_id' => $panti->id, 'titik_pengiriman_id' => null,
            'jumlah_kg' => null, 'nominal' => $nominal, 'status' => $tahap, 'is_simulation' => true,
            'created_at' => $this->utc($alokasiAt), 'updated_at' => $this->utc($selesai ? $buktiPj : $alokasiAt),
        ]);
        if ($selesai || ($buktiPanitia->lessThan($this->akhir) && $this->acak->getInt(0, 1))) {
            $this->bukti($alokasiId, $panitia, 'panitia', null, $nominal, $buktiPanitia);
        }
        if ($selesai) {
            $this->bukti($alokasiId, $panti->pj_user_id, 'yayasan', null, $nominal, $buktiPj);
            $this->penyaluran($panti->id, $alokasiId, 'mal', $nominal, $buktiPj);
        }

        return $tahap;
    }

    /**
     * Fitrah dikirim per gudang per hari: satu perjalanan, satu titik per panti, lalu dua bukti dan penyaluran.
     */
    private function kirimFitrah(array $kirim, array $panitia, array $lot): void
    {
        ksort($kirim);
        $saldo = [];
        foreach ($lot as $daftar) {
            foreach ($daftar as $l) {
                $saldo[$l['id']] = $l['masuk'];
            }
        }
        $nomor = 0;
        foreach ($kirim as $kunci => $daftar) {
            [$gudangId] = explode('|', $kunci);
            $hari = $daftar[0]['hari'];
            $berangkat = $hari->setTime(7, $this->acak->getInt(0, 50));
            $totalKg = array_sum(array_column($daftar, 'kg'));
            $perjalananId = $this->id['perjalanan_pengiriman']++;
            $pj = $panitia[$this->acak->getInt(0, count($panitia) - 1)];
            $this->tambah('perjalanan_pengiriman', [
                'id' => $perjalananId, 'kode_perjalanan' => sprintf('DEMO-TRIP-%05d', ++$nomor), 'gudang_id' => (int) $gudangId, 'panitia_id' => $pj,
                'kendaraan' => $totalKg > 2000 ? 'Truk engkel' : 'Mobil bak terbuka', 'kapasitas_kg' => max(1000, ceil($totalKg / 1000) * 1000),
                'ongkir_aktual' => null, 'jadwal_berangkat' => $this->utc($berangkat), 'berangkat_at' => $this->utc($berangkat),
                'status' => 'selesai', 'is_simulation' => true, 'created_at' => $this->utc($hari->subDay()->setTime(16, 0)), 'updated_at' => $this->utc($berangkat->addDay()),
            ]);
            $perPanti = [];
            foreach ($daftar as $d) {
                $perPanti[$d['panti']->id][] = $d;
            }
            $urutan = 0;
            foreach ($perPanti as $pantiId => $pesanan) {
                $panti = $pesanan[0]['panti'];
                $tiba = $berangkat->addMinutes(30 + (int) ((float) $panti->jarak_jalan_km * 2.5) + 20 * $urutan);
                $diterima = $tiba->addMinutes($this->acak->getInt(10, 180));
                $titikId = $this->id['titik_pengiriman']++;
                $this->tambah('titik_pengiriman', [
                    'id' => $titikId, 'perjalanan_pengiriman_id' => $perjalananId, 'yayasan_id' => $pantiId, 'urutan' => ++$urutan,
                    'jumlah_kg' => array_sum(array_column($pesanan, 'kg')), 'ongkir_aktual' => null, 'status' => 'diterima',
                    'tiba_at' => $this->utc($tiba), 'diterima_at' => $this->utc($diterima), 'created_at' => $this->utc($hari->subDay()->setTime(16, 5)), 'updated_at' => $this->utc($diterima),
                ]);
                foreach ($pesanan as $d) {
                    $alokasiId = $this->id['alokasi_transaksi']++;
                    $this->tambah('alokasi_transaksi', [
                        'id' => $alokasiId, 'transaksi_id' => $d['id'], 'yayasan_id' => $pantiId, 'titik_pengiriman_id' => $titikId,
                        'jumlah_kg' => $d['kg'], 'nominal' => null, 'status' => 'selesai', 'is_simulation' => true,
                        'created_at' => $this->utc($hari->subDay()->setTime(16, 5)), 'updated_at' => $this->utc($diterima),
                    ]);
                    $this->bukti($alokasiId, $pj, 'panitia', $d['kg'], null, $tiba);
                    $this->bukti($alokasiId, $panti->pj_user_id, 'yayasan', $d['kg'], null, $diterima);
                    $this->penyaluran($pantiId, $alokasiId, 'fitrah', $d['kg'], $diterima);
                    foreach ($d['reservasi'] as $r) {
                        $saldo[$r['lot']] -= $r['kg'];
                        $this->tambah('mutasi_stok', [
                            'id' => $this->id['mutasi_stok']++, 'lot_beras_id' => $r['lot'], 'dicatat_oleh' => $pj, 'jenis' => 'keluar_pengiriman',
                            'perubahan_kg' => -$r['kg'], 'saldo_setelah_kg' => round($saldo[$r['lot']], 2), 'alasan' => null,
                            'referensi' => 'perjalanan_pengiriman:'.$perjalananId, 'is_simulation' => true,
                            'created_at' => $this->utc($berangkat), 'updated_at' => $this->utc($berangkat),
                        ]);
                    }
                }
            }
        }
    }

    private function bukti(int $alokasiId, int|array $oleh, string $pihak, ?float $kg, ?float $nominal, CarbonImmutable $waktu): void
    {
        $oleh = is_array($oleh) ? $oleh[$this->acak->getInt(0, count($oleh) - 1)] : $oleh;
        $this->tambah('bukti_serah_terima', [
            'id' => $this->id['bukti_serah_terima']++, 'alokasi_transaksi_id' => $alokasiId, 'diunggah_oleh' => $oleh, 'pihak' => $pihak,
            'path_private' => self::BUKTI, 'jumlah_kg' => $kg, 'nominal' => $nominal, 'jumlah_sesuai' => true, 'catatan' => null,
            'is_simulation' => true, 'created_at' => $this->utc($waktu), 'updated_at' => $this->utc($waktu),
        ]);
    }

    private function penyaluran(int $pantiId, int $alokasiId, string $jenis, float $jumlah, CarbonImmutable $waktu): void
    {
        $this->tambah('penyaluran', [
            'id' => $this->id['penyaluran']++, 'yayasan_id' => $pantiId, 'mustahik_id' => null, 'alokasi_transaksi_id' => $alokasiId,
            'jenis_zakat' => $jenis, 'barang' => $jenis === 'fitrah' ? 'Beras zakat fitrah' : 'Dana zakat maal (simulasi)',
            'jumlah' => $jumlah, 'satuan' => $jenis === 'fitrah' ? 'kg' : 'rupiah', 'status' => 'selesai', 'bukti_pict_id' => null,
            'created_at' => $this->utc($waktu), 'updated_at' => $this->utc($waktu),
        ]);
    }

    /**
     * Satu pembelian + satu lot + mutasi masuk. Harga beli: dasar per tahun + selisih jenis + zona HET, variasi ±3%.
     */
    private function beli(int $gudangId, string $nama, int $kg, CarbonImmutable $tanggal, array $katalog, array $vendor, $gudang, $zona, array $panitia, array &$lot): void
    {
        $provinsi = $gudang[$gudangId]->provinsi;
        $dasar = [2024 => 13100, 2025 => 13050, 2026 => 13000][$tanggal->year] + self::KATALOG[$nama] + [1 => 0, 2 => 500, 3 => 1900][$zona[$provinsi] ?? 1];
        $harga = round($dasar * $this->acak->getFloat(0.97, 1.03), -1);
        $pembelianId = $this->id['pembelian_beras']++;
        $lotId = $this->id['lot_beras']++;
        $oleh = $panitia[0];
        $this->tambah('pembelian_beras', [
            'id' => $pembelianId, 'kode_pembelian' => sprintf('DEMO-BELI-%05d', $pembelianId), 'vendor_id' => $vendor[$provinsi], 'gudang_id' => $gudangId,
            'dicatat_oleh' => $oleh, 'tanggal_pembelian' => $tanggal->toDateString(), 'nomor_faktur' => sprintf('DEMO/FKT/%05d', $pembelianId),
            'bukti_path' => null, 'status' => 'diterima', 'created_at' => $this->utc($tanggal->setTime(9, 0)), 'updated_at' => $this->utc($tanggal->setTime(9, 0)),
        ]);
        $this->tambah('lot_beras', [
            'id' => $lotId, 'kode_lot' => sprintf('DEMO-LOT-%05d', $lotId), 'pembelian_beras_id' => $pembelianId, 'katalog_beras_id' => $katalog[$nama],
            'jumlah_masuk_kg' => $kg, 'sisa_kg' => $kg, 'harga_beli_per_kg' => $harga, 'tanggal_masuk' => $tanggal->toDateString(),
            'tanggal_kedaluwarsa' => $tanggal->addMonths(12)->toDateString(), 'is_simulation' => true,
            'created_at' => $this->utc($tanggal->setTime(9, 0)), 'updated_at' => $this->utc($tanggal->setTime(9, 0)),
        ]);
        $this->tambah('mutasi_stok', [
            'id' => $this->id['mutasi_stok']++, 'lot_beras_id' => $lotId, 'dicatat_oleh' => $oleh, 'jenis' => 'masuk_pembelian',
            'perubahan_kg' => $kg, 'saldo_setelah_kg' => $kg, 'alasan' => null, 'referensi' => 'pembelian_beras:'.$pembelianId, 'is_simulation' => true,
            'created_at' => $this->utc($tanggal->setTime(9, 0)), 'updated_at' => $this->utc($tanggal->setTime(9, 0)),
        ]);
        $lot[$gudangId.'|'.$nama][] = ['id' => $lotId, 'tanggal' => $tanggal, 'harga' => $harga, 'sisa' => $kg, 'masuk' => $kg];
    }

    /** Harga emas bulanan (id terakhir = harga terbaru milik pengguna bila ada, agar checkout tetap memakai harga itu). */
    private function hargaEmas(): array
    {
        $titik = collect(self::EMAS)->mapWithKeys(fn ($h, $b) => [CarbonImmutable::parse($b.'-01')->timestamp => $h]);
        $terbaruPengguna = DB::table('harga_emas')->where('sumber', 'not like', 'DEMO %')->latest('id')->value('harga_per_gram');
        $hasil = [];
        for ($bulan = CarbonImmutable::parse('2024-01-01'); $bulan->lessThanOrEqualTo(CarbonImmutable::parse('2026-11-01')); $bulan = $bulan->addMonth()) {
            $t = $bulan->timestamp;
            $kiri = $titik->filter(fn ($h, $k) => $k <= $t)->keys()->max();
            $kanan = $titik->filter(fn ($h, $k) => $k >= $t)->keys()->min();
            $harga = $kiri === $kanan ? $titik[$kiri] : $titik[$kiri] + ($titik[$kanan] - $titik[$kiri]) * ($t - $kiri) / ($kanan - $kiri);
            if ($bulan->format('Y-m') === '2026-11' && $terbaruPengguna) {
                $harga = (float) $terbaruPengguna;
            }
            $harga = round($harga, -3);
            $id = $this->id['harga_emas']++;
            $waktu = $this->utc($bulan->setTime(8, 0)->shiftTimezone('Asia/Jakarta'));
            DB::table('harga_emas')->insert([
                'id' => $id, 'harga_per_gram' => $harga, 'sumber' => 'DEMO Referensi Logam Mulia (data demo)', 'tanggal_sumber' => $waktu,
                'dicatat_oleh' => null, 'jenis_sumber' => 'manual', 'created_at' => $waktu, 'updated_at' => $waktu,
            ]);
            $hasil[$bulan->format('Y-m')] = [$id, $harga];
        }

        return $hasil;
    }

    /** @return array<string, int> nama => id */
    private function katalog(): array
    {
        $hasil = [];
        foreach (array_keys(self::KATALOG) as $nama) {
            $hasil[$nama] = DB::table('katalog_beras')->where('nama_beras', $nama)->value('id')
                ?? DB::table('katalog_beras')->insertGetId(['nama_beras' => $nama, 'harga_per_kg' => 0, 'stock' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $hasil;
    }

    /** @return array<string, int> provinsi => id vendor */
    private function vendor(array $provinsi): array
    {
        $hasil = [];
        foreach ($provinsi as $nama) {
            $id = $this->id['vendor']++;
            DB::table('vendor')->insert(['id' => $id, 'nama' => 'DEMO Vendor Beras '.$nama, 'telp' => '080000000000', 'email' => null, 'alamat' => $nama, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $hasil[$nama] = $id;
        }

        return $hasil;
    }

    /** Stok katalog = total sisa semua lot; harga jual = lot tertua yang masih bersisa + keuntungan. */
    private function rapikanKatalog(array $katalog, float $margin, int $oleh): void
    {
        foreach ($katalog as $id) {
            $stok = (float) DB::table('lot_beras')->where('katalog_beras_id', $id)->sum('sisa_kg');
            $tertua = DB::table('lot_beras')->where('katalog_beras_id', $id)->where('sisa_kg', '>', 0)->orderBy('tanggal_masuk')->orderBy('id')->value('harga_beli_per_kg');
            $harga = $tertua ? round((float) $tertua * (1 + $margin / 100), 2) : 0;
            DB::table('katalog_beras')->where('id', $id)->update(['stock' => $stok, 'harga_per_kg' => $harga, 'updated_at' => now()]);
            if ($tertua) {
                DB::table('riwayat_harga_katalog')->insert([
                    'katalog_beras_id' => $id, 'harga_pokok_per_kg' => $tertua, 'persen_keuntungan' => $margin, 'harga_penawaran_per_kg' => $harga,
                    'berlaku_mulai' => $this->utc($this->akhir), 'ditetapkan_oleh' => $oleh, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** Tanggal fitrah: dalam Ramadan, paling ramai menjelang batas checkout wilayah. */
    private function tanggalFitrah(int $hariBatas): CarbonImmutable
    {
        $tahun = $this->ambilBerbobot(['2024' => 30, '2025' => 33, '2026' => 37]);
        $mundur = $hariBatas + (int) floor(($this->acak->getFloat(0, 1) ** 1.8) * (30 - $hariBatas));

        return CarbonImmutable::parse(self::IDULFITRI[$tahun], 'Asia/Jakarta')->subDays($mundur);
    }

    /** Bobot harian maal: naik tiap tahun dan tiga kali lipat saat Ramadan. */
    private function bobotHariMaal(): array
    {
        $hasil = [];
        for ($h = CarbonImmutable::parse('2024-01-01', 'Asia/Jakarta'); $h->lessThanOrEqualTo($this->akhir); $h = $h->addDay()) {
            $idul = CarbonImmutable::parse(self::IDULFITRI[(string) $h->year], 'Asia/Jakarta');
            $ramadan = $h->lessThan($idul) && $h->greaterThanOrEqualTo($idul->subDays(30));
            $hasil[$h->toDateString()] = [2024 => 10, 2025 => 12, 2026 => 14][$h->year] * ($ramadan ? 3 : 1) * ($h->isWeekend() ? 0.8 : 1);
        }

        return $hasil;
    }

    private function ambilBerbobot(array $bobot): mixed
    {
        $total = array_sum($bobot);
        $titik = $this->acak->getFloat(0, $total);
        foreach ($bobot as $kunci => $b) {
            if ($b <= 0) {
                continue; // bobot 0 tidak pernah terpilih
            }
            $titik -= $b;
            if ($titik <= 0) {
                return is_string($kunci) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $kunci) ? CarbonImmutable::parse($kunci, 'Asia/Jakarta') : $kunci;
            }
        }
        $kunci = array_key_last(array_filter($bobot, fn ($b) => $b > 0)) ?? array_key_last($bobot);

        return is_string($kunci) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $kunci) ? CarbonImmutable::parse($kunci, 'Asia/Jakarta') : $kunci;
    }

    /** Pilih panti sesuai bobot popularitasnya; panti berbobot 0 tidak pernah terpilih. */
    private function pilihPanti(array $daftar): object
    {
        $bobot = [];
        foreach ($daftar as $i => $p) {
            $bobot[$i] = $this->bobotPanti[$p->id] ?? 1.0;
        }
        if (array_sum($bobot) <= 0) {
            return $this->pilih($daftar);
        }

        return $daftar[$this->ambilBerbobot($bobot)];
    }

    private function pilih(array $daftar): mixed
    {
        return $daftar[$this->acak->getInt(0, count($daftar) - 1)];
    }

    private function utc(CarbonImmutable $waktu): string
    {
        return $waktu->utc()->format('Y-m-d H:i:s');
    }

    private function tambah(string $tabel, array $baris): void
    {
        $this->baris[$tabel][] = $baris;
    }

    /** Sisipkan berkelompok, urut dari induk ke anak; sisa lot diperbarui terakhir. */
    private function tulis(): void
    {
        foreach (['pembelian_beras', 'lot_beras', 'mutasi_stok', 'transaksi_zakat', 'transaksi_fitrah', 'transaksi_mal', 'subjek_zakat_maal', 'percobaan_pembayaran',
            'reservasi_stok', 'perjalanan_pengiriman', 'titik_pengiriman', 'alokasi_transaksi', 'bukti_serah_terima', 'penyaluran'] as $tabel) {
            foreach (array_chunk($this->baris[$tabel] ?? [], 400) as $kelompok) {
                DB::table($tabel)->insert($kelompok);
            }
        }
        $sisa = [];
        foreach ($this->baris['reservasi_stok'] ?? [] as $r) {
            if ($r['status'] === 'fulfilled') {
                $sisa[$r['lot_beras_id']] = ($sisa[$r['lot_beras_id']] ?? 0) + $r['jumlah_kg'];
            }
        }
        foreach ($sisa as $lotId => $kg) {
            DB::table('lot_beras')->where('id', $lotId)->update(['sisa_kg' => DB::raw('jumlah_masuk_kg - '.round($kg, 2))]);
        }
    }
}
