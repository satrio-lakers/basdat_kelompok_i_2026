# ETL Pentaho Spoon: zakat_uas → zakat_dw

ETL ini mengerjakan hal yang sama dengan `php artisan app:etl-dw` (`app/Support/EtlDw.php`). Setiap kali dijalankan, ia mengosongkan data warehouse lalu mengisinya ulang dari database website (full refresh). Tabel yang diisi:

- 7 tabel dimensi: waktu, lokasi, jenis zakat, status, metode bayar, yayasan, dan muzakki.
- 4 tabel fakta: pembayaran, penyaluran, aliran zakat, dan pemerataan.

**Sudah diuji 13 Desember 2026.** Pengujian memakai dump `zakat_uas` dan `zakat_dw` dari Aril. Hasil ETL Spoon dibandingkan baris per baris dengan hasil ETL Laravel, dan ke-11 tabel **identik**:

| Tabel | Jumlah baris |
|---|---|
| dim_waktu | 1.096 |
| dim_lokasi | 513 |
| dim_yayasan | 704 |
| dim_muzakki | 1.201 |
| fakta_pembayaran | 2.501 |
| fakta_penyaluran | 2.178 |
| fakta_aliran_zakat | 2.178 |
| fakta_pemerataan | 10.800 |

Karena isinya sama persis, dashboard analitik di website tetap berjalan seperti biasa.

## Isi folder

| File | Fungsi |
|---|---|
| `etl_zakat_dw.kjb` | **Job utama.** Mencatat log, mengosongkan DW, menjalankan 12 transformasi berurutan, lalu mencatat log berhasil. Kalau ada langkah yang gagal, log ditandai gagal dan job berhenti. |
| `01_dim_waktu.ktr` … `08_dim_muzakki.ktr` | Transformasi untuk tabel dimensi. |
| `09_fakta_pembayaran.ktr` … `12_fakta_pemerataan.ktr` | Transformasi untuk tabel fakta. Urutannya penting: tabel fakta mencari surrogate key dari tabel dimensi. |
| `dim_lokasi.csv` | Daftar 513 kab/kota (kelompok wilayah → provinsi → kab/kota), dibaca oleh `02_dim_lokasi.ktr`. |
| `jalankan_etl.bat` | Menjalankan job sekali klik lewat Kitchen. Di akhir muncul pesan **[BERHASIL]** atau **[GAGAL]**. |

Setiap transformasi berisi:

1. **Table Input** (*Extract + Transform*): membaca dari `zakat_uas` dan mengubah datanya. Transformasinya meliputi konversi waktu UTC → WIB, pencarian surrogate key, perhitungan nilai zakat, dan perhitungan indeks pemerataan.
2. **Table Output** (*Load*): menyimpan hasilnya ke tabel `zakat_dw`.

## Cara menjalankan

**Syarat:**
- Pentaho Data Integration 9.x dengan Java 8 atau 11.
- `mysql-connector-j-8.x.jar` ada di folder `data-integration\lib`.
- Database `zakat_uas` dan `zakat_dw` sudah ada. Tabel DW dibuat dengan `php artisan migrate --database=dw --path=database/migrations/dw`.

**Cara 1: sekali klik**
1. Buka `jalankan_etl.bat` dengan Notepad. Ubah `PDI_HOME` ke folder `data-integration` Pentaho kalian. Kalau perlu, ubah juga `DB_USER` dan `DB_PASS`.
2. Klik dua kali `jalankan_etl.bat`.

**Cara 2: lewat Spoon, untuk demo atau screenshot laporan**
1. Buka Spoon, lalu **File → Open → `etl_zakat_dw.kjb`**.
2. Klik **Run**. Di tab **Parameters**, isi DB_HOST, DB_PORT, DB_USER, DB_PASS, SRC_DB, dan DW_DB kalau berbeda dari default (`localhost`, `3306`, `root`, kosong, `zakat_uas`, `zakat_dw`).
3. Untuk melihat isi query sebuah transformasi, klik dua kali entri `.ktr` di job, lalu klik dua kali langkah *Extract + Transform*.

> Jalankan **job**-nya, jangan file `.ktr` satu per satu. Transformasi tidak mengosongkan tabelnya sendiri, jadi menjalankan satu `.ktr` dua kali akan menimbulkan error duplikat.

## Catatan

- **Lokasi folder Pentaho:** taruh di folder yang namanya **tanpa spasi**, misalnya `C:\pentaho\data-integration`. `Kitchen.bat` bawaan Pentaho gagal kalau path foldernya mengandung spasi.
- **MySQL dan MariaDB:** sudah diuji di MariaDB 10.4 (XAMPP). Query-nya hanya memakai SQL standar yang juga jalan di MySQL 8 (Laragon).
- **Zona waktu:** waktu di database website dianggap UTC (sama dengan Laravel) lalu diubah ke WIB (+7 jam). Jalankan ETL di server MySQL yang sama dengan website.
- **Kalau ETL gagal di tengah jalan:** data DW yang lama sudah terhapus. Perbaiki error-nya, lalu jalankan ulang.
- **Tombol "Perbarui data" di dashboard** tetap memakai ETL Laravel. Hasil kedua ETL sama, jadi keduanya boleh dipakai.
