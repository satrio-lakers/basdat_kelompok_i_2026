@php
    use App\Support\AnalitikDw;
    use Carbon\CarbonImmutable;

    $angka = fn ($n, $d = 0) => number_format($n, $d, ',', '.');
    $kg = fn ($v) => $v > 0 ? ($v >= 1000 ? $angka($v / 1000, 1).' ton' : $angka($v, $v == floor($v) ? 0 : 1).' kg') : '–';
    $rp = fn ($v) => $v > 0 ? AnalitikDw::rupiah($v) : '–';
    $teratas = collect($k['panti'])->firstWhere('transaksi', '>', 0);
    $maksKg = max(1, ...array_column($k['panti'], 'kg'));
    $maksRp = max(1, ...array_column($k['panti'], 'rp'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $k['nama'] }} · Analitik Zakat</title>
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
            <nav class="remah-atas" aria-label="Lokasi"><a href="{{ route('analitik.index', ['tab' => 'pemerataan']) }}">Pemerataan</a> <span aria-hidden="true">/</span> <a href="{{ route('analitik.provinsi', $slug) }}">{{ $k['provinsi'] }}</a> <span aria-hidden="true">/</span> {{ $k['nama'] }}</nav>
            <h1>{{ $k['nama'] }}</h1>
            <p class="dash-segar-waktu">{{ $k['provinsi'] }}@if ($k['ibu_kota']) · ibu kota provinsi, ada gudang beras @endif</p>
        </div>
    </header>
    <main class="dash-isi">
        <div class="baris lebar-sempit">
            <section class="kartu">
                <div id="peta-zakat" data-url="{{ route('analitik.peta.data') }}" data-geo="{{ asset('geo') }}" data-peta="{{ route('analitik.provinsi', $slug) }}"
                     data-provinsi="{{ $k['provinsi'] }}" data-kab="{{ $k['nama'] }}" data-status='@json([$k['nama'] => $k['panti_menerima'] > 0 ? 'menerima' : 'belum'])'>
                    <div id="panggung" role="img" aria-label="Peta {{ $k['provinsi'] }}, {{ $k['nama'] }} disorot"></div>
                    <div id="legenda"></div>
                </div>
            </section>
            <section class="kartu ringkas">
                <p class="panti-hitung"><b>{{ $k['panti_menerima'] }}</b> dari {{ count($k['panti']) }} panti sudah menerima zakat</p>
                <p class="redup">{{ $angka($k['mustahik']) }} mustahik terdaftar · {{ $angka($k['transaksi']) }} transaksi</p>
            <div class="angka">
                <small>Beras fitrah diterima</small>
                <strong>{{ AnalitikDw::beras($k['fitrah']['kg']) }}</strong>
                <span>{{ AnalitikDw::beras($k['fitrah']['kg_tersalur']) }} sudah sampai di panti</span>
            </div>
            <div class="angka maal">
                <small>Zakat maal diterima</small>
                <strong>{{ AnalitikDw::rupiah($k['maal']['rp']) }}</strong>
                <span>{{ AnalitikDw::rupiah($k['maal']['rp_tersalur']) }} sudah sampai di panti</span>
            </div>
            </section>
        </div>

        <section class="kartu bagian">
            <div class="bagian-kepala">
                <div>
                    <h2>@if ($teratas){{ $teratas['nama'] }} menerima zakat paling banyak @else Belum ada panti yang menerima zakat @endif</h2>
                    <p class="sub">Semua panti mitra di {{ $k['nama'] }}</p>
                </div>
            </div>
            <div class="tabel-wadah"><table class="tabel panti">
                <thead>
                    <tr><th>Panti</th><th class="ang">Mustahik</th><th>Beras fitrah</th><th>Zakat maal</th><th class="ang">Transaksi</th><th>Terakhir menerima</th></tr>
                </thead>
                <tbody>
                    @forelse ($k['panti'] as $p)
                        <tr @class(['belum' => $p['transaksi'] === 0])>
                            <td><b>{{ $p['nama'] }}</b>@unless ($p['aktif']) <span class="redup">(nonaktif)</span>@endunless</td>
                            <td class="ang">{{ $angka($p['mustahik']) }}</td>
                            <td><span class="sel-nilai">{{ $kg($p['kg']) }}</span>@if ($p['kg'] > 0)<span class="sel-batang"><i style="width:{{ round($p['kg'] / $maksKg * 100, 1) }}%"></i></span>@endif</td>
                            <td><span class="sel-nilai">{{ $rp($p['rp']) }}</span>@if ($p['rp'] > 0)<span class="sel-batang maal"><i style="width:{{ round($p['rp'] / $maksRp * 100, 1) }}%"></i></span>@endif</td>
                            <td class="ang">{{ $angka($p['transaksi']) }}</td>
                            <td>{{ $p['terakhir'] ?? 'belum pernah' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="kosong">Belum ada panti mitra di sini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
        <p class="dash-kaki">Data: zakat_dw @if ($k['etl']) · diperbarui {{ CarbonImmutable::parse($k['etl'], 'UTC')->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i') }} WIB @endif · batas wilayah © Badan Informasi Geospasial</p>
    </main>
    </div>
</div>
    <div id="tip" hidden></div>
</body>
</html>
