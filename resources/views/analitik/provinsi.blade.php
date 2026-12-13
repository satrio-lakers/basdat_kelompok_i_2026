@php
    use App\Support\AnalitikDw;
    use App\Support\EtlDw;
    use Carbon\CarbonImmutable;

    $bulanPendek = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $angka = fn ($n, $d = 0) => number_format($n, $d, ',', '.');
    $kgPendek = fn ($kg) => $kg >= 1000 ? $angka($kg / 1000, 1).' ton' : $angka($kg, $kg == floor($kg) ? 0 : 1).' kg';

    // Urutan batang per jenis zakat: terbanyak di atas, yang nol di bawah.
    $urut = function (string $kolom) use ($p) {
        $kab = $p['kab'];
        usort($kab, fn ($a, $b) => [$b[$kolom], $a['status'] === 'tanpa_panti', $a['nama']] <=> [$a[$kolom], $b['status'] === 'tanpa_panti', $b['nama']]);
        return $kab;
    };
    $batang = ['fitrah' => $urut('fitrah_kg'), 'maal' => $urut('maal_rp')];
    $menerimaJenis = fn ($kolom) => count(array_filter($p['kab'], fn ($k) => $k[$kolom] > 0));

    // Diagram garis per bulan.
    $W = 920; $H = 250; $kiri = 78; $kanan = 12; $atas = 14; $bawah = 30;
    $n = count($p['bulanan']);
    $x = fn (float $i) => $kiri + ($W - $kiri - $kanan) * $i / max(1, $n);
    $ramadan = [];
    foreach (EtlDw::IDULFITRI as $tahun => $idul) {
        $akhirR = CarbonImmutable::parse($idul);
        $awalR = $akhirR->subDays(30);
        $posisi = fn (CarbonImmutable $t) => ($t->year - 2024) * 12 + $t->month - 1 + ($t->day - 1) / $t->daysInMonth;
        if ($posisi($awalR) < $n) {
            $ramadan[] = [$x($posisi($awalR)), $x(min($n, $posisi($akhirR)))];
        }
    }
    $seri = [];
    foreach (['fitrah' => 'kg', 'maal' => 'rp'] as $jenis => $kolom) {
        $nilai = array_column($p['bulanan'], $kolom);
        $maks = max(1, ...$nilai);
        $y = fn ($v) => $atas + ($H - $atas - $bawah) * (1 - $v / $maks);
        $titik = [];
        foreach ($nilai as $i => $v) {
            $titik[] = [$x($i + 0.5), $y($v), $v, $p['bulanan'][$i]];
        }
        $puncak = array_keys($nilai, max($nilai))[0];
        $seri[$jenis] = ['titik' => $titik, 'maks' => $maks, 'y' => $y, 'puncak' => $p['bulanan'][$puncak], 'kosong' => max($nilai) <= 0];
    }
    $fmt = ['fitrah' => $kgPendek, 'maal' => fn ($v) => AnalitikDw::rupiah($v)];
    $namaBulan = fn ($b) => ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$b['bulan']].' '.$b['tahun'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $p['nama'] }} · Analitik Zakat</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/analitik.css') }}">
    @vite('resources/js/peta/main.js')
</head>
<body class="dash hal-rinci">
<div class="kerangka">
    @include('analitik._sisi', ['aktif' => 'pemerataan'])
    <div class="utama">
    <header class="dash-kepala">
        <div>
            <nav class="remah-atas" aria-label="Lokasi"><a href="{{ route('analitik.index', ['tab' => 'pemerataan']) }}">Pemerataan</a> <span aria-hidden="true">/</span> {{ $p['nama'] }}</nav>
            <h1>{{ $p['nama'] }}</h1>
            <p class="dash-segar-waktu">{{ $p['kelompok'] }} · gudang beras di {{ $p['ibu_kota'] }} · {{ $angka($p['panti_total']) }} panti mitra</p>
        </div>
    </header>
    <main class="dash-isi">
        <div class="baris lebar-sempit">
            <section class="kartu">
                <div class="kartu-kepala"><div><h2>Kab/kota di {{ $p['nama'] }}</h2><p>Klik yang hijau untuk melihat pantinya</p></div></div>
                <div id="peta-zakat" data-url="{{ route('analitik.peta.data') }}" data-geo="{{ asset('geo') }}" data-peta="{{ route('analitik.index', ['tab' => 'pemerataan']) }}"
                     data-provinsi="{{ $p['nama'] }}" data-status='@json(collect($p['kab'])->pluck('status', 'nama'))'>
                    <div id="panggung" role="img" aria-label="Peta {{ $p['nama'] }}: kabupaten/kota yang sudah dan belum menerima zakat"></div>
                    <div id="legenda"></div>
                </div>
            </section>
            <section class="kartu ringkas">
                <div class="kartu-kepala"><h2>Cakupan</h2></div>
                @include('analitik._lingkaran', ['cakupan' => $p['cakupan'], 'ukuran' => 128])
            <div class="angka">
                <small>Zakat fitrah tersalur</small>
                <strong>{{ AnalitikDw::beras($p['fitrah']['kg_tersalur']) }} beras</strong>
                <span>dari {{ AnalitikDw::beras($p['fitrah']['kg']) }} yang dibayarkan · {{ $angka($p['fitrah']['transaksi']) }} transaksi</span>
            </div>
            <div class="angka maal">
                <small>Zakat maal tersalur</small>
                <strong>{{ AnalitikDw::rupiah($p['maal']['rp_tersalur']) }}</strong>
                <span>dari {{ AnalitikDw::rupiah($p['maal']['rp']) }} yang dibayarkan · {{ $angka($p['maal']['transaksi']) }} transaksi</span>
            </div>
            </section>
        </div>

        {{-- Diagram batang kab/kota --}}
        <section class="kartu bagian" data-tampil="fitrah">
            <div class="bagian-kepala">
                <div>
                    @foreach (['fitrah' => 'fitrah_kg', 'maal' => 'maal_rp'] as $jenis => $kolom)
                        @php $teratas = $batang[$jenis][0]; @endphp
                        <div class="hanya-{{ $jenis }}">
                            <h2>@if ($teratas[$kolom] > 0){{ $teratas['nama'] }} menerima {{ $jenis === 'fitrah' ? 'beras fitrah' : 'zakat maal' }} terbanyak @else Belum ada zakat {{ $jenis }} di provinsi ini @endif</h2>
                            <p class="sub">{{ $menerimaJenis($kolom) }} dari {{ count($p['kab']) }} kab/kota sudah menerima {{ $jenis === 'fitrah' ? 'beras' : 'zakat maal' }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="saklar" role="group" aria-label="Jenis zakat">
                    <button type="button" data-pilih="fitrah" aria-pressed="true">Fitrah (kg beras)</button>
                    <button type="button" data-pilih="maal" aria-pressed="false">Maal (Rp)</button>
                </div>
            </div>
            @foreach (['fitrah' => 'fitrah_kg', 'maal' => 'maal_rp'] as $jenis => $kolom)
                @php $maks = max(1, $batang[$jenis][0][$kolom]); @endphp
                <div class="batang hanya-{{ $jenis }}">
                    @foreach ($batang[$jenis] as $k)
                        <div class="nama" title="{{ $k['nama'] }}">{{ $k['nama'] }}@if ($k['ibu_kota'])<b>ibu kota</b>@endif</div>
                        <div class="jalur">
                            @if ($k[$kolom] > 0)
                                <div class="batang-isi {{ $jenis }}" style="width:{{ round($k[$kolom] / $maks * 82, 2) }}%"></div>
                                <span class="nilai">{{ $fmt[$jenis]($k[$kolom]) }}</span>
                            @else
                                <span class="kosong">{{ ($jenis === 'fitrah' ? 'belum menerima beras' : 'belum menerima maal') }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </section>

        {{-- Diagram garis per bulan --}}
        <section class="kartu bagian garis" data-tampil="fitrah">
            <div class="bagian-kepala">
                <div>
                    <h2 class="hanya-fitrah">@if ($seri['fitrah']['kosong']) Belum ada zakat fitrah @else Beras fitrah memuncak setiap Ramadan @endif</h2>
                    <h2 class="hanya-maal">@if ($seri['maal']['kosong']) Belum ada zakat maal @else Zakat maal tertinggi pada {{ $namaBulan($seri['maal']['puncak']) }} @endif</h2>
                    <p class="sub">Per bulan, sejak Januari 2024</p>
                </div>
                <div class="saklar" role="group" aria-label="Jenis zakat">
                    <button type="button" data-pilih="fitrah" aria-pressed="true">Fitrah (kg beras)</button>
                    <button type="button" data-pilih="maal" aria-pressed="false">Maal (Rp)</button>
                </div>
            </div>
            <div class="garis-wadah">
            <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Zakat per bulan" class="garis-svg">
                @foreach ($ramadan as [$x1, $x2])
                    <rect class="ramadan" x="{{ round($x1, 1) }}" y="{{ $atas }}" width="{{ round($x2 - $x1, 1) }}" height="{{ $H - $atas - $bawah }}"/>
                @endforeach
                @foreach ($p['bulanan'] as $i => $b)
                    @if ($b['bulan'] === 1 || $b['bulan'] === 7)
                        <text class="sumbu" x="{{ round($x($i), 1) }}" y="{{ $H - 10 }}">{{ $bulanPendek[$b['bulan']] }}{{ $b['bulan'] === 1 ? ' '.$b['tahun'] : '' }}</text>
                        <line x1="{{ round($x($i), 1) }}" x2="{{ round($x($i), 1) }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah + 4 }}" stroke="#9aa88d"/>
                    @endif
                @endforeach
                <line x1="{{ $kiri }}" x2="{{ $W - $kanan }}" y1="{{ $H - $bawah }}" y2="{{ $H - $bawah }}" stroke="#9aa88d"/>
                @foreach ($seri as $jenis => $s)
                    <g class="hanya-{{ $jenis }}">
                        @foreach ([0.5, 1] as $bagi)
                            @php $yy = round(($s['y'])($s['maks'] * $bagi), 1); @endphp
                            <line x1="{{ $kiri }}" x2="{{ $W - $kanan }}" y1="{{ $yy }}" y2="{{ $yy }}" stroke="#e4ecdb"/>
                            <text class="sumbu" x="{{ $kiri - 8 }}" y="{{ $yy + 4 }}" text-anchor="end">{{ $fmt[$jenis]($s['maks'] * $bagi) }}</text>
                        @endforeach
                        <polyline fill="none" stroke="{{ $jenis === 'fitrah' ? '#325c1c' : '#c8921a' }}" stroke-width="2.2" stroke-linejoin="round"
                                  points="{{ collect($s['titik'])->map(fn ($t) => round($t[0], 1).','.round($t[1], 1))->implode(' ') }}"/>
                        @foreach ($s['titik'] as [$tx, $ty, $v, $b])
                            <circle cx="{{ round($tx, 1) }}" cy="{{ round($ty, 1) }}" r="{{ $v > 0 ? 3 : 1.5 }}" fill="{{ $jenis === 'fitrah' ? '#325c1c' : '#c8921a' }}" data-bulan="{{ $namaBulan($b) }}" data-nilai="{{ $fmt[$jenis]($v) }}"/>
                        @endforeach
                    </g>
                @endforeach
                {{-- Pemandu kursor: garis vertikal dan titik yang disorot --}}
                <g class="pemandu" hidden>
                    <line y1="{{ $atas }}" y2="{{ $H - $bawah }}" stroke="#263b20" stroke-width="1" stroke-dasharray="3 3"/>
                    <circle r="5.5" fill="#fff" stroke-width="2.5"/>
                </g>
                <rect class="tangkap" x="{{ $kiri }}" y="0" width="{{ $W - $kiri - $kanan }}" height="{{ $H - $bawah }}" fill="transparent"/>
            </svg>
            <div class="garis-tip" hidden></div>
            </div>
            <p class="ket"><i></i>Ramadan</p>
        </section>

        {{-- Per tahun --}}
        <section class="kartu bagian">
            <div class="bagian-kepala">
                <div>
                    <h2>Per tahun</h2>
                    <p class="sub">{{ now()->year }} dihitung sampai hari ini</p>
                </div>
            </div>
            <div class="tabel-wadah"><table class="tabel">
                <thead><tr><th>Tahun</th><th class="ang">Beras fitrah</th><th class="ang">Zakat maal</th><th class="ang">Panti menerima</th><th class="ang">Kab/kota terjamah</th></tr></thead>
                <tbody>
                    @forelse ($p['tahunan'] as $t)
                        <tr>
                            <td><b>{{ $t['tahun'] }}</b></td>
                            <td class="ang">{{ $kgPendek($t['kg']) }}</td>
                            <td class="ang">{{ AnalitikDw::rupiah($t['rp']) }}</td>
                            <td class="ang">{{ $angka($t['panti']) }} dari {{ $angka($p['panti_total']) }}</td>
                            <td class="ang">{{ $angka($t['kab']) }} dari {{ count($p['kab']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="kosong">Belum ada zakat untuk provinsi ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
        <p class="dash-kaki">Data: zakat_dw @if ($p['etl']) · diperbarui {{ CarbonImmutable::parse($p['etl'], 'UTC')->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i') }} WIB @endif · batas wilayah © Badan Informasi Geospasial</p>
    </main>
    </div>
</div>
    <div id="tip" hidden></div>
    <script>
        // Kursor di diagram garis: garis vertikal di bulan terdekat, beserta nama bulan dan angkanya.
        document.querySelectorAll('.garis-wadah').forEach((wadah) => {
            const svg = wadah.querySelector('svg');
            const pemandu = svg.querySelector('.pemandu');
            const garis = pemandu.querySelector('line');
            const titik = pemandu.querySelector('circle');
            const tip = wadah.querySelector('.garis-tip');
            const bagian = wadah.closest('[data-tampil]');
            const sembunyi = () => { pemandu.setAttribute('hidden', ''); tip.hidden = true; };
            svg.addEventListener('mouseleave', sembunyi);
            svg.addEventListener('mousemove', (e) => {
                const pt = new DOMPoint(e.clientX, e.clientY).matrixTransform(svg.getScreenCTM().inverse());
                const lingkaran = [...svg.querySelectorAll(`.hanya-${bagian.dataset.tampil} circle[data-bulan]`)];
                if (!lingkaran.length) return sembunyi();
                const c = lingkaran.reduce((a, b) => (Math.abs(b.cx.baseVal.value - pt.x) < Math.abs(a.cx.baseVal.value - pt.x) ? b : a));
                const x = c.cx.baseVal.value;
                const y = c.cy.baseVal.value;
                garis.setAttribute('x1', x); garis.setAttribute('x2', x);
                titik.setAttribute('cx', x); titik.setAttribute('cy', y);
                titik.setAttribute('stroke', c.getAttribute('fill'));
                pemandu.removeAttribute('hidden');
                tip.innerHTML = `<small>${c.dataset.bulan}</small><b>${c.dataset.nilai}</b>`;
                tip.hidden = false;
                const kotak = svg.getBoundingClientRect();
                const skala = kotak.width / svg.viewBox.baseVal.width;
                const kiri = x * skala;
                tip.style.left = `${Math.min(Math.max(kiri, 60), kotak.width - 60)}px`;
                tip.style.top = `${Math.max(0, y * skala - 58)}px`;
            });
        });

        // Saklar Fitrah / Maal per bagian.
        document.querySelectorAll('[data-tampil]').forEach((bagian) => {
            bagian.querySelectorAll('[data-pilih]').forEach((tombol) => tombol.addEventListener('click', () => {
                bagian.dataset.tampil = tombol.dataset.pilih;
                bagian.querySelectorAll('[data-pilih]').forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
            }));
        });
    </script>
</body>
</html>
