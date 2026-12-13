// Tokoh berbaju adat per provinsi (ilustrasi sederhana, gaya stiker bertepi putih). Daftar ini HARUS diperiksa tim:
// lihat docs/TOKOH_BAJU_ADAT.md. Kolom: nama pakaian, warna baju, warna aksen, warna bawahan, penutup kepala,
// motif garis (opsional), noken (opsional). Warna aksen memakai emas kalem, bukan kuning/oranye menyala.
export const BAJU = {
    'Aceh': ['Ulee Balang', '#1f1d1a', '#d9a520', '#6b1d1d', 'meukeutop'],
    'Sumatera Utara': ['Ulos Batak', '#7a1620', '#f4f1e8', '#1f1d1a', 'ikat'],
    'Sumatera Barat': ['Bundo Kanduang', '#8b1a1a', '#d9a520', '#5a1010', 'tanduk'],
    'Riau': ['Melayu Teluk Belanga', '#1f6f50', '#d9a520', '#5a3d0c', 'tanjak'],
    'Kepulauan Riau': ['Kurung Melayu', '#a8741f', '#f4e3b0', '#6b4310', 'tanjak'],
    'Jambi': ['Melayu Jambi', '#6a1b4d', '#d9a520', '#3d0f2c', 'tanjak'],
    'Sumatera Selatan': ['Aesan Gede', '#a01f2c', '#d9a520', '#7a1220', 'mahkota'],
    'Kepulauan Bangka Belitung': ['Paksian', '#a3263b', '#d9a520', '#6b1424', 'mahkota'],
    'Bengkulu': ['Melayu Bengkulu', '#25292e', '#c9a227', '#7a1620', 'tanjak'],
    'Lampung': ['Tulang Bawang', '#f4f1e8', '#d9a520', '#8b1a1a', 'siger'],
    'DKI Jakarta': ['Pangsi Betawi', '#f4f1e8', '#a8322a', '#1f1d1a', 'peci'],
    'Jawa Barat': ['Pangsi Sunda', '#232220', '#7a4a21', '#232220', 'iket'],
    'Banten': ['Pangsi Banten', '#1f1d1a', '#4b2e83', '#1f1d1a', 'iket'],
    'Jawa Tengah': ['Beskap', '#1f1d1a', '#d9a520', '#6b4423', 'blangkon'],
    'DI Yogyakarta': ['Surjan', '#4a3b2a', '#d9c08c', '#5a3a1a', 'blangkon'],
    'Jawa Timur': ['Pesa’an Madura', '#1f1d1a', '#a8322a', '#1f1d1a', 'udeng', true],
    'Bali': ['Payas Madya', '#f3efe4', '#d9a520', '#a8741f', 'udeng-putih'],
    'Nusa Tenggara Barat': ['Lambung Sasak', '#141412', '#a8322a', '#7a1620', 'sapuk'],
    'Nusa Tenggara Timur': ['Tenun Rote', '#5a2d0c', '#b5702c', '#3b1d08', 'tilangga'],
    'Kalimantan Barat': ['King Baba', '#7a4a21', '#a8322a', '#3b240f', 'bulu'],
    'Kalimantan Tengah': ['Sangkarut', '#3d2b1f', '#d9a520', '#7a1620', 'bulu'],
    'Kalimantan Selatan': ['Bagajah Gamuling', '#c4952a', '#8b1a1a', '#5a1010', 'mahkota'],
    'Kalimantan Timur': ['Kustin', '#2d2d2b', '#a8322a', '#1f1d1a', 'bulu'],
    'Kalimantan Utara': ['Ta’a Dayak', '#1f1d1a', '#d9a520', '#7a1620', 'bulu'],
    'Sulawesi Utara': ['Laku Tepu', '#a0183c', '#d9b45a', '#5a0d22', 'ikat'],
    'Gorontalo': ['Biliu', '#a8741f', '#7d2181', '#7d2181', 'mahkota'],
    'Sulawesi Tengah': ['Nggembe', '#c99a2e', '#1f6f50', '#1f1d1a', 'ikat'],
    'Sulawesi Barat': ['Pattuqduq Towaine', '#a8322a', '#d9a520', '#5a1010', 'sanggul'],
    'Sulawesi Selatan': ['Baju Bodo', '#b83a66', '#d9a520', '#6a1b4d', 'sanggul'],
    'Sulawesi Tenggara': ['Babu Nggawi', '#6c3483', '#d9a520', '#3d1f4b', 'ikat'],
    'Maluku': ['Cele', '#a32525', '#f4f1e8', '#5a1010', 'destar'],
    'Maluku Utara': ['Manteren Lamo', '#1f3a5f', '#d9a520', '#10233b', 'destar'],
    'Papua': ['Busana Papua dengan noken', '#6b3e1f', '#d9a520', '#3b240f', 'cenderawasih', false, true],
    'Papua Barat': ['Ewer', '#7a4a21', '#b5702c', '#3b240f', 'cenderawasih', false, true],
    'Papua Selatan': ['Busana Asmat dengan noken', '#8a5a2b', '#a8322a', '#4a2f14', 'bulu', false, true],
    'Papua Tengah': ['Busana Mee dengan noken', '#5e3a1c', '#3e7d4a', '#33200f', 'bulu', false, true],
    'Papua Pegunungan': ['Busana Lani dengan noken', '#4e342e', '#d9a520', '#2b1d19', 'cenderawasih', false, true],
    'Papua Barat Daya': ['Boe Moi', '#6d4c41', '#3f6f8f', '#3e2723', 'cenderawasih', false, true],
};

const RAMBUT = '#2a1d14';
const KULIT = '#d9a06b';
const kepala = {
    meukeutop: () => ['#a8322a', '#d9a520', '#3e7d4a', '#1f1d1a'].map((c, i) => `<rect x="23" y="${11 - i * 4}" width="14" height="4.4" rx="1" fill="${c}"/>`).join(''),
    peci: () => '<rect x="21" y="11" width="18" height="8" rx="2.5" fill="#1f1d1a"/>',
    iket: (a) => `<path d="M19.5 21q10.5-15 21 0l0-5q-10.5-14-21 0z" fill="${a}"/><path d="M39 16l8-5-3.5 9z" fill="${a}"/>`,
    blangkon: (a) => `<path d="M19.5 21q10.5-16 21 0l0-6q-10.5-13-21 0z" fill="${a}"/><circle cx="41" cy="19.5" r="3.2" fill="${a}"/>`,
    udeng: (a) => `<path d="M19.5 20q10.5-15 21 0l0-6q-10.5-12-21 0z" fill="${a}"/><path d="M28 11l2-8 5 8z" fill="${a}"/>`,
    'udeng-putih': () => '<path d="M19.5 20q10.5-15 21 0l0-6q-10.5-12-21 0z" fill="#fbfaf4" stroke="#c9a227" stroke-width=".8"/><path d="M28 11l2-8 4 8z" fill="#fbfaf4" stroke="#c9a227" stroke-width=".8"/>',
    tanjak: (a) => `<path d="M19.5 19L24 6l7 8 8-6 1.5 11q-10.5-7-21 0z" fill="${a}"/>`,
    ikat: (a) => `<rect x="19.5" y="14.5" width="21" height="5.5" rx="2.5" fill="${a}"/><path d="M39 16l7 2-6 4z" fill="${a}"/>`,
    sapuk: (a) => `<path d="M19.5 20q10.5-12 21 0l-1-7-9.5-4-9.5 4z" fill="${a}"/>`,
    destar: (a) => `<path d="M20.5 19h19l-4-9.5h-11z" fill="${a}"/>`,
    tanduk: (a) => `<path d="M8 6q22 18 44 0-9 18-22 12Q17 24 8 6z" fill="${a}"/>`,
    mahkota: (a) => `<path d="M19 19V7l5 6 6-11 6 11 5-6v12z" fill="${a}"/>`,
    siger: (a) => `<path d="M12 18L14 4l5 9 4-11 4 10 3-12 3 12 4-10 4 11 5-9 2 14q-18-8-36 0z" fill="${a}"/>`,
    sanggul: (a) => `<circle cx="40.5" cy="16.5" r="7" fill="${RAMBUT}"/><circle cx="40.5" cy="13.5" r="2.6" fill="${a}"/>`,
    tilangga: () => '<path d="M14.5 19q15.5-15 31 0z" fill="#d1ad6e"/><path d="M30 10V0" stroke="#d1ad6e" stroke-width="3" stroke-linecap="round"/>',
    bulu: (a) => [-2, -1, 0, 1, 2].map((i) => `<ellipse cx="${30 + i * 7}" cy="9" rx="2.6" ry="9" fill="${i % 2 ? '#d9a520' : a}" transform="rotate(${i * 17} ${30 + i * 7} 17)"/>`).join('') + `<rect x="19.5" y="16" width="21" height="4.5" rx="1.5" fill="${a}"/>`,
    cenderawasih: (a) => `<path d="M30 15Q12 14 8 2q14 2 22 10Q38 4 52 2 48 14 30 15z" fill="${a}"/><path d="M30 14q-5-9 0-14 5 5 0 14z" fill="#b5702c"/><rect x="19.5" y="16" width="21" height="4.5" rx="1.5" fill="#7a1620"/>`,
};

// SVG satu tokoh (60x100). Badan dibungkus filter "stiker": tepi putih tebal agar terbaca di atas peta berwarna.
export function svgTokoh(provinsi) {
    const [, baju, aksen, bawah, tutup, garis, noken] = BAJU[provinsi] || ['', '#325c1c', '#d9a520', '#263b20', 'peci'];
    const motif = garis ? [0, 1, 2, 3].map((i) => `<rect x="24" y="${38 + i * 7}" width="12" height="3.5" rx="1" fill="#a8322a"/>`).join('') : '';
    const tas = noken ? '<path d="M21 36L44 57" stroke="#cfa96a" stroke-width="2" stroke-linecap="round"/><path d="M40 53h13l-2 13h-9z" fill="#cfa96a"/><path d="M42 57h9M41.5 61h9" stroke="#9c7642" stroke-width=".9"/>' : '';
    return `<svg xmlns="http://www.w3.org/2000/svg" width="240" height="400" viewBox="-4 -4 68 108">
<defs><filter id="s" x="-20%" y="-20%" width="140%" height="140%"><feMorphology in="SourceAlpha" operator="dilate" radius="2.2" result="t"/><feFlood flood-color="#ffffff"/><feComposite in2="t" operator="in" result="p"/><feMerge><feMergeNode in="p"/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>
<ellipse cx="30" cy="97.5" rx="16" ry="3.2" fill="#1d2b12" opacity=".22"/>
<g filter="url(#s)">
<rect x="22" y="62" width="7.4" height="31" rx="3" fill="${bawah}"/><rect x="30.6" y="62" width="7.4" height="31" rx="3" fill="${bawah}"/>
<rect x="19.5" y="91" width="10.5" height="5" rx="2.5" fill="#2b1a0e"/><rect x="30" y="91" width="10.5" height="5" rx="2.5" fill="#2b1a0e"/>
<path d="M20.5 35Q14 45 11 57.5l5.6 2.6 7.6-16.5zM39.5 35Q46 45 49 57.5l-5.6 2.6-7.6-16.5z" fill="${baju}"/>
<circle cx="13.6" cy="60.2" r="3.5" fill="${KULIT}"/><circle cx="46.4" cy="60.2" r="3.5" fill="${KULIT}"/>
<path d="M19 35q11-7 22 0l3.4 31.5q-14.4 4-28.8 0z" fill="${baju}"/>${motif}
<path d="M19.6 34.6q10.4-6.4 20.8 0" fill="none" stroke="#000" stroke-opacity=".18" stroke-width="1.2"/>
<rect x="17.6" y="56" width="24.8" height="5" rx="1.5" fill="${aksen}"/><path d="M24 33.5l6 12 6-12" fill="none" stroke="${aksen}" stroke-width="2.4" stroke-linejoin="round"/>${tas}
<rect x="27" y="29" width="6" height="5" fill="${KULIT}"/>
<path d="M19.6 22a10.4 10.4 0 0 1 20.8 0v2h-20.8z" fill="${RAMBUT}"/>
<circle cx="30" cy="23.5" r="10" fill="${KULIT}"/>
<path d="M20.4 20.5q9.6-9.5 19.2 0q-4-7.5-9.6-7.5t-9.6 7.5z" fill="${RAMBUT}"/>
<ellipse cx="26.3" cy="24" rx="1.25" ry="1.55" fill="#2b1a0e"/><ellipse cx="33.7" cy="24" rx="1.25" ry="1.55" fill="#2b1a0e"/>
<circle cx="24" cy="27.4" r="1.7" fill="#c9785a" opacity=".35"/><circle cx="36" cy="27.4" r="1.7" fill="#c9785a" opacity=".35"/>
<path d="M27.2 28.3q2.8 2.3 5.6 0" stroke="#7a3b1d" stroke-width="1.2" fill="none" stroke-linecap="round"/>
${(kepala[tutup] || kepala.peci)(aksen)}
</g>
</svg>`;
}
