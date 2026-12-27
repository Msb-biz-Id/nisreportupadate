@php \Carbon\Carbon::setLocale('id'); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} – {{ $number }}</title>
    <style>
        @include('pdf.hcm.partials.base', ['profile' => $profile])
        body { font-size: 10.5pt; line-height: 1.3; }
        .judul { text-align: center; margin: 8px 0 12px 0; }
        .judul .t { font-size: 13pt; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.6px; }
        .judul .n { font-size: 10pt; margin-top: 3px; }
        .isi p { margin: 0 0 9px 0; text-align: justify; }
        .isi h2, .isi h3, .isi h4 { font-size: 10.5pt; font-weight: 700; text-align: center; margin: 12px 0 6px 0; color: #0f172a; page-break-after: avoid; }
        .isi ol, .isi ul { margin: 0 0 9px 0; padding-left: 22px; }
        .isi li { margin-bottom: 4px; text-align: justify; }
        .isi blockquote { margin: 0 0 9px 0; padding: 7px 12px; background: #f8fafc; border-left: 3px solid #cbd5e1; }
        .isi table { width: 100%; border-collapse: collapse; margin: 2px 0 10px 0; }
        .isi td, .isi th { padding: 3px 5px; vertical-align: top; border: 0.8px solid #cbd5e1; }
        .isi table.kv { margin-left: 14px; width: 97%; }
        .isi table.kv td { padding: 1px 4px; border: none; }
        .isi table.kv .lb { width: 155px; }
        .isi table.kv .cl { width: 12px; }
        .ttd { width: 100%; border-collapse: collapse; margin-top: 12px; page-break-inside: avoid; }
        .ttd td { width: 50%; vertical-align: top; text-align: center; font-size: 10.5pt; }
        .ttd .ruang { height: 72px; position: relative; }
        .ttd .nama { font-weight: 700; text-decoration: underline; }
        .cap { position: fixed; top: 38%; left: 0; right: 0; text-align: center; font-size: 74pt; font-weight: 700; color: #b91c1c; opacity: 0.10; transform: rotate(-28deg); letter-spacing: 8px; }
    </style>
</head>
<body>
@include('pdf.hcm.partials.footer', ['profile' => $profile])
@if($watermark)<div class="cap">{{ $watermark }}</div>@endif

@include('pdf.hcm.partials.kop', ['profile' => $profile])

<div class="judul">
    <div class="t">{{ $title }}</div>
    <div class="n">Nomor: {{ $number }}</div>
</div>

@php
    // Tanda tangan tidak boleh sendirian di halaman baru: bagian penutup surat ikut dibawa bersamanya.
    $split = strrpos($body, '<h3');
    if ($split === false || strlen($body) - $split > 900) {
        $split = strrpos($body, '<p');
    }
    // Hanya pecah di antara blok utama, bukan di dalam daftar/tabel/kutipan.
    $before = $split ? substr($body, 0, $split) : '';
    foreach (['ol', 'ul', 'table', 'blockquote'] as $tag) {
        if (preg_match_all("/<{$tag}[\\s>]/", $before) !== substr_count($before, "</{$tag}>")) {
            $split = 0;
        }
    }
    $split = (int) $split;
@endphp
<div class="isi">{!! substr($body, 0, $split) !!}</div>
<div style="{{ $split ? 'page-break-inside: avoid;' : '' }}">
<div class="isi">{!! substr($body, $split) !!}</div>

@php
    $showSig = $profile['show_signature_on_pdf'] && !empty($profile['signature_base64']) && !$watermark;
    $showStamp = $profile['show_stamp_on_pdf'] && !empty($profile['stamp_base64']) && !$watermark;
    $both = $layout === 'both';
@endphp
<table class="ttd">
    <tr>
        <td>
            @if($both)
                <div>&nbsp;</div>
                <div>Karyawan,</div>
                <div class="ruang"></div>
                <div class="nama">{{ $employeeName }}</div>
                <div>{{ $employeePosition }}</div>
            @elseif($qr)
                <div style="text-align: left; padding-top: 22px;">
                    <img src="data:image/svg+xml;base64,{{ $qr }}" style="width: 62px; height: 62px;" alt="QR">
                    <div style="font-size: 7pt; color: #64748b; margin-top: 3px;">Pindai untuk memeriksa keaslian surat</div>
                </div>
            @endif
        </td>
        <td>
            <div>{{ $profile['company_city'] }}, {{ $date->copy()->locale('id')->isoFormat('D MMMM Y') }}</div>
            <div>{{ $profile['company_name'] }},</div>
            <div class="ruang">
                @if($showStamp)<img src="{{ $profile['stamp_base64'] }}" style="position: absolute; left: 34px; top: 2px; width: 74px; height: 74px; opacity: 0.85;" alt="">@endif
                @if($showSig)<img src="{{ $profile['signature_base64'] }}" style="max-width: 150px; max-height: 70px; margin-top: 4px;" alt="">@endif
            </div>
            <div class="nama">{{ $profile['signer_name'] ?: '( ........................................ )' }}</div>
            <div>{{ $profile['signer_role'] }}</div>
            @if(!empty($profile['signer_nik']))<div style="font-size: 8.5pt; color: #475569;">NIK. {{ $profile['signer_nik'] }}</div>@endif
        </td>
    </tr>
</table>
</div>
@if($both && $qr)
    <div style="margin-top: 12px; font-size: 7pt; color: #64748b;">
        <img src="data:image/svg+xml;base64,{{ $qr }}" style="width: 46px; height: 46px; vertical-align: middle;" alt="QR">
        <span style="padding-left: 6px;">Pindai untuk memeriksa keaslian surat</span>
    </div>
@endif
</body>
</html>
