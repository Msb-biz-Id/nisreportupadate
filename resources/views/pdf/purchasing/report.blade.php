<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 24px 26px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #0f172a; }
        h1 { font-size: 13pt; margin: 0 0 2px; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        .summary { margin: 10px 0; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 25%; }
        .summary strong { display: block; font-size: 10pt; margin-top: 2px; }
        .data th { background: #1e293b; color: #fff; padding: 5px; text-align: left; font-size: 7.5pt; }
        .data td { border-bottom: 1px solid #e2e8f0; padding: 4px 5px; vertical-align: top; }
        .data .num { text-align: right; white-space: nowrap; }
        .data thead { display: table-header-group; }
        .data tr { page-break-inside: avoid; }
        .total td { font-weight: bold; border-top: 1px solid #0f172a; }
    </style>
</head>
<body>
    @php $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.'); @endphp

    <h1>{{ $title }}</h1>
    <div class="muted">Periode: {{ $period_label }} | Dicetak: {{ now()->translatedFormat('d M Y H:i') }}</div>

    <table class="summary">
        <tr>
            <td>Total RO<strong>{{ $summary['total_orders'] }}</strong></td>
            <td>OPEX<strong>{{ $rupiah($summary['total_opex']) }}</strong></td>
            <td>CAPEX<strong>{{ $rupiah($summary['total_capex']) }}</strong></td>
            <td>Total Belanja<strong>{{ $rupiah($summary['total_spending']) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th><th>No. RO</th><th>Tanggal</th><th>Tipe</th><th>Barang</th><th>Departemen</th><th>Pemohon</th>
                <th>Supplier</th><th class="num">Qty</th><th class="num">Total</th><th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $order->po_number }}</td>
                    <td>{{ $order->transaction_date?->format('d/m/Y') ?? '-' }}</td>
                    <td>{{ $order->order_type }}</td>
                    <td>{{ $order->item_name }}</td>
                    <td>{{ $order->department ?: '-' }}</td>
                    <td>{{ $order->requester?->name ?? $order->requester_name ?? '-' }}</td>
                    <td>{{ $order->vendor?->name ?? ($order->vendor_name_manual ?: '-') }}</td>
                    <td class="num">{{ (float) $order->quantity }} {{ $order->unit }}</td>
                    <td class="num">{{ $rupiah($order->grand_total) }}</td>
                    <td>{{ \App\Exports\Purchasing\PurchasingReportExport::STATUS_LABELS[$order->status] ?? $order->status }}</td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align: center; padding: 16px;">Tidak ada RO pada periode ini.</td></tr>
            @endforelse
        </tbody>
        <tr class="total">
            <td colspan="9">TOTAL</td>
            <td class="num">{{ $rupiah($summary['total_spending']) }}</td>
            <td></td>
        </tr>
    </table>
</body>
</html>
