<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menghapus transaksi, stok, dan harga emas DEMO (kode DEMO-…). Akun dan panti demo tetap ada,
 * sehingga DemoTransaksiSeeder bisa dijalankan ulang. Data buatan pengguna tidak disentuh.
 */
class ResetDemoData extends Command
{
    protected $signature = 'app:demo-reset {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Hapus transaksi, stok beras, dan harga emas data demo';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Hapus semua transaksi dan stok DEMO?')) {
            return self::FAILURE;
        }

        try {
            $hapus = DB::transaction(function (): array {
                $trx = DB::table('transaksi_zakat')->where('kode_transaksi', 'like', 'DEMO-%')->pluck('id');
                $trip = DB::table('perjalanan_pengiriman')->where('kode_perjalanan', 'like', 'DEMO-%')->pluck('id');
                $lot = DB::table('lot_beras')->where('kode_lot', 'like', 'DEMO-%')->pluck('id');
                $emas = DB::table('harga_emas')->where('sumber', 'like', 'DEMO %')->pluck('id');

                // Tolak bila data pengguna merujuk data demo.
                $bentrok = [
                    'reservasi_stok (pesanan pengguna memakai lot demo)' => DB::table('reservasi_stok')->whereIn('lot_beras_id', $lot)->whereNotIn('transaksi_id', $trx)->exists(),
                    'transaksi_mal (pesanan pengguna memakai harga emas demo)' => DB::table('transaksi_mal')->whereIn('harga_emas_id', $emas)->whereNotIn('transaksi_id', $trx)->exists(),
                    'titik_pengiriman (perjalanan pengguna)' => DB::table('titik_pengiriman')->whereIn('perjalanan_pengiriman_id', $trip)
                        ->whereExists(fn ($q) => $q->from('alokasi_transaksi')->whereColumn('alokasi_transaksi.titik_pengiriman_id', 'titik_pengiriman.id')->whereNotIn('alokasi_transaksi.transaksi_id', $trx))->exists(),
                ];
                foreach ($bentrok as $tabel => $ada) {
                    if ($ada) {
                        throw new RuntimeException("Dibatalkan: ada data non-demo di {$tabel}. Tidak ada yang dihapus.");
                    }
                }

                $alokasi = DB::table('alokasi_transaksi')->whereIn('transaksi_id', $trx)->pluck('id');
                $n = [];
                $n['penyaluran'] = DB::table('penyaluran')->whereIn('alokasi_transaksi_id', $alokasi)->delete();
                $n['bukti_serah_terima'] = DB::table('bukti_serah_terima')->whereIn('alokasi_transaksi_id', $alokasi)->delete();
                $n['alokasi_transaksi'] = DB::table('alokasi_transaksi')->whereIn('id', $alokasi)->delete();
                $n['titik_pengiriman'] = DB::table('titik_pengiriman')->whereIn('perjalanan_pengiriman_id', $trip)->delete();
                $n['perjalanan_pengiriman'] = DB::table('perjalanan_pengiriman')->whereIn('id', $trip)->delete();
                foreach (['reservasi_stok', 'percobaan_pembayaran', 'subjek_zakat_maal', 'transaksi_fitrah', 'transaksi_mal'] as $tabel) {
                    $n[$tabel] = DB::table($tabel)->whereIn('transaksi_id', $trx)->delete();
                }
                $n['transaksi_zakat'] = DB::table('transaksi_zakat')->whereIn('id', $trx)->delete();
                $n['mutasi_stok'] = DB::table('mutasi_stok')->whereIn('lot_beras_id', $lot)->delete();
                $pembelian = DB::table('lot_beras')->whereIn('id', $lot)->pluck('pembelian_beras_id');
                $n['lot_beras'] = DB::table('lot_beras')->whereIn('id', $lot)->delete();
                $n['pembelian_beras'] = DB::table('pembelian_beras')->whereIn('id', $pembelian)->delete();
                $n['vendor'] = DB::table('vendor')->where('nama', 'like', 'DEMO %')->whereNotExists(fn ($q) => $q->from('pembelian_beras')->whereColumn('pembelian_beras.vendor_id', 'vendor.id'))->delete();
                $n['harga_emas'] = DB::table('harga_emas')->whereIn('id', $emas)->delete();

                // Katalog demo yang sudah tidak dipakai ikut dihapus; stok katalog dihitung ulang dari lot.
                foreach (['Beras Medium', 'Beras Premium', 'Beras Pandan Wangi'] as $nama) {
                    $id = DB::table('katalog_beras')->where('nama_beras', $nama)->value('id');
                    if ($id && ! DB::table('lot_beras')->where('katalog_beras_id', $id)->exists() && ! DB::table('transaksi_fitrah')->where('katalog_beras_id', $id)->exists()) {
                        DB::table('riwayat_harga_katalog')->where('katalog_beras_id', $id)->delete();
                        DB::table('katalog_beras')->where('id', $id)->delete();
                    }
                }
                foreach (DB::table('katalog_beras')->pluck('id') as $id) {
                    DB::table('katalog_beras')->where('id', $id)->update(['stock' => DB::table('lot_beras')->where('katalog_beras_id', $id)->sum('sisa_kg')]);
                }

                return $n;
            });
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Tabel', 'Baris dihapus'], collect($hapus)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->info('Data demo dihapus. Akun dan panti demo tetap ada.');

        return self::SUCCESS;
    }
}
