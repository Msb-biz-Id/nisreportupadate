<?php

namespace App\Exports\Purchasing;

use App\Models\Purchasing\PurchasingOrder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PurchasingReportExport implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    public const STATUS_LABELS = [
        'DRAFT' => 'Draf',
        'PENDING_PIC_CHECK' => 'Belum disetujui PIC',
        'APPROVED_BY_PIC' => 'Disetujui PIC',
        'PURCHASE_COMPLETED' => 'Selesai',
        'PAID_COMPLETED' => 'Lunas',
        'REJECTED' => 'Ditolak',
    ];

    private const HEADINGS = [
        'No', 'No. RO', 'Tanggal', 'Tipe', 'Barang', 'Departemen', 'Divisi', 'Pemohon', 'Supplier', 'Lokasi',
        'Qty', 'Satuan', 'Harga Satuan (Rp)', 'Total (Rp)', 'Sudah Dibayar (Rp)', 'Jenis Pembayaran', 'Status',
    ];

    private const HEADER_ROW = 6;

    /** @param Collection<int, PurchasingOrder> $orders */
    public function __construct(
        private Collection $orders,
        private string $periodLabel,
        private ?string $userName = null,
    ) {}

    public function array(): array
    {
        $rows = [
            ['NISGROUP - PURCHASING'],
            ['LAPORAN REKAPITULASI PENGADAAN'],
            ['Periode: ' . $this->periodLabel],
            ['Waktu Unduh: ' . now()->translatedFormat('d M Y H:i') . ($this->userName ? '  |  Petugas: ' . $this->userName : '') . '  |  Total RO: ' . $this->orders->count()],
            [''],
            self::HEADINGS,
        ];

        foreach ($this->orders->values() as $i => $order) {
            $rows[] = [
                $i + 1,
                $order->po_number,
                $order->transaction_date?->format('d/m/Y') ?? '-',
                $order->order_type,
                $order->item_name,
                $order->department ?: '-',
                $order->division ?: '-',
                $order->requester?->name ?? $order->requester_name ?? '-',
                $order->vendor?->name ?? ($order->vendor_name_manual ?: '-'),
                $order->location?->name ?? '-',
                (float) $order->quantity,
                $order->unit,
                (float) $order->unit_price,
                (float) $order->grand_total,
                $order->paidTotal(),
                $order->payment_type ?: '-',
                self::STATUS_LABELS[$order->status] ?? $order->status,
            ];
        }

        $rows[] = ['TOTAL', '', '', '', '', '', '', '', '', '', '', '', '',
            (float) $this->orders->sum('grand_total'),
            (float) $this->orders->sum(fn ($order) => $order->paidTotal()),
            '', ''];

        return $rows;
    }

    public function title(): string
    {
        return 'Pengadaan';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $header = self::HEADER_ROW;
                $total = $header + $this->orders->count() + 1;

                $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle("A{$header}:Q{$header}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                ]);
                $sheet->getStyle("A{$header}:Q{$total}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle("A{$total}:Q{$total}")->getFont()->setBold(true);
                $sheet->getStyle('M' . ($header + 1) . ":O{$total}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->freezePane('A' . ($header + 1));
            },
        ];
    }
}
