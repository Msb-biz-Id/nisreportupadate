<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Pemeriksaan Surat</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f4f5; color: #18181b; margin: 0; padding: 24px 16px; }
        main { max-width: 460px; margin: 0 auto; background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; padding: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .ok { color: #15803d; } .no { color: #b91c1c; }
        dl { margin: 20px 0 0; } dt { font-size: 13px; color: #71717a; margin-top: 12px; } dd { margin: 2px 0 0; font-weight: 600; }
        p { font-size: 14px; line-height: 1.5; margin: 6px 0 0; }
    </style>
</head>
<body>
<main>
    @if($letter->status === 'VOID')
        <h1 class="no">Surat ini sudah dibatalkan</h1>
        <p>Surat ini tidak berlaku lagi sejak {{ $letter->voided_at->locale('id')->isoFormat('D MMMM Y') }}.</p>
    @else
        <h1 class="ok">Surat ini tercatat resmi</h1>
        <p>Cocokkan data berikut dengan surat yang Anda pegang.</p>
    @endif
    <dl>
        <dt>Nomor surat</dt><dd>{{ $letter->number }}</dd>
        <dt>Jenis surat</dt><dd>{{ $letter->template_name }}</dd>
        <dt>Tanggal surat</dt><dd>{{ $letter->letter_date->locale('id')->isoFormat('D MMMM Y') }}</dd>
        <dt>Atas nama</dt><dd>{{ $letter->employee_name }}</dd>
        <dt>Diterbitkan oleh</dt><dd>{{ $letter->legal_entity }}</dd>
    </dl>
</main>
</body>
</html>
