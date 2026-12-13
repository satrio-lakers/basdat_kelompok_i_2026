# Revisi dashboard /analitik (12 Desember 2026)

Revisi dari Aril setelah tab pemerataan dirombak. Catatan asalnya ada di `docs/HANDOFF_SESI.md` bagian 8.

## Tujuan

- Tiap tab menjawab satu pertanyaan, supaya Penyaluran dan Pemerataan tidak lagi terasa sama.
- Tampilan dashboard seperti BI tool profesional (acuan: 21st.dev, Horizon UI, panduan choropleth Datawrapper), bukan "AI slop".
- Tidak ada elemen yang kelihatan bisa diklik padahal tidak.
- Teks pendek dan natural.

## Bukan tujuan

- Mengubah skema DW atau ETL.
- Menambah teks teori OLAP di layar. Teori tetap masuk dokumen dan naskah demo.

## Pilihan yang diputuskan Aril

1. **Struktur tab: opsi (a)+(b).**

   | Tab | Pertanyaan | Isi |
   |---|---|---|
   | Ringkasan | Gambaran umum | tetap |
   | Penyaluran | Sudah sampai? Berapa lama? | KPI tersalur, lama hari, belum sampai, grafik per periode, status |
   | Pemerataan | Ke mana, dan adil atau tidak? | KPI merata, peta, kab/kota tertinggal, sebaran indeks, panti terbesar, pivot wilayah × waktu |
   | Muzakki | Siapa yang berzakat, dari mana? | KPI muzakki, asal muzakki, frekuensi, arus antarprovinsi |
   | Pembayaran | Lewat kanal apa? | tetap |

   Opsi (c), yang hanya mengganti nama, ditolak karena isinya tetap tumpang tindih.

2. **Peta: datar 2D tanpa tokoh.**
   - Diorama Three.js dan tokoh baju adat dicopot dari dashboard. Kodenya tetap ada di riwayat git (`990334a`).
   - Peta jadi choropleth SVG:
     - warna bertingkat dan batas wilayah tipis berwarna krem;
     - legenda berupa batang bertingkat;
     - tooltip berisi nama, angka, dan satu baris konteks;
     - hover menebalkan batas wilayah.

## Keputusan desain (dari Claude, boleh dikoreksi)

- **Layout:** sidebar kiri berisi nama aplikasi (tautan ke `/home`) dan daftar tab. Area isi memuat judul, status data, tombol Perbarui data, lalu filter.
- **Kartu:** latar putih tanpa garis tepi, sudut 18px, bayangan `0 1px 2px rgba(34,48,28,.04), 0 6px 20px rgba(34,48,28,.06)`.
- **Kartu KPI:**
  - ikon bulat di kiri atas dengan latar krem dan ikon hijau atau emas;
  - label 12,5px;
  - angka 28–30px tebal dengan angka rata (tabular).
- **Warna:** hijau `#325c1c`, emas `#d9a520`, krem `#f6f4ec`, teks `#22301c`. Tidak ada kuning `#ffc933` atau oranye `#e8892b`.
- **Skala indeks:**

  | Kategori | Warna |
  |---|---|
  | Sangat terjangkau | `#325c1c` |
  | Cukup | `#7f9d5a` |
  | Kurang | `#c9a54e` |
  | Sangat kurang | `#9a6a35` |
  | Belum | `#e4dfcf` |

- **Skala nasional:** hijau bertingkat dari `#e3ecd6` sampai `#325c1c`.
- **Elemen yang hanya kelihatan bisa diklik:**
  - Hover baris tabel hanya ada pada baris yang memang berupa tautan.
  - Baris kab/kota tertinggal menjadi tautan ke halaman kab/kota.
  - "Portal Zakat" menjadi tautan.
- **Teks:** judul pendek seperti tulisan orang, tanpa label "Artinya:". Subjudul hanya dipakai bila perlu.
