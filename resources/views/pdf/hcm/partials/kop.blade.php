{{--
    KOP BAKU SEMUA DOKUMEN HCM: logo di kiri, identitas di tengah, satu garis penutup.
    Kolom kiri dan kanan sama lebar agar teks tepat di tengah halaman.
    Opsional: $badgeText dan $badgeSub (judul singkat di kanan).
--}}
@php
    $p = $profile ?? \App\Services\HcmPdfHelper::getProfileData($employee ?? null);
    $kopAccent = $p['theme_color'] ?? '#a8001c';
    $kopLine = 'font-size: 7.5pt; line-height: 1.2; color: #64748b; padding-top: 2px;';
    $kopContact = implode('  |  ', array_filter([
        ! empty($p['company_phone']) ? 'Telp/WA: ' . $p['company_phone'] : null,
        ! empty($p['company_email']) ? 'Email: ' . $p['company_email'] : null,
        ! empty($p['company_website']) ? preg_replace('#^https?://#', '', $p['company_website']) : null,
    ]));
    $kopLegal = implode('  |  ', array_filter([
        ! empty($p['company_npwp']) ? 'NPWP: ' . $p['company_npwp'] : null,
        ! empty($p['company_nib']) ? 'NIB: ' . $p['company_nib'] : null,
    ]));
@endphp
<div class="hcm-kop-container" style="width: 100%; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1.2px solid {{ $kopAccent }}; font-family: 'Inter', Arial, sans-serif;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 104px; padding: 0; vertical-align: middle; text-align: left;">
                @if(! empty($p['logo_base64']))
                    <img src="{{ $p['logo_base64'] }}" alt="Logo" style="max-height: 64px; max-width: 92px; height: auto; width: auto; display: block;">
                @else
                    <table style="width: 54px; border-collapse: collapse;"><tr>
                        <td style="background-color: #0f172a; color: #ffffff; font-size: 19pt; line-height: 1; font-weight: 700; text-align: center; padding: 11px 0 15px 0;">{{ strtoupper(substr($p['company_code'] ?? $p['company_name'] ?? 'N', 0, 1)) }}</td>
                    </tr></table>
                @endif
            </td>
            <td style="padding: 0 10px; vertical-align: middle; text-align: center; word-wrap: break-word;">
                <div style="font-size: 13pt; line-height: 1.15; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.6px;">{{ $p['company_name'] }}</div>
                <div style="font-size: 9pt; line-height: 1.2; font-weight: 700; color: {{ $kopAccent }}; text-transform: uppercase; letter-spacing: 0.5px; padding-top: 3px;">{{ $p['division_name'] }}</div>
                @if(! empty($p['company_tagline']))<div style="{{ $kopLine }}">{{ $p['company_tagline'] }}</div>@endif
                @if(! empty($p['company_address']))<div style="{{ $kopLine }} padding-top: 5px; color: #334155;">{{ $p['company_address'] }}</div>@endif
                @if($kopContact)<div style="{{ $kopLine }}">{{ $kopContact }}</div>@endif
                @if($kopLegal)<div style="{{ $kopLine }}">{{ $kopLegal }}</div>@endif
                @if(! empty($p['kop_header_line2']))<div style="{{ $kopLine }}">{{ $p['kop_header_line2'] }}</div>@endif
            </td>
            <td style="width: 104px; padding: 0; vertical-align: middle; text-align: right;">
                @isset($badgeText)
                    <div style="display: inline-block; background-color: {{ $kopAccent }}; color: #ffffff; font-size: 7.2pt; line-height: 1.2; font-weight: 700; padding: 4px 8px 5px 8px; border-radius: 3px; text-transform: uppercase; letter-spacing: 0.4px; white-space: nowrap;">{{ $badgeText }}</div>
                    @isset($badgeSub)<div style="font-size: 6.8pt; line-height: 1.2; color: #64748b; padding-top: 4px;">{{ $badgeSub }}</div>@endisset
                @endisset
            </td>
        </tr>
    </table>
</div>
