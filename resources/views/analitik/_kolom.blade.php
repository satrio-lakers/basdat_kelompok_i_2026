{{-- Grafik kolom per periode. $item: list [label, turun, nilai]; $format: fn(float): string; $emas: warna maal. Klik kolom = drill-down. --}}
@php
    $maks = max(array_merge([0], array_column($item, 'nilai')));
    $langkah = (int) max(1, ceil(count($item) / 14)); // label sumbu tidak boleh berdesakan
@endphp
@if ($maks <= 0)
    <p class="kosong">Tidak ada data untuk filter ini.</p>
@else
    <div class="kolom">
        <div class="kolom-garis"><span><b>{{ $format($maks) }}</b></span><span><b>{{ $format($maks / 2) }}</b></span><span><b>0</b></span></div>
        @foreach ($item as $i => $r)
            @php
                $h = round($r['nilai'] / $maks * 100, 2).'%';
                $kelas = ['kol', 'emas' => $emas ?? false, 'tanpa-label' => $i % $langkah !== 0];
            @endphp
            @if ($r['turun'])
                <a href="{{ $ke($r['turun']) }}" @class($kelas) style="--h:{{ $h }};--i:{{ $i }}" data-tip="{{ $r['label'] }}: {{ $format($r['nilai']) }} · klik untuk rincian" aria-label="{{ $r['label'] }}: {{ $format($r['nilai']) }}, buka rincian"><i></i><em>{{ $r['label'] }}</em></a>
            @else
                <span @class($kelas) style="--h:{{ $h }};--i:{{ $i }}" data-tip="{{ $r['label'] }}: {{ $format($r['nilai']) }}"><i></i><em>{{ $r['label'] }}</em></span>
            @endif
        @endforeach
    </div>
@endif
