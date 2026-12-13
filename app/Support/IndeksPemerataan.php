<?php

namespace App\Support;

/**
 * Satu-satunya rumus indeks pemerataan, dipakai ETL (fakta_pemerataan), OLAP (tab Pemerataan), dan data peta.
 *
 * Indeks = (penerimaan per mustahik kab/kota ÷ rata-rata per mustahik provinsinya) × 100, dibatasi 1–100.
 * - Belum menerima apa pun → 0.
 * - Kab/kota tanpa mustahik layak tidak punya indeks (0) dan tidak ikut rata-rata provinsi.
 * Fitrah diukur dalam kg beras, maal dalam rupiah; keduanya tidak dicampur.
 */
final class IndeksPemerataan
{
    /** Batas bawah tiap kategori, dari yang terbaik. */
    public const KATEGORI = [
        'sangat_terjangkau' => 75,
        'cukup' => 50,
        'kurang' => 25,
        'sangat_kurang' => 1,
        'belum_tersentuh' => 0,
    ];

    /**
     * Rata-rata provinsi per mustahik dari daftar kab/kota [diterima, mustahik]; kab/kota tanpa mustahik dilewati.
     *
     * @param  iterable<array{0: float|int, 1: int}>  $wilayah
     */
    public static function rataProvinsi(iterable $wilayah): float
    {
        $diterima = 0.0;
        $mustahik = 0;
        foreach ($wilayah as [$nilai, $orang]) {
            if ($orang > 0) {
                $diterima += $nilai;
                $mustahik += $orang;
            }
        }

        return $mustahik > 0 ? $diterima / $mustahik : 0.0;
    }

    public static function hitung(float $diterima, int $mustahik, float $rataProvinsi): int
    {
        if ($diterima <= 0 || $mustahik <= 0) {
            return 0;
        }
        if ($rataProvinsi <= 0) {
            return 100;
        }

        return (int) min(100, max(1, round($diterima / $mustahik / $rataProvinsi * 100)));
    }

    public static function kategori(int $indeks): string
    {
        foreach (self::KATEGORI as $nama => $batas) {
            if ($indeks >= $batas) {
                return $nama;
            }
        }

        return 'belum_tersentuh';
    }
}
