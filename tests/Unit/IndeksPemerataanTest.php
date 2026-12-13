<?php

namespace Tests\Unit;

use App\Support\IndeksPemerataan;
use PHPUnit\Framework\TestCase;

class IndeksPemerataanTest extends TestCase
{
    public function test_rata_provinsi_melewati_wilayah_tanpa_mustahik(): void
    {
        // 1.050.000 / 40 mustahik; wilayah bermustahik 0 tidak ikut dihitung.
        $rata = IndeksPemerataan::rataProvinsi([[750000, 10], [300000, 10], [0, 20], [500000, 0]]);

        $this->assertSame(26250.0, $rata);
        $this->assertSame(0.0, IndeksPemerataan::rataProvinsi([]));
    }

    public function test_indeks_dibatasi_satu_sampai_seratus(): void
    {
        $this->assertSame(100, IndeksPemerataan::hitung(750000, 10, 26250));
        $this->assertSame(57, IndeksPemerataan::hitung(150000, 10, 26250));
        $this->assertSame(1, IndeksPemerataan::hitung(1, 1000, 26250));
    }

    public function test_indeks_nol_bila_belum_menerima_atau_tanpa_mustahik(): void
    {
        $this->assertSame(0, IndeksPemerataan::hitung(0, 10, 26250));
        $this->assertSame(0, IndeksPemerataan::hitung(500000, 0, 26250));
        $this->assertSame(100, IndeksPemerataan::hitung(500000, 10, 0));
    }

    public function test_kategori_mengikuti_batas(): void
    {
        $this->assertSame('sangat_terjangkau', IndeksPemerataan::kategori(75));
        $this->assertSame('cukup', IndeksPemerataan::kategori(74));
        $this->assertSame('cukup', IndeksPemerataan::kategori(50));
        $this->assertSame('kurang', IndeksPemerataan::kategori(25));
        $this->assertSame('sangat_kurang', IndeksPemerataan::kategori(1));
        $this->assertSame('belum_tersentuh', IndeksPemerataan::kategori(0));
    }
}
