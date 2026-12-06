@props([
    'data' => [],
    'printable' => true,
    'area' => 'sep',
])

{{-- Lembar SEP A5 landscape. $data berasal dari App\Services\SepPrintService::format() --}}
<div @if ($printable) data-area="print" data-printable="{{ $area }}" data-page-type="sep" @endif
    {{ $attributes->class(['hidden print:block print:absolute print:top-0 print:left-0' => $printable]) }}>
    <div class="sep-sheet">
        <img class="sep-logo" src="{{ Vite::image('logo-bpjs.webp') }}" alt="BPJS Kesehatan">

        <div class="sep-head">
            <div class="sep-title">{{ $data['title'] }}</div>
            <div class="sep-hospital">{{ $data['hospital'] }}</div>
        </div>

        <img class="sep-barcode" src="{{ $data['barcode'] }}" alt="Barcode SEP">

        <div class="sep-block sep-left">
            @foreach ($data['left'] as [$label, $value])
                <div class="sep-row"><span class="sep-label">{{ $label }}</span><span
                        class="sep-value">{{ $value }}</span></div>
            @endforeach
        </div>

        <div class="sep-block sep-note">
            <div class="sep-row"><span class="sep-label">{{ $data['note'][0] }}</span><span
                    class="sep-value">{{ $data['note'][1] }}</span></div>
        </div>

        <div class="sep-block sep-right">
            @foreach ($data['right'] as [$label, $value])
                <div class="sep-row"><span class="sep-label">{{ $label }}</span><span
                        class="sep-value">{{ $value }}</span></div>
            @endforeach
            <div class="sep-row"><span class="sep-label">{{ $data['visitPurpose'][0] }}</span><span
                    class="sep-value sep-small">{{ $data['visitPurpose'][1] }}</span></div>
        </div>

        <div class="sep-block sep-right-bottom">
            @foreach ($data['rightBottom'] as [$label, $value])
                <div class="sep-row"><span class="sep-label">{{ $label }}</span><span
                        class="sep-value">{{ $value }}</span></div>
            @endforeach
        </div>

        <div class="sep-footer">
            <div>*Saya Menyetujui BPJS Kesehatan menggunakan informasi Medis Pasien jika diperlukan.</div>
            <div>*SEP bukan sebagai bukti penjaminan peserta</div>
            <div>Cetakan ke {{ $data['printCount'] }} &nbsp; {{ $data['printedAt'] }}</div>
        </div>

        <div class="sep-sign">
            <div class="sep-sign-title">Pasien/Keluarga Pasien</div>
            @if ($data['qr'])
                <img class="sep-qr" src="{{ $data['qr'] }}" alt="QR tanda tangan elektronik">
            @endif
            <div class="sep-sign-name">{{ $data['patientName'] }}</div>
        </div>
    </div>
</div>
