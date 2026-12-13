@php
    $n = $data['nasional'];
    $s = $data['penyaluran'];
    $b = $data['pembayaran'];
    $tampil = ($f['jenis'] ?? null) === 'mal' ? 'maal' : 'fitrah';
    $seri = fn (string $kolom) => array_map(fn ($p) => ['label' => $p['label'], 'turun' => $p['turun'], 'nilai' => $p[$kolom]], $s['periode']);
    $warnaKanal = ['qris' => '#325c1c', 'va_bank' => '#8fae6e', 'ewallet' => '#d9a520', 'belum' => '#d8d3c3'];
@endphp

<div class="baris kpi">
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'beras'])
        <small>Beras fitrah tersalur</small>
        <strong>{{ $n['fitrah']['kg'] > 0 ? $beras($n['fitrah']['kg_tersalur']) : '–' }}</strong>
        <span>dari {{ $beras($n['fitrah']['kg']) }} dibayar · {{ $angka($n['fitrah']['transaksi']) }} transaksi</span>
        <div class="meter"><i style="width:{{ $persen($n['fitrah']['kg_tersalur'], $n['fitrah']['kg']) }}%"></i></div>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'uang', 'emas' => true])
        <small>Zakat maal tersalur</small>
        <strong>{{ $n['maal']['rp'] > 0 ? $rupiah($n['maal']['rp_tersalur']) : '–' }}</strong>
        <span>dari {{ $rupiah($n['maal']['rp']) }} dibayar · {{ $angka($n['maal']['transaksi']) }} transaksi</span>
        <div class="meter emas"><i style="width:{{ $persen($n['maal']['rp_tersalur'], $n['maal']['rp']) }}%"></i></div>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'peta'])
        <small>Kab/kota yang menerima</small>
        <strong>{{ $angka($n['wilayah']['menerima']) }} <span>/ {{ $angka($n['wilayah']['total']) }}</span></strong>
        <span>{{ $angka($n['panti_menerima']) }} panti di {{ $n['provinsi_menerima'] }} provinsi</span>
        <div class="meter"><i style="width:{{ $persen($n['wilayah']['menerima'], $n['wilayah']['total']) }}%"></i></div>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'centang', 'emas' => true])
        <small>Pembayaran berhasil</small>
        <strong>{{ $persen($b['berhasil'], $b['pesanan']) }}%</strong>
        <span>{{ $angka($b['berhasil']) }} dari {{ $angka($b['pesanan']) }} pesanan</span>
        <div class="meter"><i style="width:{{ $persen($b['berhasil'], $b['pesanan']) }}%"></i></div>
    </div>
</div>

<div class="baris lebar-sempit">
    <section class="kartu" data-tampil="{{ $tampil }}">
        <div class="kartu-kepala">
            <h2>Zakat masuk per {{ strtolower(\App\Support\OlapDw::BUTIR[$f['per']]) }}</h2>
            <div class="kartu-kendali">@include('analitik._saklar')@include('analitik._per')</div>
        </div>
        <div class="hanya-fitrah">@include('analitik._kolom', ['item' => $seri('kg'), 'format' => $beras, 'emas' => false])</div>
        <div class="hanya-maal">@include('analitik._kolom', ['item' => $seri('rp'), 'format' => $rupiah, 'emas' => true])</div>
    </section>
    <section class="kartu">
        <div class="kartu-kepala"><div><h2>Cakupan wilayah</h2><p>Kab/kota yang sudah menerima zakat</p></div></div>
        @include('analitik._lingkaran', ['cakupan' => $n['wilayah'], 'ukuran' => 140])
    </section>
</div>

<div class="baris dua">
    <section class="kartu" data-tampil="{{ $tampil }}">
        <div class="kartu-kepala">
            <div><h2>Panti yang paling banyak menerima</h2><p>5 teratas</p></div>
            <div class="kartu-kendali">@include('analitik._saklar')</div>
        </div>
        @foreach (['fitrah' => $beras, 'maal' => $rupiah] as $jenis => $format)
            @php($daftar = array_slice($s['teratas'][$jenis], 0, 5))
            @php($maks = max(array_merge([1], array_column($daftar, 'nilai'))))
            <div class="hbar hanya-{{ $jenis }}">
                @forelse ($daftar as $i => $r)
                    <span class="nm">{{ $r['nama'] }}<small>{{ $r['kab_kota'] }}, {{ $r['provinsi'] }}</small></span>
                    <span class="jl"><i @class(['emas' => $jenis === 'maal']) style="width:{{ round($r['nilai'] / $maks * 100, 1) }}%;--i:{{ $i }}"></i></span>
                    <span class="ang">{{ $format((float) $r['nilai']) }}</span>
                @empty
                    <p class="kosong">Belum ada panti yang menerima.</p>
                @endforelse
            </div>
        @endforeach
    </section>
    <section class="kartu">
        <div class="kartu-kepala"><div><h2>Bayar lewat apa</h2><p>Porsi dari pembayaran yang berhasil</p></div></div>
        @php($kanal = array_values(array_filter($b['kanal'], fn ($k) => $k['berhasil'] > 0)))
        @php($maks = max(array_merge([1], array_column($kanal, 'berhasil'))))
        <div class="hbar">
            @forelse ($kanal as $i => $k)
                <span class="nm"><i class="titik" style="background:{{ $warnaKanal[$k['kanal']] ?? '#999' }}"></i>{{ $k['nama'] }}</span>
                <span class="jl"><i style="width:{{ round($k['berhasil'] / $maks * 100, 1) }}%;--i:{{ $i }};background:{{ $warnaKanal[$k['kanal']] ?? '#999' }}"></i></span>
                <span class="ang">{{ $persen($k['berhasil'], $b['berhasil']) }}%</span>
            @empty
                <p class="kosong">Belum ada pembayaran.</p>
            @endforelse
        </div>
    </section>
</div>
