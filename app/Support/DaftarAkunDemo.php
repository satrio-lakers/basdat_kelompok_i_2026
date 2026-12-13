<?php

namespace App\Support;

/**
 * Daftar akun DEMO yang tetap (tanpa acak), dipakai seeder dan dokumen docs/DEMO_AKUN.md.
 * Sebaran sengaja tidak merata: Jawa paling banyak.
 */
class DaftarAkunDemo
{
    public const KATA_SANDI = 'Panti12345';

    private const JUMLAH_PANITIA = 3;

    private const JUMLAH_PANTI = 200;

    private const JUMLAH_MUZAKKI = 1200;

    /** Bobot sebaran; provinsi yang tidak disebut berbobot 1. */
    private const BOBOT = [
        'Jawa Barat' => 12, 'Jawa Timur' => 11, 'Jawa Tengah' => 10, 'DKI Jakarta' => 8, 'Banten' => 5, 'DI Yogyakarta' => 3,
        'Sumatera Utara' => 5, 'Sulawesi Selatan' => 4, 'Sumatera Selatan' => 3, 'Lampung' => 3, 'Sumatera Barat' => 3,
        'Riau' => 3, 'Aceh' => 2, 'Bali' => 2, 'Kalimantan Timur' => 2, 'Kalimantan Selatan' => 2, 'Nusa Tenggara Barat' => 2,
    ];

    private const NAMA_DEPAN = ['Ahmad', 'Siti', 'Budi', 'Dewi', 'Rizky', 'Nur', 'Agus', 'Fitri', 'Hendra', 'Aisyah', 'Dimas', 'Putri', 'Fajar', 'Rina', 'Yusuf', 'Laila', 'Andi', 'Maya', 'Ilham', 'Zahra'];

    private const NAMA_BELAKANG = ['Pratama', 'Rahmawati', 'Santoso', 'Lestari', 'Hidayat', 'Wulandari', 'Saputra', 'Anggraini', 'Nugroho', 'Maharani', 'Siregar', 'Kusuma', 'Hakim', 'Permata', 'Ramadhan', 'Safitri', 'Wijaya'];

    /** @return list<array{email: string, nama: string}> */
    public static function panitia(): array
    {
        return array_map(fn (int $i): array => ['email' => "panitia.{$i}@demo.test", 'nama' => "Panitia Demo {$i}"], range(1, self::JUMLAH_PANITIA));
    }

    /**
     * Panti tambahan (nomor 39 sampai 200). 38 panti pertama dibuat DemoPantiSeeder.
     *
     * @return list<array{email: string, nama: string, pj: string, provinsi: string, kota: string, nomor: int}>
     */
    public static function pantiTambahan(float $skala = 1.0): array
    {
        $jumlah = (int) round((self::JUMLAH_PANTI - 38) * $skala);
        $wilayah = require database_path('data/wilayah.php');
        // Urutan panti di tiap kab/kota; panti ibu kota (DemoPantiSeeder) sudah menempati urutan pertama.
        $urutan = [];
        foreach (require database_path('data/provinsi.php') as $data) {
            $urutan[$data['provinsi'].'|'.$data['ibu_kota']] = 1;
        }
        $hasil = [];
        foreach (self::urutanProvinsi($jumlah) as $i => [$provinsi, $ke]) {
            // Hanya sepertiga pertama daftar kabupaten/kota yang mendapat panti, agar ada wilayah tanpa mitra.
            $kota = $wilayah[$provinsi][$ke % max(1, (int) ceil(count($wilayah[$provinsi]) * 0.6))];
            $nomor = 39 + $i;
            $kunci = $provinsi.'|'.$kota;
            $ke = $urutan[$kunci] ?? 0;
            $urutan[$kunci] = $ke + 1;
            $hasil[] = [
                'nomor' => $nomor,
                'email' => sprintf('panti.%04d@demo.test', $nomor),
                'nama' => self::namaPanti($kunci, $ke),
                'pj' => 'PJ '.self::nama($nomor),
                'provinsi' => $provinsi,
                'kota' => $kota,
            ];
        }

        return $hasil;
    }

    /** Awalan nama panti pelengkap, supaya daftar panti tidak seragam. */
    private const AWALAN_PANTI = ['Panti Asuhan Bina Insani', 'Yayasan Al-Ikhlas', 'Rumah Yatim Nurul Iman', 'Panti Asuhan Kasih Ibu', 'Yayasan Darul Aitam', 'Rumah Singgah Al-Hikmah', 'Panti Asuhan Muhammadiyah', 'Yayasan Mizan Amanah', 'Panti Asuhan Putra Harapan', 'Yayasan Baitul Yatim'];

    /**
     * Panti pelengkap (nomor 201 dst): ditambahkan di kab/kota yang sudah punya panti demo,
     * sehingga kebanyakan kab/kota berisi 5–6 panti dan sebagian kecil (sekitar 20%) tetap 1–2 panti.
     *
     * @return list<array{email: string, nama: string, pj: string, provinsi: string, kota: string, nomor: int}>
     */
    public static function pantiPelengkap(float $skala = 1.0): array
    {
        $ada = [];
        foreach (require database_path('data/provinsi.php') as $data) {
            $ada[$data['provinsi'].'|'.$data['ibu_kota']] = ($ada[$data['provinsi'].'|'.$data['ibu_kota']] ?? 0) + 1;
        }
        foreach (self::pantiTambahan($skala) as $p) {
            $ada[$p['provinsi'].'|'.$p['kota']] = ($ada[$p['provinsi'].'|'.$p['kota']] ?? 0) + 1;
        }
        ksort($ada);

        $hasil = [];
        $nomor = 200;
        foreach ($ada as $kunci => $jumlah) {
            [$provinsi, $kota] = explode('|', $kunci);
            $acak = crc32($kunci);
            $target = $acak % 10 < 2 ? min(2, max(1, $jumlah)) : 5 + ($acak >> 4) % 2; // 20% kab/kota tetap kecil
            $target = (int) max($jumlah, round($target * min(1, $skala * 5)));
            for ($i = $jumlah; $i < $target; $i++) {
                $nomor++;
                $hasil[] = [
                    'nomor' => $nomor,
                    'email' => sprintf('panti.%04d@demo.test', $nomor),
                    'nama' => self::namaPanti($kunci, $i),
                    'pj' => 'PJ '.self::nama($nomor),
                    'provinsi' => $provinsi,
                    'kota' => $kota,
                ];
            }
        }

        return $hasil;
    }

    /**
     * Nama panti ke-$ke di satu kab/kota: awalan berbeda untuk tiap panti, tanpa nomor.
     */
    private static function namaPanti(string $kunci, int $ke): string
    {
        [$provinsi, $kota] = explode('|', $kunci);
        $namaKota = trim(str_replace(['Kota ', 'Kab. '], '', $kota));
        // Kab. Bogor vs Kota Bogor: panti di kabupaten diberi kata "Kabupaten" agar namanya tidak kembar.
        if (str_starts_with($kota, 'Kab. ') && in_array('Kota '.$namaKota, (require database_path('data/wilayah.php'))[$provinsi] ?? [], true)) {
            $namaKota = 'Kabupaten '.$namaKota;
        }

        return self::AWALAN_PANTI[(crc32($kunci) + $ke) % count(self::AWALAN_PANTI)].' '.$namaKota;
    }

    /** @return list<array{email: string, nama: string, provinsi: string, kota: string, gender: string}> */
    public static function muzakki(float $skala = 1.0): array
    {
        $jumlah = (int) round(self::JUMLAH_MUZAKKI * $skala);
        $wilayah = require database_path('data/wilayah.php');
        $hasil = [];
        foreach (self::urutanProvinsi($jumlah) as $i => [$provinsi, $ke]) {
            // Kota-kota di awal daftar lebih sering terpilih.
            $banyak = count($wilayah[$provinsi]);
            $kota = $wilayah[$provinsi][($ke % 3 === 0 ? $ke : $ke % 4) % $banyak];
            $hasil[] = [
                'email' => sprintf('muzakki.%04d@demo.test', $i + 1),
                'nama' => self::nama($i),
                'provinsi' => $provinsi,
                'kota' => $kota,
                'gender' => $i % 2 === 0 ? 'L' : 'P',
            ];
        }

        return $hasil;
    }

    private static function nama(int $i): string
    {
        return self::NAMA_DEPAN[$i % count(self::NAMA_DEPAN)].' '.self::NAMA_BELAKANG[($i * 7) % count(self::NAMA_BELAKANG)];
    }

    /**
     * Bagi $jumlah ke provinsi sebanding bobotnya.
     *
     * @return list<array{0: string, 1: int}> [provinsi, urutan ke- di provinsi itu]
     */
    private static function urutanProvinsi(int $jumlah): array
    {
        $bobot = [];
        foreach (require database_path('data/provinsi.php') as $data) {
            $bobot[$data['provinsi']] = self::BOBOT[$data['provinsi']] ?? 1;
        }
        $terpakai = array_fill_keys(array_keys($bobot), 0);
        $hasil = [];
        for ($i = 0; $i < $jumlah; $i++) {
            // Pilih provinsi yang saat ini paling kurang terisi dibanding bobotnya.
            $pilih = null;
            $skor = INF;
            foreach ($bobot as $provinsi => $b) {
                $s = ($terpakai[$provinsi] + 0.5) / $b;
                if ($s < $skor) {
                    [$pilih, $skor] = [$provinsi, $s];
                }
            }
            $hasil[] = [$pilih, $terpakai[$pilih]++];
        }

        return $hasil;
    }
}
