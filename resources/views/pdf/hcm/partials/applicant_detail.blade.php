{{--
    Isi berkas pelamar dari HcmJobApplicant::detailSections() + riwayat wawancara.
    Dipakai PDF profil pelamar dan PDF laporan per loker. Parameter: $applicant, $profile.
--}}
@foreach($applicant->detailSections() as $title => $fields)
<div style="page-break-inside: avoid;">
<div class="section-heading">{{ $title }}</div>
@if($fields)
<table class="kv-table">
    @php
        $wide = array_filter($fields, fn ($f) => $f[2] ?? false);
        $pairs = array_chunk(array_filter($fields, fn ($f) => ! ($f[2] ?? false)), 2);
    @endphp
    @foreach($pairs as $pair)
    <tr>
        @foreach($pair as [$label, $value])
        <td class="lb">{{ $label }}</td><td class="vl">{{ filled($value) ? $value : '-' }}</td>
        @endforeach
        @if(count($pair) === 1)<td class="lb"></td><td class="vl"></td>@endif
    </tr>
    @endforeach
    @foreach($wide as [$label, $value])
    <tr><td class="lb">{{ $label }}</td><td class="vl" colspan="3">{!! filled($value) ? nl2br(e($value)) : '-' !!}</td></tr>
    @endforeach
</table>
@else
<div class="empty">Belum diisi.</div>
@endif
</div>
@endforeach

<div class="section-heading" style="page-break-after: avoid;">Riwayat Wawancara</div>
@forelse($applicant->interviews as $iv)
<table class="data-table" style="page-break-inside: avoid; margin-bottom: 5px;">
    <thead>
        <tr>
            <th style="width: 13%;">Tanggal</th>
            <th style="width: 21%;">Tahap</th>
            <th style="width: 21%;">Pewawancara</th>
            <th style="width: 17%;">Hasil</th>
            <th style="width: 12%;">Keputusan</th>
            <th>Offering</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $iv->interview_date?->isoFormat('D MMM Y') ?? '-' }}</td>
            <td>{{ $iv->interview_round ?: '-' }}</td>
            <td>{{ $iv->interviewer_name ?: ($iv->creator?->name ?? '-') }}</td>
            <td><strong>{{ $iv->interview_result ?: '-' }}</strong></td>
            <td>{{ $iv->interview_decision ?: '-' }}</td>
            <td>{{ $iv->offering_status ?: '-' }}</td>
        </tr>
        <tr>
            <td colspan="6">{!! collect([
                'Catatan' => $iv->offering_notes,
                'Pengalaman' => $iv->last_experience,
                'Keahlian' => $iv->core_skills,
                'Kegiatan saat ini' => $iv->daily_activity,
                'Ekspektasi gaji' => $iv->salary_expectation > 0 ? 'Rp ' . number_format((float) $iv->salary_expectation, 0, ',', '.') : null,
            ])->filter()->map(fn ($value, $label) => '<strong>' . $label . ':</strong> ' . e($value))->implode('<br>') ?: 'Tidak ada catatan.' !!}</td>
        </tr>
    </tbody>
</table>
@empty
<div class="empty">Belum ada sesi wawancara tercatat.</div>
@endforelse
