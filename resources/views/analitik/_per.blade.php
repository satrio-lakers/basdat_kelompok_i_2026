{{-- Butir waktu grafik: roll-up / drill-down tanpa mengubah rentang. --}}
<div class="seg" role="group" aria-label="Tampilkan per"><span class="ind"></span>
    @foreach (\App\Support\OlapDw::BUTIR as $kode => $nama)
        <a href="{{ $ke(['per' => $kode]) }}" @if ($f['per'] === $kode) aria-current="true" @endif>{{ $nama }}</a>
    @endforeach
</div>
