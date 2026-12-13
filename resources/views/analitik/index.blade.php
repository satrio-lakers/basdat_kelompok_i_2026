@php
    use App\Http\Controllers\AnalitikController;
    use App\Support\AnalitikDw;
    use Carbon\CarbonImmutable;

    // Tautan dengan filter sekarang, diubah sebagian (null = hapus parameter).
    $ke = function (array $ubah = []) use ($q, $tab) {
        $param = array_merge($q, ['tab' => $tab], $ubah);
        if (isset($ubah['dari']) || isset($ubah['sampai'])) {
            unset($param['periode']); // rentang manual menggantikan preset
        }
        if (($param['tab'] ?? null) === 'ringkasan') {
            unset($param['tab']);
        }

        return route('analitik.index', array_filter($param, fn ($v) => $v !== null && $v !== ''));
    };
    $angka = fn ($n, $d = 0) => number_format($n, $d, ',', '.');
    $persen = fn ($a, $b) => $b > 0 ? (int) round($a / $b * 100) : 0;
    $beras = fn ($kg) => AnalitikDw::beras($kg);
    $rupiah = fn ($rp) => AnalitikDw::rupiah($rp);
    $adaFilter = collect($q)->except(['tab', 'per', 'pivot', 'wil'])->filter()->isNotEmpty();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ AnalitikController::TAB[$tab] }} · Analitik Zakat</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    @if ($tab === 'pemerataan')
        @vite('resources/js/peta/main.js')
    @endif
</head>
<body class="dash">
<div class="kerangka">
    @include('analitik._sisi', ['aktif' => $tab])
    <div class="utama">
    <header class="dash-kepala">
        <div>
            <h1>{{ AnalitikController::TAB[$tab] }}</h1>
            @if ($etl)<p class="dash-segar-waktu">Data per {{ CarbonImmutable::parse($etl, 'UTC')->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i') }} WIB</p>@endif
        </div>
        <div class="dash-segar">
            @if (session('etl_pesan'))<em class="etl-pesan etl-{{ session('etl_jenis') }}" role="status">{{ session('etl_pesan') }}</em>@endif
            <form method="POST" action="{{ route('analitik.perbarui') }}" id="form-segar">
                @csrf
                <button type="submit" class="tombol-segar">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                    <b>Perbarui data</b>
                </button>
            </form>
        </div>
    </header>

    @if (! $data)
        <div class="dash-isi" role="main">
            <div class="kartu">
                <div class="kartu-kepala"><div><h2>Data warehouse masih kosong</h2><p>Jalankan dua perintah ini di terminal, lalu muat ulang halaman.</p></div></div>
                <code>php artisan migrate --database=dw --path=database/migrations/dw</code><br>
                <code>php artisan app:etl-dw</code>
            </div>
        </div>
    @else
        <div class="saring">
            <form method="get" action="{{ route('analitik.index') }}" id="saring">
                @if ($tab !== 'ringkasan')<input type="hidden" name="tab" value="{{ $tab }}">@endif
                @foreach (['pivot', 'wil'] as $tetap)
                    @if (! empty($q[$tetap]))<input type="hidden" name="{{ $tetap }}" value="{{ $q[$tetap] }}">@endif
                @endforeach
                <label>Periode
                    <select name="periode" data-ubah="periode">
                        <option value="">{{ empty($f['periode']) && ($q['dari'] ?? $q['sampai'] ?? null) ? 'Rentang sendiri' : 'Semua periode' }}</option>
                        <option value="12-bulan" @selected(($f['periode'] ?? '') === '12-bulan')>12 bulan terakhir</option>
                        @foreach ($pilihan['tahun'] as $t)
                            <option value="tahun-{{ $t }}" @selected(($f['periode'] ?? '') === "tahun-$t")>Tahun {{ $t }}</option>
                        @endforeach
                        @foreach ($pilihan['tahun'] as $t)
                            <option value="ramadan-{{ $t }}" @selected(($f['periode'] ?? '') === "ramadan-$t")>Ramadan {{ $t }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Dari
                    <select name="dari" data-ubah="rentang">
                        @foreach ($pilihan['bulan'] as $kode => $nama)<option value="{{ $kode }}" @selected($f['dari'] === $kode)>{{ $nama }}</option>@endforeach
                    </select>
                </label>
                <label>Sampai
                    <select name="sampai" data-ubah="rentang">
                        @foreach ($pilihan['bulan'] as $kode => $nama)<option value="{{ $kode }}" @selected($f['sampai'] === $kode)>{{ $nama }}</option>@endforeach
                    </select>
                </label>
                <label>Jenis
                    <select name="jenis">
                        <option value="">Fitrah & maal</option>
                        <option value="fitrah" @selected(($f['jenis'] ?? '') === 'fitrah')>Fitrah</option>
                        <option value="mal" @selected(($f['jenis'] ?? '') === 'mal')>Maal</option>
                    </select>
                </label>
                <label>Pulau
                    <select name="pulau" data-ubah="pulau">
                        <option value="">Semua</option>
                        @foreach ($pilihan['wilayah']['pulau'] as $p)<option @selected(($f['pulau'] ?? '') === $p)>{{ $p }}</option>@endforeach
                    </select>
                </label>
                <label>Provinsi
                    <select name="provinsi">
                        <option value="">Semua</option>
                        @foreach ($pilihan['wilayah']['provinsi'] as $p)<option @selected(($f['provinsi'] ?? '') === $p)>{{ $p }}</option>@endforeach
                    </select>
                </label>
                @if ($tab === 'pembayaran')
                    <label>Kanal
                        <select name="kanal">
                            <option value="">Semua</option>
                            @foreach (['qris' => 'QRIS', 'va_bank' => 'Virtual Account', 'ewallet' => 'E-wallet'] as $kode => $nama)
                                <option value="{{ $kode }}" @selected(($f['kanal'] ?? '') === $kode)>{{ $nama }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($adaFilter)<a class="ulang" href="{{ route('analitik.index', $tab === 'ringkasan' ? [] : ['tab' => $tab]) }}">Atur ulang</a>@endif
                <noscript><button type="submit">Terapkan</button></noscript>
            </form>
        </div>

        <div class="dash-isi" role="main">
            @include('analitik.tab.'.$tab)
            <p class="dash-kaki">Data: zakat_dw · fitrah dalam kg beras, maal dalam rupiah</p>
        </div>
    @endif
    </div>
</div>
    <div id="tip" hidden></div>

    <script>
        // Filter: setiap dropdown langsung diterapkan; parameter kosong tidak ikut ke alamat.
        const saring = document.getElementById('saring');
        saring?.addEventListener('change', (e) => {
            const jenis = e.target.dataset.ubah;
            if (jenis === 'rentang') saring.periode.value = '';
            if (jenis === 'periode') { saring.dari.disabled = saring.sampai.disabled = true; }
            if (jenis === 'pulau') saring.provinsi.value = '';
            for (const el of saring.elements) if (el.name && !el.value) el.disabled = true;
            saring.submit();
        });

        // Segmen: indikator putih bergeser ke pilihan aktif.
        const geser = (seg) => {
            const aktif = seg.querySelector('[aria-pressed="true"], [aria-current="true"]');
            const ind = seg.querySelector('.ind');
            if (!aktif || !ind) return;
            ind.style.left = aktif.offsetLeft + 'px';
            ind.style.width = aktif.offsetWidth + 'px';
        };
        document.querySelectorAll('.seg').forEach((seg) => { geser(seg); requestAnimationFrame(() => seg.classList.add('siap')); });

        // Saklar Fitrah / Maal per kartu.
        document.querySelectorAll('[data-tampil]').forEach((kartu) => {
            kartu.querySelectorAll('[data-pilih]').forEach((tombol) => tombol.addEventListener('click', () => {
                kartu.dataset.tampil = tombol.dataset.pilih;
                kartu.querySelectorAll('[data-pilih]').forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
                kartu.querySelectorAll('.seg').forEach(geser);
            }));
        });
    </script>
    <script>
        // Baris tabel yang berupa tautan: seluruh baris bisa diklik.
        document.querySelectorAll('tr.tautan').forEach((tr) => tr.addEventListener('click', (e) => {
            if (!e.target.closest('a')) tr.querySelector('a')?.click();
        }));
        document.getElementById('form-segar')?.addEventListener('submit', (e) => {
            const tombol = e.currentTarget.querySelector('button');
            tombol.disabled = true;
            tombol.classList.add('berputar');
            tombol.querySelector('b').textContent = 'Memperbarui…';
        });
    </script>
</body>
</html>
