{{-- Penyaluran: sudah sampai di panti atau belum, dan berapa lama. Sudut wilayah ada di tab Pemerataan. --}}
@php
    $s = $data['penyaluran'];
    $tampil = ($f['jenis'] ?? null) === 'mal' ? 'maal' : 'fitrah';
    $seri = fn (string $kolom) => array_map(fn ($r) => ['label' => $r['label'], 'turun' => $r['turun'], 'nilai' => $r[$kolom]], $s['periode']);
    $statusNama = ['selesai' => 'Sudah diserahkan', 'menunggu_bukti' => 'Tunggu bukti serah terima', 'menunggu_alokasi' => 'Belum dialokasikan', 'dalam_perjalanan' => 'Masih di jalan'];
    $menunggu = array_sum($s['status']) - ($s['status']['selesai'] ?? 0);
    $lama = collect([$s['fitrah']['lama'], $s['maal']['lama']])->filter(fn ($v) => $v !== null);
    $maksLama = max(1, (float) $lama->max());
@endphp

<div class="baris kpi">
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'beras'])
        <small>Beras sampai di panti</small>
        <strong>{{ $s['fitrah']['kg'] > 0 ? $persen($s['fitrah']['kg_tersalur'], $s['fitrah']['kg']).'%' : '–' }}</strong>
        <span>{{ $beras($s['fitrah']['kg_tersalur']) }} dari {{ $beras($s['fitrah']['kg']) }}</span>
        <div class="meter"><i style="width:{{ $persen($s['fitrah']['kg_tersalur'], $s['fitrah']['kg']) }}%"></i></div>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'uang', 'emas' => true])
        <small>Maal sampai di panti</small>
        <strong>{{ $s['maal']['rp'] > 0 ? $persen($s['maal']['rp_tersalur'], $s['maal']['rp']).'%' : '–' }}</strong>
        <span>{{ $rupiah($s['maal']['rp_tersalur']) }} dari {{ $rupiah($s['maal']['rp']) }}</span>
        <div class="meter emas"><i style="width:{{ $persen($s['maal']['rp_tersalur'], $s['maal']['rp']) }}%"></i></div>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'waktu'])
        <small>Lama sampai ke panti</small>
        <strong>{{ $lama->isNotEmpty() ? $angka($lama->avg(), 1).' hari' : '–' }}</strong>
        <span>rata-rata sejak dibayar</span>
    </div>
    <div class="kartu">
        @include('analitik._ikon', ['n' => 'antre', 'emas' => true])
        <small>Belum sampai</small>
        <strong>{{ $angka($menunggu) }}</strong>
        <span>transaksi masih diproses</span>
    </div>
</div>

<section class="kartu" data-tampil="{{ $tampil }}">
    <div class="kartu-kepala">
        <h2>Zakat masuk per {{ strtolower(\App\Support\OlapDw::BUTIR[$f['per']]) }}</h2>
        <div class="kartu-kendali">@include('analitik._saklar')@include('analitik._per')</div>
    </div>
    <div class="hanya-fitrah">@include('analitik._kolom', ['item' => $seri('kg'), 'format' => $beras, 'emas' => false])</div>
    <div class="hanya-maal">@include('analitik._kolom', ['item' => $seri('rp'), 'format' => $rupiah, 'emas' => true])</div>
</section>

<div class="baris dua">
    <section class="kartu">
        <div class="kartu-kepala"><div><h2>Sampai di tahap mana</h2><p>Jumlah transaksi</p></div></div>
        @php($maks = max(array_merge([1], array_values($s['status']))))
        <div class="hbar">
            @php($i = 0)
            @forelse ($s['status'] as $kode => $jumlah)
                <span class="nm">{{ $statusNama[$kode] ?? ucfirst(str_replace('_', ' ', $kode)) }}</span>
                <span class="jl"><i @class(['emas' => $kode !== 'selesai']) style="width:{{ round($jumlah / $maks * 100, 1) }}%;--i:{{ $i++ }}"></i></span>
                <span class="ang">{{ $angka($jumlah) }}</span>
            @empty
                <p class="kosong">Belum ada transaksi.</p>
            @endforelse
        </div>
    </section>
    <section class="kartu">
        <div class="kartu-kepala"><div><h2>Berapa hari sampai ke panti</h2><p>Rata-rata per jenis zakat</p></div></div>
        @if ($lama->isNotEmpty())
            <div class="hbar">
                @foreach (['fitrah' => 'Beras fitrah', 'maal' => 'Zakat maal'] as $jenis => $nama)
                    <span class="nm">{{ $nama }}</span>
                    <span class="jl"><i @class(['emas' => $jenis === 'maal']) style="width:{{ $s[$jenis]['lama'] !== null ? round($s[$jenis]['lama'] / $maksLama * 100, 1) : 0 }}%;--i:{{ $loop->index }}"></i></span>
                    <span class="ang">{{ $s[$jenis]['lama'] !== null ? $angka($s[$jenis]['lama'], 1).' hari' : '–' }}</span>
                @endforeach
            </div>
        @else
            <p class="kosong">Belum ada zakat yang sampai di panti.</p>
        @endif
    </section>
</div>
