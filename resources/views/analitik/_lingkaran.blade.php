{{-- Diagram lingkaran: berapa kabupaten/kota yang sudah menerima zakat. $cakupan = ['total','menerima',...], $ukuran px. --}}
@php
    $total = max(1, $cakupan['total']);
    $belum = $cakupan['total'] - $cakupan['menerima'];
    $potong = [
        [$cakupan['menerima'], '#325c1c', 'kabupaten/kota sudah menerima zakat'],
        [$belum, '#d8d3c3', 'kabupaten/kota belum menerima'],
    ];
    $mulai = 25; // mulai dari jam 12
    $persen = (int) round($cakupan['menerima'] / $total * 100);
@endphp
<div class="lingkaran">
    <svg viewBox="0 0 42 42" width="{{ $ukuran ?? 150 }}" height="{{ $ukuran ?? 150 }}" role="img" aria-label="{{ $persen }}% kabupaten/kota sudah menerima zakat">
        <circle cx="21" cy="21" r="15.915" fill="none" stroke="#f1efe6" stroke-width="6"/>
        @foreach ($potong as [$jumlah, $warna])
            @php $bagian = $jumlah / $total * 100; @endphp
            @if ($bagian > 0)
                <circle cx="21" cy="21" r="15.915" fill="none" stroke="{{ $warna }}" stroke-width="6"
                        stroke-dasharray="{{ round($bagian, 3) }} {{ round(100 - $bagian, 3) }}" stroke-dashoffset="{{ round($mulai, 3) }}"/>
                @php $mulai -= $bagian; @endphp
            @endif
        @endforeach
        <text x="21" y="21.5" text-anchor="middle" class="lingkaran-angka">{{ $persen }}%</text>
        <text x="21" y="26.5" text-anchor="middle" class="lingkaran-label">terjamah</text>
    </svg>
    <ul class="lingkaran-ket">
        @foreach ($potong as [$jumlah, $warna, $teks])
            <li><i style="background:{{ $warna }}"></i><b>{{ number_format($jumlah, 0, ',', '.') }}</b> {{ $teks }}</li>
        @endforeach
        <li class="redup">dari {{ number_format($cakupan['total'], 0, ',', '.') }} kabupaten/kota</li>
    </ul>
</div>
