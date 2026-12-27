{{--
    GAYA BAKU SEMUA PDF HCM: huruf, ukuran kertas, margin, dan footer.
    Dipanggil di awal <style>. Parameter: $profile, $orientation (portrait|landscape).
    Jangan memakai selektor "*" untuk margin: DomPDF ikut menghapus margin @page.
--}}
@php
    $accent = $profile['theme_color'] ?? '#a8001c';
    $regular = public_path('fonts/Inter-Regular.ttf');
    $bold = public_path('fonts/Inter-Bold.ttf');
@endphp
@foreach([400 => $regular, 500 => $regular, 600 => $bold, 700 => $bold, 800 => $bold, 900 => $bold] as $weight => $file)
@font-face { font-family: 'Inter'; font-weight: {{ $weight }}; src: url('{{ $file }}') format('truetype'); }
@endforeach
@page { size: A4 {{ $orientation ?? 'portrait' }}; margin: 42px 48px 58px 48px; }
body, div, p, span, table, thead, tbody, tfoot, tr, th, td, img, h1, h2, h3, h4 { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', Arial, sans-serif; color: #1e293b; background: #ffffff; }
.hcm-footer { position: fixed; bottom: -36px; left: 0; right: 0; border-top: 0.8px solid #cbd5e1; padding-top: 5px; font-size: 6.8pt; color: #64748b; }
.hcm-footer .hal:after { content: counter(page); }
.right, .amount, td.r, .vm-val, .m-val, .th-amount { white-space: nowrap; }
