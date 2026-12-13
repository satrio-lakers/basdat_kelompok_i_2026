// Diorama 3D peta zakat (Three.js): keping provinsi/kab-kota di atas "laut" bertitik ala atlas, tokoh berbaju adat,
// bayangan lembut, dan kamera yang terbang makin dekat saat pengguna turun dari Indonesia ke provinsi lalu ke kab/kota.
// Gambar hanya diperbarui saat ada perubahan (hemat untuk laptop), pixel ratio maksimal 1,5.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { svgTokoh } from './tokoh.js';

// Proyeksi sederhana: bujur/lintang menjadi sumbu x/z (Indonesia dekat khatulistiwa, jadi cukup datar).
const px = (lon) => lon - 118;
const pz = (lat) => -(lat + 2);
// Geser tokoh di wilayah yang berdempetan (dalam derajat bujur/lintang).
const GESER = {
    'DKI Jakarta': [-0.3, 2.3], 'Banten': [-1.5, 0.3], 'Jawa Barat': [0, -1.5], 'DI Yogyakarta': [0.1, -1.7],
    'Jawa Tengah': [0, 0.7], 'Jawa Timur': [0.5, 0.2], 'Kepulauan Riau': [0.6, 0.4], 'Gorontalo': [0, 0.8], 'Sulawesi Barat': [-0.8, 0],
};
const EMAS = '#d9a520';
const HIJAU_TUA = '#325c1c';
const TEBAL_NASIONAL = 0.46;
const TINGGI_TOKOH = 2.05; // tinggi tokoh di peta Indonesia (satuan peta)
const RASIO_TOKOH = 68 / 108; // lebar/tinggi gambar tokoh
const pelan = matchMedia('(prefers-reduced-motion: reduce)').matches;
const mulus = (p) => 1 - (1 - p) ** 3;

// Gugus utama provinsi: kab/kota yang tidak terpencil. Pulau yang jauh (Natuna, Sula-Taliabu, Talaud) tetap
// digambar, tetapi kamera, tebal keping, dan besar tokoh mengikuti gugus utama agar provinsi tidak tampil kecil.
const tengah = (a) => [...a].sort((x, y) => x - y)[Math.floor(a.length / 2)];
function gugusUtama(geoKab) {
    if (geoKab.length < 3) return geoKab;
    const cx = tengah(geoKab.map((k) => k.pusat[0]));
    const cy = tengah(geoKab.map((k) => k.pusat[1]));
    const jarak = geoKab.map((k) => Math.hypot(k.pusat[0] - cx, k.pusat[1] - cy));
    const batasJauh = Math.max(tengah(jarak) * 4, 1.5); // derajat
    return geoKab.filter((_, i) => jarak[i] <= batasJauh);
}

/* ---------- Bahan ---------- */
function teksturLaut() {
    // Titik-titik hijau samar yang memudar ke tepi, seperti laut di atlas cetak.
    const c = document.createElement('canvas');
    c.width = 2048;
    c.height = 1024;
    const g = c.getContext('2d');
    const jarak = 22;
    for (let y = jarak / 2; y < c.height; y += jarak) {
        for (let x = jarak / 2; x < c.width; x += jarak) {
            const r = Math.hypot((x - c.width / 2) / (c.width / 2), (y - c.height / 2) / (c.height / 2));
            const a = Math.max(0, 1 - r) ** 1.6 * 0.5;
            if (a < 0.012) continue;
            g.fillStyle = `rgba(50,92,28,${a.toFixed(3)})`;
            g.beginPath();
            g.arc(x, y, 2.6, 0, Math.PI * 2);
            g.fill();
        }
    }
    const t = new THREE.CanvasTexture(c);
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = 4;
    return t;
}

const teksturTokoh = {};
function ambilTeksturTokoh(nama, segarkan) {
    if (teksturTokoh[nama]) return teksturTokoh[nama];
    const t = new THREE.Texture();
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = 4;
    const img = new Image();
    img.onload = () => { t.image = img; t.needsUpdate = true; segarkan(); };
    img.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svgTokoh(nama))}`;
    teksturTokoh[nama] = t;
    return t;
}

/* ---------- Keping wilayah ---------- */
function batas(poligon) {
    const titik = poligon.flat();
    const xs = titik.map((t) => t[0]);
    const ys = titik.map((t) => t[1]);
    return { lebar: Math.max(...xs) - Math.min(...xs), tinggi: Math.max(...ys) - Math.min(...ys) };
}

function buatKeping(poligon, tebal, nama, jenis) {
    const grup = new THREE.Group();
    const atas = new THREE.MeshLambertMaterial();
    const sisi = new THREE.MeshLambertMaterial();
    const tepi = new THREE.LineBasicMaterial({ color: '#ffffff', transparent: true, opacity: 0.85 });
    for (const cincin of poligon) {
        const { lebar, tinggi } = batas([cincin]);
        // Pulau sangat kecil tanpa tepi membulat (bevel pada bentuk sekecil itu malah merusak geometri).
        const bevel = Math.min(lebar, tinggi) < 0.3 ? 0 : Math.min(0.035, tebal * 0.14);
        const bentuk = new THREE.Shape(cincin.map(([lon, lat]) => new THREE.Vector2(px(lon), lat + 2)));
        const geo = new THREE.ExtrudeGeometry(bentuk, {
            depth: tebal - bevel * 2, bevelEnabled: bevel > 0, bevelThickness: bevel, bevelSize: bevel, bevelOffset: -bevel, bevelSegments: 2, curveSegments: 1,
        });
        geo.rotateX(-Math.PI / 2); // tebal menjadi sumbu y (ke atas)
        geo.translate(0, bevel, 0);
        const mesh = new THREE.Mesh(geo, [atas, sisi]);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        mesh.userData = { nama, jenis };
        const garis = new THREE.LineLoop(new THREE.BufferGeometry().setFromPoints(cincin.map(([lon, lat]) => new THREE.Vector3(px(lon), tebal + 0.003, pz(lat)))), tepi);
        grup.add(mesh, garis);
    }
    grup.userData = { nama, jenis, atas, sisi, tepi, tebal };
    return grup;
}

function buatTokoh(nama, [lon, lat], y, tinggi, segarkan) {
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: ambilTeksturTokoh(nama, segarkan), transparent: true, depthWrite: false }));
    sprite.center.set(0.5, 0.06);
    sprite.scale.set(tinggi * RASIO_TOKOH, tinggi, 1);
    sprite.position.set(px(lon), y, pz(lat));
    return sprite;
}

/* ---------- Peta ---------- */
export function buatPeta3D(panggung, { geoProvinsi, geoKab, modeProvinsi, modeKab, ibuKota, keadaan, keadaanLatar, tip, klik }) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.5));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    panggung.replaceChildren(renderer.domElement);

    const scene = new THREE.Scene();
    const kamera = new THREE.PerspectiveCamera(32, 2, 0.05, 600);
    const kontrol = new OrbitControls(kamera, renderer.domElement);
    Object.assign(kontrol, {
        enableDamping: false, screenSpacePanning: false, minPolarAngle: 0.12, maxPolarAngle: 1.1,
        minAzimuthAngle: -0.5, maxAzimuthAngle: 0.5,
    });

    // Cahaya: langit putih, pantulan tanah hijau-krem, matahari hangat dari kiri atas.
    scene.add(new THREE.HemisphereLight('#ffffff', '#cfd2be', 1.9));
    const matahari = new THREE.DirectionalLight('#fff4e0', 1.5);
    matahari.castShadow = true;
    matahari.shadow.mapSize.set(2048, 2048);
    matahari.shadow.bias = -0.0004;
    matahari.shadow.normalBias = 0.02;
    scene.add(matahari, matahari.target);

    // Laut bertitik, garis khatulistiwa putus-putus, dan bidang penerima bayangan.
    const laut = new THREE.Mesh(new THREE.PlaneGeometry(96, 50), new THREE.MeshBasicMaterial({ map: teksturLaut(), transparent: true, depthWrite: false }));
    laut.rotation.x = -Math.PI / 2;
    laut.position.set(0, -0.002, 0.5);
    const khatulistiwa = new THREE.Line(
        new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(-34, 0, pz(0)), new THREE.Vector3(34, 0, pz(0))]),
        new THREE.LineDashedMaterial({ color: HIJAU_TUA, dashSize: 0.55, gapSize: 0.45, transparent: true, opacity: 0.28 }),
    );
    khatulistiwa.computeLineDistances();
    const lantai = new THREE.Mesh(new THREE.PlaneGeometry(220, 220), new THREE.ShadowMaterial({ color: '#1d2b12', opacity: 0.22 }));
    lantai.rotation.x = -Math.PI / 2;
    lantai.receiveShadow = true;
    scene.add(laut, khatulistiwa, lantai);

    /* ----- Animasi: hanya menggambar saat ada yang berubah ----- */
    let diminta = false;
    let animasi = [];
    const semuaWadah = []; // wadah yang bisa terangkat saat disorot
    function gambar() {
        if (diminta) return;
        diminta = true;
        requestAnimationFrame((t) => {
            diminta = false;
            animasi = animasi.filter((a) => {
                a.awal ??= t;
                const p = Math.min(1, (t - a.awal) / a.lama);
                a.langkah(mulus(p));
                if (p >= 1) a.selesai?.();
                return p < 1;
            });
            let bergerak = false;
            for (const w of semuaWadah) {
                const beda = w.userData.sasaran - w.position.y;
                if (Math.abs(beda) > 1e-4) {
                    w.position.y += beda * 0.24;
                    bergerak = true;
                } else w.position.y = w.userData.sasaran;
            }
            kontrol.update();
            renderer.render(scene, kamera);
            if (animasi.length || bergerak) gambar();
        });
    }
    const gerak = (lama, langkah) => new Promise((selesai) => {
        animasi.push({ lama: pelan ? 1 : lama, langkah, selesai });
        gambar();
    });
    kontrol.addEventListener('change', gambar);

    /* ----- Bangun isi peta ----- */
    const wilayah = {}; // nama -> { wadah, keping, dasar }
    let sasaranKlik = [];
    let ukuranTokoh = TINGGI_TOKOH;
    const grupKab = new THREE.Group();
    const grupNasional = new THREE.Group();
    scene.add(grupNasional, grupKab);

    function daftarkan(nama, wadah, keping, dasar = 0) {
        wadah.position.y = dasar;
        wadah.userData.sasaran = dasar;
        wilayah[nama] = { wadah, keping, dasar };
        semuaWadah.push(wadah);
    }

    // Ukuran provinsi yang dibuka menentukan tebal keping dan besar tokoh di halaman provinsi / kab-kota.
    let ukuranProvinsi = 0;
    let tebalKab = 0;
    const utama = new Set(modeProvinsi ? gugusUtama(geoKab).map((k) => k.nama) : []);
    if (modeProvinsi) {
        const b = batas(geoKab.filter((k) => utama.has(k.nama)).flatMap((k) => k.poligon));
        ukuranProvinsi = Math.max(b.lebar, b.tinggi);
        tebalKab = THREE.MathUtils.clamp(ukuranProvinsi / 16, 0.05, 0.42);
        ukuranTokoh = THREE.MathUtils.clamp(ukuranProvinsi / 5, 0.25, 1.9);
        const fokus = modeKab && geoKab.find((k) => k.nama === modeKab);
        if (fokus) {
            // Di halaman kab/kota tokoh mengikuti luas wilayah itu, bukan luas provinsinya.
            const bk = batas(fokus.poligon);
            ukuranTokoh = THREE.MathUtils.clamp(Math.max(bk.lebar, bk.tinggi) * 0.5, 0.12, 1.2);
        }
    }

    for (const p of geoProvinsi) {
        if (modeProvinsi && p.nama === modeProvinsi) continue; // diganti keping kab/kota
        const wadah = new THREE.Group();
        // Di halaman provinsi, provinsi lain jadi latar tipis agar kab/kota yang terangkat tetap menonjol.
        const keping = buatKeping(p.poligon, modeProvinsi ? tebalKab * 0.35 : TEBAL_NASIONAL, p.nama, 'provinsi');
        wadah.add(keping);
        if (!modeProvinsi) {
            // Tokoh berdiri di pusat provinsi; bila digeser, tali tipis dan titik emas menunjuk asalnya.
            const [dx, dy] = GESER[p.nama] || [0, 0];
            const tokoh = buatTokoh(p.nama, [p.pusat[0] + dx, p.pusat[1] + dy], TEBAL_NASIONAL, TINGGI_TOKOH, gambar);
            tokoh.userData = { nama: p.nama, jenis: 'provinsi' };
            wadah.add(tokoh);
            if (dx || dy) {
                const kaki = new THREE.Vector3(px(p.pusat[0]), TEBAL_NASIONAL + 0.01, pz(p.pusat[1]));
                wadah.add(new THREE.Line(new THREE.BufferGeometry().setFromPoints([kaki, tokoh.position.clone()]), new THREE.LineBasicMaterial({ color: HIJAU_TUA, transparent: true, opacity: 0.55 })));
                const titik = new THREE.Mesh(new THREE.CircleGeometry(0.11, 20), new THREE.MeshBasicMaterial({ color: EMAS }));
                titik.rotation.x = -Math.PI / 2;
                titik.position.copy(kaki);
                wadah.add(titik);
            }
        }
        grupNasional.add(wadah);
        if (modeProvinsi) {
            keping.userData.latar = true;
            keping.children.forEach((m) => { m.castShadow = false; });
        } else daftarkan(p.nama, wadah, keping);
    }

    // Halaman provinsi / kab-kota: kab/kota provinsi itu terangkat dari peta Indonesia yang diredupkan.
    if (modeProvinsi) {
        for (const k of geoKab) {
            const wadah = new THREE.Group();
            const keping = buatKeping(k.poligon, tebalKab, k.nama, 'kab');
            wadah.add(keping);
            grupKab.add(wadah);
            daftarkan(k.nama, wadah, keping, k.nama === modeKab ? tebalKab * 1.6 : 0);
        }
        // Tokoh daerah: di ibu kota provinsi (ada gudang beras), atau di kab/kota yang sedang dibuka.
        const tempat = geoKab.find((k) => k.nama === (modeKab || ibuKota));
        if (tempat) {
            const w = wilayah[tempat.nama].wadah;
            const tokoh = buatTokoh(modeProvinsi, tempat.pusat, tebalKab, ukuranTokoh, gambar);
            tokoh.position.x += ukuranTokoh * 0.22;
            tokoh.userData = { nama: tempat.nama, jenis: 'kab' };
            w.add(tokoh);
            if (tempat.nama === ibuKota) w.add(buatGudang(tempat.pusat, tebalKab, ukuranTokoh));
        }
    }
    sasaranKlik = modeProvinsi ? [grupKab] : [grupNasional];

    function buatGudang([lon, lat], y, skala) {
        // Penanda gudang beras: tiang tipis dengan kepala emas.
        const g = new THREE.Group();
        const tinggi = skala * 0.62;
        const tiang = new THREE.Mesh(new THREE.CylinderGeometry(skala * 0.018, skala * 0.018, tinggi, 8), new THREE.MeshLambertMaterial({ color: '#5b4a2a' }));
        tiang.position.y = tinggi / 2;
        const kepala = new THREE.Mesh(new THREE.SphereGeometry(skala * 0.075, 20, 14), new THREE.MeshLambertMaterial({ color: EMAS, emissive: '#5a4208' }));
        kepala.position.y = tinggi;
        kepala.castShadow = tiang.castShadow = true;
        g.add(tiang, kepala);
        g.position.set(px(lon) - skala * 0.2, y, pz(lat));
        return g;
    }

    /* ----- Warna ----- */
    const latar = new THREE.Color();
    function warnai() {
        for (const p of grupNasional.children) {
            const keping = p.children[0];
            const nama = keping.userData.nama;
            const k = keping.userData.latar ? keadaanLatar(nama) : keadaan(nama);
            warnaiKeping(keping, k);
        }
        for (const w of grupKab.children) warnaiKeping(w.children[0], keadaan(w.children[0].userData.nama));
        gambar();
    }
    function warnaiKeping(keping, k) {
        const { atas, sisi, tepi } = keping.userData;
        atas.color.set(k.warna);
        if (k.fokus) {
            sisi.color.set(EMAS).multiplyScalar(0.86); // dinding emas: wilayah yang sedang dibuka
            tepi.color.set('#fff8e1');
        } else {
            sisi.color.copy(atas.color).lerp(latar.set(HIJAU_TUA), 0.18).multiplyScalar(0.8);
            tepi.color.set('#ffffff');
        }
        tepi.opacity = k.redup ? 0.55 : 0.85;
        keping.userData.bisa = k.bisa;
    }

    /* ----- Kamera ----- */
    const ARAH = new THREE.Vector3(0, 0.66, 0.75).normalize();
    const ARAH_TEGAK = new THREE.Vector3(0, 0.95, 0.31).normalize();
    function bingkai(kotak, tegak = false) {
        const pusat = kotak.getCenter(new THREE.Vector3());
        const ukuran = kotak.getSize(new THREE.Vector3());
        const s = Math.tan((kamera.fov * Math.PI) / 360);
        const arah = tegak ? ARAH_TEGAK : ARAH;
        // Tebakan awal, lalu disempurnakan: sudut kotak diproyeksikan ke layar, kamera digeser ke tengahnya
        // dan jaraknya disesuaikan. Perlu karena perspektif membuat bagian dekat (selatan) tampak lebih lebar.
        let jarak = Math.max(ukuran.x / (2 * s * kamera.aspect), (ukuran.z * arah.y + ukuran.y * arah.z) / (2 * s));
        const isi = modeProvinsi ? 0.86 : 0.94; // bagian layar yang boleh terisi
        const simpanP = kamera.position.clone();
        const simpanQ = kamera.quaternion.clone();
        const sudut = [];
        for (const x of [kotak.min.x, kotak.max.x]) for (const y of [kotak.min.y, kotak.max.y]) for (const z of [kotak.min.z, kotak.max.z]) sudut.push(new THREE.Vector3(x, y, z));
        const kanan = new THREE.Vector3();
        const titik = new THREE.Vector3();
        for (let i = 0; i < 4; i++) {
            kamera.position.copy(pusat).addScaledVector(arah, jarak);
            kamera.lookAt(pusat);
            kamera.updateMatrixWorld();
            let [x0, x1, y0, y1] = [Infinity, -Infinity, Infinity, -Infinity];
            for (const c of sudut) {
                titik.copy(c).project(kamera);
                x0 = Math.min(x0, titik.x); x1 = Math.max(x1, titik.x);
                y0 = Math.min(y0, titik.y); y1 = Math.max(y1, titik.y);
            }
            const setengahT = jarak * s;
            kanan.setFromMatrixColumn(kamera.matrixWorld, 0);
            pusat.addScaledVector(kanan, ((x0 + x1) / 2) * setengahT * kamera.aspect);
            pusat.z -= (((y0 + y1) / 2) * setengahT) / arah.y; // geser di lantai agar tengah layar pas
            jarak *= Math.max((x1 - x0) / 2, (y1 - y0) / 2) / isi;
        }
        kamera.position.copy(simpanP);
        kamera.quaternion.copy(simpanQ);
        return { target: pusat, posisi: pusat.clone().addScaledVector(arah, jarak) };
    }
    const kotakDari = (obj) => {
        scene.updateMatrixWorld();
        return new THREE.Box3().setFromObject(obj, true);
    };
    const kotakNasional = () => {
        scene.updateMatrixWorld();
        const k = new THREE.Box3();
        for (const p of grupNasional.children) k.expandByObject(p.children[0]);
        return k;
    };
    function kotakUtama() {
        if (!modeProvinsi) return kotakNasional();
        if (modeKab) {
            const k = kotakDari(wilayah[modeKab].keping);
            const s = k.getSize(new THREE.Vector3());
            return k.expandByVector(new THREE.Vector3(s.x * 0.9 + 0.15, 0, s.z * 0.9 + 0.15)); // tetangga ikut terlihat di tepi
        }
        const kotak = new THREE.Box3();
        scene.updateMatrixWorld();
        for (const nama of utama) kotak.expandByObject(wilayah[nama].wadah, true); // wadah ikut memuat tokoh dan gudang
        return kotak.expandByScalar(ukuranProvinsi * 0.06);
    }
    function terbang(ke, lama) {
        const dariT = kontrol.target.clone();
        const dariP = kamera.position.clone();
        // Batas zoom dilepas selama terbang, lalu disesuaikan dengan jarak yang baru.
        kontrol.minDistance = 0;
        kontrol.maxDistance = Infinity;
        return gerak(lama, (p) => {
            kontrol.target.lerpVectors(dariT, ke.target, p);
            kamera.position.lerpVectors(dariP, ke.posisi, p);
        }).then(aturJarakKontrol);
    }
    function lompat(ke) {
        kontrol.target.copy(ke.target);
        kamera.position.copy(ke.posisi);
    }
    function aturBayangan(kotak) {
        const pusat = kotak.getCenter(new THREE.Vector3());
        const r = Math.max(...kotak.getSize(new THREE.Vector3()).toArray()) * 0.7 + 1;
        matahari.target.position.copy(pusat);
        matahari.position.copy(pusat).add(new THREE.Vector3(-0.62, 1, 0.48).normalize().multiplyScalar(r * 3));
        Object.assign(matahari.shadow.camera, { left: -r, right: r, top: r, bottom: -r, near: 0.1, far: r * 6 });
        matahari.shadow.camera.updateProjectionMatrix();
    }
    const sudahDiatur = { awal: null, digeser: false };

    /* ----- Sorot (hover) ----- */
    let disorot = null;
    function sorot(nama) {
        if (nama === disorot) return;
        for (const n of [disorot, nama]) {
            const w = wilayah[n];
            if (!w) continue;
            const naik = n === nama && w.keping.userData.bisa ? (modeProvinsi ? tebalKab * 0.9 : 0.22) : 0;
            w.wadah.userData.sasaran = w.dasar + naik;
        }
        disorot = nama;
        gambar();
    }

    /* ----- Interaksi ----- */
    const sinar = new THREE.Raycaster();
    const kena = (e) => {
        const r = renderer.domElement.getBoundingClientRect();
        sinar.setFromCamera(new THREE.Vector2(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1), kamera);
        const h = sinar.intersectObjects(sasaranKlik, true).find((x) => x.object.userData.nama && !x.object.userData.latar);
        return h?.object.userData.nama || null;
    };
    let tekan = null;
    const kanvas = renderer.domElement;
    kanvas.addEventListener('pointerdown', (e) => { tekan = [e.clientX, e.clientY]; });
    kanvas.addEventListener('pointermove', (e) => {
        if (e.buttons) return; // sedang memutar peta
        const nama = kena(e);
        sorot(nama);
        kanvas.style.cursor = nama && wilayah[nama]?.keping.userData.bisa ? 'pointer' : 'grab';
        tip(e, nama);
    });
    kanvas.addEventListener('pointerleave', () => { sorot(null); tip(null, null); });
    kanvas.addEventListener('pointerup', (e) => {
        if (!tekan || Math.hypot(e.clientX - tekan[0], e.clientY - tekan[1]) > 5) return; // geser bukan klik
        const nama = kena(e);
        if (nama) klik(nama);
    });

    // Tombol kembali ke sudut pandang awal, muncul setelah peta diputar atau diperbesar.
    const tombol = document.createElement('button');
    tombol.type = 'button';
    tombol.className = 'peta-awal';
    tombol.textContent = 'Tampilan awal';
    tombol.hidden = true;
    panggung.append(tombol);
    // 'start' juga terpicu oleh klik biasa, jadi tombol baru muncul bila kamera benar-benar bergeser.
    let dipegang = false;
    kontrol.addEventListener('start', () => { dipegang = true; });
    kontrol.addEventListener('end', () => { dipegang = false; });
    kontrol.addEventListener('change', () => {
        if (!dipegang) return;
        sudahDiatur.digeser = true;
        tombol.hidden = false;
    });
    tombol.addEventListener('click', () => {
        tombol.hidden = true;
        sudahDiatur.digeser = false;
        terbang(sudahDiatur.awal, 700);
    });

    /* ----- Ukuran dan pembukaan ----- */
    function aturJarakKontrol() {
        const jarak = kamera.position.distanceTo(kontrol.target);
        kontrol.minDistance = jarak * 0.18;
        kontrol.maxDistance = jarak * 1.8;
    }
    let dibuka = false;
    function ukur() {
        const { clientWidth: l, clientHeight: t } = panggung;
        if (!l || !t) return;
        renderer.setSize(l, t, false);
        kamera.aspect = l / t;
        kamera.updateProjectionMatrix();
        sudahDiatur.awal = bingkai(kotakUtama(), Boolean(modeKab));
        if (!dibuka) buka();
        else if (!sudahDiatur.digeser && !animasi.length) lompat(sudahDiatur.awal);
        if (!animasi.length) aturJarakKontrol();
        gambar();
    }

    // Satu momen pembukaan: di halaman provinsi kamera turun dari Indonesia sementara kab/kota terangkat;
    // di halaman kab/kota kamera turun dari provinsinya dan wilayah itu naik paling tinggi.
    function buka() {
        dibuka = true;
        warnai();
        if (!modeProvinsi) {
            aturBayangan(kotakNasional());
            lompat(sudahDiatur.awal);
            return;
        }
        aturBayangan(kotakDari(grupKab).expandByScalar(ukuranProvinsi * 0.4));
        const angkat = tebalKab * 2.2;
        // Bingkai akhir dihitung saat kab/kota sudah terangkat, lalu peta dimulai dari tampilan sebelumnya.
        grupKab.position.y = angkat;
        sudahDiatur.awal = bingkai(kotakUtama(), Boolean(modeKab));
        grupKab.position.y = 0;
        lompat(modeKab ? bingkai(kotakDari(grupKab).expandByScalar(ukuranProvinsi * 0.06)) : bingkai(kotakNasional()));
        gerak(modeKab ? 700 : 1100, (p) => { grupKab.position.y = p * angkat; });
        terbang(sudahDiatur.awal, modeKab ? 900 : 1300);
    }
    new ResizeObserver(ukur).observe(panggung);
    ukur();

    // Saat pindah halaman: kamera mendekat ke wilayah yang diklik.
    async function pergi(nama) {
        const w = wilayah[nama];
        if (!w || pelan) return;
        const kotak = kotakDari(w.keping);
        const s = kotak.getSize(new THREE.Vector3());
        await terbang(bingkai(kotak.expandByVector(new THREE.Vector3(s.x * 0.3, 0, s.z * 0.3)), Boolean(modeProvinsi)), 520);
    }

    return { warnai, sorot, pergi };
}
