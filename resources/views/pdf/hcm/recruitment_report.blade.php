@php
    $p = $profile ?? \App\Services\HcmPdfHelper::getProfileData();
    $title = $selectedJob ? 'Laporan Rekrutmen - ' . $selectedJob->title : 'Laporan Performa Rekrutmen Terpadu';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>{{ $title }}</title>
<style>
    @include('pdf.hcm.partials.base', ['profile' => $profile, 'orientation' => 'landscape'])
  body { font-family: 'Inter', Helvetica, Arial, sans-serif; font-size: 8pt; color: #1e293b; line-height: 1.2; background: #fff; width: 100%; }

  .meta-cards-table { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 10px; }
  .mct-card { background: #f8fafc; border: 1px solid #e2e8f0; border-top: 2.5px solid {{ $profile['theme_color'] }}; border-radius: 6px; padding: 6px 10px; width: 25%; text-align: center; }
  .mct-card .k { font-size: 6.8pt; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
  .mct-card .v { font-size: 13pt; font-weight: 700; color: #0f172a; margin-top: 1px; }

  .section-heading { 
    background: #f8fafc; 
    border-left: 3.5px solid {{ $profile['theme_color'] }}; 
    border-top: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    color: #0f172a; 
    font-size: 7.8pt; 
    font-weight: 700; 
    padding: 2.5px 10px; 
    margin: 5px 0 2px 0; 
    border-radius: 0 4px 4px 0; 
    text-transform: uppercase; 
    letter-spacing: 0.6px; 
  }

  table.data-table { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; font-size: 7.5pt; margin-bottom: 8px; }
  table.data-table thead th { background: #f1f5f9; color: #1e293b; font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.35px; padding: 5px 6px; text-align: left; border-bottom: 1.5px solid #cbd5e1; }
  table.data-table tbody td { vertical-align: top; padding: 4.5px 6px; color: #1e293b; border-bottom: 1px solid #f1f5f9; }
  table.data-table tbody tr:last-child td { border-bottom: none; }
  table.data-table tbody tr:nth-child(even) td { background: #fbfcfe; }

  .applicant-title { border-top: 2px solid {{ $profile['theme_color'] }}; padding: 6px 4px 0; margin-top: 12px; font-size: 10pt; font-weight: 700; color: #0f172a; }
  table.kv-table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
  table.kv-table td { padding: 1.2px 4px; font-size: 8pt; vertical-align: top; word-wrap: break-word; }
  table.kv-table td.lb { width: 17%; color: #64748b; }
  table.kv-table td.vl { width: 33%; font-weight: 700; color: #0f172a; }
  .empty { padding: 2px 4px; font-size: 8pt; color: #64748b; }

  .c { text-align: center; }
  .r { text-align: right; }
  .bold { font-weight: 700; }

  .sign-duo-table { width: 100%; margin-top: 12px; page-break-inside: avoid; border-collapse: collapse; }
  .sign-duo-cell { width: 50%; text-align: center; vertical-align: top; padding: 0 16px; }
  .sign-duo-card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px 10px; background: #fff; }
  .sign-duo-holder { position: relative; height: 56px; margin: 2px auto; width: 150px; }
  .sign-duo-img { max-height: 52px; max-width: 130px; object-fit: contain; }
  .sign-duo-stamp { position: absolute; left: 0px; top: 0px; width: 52px; height: 52px; opacity: 0.85; }
  .sign-duo-name { font-size: 8.5pt; font-weight: 700; color: #0f172a; border-top: 1px solid #0f172a; padding-top: 2px; display: inline-block; min-width: 140px; }
</style>
</head>
<body>
@include('pdf.hcm.partials.footer', ['profile' => $profile])

{{-- 1. KOP SURAT BAKU RESMI INDONESIA --}}
@include('pdf.hcm.partials.kop', [
    'profile' => $p,
    'badgeText' => 'Laporan Rekrutmen',
    'badgeSub' => now()->isoFormat('D MMMM Y')
])

@if($selectedJob)
@php $job = $rows->first(); @endphp
<div style="font-size: 12pt; font-weight: 700; color: #0f172a; margin-bottom: 1px;">{{ $selectedJob->title }}</div>
<div style="color: #64748b; margin-bottom: 7px;">{{ collect([$selectedJob->job_code, $selectedJob->department, $selectedJob->position, $selectedJob->legal_entity, 'Status: ' . $job['status']])->filter()->implode(' | ') }}</div>
<table class="meta-cards-table">
  <tr>
    <td class="mct-card"><div class="k">Kuota</div><div class="v">{{ $job['quota'] }} Orang</div></td>
    <td class="mct-card"><div class="k">Pelamar</div><div class="v">{{ $job['total_applicants'] }} Orang</div></td>
    <td class="mct-card"><div class="k">Diterima</div><div class="v" style="color: #15803d;">{{ $job['hired'] }} Orang</div></td>
    <td class="mct-card"><div class="k">Pemenuhan Kuota</div><div class="v" style="color: #b45309;">{{ $job['fulfillment_rate'] }}%</div></td>
  </tr>
</table>

@forelse($applicants as $applicant)
<div class="applicant-title">{{ $loop->iteration }}. {{ $applicant->name }} <span style="font-weight: 400; color: #64748b;">({{ $applicant->applicant_code }}) - {{ $applicant->status_label }}</span></div>
@include('pdf.hcm.partials.applicant_detail')
@empty
<div class="c empty">Belum ada pelamar untuk loker ini.</div>
@endforelse
@else
{{-- 2. METRIC SUMMARY --}}
<table class="meta-cards-table">
  <tr>
    <td class="mct-card">
      <div class="k">Total Posisi / Loker Dibuka</div>
      <div class="v">{{ $summary['total_jobs'] }} Loker</div>
    </td>
    <td class="mct-card">
      <div class="k">Total Berkas Pelamar Masuk</div>
      <div class="v" style="color: {{ $profile['theme_color'] }};">{{ $summary['total_applicants'] }} Berkas</div>
    </td>
    <td class="mct-card">
      <div class="k">Total Kandidat Diterima (Hired)</div>
      <div class="v" style="color: #15803d;">{{ $summary['total_hired'] }} Orang</div>
    </td>
    <td class="mct-card">
      <div class="k">Rata-rata Pemenuhan Target</div>
      <div class="v" style="color: #b45309;">{{ $summary['avg_fulfillment'] }}%</div>
    </td>
  </tr>
</table>

{{-- 3. TABEL PERFORMA LOKER --}}
<div class="section-heading">Tabel Rekapitulasi Pemenuhan Lowongan Kerja (Job Postings)</div>
<table class="data-table">
  <thead>
    <tr>
      <th style="width: 25px; text-align: center;">No</th>
      <th>Judul Posisi Lowongan</th>
      <th>Departemen</th>
      <th class="c" style="width: 50px;">Target</th>
      <th class="c" style="width: 55px;">Pelamar</th>
      <th class="c" style="width: 55px;">Review</th>
      <th class="c" style="width: 65px;">Interview</th>
      <th class="c" style="width: 50px;">Hired</th>
      <th class="c" style="width: 60px;">Fulfillment</th>
      <th class="c" style="width: 65px;">Status</th>
    </tr>
  </thead>
  <tbody>
    @forelse($rows as $idx => $r)
      <tr>
        <td class="c">{{ $idx + 1 }}</td>
        <td class="bold">{{ $r['title'] ?? '-' }}</td>
        <td>{{ $r['department'] ?? '-' }}</td>
        <td class="c">{{ $r['quota'] ?? $r['target_hires'] ?? 0 }}</td>
        <td class="c bold" style="color: {{ $profile['theme_color'] }};">{{ $r['total_applicants'] ?? 0 }}</td>
        <td class="c">{{ $r['screening'] ?? $r['reviewing'] ?? 0 }}</td>
        <td class="c">{{ $r['interview'] ?? 0 }}</td>
        <td class="c bold" style="color: #15803d;">{{ $r['hired'] ?? 0 }}</td>
        <td class="c bold">{{ $r['fulfillment_rate'] ?? 0 }}%</td>
        <td class="c">{{ $r['status'] ?? 'Aktif' }}</td>
      </tr>
    @empty
      <tr><td colspan="10" class="c" style="padding:10px; color:#64748b;">Belum ada data lowongan kerja.</td></tr>
    @endforelse
  </tbody>
</table>
@endif

{{-- 5. BLOK TANDA TANGAN (REKRUTER & KEPALA HCM) --}}
@php
    $hcmName = $p['signer_name'];
    $hcmRole = $p['signer_role'];
    $hcmNik  = $p['signer_nik'];
    $showHcmSig = $p['show_signature_on_pdf'] && !empty($p['signature_base64']);
    $showStamp  = $p['show_stamp_on_pdf'] && !empty($p['stamp_base64']);
@endphp

<table class="sign-duo-table">
  <tr>
    <td class="sign-duo-cell">
      <div class="sign-duo-card">
        <div style="font-size: 7.2pt; font-weight: 700; color: #475569; text-transform: uppercase;">Disusun Oleh</div>
        <div style="font-size: 6.8pt; color: #64748b;">{{ $p['division_name'] }}</div>
        <div class="sign-duo-holder"></div>
        <div class="sign-duo-name">{{ auth()->user()?->name ?: '( ______________________ )' }}</div>
        <div style="font-size: 6.8pt; color: #64748b; margin-top: 1px;">Petugas Rekrutmen</div>
      </div>
    </td>
    <td class="sign-duo-cell">
      <div class="sign-duo-card">
        <div style="font-size: 7.2pt; font-weight: 700; color: #475569; text-transform: uppercase;">Mengetahui & Mengesahkan</div>
        <div style="font-size: 6.8pt; color: #64748b;">{{ $p['division_name'] }}</div>
        
        <div class="sign-duo-holder">
          @if($showStamp)
          <img src="{{ $p['stamp_base64'] }}" class="sign-duo-stamp" alt="Stempel">
          @endif
          @if($showHcmSig)
          <img src="{{ $p['signature_base64'] }}" class="sign-duo-img" alt="TTD HCM">
          @endif
        </div>

        <div class="sign-duo-name">{{ $hcmName ?: '( ______________________ )' }}</div>
        <div style="font-size: 6.8pt; color: #64748b; margin-top: 1px;">{{ $hcmRole }} @if($hcmNik) - NIK: {{ $hcmNik }} @endif</div>
      </div>
    </td>
  </tr>
</table>

</body>
</html>
