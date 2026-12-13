// Warna, format angka, dan skala peta (tanpa DOM, bisa diuji sendiri).
// Skala indeks: hijau (baik) ke tembaga (jauh kurang), dicek dengan validator palet skill dataviz.
export const KATEGORI = {
    sangat: ['#325c1c', 'Baik (75–100)'],
    cukup: ['#7aa64f', 'Cukup (50–74)'],
    kurang: ['#e8c873', 'Kurang (25–49)'],
    sangat_kurang: ['#a5662e', 'Jauh kurang (1–24)'],
    belum: ['#e4dfcf', 'Belum dapat'],
    tanpa_panti: ['#efece3', 'Belum ada panti mitra'],
};
// Skala nasional, satu hue dari muda ke tua: [batas rasio terhadap provinsi terbesar, warna, label].
export const SKALA_NASIONAL = [
    [0.6, '#325c1c', 'Terbanyak'],
    [0.3, '#5f8a3c', 'Banyak'],
    [0.1, '#a3c283', 'Sedang'],
    [0, '#dbe8cc', 'Sedikit'],
];
export const KOSONG = '#ebe7dc';
export const MENERIMA = '#5f8a3c';

export const angka = (n, desimal = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: desimal }).format(n || 0);
export function rupiah(n) {
    if (n >= 1e9) return `Rp${angka(n / 1e9, 2)} M`;
    if (n >= 1e6) return `Rp${angka(n / 1e6, 2)} jt`;
    return `Rp${angka(n)}`;
}
export const berat = (kg) => (kg >= 1000 ? `${angka(kg / 1000, 2)} ton` : `${angka(kg, 1)} kg`);
export const persen = (bagian, total) => (total > 0 ? Math.round((bagian / total) * 100) : 0);

export function warnaNasional(nilai, terbesar) {
    if (!(nilai > 0) || !(terbesar > 0)) return KOSONG;
    const r = nilai / terbesar;
    return SKALA_NASIONAL.find(([batas]) => r >= batas)[1];
}

export const aman = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
