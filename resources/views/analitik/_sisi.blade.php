{{-- Sidebar dashboard analitik. $aktif = kunci tab yang disorot. --}}
@php
    $ikon = [
        'ringkasan' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'penyaluran' => '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'pemerataan' => '<path d="M9 4 3 6.5v13L9 17l6 2.5 6-2.5v-13L15 6.5 9 4z"/><path d="M9 4v13M15 6.5v13"/>',
        'muzakki' => '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.6-3 2.8-4.6 5.5-4.6s4.9 1.6 5.5 4.6"/><circle cx="17" cy="9" r="2.4"/><path d="M15.8 14.6c2.3.1 4 1.5 4.6 4.1"/>',
        'pembayaran' => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>',
    ];
@endphp
<aside class="sisi">
    <a class="merek" href="{{ url('/') }}" title="Ke beranda Portal Zakat">
        <span class="merek-logo" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c3 3.5 5 6.4 5 9.2A5 5 0 0 1 7 12.2C7 9.4 9 6.5 12 3z"/><path d="M12 21v-6"/></svg>
        </span>
        Portal Zakat
    </a>
    <nav class="sisi-nav" aria-label="Bagian analitik">
        <small>Analitik</small>
        @foreach (\App\Http\Controllers\AnalitikController::TAB as $kunci => $nama)
            <a href="{{ isset($ke) ? $ke(['tab' => $kunci, 'pivot' => null, 'wil' => null, 'kanal' => null]) : route('analitik.index', $kunci === 'ringkasan' ? [] : ['tab' => $kunci]) }}" @if ($kunci === $aktif) aria-current="page" @endif>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikon[$kunci] !!}</svg>
                {{ $nama }}
            </a>
        @endforeach
    </nav>
    <a class="sisi-kembali" href="{{ route('home') }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        Kembali ke dashboard
    </a>
</aside>
