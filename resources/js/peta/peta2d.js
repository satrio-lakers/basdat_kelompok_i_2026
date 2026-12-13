// Cadangan peta 2D (SVG) bila browser tidak punya WebGL. Keadaan tiap wilayah datang dari main.js.
import { aman } from './data.js';

export function buatPeta2D(panggung, { geoProvinsi, geoKab, modeProvinsi, modeKab, keadaan, tip, klik }) {
    const geo = modeProvinsi ? geoKab : geoProvinsi;
    // Di halaman kab/kota peta diperbesar ke wilayah itu; tetangganya tetap terlihat di tepi.
    const fokus = (modeKab && geo.filter((g) => g.nama === modeKab)) || [];
    const titik = (fokus.length ? fokus : geo).flatMap((g) => g.poligon.flat());
    const xs = titik.map((t) => t[0]);
    const ys = titik.map((t) => -t[1]);
    const [x0, y0] = [Math.min(...xs), Math.min(...ys)];
    const [l, t] = [Math.max(...xs) - x0, Math.max(...ys) - y0];
    const tepi = fokus.length ? Math.max(l, t) * 0.9 : Math.max(l, t) * 0.01;
    const jalur = (poligon) => poligon.map((c) => `M${c.map(([a, b]) => `${a.toFixed(3)},${(-b).toFixed(3)}`).join('L')}Z`).join('');
    panggung.innerHTML = `<svg${modeProvinsi ? ' class="mode-provinsi"' : ''} viewBox="${x0 - tepi} ${y0 - tepi} ${l + tepi * 2} ${t + tepi * 2}" preserveAspectRatio="xMidYMid meet">${geo
        .map((g) => `<g data-nama="${aman(g.nama)}"><path d="${jalur(g.poligon)}"/></g>`)
        .join('')}</svg>`;

    const kelompok = [...panggung.querySelectorAll('g[data-nama]')];
    kelompok.forEach((g) => {
        const nama = g.dataset.nama;
        g.addEventListener('mouseenter', () => {
            g.parentNode.appendChild(g); // batas yang disorot tidak tertutup tetangga
            g.classList.add('sorot');
        });
        g.addEventListener('mousemove', (e) => tip(e, nama));
        g.addEventListener('mouseleave', () => {
            g.classList.remove('sorot');
            tip(null, null);
        });
        g.addEventListener('click', () => klik(nama));
    });

    function warnai() {
        kelompok.forEach((g) => {
            const k = keadaan(g.dataset.nama);
            g.querySelector('path').setAttribute('fill', k.warna);
            g.classList.toggle('bisa', k.bisa);
            g.classList.toggle('redup', k.redup);
        });
    }
    function sorot(nama) {
        kelompok.forEach((g) => g.classList.toggle('sorot', g.dataset.nama === nama));
    }
    warnai();
    return { warnai, sorot };
}
