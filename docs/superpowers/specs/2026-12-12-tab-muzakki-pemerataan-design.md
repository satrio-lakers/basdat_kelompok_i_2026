# Rombak tab "Muzakki & pemerataan" (DW 2)

Tanggal: 12 Desember 2026. Disetujui Aril.

## Masalah

Tab ini terasa sama dengan tab Penyaluran. Kartu KPI dan peta dihitung dari `fakta_penyaluran`, sedangkan `fakta_pemerataan` (indeks, Rp/kg per mustahik, kategori) diisi ETL tetapi tidak pernah dibaca. Dari sisi muzakki hanya ada angka lintas provinsi, dan `dim_muzakki` tidak dipakai.

## Pertanyaan yang dijawab tab

- Penyaluran: zakat sudah sampai di panti atau belum, dan seberapa cepat?
- Muzakki & pemerataan: siapa yang berzakat, dari mana, dan apakah pembagiannya merata antar kab/kota?

## Tata letak

1. KPI (4 kartu)
   - Kab/kota merata, beras fitrah: jumlah kab/kota berpanti dengan indeks ≥ 50, dari total kab/kota berpanti, plus meter.
   - Kab/kota merata, zakat maal: sama, dengan meter emas.
   - Muzakki berzakat: muzakki unik, plus persentase yang berzakat lebih dari sekali.
   - Zakat lintas provinsi: tetap.
2. Peta persebaran: tetap. Peta sudah memakai indeks saat provinsi dibuka.
3. Baris lebar-sempit
   - Kab/kota paling tertinggal (saklar Fitrah/Maal): kab/kota, panti, mustahik, diterima, per mustahik, dan indeks dengan label berwarna. Diurutkan dari indeks terendah, lalu mustahik terbanyak; 8 baris.
   - Sebaran indeks pemerataan (saklar): batang horizontal jumlah kab/kota per kategori, dengan warna yang sama seperti legenda peta.
4. Baris lebar-sempit
   - Asal muzakki per provinsi: muzakki, transaksi, beras, rupiah, dan persentase yang berzakat ke panti di provinsinya sendiri; 8 baris.
   - Seberapa sering muzakki berzakat: batang 1×, 2×, 3×, dan 4× ke atas.
5. Arus zakat antarprovinsi: tetap.

Kelompok umur tidak ditampilkan karena hampir semua data demo "Tidak diketahui".

## Data

- `OlapDw::pemerataan($f)` membaca `fakta_pemerataan` + `dim_lokasi`. Butirnya bulan, jadi filter Ramadan tidak dipakai; rentang Dari–Sampai tetap berlaku.
  - Indeks dihitung untuk seluruh rentang dengan rumus ETL: penerimaan per mustahik kab/kota dibanding rata-rata provinsinya × 100, maksimum 100.
  - Fitrah memakai kg dan maal memakai rupiah.
- `OlapDw::muzakki($f)` membaca `fakta_aliran_zakat` + `dim_lokasi`, dengan filter wilayah yang sama seperti arus (lokasi panti).

## Gaya

Kartu, dropdown, dan saklar yang sudah ada. Tidak ada teks teori di layar. Label indeks berupa pil kecil berwarna kategori.
