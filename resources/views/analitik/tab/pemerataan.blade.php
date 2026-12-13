{{-- Pemerataan: zakat sampai ke mana, dan adil atau tidak dibanding jumlah mustahik. --}}
@php
    use Illuminate\Support\Str;

    $m = $data['merata'];
    $s = $data['penyaluran'];
    $p = $s['pivot'];
    $tampil = ($f['jenis'] ?? null) === 'mal' ? 'maal' : 'fitrah';
    $filterPeta = array_filter(['dari' => $f['dari'], 'sampai' => $f['sampai'], 'jenis' => $f['jenis'] ?? null, 'ramadan' => ! empty($f['ramadan']) ? 1 : null]);
    // Warna sama dengan legenda peta (resources/js/peta/data.js). [nama, rentang, latar, teks]
    $kategori = [
        'sangat_terjangkau' => ['Baik', '75–100', '#325c1c', '#fff'],
        'cukup' => ['Cukup', '50–74', '#7aa64f', '#1f3312'],
        'kurang' => ['Kurang', '25–49', '#e8c873', '#4a3a10'],
        'sangat_kurang' => ['Jauh kurang', '1–24', '#a5662e', '#fff'],
        'belum_tersentuh' => ['Belum dapat', '0', '#e4dfcf', '#5b6152'],
    ];
    $perMustahik = ['fitrah' => fn ($v) => $angka($v, $v < 10 ? 1 : 0).' kg', 'maal' => fn ($v) => $rupiah($v)];
    $diterima = ['fitrah' => $beras, 'maal' => $rupiah];
    $utama = $m[$tampil] ?? $m['fitrah'] ?? $m['maal'];
    $maksSel = ['kg' => 1, 'rp' => 1];
    foreach ($p['sel'] as $baris) {
        foreach ($baris as $sel) {
            $maksSel['kg'] = max($maksSel['kg'], $sel['kg']);
            $maksSel['rp'] = max($maksSel['rp'], $sel['rp']);
        }
    }
    $panas = fn (float $v, string $k) => $v > 0 ? round(0.06 + $v / $maksSel[$k] * 0.34, 3) : 0;
@endphp

<div class="baris kpi">
    @foreach (['fitrah' => ['Cukup kebagian beras', 'beras'], 'maal' => ['Cukup kebagian maal', 'uang']] as $jenis => [$judul, $ikon])
        @php($d = $m[$jenis])
        <div class="kartu">
            @include('analitik._ikon', ['n' => $ikon, 'emas' => $jenis === 'maal'])
            <small>{{ $judul }}</small>
            <strong>@if ($d){{ $angka($d['merata']) }} <span>/ {{ $angka($d['berpanti']) }}</span>@else – @endif</strong>
            <span>kab/kota dengan indeks 50 ke atas</span>
            @if ($d)<div @class(['meter', 'emas' => $jenis === 'maal'])><i style="width:{{ $persen($d['merata'], $d['berpanti']) }}%"></i></div>@endif
        </div>
    @endforeach
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'timbang'])
        <small>Rata-rata indeks</small>
        <strong>{{ $utama ? $utama['rata_indeks'] : '–' }} <span>/ 100</span></strong>
        <span>{{ $tampil === 'maal' ? 'zakat maal' : 'beras fitrah' }}, 100 = setara rata-rata provinsinya</span>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'peta', 'emas' => true])
        <small>Belum dapat sama sekali</small>
        <strong>{{ $utama ? $angka($utama['kategori']['belum_tersentuh']) : '–' }}</strong>
        <span>kab/kota yang punya panti mitra</span>
    </div>
</div>

<section class="kartu">
    <div class="kartu-kepala">
        <div><h2>Peta sebaran zakat</h2><p>Klik provinsi untuk membuka rinciannya</p></div>
        <div class="kartu-kendali">
            <select id="f-warna" class="kecil" aria-label="Warnai peta menurut">
                <option value="uang">Menurut uang</option><option value="beras">Menurut beras</option>
            </select>
        </div>
    </div>
    <div id="peta-zakat" data-url="{{ route('analitik.peta.data') }}" data-geo="{{ asset('geo') }}" data-halaman="{{ url('/analitik/provinsi') }}" data-filter='@json($filterPeta)'>
        <div class="peta-tata">
            <div>
                <div id="panggung" role="img" aria-label="Peta Indonesia, provinsi diwarnai menurut zakat yang diterima"></div>
                <div id="legenda"></div>
            </div>
            <aside id="panel" aria-live="polite"></aside>
        </div>
    </div>
</section>

<div class="baris lebar-sempit">
    <section class="kartu" data-tampil="{{ $tampil }}">
        <div class="kartu-kepala">
            <div><h2>Kab/kota yang paling sedikit kebagian</h2><p>Dibanding kab/kota lain di provinsinya</p></div>
            <div class="kartu-kendali">@include('analitik._saklar')</div>
        </div>
        @foreach (['fitrah', 'maal'] as $jenis)
            <div class="tabel-wadah hanya-{{ $jenis }}">
                <table class="tabel">
                    <thead><tr><th>Kab/kota</th><th class="ang">Panti</th><th class="ang">Mustahik</th><th class="ang">Diterima</th><th class="ang">Per mustahik</th><th class="ang">Indeks</th></tr></thead>
                    <tbody>
                        @forelse ($m[$jenis]['tertinggal'] ?? [] as $r)
                            @php([$namaKat, , $latar, $teks] = $kategori[$r['kategori']])
                            <tr class="tautan">
                                <td><a href="{{ route('analitik.kabkota', [Str::slug($r['provinsi']), Str::slug($r['kab_kota'])]) }}"><b>{{ $r['kab_kota'] }}</b></a><small class="sub">{{ $r['provinsi'] }}</small></td>
                                <td class="ang">{{ $angka($r['panti']) }}</td>
                                <td class="ang">{{ $angka($r['mustahik']) }}</td>
                                <td class="ang">{{ $r['diterima'] > 0 ? $diterima[$jenis]($r['diterima']) : '–' }}</td>
                                <td class="ang">{{ $r['diterima'] > 0 ? $perMustahik[$jenis]($r['per_mustahik']) : '–' }}</td>
                                <td class="ang"><span class="indeks" style="--bg:{{ $latar }};--fg:{{ $teks }}" aria-label="Indeks {{ $r['indeks'] }}, {{ strtolower($namaKat) }}">{{ $r['indeks'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="kosong">Tidak ada kab/kota berpanti untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </section>
    <section class="kartu" data-tampil="{{ $tampil }}">
        <div class="kartu-kepala">
            <div><h2>Kab/kota per kategori</h2><p>Hanya yang punya panti mitra</p></div>
            <div class="kartu-kendali">@include('analitik._saklar')</div>
        </div>
        @foreach (['fitrah', 'maal'] as $jenis)
            <div class="hanya-{{ $jenis }}">
                @if ($m[$jenis])
                    @php($maks = max(1, ...array_values($m[$jenis]['kategori'])))
                    <div class="angka-besar"><strong>{{ $angka($m[$jenis]['berpanti']) }}</strong><span>kab/kota berpanti</span></div>
                    <div class="hbar nama-lebar">
                        @foreach ($kategori as $kode => [$nama, $rentang, $latar])
                            @php($n = $m[$jenis]['kategori'][$kode])
                            <span class="nm"><i class="titik" style="background:{{ $latar }}"></i>{{ $nama }}<small>indeks {{ $rentang }}</small></span>
                            <span class="jl"><i style="width:{{ round($n / $maks * 100, 1) }}%;background:{{ $latar }};--i:{{ $loop->index }}"></i></span>
                            <span class="ang">{{ $angka($n) }}</span>
                        @endforeach
                    </div>
                @else
                    <p class="kosong">Tidak ada data untuk filter ini.</p>
                @endif
            </div>
        @endforeach
    </section>
</div>

<section class="kartu" data-tampil="{{ $tampil }}">
    <div class="kartu-kepala">
        <div><h2>Zakat tersalur per wilayah dan waktu</h2><p>Makin gelap, makin besar</p></div>
        <div class="kartu-kendali">
            @php($arah = $q['pivot'] ?? 'wilayah-waktu')
            <div class="seg" role="group" aria-label="Susunan tabel"><span class="ind"></span>
                <a href="{{ $ke(['pivot' => null]) }}" @if ($arah === 'wilayah-waktu') aria-current="true" @endif>Wilayah × waktu</a>
                <a href="{{ $ke(['pivot' => 'waktu-wilayah']) }}" @if ($arah === 'waktu-wilayah') aria-current="true" @endif>Waktu × wilayah</a>
            </div>
            <div class="seg" role="group" aria-label="Tingkat wilayah"><span class="ind"></span>
                @foreach (['pulau' => 'Pulau', 'provinsi' => 'Provinsi', 'kab' => 'Kab/kota'] as $kode => $nama)
                    <a href="{{ $ke(['wil' => $kode]) }}" @if ($p['wil'] === $kode) aria-current="true" @endif>{{ $nama }}</a>
                @endforeach
            </div>
            @include('analitik._saklar')
        </div>
    </div>
    <div class="tabel-wadah">
        <table class="tabel">
            <thead>
                <tr><th>{{ $p['judul_baris'] }}</th>@foreach ($p['kolom'] as $k)<th class="ang">{{ $k }}</th>@endforeach<th class="ang">Total</th></tr>
            </thead>
            <tbody>
                @forelse ($p['baris'] as $b)
                    @php($sel = $p['sel'][$b] ?? [])
                    <tr>
                        <td><b>{{ $b }}</b></td>
                        @foreach ($p['kolom'] as $k)
                            @php($v = $sel[$k] ?? ['kg' => 0, 'rp' => 0])
                            <td class="ang panas hanya-fitrah" style="--a:{{ $panas($v['kg'], 'kg') }}">{{ $v['kg'] > 0 ? $beras($v['kg']) : '–' }}</td>
                            <td class="ang panas emas hanya-maal" style="--a:{{ $panas($v['rp'], 'rp') }}">{{ $v['rp'] > 0 ? $rupiah($v['rp']) : '–' }}</td>
                        @endforeach
                        <td class="ang hanya-fitrah"><b>{{ $beras(array_sum(array_column($sel, 'kg'))) }}</b></td>
                        <td class="ang hanya-maal"><b>{{ $rupiah(array_sum(array_column($sel, 'rp'))) }}</b></td>
                    </tr>
                @empty
                    <tr><td class="kosong">Tidak ada data untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="kartu" data-tampil="{{ $tampil }}">
    <div class="kartu-kepala">
        <div><h2>Panti yang paling banyak menerima</h2><p>8 teratas</p></div>
        <div class="kartu-kendali">@include('analitik._saklar')</div>
    </div>
    @foreach (['fitrah' => $beras, 'maal' => $rupiah] as $jenis => $format)
        <div class="tabel-wadah hanya-{{ $jenis }}">
            <table class="tabel">
                <thead><tr><th>Panti</th><th>Kab/kota</th><th class="ang">Transaksi</th><th class="ang">{{ $jenis === 'fitrah' ? 'Beras' : 'Rupiah' }}</th></tr></thead>
                <tbody>
                    @forelse ($s['teratas'][$jenis] as $r)
                        <tr><td><b>{{ $r['nama'] }}</b></td><td>{{ $r['kab_kota'] }}, {{ $r['provinsi'] }}</td><td class="ang">{{ $angka($r['transaksi']) }}</td><td class="ang"><b>{{ $format((float) $r['nilai']) }}</b></td></tr>
                    @empty
                        <tr><td colspan="4" class="kosong">Belum ada panti yang menerima.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
</section>
<p class="dash-kaki">Batas wilayah © Badan Informasi Geospasial, untuk pendidikan non-komersial, diolah dari github.com/dmxsan/indonesia-admin-boundaries.</p>
