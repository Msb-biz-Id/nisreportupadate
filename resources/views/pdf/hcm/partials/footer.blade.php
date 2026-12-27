{{-- CATATAN KAKI BAKU: tampil di setiap halaman. Letakkan tepat setelah <body>. --}}
@php $p = $profile ?? \App\Services\HcmPdfHelper::getProfileData($employee ?? null); @endphp
<div class="hcm-footer">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="text-align: left; padding-right: 12px;">
                {{ $p['document_footer_text'] }}
                @if(!empty($p['document_footer_disclaimer'])) {{ $p['document_footer_disclaimer'] }} @endif
            </td>
            <td style="width: 130px; text-align: right; vertical-align: top;">@isset($docRef){{ $docRef }} &middot; @endisset<span class="hal">Hal. </span></td>
        </tr>
    </table>
</div>
