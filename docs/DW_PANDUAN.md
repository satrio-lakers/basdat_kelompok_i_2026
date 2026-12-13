# Panduan Data Warehouse Portal Zakat

Dokumen ini untuk tim dan untuk persiapan ujian. Isinya: skema bintang `zakat_dw`, alur ETL, contoh query OLAP yang bisa langsung dijalankan, dan naskah demo.

Angka di dokumen ini diambil dari ETL terakhir (12 Desember 2026). Kalau data demo diulang, angkanya ikut berubah.

---

## 1. Gambaran singkat

Ada dua database terpisah:

| Database | Isi | Dipakai oleh |
|---|---|---|
| `zakat_uas` | Database operasional website: akun, panti, transaksi, penyaluran, stok gudang. Bentuknya ternormalisasi. | Semua halaman website |
| `zakat_dw` | Data warehouse dengan skema bintang. Hanya dibaca. | Dashboard `/analitik` dan peta |

Kenapa dipisah? Query analitik (jumlah per tahun, per provinsi, per kanal) berat kalau dijalankan di tabel operasional yang terus berubah. Di DW datanya sudah dirapikan: waktu sudah dalam WIB, wilayah sudah punya hierarki, dan nilai zakat sudah dihitung. Dashboard tinggal menjumlah.

Data mengalir satu arah: `zakat_uas` → ETL → `zakat_dw`. Dashboard tidak pernah menulis ke website.

Koneksi Laravel untuk DW bernama `dw` (`config/database.php`), nama database-nya dari `DW_DATABASE` (bawaan `zakat_dw`).

---

## 2. Skema bintang

Satu data warehouse berisi tiga "DW" dengan pertanyaan bisnis masing-masing. Ketiganya berbagi dimensi yang sama (*conformed dimension*), jadi filter waktu dan wilayah berlaku seragam di semua tab.

| DW | Pertanyaan | Tabel fakta |
|---|---|---|
| DW 1 Penyaluran | Zakat sudah sampai belum, dan berapa lama? | `fakta_penyaluran` |
| DW 2 Muzakki & pemerataan | Zakat dari mana ke mana? Merata atau tidak? | `fakta_aliran_zakat`, `fakta_pemerataan` |
| DW 3 Pembayaran | Kanal mana yang dipakai dan berhasil? | `fakta_pembayaran` |

```mermaid
erDiagram
    dim_waktu ||--o{ fakta_penyaluran : waktu_key
    dim_lokasi ||--o{ fakta_penyaluran : lokasi_key
    dim_yayasan ||--o{ fakta_penyaluran : yayasan_key
    dim_jenis_zakat ||--o{ fakta_penyaluran : jenis_zakat_key

    dim_waktu ||--o{ fakta_aliran_zakat : waktu_key
    dim_muzakki ||--o{ fakta_aliran_zakat : muzakki_key
    dim_lokasi ||--o{ fakta_aliran_zakat : "lokasi_muzakki_key, lokasi_panti_key"
    dim_yayasan ||--o{ fakta_aliran_zakat : yayasan_key
    dim_jenis_zakat ||--o{ fakta_aliran_zakat : jenis_zakat_key

    dim_waktu ||--o{ fakta_pemerataan : "waktu_key (tgl 1)"
    dim_lokasi ||--o{ fakta_pemerataan : lokasi_key
    dim_jenis_zakat ||--o{ fakta_pemerataan : jenis_zakat_key

    dim_waktu ||--o{ fakta_pembayaran : waktu_key
    dim_metode_pembayaran ||--o{ fakta_pembayaran : metode_key
    dim_status_pembayaran ||--o{ fakta_pembayaran : status_key
    dim_lokasi ||--o{ fakta_pembayaran : lokasi_muzakki_key
    dim_jenis_zakat ||--o{ fakta_pembayaran : jenis_zakat_key
```

Migration DW ada di `database/migrations/dw/` dan dijalankan terpisah:

```
php artisan migrate --database=dw --path=database/migrations/dw
```

### 2.1 Dimensi

Setiap dimensi punya *surrogate key* (`…_key`) milik DW sendiri dan *natural key* dari website (misalnya `yayasan_id`, `user_id`) untuk menelusuri asal datanya.

| Dimensi | Baris | Isi dan hierarki |
|---|---:|---|
| `dim_waktu` | 1.096 | Satu baris per tanggal, 2024–2026. Kuncinya angka `YYYYMMDD` (misal `20260320`) supaya mudah dibaca dan diurutkan. Hierarki **tahun → kuartal → bulan → hari**. Ada atribut `is_ramadan`, `hari_menuju_idulfitri`, `is_akhir_pekan`, `nama_hari`. |
| `dim_lokasi` | 513 | Semua kab/kota Indonesia, termasuk yang belum punya panti, supaya wilayah "belum tersentuh" tetap terlihat. Hierarki **kelompok pulau → provinsi → kab/kota**. Ada `is_ibu_kota`. |
| `dim_yayasan` | 704 | Panti penerima: nama, lokasi, gudang provinsi, jumlah mustahik layak, status verifikasi. |
| `dim_muzakki` | 1.201 | Pemberi zakat **tanpa data pribadi**: tidak ada nama, NIK, email, atau telepon. Isinya kode samaran (`MZK-000123`), gender, kelompok umur, dan lokasi. |
| `dim_jenis_zakat` | 2 | `fitrah` (disalurkan dalam kg beras) dan `mal` (rupiah). |
| `dim_metode_pembayaran` | 11 | Hierarki **kanal → penyedia** (QRIS / Virtual Account / E-wallet → bank atau dompet). Ada satu baris "Belum dipilih" untuk pesanan tanpa metode. |
| `dim_status_pembayaran` | 4 | Berhasil, menunggu, dibatalkan, kedaluwarsa, plus penanda `is_berhasil`. |

### 2.2 Fakta

| Fakta | Grain (satu baris = …) | Baris | Ukuran |
|---|---|---:|---|
| `fakta_penyaluran` | satu transaksi yang sudah dibayar, pada tanggal bayar | 2.178 | `nilai_zakat_rp`, `beras_kg`, `jumlah_jiwa`, `is_tersalur`, `lama_hari_salur` |
| `fakta_aliran_zakat` | satu transaksi yang sudah dibayar, dengan lokasi asal muzakki dan lokasi panti | 2.178 | `nilai_zakat_rp`, `beras_kg`, `is_lintas_provinsi` |
| `fakta_pemerataan` | kab/kota berpanti × bulan × jenis zakat. Baris bernilai nol tetap disimpan. | 10.758 | uang/beras diterima dan tersalur, per mustahik, `indeks_pemerataan`, `kategori` |
| `fakta_pembayaran` | satu pesanan (semua status), pada tanggal pesanan dibuat | 2.501 | `total_dibayar_rp`, `nilai_zakat_rp`, `is_berhasil`, `menit_sampai_bayar`, `jam` |

Beberapa hal yang perlu diingat:

- **Fitrah dan maal tidak pernah dijumlahkan.** Fitrah diukur dalam kg beras, maal dalam rupiah. Di dashboard keduanya selalu tampil terpisah.
- `nilai_zakat_rp` untuk fitrah hanya nilai berasnya, tanpa biaya admin dan ongkos kirim. Untuk maal nilainya sama dengan total yang dibayar.
- `fakta_pembayaran` memuat semua pesanan, termasuk yang gagal (2.501). Dua fakta lainnya hanya memuat yang berhasil dibayar (2.178).
- `fakta_pemerataan` adalah fakta **periodik** (snapshot per bulan), bukan per transaksi. Baris nol sengaja disimpan, karena "kab/kota ini tidak dapat apa-apa bulan ini" juga informasi.
- `etl_log` mencatat setiap ETL: waktu mulai, waktu selesai, status, dan jumlah baris per tabel.

---

## 3. Alur ETL

Kode: `app/Support/EtlDw.php`. Perintah: `php artisan app:etl-dw`. Di dashboard, panitia dan admin bisa menekan tombol **Perbarui data** (`POST /analitik/perbarui`).

Jenisnya **full refresh**: setiap kali dijalankan, tabel DW dikosongkan lalu diisi ulang dari awal. Untuk data ±2.500 transaksi prosesnya ±15 detik.

```mermaid
flowchart LR
    A[(zakat_uas)] -->|Extract| B[Baca transaksi, panti, user, penyaluran, metode bayar]
    B -->|Transform| C[UTC ke WIB, cari surrogate key, hitung nilai zakat, lama salur, lintas provinsi, indeks]
    C -->|Load| D[(zakat_dw)]
    D --> E[Dashboard /analitik]
```

### 3.1 Extract

Tabel website yang dibaca: `transaksi_zakat`, `transaksi_fitrah`, `yayasan`, `user`, `penyaluran`, `alokasi_transaksi`, `metode_pembayaran`, `wilayah_layanan`, dan `gudang`. Daftar provinsi dan kab/kota diambil dari `database/data/provinsi.php` dan `wilayah.php`, yaitu daftar yang sama dengan form registrasi.

### 3.2 Transform

| Aturan | Alasan |
|---|---|
| Waktu UTC diubah ke WIB sebelum dijadikan `waktu_key` | Transaksi pukul 23.00 WIB tidak boleh tercatat di hari berikutnya |
| Nilai fitrah = total − biaya admin − ongkir | Yang dihitung zakatnya, bukan biaya layanan |
| `lama_hari_salur` = hari dari bayar sampai bukti penyaluran lengkap | Menjawab "berapa lama sampai ke panti" |
| `is_lintas_provinsi` = provinsi muzakki ≠ provinsi panti | Menjawab "zakat menyeberang provinsi" |
| Muzakki diberi kode samaran, umur diubah jadi kelompok | Data pribadi tidak masuk DW |
| Lokasi yang tidak ada di daftar form tetap ditambahkan ke `dim_lokasi` | Data lama tidak hilang |
| Pesanan tanpa metode bayar diarahkan ke baris "Belum dipilih" | Tidak ada foreign key yang kosong |
| Indeks pemerataan dihitung per kab/kota × bulan × jenis | Lihat bagian 4 |

### 3.3 Load

- Urutan: kosongkan fakta lalu dimensi, isi dimensi, cari kuncinya, lalu isi fakta. Penyisipan dilakukan per 500 baris.
- **Semua berjalan dalam satu transaksi database.** Selama ETL berjalan, dashboard tetap menampilkan data lama. Kalau ETL gagal di tengah jalan, semuanya dibatalkan dan data lama tetap utuh. Status gagal dan pesannya masuk ke `etl_log`.
- `Cache::lock('etl-dw', 300)` mencegah tombol dan perintah artisan berjalan bersamaan.

### 3.4 Mengulang dari nol

```
php artisan migrate --database=dw --path=database/migrations/dw
php artisan app:etl-dw
```

Untuk mengulang data demo: `php artisan app:demo-reset`, lalu `php artisan app:etl-dw`.

---

## 4. Indeks pemerataan

Rumusnya hanya ada di satu tempat, `app/Support/IndeksPemerataan.php`. ETL, dashboard, dan peta semuanya memakai kelas ini.

```
rata-rata provinsi = total diterima kab/kota bermustahik ÷ total mustahik provinsi
indeks             = (diterima kab/kota ÷ mustahik kab/kota) ÷ rata-rata provinsi × 100
                     dibatasi 1–100; 0 bila belum menerima atau tidak punya mustahik
```

Artinya, sebuah kab/kota dibandingkan dengan provinsinya sendiri, bukan dengan seluruh Indonesia. Kab/kota yang menerima sesuai rata-rata provinsi atau lebih mendapat 100.

| Indeks | Kategori | Warna di peta |
|---|---|---|
| 75–100 | Sangat terjangkau | hijau tua |
| 50–74 | Cukup | hijau muda |
| 25–49 | Kurang | kuning |
| 1–24 | Sangat kurang | tembaga |
| 0 | Belum tersentuh | krem |

Contoh (dipakai juga di test): satu provinsi menerima Rp1.050.000 untuk 40 mustahik, jadi rata-ratanya Rp26.250 per mustahik. Kab. Gresik menerima Rp150.000 untuk 10 mustahik, atau Rp15.000 per mustahik. Indeksnya 15.000 ÷ 26.250 × 100 = **57 (cukup)**.

---

## 5. Operasi OLAP di dashboard

Kode query: `app/Support/OlapDw.php`. Dashboard tidak menampilkan istilah OLAP di layar; operasinya terjadi lewat kontrol.

| Operasi | Di dashboard | Di SQL |
|---|---|---|
| **Slice** | Pilih satu nilai di dropdown, misalnya Jenis = Fitrah | `WHERE j.kode = 'fitrah'` |
| **Dice** | Beberapa filter sekaligus: Periode + Pulau + Provinsi + Jenis (+ Kanal di tab Pembayaran) | `WHERE` di beberapa dimensi |
| **Roll-up** | Tombol butir waktu Hari → Bulan → Kuartal → Tahun | `GROUP BY w.tahun` (atau `WITH ROLLUP`) |
| **Drill-down** | Klik batang grafik untuk turun ke periode itu. Klik provinsi di peta untuk turun ke kab/kota. | `GROUP BY` di level yang lebih rinci |
| **Pivot** | Tabel "Zakat tersalur per wilayah dan waktu", tombol Wilayah × waktu ↔ Waktu × wilayah | `SUM(CASE WHEN … )` per kolom |

Filter yang tersedia: Periode (12 bulan terakhir, per tahun, Ramadan per tahun), Dari, Sampai, Jenis, Pulau, Provinsi, dan Kanal. Periode "Ramadan 2026" otomatis memotong ke hari-hari Ramadan saja lewat `dim_waktu.is_ramadan`.

---

## 6. Contoh query OLAP

Semua query di bawah sudah diuji di `zakat_dw` (12 Des 2026). Jalankan di MySQL/phpMyAdmin dengan database `zakat_dw`.

### 6.1 Slice: beras fitrah per tahun

```sql
SELECT w.tahun, SUM(f.beras_kg) AS beras_kg, COUNT(*) AS transaksi
FROM fakta_penyaluran f
JOIN dim_waktu w       ON w.waktu_key = f.waktu_key
JOIN dim_jenis_zakat j ON j.jenis_zakat_key = f.jenis_zakat_key
WHERE j.kode = 'fitrah'
GROUP BY w.tahun
ORDER BY w.tahun;
```

Hasil: 2024 = 3.505 kg, 2025 = 4.177,5 kg, 2026 = 4.470 kg.

### 6.2 Dice: zakat maal di Pulau Jawa tahun 2025

```sql
SELECT l.provinsi, SUM(f.nilai_zakat_rp) AS maal_rp
FROM fakta_penyaluran f
JOIN dim_waktu w       ON w.waktu_key = f.waktu_key
JOIN dim_lokasi l      ON l.lokasi_key = f.lokasi_key
JOIN dim_jenis_zakat j ON j.jenis_zakat_key = f.jenis_zakat_key
WHERE j.kode = 'mal' AND w.tahun = 2025 AND l.kelompok_wilayah = 'Jawa'
GROUP BY l.provinsi
ORDER BY maal_rp DESC;
```

Jawa Barat paling tinggi (±Rp406 juta), disusul Jawa Timur (±Rp311 juta).

### 6.3 Roll-up: maal per kuartal, subtotal per tahun, dan total keseluruhan

```sql
SELECT w.tahun, w.kuartal, SUM(f.nilai_zakat_rp) AS maal_rp
FROM fakta_penyaluran f
JOIN dim_waktu w       ON w.waktu_key = f.waktu_key
JOIN dim_jenis_zakat j ON j.jenis_zakat_key = f.jenis_zakat_key
WHERE j.kode = 'mal'
GROUP BY w.tahun, w.kuartal WITH ROLLUP;
```

Baris dengan `kuartal = NULL` adalah subtotal tahun, dan baris dengan `tahun = NULL` adalah total semuanya (±Rp13,26 miliar). Kuartal 1 2026 melonjak (±Rp2,77 miliar) karena Ramadan jatuh di bulan Maret.

### 6.4 Drill-down: dari provinsi ke kab/kota

```sql
SELECT l.kab_kota, COUNT(*) AS transaksi, SUM(f.beras_kg) AS beras_kg, SUM(f.is_tersalur) AS tersalur
FROM fakta_penyaluran f
JOIN dim_lokasi l ON l.lokasi_key = f.lokasi_key
WHERE l.provinsi = 'Jawa Timur'
GROUP BY l.kab_kota
ORDER BY transaksi DESC
LIMIT 5;
```

### 6.5 Pivot: beras fitrah per pulau × tahun

```sql
SELECT l.kelompok_wilayah,
       SUM(CASE WHEN w.tahun = 2024 THEN f.beras_kg ELSE 0 END) AS kg_2024,
       SUM(CASE WHEN w.tahun = 2025 THEN f.beras_kg ELSE 0 END) AS kg_2025,
       SUM(CASE WHEN w.tahun = 2026 THEN f.beras_kg ELSE 0 END) AS kg_2026
FROM fakta_penyaluran f
JOIN dim_waktu w  ON w.waktu_key = f.waktu_key
JOIN dim_lokasi l ON l.lokasi_key = f.lokasi_key
GROUP BY l.kelompok_wilayah
ORDER BY l.kelompok_wilayah;
```

### 6.6 Pemerataan: kab/kota paling tertinggal (maal 2026)

```sql
SELECT l.provinsi, l.kab_kota, MAX(p.mustahik_layak) AS mustahik, SUM(p.uang_diterima_rp) AS diterima_rp
FROM fakta_pemerataan p
JOIN dim_lokasi l      ON l.lokasi_key = p.lokasi_key
JOIN dim_jenis_zakat j ON j.jenis_zakat_key = p.jenis_zakat_key
WHERE j.kode = 'mal' AND p.waktu_key BETWEEN 20260101 AND 20261231 AND p.mustahik_layak > 0
GROUP BY l.provinsi, l.kab_kota
ORDER BY diterima_rp / MAX(p.mustahik_layak) ASC
LIMIT 5;
```

Hasilnya kab/kota yang punya panti dan mustahik, tetapi belum menerima zakat maal sama sekali tahun ini, misalnya Kota Semarang (522 mustahik).

### 6.7 Aliran: zakat yang menyeberang provinsi

```sql
SELECT asal.provinsi AS dari, tujuan.provinsi AS ke, COUNT(*) AS transaksi
FROM fakta_aliran_zakat a
JOIN dim_lokasi asal   ON asal.lokasi_key = a.lokasi_muzakki_key
JOIN dim_lokasi tujuan ON tujuan.lokasi_key = a.lokasi_panti_key
WHERE a.is_lintas_provinsi = 1
GROUP BY asal.provinsi, tujuan.provinsi
ORDER BY transaksi DESC
LIMIT 5;
```

Satu dimensi (`dim_lokasi`) dipakai dua kali dengan peran berbeda, sebagai asal dan tujuan. Pola ini disebut *role-playing dimension*.

### 6.8 Pembayaran: tingkat keberhasilan per kanal

```sql
SELECT m.nama_kanal, COUNT(*) AS pesanan, SUM(f.is_berhasil) AS berhasil,
       ROUND(100 * SUM(f.is_berhasil) / COUNT(*), 1) AS persen_berhasil,
       ROUND(AVG(f.menit_sampai_bayar), 1) AS rata_menit
FROM fakta_pembayaran f
JOIN dim_metode_pembayaran m ON m.metode_key = f.metode_key
GROUP BY m.nama_kanal
ORDER BY berhasil DESC;
```

Ketiga kanal berhasil ±88–89%, dan rata-rata dibayar ±13 menit setelah pesanan dibuat.

### 6.9 Ramadan dibanding di luar Ramadan

```sql
SELECT w.is_ramadan, COUNT(*) AS transaksi, SUM(f.beras_kg) AS beras_kg
FROM fakta_penyaluran f
JOIN dim_waktu w ON w.waktu_key = f.waktu_key
GROUP BY w.is_ramadan;
```

Semua beras fitrah (12.152,5 kg) masuk di bulan Ramadan, dan 1.481 dari 2.178 transaksi terjadi saat Ramadan.

### 6.10 Riwayat ETL

```sql
SELECT id, mulai_at, selesai_at, status, jumlah_baris
FROM etl_log
ORDER BY id DESC
LIMIT 5;
```

---

## 7. Naskah demo ujian (±10 menit)

**Persiapan:**

- Jalankan server: `php artisan serve` (port 8000). Pastikan MySQL Laragon menyala.
- Login sebagai panitia: `panitia.1@demo.test` / `Panti12345`. Daftar akun lain ada di `docs/DEMO_AKUN.md`.
- Buka `/analitik`. Siapkan phpMyAdmin dengan database `zakat_dw` di tab lain, plus query dari bagian 6.
- Layar minimal ±1100 px lebar agar dashboard tidak bertumpuk.

| Menit | Yang dilakukan | Yang diucapkan |
|---|---|---|
| 0–1 | Tunjukkan dua database di phpMyAdmin: `zakat_uas` dan `zakat_dw` | "Website memakai database ternormalisasi. Untuk analisis kami pisahkan ke data warehouse berskema bintang, diisi lewat ETL." |
| 1–3 | Tunjukkan diagram skema bintang (bagian 2), lalu buka `fakta_penyaluran` dan `dim_waktu` | "Ada 7 dimensi dan 4 fakta untuk tiga DW. Dimensi waktu dan lokasi dipakai bersama. Grain `fakta_penyaluran` adalah satu transaksi yang sudah dibayar." |
| 3–4 | Di dashboard, tekan **Perbarui data**, lalu tunjukkan `etl_log` | "ETL-nya full refresh dalam satu transaksi. Kalau gagal, data lama tetap utuh. Setiap proses tercatat di log." |
| 4–5 | Tab **Ringkasan** → ubah Jenis jadi Fitrah, lalu tambah Pulau = Jawa | "Memilih satu jenis zakat itu *slice*. Menambah filter pulau dan periode jadi *dice*." |
| 5–6 | Tab **Penyaluran** → ganti butir Tahun → Bulan, lalu klik satu batang | "Tombol butir waktu adalah *roll-up* dan *drill-down* di hierarki waktu. Klik batang langsung turun ke periode itu." |
| 6–8 | Tab **Pemerataan** → peta 3D → klik Jawa Timur → klik satu kab/kota hijau | "Ini *drill-down* di hierarki lokasi: Indonesia, provinsi, lalu kab/kota. Warnanya dari indeks pemerataan, yaitu penerimaan per mustahik dibanding rata-rata provinsinya." |
| 8 | Di tab Pemerataan, tabel "Zakat tersalur per wilayah dan waktu" → tombol Waktu × wilayah | "Ini *pivot*: baris dan kolom ditukar." |
| 9 | Tab **Muzakki** lalu **Pembayaran** → filter Kanal = QRIS | "DW 2 menjawab zakat dari mana ke mana. DW 3 menjawab kanal mana yang paling lancar." |
| 9–10 | Jalankan query 6.3 (`WITH ROLLUP`) dan 6.7 di phpMyAdmin | "Ini operasi yang sama dalam SQL. Lonjakan Kuartal 1 2026 karena Ramadan jatuh di bulan Maret." |

**Kalau ada yang macet:**

- Peta tidak muncul: browser tanpa WebGL otomatis memakai peta 2D, dan datanya tetap sama.
- Dashboard kosong ("Data warehouse masih kosong"): jalankan `php artisan app:etl-dw`.

---

## 8. Pertanyaan yang mungkin muncul

**Kenapa skema bintang, bukan snowflake?**
Hierarki wilayah (pulau → provinsi → kab/kota) dan waktu disimpan rata di satu tabel dimensi. Query cukup satu kali JOIN per dimensi, dan dimensinya kecil (paling besar 1.201 baris), jadi duplikasi nama provinsi tidak jadi masalah.

**Kenapa `waktu_key` berbentuk 20260320, bukan auto-increment?**
Supaya mudah dibaca dan bisa difilter sebagai rentang (`BETWEEN 20260101 AND 20261231`) tanpa JOIN.

**Kenapa full refresh, bukan incremental?**
Datanya masih kecil (±2.500 transaksi, ±15 detik), dan status transaksi lama bisa berubah (misalnya penyaluran baru selesai), sehingga full refresh paling aman. Kalau data membesar, langkah berikutnya adalah ETL incremental berdasarkan `updated_at`.

**Kenapa ada dua fakta dengan jumlah baris sama (penyaluran dan aliran)?**
Grain-nya sama, tetapi dimensinya beda. Aliran butuh muzakki dan lokasi asal, sedangkan penyaluran butuh status dan lama salur. Memisahkannya membuat tiap DW menjawab pertanyaannya sendiri.

**Data pribadi muzakki ikut masuk?**
Tidak. `dim_muzakki` hanya berisi kode samaran, gender, kelompok umur, dan lokasi.

**Kenapa fitrah dan maal tidak dijumlahkan?**
Satuannya berbeda: fitrah disalurkan sebagai beras (kg), maal sebagai uang (rupiah).
