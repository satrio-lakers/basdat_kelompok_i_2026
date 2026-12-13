<?php

namespace App\Console\Commands;

use App\Support\EtlDw;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class EtlDataWarehouse extends Command
{
    protected $signature = 'app:etl-dw';

    protected $description = 'Isi ulang data warehouse zakat_dw dari database website (full refresh)';

    public function handle(): int
    {
        // Kunci yang sama dengan tombol "Perbarui data" di dashboard, supaya ETL tidak jalan dobel.
        $kunci = Cache::lock('etl-dw', 300);
        if (! $kunci->get()) {
            $this->error('Pembaruan data sedang berjalan.');

            return self::FAILURE;
        }

        try {
            $mulai = microtime(true);
            $jumlah = app(EtlDw::class)->jalankan();
        } catch (\Throwable $e) {
            $this->error('ETL gagal: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $kunci->release();
        }

        $this->table(['Tabel', 'Baris'], collect($jumlah)->map(fn ($n, $t) => [$t, number_format($n, 0, ',', '.')])->values()->all());
        $this->info(sprintf('ETL selesai dalam %.1f detik.', microtime(true) - $mulai));

        return self::SUCCESS;
    }
}
