{{-- Saklar Fitrah | Maal untuk satu kartu. Tidak tampil bila jenis zakat sudah dipilih di filter. --}}
@if (empty($f['jenis']))
    <div class="seg" role="group" aria-label="Jenis zakat"><span class="ind"></span>
        <button type="button" data-pilih="fitrah" aria-pressed="{{ $tampil === 'fitrah' ? 'true' : 'false' }}">Fitrah (kg)</button>
        <button type="button" data-pilih="maal" aria-pressed="{{ $tampil === 'maal' ? 'true' : 'false' }}">Maal (Rp)</button>
    </div>
@endif
