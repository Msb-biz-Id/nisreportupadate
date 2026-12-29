@php
    $p = $profile ?? \App\Services\HcmPdfHelper::getProfileData();
    [$badgeText, $badgeBg, $badgeLine] = match ($applicant->status) {
        'ACCEPTED' => ['#047857', '#ecfdf5', '#a7f3d0'],
        'REJECTED' => ['#be123c', '#fff1f2', '#fecdd3'],
        'INTERVIEW' => ['#b45309', '#fffbeb', '#fde68a'],
        default => ['#1d4ed8', '#eff6ff', '#bfdbfe'],
    };
    $interviewer = $applicant->interviews->first()?->interviewer_name;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Profil Pelamar – {{ $applicant->name }}</title>
<style>
    @include('pdf.hcm.partials.base', ['profile' => $profile, 'orientation' => 'portrait'])
  body { font-family: 'Inter', Helvetica, Arial, sans-serif; font-size: 8.5pt; color: #1e293b; line-height: 1.2; background: #fff; width: 100%; }

  .applicant-hero { background: #ffffff; border: 1px solid #e2e8f0; border-top: 2.5px solid {{ $profile['theme_color'] }}; border-radius: 6px; padding: 7px 14px; margin-bottom: 6px; }
  .ah-name { font-size: 13pt; font-weight: 700; color: #0f172a; }
  .ah-code { font-size: 8pt; color: {{ $profile['theme_color'] }}; font-weight: 700; margin-top: 1px; }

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
    margin: 4px 0 2px 0; 
    border-radius: 0 4px 4px 0; 
    text-transform: uppercase; 
    letter-spacing: 0.6px; 
  }

  table.kv-table { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
  table.kv-table td { padding: 0.6px 4px; font-size: 8pt; vertical-align: top; word-wrap: break-word; }
  table.kv-table td.lb { width: 17%; color: #64748b; }
  table.kv-table td.vl { width: 33%; font-weight: 700; color: #0f172a; }
  .empty { padding: 2px 4px; font-size: 8pt; color: #64748b; }

  table.data-table { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; margin-top: 4px; }
  table.data-table thead th { background: #f1f5f9; color: #1e293b; font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; padding: 5px 6px; text-align: left; border-bottom: 1.5px solid #cbd5e1; }
  table.data-table tbody td { padding: 4.5px 6px; font-size: 7.8pt; color: #1e293b; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
  table.data-table tbody tr:last-child td { border-bottom: none; }

  .sign-duo-table { width: 100%; margin-top: 6px; page-break-inside: avoid; border-collapse: collapse; }
  .sign-duo-cell { width: 50%; text-align: center; vertical-align: top; padding: 0 10px; }
  .sign-duo-card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 5px 10px; background: #fff; }
  .sign-duo-holder { position: relative; height: 46px; margin: 2px auto; width: 150px; }
  .sign-duo-img { max-height: 45px; max-width: 130px; object-fit: contain; }
  .sign-duo-stamp { position: absolute; left: 0px; top: 0px; width: 45px; height: 45px; opacity: 0.85; }
  .sign-duo-name { font-size: 8.5pt; font-weight: 700; color: #0f172a; border-top: 1px solid #0f172a; padding-top: 3px; display: inline-block; min-width: 130px; }
</style>
</head>
<body>
@include('pdf.hcm.partials.footer', ['profile' => $profile])

{{-- 1. KOP SURAT BAKU RESMI INDONESIA --}}
@include('pdf.hcm.partials.kop', [
    'profile' => $p,
    'badgeText' => 'Profil Pelamar',
    'badgeSub' => $applicant->applicant_code
])

{{-- 2. HERO IDENTITAS PELAMAR --}}
<div class="applicant-hero">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            @if($applicant->photo_base64)
            <td style="width: 74px;"><img src="{{ $applicant->photo_base64 }}" alt="{{ $applicant->name }}" style="width: 60px; height: 80px;"></td>
            @endif
            <td style="vertical-align: middle;">
                <div class="ah-name">{{ strtoupper($applicant->name) }}</div>
                <div class="ah-code">{{ $applicant->applicant_code }} - Posisi: <strong>{{ $applicant->jobPosting?->title ?? 'Umum' }}</strong></div>
            </td>
            <td style="text-align: right; vertical-align: middle;">
                <span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 7.5pt; font-weight: 700; letter-spacing: 0.5px; background: {{ $badgeBg }}; color: {{ $badgeText }}; border: 1px solid {{ $badgeLine }};">
                    {{ strtoupper($applicant->status_label) }}
                </span>
                @if($applicant->is_blacklisted)
                <div style="margin-top: 6px; font-size: 7.5pt; font-weight: 700; color: #be123c;">BLACKLIST</div>
                @endif
            </td>
        </tr>
    </table>
</div>

@include('pdf.hcm.partials.applicant_detail')

{{-- 5. BLOK TANDA TANGAN (PEWAWANCARA & HR MANAGER) --}}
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
                <div style="font-size: 7.5pt; font-weight: 700; color: #475569; text-transform: uppercase;">Dinilai Oleh</div>
                <div style="font-size: 7pt; color: #64748b;">{{ $p['division_name'] }}</div>
                <div class="sign-duo-holder"></div>
                <div class="sign-duo-name">{{ $interviewer ?: '( ______________________ )' }}</div>
                <div style="font-size: 7pt; color: #64748b; margin-top: 1px;">Pewawancara</div>
            </div>
        </td>
        <td class="sign-duo-cell">
            <div class="sign-duo-card">
                <div style="font-size: 7.5pt; font-weight: 700; color: #475569; text-transform: uppercase;">Mengetahui & Menyetujui</div>
                <div style="font-size: 7pt; color: #64748b;">{{ $p['division_name'] }}</div>
                
                <div class="sign-duo-holder">
                    @if($showStamp)
                    <img src="{{ $p['stamp_base64'] }}" class="sign-duo-stamp" alt="Stempel">
                    @endif
                    @if($showHcmSig)
                    <img src="{{ $p['signature_base64'] }}" class="sign-duo-img" alt="TTD HCM">
                    @endif
                </div>

                <div class="sign-duo-name">{{ $hcmName ?: '( ______________________ )' }}</div>
                <div style="font-size: 7pt; color: #64748b; margin-top: 1px;">{{ $hcmRole }} @if($hcmNik) - NIK: {{ $hcmNik }} @endif</div>
            </div>
        </td>
    </tr>
</table>

</body>
</html>
