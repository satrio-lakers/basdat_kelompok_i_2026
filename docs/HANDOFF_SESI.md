# Serah terima sesi: Portal Zakat (UAS Basis Data)

Diperbarui 12 Desember 2026 (setelah peta 3D dipoles). Baca file ini dulu, lalu cek git status dan database sebelum mengubah apa pun.

## 1. Proyek

- Folder: `D:\semester 5\basdat\UAS_BASDAT_26`. Laravel 13, Blade, MySQL.
- Pengguna: Aril Satrio (GitHub `satrio-lakers`). Pakai bahasa Indonesia yang santai dan tidak bertele-tele.
- Repo kelompok: `origin` = `Noyelz/basdat_kelompok_i_2026` (publik; Aril tidak bisa push langsung). Fork: `fork` = `satrio-lakers/basdat_kelompok_i_2026`. Alurnya push ke fork lalu buka Pull Request.
- `gh` CLI tidak terpasang. Status PR dicek lewat API publik GitHub (`https://api.github.com/repos/Noyelz/basdat_kelompok_i_2026/pulls/3`).
- Dokumen: `PANDUAN_LENGKAP_PORTAL_ZAKAT.md`, `!wajib_baca.md`, `docs/DEMO_AKUN.md`, `docs/TOKOH_BAJU_ADAT.md`, `docs/PROMPT_SESI_BARU.md` (prompt untuk sesi berikutnya), rancangan di `docs/superpowers/specs/`, rencana di `docs/superpowers/plans/`.

## 2. Aturan kerja

- **Commit dan PR tanpa trailer `Co-Authored-By: Claude`** atau atribusi Claude apa pun.
- Push, merge, dan force push hanya kalau diminta.
- Kerjakan bertahap dan kabari tiap langkah. Tanya dulu sebelum mengubah apa pun. Setelah disetujui, lanjut sampai selesai tanpa berhenti minta izin di tiap langkah.
- Laptop low-spec: jangan jalankan seeder skala penuh, notebook, atau pekerjaan berat. Berikan perintahnya untuk dijalankan Aril. Test suite boleh dijalankan (±40–80 detik; pakai timeout panjang).
- PHP: `C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe`. `php` di PATH adalah XAMPP 8.2 dan tidak cocok.
- MySQL Laragon: `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe -uroot` (tanpa kata sandi).
- Backup database ke `D:\semester 5\basdat\backup_db\` sebelum migration atau perubahan data. Ini termasuk menekan tombol "Perbarui data", karena tombol itu mengisi ulang `zakat_dw`.
- Gaya dashboard: seperti dashboard BI profesional. Filter berupa dropdown sebaris, fitur dalam kartu, dan tanpa teks penjelasan teori di layar (teori masuk dokumen/naskah demo). Aril tidak suka tampilan "AI slop". Kalau ragu, minta screenshot referensi.
- Test: `artisan test` (**137 lulus**, 12 Des 2026), `node --test tests/js/kalkulator-maal.test.cjs`, dan `npm run build` setelah mengubah `resources/js/peta/`.

## 3. Keadaan git (12 Desember 2026)

- `origin/main` = `5209507` (merge PR #2).
- Branch aktif `fitur-dw`: 25 commit di atas `origin/main`.
- `fork/fitur-dw` masih di `97b3b45`. **12 commit terbaru belum di-push** (tombol Perbarui data, rombakan tab pemerataan, revisi dashboard, peta 3D `86fefdb`, dokumen), jadi belum masuk PR #3. Push hanya kalau Aril minta, dan selalu ke remote `fork` (`git push fork fitur-dw`), bukan `origin`.
- PR #3 (`fitur-dw` → `Noyelz/main`) masih open, belum di-merge, tanpa konflik, dan belum ada komentar atau review dari tim.
- Branch lama (`cadangan-main-lama`, `cadangan-sebelum-bersih`, `fase7-peta-3d`, `perbaikan-maal`, `fase4-data-demo`, `fitur-peta`) jangan di-push. Boleh dihapus kalau Aril setuju.

## 4. Database lokal

- `zakat_uas` (website): 1.910 akun, 704 panti (nama tanpa nomor), 38 gudang, dan 2.501 transaksi demo Jan 2024 – Nov 2026.
- `zakat_dw` (data warehouse): terakhir diisi ETL pada 12 Des 2026. Isinya 704 yayasan, 2.501 baris fakta pembayaran, dan 2.178 baris fakta penyaluran. Backup sebelum tombol dicoba: `backup_db\zakat_dw_sebelum_tombol_perbarui_20261212_1606.sql`.
- Akun demo (kata sandi `Panti12345`, konstanta `DaftarAkunDemo::KATA_SANDI`): `panitia.1@demo.test`, `muzakki.0001@demo.test`, `panti.jawa-timur@demo.test`. Admin `admin@zakat.test`: kata sandinya hanya Aril yang tahu.
- Server: `artisan serve` port 8000. Konfigurasi preview ada di `.claude/launch.json` dengan nama `portal-zakat`.
- Data demo bisa diulang dengan `php artisan app:demo-reset`, lalu `php artisan app:etl-dw`.

## 5. Yang sudah selesai

1. 38 gudang provinsi, metode bayar simulasi (QRIS/VA/e-wallet), lupa kata sandi lewat Kotak Surat Demo, kalkulator zakat maal, dan zakat maal langsung ke panti.
2. Data demo transaksi 2024–2026 (±2.500 transaksi, 704 panti) dan `app:demo-reset`.
3. Data warehouse `zakat_dw` dengan skema bintang: 7 dimensi, 4 fakta, dan `etl_log`.
   - DW 1 Penyaluran: `fakta_penyaluran`.
   - DW 2 Muzakki & pemerataan: `fakta_aliran_zakat` dan `fakta_pemerataan`.
   - DW 3 Pembayaran: `fakta_pembayaran`.
   - ETL dijalankan dengan `php artisan app:etl-dw` (full refresh). Kode: `app/Support/EtlDw.php`.
   - **Panduan untuk tim dan ujian: `docs/DW_PANDUAN.md`** (skema bintang, alur ETL, indeks, 10 contoh query OLAP yang sudah diuji, naskah demo ±10 menit, dan tanya-jawab). Angkanya diambil dari ETL 12 Des 2026, jadi perlu diperbarui kalau data demo diulang.
4. Dashboard `/analitik` (panitia + admin) bertab Ringkasan, Penyaluran, Pemerataan, Muzakki, dan Pembayaran, dengan sidebar kiri. Rancangan: `docs/superpowers/specs/2026-12-12-revisi-dashboard-analitik-design.md`.
   - Penyaluran menjawab "sudah sampai, berapa lama". Pemerataan menjawab "ke mana, adil atau tidak" (peta, kab/kota tertinggal, indeks, pivot, panti terbesar). Muzakki menjawab "siapa dan dari mana".
   - Filter Periode/Dari/Sampai/Jenis/Pulau/Provinsi/Kanal.
   - Grafik kolom yang bisa di-drill-down dan pivot heatmap.
   - Halaman `/analitik/provinsi/{slug}` dan `/{kab}`.
   - File utama: `app/Support/OlapDw.php`, `AnalitikDw.php`, `AnalitikController.php`, `resources/views/analitik/`.
5. **Tombol "Perbarui data"** (12 Des 2026, rancangan `docs/superpowers/specs/2026-12-12-tombol-perbarui-data-design.md`):
   - Lokasi dan akses: `POST /analitik/perbarui`, untuk panitia dan admin.
   - Pengaman: ETL berjalan dalam satu transaksi, jadi data lama tetap tampil dan tetap utuh kalau ETL gagal. Kunci `Cache::lock('etl-dw', 300)` dipakai bersama `app:etl-dw`. Batas waktu PHP dinaikkan ke 300 detik.
   - Uji coba: sudah dites di browser. ETL nyata selesai dalam ±15 detik, dan filter tetap setelah halaman kembali.

6. **Indeks pemerataan** dibaca dari `fakta_pemerataan` (`OlapDw::pemerataan()`), data muzakki dari `fakta_aliran_zakat` (`OlapDw::muzakki()`, `OlapDw::aliran()`). Penjelasan indeks: `docs/superpowers/specs/2026-12-12-tab-muzakki-pemerataan-design.md`.
   - Rumus indeks dan kategorinya sekarang hanya ada di `app/Support/IndeksPemerataan.php`, dipakai ETL, OLAP, dan `PetaZakatController` (test: `tests/Unit/IndeksPemerataanTest.php`). Aturannya: kab/kota tanpa mustahik layak berindeks 0 dan tidak ikut rata-rata provinsi. Di data sekarang kasus ini tidak ada, jadi angka dashboard tidak berubah. Peta memakai nama kunci warna sendiri (`sangat`, `belum`, `tanpa_panti`), yang dipetakan di `kategoriPeta()`.
7. **Revisi dashboard 12 Des 2026** (commit `e10d754`): tab dipecah, sidebar, kartu tanpa garis tepi dengan ikon KPI, palet indeks kalem (`#325c1c`, `#7aa64f`, `#e8c873`, `#a5662e`, `#e4dfcf`), teks ditulis ulang, "Portal Zakat" jadi tautan, dan hover baris tabel hanya untuk baris tautan.

## 6. Belum selesai

- Masukan Aril atas peta 3D yang sudah dipoles (bagian 8): ukuran tokoh, tebal keping, kecepatan kamera, dan sebagainya.
- Push commit terbaru ke `fork/fitur-dw` supaya PR #3 ikut terupdate. Tunggu izin Aril.
- Perbaikan dari hasil evaluasi tim atas PR #3 (belum ada komentar).

## 7. Catatan kecil yang ditunda

- Tombol Perbarui data:
  - Pesan gagal ikut hilang setelah 5 detik.
  - `back()` bergantung pada header Referer.
  - Nomor kunci DW terus naik setiap ETL dijalankan.
  - ETL lewat terminal yang lebih dari 5 menit bisa tumpang tindih dengan tombol.
- Kartu beras fitrah tidak diurutkan ulang menurut harga gudang.
- Harga "Mulai" diambil dari lot terlama.
- Sesi di perangkat lain tidak keluar setelah reset kata sandi.
- Seeder operasional dan migration metode pembayaran tidak atomik.

## 8. Peta 3D (selesai 12 Desember 2026, belum di-push)

**Riwayat:** di `e10d754` peta 3D diganti SVG datar, dan Aril menilainya jelek. Tiga gaya alternatif (prisma ekstrusi, keramik, kolom) juga ditolak. Aril memilih diorama lama dari `f134720` (keping provinsi + tokoh baju adat), lalu minta dipoles. Jangan ganti gayanya tanpa mockup.

**Yang dibuat:**
- `resources/js/peta/main.js`: data, warna, tooltip, panel, legenda, dan klik. Memuat `peta3d.js` bila ada WebGL, kalau tidak `peta2d.js` (SVG lama).
- `resources/js/peta/peta3d.js`: diorama Three.js. Ada keping bertepi membulat, bayangan lembut, laut bertitik ala atlas, dan garis khatulistiwa. Render hanya saat ada perubahan, pixel ratio maksimal 1,5.
- `resources/js/peta/tokoh.js`: tokoh baju adat di semua provinsi, digambar ulang bergaya stiker bertepi putih, aksen emas kalem tanpa kuning/oranye menyala. Daftar baju tetap perlu dicek tim (`docs/TOKOH_BAJU_ADAT.md`).
- Alur makin spesifik:
  - Indonesia: hover mengangkat provinsi, dan baris peringkat di panel juga mengangkat provinsinya. Klik membuat kamera terbang ke provinsi lalu membuka halaman provinsi.
  - Provinsi: kamera turun dari Indonesia sementara kab/kota terangkat. Tokoh dan tiang gudang emas ada di ibu kota. Klik kab/kota hijau membuka halaman kab/kota.
  - Kab/kota: wilayah itu naik paling tinggi dengan dinding emas, dan tokohnya berdiri di sana.
- Tombol "Tampilan awal" muncul setelah peta diputar atau diperbesar. Paket `three` dipasang lagi (devDependency).
- 137 test lulus. Dicek di preview dengan data DW asli: Indonesia → Jawa Timur → Kab. Jember, dan DKI Jakarta.

**Dicek 12 Des 2026 (sesi berikutnya):**
- Cadangan 2D jalan di halaman Indonesia dan provinsi (diuji dengan WebGL dimatikan lewat iframe). Di mode provinsi, tepi pulau sekarang krem gelap (`svg.mode-provinsi` di `dashboard.css`) agar pulau yang belum menerima tetap terlihat.
- Bingkai Maluku, Papua, NTT, Kepri, Maluku Utara, dan Sulut dilihat. Kamera, tebal keping, dan besar tokoh di halaman provinsi sekarang mengikuti **gugus utama** (`gugusUtama()` di `peta3d.js`): kab/kota yang pusatnya lebih jauh dari 4× jarak median tetap digambar, tetapi tidak ikut dibingkai. Ini hanya mengenai Kab. Natuna, Kab. Kepulauan Sula, Kab. Pulau Taliabu, dan Kab. Kepulauan Talaud.
- Batasnya: Kepri tetap agak lebar karena Kab. Bintan memuat Kepulauan Tambelan jauh di timur. Maluku Utara memanjang utara–selatan, jadi sisi kiri-kanan panel tetap kosong.

**Belum dicek:**
- Rasa gerakan kamera belum dinilai Aril di browsernya sendiri.

**Tombol setelan cepat di `peta3d.js`** (ubah, lalu `npm run build`):
- `TEBAL_NASIONAL` (0,46): tebal keping provinsi di peta Indonesia.
- `TINGGI_TOKOH` (2,05): tinggi tokoh di peta Indonesia.
- Ukuran tokoh di halaman provinsi/kab-kota: baris `ukuranTokoh = ...`.
- Kemiringan kamera: `ARAH` (miring) dan `ARAH_TEGAK` (halaman kab/kota).
- Seberapa penuh layar terisi: `isi` di fungsi `bingkai` (0,94 Indonesia, 0,86 provinsi).
- Lama animasi: angka milidetik di `buka()` dan `pergi()`.
- Warna provinsi latar: `REDUP` di `main.js`.
- Geser tokoh yang berdempetan: objek `GESER` di `peta3d.js`.
