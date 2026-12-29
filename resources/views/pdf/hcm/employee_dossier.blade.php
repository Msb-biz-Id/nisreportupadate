{{--
    BUKU RIWAYAT / PROFIL KARYAWAN
    Gaya minimalis: tanpa ikon, badge, dan kotak warna. Hierarki hanya dari ukuran huruf, tebal, dan garis tipis.
--}}
@php
    use Carbon\Carbon;

    $p          = $profile ?? \App\Services\HcmPdfHelper::getProfileData($employee);
    $isIntern   = $employee->is_intern;
    $isActive   = $employee->is_active ?? true;
    $docTitle   = $isIntern ? 'Profil Peserta Magang' : 'Profil Karyawan';
    $docCode    = ($isIntern ? 'PKL' : 'EMP') . '/' . $employee->employee_code . '/' . now()->format('Y');
    $verifyCode = strtoupper(substr(hash('sha256', $employee->employee_code . '|' . $employee->id), 0, 12));

    $rp     = fn ($n) => 'Rp ' . number_format((float) ($n ?? 0), 0, ',', '.');
    $signed = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '-' : '')) . $rp(abs($n));
    $fdate  = fn ($d, $f = 'D MMMM Y') => $d ? Carbon::parse($d)->isoFormat($f) : '-';

    $joinDate  = $employee->original_join_date ?: $employee->join_date;
    $birthDate = $employee->birth_date ? Carbon::parse($employee->birth_date) : null;

    // Daftar data dua kolom: [label, nilai]
    $fields = function (array $items) {
        $html = '<table class="fields">';
        foreach (array_chunk($items, 2) as $pair) {
            $html .= '<tr>';
            foreach ([0, 1] as $i) {
                $item  = $pair[$i] ?? null;
                $value = $item[1] ?? null;
                $html .= '<td class="label">' . e($item[0] ?? '') . '</td><td class="value' . ($i === 0 ? ' first' : '') . '">'
                    . ($item ? e($value === null || $value === '' ? '-' : $value) : '') . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</table>';
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>{{ $docTitle }} - {{ $employee->name }}</title>
<style>
    @include('pdf.hcm.partials.base', ['profile' => $p, 'orientation' => 'portrait'])
    body { font-size: 8pt; line-height: 1.3; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; }

    .doc-line { margin-bottom: 16px; font-size: 7.5pt; color: #64748b; }
    .doc-line .title { font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 1px; }

    .hero { margin-bottom: 16px; }
    .hero .photo { width: 98px; padding-right: 18px; }
    .hero .photo img { width: 96px; height: 128px; }
    .name { font-size: 17pt; font-weight: 700; line-height: 1.15; }
    .role { font-size: 9pt; color: #475569; margin-top: 3px; }
    .facts { margin-top: 14px; border-top: 0.8px solid #cbd5e1; }
    .facts td { padding: 8px 10px 0 0; width: 25%; font-weight: 600; }
    .k { font-size: 7pt; font-weight: 400; color: #64748b; margin-bottom: 2px; }

    .section { margin-bottom: 14px; page-break-inside: avoid; }
    h2 { font-size: 9pt; font-weight: 700; color: #0f172a; padding-bottom: 5px; border-bottom: 0.8px solid #0f172a; }
    h2 span { font-size: 7.5pt; font-weight: 400; color: #64748b; }

    .fields { table-layout: fixed; }
    .fields td { padding: 3.5px 0; border-bottom: 0.6px solid #e2e8f0; word-wrap: break-word; }
    .fields .label { width: 17%; color: #64748b; padding-right: 8px; }
    .fields .value { width: 33%; }
    .fields .first { padding-right: 18px; }
    .fields .wide { width: 83%; }

    .figures td { width: 33.33%; padding: 6px 10px 6px 0; border-bottom: 0.6px solid #e2e8f0; }
    .figures .v { font-size: 11pt; font-weight: 700; white-space: nowrap; }

    .list thead { display: table-header-group; }
    .list tr { page-break-inside: avoid; }
    .list th { font-size: 7pt; font-weight: 400; color: #64748b; padding: 6px 8px 5px 0; border-bottom: 0.6px solid #cbd5e1; }
    .list td { padding: 3px 8px 3px 0; border-bottom: 0.6px solid #e2e8f0; }
    .list .c { text-align: center; padding-right: 0; }
    .list .r { text-align: right; padding-right: 14px; white-space: nowrap; }
    .list .sum td { font-weight: 700; border-bottom: none; }
    .nowrap { white-space: nowrap; }
    .text { padding-top: 7px; }

    .sign { margin-top: 20px; page-break-inside: avoid; }
    .sign td { width: 50%; text-align: center; }
    .sign .space { height: 62px; position: relative; }
    .sign .line { width: 200px; margin: 0 auto; border-top: 0.8px solid #0f172a; padding-top: 4px; font-weight: 700; }
    .sign .sub { font-size: 7pt; color: #64748b; margin-top: 1px; }
</style>
</head>
<body>
@include('pdf.hcm.partials.footer', ['profile' => $p, 'docRef' => 'Ref ' . $verifyCode])
@include('pdf.hcm.partials.kop', ['profile' => $p])

<table class="doc-line">
    <tr>
        <td class="title">{{ $docTitle }}</td>
        <td style="text-align: right;">{{ $docCode }}</td>
    </tr>
</table>

<table class="hero">
    <tr>
        @if($employee->photo_base64)
            <td class="photo"><img src="{{ $employee->photo_base64 }}" alt="{{ $employee->name }}"></td>
        @endif
        <td>
            <div class="name">{{ $employee->name }}</div>
            <div class="role">
                {{ implode(', ', array_filter([$employee->position ?: ($isIntern ? 'Peserta Magang' : 'Karyawan'), $employee->department])) }}
            </div>
            <table class="facts">
                <tr>
                    <td><div class="k">{{ $isIntern ? 'ID Peserta' : 'ID Karyawan' }}</div>{{ $employee->employee_code ?: '-' }}</td>
                    <td><div class="k">Keaktifan</div>{{ $isActive ? 'Aktif' : 'Nonaktif' }}</td>
                    <td><div class="k">Tanggal Masuk</div>{{ $fdate($joinDate) }}</td>
                    <td><div class="k">Masa Kerja</div>{{ $employee->tenure_text ?: '-' }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<div class="section">
    <h2>Data Pribadi</h2>
    {!! $fields([
        ['No. KTP / NIK', $employee->nik_ktp],
        ['Nama Panggilan', $employee->nickname],
        ['Jenis Kelamin', $employee->gender],
        ['Tempat, Tgl Lahir', implode(', ', array_filter([$employee->birth_place, $birthDate ? $fdate($birthDate) . ' (' . $birthDate->age . ' tahun)' : null]))],
        ['Status Pernikahan', $employee->marital_status],
        ['Agama', $employee->religion],
        ['Pendidikan', $employee->education],
        ['Ukuran Seragam', $employee->shirt_size],
        ['No. Telepon', $employee->phone_number],
        ['Email', $employee->email],
    ]) !!}
</div>

<div class="section">
    <h2>Alamat Domisili</h2>
    {!! $fields($employee->address_details) !!}
</div>

@if($employee->social_media)
<div class="section">
    <h2>Media Sosial</h2>
    {!! $fields(\App\Support\HcmSocialMedia::details($employee->social_media)) !!}
</div>
@endif

<div class="section">
    <h2>Kepegawaian</h2>
    {!! $fields([
        ['Badan Usaha', $employee->legal_entity ?: $p['company_name']],
        ['Status Kerja', $employee->employment_status ?: ($isIntern ? 'Magang' : null)],
        ['Departemen', $employee->department],
        ['Divisi', $employee->division],
        ['Jabatan', $employee->position],
        ['Job Level', $employee->job_level],
    ]) !!}
</div>

<div class="section">
    <h2>Rekening dan Jaminan Sosial</h2>
    {!! $fields([
        ['Bank', $employee->bank_name],
        ['BPJS Kesehatan', $employee->bpjs_kesehatan_no],
        ['No. Rekening', $employee->bank_account_no],
        ['BPJS TK', $employee->bpjs_ketenagakerjaan_no],
    ]) !!}
</div>

@if($isIntern && $employee->intern)
@php $intern = $employee->intern; @endphp
<div class="section">
    <h2>Institusi dan Pembimbing</h2>
    {!! $fields([
        ['Sekolah / Kampus', $intern->school_name],
        ['NIS / NIM', $intern->nis],
        ['Kelas, Jurusan', implode(', ', array_filter([$intern->class, $intern->major]))],
        ['Durasi PKL', $intern->duration_text],
        ['Periode PKL', $fdate($intern->start_date, 'D MMM Y') . ' s.d. ' . $fdate($intern->end_date, 'D MMM Y')],
        ['Pembimbing', implode(', ', array_filter([$intern->mentor_teacher_name, $intern->mentor_teacher_phone]))],
    ]) !!}
</div>
@endif

@if($employee->contracts->isNotEmpty())
<div class="section">
    <h2>Riwayat Kontrak</h2>
    <table class="list">
        <thead>
            <tr>
                <th style="width: 24%;">No. Kontrak</th>
                <th style="width: 14%;">Mulai</th>
                <th style="width: 14%;">Berakhir</th>
                <th style="width: 12%;">Durasi</th>
                <th style="width: 18%;">Status</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($employee->contracts as $contract)
                <tr>
                    <td>{{ $contract->contract_number ?: '-' }}</td>
                    <td class="nowrap">{{ $fdate($contract->start_date, 'D MMM Y') }}</td>
                    <td class="nowrap">{{ $contract->end_date ? $fdate($contract->end_date, 'D MMM Y') : 'Tanpa batas' }}</td>
                    <td>{{ $contract->duration_text ?: ($contract->start_date && $contract->end_date ? Carbon::parse($contract->start_date)->diffForHumans(Carbon::parse($contract->end_date), true) : '-') }}</td>
                    <td>{{ $contract->review_status ?: ($contract->employment_status ?: '-') }}</td>
                    <td>{{ $contract->notes ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

@if($employee->compensation)
@php
    $comp       = $employee->compensation;
    $initial    = (float) ($comp->initial_salary ?? 0);
    $current    = (float) ($comp->current_salary ?? 0);
    $increments = array_filter([$comp->increment_1_amount, $comp->increment_2_amount, $comp->increment_3_amount], fn ($v) => $v !== null);
@endphp
<div class="section">
    <h2>Kompensasi</h2>
    <table class="figures">
        <tr>
            <td><div class="k">Gaji Awal Masuk</div><div class="v">{{ $rp($initial) }}</div></td>
            <td><div class="k">Gaji Berjalan</div><div class="v">{{ $rp($current) }}</div></td>
            <td><div class="k">Total Kenaikan{{ $initial > 0 ? ' (' . str_replace('.', ',', (string) round(($current - $initial) / $initial * 100, 1)) . '%)' : '' }}</div><div class="v">{{ $signed($current - $initial) }}</div></td>
        </tr>
    </table>
    {!! $fields([
        ['Status Upah', $comp->salary_status],
        ['Jumlah Kenaikan', ($comp->salary_increment_count ?? count($increments)) . ' kali' . ($comp->evaluation_cycle_months ? ', evaluasi tiap ' . $comp->evaluation_cycle_months . ' bulan' : '')],
    ]) !!}
    @if($employee->compensationHistories->isNotEmpty())
        <table class="list">
            <thead>
                <tr>
                    <th style="width: 17%;">Tanggal Efektif</th>
                    <th class="r" style="width: 17%;">Gaji Sebelum</th>
                    <th class="r" style="width: 17%;">Gaji Baru</th>
                    <th class="r" style="width: 17%;">Selisih</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($employee->compensationHistories as $hist)
                    @php $diff = $hist->increment_amount !== null ? (float) $hist->increment_amount : (float) $hist->new_salary - (float) $hist->previous_salary; @endphp
                    <tr>
                        <td class="nowrap">{{ $fdate($hist->effective_date, 'D MMM Y') }}</td>
                        <td class="r">{{ $rp($hist->previous_salary) }}</td>
                        <td class="r">{{ $rp($hist->new_salary) }}</td>
                        <td class="r">{{ $signed($diff) }}</td>
                        <td>{{ $hist->reason ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif($increments)
        <table class="fields">
            <tr><td class="label">Nominal Kenaikan</td><td class="wide">{{ collect($increments)->map(fn ($v) => $rp($v))->implode(', ') }}</td></tr>
        </table>
    @endif
</div>
@endif

@if($attendance)
@php
    $att    = \App\Services\HcmAttendanceYearService::class;
    $totals = $attendance['totals'];
@endphp
<div class="section">
    <h2>Presensi 1 Tahun <span>&nbsp; {{ $fdate($attendance['start'], 'D MMM Y') }} s.d. {{ $fdate($attendance['end'], 'D MMM Y') }}</span></h2>
    <table class="figures">
        <tr>
            <td><div class="k">Tingkat Kehadiran</div><div class="v">{{ $att::rate($totals) }}</div></td>
            <td><div class="k">Masuk / Hari Kerja</div><div class="v">{{ $att::present($totals) }} / {{ $att::workDays($totals) }} hari</div></td>
            <td><div class="k">Alpha</div><div class="v">{{ $totals['Alpha'] }} hari</div></td>
        </tr>
    </table>
    <table class="list">
        <thead>
            <tr>
                <th style="width: 19%;">Bulan</th>
                @foreach($att::LABELS as $label)<th class="c" style="width: 8.8%;">{{ $label }}</th>@endforeach
                <th class="c">Kehadiran</th>
            </tr>
        </thead>
        <tbody>
            @foreach($attendance['months'] as $month => $row)
                <tr>
                    <td>{{ $fdate($month . '-01', 'MMMM Y') }}</td>
                    @foreach($att::LABELS as $label)<td class="c">{{ $row[$label] ?? '-' }}</td>@endforeach
                    <td class="c">{{ $att::rate($row) }}</td>
                </tr>
            @endforeach
            <tr class="sum">
                <td>Total</td>
                @foreach($totals as $total)<td class="c">{{ $total }}</td>@endforeach
                <td class="c">{{ $att::rate($totals) }}</td>
            </tr>
        </tbody>
    </table>
</div>
@endif

@if($employee->onboarding)
@php $ob = $employee->onboarding; @endphp
<div class="section">
    <h2>Onboarding <span>&nbsp; {{ $ob->isComplete() ? 'Selesai' : 'Dalam proses' }}</span></h2>
    {!! $fields([
        ['Posisi Awal', $ob->position ?: $employee->position],
        ['Tanggal Masuk', $fdate($ob->join_date)],
        ['Departemen', $ob->department ?: $employee->department],
        ['Disetujui', $ob->approved_date ? $fdate($ob->approved_date) : 'Belum'],
        ...collect(\App\Models\Hcm\HcmOnboarding::CHECKLIST)
            ->map(fn ($label, $key) => [$label, ! empty(($ob->status_checklist ?? [])[$key]) ? 'Lengkap' : 'Belum lengkap'])->values()->all(),
    ]) !!}
</div>
@endif

@if($ofb = $employee->offboarding)
<div class="section">
    <h2>Offboarding</h2>
    {!! $fields([
        ['Posisi Terakhir', $ofb->position ?: $employee->position],
        ['Tanggal Keluar', $fdate($ofb->exit_date)],
        ['Alasan Keluar', $ofb->exit_reason],
        ['Notice Period', $ofb->notice_compliance],
        ['Hak Karyawan', $ofb->rights_status],
        ['Aset dan Paklaring', $ofb->asset_clearance],
        ['Clearance', $ofb->clearance_status ?: 'Pending'],
    ]) !!}
    @if($ofb->offboarding_notes)
        <table class="fields">
            <tr><td class="label">Catatan</td><td class="wide">{!! nl2br(e($ofb->offboarding_notes)) !!}</td></tr>
        </table>
    @endif
</div>
@elseif(! $isActive)
<div class="section">
    <h2>Offboarding</h2>
    <div class="text">Karyawan sudah nonaktif, tetapi data offboarding belum diisi.</div>
</div>
@endif

@if($employee->notes)
<div class="section">
    <h2>Catatan</h2>
    <div class="text">{!! nl2br(e($employee->notes)) !!}</div>
</div>
@endif

<table class="sign">
    <tr>
        <td>
            <div>&nbsp;</div>
            <div>Mengetahui,</div>
            <div class="space"></div>
            <div class="line">&nbsp;</div>
            <div class="sub">Kepala Departemen {{ $employee->department }}</div>
        </td>
        <td>
            <div>{{ $p['company_city'] }}, {{ now()->isoFormat('D MMMM Y') }}</div>
            <div>Diterbitkan oleh,</div>
            <div class="space">
                @if($p['show_stamp_on_pdf'] && ! empty($p['stamp_base64']))
                    <img src="{{ $p['stamp_base64'] }}" alt="Stempel" style="position: absolute; left: 60px; top: 3px; width: 56px; height: 56px; opacity: 0.85;">
                @endif
                @if($p['show_signature_on_pdf'] && ! empty($p['signature_base64']))
                    <img src="{{ $p['signature_base64'] }}" alt="Tanda tangan" style="position: absolute; left: 100px; top: 4px; max-width: 130px; max-height: 54px;">
                @endif
            </div>
            <div class="line">{!! $p['signer_name'] ? e($p['signer_name']) : '&nbsp;' !!}</div>
            <div class="sub">{{ $p['signer_role'] }}{{ $p['signer_nik'] ? ', NIK ' . $p['signer_nik'] : '' }}</div>
        </td>
    </tr>
</table>
</body>
</html>
