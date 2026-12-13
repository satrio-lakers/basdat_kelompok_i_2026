Lanjutkan proyek Portal Zakat (UAS Basis Data), Laravel 13, folder D:\semester 5\basdat\UAS_BASDAT_26, branch fitur-dw. Baca dulu docs/HANDOFF_SESI.md (terutama bagian 6 dan 8) dan memori proyek, lalu cek git status. Jangan ubah apa pun sebelum saya setuju.

ATURAN
- Bahasa Indonesia, santai, jangan bertele-tele. Kerjakan bertahap dan kabari tiap langkah. Setelah saya setuju, lanjut sampai selesai tanpa minta izin di tiap langkah.
- Commit tanpa trailer Co-Authored-By Claude, dan PR tanpa atribusi Claude.
- JANGAN push atau merge kalau tidak saya minta. Remote origin (Noyelz) menolak push dari akun saya, jadi push selalu ke remote fork (git push fork fitur-dw), lalu masuk lewat PR #3. gh CLI tidak ada; cek PR lewat API publik GitHub.
- Jangan jalankan pekerjaan berat di laptop (seeder skala penuh, notebook). Beri saya perintahnya. Test suite boleh (±15-80 detik), pakai timeout panjang.
- Pakai Laragon:
  PHP: C:\laragon\bin\php\php-8.5.10-nts-Win32-vs17-x64\php.exe
  MySQL: C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe -uroot
  (php di PATH adalah XAMPP 8.2, jangan dipakai)
- Preview: konfigurasi "portal-zakat" di .claude/launch.json. Akun demo panitia: panitia.1@demo.test / Panti12345. Panel browser sempit, jadi set viewport ±1100x700 untuk melihat dashboard.
- Backup database ke D:\semester 5\basdat\backup_db\ sebelum mengubah data.
- Jangan mengubah bagian lain di luar tugas (halaman depan, login, tab lain) kecuali saya minta.
- Perubahan visual besar: tunjukkan mockup atau screenshot dulu. Pilih sendiri skill yang cocok dan sebut singkat.

KEADAAN SEKARANG
- 137 test lulus. 12 commit belum di-push (fork/fitur-dw masih di 97b3b45). PR #3 belum ada komentar tim.
- Peta di tab Pemerataan, halaman provinsi, dan halaman kab/kota sudah kembali ke diorama 3D lama (keping provinsi + tokoh baju adat) dan sudah dipoles (commit 86fefdb). Klik makin spesifik: Indonesia → provinsi → kab/kota. Gaya ini pilihan saya; jangan diganti gaya lain.

TUGAS BERIKUTNYA (tanya saya dulu mana yang dikerjakan)
1. Masukan saya untuk peta 3D, kalau ada (ukuran tokoh, tebal keping, kamera, warna). Setelan cepatnya ada di HANDOFF bagian 8.
2. Cek yang belum dicek: cadangan 2D tanpa WebGL, dan bingkai kamera untuk provinsi kepulauan (Maluku, Kepulauan Riau, Papua).
3. Push ke fork kalau saya minta, lalu cek PR #3.
4. docs/DW_PANDUAN.md: skema bintang, alur ETL, contoh query OLAP, dan naskah demo ujian.
5. Satukan rumus indeks pemerataan yang ada di tiga tempat (lihat HANDOFF bagian 6).
