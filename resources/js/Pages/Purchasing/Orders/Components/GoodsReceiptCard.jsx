import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, PackageCheck, Trash2 } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatDate } from '@/lib/utils';

const NOT_MATERIAL = 'none';
const num = (value) => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const today = () => new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD waktu setempat

const STATUS = {
    NONE: { label: 'Belum diterima', className: 'text-slate-500' },
    PARTIAL: { label: 'Diterima sebagian', className: 'border-amber-300 bg-amber-50 text-amber-700' },
    COMPLETE: { label: 'Sudah diterima', className: 'border-emerald-300 bg-emerald-50 text-emerald-700' },
};

export function ReceiptBadge({ status, className = '' }) {
    const s = STATUS[status] || STATUS.NONE;
    return <Badge variant="outline" className={`text-[10px] font-semibold ${s.className} ${className}`}>{s.label}</Badge>;
}

export default function GoodsReceiptCard({ order, receiving, canManage }) {
    const [open, setOpen] = useState(false);
    const { items, history } = receiving;
    if (items.length === 0) return null;

    const canReceive = canManage && !['REJECTED', 'CANCELLED'].includes(order.status) && items.some((i) => i.remaining > 0);

    const cancel = (receipt) => {
        const effect = receipt.material
            ? ` Stok ${receipt.material.name} akan dikurangi ${num(receipt.material.quantity)} ${receipt.material.unit}.`
            : '';
        if (window.confirm(`Batalkan penerimaan ${receipt.item_name} (${num(receipt.quantity)} ${receipt.unit})?${effect}`)) {
            router.delete(route('purchasing.orders.receipts.destroy', [order.po_number, receipt.uuid]), { preserveScroll: true });
        }
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 pb-3">
                <div>
                    <CardTitle className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                        <PackageCheck className="h-4 w-4 text-emerald-600" />
                        Penerimaan Barang
                        <ReceiptBadge status={order.receipt_status} />
                    </CardTitle>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Material khusus yang diterima otomatis masuk ke stok Inventaris Material.
                    </p>
                </div>
                {canReceive && (
                    <Button size="sm" onClick={() => setOpen(true)} className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700">
                        <PackageCheck className="h-3.5 w-3.5" />
                        Terima Barang
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-4 text-xs">
                <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                    {items.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2">
                            <span className="font-medium text-slate-800 dark:text-slate-200">{item.item_name}</span>
                            <span className="font-mono text-slate-500">
                                Diterima <strong className="text-slate-900 dark:text-slate-100">{num(item.received)}</strong> dari {num(item.ordered)} {item.unit}
                            </span>
                        </li>
                    ))}
                </ul>

                {history.length > 0 && (
                    <div>
                        <p className="mb-1.5 font-semibold text-slate-700 dark:text-slate-300">Riwayat penerimaan</p>
                        <ul className="space-y-1.5">
                            {history.map((r) => (
                                <li key={r.uuid} className="flex items-start justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-900">
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="text-slate-800 dark:text-slate-200">
                                            {r.item_name}: <strong>{num(r.quantity)} {r.unit}</strong>
                                        </p>
                                        <p className="text-[11px] text-slate-500">
                                            {formatDate(r.received_at)}{r.receiver && ` oleh ${r.receiver}`}{r.notes && `. ${r.notes}`}
                                        </p>
                                        {r.material && (
                                            <Link
                                                href={route('purchasing.materials.index', { tab: r.material.type })}
                                                className="text-[11px] font-medium text-emerald-700 hover:underline dark:text-emerald-400"
                                            >
                                                Stok {r.material.name} +{num(r.material.quantity)} {r.material.unit}
                                            </Link>
                                        )}
                                    </div>
                                    {canManage && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => cancel(r)}
                                            title="Batalkan penerimaan"
                                            aria-label={`Batalkan penerimaan ${r.item_name}`}
                                            className="h-7 w-7 shrink-0 text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </CardContent>

            {open && <ReceiveDialog order={order} receiving={receiving} onClose={() => setOpen(false)} />}
        </Card>
    );
}

function ReceiveDialog({ order, receiving, onClose }) {
    const pending = receiving.items.filter((i) => i.remaining > 0);
    const materials = receiving.materials;
    const form = useForm({
        received_at: today(),
        notes: '',
        items: pending.map((i) => ({
            order_item_id: i.id,
            quantity: String(i.remaining),
            material_stock_id: i.suggested_material,
            stock_quantity: '',
        })),
    });

    const setRow = (idx, field, value) =>
        form.setData('items', form.data.items.map((row, i) => (i === idx ? { ...row, [field]: value } : row)));

    const submit = (e) => {
        e.preventDefault();
        // Baris tanpa jumlah dilewati; indeks asli dipertahankan supaya pesan error tampil di baris yang benar
        form.transform((data) => ({
            ...data,
            items: Object.fromEntries(
                data.items
                    .map((row, idx) => [idx, { ...row, stock_quantity: row.stock_quantity || null }])
                    .filter(([, row]) => Number(row.quantity) !== 0)
            ),
        }));
        form.post(route('purchasing.orders.receipts.store', order.po_number), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="text-base font-semibold">Terima Barang {order.po_number}</DialogTitle>
                    <DialogDescription className="text-xs">
                        Supplier: {order.vendor?.name || order.vendor_name_manual || '-'}. Jumlah terisi sesuai sisa di RO; ubah bila yang datang baru sebagian.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    {receiving.has_manual_inbound && (
                        <p className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            Material dari RO ini sudah pernah dicatat masuk secara manual. Bila barangnya sama, pilih "Bukan material khusus" supaya stok tidak bertambah dua kali.
                        </p>
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1">
                            <Label htmlFor="received_at" className="text-xs">Tanggal Terima *</Label>
                            <Input id="received_at" type="date" max={today()} value={form.data.received_at} onChange={(e) => form.setData('received_at', e.target.value)} className="h-9 text-xs" required />
                            <FieldError message={form.errors.received_at} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="receipt_notes" className="text-xs">Catatan</Label>
                            <Input id="receipt_notes" value={form.data.notes} maxLength={300} onChange={(e) => form.setData('notes', e.target.value)} placeholder="No. surat jalan, kondisi barang" className="h-9 text-xs" />
                            <FieldError message={form.errors.notes} />
                        </div>
                    </div>

                    {pending.map((item, idx) => {
                        const row = form.data.items[idx];
                        const error = (field) => form.errors[`items.${idx}.${field}`];
                        const material = materials.find((m) => String(m.id) === row.material_stock_id);
                        const sameUnit = material && material.unit_tokens.some((t) => item.unit_tokens.includes(t));
                        const added = Number(sameUnit ? row.quantity : row.stock_quantity) || 0;

                        return (
                            <div key={item.id} className="space-y-2.5 rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                                <p className="text-xs font-semibold text-slate-900 dark:text-slate-100">{item.item_name}</p>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-[9rem_1fr]">
                                    <div className="space-y-1">
                                        <Label htmlFor={`qty_${idx}`} className="text-[11px] text-slate-500">Diterima ({item.unit})</Label>
                                        <Input id={`qty_${idx}`} type="number" step="0.01" min="0" max={item.remaining} value={row.quantity} onChange={(e) => setRow(idx, 'quantity', e.target.value)} className="h-9 font-mono text-xs" />
                                        <p className="text-[10px] text-slate-400">Sisa {num(item.remaining)} {item.unit}</p>
                                        <FieldError message={error('quantity')} />
                                    </div>
                                    <div className="min-w-0 space-y-1">
                                        <Label className="text-[11px] text-slate-500">Masuk ke stok material</Label>
                                        <Select value={row.material_stock_id} onValueChange={(v) => setRow(idx, 'material_stock_id', v)}>
                                            <SelectTrigger className="h-9 text-xs" aria-label={`Material untuk ${item.item_name}`}>
                                                <SelectValue placeholder="Pilih material" />
                                            </SelectTrigger>
                                            <SelectContent className="max-h-64">
                                                <SelectItem value={NOT_MATERIAL}>Bukan material khusus</SelectItem>
                                                {materials.map((m) => (
                                                    <SelectItem key={m.id} value={String(m.id)}>{m.name} ({m.code}, {m.unit})</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <FieldError message={error('material_stock_id')} />
                                    </div>
                                </div>

                                {material && !sameUnit && (
                                    <div className="space-y-1">
                                        <Label htmlFor={`stock_${idx}`} className="text-[11px] text-slate-500">
                                            Stok dihitung dalam {material.unit}. Berapa {material.unit} yang diterima? *
                                        </Label>
                                        <Input id={`stock_${idx}`} type="number" step="0.01" min="0.01" value={row.stock_quantity} onChange={(e) => setRow(idx, 'stock_quantity', e.target.value)} className="h-9 w-36 font-mono text-xs" />
                                        <FieldError message={error('stock_quantity')} />
                                    </div>
                                )}
                                {material && added > 0 && (
                                    <p className="text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                        Stok {material.name}: {num(material.current_stock)} menjadi {num(material.current_stock + added)} {material.unit}
                                    </p>
                                )}
                            </div>
                        );
                    })}

                    <p className="text-[11px] text-slate-500">
                        Material belum ada di pilihan? Tambahkan dulu lewat "Tambah Master Item" di halaman{' '}
                        <Link href={route('purchasing.materials.index')} className="font-medium text-emerald-700 underline dark:text-emerald-400">Inventaris Material</Link>.
                    </p>
                    <FieldError message={form.errors.items} />

                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={onClose} disabled={form.processing}>Batal</Button>
                        <Button type="submit" size="sm" disabled={form.processing} className="bg-emerald-600 text-white hover:bg-emerald-700">
                            {form.processing ? 'Menyimpan...' : 'Simpan Penerimaan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function FieldError({ message }) {
    return message ? <p className="text-[11px] text-destructive">{message}</p> : null;
}
