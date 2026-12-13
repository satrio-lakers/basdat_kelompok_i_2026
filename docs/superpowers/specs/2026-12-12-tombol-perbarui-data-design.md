# Rancangan: Tombol "Perbarui data" di dashboard analitik

Tanggal: 12 Desember 2026 · Status: **disetujui**

## Tujuan

Panitia dan admin bisa mengisi ulang data warehouse `zakat_dw` dari dashboard `/analitik` tanpa membuka terminal. Contoh pemakaian saat demo ujian: ada transaksi baru, tombol ditekan, lalu angka di dashboard ikut berubah.

## Sasaran, bukan sasaran, anti-sasaran

**Sasaran**
- Tombol "Perbarui data" di kepala dashboard yang menjalankan ETL yang sama dengan `php artisan app:etl-dw` (full refresh ketiga DW).
- Bisa dipakai panitia dan admin (peran yang sudah boleh membuka dashboard).
- Aman: tidak bisa jalan dobel, dan dashboard tidak pernah tampil kosong atau setengah terisi.

**Bukan sasaran**
- Mencatat siapa yang menekan tombol (butuh migration baru).
- ETL inkremental, antrean/worker, atau progress bar.

**Anti-sasaran**
- Dashboard kosong atau setengah terisi selama ETL jalan, atau DW kosong setelah ETL gagal.
- Dua ETL berjalan bersamaan karena klik ganda atau tombol + terminal.
- Tombol yang terlihat seperti tempelan atau bergaya "AI slop" (ikuti gaya dashboard BI yang sudah ada).

## Batasan

- `QUEUE_CONNECTION=sync` dan `CACHE_STORE=file`: tidak ada worker latar belakang.
- ETL di laptop selesai dalam hitungan detik.
- Kode ETL ada di `App\Support\EtlDw::jalankan()`. Proses itu menulis `etl_log`, lalu menghapus semua tabel fakta dan dimensi sebelum mengisinya lagi. Saat ini prosesnya belum dibungkus transaksi.

## Pendekatan

- **Dipilih: ETL dijalankan langsung di request POST.** Paling sederhana, mudah dites, dan cukup cepat.
- Tidak dipilih: job di antrean (tidak ada worker karena `sync`); memanggil artisan lewat proses latar (`exec`), karena rapuh di Windows/Laragon dan sulit dites.

## Rancangan

1. **Rute:** `POST /analitik/perbarui`, nama `analitik.perbarui`, di dalam grup `analitik` yang sudah memakai `role:panitia,admin`.
2. **Controller** (`AnalitikController::perbarui`):
   - Ambil `Cache::lock('etl-dw', 300)`. Kalau gagal → kembali dengan pesan "Pembaruan data sedang berjalan".
   - Jalankan `EtlDw::jalankan()` dan ukur durasinya. Berhasil → kembali ke URL sebelumnya (filter dan tab tetap) dengan pesan "Data diperbarui (2,1 dtk)".
   - Gagal → kembali dengan pesan error singkat. Detailnya sudah tercatat di `etl_log.pesan` dan log Laravel.
3. **ETL dalam transaksi:** di `EtlDw::jalankan()`, langkah kosongkan + dimensi + fakta dibungkus `$this->dw->transaction(...)`. Tabel dikosongkan dengan `DELETE`, bukan `TRUNCATE`, supaya transaksinya tetap berlaku. Pencatatan `etl_log` tetap di luar transaksi agar status "gagal" tidak ikut di-rollback. Selama ETL berjalan, pembaca tetap melihat data lama (InnoDB MVCC).
4. **Perintah artisan** `app:etl-dw` memakai kunci yang sama. Kalau sedang terkunci, perintah menampilkan pesan dan keluar dengan status gagal.
5. **Tampilan** (`resources/views/analitik/index.blade.php` + `public/css/dashboard.css`):
   - Form POST kecil di samping teks "Data per … WIB". Tombolnya sekunder (putih, membulat, ikon putar) dan mengikuti gaya dropdown filter.
   - Saat dikirim, tombol nonaktif, ikon berputar, dan label menjadi "Memperbarui…". Ini mencegah klik ganda di sisi browser.
   - Pesan hasil tampil sebagai notifikasi kecil di kepala dashboard yang hilang sendiri. Tanpa teks penjelasan teori.
   - Tombol juga muncul di tampilan "Data warehouse belum diisi" kalau tabel DW sudah ada tetapi kosong.
6. **Test** (feature):
   - Panitia dan admin bisa memperbarui: redirect, pesan sukses, dan `etl_log` bertambah baris "berhasil".
   - Muzakki (peran `pemberi`) ditolak, dan tamu diarahkan ke login.
   - Kunci yang sedang dipakai memunculkan pesan "sedang berjalan" dan ETL tidak jalan.
   - ETL yang gagal di tengah jalan tidak mengosongkan DW, dan `etl_log` mencatat "gagal".

## Diserahkan ke pembangun

- Ikon putar (SVG inline) dan detail animasinya.
- Cara memaksa ETL gagal di test (misalnya mengganti binding `EtlDw` di container).
- Jika tes memakai SQLite untuk koneksi `dw`, pastikan transaksi dan `DELETE` tetap jalan di sana.
