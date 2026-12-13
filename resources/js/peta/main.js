// Peta sebaran zakat untuk dashboard analitik: diorama 3D (Three.js) dengan cadangan SVG 2D bila WebGL tidak ada.
// Tiga mode: Indonesia per provinsi (tab Pemerataan), kab/kota satu provinsi, dan satu kab/kota yang disorot.
// Berkas ini mengurus data, warna, tooltip, panel, legenda, dan klik; gambarnya di peta3d.js / peta2d.js.
import { KOSONG, MENERIMA, SKALA_NASIONAL, aman, angka, berat, persen, rupiah, warnaNasional } from './data.js';
import { BAJU } from './tokoh.js';

const akar = document.getElementById('peta-zakat');
const $ = (id) => document.getElementById(id);
const panggung = $('panggung');
const tip = $('tip');
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const ambil = async (url) => {
    const r = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error(`gagal memuat data (${r.status})`);
    return r.json();
};

const modeProvinsi = akar.dataset.provinsi || null; // halaman provinsi / kab-kota
const modeKab = akar.dataset.kab || null; // halaman kab/kota: hanya wilayah ini yang disorot
const statusKab = JSON.parse(akar.dataset.status || '{}');
const menerima = (nama) => statusKab[nama] === 'menerima';
const REDUP = '#f0eee6'; // provinsi lain di halaman provinsi / kab-kota

let data = { provinsi: {}, kabkota: {} };
let peta = null; // tampilan 3D atau 2D

const dasar = () => $('f-warna')?.value || 'uang'; // 'uang' | 'beras'
const format = () => (dasar() === 'uang' ? rupiah : berat);
const nilaiProvinsi = (nama) => data.provinsi[nama]?.[dasar()] || 0;
const terbesar = () => Math.max(0, ...Object.keys(data.provinsi).map(nilaiProvinsi));
const kab = (nama) => data.kabkota[modeProvinsi]?.[nama] || { panti: 0, mustahik: 0, uang: 0, uang_tersalur: 0, beras: 0, beras_tersalur: 0 };

/* ---------- Keadaan tiap wilayah (dipakai tampilan 3D dan 2D) ---------- */
// Wilayah utama: provinsi (mode Indonesia) atau kab/kota (mode provinsi).
function keadaan(nama) {
    if (!modeProvinsi) return { warna: warnaNasional(nilaiProvinsi(nama), terbesar()), bisa: true, redup: false };
    if (modeKab) {
        const fokus = nama === modeKab;
        return { warna: fokus ? (menerima(nama) ? MENERIMA : '#a3a08f') : KOSONG, bisa: false, redup: !fokus, fokus };
    }
    return { warna: menerima(nama) ? MENERIMA : KOSONG, bisa: menerima(nama), redup: false };
}
// Provinsi sebagai latar di halaman provinsi / kab-kota (diredupkan, tidak bisa diklik).
const keadaanLatar = () => ({ warna: REDUP, bisa: false, redup: true });

/* ---------- Tooltip, panel, legenda ---------- */
function isiTip(nama) {
    if (!modeProvinsi) {
        const d = data.provinsi[nama];
        const baju = BAJU[nama] ? `<small class="baju">${aman(BAJU[nama][0])}</small>` : '';
        if (!d) return `<b>${aman(nama)}</b>${baju}`;
        const [nilai, tersalur] = [d[dasar()], d[`${dasar()}_tersalur`]];
        return `<b>${aman(nama)}</b>${baju}`
            + (nilai > 0
                ? `<span class="nilai">${format()(nilai)}</span><small>${persen(tersalur, nilai)}% sudah sampai di panti</small>`
                : `<small>Belum menerima ${dasar() === 'uang' ? 'uang' : 'beras'} zakat</small>`)
            + `<small>${angka(d.panti)} panti mitra · klik untuk rincian</small>`;
    }
    const w = kab(nama);
    if (modeKab && nama !== modeKab) return `<b>${aman(nama)}</b>`;
    const ket = menerima(nama) ? `${rupiah(w.uang)} · ${berat(w.beras)}` : 'Belum menerima zakat';
    const klikTeks = !modeKab && menerima(nama) ? ' · klik untuk lihat panti' : '';
    return `<b>${aman(nama)}</b><small>${ket}</small><small>${angka(w.panti)} panti mitra${klikTeks}</small>`;
}

function tampilTip(e, html) {
    tip.hidden = !html;
    if (!html) return;
    tip.innerHTML = html;
    const kiri = e.clientX + 16 + tip.offsetWidth > innerWidth ? e.clientX - tip.offsetWidth - 16 : e.clientX + 16;
    tip.style.left = `${kiri}px`;
    tip.style.top = `${Math.min(e.clientY + 16, innerHeight - tip.offsetHeight - 8)}px`;
}

function tulisPanel() {
    const panel = $('panel');
    if (!panel) return;
    const semua = Object.entries(data.provinsi);
    const k = dasar();
    const urut = semua.filter(([, v]) => v[k] > 0).sort((a, b) => b[1][k] - a[1][k]);
    const kosong = semua.filter(([, v]) => !(v[k] > 0)).map(([n]) => n);
    const total = semua.reduce((s, [, v]) => s + v[k], 0);
    const puncak = urut[0]?.[1][k] || 1;
    const jenis = k === 'uang' ? 'uang zakat' : 'beras zakat';

    panel.innerHTML = urut.length
        ? `<p class="angka-panel">${format()(total)}</p><p class="redup">${jenis} diterima ${urut.length} provinsi</p>`
            + `<h3>Paling banyak menerima</h3><ol>${urut.slice(0, 6).map(([n, v]) => `<li data-nama="${aman(n)}"><span>${aman(n)}</span><b>${format()(v[k])}</b><i style="--w:${((v[k] / puncak) * 100).toFixed(1)}%"></i></li>`).join('')}</ol>`
            + `<h3>Belum menerima</h3><p class="kecil-daftar">${kosong.length ? `${kosong.length} provinsi: ${kosong.slice(0, 6).map(aman).join(', ')}${kosong.length > 6 ? ', dan lainnya' : ''}` : 'Semua provinsi sudah menerima.'}</p>`
        : `<p class="redup">Belum ada ${jenis} untuk filter ini.</p>`;
    // Arahkan kursor ke baris peringkat: provinsinya ikut terangkat di peta.
    panel.querySelectorAll('li[data-nama]').forEach((li) => {
        li.addEventListener('mouseenter', () => peta?.sorot?.(li.dataset.nama));
        li.addEventListener('mouseleave', () => peta?.sorot?.(null));
        li.addEventListener('click', () => klik(li.dataset.nama));
    });
}

function tulisLegenda() {
    const kotak = (warna, teks) => `<span class="kotak"><i style="background:${warna}"></i>${teks}</span>`;
    let html;
    if (modeKab) html = kotak(menerima(modeKab) ? MENERIMA : '#a3a08f', aman(modeKab)) + kotak(KOSONG, 'Kab/kota lain');
    else if (modeProvinsi) html = kotak(MENERIMA, 'Sudah menerima') + kotak(KOSONG, 'Belum menerima');
    else {
        const naik = [...SKALA_NASIONAL].reverse();
        html = `<div class="tangga"><div>${naik.map(([, w]) => `<i style="background:${w}"></i>`).join('')}</div><p><span>Sedikit</span><span>Terbanyak</span></p></div>${kotak(KOSONG, 'Belum menerima')}`;
    }
    $('legenda').innerHTML = html;
}

/* ---------- Klik: makin spesifik (Indonesia → provinsi → kab/kota) ---------- */
async function pergiKe(alamat, nama) {
    tip.hidden = true;
    await peta?.pergi?.(nama); // kamera terbang ke wilayah yang diklik
    panggung.classList.add('pergi');
    setTimeout(() => { location.href = alamat; }, 160);
}
function klik(nama) {
    if (!modeProvinsi && akar.dataset.halaman) pergiKe(`${akar.dataset.halaman}/${slug(nama)}`, nama);
    else if (modeProvinsi && !modeKab && menerima(nama)) pergiKe(`${location.pathname.replace(/\/$/, '')}/${slug(nama)}`, nama);
}

/* ---------- Muat ---------- */
function adaWebGL() {
    try {
        const c = document.createElement('canvas');
        return Boolean(window.WebGLRenderingContext && (c.getContext('webgl2') || c.getContext('webgl')));
    } catch {
        return false;
    }
}

(async () => {
    try {
        const tetap = JSON.parse(akar.dataset.filter || '{}');
        const q = new URLSearchParams();
        for (const nama of ['jenis', 'dari', 'sampai', 'ramadan']) if (tetap[nama]) q.set(nama, tetap[nama]);
        const [geoProvinsi, geoKab, isi] = await Promise.all([
            ambil(`${akar.dataset.geo}/provinsi.json`),
            modeProvinsi ? ambil(`${akar.dataset.geo}/kabkota/${slug(modeProvinsi)}.json`) : [],
            ambil(`${akar.dataset.url}?${q}`),
        ]);
        data = isi;
        const opsi = {
            geoProvinsi, geoKab, modeProvinsi, modeKab,
            ibuKota: modeProvinsi ? data.provinsi[modeProvinsi]?.ibu_kota : null,
            keadaan, keadaanLatar,
            tip: (e, nama) => tampilTip(e, nama ? isiTip(nama) : ''),
            klik,
        };
        if (adaWebGL()) {
            const { buatPeta3D } = await import('./peta3d.js');
            peta = buatPeta3D(panggung, opsi);
        } else {
            const { buatPeta2D } = await import('./peta2d.js');
            peta = buatPeta2D(panggung, opsi);
        }
        tulisPanel();
        tulisLegenda();
        $('f-warna')?.addEventListener('change', () => { peta.warnai(); tulisPanel(); });
    } catch (e) {
        panggung.innerHTML = `<p class="kosong">Peta tidak bisa dimuat (${aman(e.message)}). Coba muat ulang halaman.</p>`;
    }
})();
