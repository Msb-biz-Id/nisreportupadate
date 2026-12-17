import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, useEffect, useMemo } from 'react';
import {
    Package, User, MapPin, CalendarClock, Pencil, Send, RotateCw, Trash2, Lock, Unlock,
    CreditCard, ListChecks, AlertTriangle, Receipt, FileText, ExternalLink, CheckCircle2, XCircle, Eye,
    ChevronDown, ChevronUp, Copy, Check, Printer, Truck, Settings, MoreVertical
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Separator } from '@/Components/ui/separator';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { DropdownMenu, DropdownMenuTrigger, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from '@/Components/ui/dropdown-menu';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatDate, formatDateTime, formatRupiah, renderFormattedText } from '@/lib/utils';
import { DataTable, DataTableColumnHeader } from '@/Components/DataTable';

const STATUS_LABEL = {
    draft: { label: 'Draft', variant: 'outline', color: '#94A3B8' },
    baru_masuk: { label: 'Baru Masuk', variant: 'info', color: '#3B82F6' },
    review: { label: 'Review Produksi', variant: 'secondary', color: '#8B5CF6' },
    published: { label: 'Baru Masuk', variant: 'info', color: '#3B82F6' },
    on_progress: { label: 'Sedang Produksi', variant: 'warning', color: '#F59E0B' },
    selesai_produksi: { label: 'Selesai Produksi', variant: 'success', color: '#22C55E' },
    siap_dikirim: { label: 'Siap Dikirim', variant: 'info', color: '#06B6D4' },
    sudah_dikirim: { label: 'Sudah Dikirim', variant: 'secondary', color: '#6366F1' },
    selesai: { label: 'Selesai', variant: 'success', color: '#10B981' },
    delay: { label: 'Delay', variant: 'destructive', color: '#EF4444' },
    hold: { label: 'Hold', variant: 'warning', color: '#F97316' },
};

const PROGRESS_STATUS = {
    pending: { label: 'Pending', variant: 'outline' },
    on_progress: { label: 'On Progress', variant: 'warning' },
    selesai: { label: 'Selesai', variant: 'success' },
    skipped: { label: 'Skipped', variant: 'secondary' },
};

const FIELD_LABELS = {
    '_unlock': 'Membuka Kunci (Unlock) PO',
    '_relock': 'Mengunci Kembali (Re-lock) PO',
    'nama_po': 'Nama PO',
    'tanggal_masuk': 'Tanggal Masuk',
    'deadline_customer': 'Deadline Customer',
    'start_production_date': 'Mulai Produksi',
    'end_production_date': 'Selesai Produksi',
    'catatan': 'Catatan PO',
    'total_tagihan': 'Total Tagihan',
    'pembayaran_diedit': 'Edit Pembayaran',
};

function UnlockDialog({ order, open, onOpenChange, canUnlock }) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });
    function submit(e) {
        e.preventDefault();
        post(route('orders.unlock', order.id), { onSuccess: () => onOpenChange(false), preserveScroll: true });
    }
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>{canUnlock ? 'Unlock PO' : 'Minta Unlock PO'}</DialogTitle>
                        <DialogDescription>
                            {canUnlock
                                ? 'Setelah unlock, PO bisa diubah. Setiap perubahan akan tercatat di Change Log. Re-lock setelah selesai edit.'
                                : 'Anda mengajukan permohonan untuk membuka kunci PO ini. Setelah disetujui oleh Owner atau Supervisor, PO baru dapat diubah.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="py-4">
                        <Label>Alasan Unlock <span className="text-destructive">*</span></Label>
                        <Textarea value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={3} className="mt-1.5" placeholder="Contoh: Customer minta tambah ukuran, deadline diundur, dll" />
                        {errors.reason && <p className="mt-1 text-xs text-destructive">{errors.reason}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>{canUnlock ? 'Unlock' : 'Ajukan Unlock'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RelockDialog({ order, open, onOpenChange, canUnlock }) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });
    function submit(e) {
        e.preventDefault();
        post(route('orders.relock', order.id), { onSuccess: () => onOpenChange(false), preserveScroll: true });
    }
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>{canUnlock ? 'Re-lock PO' : 'Minta Re-lock PO'}</DialogTitle>
                        <DialogDescription>
                            {canUnlock
                                ? 'Kunci kembali PO ini agar tidak bisa diubah secara tidak sengaja.'
                                : 'Anda mengajukan permohonan untuk mengunci kembali PO ini. Setelah disetujui oleh Owner atau Supervisor, PO akan dikunci kembali.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="py-4">
                        <Label>Alasan Re-lock <span className="text-destructive">*</span></Label>
                        <Textarea value={data.reason} onChange={(e) => setData('reason', e.target.value)} rows={3} className="mt-1.5" placeholder="Contoh: Edit selesai, data sudah sesuai, dll" required={!canUnlock} />
                        {errors.reason && <p className="mt-1 text-xs text-destructive">{errors.reason}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>{canUnlock ? 'Re-lock' : 'Ajukan Re-lock'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CompareVersionsDialog({ order, versions = [], open, onOpenChange, initialV1, initialV2 }) {
    const [v1, setV1] = useState(initialV1 ? String(initialV1) : '');
    const [v2, setV2] = useState(initialV2 ? String(initialV2) : '');
    const [compareData, setCompareData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (initialV1) setV1(String(initialV1));
        if (initialV2) setV2(String(initialV2));
    }, [initialV1, initialV2]);

    const fetchComparison = (ver1, ver2) => {
        if (!ver1 || !ver2) return;
        setLoading(true);
        setError(null);
        setCompareData(null);

        fetch(route('orders.versions.compare', { order: order.id, v1: ver1, v2: ver2 }))
            .then(res => {
                if (!res.ok) throw new Error('Gagal memuat data perbandingan');
                return res.json();
            })
            .then(data => {
                setCompareData(data);
                setLoading(false);
            })
            .catch(err => {
                setError(err.message);
                setLoading(false);
            });
    };

    useEffect(() => {
        if (open && v1 && v2) {
            fetchComparison(v1, v2);
        }
    }, [open, v1, v2]);

    const formatDiffValue = (field, val) => {
        if (val === null || val === undefined || val === '') return '—';
        if (typeof val === 'boolean') return val ? 'Ya' : 'Tidak';
        
        const num = Number(val);
        if (!isNaN(num) && (
            field.includes('tagihan') || 
            field.includes('harga') || 
            field.includes('subtotal') || 
            field.includes('amount') || 
            (field.includes('discount_value') && !field.includes('type'))
        )) {
            return formatRupiah(num);
        }
        return String(val);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-4xl max-h-[85vh] flex flex-col p-6 overflow-hidden">
                <DialogHeader className="pb-4 border-b">
                    <DialogTitle className="text-lg font-bold text-slate-900">Perbandingan Versi Detail PO</DialogTitle>
                    <DialogDescription>
                        Bandingkan perubahan data PO secara granular antar versi snapshot.
                    </DialogDescription>
                </DialogHeader>

                <div className="flex flex-wrap items-end gap-4 py-4 bg-slate-50 p-4 rounded-xl border border-slate-100 mt-2">
                    <div className="flex-1 min-w-[200px]">
                        <Label className="text-xs font-semibold text-slate-600 mb-1.5 block">Versi Pembanding (Lama)</Label>
                        <Select value={v1} onValueChange={(val) => setV1(val)}>
                            <SelectTrigger className="w-full bg-white">
                                <SelectValue placeholder="Pilih Versi" />
                            </SelectTrigger>
                            <SelectContent>
                                {versions.map((ver) => (
                                    <SelectItem key={ver.version} value={String(ver.version)}>
                                        Versi {ver.version} ({formatDateTime(ver.created_at)} - {ver.creator?.name || 'Sistem'})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="flex items-center justify-center pb-2.5">
                        <span className="text-slate-400 font-bold">VS</span>
                    </div>

                    <div className="flex-1 min-w-[200px]">
                        <Label className="text-xs font-semibold text-slate-600 mb-1.5 block">Versi Target (Baru)</Label>
                        <Select value={v2} onValueChange={(val) => setV2(val)}>
                            <SelectTrigger className="w-full bg-white">
                                <SelectValue placeholder="Pilih Versi" />
                            </SelectTrigger>
                            <SelectContent>
                                {versions.map((ver) => (
                                    <SelectItem key={ver.version} value={String(ver.version)}>
                                        Versi {ver.version} ({formatDateTime(ver.created_at)} - {ver.creator?.name || 'Sistem'})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="flex-1 overflow-y-auto min-h-[300px] mt-4 pr-1">
                    {loading && (
                        <div className="flex flex-col items-center justify-center py-20 space-y-3">
                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-slate-200 border-t-blue-600" />
                            <p className="text-sm font-medium text-slate-500">Memuat data perbandingan...</p>
                        </div>
                    )}

                    {error && (
                        <div className="bg-destructive/10 border border-destructive/20 text-destructive text-sm rounded-xl p-4 flex items-center gap-2">
                            <XCircle className="h-5 w-5 shrink-0" />
                            <p>{error}</p>
                        </div>
                    )}

                    {!loading && !error && compareData && (
                        <div className="space-y-4">
                            <div className="grid grid-cols-2 gap-4 text-xs bg-slate-50/50 p-3 rounded-lg border border-slate-100">
                                <div>
                                    <span className="font-semibold text-slate-500 block mb-1">Catatan Versi {compareData.v1.version}:</span>
                                    <p className="text-slate-700 italic">"{compareData.v1.change_reason || '—'}"</p>
                                    <span className="text-[10px] text-slate-400 block mt-1">Oleh: {compareData.v1.creator || 'Sistem'} · {formatDateTime(compareData.v1.created_at)}</span>
                                </div>
                                <div className="border-l pl-4">
                                    <span className="font-semibold text-slate-500 block mb-1">Catatan Versi {compareData.v2.version}:</span>
                                    <p className="text-slate-700 italic">"{compareData.v2.change_reason || '—'}"</p>
                                    <span className="text-[10px] text-slate-400 block mt-1">Oleh: {compareData.v2.creator || 'Sistem'} · {formatDateTime(compareData.v2.created_at)}</span>
                                </div>
                            </div>

                            {compareData.diffs.length === 0 ? (
                                <div className="flex flex-col items-center justify-center py-16 text-center">
                                    <CheckCircle2 className="h-12 w-12 text-emerald-500 mb-3" />
                                    <h4 className="text-sm font-bold text-slate-800">Tidak Ada Perbedaan</h4>
                                    <p className="text-xs text-slate-500 max-w-md mt-1">
                                        Seluruh data PO di antara kedua versi ini identik. Tidak ada perubahan yang terdeteksi.
                                    </p>
                                </div>
                            ) : (
                                <div className="border rounded-xl overflow-hidden bg-white shadow-sm">
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs border-collapse">
                                            <thead>
                                                <tr className="border-b bg-slate-50/80">
                                                    <th className="p-3 text-left font-semibold text-slate-600 w-1/3">Elemen / Kolom</th>
                                                    <th className="p-3 text-left font-semibold text-red-800 bg-red-50/30 w-1/3">Versi {compareData.v1.version} (Lama)</th>
                                                    <th className="p-3 text-left font-semibold text-emerald-800 bg-emerald-50/30 w-1/3">Versi {compareData.v2.version} (Baru)</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {compareData.diffs.map((diff, index) => (
                                                    <tr key={index} className="hover:bg-slate-50/30 transition-colors">
                                                        <td className="p-3 font-semibold text-slate-700">{diff.label}</td>
                                                        <td className="p-3 text-slate-600 bg-red-50/10 line-through">
                                                            {formatDiffValue(diff.field, diff.old)}
                                                        </td>
                                                        <td className="p-3 text-slate-900 bg-emerald-50/10 font-bold">
                                                            {formatDiffValue(diff.field, diff.new)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}

                    {!loading && !compareData && !error && (
                        <div className="flex flex-col items-center justify-center py-20 text-center">
                            <AlertTriangle className="h-10 w-10 text-amber-500 mb-2" />
                            <p className="text-sm font-semibold text-slate-700">Pilih dua versi untuk dibandingkan</p>
                            <p className="text-xs text-slate-500 mt-1">Tentukan versi pembanding dan target di atas.</p>
                        </div>
                    )}
                </div>

                <DialogFooter className="pt-4 border-t mt-4 flex justify-end">
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}


function PaymentTypeInfo({ selectedJp, amount }) {
    if (!selectedJp) return null;

    return (
        <div className="sm:col-span-2 p-3 rounded-lg border text-xs flex flex-col gap-2 bg-slate-50 border-slate-200">
            <div className="flex items-start gap-2.5">
                {selectedJp.efek_tagihan === 'penambahan' && (
                    <>
                        <AlertTriangle className="h-4 w-4 text-amber-500 mt-0.5 flex-shrink-0" />
                        <div>
                            <p className="font-semibold text-amber-900">Menaikkan Total Tagihan PO</p>
                            <p className="text-slate-600 mt-0.5">
                                Tipe <strong>{selectedJp.nama}</strong> bertindak sebagai biaya tambahan (misal: Ongkir, Penambahan Produk).
                                Menginput ini akan menambah harga keseluruhan PO sebesar <strong>{formatRupiah(amount)}</strong>.
                            </p>
                        </div>
                    </>
                )}
                {selectedJp.efek_tagihan === 'pengurangan' && (
                    <>
                        <AlertTriangle className="h-4 w-4 text-rose-500 mt-0.5 flex-shrink-0" />
                        <div>
                            <p className="font-semibold text-rose-900">Menurunkan Total Tagihan PO</p>
                            <p className="text-slate-600 mt-0.5">
                                Tipe <strong>{selectedJp.nama}</strong> bertindak sebagai potongan tagihan (misal: Return/Diskon, Cashback).
                                Menginput ini akan memotong total harga keseluruhan PO sebesar <strong>{formatRupiah(amount)}</strong>.
                            </p>
                        </div>
                    </>
                )}
                {selectedJp.efek_tagihan === 'netral' && (
                    <>
                        <CheckCircle2 className="h-4 w-4 text-emerald-500 mt-0.5 flex-shrink-0" />
                        <div>
                            <p className="font-semibold text-emerald-950">Pembayaran Kas (Mengurangi Sisa Tagihan)</p>
                            <p className="text-slate-600 mt-0.5">
                                Tipe <strong>{selectedJp.nama}</strong> bertindak sebagai realisasi pembayaran (DP / Pelunasan).
                                Menginput ini akan langsung mengurangi sisa pembayaran PO sebesar <strong>{formatRupiah(amount)}</strong> tanpa mengubah total nilai PO.
                            </p>
                        </div>
                    </>
                )}
            </div>
            {selectedJp.deskripsi && (
                <div className="mt-1 pt-1.5 border-t border-slate-200 text-slate-500">
                    <strong className="text-slate-700">Keterangan:</strong> {selectedJp.deskripsi}
                </div>
            )}
        </div>
    );
}

function AddPaymentDialog({ order, open, onOpenChange, banks, jenis_pembayarans = [] }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        master_jenis_pembayaran_id: '',
        amount: 0,
        payment_date: new Date().toISOString().split('T')[0],
        bank_id: '',
        notes: '',
        customer_bank_name: '',
        customer_bank_account: '',
    });
    function submit(e) {
        e.preventDefault();
        post(route('orders.payments.store', order.id), {
            preserveScroll: true,
            onSuccess: () => { reset(); onOpenChange(false); },
        });
    }

    const selectedJp = jenis_pembayarans.find(jp => String(jp.id) === String(data.master_jenis_pembayaran_id));

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="right" className="w-full sm:max-w-md">
                <form onSubmit={submit}>
                    <SheetHeader>
                        <SheetTitle>Tambah Pembayaran</SheetTitle>
                    </SheetHeader>
                    <div className="grid grid-cols-1 gap-3 py-4 sm:grid-cols-2">
                        <div>
                            <Label>Tipe</Label>
                            <Select value={data.master_jenis_pembayaran_id} onValueChange={(v) => setData('master_jenis_pembayaran_id', v)}>
                                <SelectTrigger className="mt-1.5"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {jenis_pembayarans.map((jp) => (
                                        <SelectItem key={jp.id} value={jp.id}>{jp.nama}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors.master_jenis_pembayaran_id && <p className="text-xs text-destructive">{errors.master_jenis_pembayaran_id}</p>}
                        </div>
                        <div>
                            <Label>Nominal</Label>
                            <Input type="number" min={0} value={data.amount === 0 ? '' : data.amount} onChange={(e) => setData('amount', e.target.value === '' ? 0 : Number(e.target.value))} className="mt-1.5" />
                            {errors.amount && <p className="text-xs text-destructive">{errors.amount}</p>}
                        </div>
                        <div>
                            <Label>Tanggal</Label>
                            <Input type="date" value={data.payment_date} onChange={(e) => setData('payment_date', e.target.value)} className="mt-1.5" />
                        </div>
                        <div>
                            <Label>Bank <span className="text-destructive">*</span></Label>
                            <Select value={data.bank_id} onValueChange={(v) => setData('bank_id', v)}>
                                <SelectTrigger className="mt-1.5"><SelectValue placeholder="Pilih Bank..." /></SelectTrigger>
                                <SelectContent>
                                    {banks.map((b) => (<SelectItem key={b.id} value={b.id}>{b.bank} {b.nomor_rekening} {b.atas_nama ? `— a.n. ${b.atas_nama}` : ''}</SelectItem>))}
                                </SelectContent>
                            </Select>
                            {errors.bank_id && <p className="text-xs text-destructive">{errors.bank_id}</p>}
                        </div>

                        <PaymentTypeInfo selectedJp={selectedJp} amount={data.amount} />

                        {selectedJp && ['cashback', 'return'].includes(selectedJp.nama.toLowerCase()) && (
                            <>
                                <div>
                                    <Label>Bank Customer (Tujuan Transfer) <span className="text-destructive">*</span></Label>
                                    <Input 
                                        type="text" 
                                        value={data.customer_bank_name} 
                                        onChange={(e) => setData('customer_bank_name', e.target.value)} 
                                        className="mt-1.5" 
                                        placeholder="Contoh: BCA, MANDIRI"
                                        required={['cashback', 'return'].includes(selectedJp.nama.toLowerCase())}
                                    />
                                    {errors.customer_bank_name && <p className="text-xs text-destructive">{errors.customer_bank_name}</p>}
                                </div>
                                <div>
                                    <Label>Nomor Rekening Customer <span className="text-destructive">*</span></Label>
                                    <Input 
                                        type="text" 
                                        value={data.customer_bank_account} 
                                        onChange={(e) => setData('customer_bank_account', e.target.value)} 
                                        className="mt-1.5" 
                                        placeholder="Masukkan nomor rekening..."
                                        required={['cashback', 'return'].includes(selectedJp.nama.toLowerCase())}
                                    />
                                    {errors.customer_bank_account && <p className="text-xs text-destructive">{errors.customer_bank_account}</p>}
                                </div>
                            </>
                        )}

                        <div className="sm:col-span-2">
                            <Label>Catatan</Label>
                            <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} className="mt-1.5" />
                        </div>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 pt-4 border-t mt-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>Simpan</Button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>
    );
}

function EditPaymentDialog({ payment, open, onOpenChange, banks, jenis_pembayarans = [] }) {
    const { data, setData, put, processing, errors } = useForm({
        master_jenis_pembayaran_id: '',
        amount: 0,
        payment_date: '',
        bank_id: '',
        notes: '',
        customer_bank_name: '',
        customer_bank_account: '',
        change_reason: '',
    });

    useEffect(() => {
        if (payment) {
            setData({
                master_jenis_pembayaran_id: payment.master_jenis_pembayaran_id ? String(payment.master_jenis_pembayaran_id) : '',
                amount: payment.amount || 0,
                payment_date: payment.payment_date ? payment.payment_date.split('T')[0] : '',
                bank_id: payment.bank_id ? String(payment.bank_id) : '',
                notes: payment.notes || '',
                customer_bank_name: payment.customer_bank_name || '',
                customer_bank_account: payment.customer_bank_account || '',
                change_reason: '',
            });
        }
    }, [payment, open]);

    function submit(e) {
        e.preventDefault();
        put(route('invoices.payments.update', payment.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    const selectedJp = jenis_pembayarans.find(jp => String(jp.id) === String(data.master_jenis_pembayaran_id));

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="right" className="w-full sm:max-w-md">
                <form onSubmit={submit}>
                    <SheetHeader>
                        <SheetTitle>Edit Pembayaran</SheetTitle>
                    </SheetHeader>
                    <div className="grid grid-cols-1 gap-3 py-4 sm:grid-cols-2">
                        <div>
                            <Label>Tipe</Label>
                            <Select value={data.master_jenis_pembayaran_id} onValueChange={(v) => setData('master_jenis_pembayaran_id', v)}>
                                <SelectTrigger className="mt-1.5"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {jenis_pembayarans.map((jp) => (
                                        <SelectItem key={jp.id} value={String(jp.id)}>{jp.nama}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors.master_jenis_pembayaran_id && <p className="text-xs text-destructive">{errors.master_jenis_pembayaran_id}</p>}
                        </div>
                        <div>
                            <Label>Nominal</Label>
                            <Input type="number" min={0} value={data.amount === 0 ? '' : data.amount} onChange={(e) => setData('amount', e.target.value === '' ? 0 : Number(e.target.value))} className="mt-1.5" />
                            {errors.amount && <p className="text-xs text-destructive">{errors.amount}</p>}
                        </div>
                        <div>
                            <Label>Tanggal</Label>
                            <Input type="date" value={data.payment_date} onChange={(e) => setData('payment_date', e.target.value)} className="mt-1.5" />
                            {errors.payment_date && <p className="text-xs text-destructive">{errors.payment_date}</p>}
                        </div>
                        <div>
                            <Label>Bank <span className="text-destructive">*</span></Label>
                            <Select value={data.bank_id} onValueChange={(v) => setData('bank_id', v)}>
                                <SelectTrigger className="mt-1.5"><SelectValue placeholder="Pilih Bank..." /></SelectTrigger>
                                <SelectContent>
                                    {banks.map((b) => (<SelectItem key={b.id} value={String(b.id)}>{b.bank} {b.nomor_rekening} {b.atas_nama ? `— a.n. ${b.atas_nama}` : ''}</SelectItem>))}
                                </SelectContent>
                            </Select>
                            {errors.bank_id && <p className="text-xs text-destructive">{errors.bank_id}</p>}
                        </div>

                        <PaymentTypeInfo selectedJp={selectedJp} amount={data.amount} />

                        {selectedJp && ['cashback', 'return'].includes(selectedJp.nama.toLowerCase()) && (
                            <>
                                <div>
                                    <Label>Bank Customer (Tujuan Transfer) <span className="text-destructive">*</span></Label>
                                    <Input 
                                        type="text" 
                                        value={data.customer_bank_name} 
                                        onChange={(e) => setData('customer_bank_name', e.target.value)} 
                                        className="mt-1.5" 
                                        placeholder="Contoh: BCA, MANDIRI"
                                        required={['cashback', 'return'].includes(selectedJp.nama.toLowerCase())}
                                    />
                                    {errors.customer_bank_name && <p className="text-xs text-destructive">{errors.customer_bank_name}</p>}
                                </div>
                                <div>
                                    <Label>Nomor Rekening Customer <span className="text-destructive">*</span></Label>
                                    <Input 
                                        type="text" 
                                        value={data.customer_bank_account} 
                                        onChange={(e) => setData('customer_bank_account', e.target.value)} 
                                        className="mt-1.5" 
                                        placeholder="Masukkan nomor rekening..."
                                        required={['cashback', 'return'].includes(selectedJp.nama.toLowerCase())}
                                    />
                                    {errors.customer_bank_account && <p className="text-xs text-destructive">{errors.customer_bank_account}</p>}
                                </div>
                            </>
                        )}

                        <div className="sm:col-span-2">
                            <Label>Catatan</Label>
                            <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} className="mt-1.5" />
                            {errors.notes && <p className="text-xs text-destructive">{errors.notes}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label>Alasan Perubahan <span className="text-destructive">*</span></Label>
                            <Textarea value={data.change_reason} onChange={(e) => setData('change_reason', e.target.value)} rows={2} className="mt-1.5" placeholder="Sebutkan detail & alasan perubahan pembayaran" required />
                            {errors.change_reason && <p className="text-xs text-destructive">{errors.change_reason}</p>}
                        </div>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 pt-4 border-t mt-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>Simpan Perubahan</Button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>
    );
}

function TimelineForm({ order, onDone }) {
    const { data, setData, patch, processing } = useForm({
        start_production_date: order.start_production_date?.slice(0, 10) ?? '',
        end_production_date: order.end_production_date?.slice(0, 10) ?? '',
    });

    function submit(e) {
        e.preventDefault();
        patch(route('orders.timeline.update', order.id), { onSuccess: onDone });
    }

    return (
        <form onSubmit={submit} className="space-y-2 pt-2 border-t border-slate-100">
            <div className="flex justify-between items-center gap-2">
                <span className="text-muted-foreground text-sm">Mulai Produksi</span>
                <Input type="date" value={data.start_production_date} onChange={(e) => setData('start_production_date', e.target.value)} className="h-7 text-xs w-36" />
            </div>
            <div className="flex justify-between items-center gap-2">
                <span className="text-muted-foreground text-sm">Selesai Produksi</span>
                <Input type="date" value={data.end_production_date} onChange={(e) => setData('end_production_date', e.target.value)} className="h-7 text-xs w-36" />
            </div>
            <div className="flex gap-2 justify-end pt-1">
                <Button type="button" size="sm" variant="ghost" onClick={onDone}>Batal</Button>
                <Button type="submit" size="sm" disabled={processing}>Simpan</Button>
            </div>
        </form>
    );
}

function UpdateShippingDialog({ order, open, onOpenChange, ekspedisis = [] }) {
    const { data, setData, patch, processing, errors, reset } = useForm({
        ekspedisi_id: order.ekspedisi_id ?? '',
        no_resi: order.no_resi ?? '',
    });

    useEffect(() => {
        if (open) {
            setData({
                ekspedisi_id: order.ekspedisi_id ?? '',
                no_resi: order.no_resi ?? '',
            });
        }
    }, [open, order]);

    function submit(e) {
        e.preventDefault();
        patch(route('orders.shipping.update', order.id), {
            transform: (data) => ({
                ...data,
                ekspedisi_id: data.ekspedisi_id === 'none' || !data.ekspedisi_id ? null : data.ekspedisi_id,
            }),
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="right" className="w-full sm:max-w-md">
                <form onSubmit={submit}>
                    <SheetHeader>
                        <SheetTitle>Edit Informasi Pengiriman</SheetTitle>
                    </SheetHeader>
                    <div className="space-y-3 py-4">
                        <div>
                            <Label>Ekspedisi</Label>
                            <Select value={data.ekspedisi_id || 'none'} onValueChange={(v) => setData('ekspedisi_id', v)}>
                                <SelectTrigger className="mt-1.5"><SelectValue placeholder="Pilih Ekspedisi..." /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">-- Tanpa Ekspedisi --</SelectItem>
                                    {ekspedisis.map((eks) => (
                                        <SelectItem key={eks.id} value={String(eks.id)}>{eks.nama}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors.ekspedisi_id && <p className="text-xs text-destructive">{errors.ekspedisi_id}</p>}
                        </div>
                        <div>
                            <Label>Nomor Resi / Keterangan</Label>
                            <Input value={data.no_resi} onChange={(e) => setData('no_resi', e.target.value)} className="mt-1.5" placeholder="Masukkan nomor resi..." />
                            {errors.no_resi && <p className="text-xs text-destructive">{errors.no_resi}</p>}
                        </div>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 pt-4 border-t mt-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>Simpan</Button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>
    );
}

export default function OrderPreview({ order, can, dp_info = null, printings = [], banks = [], jenis_pembayarans = [], versions = [], ekspedisis = [] }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [openUnlock, setOpenUnlock] = useState(false);
    const [openRelock, setOpenRelock] = useState(false);
    const [openPayment, setOpenPayment] = useState(false);
    const [openShipping, setOpenShipping] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);

    const canEditShipping = user && (
        user.is_superadmin ||
        user.permissions?.includes('order.update') ||
        user.permissions?.includes('production.update-progress')
    );
    const [editTimeline, setEditTimeline] = useState(false);
    const [openEditPayment, setOpenEditPayment] = useState(false);
    const [selectedPayment, setSelectedPayment] = useState(null);
    const [copied, setCopied] = useState(false);
    const [openCompare, setOpenCompare] = useState(false);
    const [selectedV1, setSelectedV1] = useState('');
    const [selectedV2, setSelectedV2] = useState('');
    const [activeSection, setActiveSection] = useState('ringkasan');
    const [collapsedSections, setCollapsedSections] = useState({
        pelanggan: false,
        timeline: false,
        pembayaran: false,
        changeLog: false,
        versionHistory: false,
        detailPo: false,
        items: false,
        progress: false,
        rijekRefund: false,
    });

    const copyToClipboard = () => {
        navigator.clipboard.writeText(`${window.location.origin}/track/${order.no_po}`);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    const toggleSection = (section) => {
        setCollapsedSections(prev => ({
            ...prev,
            [section]: !prev[section]
        }));
    };

    const isLocked = order.status_po !== 'draft' && (!order.lock_status || order.lock_status.is_locked);

    const st = STATUS_LABEL[order.status_po] ?? { label: order.status_po, variant: 'outline' };
    const pendingPayments = (order.payments ?? []).filter(p => !p.verified_at);
    const isDeduction = (p) => {
        if (p.master_jenis_pembayaran) return p.master_jenis_pembayaran.tipe_keuangan === 'pengeluaran';
        return ['cashback', 'return'].includes(p.payment_type);
    };
    const pendingPaid = Math.max(0, pendingPayments.reduce((s, p) => s + (isDeduction(p) ? -Number(p.amount) : Number(p.amount)), 0));

    const invoice = order.invoices?.[0];

    // Use server-computed values (dp_info) to stay in sync with backend publish logic.
    // Falls back to client calculation if dp_info is absent (e.g., older cached page).
    const totalTagihan = dp_info ? Number(dp_info.total_tagihan) : Number(order.total_tagihan || 0);
    const totalPaid = dp_info ? Number(dp_info.total_paid) : Math.max(0, (order.payments ?? []).filter(p => p.verified_at).reduce((s, p) => s + (isDeduction(p) ? -Number(p.amount) : Number(p.amount)), 0));
    const minDpPercentage = dp_info ? Number(dp_info.min_dp_percentage) : (order.brand?.min_dp_percentage != null ? Number(order.brand.min_dp_percentage) : 0.50);
    const minDp = dp_info ? Number(dp_info.min_dp) : totalTagihan * minDpPercentage;
    const isDpSufficient = dp_info ? Boolean(dp_info.is_sufficient) : (totalPaid >= minDp || order.is_dp_bypassed);
    const sisaTagihan = (order.is_lunas || order.is_special_order) ? 0 : Math.max(0, totalTagihan - totalPaid);

    // Financial breakdown calculations
    const grossSubtotal = (order.items ?? []).reduce((s, x) => s + (Number(x.quantity) * Number(x.harga_satuan)), 0);
    const itemDiskonSum = (order.items ?? []).reduce((s, x) => s + Number(x.discount_amount || 0), 0);
    const invoiceDiskonValue = invoice ? Number(invoice.diskon_value || 0) : 0;
    const invoiceDiskonNominal = invoice && invoice.diskon_type === 'persen'
        ? (grossSubtotal * invoiceDiskonValue / 100)
        : invoiceDiskonValue;
    const totalDiskon = itemDiskonSum > 0 ? itemDiskonSum : invoiceDiskonNominal;

    const additionPayments = (order.payments ?? []).filter(p => p.verified_at && p.payment_type === 'tambahan_produk');
    const cashbackPayments = (order.payments ?? []).filter(p => p.verified_at && p.payment_type === 'cashback');
    const returnPayments = (order.payments ?? []).filter(p => p.verified_at && p.payment_type === 'return');
    const ongkirPayments = (order.payments ?? []).filter(p => p.verified_at && p.payment_type === 'ongkir');

    const totalAddition = additionPayments.reduce((s, x) => s + Number(x.amount), 0);
    const totalCashback = cashbackPayments.reduce((s, x) => s + Number(x.amount), 0);
    const totalReturn = returnPayments.reduce((s, x) => s + Number(x.amount), 0);

    function bypassDp() {
        if (!confirm(order.is_dp_bypassed ? 'Nonaktifkan bypass DP?' : 'Bypass minimal DP untuk PO ini?')) return;
        router.post(route('orders.bypass-dp', order.id), {}, { preserveScroll: true });
    }

    function publish() {
        const isFreeOngkir = order.is_free_ongkir || order.tipe_pengiriman === 'free_ongkir';
        const isPickupCod = order.tipe_pengiriman === 'pickup_cod';
        if (!isFreeOngkir && !isPickupCod && Number(order.ongkir) <= 0) {
            alert('PO tidak bisa diterbitkan. Harap edit PO terlebih dahulu untuk mengisi Biaya Ongkir atau memilih Gratis Ongkir / Ambil di Tempat.');
            return;
        }
        if (!isDpSufficient) {
            alert(
                `PO tidak bisa diterbitkan.\n\n` +
                `Pembayaran terverifikasi: ${new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(totalPaid)}\n` +
                `Minimal DP ${(minDpPercentage * 100).toFixed(0)}%: ${new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(minDp)}\n\n` +
                `Pastikan Admin Keuangan telah memvalidasi pembayaran DP.`
            );
            return;
        }
        if (!confirm('Terbitkan PO sekarang? Setelah dipublish, PO masuk dashboard produksi dan tidak bisa dihapus.')) return;
        router.post(route('orders.publish', order.id), {}, { preserveScroll: true });
    }
    function repeatOrder() {
        const inputNama = window.prompt('Masukkan Nama Order untuk Repeat PO ini:', order.nama_po || '');
        if (inputNama === null) return;
        const newNamaPo = inputNama.trim();
        if (!newNamaPo) {
            alert('Nama PO tidak boleh kosong.');
            return;
        }
        router.post(route('orders.repeat', order.id), { nama_po: newNamaPo });
    }
    function doDelete() {
        router.delete(route('orders.destroy', order.id));
    }
    function toggleHold() {
        if (order.status_po === 'hold') {
            const hasStarted = (order.progress_details || []).some(d => ['on_progress', 'selesai', 'skipped'].includes(d.status));
            const targetStatus = hasStarted ? 'on_progress' : 'published';
            if (confirm('Apakah Anda yakin ingin mengaktifkan PO ini kembali?')) {
                router.put(route('produksi.move-status', order.id), { to_status: targetStatus });
            }
        } else {
            if (confirm('Apakah Anda yakin ingin menangguhkan (Hold) PO ini?')) {
                router.put(route('produksi.move-status', order.id), { to_status: 'hold' });
            }
        }
    }
    function completeOrder() {
        if (!confirm('Apakah Anda yakin ingin menyelesaikan pesanan ini? Status "Selesai" adalah terminal state yang tidak dapat diubah kembali.')) return;
        router.post(route('orders.complete', order.id), {}, { preserveScroll: true });
    }


    const rijekColumns = useMemo(() => [
        {
            id: 'tahapan',
            accessorFn: (r) => r.progress?.nama_progress || '',
            meta: { title: 'Tahapan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tahapan" />,
            cell: ({ row }) => <span className="font-medium">{row.original.progress?.nama_progress ?? '—'}</span>,
        },
        {
            id: 'jenis',
            accessorFn: (r) => `${r.jenis ?? ''} ${r.tingkat ?? ''}`,
            meta: { title: 'Jenis / Tingkat' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Jenis / Tingkat" />,
            cell: ({ row }) => (
                <div className="flex items-center gap-1">
                    <span className="capitalize">{row.original.jenis}</span>
                    <Badge
                        variant={row.original.tingkat === 'berat' ? 'destructive' : row.original.tingkat === 'sedang' ? 'warning' : 'outline'}
                        className="text-[9px] py-0 px-1 font-semibold uppercase"
                    >
                        {row.original.tingkat}
                    </Badge>
                </div>
            ),
        },
        {
            id: 'jumlah',
            accessorFn: (r) => Number(r.jumlah) || 0,
            meta: { title: 'Jumlah', cellClassName: 'text-right font-mono font-semibold text-amber-600' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Jumlah" className="justify-end" />,
            cell: ({ row }) => <span className="font-mono font-semibold text-amber-600">{row.original.jumlah} pcs</span>,
        },
        {
            id: 'kendala',
            accessorFn: (r) => r.kendala || '',
            meta: { title: 'Kendala' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Kendala" />,
            cell: ({ row }) => (
                <span className="text-muted-foreground max-w-[150px] truncate inline-block align-middle" title={row.original.kendala}>
                    {row.original.kendala}
                </span>
            ),
        },
        {
            id: 'penanganan',
            accessorFn: (r) => r.penanganan || '',
            meta: { title: 'Penanganan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Penanganan" />,
            cell: ({ row }) => (
                <span className="text-muted-foreground max-w-[150px] truncate inline-block align-middle" title={row.original.penanganan}>
                    {row.original.penanganan || '—'}
                </span>
            ),
        },
    ], []);

    const refundColumns = useMemo(() => [
        {
            id: 'refund_number',
            accessorFn: (r) => r.refund_number || '',
            meta: { title: 'No Refund', cellClassName: 'font-mono font-medium' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="No Refund" />,
            cell: ({ row }) => <span className="font-mono font-medium">{row.original.refund_number}</span>,
        },
        {
            id: 'jenis_masalah',
            accessorFn: (r) => r.jenis_masalah?.replace('_', ' ') || '',
            meta: { title: 'Jenis Masalah' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Jenis Masalah" />,
            cell: ({ row }) => <span className="capitalize">{row.original.jenis_masalah?.replace('_', ' ') || '—'}</span>,
        },
        {
            id: 'alasan',
            accessorFn: (r) => r.alasan || '',
            meta: { title: 'Alasan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Alasan" />,
            cell: ({ row }) => (
                <span className="text-muted-foreground max-w-[150px] truncate inline-block align-middle" title={row.original.alasan}>
                    {row.original.alasan}
                </span>
            ),
        },
        {
            id: 'jumlah_item',
            accessorFn: (r) => Number(r.jumlah_item) || 0,
            meta: { title: 'Qty Item', cellClassName: 'text-right font-mono' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Qty Item" className="justify-end" />,
            cell: ({ row }) => <span className="font-mono">{row.original.jumlah_item} pcs</span>,
        },
        {
            id: 'nominal_refund',
            accessorFn: (r) => Number(r.nominal_refund) || 0,
            meta: { title: 'Nominal', cellClassName: 'text-right font-mono font-semibold text-emerald-600' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Nominal" className="justify-end" />,
            cell: ({ row }) => <span className="font-mono font-semibold text-emerald-600">{formatRupiah(row.original.nominal_refund)}</span>,
        },
        {
            id: 'status',
            accessorFn: (r) => r.status || '',
            meta: { title: 'Status' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Status" />,
            cell: ({ row }) => (
                <Badge
                    variant={row.original.status === 'published' ? 'success' : row.original.status === 'rejected' ? 'destructive' : 'warning'}
                    className="text-[9px] py-0 px-1 font-semibold uppercase"
                >
                    {row.original.status}
                </Badge>
            ),
        },
    ], []);

    return (
        <AppLayout title={`Preview ${order.no_po}`}>
            <Head title={`PO ${order.no_po}`} />

            <div className="space-y-5">
                {/* Header */}
                <Card>
                    <CardHeader>
                        <div className="flex flex-col gap-3">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-2xl font-bold font-mono">{order.no_po}</h2>
                                    <Badge variant={st.variant}>{st.label}</Badge>
                                    {order.tipe_pengiriman === 'pickup_cod' ? (
                                        <Badge variant="outline" className="border-cyan-300 bg-cyan-50 text-cyan-800 font-extrabold">Ambil di Tempat / COD</Badge>
                                    ) : (order.is_free_ongkir || order.tipe_pengiriman === 'free_ongkir') ? (
                                        <Badge variant="success" className="bg-emerald-500 hover:bg-emerald-600">Free Ongkir</Badge>
                                    ) : null}
                                    {order.is_special_order && <Badge variant="warning" className="bg-amber-100 text-amber-800 border-amber-300 font-extrabold">PO Support</Badge>}
                                    {order.is_reseller_price && <Badge variant="outline" className="border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100">Harga Reseller</Badge>}
                                    {order.is_repeat_order && <Badge variant="outline"><RotateCw className="mr-1 h-3 w-3" />Repeat</Badge>}
                                    {order.status_po !== 'draft' && (
                                        isLocked ? (
                                            <Badge variant="secondary"><Lock className="mr-1 h-3 w-3" />Locked</Badge>
                                        ) : (
                                            <Badge variant="warning"><Unlock className="mr-1 h-3 w-3" />Unlocked</Badge>
                                        )
                                    )}
                                </div>
                                <h3 className="mt-1 text-lg font-medium">{order.nama_po}</h3>
                                <div className="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
                                    <span className="font-semibold text-slate-700 flex items-center gap-1.5">
                                        <ExternalLink className="h-3.5 w-3.5 text-slate-400" />
                                        Tracking Publik:
                                    </span>
                                    <a
                                        href={`/track/${order.no_po}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-mono bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-md px-2 py-0.5 text-blue-600 hover:text-blue-800 transition-colors flex items-center gap-1.5"
                                    >
                                        {window.location.origin}/track/{order.no_po}
                                    </a>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="h-6 w-6 text-slate-400 hover:text-slate-600 flex items-center justify-center rounded-md"
                                        onClick={copyToClipboard}
                                        title="Salin Link"
                                    >
                                        {copied ? <Check className="h-3.5 w-3.5 text-green-500" /> : <Copy className="h-3.5 w-3.5" />}
                                    </Button>
                                </div>
                            </div>

                            {/* KPI Strip */}
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 w-full border-t border-slate-100 pt-3">
                                <div>
                                    <p className="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">Total Tagihan</p>
                                    <p className="text-sm font-mono font-bold text-slate-800">{formatRupiah(totalTagihan)}</p>
                                </div>
                                <div>
                                    <p className="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">Terbayar</p>
                                    <p className="text-sm font-mono font-bold text-emerald-600">{formatRupiah(totalPaid)}</p>
                                </div>
                                <div>
                                    <p className="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">Sisa Tagihan</p>
                                    <p className="text-sm font-mono font-bold text-destructive">{formatRupiah(sisaTagihan)}</p>
                                </div>
                                <div>
                                    <p className="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">DP {Math.round(minDpPercentage * 100)}%</p>
                                    <p className={`text-sm font-mono font-bold ${isDpSufficient ? 'text-emerald-600' : 'text-amber-600'}`}>
                                        {totalTagihan > 0 ? Math.round((totalPaid / totalTagihan) * 100) : 0}%
                                    </p>
                                </div>
                            </div>
                        </div>
                    </CardHeader>
                </Card>

                {/* Action Bar + Section Nav (Sticky) */}
                <div className="sticky top-16 z-20 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white/90 dark:bg-slate-900/90 backdrop-blur px-3 py-2 shadow-sm flex flex-wrap items-center gap-2">
                    <nav className="flex items-center gap-1 overflow-x-auto">
                        {[
                            { key: 'ringkasan', label: 'Ringkasan' },
                            { key: 'item', label: 'Item Produk' },
                            { key: 'pembayaran', label: 'Pembayaran' },
                            { key: 'produksi', label: 'Produksi' },
                        ].map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => setActiveSection(t.key)}
                                className={`px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-colors ${activeSection === t.key ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'}`}
                            >
                                {t.label}
                            </button>
                        ))}
                    </nav>

<div className="flex flex-wrap items-center gap-2 ml-auto">
                                {/* 1. Primary Workflow Action (Standout) */}
                                {can?.publish && (
                                    <Button
                                        onClick={publish}
                                        size="sm"
                                        className={`font-semibold shadow-sm flex items-center gap-1.5 ${!isDpSufficient
                                                ? "opacity-60 cursor-not-allowed bg-slate-400 hover:bg-slate-400 text-white"
                                                : "bg-indigo-600 hover:bg-indigo-700 text-white"
                                            }`}
                                        title={!isDpSufficient ? `Pembayaran DP belum mencapai minimal ${(minDpPercentage * 100).toFixed(0)}%` : "Terbitkan PO ke Produksi"}
                                    >
                                        <Send className="h-3.5 w-3.5" /> Terbitkan
                                    </Button>
                                )}

                                {order.status_po === 'sudah_dikirim' && (user?.roles?.includes('admin_brand') || user?.roles?.includes('admin_reseller') || user?.roles?.includes('owner') || user?.roles?.includes('superadmin')) && (
                                    <Button
                                        onClick={completeOrder}
                                        size="sm"
                                        className="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold flex items-center gap-1.5 shadow-sm shadow-emerald-100 animate-pulse"
                                    >
                                        <CheckCircle2 className="h-3.5 w-3.5" /> Selesaikan Pesanan
                                    </Button>
                                )}

                                {/* 2. Edit Action */}
                                {can?.edit && (order.status_po !== 'selesai' || !isLocked) && (
                                    <Button asChild variant="outline" size="sm" className="font-medium text-slate-700 border-slate-200 hover:bg-slate-50">
                                        <Link href={route('orders.edit', order.id)}><Pencil className="h-3.5 w-3.5 mr-1" /> Edit</Link>
                                    </Button>
                                )}

                                {/* 3. Dokumen & Cetak Dropdown */}
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline" size="sm" className="font-medium text-slate-700 border-slate-200 hover:bg-slate-50 flex items-center gap-1.5">
                                            <FileText className="h-3.5 w-3.5 text-slate-500" />
                                            Dokumen & Cetak
                                            <ChevronDown className="h-3.5 w-3.5 text-slate-400" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-48 bg-white border border-slate-200 p-1 shadow-md rounded-lg z-50">
                                        <DropdownMenuItem asChild>
                                            <a href={route('orders.fo.preview', order.id)} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md">
                                                <Eye className="h-4 w-4 text-slate-400" /> Preview FO
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <a href={route('orders.fo.pdf', order.id)} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md">
                                                <Printer className="h-4 w-4 text-slate-400" /> Unduh FO PDF
                                            </a>
                                        </DropdownMenuItem>
                                        {order.invoices?.length > 0 && (
                                            <>
                                                <DropdownMenuSeparator className="my-1 border-t border-slate-100" />
                                                <DropdownMenuItem asChild>
                                                    <a href={route('invoice.public', order.invoices[0].invoice_number)} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md">
                                                        <Receipt className="h-4 w-4 text-slate-400" /> Lihat Invoice
                                                    </a>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem asChild>
                                                    <a href={route('invoice.public.pdf', order.invoices[0].invoice_number)} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md font-semibold text-indigo-600">
                                                        <Printer className="h-4 w-4 text-indigo-400" /> Cetak Invoice PDF
                                                    </a>
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>

                                {/* 4. Aksi Tambahan & Pengaturan Dropdown */}
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline" size="sm" className="font-medium text-slate-700 border-slate-200 hover:bg-slate-50 flex items-center gap-1.5" title="Aksi & Pengaturan PO">
                                            <Settings className="h-3.5 w-3.5 text-slate-500" />
                                            Aksi Lainnya
                                            <ChevronDown className="h-3.5 w-3.5 text-slate-400" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-52 bg-white border border-slate-200 p-1 shadow-md rounded-lg z-50">


                                        {/* Bypass DP */}
                                        {can?.bypass_dp && order.status_po === 'draft' && (!isDpSufficient || order.is_dp_bypassed || order.is_special_order) && (
                                            <DropdownMenuItem
                                                onClick={bypassDp}
                                                className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md"
                                            >
                                                <CreditCard className="h-4 w-4 text-slate-400" />
                                                {order.is_dp_bypassed ? 'Batalkan Bypass DP' : 'Bypass DP'}
                                            </DropdownMenuItem>
                                        )}

                                        {/* Repeat Order */}
                                        {can?.repeat && (
                                            <DropdownMenuItem
                                                onClick={repeatOrder}
                                                className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md"
                                            >
                                                <RotateCw className="h-4 w-4 text-slate-400" />
                                                Repeat Order
                                            </DropdownMenuItem>
                                        )}

                                        {/* Hold / Unhold PO */}
                                        {can?.hold && order.status_po !== 'draft' && order.status_po !== 'selesai' && (
                                            <DropdownMenuItem
                                                onClick={toggleHold}
                                                className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md"
                                            >
                                                {order.status_po === 'hold' ? (
                                                    <>
                                                        <CheckCircle2 className="h-4 w-4 text-emerald-500" />
                                                        Aktifkan PO Kembali
                                                    </>
                                                ) : (
                                                    <>
                                                        <AlertTriangle className="h-4 w-4 text-amber-500" />
                                                        Tangguhkan PO (Hold)
                                                    </>
                                                )}
                                            </DropdownMenuItem>
                                        )}

                                        {/* Unlock / Relock PO */}
                                        {order.status_po !== 'draft' && isLocked && (
                                            <DropdownMenuItem
                                                onClick={() => setOpenUnlock(true)}
                                                className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md"
                                                disabled={(order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy) && !can?.unlock}
                                            >
                                                <Unlock className="h-4 w-4 text-slate-400" />
                                                {can?.unlock ? 'Unlock PO' : (order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy) ? 'Menunggu Unlock' : 'Minta Unlock'}
                                            </DropdownMenuItem>
                                        )}

                                        {order.status_po !== 'draft' && !isLocked && (
                                            <DropdownMenuItem
                                                onClick={() => setOpenRelock(true)}
                                                className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-slate-700 hover:bg-slate-50 rounded-md"
                                                disabled={(order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy) && !can?.unlock}
                                            >
                                                <Lock className="h-4 w-4 text-slate-400" />
                                                {can?.unlock ? 'Re-lock PO' : (order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy) ? 'Menunggu Re-lock' : 'Minta Re-lock'}
                                            </DropdownMenuItem>
                                        )}

                                        {/* Danger zone / Delete */}
                                        {can?.delete && order.status_po !== 'selesai' && (
                                            <>
                                                <DropdownMenuSeparator className="my-1 border-t border-slate-100" />
                                                <DropdownMenuItem
                                                    onClick={() => setConfirmDelete(true)}
                                                    className="flex items-center gap-2 cursor-pointer py-1.5 px-2 text-sm text-rose-600 hover:bg-rose-50 rounded-md font-semibold"
                                                >
                                                    <Trash2 className="h-4 w-4 text-rose-500" />
                                                    Hapus PO
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                </div>

                {/* Banners for Unlock/Relock Approval Requests */}
                {(order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy) && (
                    <div className="rounded-2xl border border-amber-200 bg-amber-50/50 p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 text-amber-800 shadow-sm">
                        <div className="flex items-start gap-3">
                            <AlertTriangle className="h-5 w-5 text-amber-500 shrink-0 mt-0.5" />
                            <div className="space-y-1">
                                <h4 className="text-sm font-bold">Permohonan Unlock PO 🔓</h4>
                                <p className="text-xs text-amber-700 leading-relaxed font-medium">
                                    Diajukan oleh: <strong>{(order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy)?.name || 'Admin'}</strong>
                                    {((order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy)?.roles?.length > 0) &&
                                        ` (${(order.lock_status?.unlock_requested_by || order.lock_status?.unlockRequestedBy)?.roles[0].name})`}
                                    <br />
                                    Alasan: <span className="italic">"{order.lock_status?.unlock_request_reason || order.lock_status?.unlockRequestReason}"</span>
                                </p>
                            </div>
                        </div>
                        {can?.unlock && (
                            <div className="flex gap-2 self-end sm:self-center shrink-0">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="border-amber-300 hover:bg-amber-100/50"
                                    onClick={() => {
                                        if (confirm('Setujui permohonan unlock PO ini?')) {
                                            router.post(route('orders.unlock.approve', order.id), {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Setujui
                                </Button>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => {
                                        if (confirm('Tolak permohonan unlock PO ini?')) {
                                            router.post(route('orders.unlock.reject', order.id), {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Tolak
                                </Button>
                            </div>
                        )}
                    </div>
                )}

                {(order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy) && (
                    <div className="rounded-2xl border border-amber-200 bg-amber-50/50 p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 text-amber-800 shadow-sm">
                        <div className="flex items-start gap-3">
                            <AlertTriangle className="h-5 w-5 text-amber-500 shrink-0 mt-0.5" />
                            <div className="space-y-1">
                                <h4 className="text-sm font-bold">Permohonan Re-lock PO 🔒</h4>
                                <p className="text-xs text-amber-700 leading-relaxed font-medium">
                                    Diajukan oleh: <strong>{(order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy)?.name || 'Admin'}</strong>
                                    {((order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy)?.roles?.length > 0) &&
                                        ` (${(order.lock_status?.relock_requested_by || order.lock_status?.relockRequestedBy)?.roles[0].name})`}
                                </p>
                                {(order.lock_status?.relock_request_reason || order.lock_status?.relockRequestReason) && (
                                    <p className="text-xs text-amber-800 italic mt-1 leading-relaxed">
                                        Alasan: "{order.lock_status?.relock_request_reason || order.lock_status?.relockRequestReason}"
                                    </p>
                                )}
                            </div>
                        </div>
                        {can?.unlock && (
                            <div className="flex gap-2 self-end sm:self-center shrink-0">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="border-amber-300 hover:bg-amber-100/50"
                                    onClick={() => {
                                        if (confirm('Setujui permohonan re-lock PO ini?')) {
                                            router.post(route('orders.relock.approve', order.id), {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Setujui
                                </Button>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => {
                                        if (confirm('Tolak permohonan re-lock PO ini?')) {
                                            router.post(route('orders.relock.reject', order.id), {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Tolak
                                </Button>
                            </div>
                        )}
                    </div>
                )}

                {/* Banner Mode Koreksi untuk PO Selesai yang sedang di-unlock */}
                {order.status_po === 'selesai' && !isLocked && (
                    <div className="rounded-2xl border border-blue-200 bg-blue-50/70 p-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 text-blue-900 shadow-sm">
                        <div className="flex items-start gap-3">
                            <Unlock className="h-5 w-5 text-blue-600 shrink-0 mt-0.5" />
                            <div className="space-y-0.5">
                                <h4 className="text-sm font-bold text-blue-950">PO Selesai Dalam Mode Koreksi (Unlocked) 🔓</h4>
                                <p className="text-xs text-blue-800 leading-relaxed font-medium">
                                    Izin unlock telah aktif. Anda dapat mengubah data PO serta menambah, mengedit, atau menghapus transaksi pembayaran.
                                    {can?.unlock ? ' Pastikan melakukan Re-lock PO setelah selesai.' : ' Minta Superadmin untuk melakukan Re-lock setelah selesai.'}
                                </p>
                            </div>
                        </div>
                        {can?.unlock && (
                            <Button
                                size="sm"
                                variant="outline"
                                className="border-blue-300 bg-white hover:bg-blue-100 text-blue-900 font-semibold shrink-0"
                                onClick={() => setOpenRelock(true)}
                            >
                                <Lock className="h-3.5 w-3.5 mr-1 text-blue-600" /> Re-lock PO
                            </Button>
                        )}
                    </div>
                )}

                {order.status_po === 'draft' && !isDpSufficient && (
                    <div className="rounded-2xl border border-amber-200 bg-amber-50/50 p-4 flex items-start gap-3 text-amber-800 shadow-sm">
                        <AlertTriangle className="h-5 w-5 text-amber-500 shrink-0 mt-0.5" />
                        <div className="space-y-1">
                            <h4 className="text-sm font-bold">Menunggu DP Minimal {(minDpPercentage * 100).toFixed(0)}% 💸</h4>
                            <p className="text-xs text-amber-700 leading-relaxed font-medium">
                                PO belum bisa diterbitkan ke produksi. Pembayaran terverifikasi saat ini{' '}
                                <strong>{new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(totalPaid)}</strong>
                                {' '}belum mencapai minimal {(minDpPercentage * 100).toFixed(0)}% DP
                                {' '}(<strong>{new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(minDp)}</strong>).
                                {pendingPaid > 0 && (
                                    <span className="block mt-1">Terdapat{' '}
                                        <strong>{new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(pendingPaid)}</strong>
                                        {' '}pembayaran menunggu validasi oleh Admin Keuangan.
                                    </span>
                                )}
                            </p>
                        </div>
                    </div>
                )}

                {/* Control Panel (Buka/Tutup Semua) */}
                <div className="flex justify-end gap-2 my-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="text-xs h-8 px-3 rounded-lg border-slate-200 bg-white hover:bg-slate-50 text-slate-600 flex items-center gap-1.5 shadow-sm font-medium"
                        onClick={() => setCollapsedSections({
                            pelanggan: false,
                            timeline: false,
                            pembayaran: false,
                            changeLog: false,
                            versionHistory: false,
                            detailPo: false,
                            items: false,
                            progress: false,
                            rijekRefund: false,
                        })}
                    >
                        <ChevronDown className="h-3.5 w-3.5 rotate-180 text-slate-500" /> Buka Semua
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="text-xs h-8 px-3 rounded-lg border-slate-200 bg-white hover:bg-slate-50 text-slate-600 flex items-center gap-1.5 shadow-sm font-medium"
                        onClick={() => setCollapsedSections({
                            pelanggan: true,
                            timeline: true,
                            pembayaran: true,
                            changeLog: true,
                            versionHistory: true,
                            detailPo: true,
                            items: true,
                            progress: true,
                            rijekRefund: true,
                        })}
                    >
                        <ChevronDown className="h-3.5 w-3.5 text-slate-500" /> Tutup Semua
                    </Button>
                </div>

                {/* Ringkasan */}
                <div className="grid grid-cols-1 gap-4">
                    {activeSection === 'ringkasan' && (
                    <div className="space-y-4">
                        {/* Row 1: Pelanggan & Timeline */}
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                            {/* Pelanggan */}
                            <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                                <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('pelanggan')}>
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                            <User className="h-4 w-4 text-slate-500" /> Pelanggan
                                        </CardTitle>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('pelanggan'); }}>
                                            {collapsedSections.pelanggan ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                        </Button>
                                    </div>
                                </CardHeader>
                                {!collapsedSections.pelanggan && (
                                    <CardContent className="space-y-1 text-sm pt-4">
                                        <div className="font-semibold">{order.pelanggan?.nama ?? '-'}</div>
                                        <div className="text-muted-foreground">{order.pelanggan?.kode}</div>
                                        <div className="text-muted-foreground">{order.pelanggan?.nomor_hp}</div>
                                        {order.pelanggan?.email && <div className="text-muted-foreground">{order.pelanggan.email}</div>}
                                        {order.pelanggan?.kabupaten_nama && (
                                            <div className="mt-2 flex items-start gap-1.5 text-xs text-muted-foreground">
                                                <MapPin className="mt-0.5 h-3 w-3" />
                                                <span>{order.pelanggan.kabupaten_nama}, {order.pelanggan.provinsi_nama}</span>
                                            </div>
                                        )}
                                    </CardContent>
                                )}
                            </Card>

                            {/* Timeline */}
                            <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                                <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('timeline')}>
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                            <CalendarClock className="h-4 w-4 text-slate-500" /> Timeline
                                        </CardTitle>
                                        <div className="flex items-center gap-1">
                                            {can?.edit_timeline && !editTimeline && (
                                                <Button size="icon" variant="ghost" className="h-7 w-7" onClick={(e) => { e.stopPropagation(); setEditTimeline(true); if (collapsedSections.timeline) { toggleSection('timeline'); } }} title="Edit Timeline Produksi">
                                                    <Pencil className="h-3.5 w-3.5 text-slate-500" />
                                                </Button>
                                            )}
                                            <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('timeline'); }}>
                                                {collapsedSections.timeline ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                            </Button>
                                        </div>
                                    </div>
                                </CardHeader>
                                {!collapsedSections.timeline && (
                                    <CardContent className="space-y-1.5 text-sm pt-4">
                                        <div className="flex justify-between"><span className="text-muted-foreground">Tanggal Masuk</span><span className="font-medium">{formatDate(order.tanggal_masuk)}</span></div>
                                        <div className="flex justify-between"><span className="text-muted-foreground">Deadline Customer</span><span className="font-medium">{formatDate(order.deadline_customer)}</span></div>
                                        {editTimeline ? (
                                            <TimelineForm order={order} onDone={() => setEditTimeline(false)} />
                                        ) : (
                                            <>
                                                <div className="flex justify-between"><span className="text-muted-foreground">Mulai Produksi</span><span className="font-medium">{formatDate(order.start_production_date) || '-'}</span></div>
                                                <div className="flex justify-between"><span className="text-muted-foreground">Selesai Produksi</span><span className="font-medium">{formatDate(order.end_production_date) || '-'}</span></div>
                                            </>
                                        )}
                                        {order.published_at && (
                                            <>
                                                <Separator className="my-2" />
                                                <div className="flex justify-between text-xs"><span className="text-muted-foreground">Diterbitkan</span><span>{formatDateTime(order.published_at)}</span></div>
                                            </>
                                        )}
                                    </CardContent>
                                )}
                            </Card>
                        </div>

                        {/* Row 2: Riwayat Perubahan & Detail PO */}
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                            {/* Riwayat Perubahan & Otorisasi PO */}
                            <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                                <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('changeLog')}>
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                            <FileText className="h-4 w-4 text-slate-500" /> Riwayat Perubahan & Otorisasi PO
                                        </CardTitle>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('changeLog'); }}>
                                            {collapsedSections.changeLog ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                        </Button>
                                    </div>
                                </CardHeader>
                                {!collapsedSections.changeLog && (
                                    <CardContent className="p-4 space-y-4">
                                        {order.change_logs?.length > 0 ? (
                                            order.change_logs.map((cl) => {
                                                const isSystemAction = cl.field_changed.startsWith('_');
                                                const fieldLabel = FIELD_LABELS[cl.field_changed] ?? cl.field_changed;

                                                return (
                                                    <div key={cl.id} className="relative pl-6 pb-2 border-l-2 border-slate-100 last:pb-0 last:border-l-0">
                                                        {/* Timeline Dot */}
                                                        <div className={`absolute -left-[6px] top-1.5 h-[10px] w-[10px] rounded-full border-2 ${cl.field_changed === '_unlock' ? 'bg-amber-500 border-amber-200' :
                                                                cl.field_changed === '_relock' ? 'bg-emerald-500 border-emerald-200' :
                                                                    'bg-blue-500 border-blue-200'
                                                            }`} />

                                                        <div className="flex flex-col gap-1">
                                                            <div className="flex flex-wrap items-center justify-between gap-1 text-xs">
                                                                <span className="font-semibold text-slate-700">
                                                                    {fieldLabel}
                                                                </span>
                                                                <span className="text-slate-400 font-medium">
                                                                    {formatDateTime(cl.created_at)}
                                                                </span>
                                                            </div>

                                                            {!isSystemAction && (
                                                                <div className="text-xs text-slate-500 flex items-center gap-1.5">
                                                                    <span className="line-through bg-slate-50 px-1 py-0.5 rounded text-slate-400">{cl.old_value || '—'}</span>
                                                                    <span className="text-slate-300">→</span>
                                                                    <span className="font-semibold bg-slate-50 px-1 py-0.5 rounded text-slate-700">{cl.new_value || '—'}</span>
                                                                </div>
                                                            )}

                                                            <div className="text-xs text-slate-600 flex flex-wrap items-center gap-1 mt-0.5">
                                                                <span className="font-medium text-slate-500">Oleh:</span>
                                                                <span className="font-semibold text-slate-800 bg-slate-100 px-1.5 py-0.5 rounded-md text-[10px]">{cl.changer?.name || 'Sistem'}</span>
                                                                {cl.changer?.roles?.[0]?.name && (
                                                                    <span className="text-[10px] text-slate-400">({cl.changer.roles[0].name.replace('_', ' ')})</span>
                                                                )}
                                                            </div>

                                                            {cl.change_reason && (
                                                                <div className="mt-1 bg-amber-50/50 border border-amber-100/50 rounded-lg p-2 text-xs text-amber-800 font-medium leading-relaxed italic shadow-sm">
                                                                    Alasan: "{cl.change_reason}"
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })
                                        ) : (
                                            <div className="text-xs text-slate-400 italic text-center py-4">Belum ada riwayat perubahan</div>
                                        )}
                                    </CardContent>
                                )}
                            </Card>

                            {/* Riwayat Versi PO */}
                            <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                                <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('versionHistory')}>
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                            <RotateCw className="h-4 w-4 text-slate-500" /> Riwayat Versi PO
                                        </CardTitle>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('versionHistory'); }}>
                                            {collapsedSections.versionHistory ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                        </Button>
                                    </div>
                                </CardHeader>
                                {!collapsedSections.versionHistory && (
                                    <CardContent className="p-4 space-y-4">
                                        {versions.length > 1 && (
                                            <div className="flex justify-between items-center bg-blue-50/30 p-2.5 rounded-xl border border-blue-100/50 mb-2">
                                                <span className="text-xs text-blue-800 font-medium">Bandingkan versi detail PO</span>
                                                <Button 
                                                    size="sm" 
                                                    variant="outline" 
                                                    className="h-7 text-xs bg-white text-blue-600 border-blue-200 hover:bg-blue-50"
                                                    onClick={() => {
                                                        const latest = versions[0]?.version || '';
                                                        const prev = versions[1]?.version || latest;
                                                        setSelectedV1(prev);
                                                        setSelectedV2(latest);
                                                        setOpenCompare(true);
                                                    }}
                                                >
                                                    Mulai Bandingkan
                                                </Button>
                                            </div>
                                        )}
                                        {versions.length > 0 ? (
                                            <div className="space-y-3">
                                                {versions.map((ver, idx) => {
                                                    const prevVer = versions[idx + 1];
                                                    return (
                                                        <div key={ver.id} className="relative pl-6 pb-3 border-l-2 border-slate-100 last:pb-0 last:border-l-0">
                                                            <div className="absolute -left-[6px] top-1.5 h-[10px] w-[10px] rounded-full border-2 bg-blue-500 border-blue-100" />
                                                            
                                                            <div className="flex flex-col gap-1">
                                                                <div className="flex items-center justify-between gap-1 text-xs">
                                                                    <span className="font-bold text-slate-805">
                                                                        Versi {ver.version} {idx === 0 && <Badge variant="success" className="text-[9px] py-0 px-1 hover:bg-emerald-100 ml-1">Terbaru</Badge>}
                                                                    </span>
                                                                    <span className="text-slate-400 font-medium">
                                                                        {formatDateTime(ver.created_at)}
                                                                    </span>
                                                                </div>

                                                                <div className="text-xs text-slate-650 bg-slate-50/50 p-2 rounded-lg border border-slate-100/30 mt-1">
                                                                    <p className="italic text-slate-700">"{ver.change_reason || 'Pembaruan data PO'}"</p>
                                                                    <div className="flex items-center justify-between mt-2 pt-1.5 border-t border-slate-100/50 text-[10px] text-slate-500">
                                                                        <span>Oleh: <strong className="text-slate-700">{ver.creator?.name || 'Sistem'}</strong></span>
                                                                        {prevVer && (
                                                                            <button 
                                                                                onClick={() => {
                                                                                    setSelectedV1(prevVer.version);
                                                                                    setSelectedV2(ver.version);
                                                                                    setOpenCompare(true);
                                                                                }}
                                                                                className="text-blue-600 font-semibold hover:underline flex items-center gap-0.5"
                                                                            >
                                                                                Bandingkan dgn v{prevVer.version} →
                                                                            </button>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        ) : (
                                            <div className="text-xs text-slate-400 italic text-center py-4">Belum ada riwayat versi detail PO</div>
                                        )}
                                    </CardContent>
                                )}
                            </Card>

                            {/* Detail PO */}
                            {(() => {
                                const fields = [
                                    order.jenisOrder?.nama && { label: 'Jenis Order', value: order.jenisOrder.nama },
                                    order.sumberOrder?.nama && { label: 'Sumber Order', value: order.sumberOrder.nama },
                                    order.paketOrder?.nama && {
                                        label: 'Paket Order',
                                        value: order.paketOrder.nama,
                                        warna: order.paketOrder.warna,
                                    },
                                    order.is_reseller_price && {
                                        label: 'Harga Reseller',
                                        value: 'Ya (Aktif)',
                                    },
                                    printings.length > 0 && { label: 'Jenis Printing', value: printings.map(p => p.nama).join(', '), className: 'text-red-600 font-bold' },
                                    order.iklan?.nama && { label: 'Promo', value: order.iklan.nama + (order.iklan.platform ? ` (${order.iklan.platform})` : '') },
                                    (canEditShipping || order.nama_ekspedisi || order.no_resi) && {
                                        label: 'Ekspedisi',
                                        value: (order.nama_ekspedisi || order.no_resi)
                                            ? [order.nama_ekspedisi, order.no_resi].filter(Boolean).join(' · ')
                                            : 'Belum diisi (Klik ikon edit)'
                                    },
                                    order.catatan && { label: 'Catatan PO', value: order.catatan, full: true },
                                ].filter(Boolean);

                                if (fields.length === 0) return null;

                                return (
                                    <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                                        <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('detailPo')}>
                                            <div className="flex items-center justify-between">
                                                <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                                    <FileText className="h-4 w-4 text-slate-500" /> Detail PO
                                                </CardTitle>
                                                <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('detailPo'); }}>
                                                    {collapsedSections.detailPo ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                                </Button>
                                            </div>
                                        </CardHeader>
                                        {!collapsedSections.detailPo && (
                                            <CardContent className="p-4">
                                                <div className="grid grid-cols-2 gap-x-4 gap-y-3">
                                                    {fields.map((f) => (
                                                        <div key={f.label} className={f.full ? 'col-span-2' : ''}>
                                                            <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">{f.label}</span>
                                                            {f.label === 'Ekspedisi' && canEditShipping ? (
                                                                <div className="flex items-center gap-2 group mt-0.5">
                                                                    <p className="text-sm font-medium whitespace-pre-wrap text-slate-800">
                                                                        {f.value}
                                                                    </p>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setOpenShipping(true)}
                                                                        className="p-1 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition shrink-0"
                                                                        title="Edit data pengiriman/ekspedisi"
                                                                    >
                                                                        <Pencil className="h-3.5 w-3.5" />
                                                                    </button>
                                                                </div>
                                                            ) : f.warna ? (
                                                                <p className="mt-0.5 flex items-center gap-1.5 text-sm font-medium">
                                                                    <span className="h-2.5 w-2.5 rounded-full shrink-0" style={{ background: f.warna }} />
                                                                    {f.value}
                                                                </p>
                                                            ) : (
                                                                <p className={`mt-0.5 text-sm font-medium whitespace-pre-wrap ${f.className || ''}`}>{f.value}</p>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            </CardContent>
                                        )}
                                    </Card>
                                );
                            })()}
                        </div>
                    </div>
                    )}

                    {/* Pembayaran */}
                    {activeSection === 'pembayaran' && (
                    <div className="space-y-4">
                        <Card className="border border-slate-100 shadow-sm rounded-2xl overflow-hidden">
                            <CardHeader className="bg-slate-50/50 border-b border-slate-100 py-3 cursor-pointer select-none" onClick={() => toggleSection('pembayaran')}>
                                <div className="flex items-center justify-between">
                                    <CardTitle className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                        <CreditCard className="h-4 w-4 text-slate-500" /> Pembayaran
                                    </CardTitle>
                                    <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100/50" onClick={(e) => { e.stopPropagation(); toggleSection('pembayaran'); }}>
                                        {collapsedSections.pembayaran ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                    </Button>
                                </div>
                            </CardHeader>
                            {!collapsedSections.pembayaran && (
                                <CardContent className="space-y-1.5 text-sm pt-4">
                                    <div className="flex justify-between"><span className="text-muted-foreground">Total Harga</span><span className="font-mono">{formatRupiah(grossSubtotal)}</span></div>
                                    {totalDiskon > 0 && (
                                        <div className="flex justify-between text-rose-600"><span className="text-muted-foreground text-rose-600">Total Diskon</span><span className="font-mono">- {formatRupiah(totalDiskon)}</span></div>
                                    )}
                                    {Number(order.voucher_discount_amount) > 0 && (
                                        <div className="flex justify-between text-rose-600"><span className="text-muted-foreground text-rose-600">Voucher</span><span className="font-mono">- {formatRupiah(Number(order.voucher_discount_amount))}</span></div>
                                    )}
                                    {order.tipe_pengiriman === 'pickup_cod' ? (
                                        <div className="flex justify-between text-cyan-600 font-medium"><span className="text-muted-foreground text-cyan-600 font-medium">Pengiriman</span><span className="font-mono">Ambil di Tempat / COD</span></div>
                                    ) : (order.is_free_ongkir || order.tipe_pengiriman === 'free_ongkir') ? (
                                        <div className="flex justify-between text-emerald-600 font-medium"><span className="text-muted-foreground text-emerald-600">Ongkir</span><span className="font-mono">Gratis Ongkir</span></div>
                                    ) : (
                                        (Number(order.ongkir) > 0 || invoice?.biaya_pengiriman > 0 || (ongkirPayments && ongkirPayments.reduce((s, x) => s + Number(x.amount), 0) > 0)) && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">Ongkir</span>
                                                <span className="font-mono">
                                                    + {formatRupiah(
                                                        Number(order.ongkir) > 0 
                                                            ? Number(order.ongkir) 
                                                            : (invoice?.biaya_pengiriman > 0 
                                                                ? Number(invoice.biaya_pengiriman) 
                                                                : ongkirPayments.reduce((s, x) => s + Number(x.amount), 0))
                                                    )}
                                                </span>
                                            </div>
                                        )
                                    )}
                                    {totalAddition > 0 && (
                                        <div className="flex justify-between"><span className="text-muted-foreground">Tambahan Produk</span><span className="font-mono">+ {formatRupiah(totalAddition)}</span></div>
                                    )}
                                    {totalCashback > 0 && (
                                        <div className="flex justify-between text-rose-600"><span className="text-muted-foreground text-rose-600">Cashback</span><span className="font-mono">- {formatRupiah(totalCashback)}</span></div>
                                    )}
                                    {totalReturn > 0 && (
                                        <div className="flex justify-between text-rose-600"><span className="text-muted-foreground text-rose-600">Refund</span><span className="font-mono">- {formatRupiah(totalReturn)}</span></div>
                                    )}
                                    <Separator className="my-1.5" />
                                    <div className="flex justify-between font-semibold"><span className="text-slate-800">Total Tagihan</span><span className="font-mono font-bold text-slate-800">{formatRupiah(totalTagihan)}</span></div>
                                    <div className="flex justify-between"><span className="text-muted-foreground">Sudah Diverifikasi</span><span className="font-mono text-emerald-600">{formatRupiah(totalPaid)}</span></div>
                                    {pendingPaid > 0 && (
                                        <div className="flex justify-between"><span className="text-muted-foreground">Menunggu Validasi</span><span className="font-mono text-amber-600">{formatRupiah(pendingPaid)}</span></div>
                                    )}
                                    <div className="flex justify-between"><span className="text-muted-foreground">Sisa Tagihan</span><span className="font-mono font-bold text-destructive">{formatRupiah(sisaTagihan)}</span></div>

                                    {/* DP Status for draft PO */}
                                    {order.status_po === 'draft' && (
                                        <div className={`flex items-center justify-between rounded-lg border px-3 py-2 text-xs ${order.is_dp_bypassed
                                                ? 'border-blue-200 bg-blue-50/60 text-blue-700'
                                                : isDpSufficient
                                                    ? 'border-emerald-200 bg-emerald-50/60 text-emerald-700'
                                                    : 'border-amber-200 bg-amber-50/60 text-amber-700'
                                            }`}>
                                            <div className="flex items-center gap-1.5">
                                                {order.is_dp_bypassed
                                                    ? <CheckCircle2 className="h-3.5 w-3.5 text-blue-500" />
                                                    : isDpSufficient
                                                        ? <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                                        : <AlertTriangle className="h-3.5 w-3.5 text-amber-500" />
                                                }
                                                <span className="font-semibold">
                                                    {order.is_dp_bypassed
                                                        ? `Bypass DP Aktif — diizinkan oleh Keuangan`
                                                        : isDpSufficient
                                                            ? `DP ${(minDpPercentage * 100).toFixed(0)}%: Terpenuhi ✓`
                                                            : `DP ${(minDpPercentage * 100).toFixed(0)}%: Belum Terpenuhi`
                                                    }
                                                </span>
                                            </div>
                                            <span className="font-mono font-bold">
                                                {totalTagihan > 0 ? ((totalPaid / totalTagihan) * 100).toFixed(0) : 0}%
                                            </span>
                                        </div>
                                    )}

                                    <Separator className="my-2" />

                                    {/* Status Lunas */}
                                    <div className="flex items-center justify-between rounded-lg border px-3 py-2.5">
                                        <div className="flex items-center gap-2">
                                                                          {(order.is_lunas || order.is_special_order || sisaTagihan <= 0)
                                                ? <CheckCircle2 className="h-4 w-4 text-emerald-500" />
                                                : <XCircle className="h-4 w-4 text-rose-400" />
                                            }
                                            <span className="text-sm font-semibold">
                                                {(order.is_lunas || order.is_special_order || sisaTagihan <= 0) ? (order.is_special_order ? 'Lunas (PO Support)' : 'Lunas') : 'Belum Lunas'}
                                            </span>
                                            {(order.is_lunas || sisaTagihan <= 0) && order.lunas_at && (
                                                <span className="text-[10px] text-muted-foreground">{formatDate(order.lunas_at)}</span>
                                            )}
                                        </div>
                                        {can?.mark_lunas && !order.is_special_order && (order.status_po !== 'selesai' || !isLocked) && (order.is_lunas || sisaTagihan > 0) && (
                                            <Button
                                                size="xs"
                                                variant={order.is_lunas ? 'outline' : 'default'}
                                                className={order.is_lunas ? 'text-xs h-7' : 'text-xs h-7 bg-emerald-600 hover:bg-emerald-700'}
                                                onClick={() => router.post(route('orders.mark-lunas', order.id), {}, { preserveScroll: true })}
                                            >
                                                {order.is_lunas ? 'Batalkan' : 'Tandai Lunas'}
                                            </Button>
                                        )}
                                    </div>

                                    {/* Payment History */}
                                    {(order.payments ?? []).length > 0 && (
                                        <div className="space-y-3 pt-1">
                                            <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wide">Riwayat Pembayaran</span>
                                            {(order.payments ?? []).map((p) => (
                                                <div key={p.id} className={`flex flex-col gap-2 rounded-xl border p-3 text-xs ${p.verified_at ? 'bg-slate-50/70 border-slate-200' : 'bg-amber-50/50 border-amber-200'}`}>
                                                    <div className="flex items-center justify-between">
                                                        <div className="space-y-0.5">
                                                            <div className="font-bold text-slate-800 text-xs">
                                                                {(p.master_jenis_pembayaran?.nama === 'Return' || p.master_jenis_pembayaran?.nama === 'Refurn' ? 'Refund' : p.master_jenis_pembayaran?.nama) ?? (p.payment_type === 'return' ? 'REFUND' : (p.payment_type ? p.payment_type.toUpperCase() : '-'))} — {formatDate(p.payment_date)}
                                                            </div>
                                                            {p.notes && <div className="text-slate-500 font-medium text-[11px]">Memo: "{p.notes}"</div>}
                                                            {p.bank && <div className="text-slate-400 text-[10px] font-mono">{p.bank.bank} · {p.bank.nomor_rekening}</div>}
                                                            {(p.customer_bank_name || p.customer_bank_account) && (
                                                                <div className="text-slate-600 font-semibold text-[10px] mt-1 bg-slate-100/50 p-1.5 rounded border border-slate-100/80 flex flex-col gap-0.5">
                                                                    <span className="text-[9px] uppercase tracking-wide text-muted-foreground font-bold">Rek. Customer (Tujuan Transfer):</span>
                                                                    <span>{p.customer_bank_name || '—'} · {p.customer_bank_account || '—'}</span>
                                                                </div>
                                                            )}
                                                        </div>
                                                        <div className="text-right space-y-1">
                                                            <div className="font-mono font-bold text-slate-900">{formatRupiah(p.amount)}</div>
                                                            <div className="flex items-center gap-1 justify-end">
                                                                <Badge variant={p.verified_at ? 'success' : 'warning'} className="text-[9px] px-1.5 py-0 font-bold">
                                                                    {p.verified_at ? '✓ VERIFIED' : '⏳ PENDING'}
                                                                </Badge>
                                                                {can?.edit_payment && (order.status_po !== 'selesai' || !isLocked) && (
                                                                    <button
                                                                        onClick={() => {
                                                                            setSelectedPayment(p);
                                                                            setOpenEditPayment(true);
                                                                        }}
                                                                        className="ml-1 p-0.5 rounded text-slate-400 hover:text-blue-500 hover:bg-blue-50 transition-colors"
                                                                        title="Edit record pembayaran ini"
                                                                    >
                                                                        <Pencil className="h-3.5 w-3.5" />
                                                                    </button>
                                                                )}
                                                                {can?.delete_payment && (order.status_po !== 'selesai' || !isLocked) && (
                                                                    <button
                                                                        onClick={() => {
                                                                            const paymentName = p.master_jenis_pembayaran?.nama === 'Return' || p.master_jenis_pembayaran?.nama === 'Refurn'
                                                                                ? 'Refund'
                                                                                : (p.master_jenis_pembayaran?.nama ?? (p.payment_type === 'return' ? 'Refund' : p.payment_type));
                                                                            const msg = p.verified_at
                                                                                ? `Hapus pembayaran ${paymentName} Rp ${Number(p.amount).toLocaleString('id-ID')}?\n\nPembayaran ini sudah diverifikasi. Catatan keuangan (pemasukan/pengeluaran) terkait juga akan dihapus.`
                                                                                : `Hapus pembayaran ${paymentName} Rp ${Number(p.amount).toLocaleString('id-ID')}?`;
                                                                            if (confirm(msg)) {
                                                                                router.delete(route('invoices.payments.destroy', p.id), { preserveScroll: true });
                                                                            }
                                                                        }}
                                                                        className="ml-1 p-0.5 rounded text-slate-400 hover:text-rose-500 hover:bg-rose-50 transition-colors"
                                                                        title="Hapus record pembayaran ini"
                                                                    >
                                                                        <XCircle className="h-3.5 w-3.5" />
                                                                    </button>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {p.verified_at && (
                                                        <div className="mt-1.5 rounded-lg border border-slate-100 bg-white p-2.5 space-y-2 shadow-sm">
                                                            <div className="flex items-center justify-between text-[10px] font-bold text-slate-700">
                                                                <span className="flex items-center gap-1 text-slate-600">
                                                                    <span className="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                                                    Diverifikasi oleh:
                                                                </span>
                                                                <span className="text-slate-900 font-bold bg-slate-100 px-1.5 py-0.5 rounded text-[9px]">{p.verifier?.name ?? 'Finance Admin'}</span>
                                                            </div>

                                                            {p.verification_checks && (
                                                                <div className="grid grid-cols-3 gap-1 pt-1 border-t border-slate-50">
                                                                    <div className="flex items-center gap-1 text-[9px] font-semibold">
                                                                        <span className={p.verification_checks.bank_mutasi ? "text-emerald-600" : "text-slate-400"}>
                                                                            {p.verification_checks.bank_mutasi ? '✓ Mutasi Koran' : '✗ Mutasi Koran'}
                                                                        </span>
                                                                    </div>
                                                                    <div className="flex items-center gap-1 text-[9px] font-semibold">
                                                                        <span className={p.verification_checks.nominal_cocok ? "text-emerald-600" : "text-slate-400"}>
                                                                            {p.verification_checks.nominal_cocok ? '✓ Nominal Cocok' : '✗ Nominal Cocok'}
                                                                        </span>
                                                                    </div>
                                                                    <div className="flex items-center gap-1 text-[9px] font-semibold">
                                                                        <span className={p.verification_checks.bukti_valid ? "text-emerald-600" : "text-slate-400"}>
                                                                            {p.verification_checks.bukti_valid ? '✓ Bukti Valid' : '✗ Bukti Valid'}
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            )}

                                                            {p.verification_notes ? (
                                                                <div className="text-[10px] text-slate-600 bg-slate-50 p-1.5 rounded-md border border-slate-100 font-medium italic">
                                                                    "{p.verification_notes}"
                                                                </div>
                                                            ) : (
                                                                <div className="text-[10px] text-slate-400 italic">
                                                                    Tidak ada catatan verifikasi.
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {can?.add_payment && (order.status_po !== 'selesai' || !isLocked) && (
                                        <Button size="sm" variant="outline" className="w-full mt-2" onClick={() => setOpenPayment(true)}>
                                            <CreditCard className="h-4 w-4" /> Tambah Pembayaran
                                        </Button>
                                    )}
                                </CardContent>
                            )}
                        </Card>
                    </div>
                    )}
                </div>

                {/* Items */}
                {activeSection === 'item' && (
                <Card>
                    <CardHeader className="cursor-pointer select-none" onClick={() => toggleSection('items')}>
                        <div className="flex items-center justify-between">
                            <CardTitle className="flex items-center gap-2 text-base"><Package className="h-4 w-4 text-primary" /> Item Produk ({order.items?.length ?? 0})</CardTitle>
                            <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-slate-100" onClick={(e) => { e.stopPropagation(); toggleSection('items'); }}>
                                {collapsedSections.items ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                            </Button>
                        </div>
                    </CardHeader>
                    {!collapsedSections.items && (
                        <CardContent className="space-y-3">
                            {(order.items ?? []).map((item, idx) => {
                                const SETELAN_LABEL = { stell: 'Stell', non_stell: 'Non-Stell', atasan_saja: 'Atasan Saja', bawahan_saja: 'Bawahan Saja' };
                                // Bahan Atasan: dari bahan_kain_ids (multi) atau bahan_kain (single)
                                const bahanAtasanStr = item.bahan_kain_ids?.length
                                    ? (item.bahan_kains_names ?? item.bahan_kain?.nama ?? '')
                                    : item.bahan_kain?.nama ?? '';
                                // Bahan Bawahan: dari bahan_kain_bawahan_ids atau bahan_kain_bawahan
                                const bahanBawahanStr = item.bahan_kain_bawahan_ids?.length
                                    ? (item.bahan_kain_bawahan_names ?? item.bahan_kain_bawahan?.nama ?? '')
                                    : item.bahan_kain_bawahan?.nama ?? '';
                                // Logo: dari logo_names (server-resolved) atau logo_ids atau single logo
                                const logoStr = item.logo_names?.length
                                    ? item.logo_names.join(', ')
                                    : item.logo?.nama ?? '';

                                const jenisSetelanVal = typeof item.jenis_setelan === 'object'
                                    ? (item.jenis_setelan?.nama ?? '')
                                    : (SETELAN_LABEL[item.jenis_setelan] ?? item.jenis_setelan ?? '');

                                const specFields = [
                                    item.jenis_setelan && { label: 'Setelan', value: jenisSetelanVal },
                                    (item.model_produksi || item.model) && {
                                        label: 'Model',
                                        value: item.model_produksi?.nama || (item.model === 'perempuan' ? 'Perempuan' : (item.model === 'standart' ? 'Standart' : item.model))
                                    },
                                    bahanAtasanStr && { label: 'Bahan Atasan', value: bahanAtasanStr },
                                    bahanBawahanStr && { label: 'Bahan Bawahan', value: bahanBawahanStr },
                                    item.warna && { label: 'Warna', value: item.warna },
                                    item.jml_atasan && { label: 'Jml Atasan', value: item.jml_atasan },
                                    item.jml_bawahan && { label: 'Jml Bawahan', value: item.jml_bawahan },
                                    logoStr && { label: 'Logo', value: logoStr },
                                    item.jenis_rib && { label: 'Jenis RIB', value: item.jenis_rib },
                                    item.tutup_kerah && { label: 'Tutup Kerah', value: item.tutup_kerah },
                                    item.list_kerah && { label: 'List Kerah', value: item.list_kerah },
                                    item.list_lengan && { label: 'List Lengan', value: item.list_lengan },
                                    item.list_samping_celana && { label: 'List Samping Celana', value: item.list_samping_celana },
                                    item.list_bawah_celana && { label: 'List Bawah Celana', value: item.list_bawah_celana },
                                ].filter(Boolean);
                                const jahitanFields = [
                                    item.pola_jahitan?.nama && {
                                        label: 'Pola Jahitan',
                                        value: item.pola_jahitan.nama
                                    },
                                    // Jahitan List Lengan: dari relasi pola_jahitan_lengan (UUID) atau string lama
                                    (item.pola_jahitan_lengan?.nama || item.jahitan_list_lengan) && {
                                        label: 'Jahitan List Lengan',
                                        value: item.pola_jahitan_lengan?.nama ?? item.jahitan_list_lengan
                                    },
                                ].filter(Boolean);
                                const hasImages = item.gambar_desain || item.gambar_kerah || item.gambar_ket_tambahan
                                    || item.ket_atasan || item.ket_bawahan || item.jenis_kerah;

                                return (
                                    <div key={item.id} className="rounded-lg border p-3 space-y-3">
                                        {/* Header item */}
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <div className="font-medium">{idx + 1}. {item.nama_produk} {item.varian_label && <Badge variant="outline" className="ml-1">{item.varian_label}</Badge>}</div>
                                                <div className="text-xs text-muted-foreground flex flex-wrap items-center gap-1.5 mt-0.5">
                                                    <span>Qty: <span className="font-mono font-semibold">{item.quantity}</span> × {formatRupiah(item.harga_satuan)}</span>
                                                    {Number(item.discount_value) > 0 && (
                                                        <span className="inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-inset ring-amber-600/10">
                                                            Diskon: {item.discount_type === 'persen' ? `${Number(item.discount_value)}%` : `${formatRupiah(Number(item.discount_value))}/pcs`}
                                                            <span>(-{formatRupiah(Number(item.discount_amount))})</span>
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="text-right font-mono font-semibold">{formatRupiah(item.subtotal)}</div>
                                        </div>

                                        {/* Spesifikasi */}
                                        {specFields.length > 0 && (
                                            <div className="grid grid-cols-2 gap-x-4 gap-y-1 rounded-md bg-slate-50 p-2.5 text-xs sm:grid-cols-3 lg:grid-cols-4">
                                                {specFields.map((f) => (
                                                    <div key={f.label}>
                                                        <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">{f.label}</span>
                                                        <p className="font-medium text-slate-800">
                                                            {typeof f.value === 'object' ? (f.value?.nama ?? f.value?.ukuran ?? JSON.stringify(f.value)) : f.value}
                                                        </p>
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {/* Jahitan & Resleting */}
                                        {(jahitanFields.length > 0 || item.resleting?.nama) && (
                                            <div className="grid grid-cols-2 gap-x-4 gap-y-1 rounded-md border border-slate-100 p-2.5 text-xs sm:grid-cols-3">
                                                {jahitanFields.map((f) => (
                                                    <div key={f.label}>
                                                        <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">{f.label}</span>
                                                        <p className="font-medium text-slate-800">
                                                            {typeof f.value === 'object' ? (f.value?.nama ?? f.value?.ukuran ?? JSON.stringify(f.value)) : f.value}
                                                        </p>
                                                    </div>
                                                ))}
                                                {item.resleting?.nama && (
                                                    <div>
                                                        <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Resleting</span>
                                                        <p className="font-medium text-slate-800">{item.resleting.nama}</p>
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        {/* Referensi */}
                                        {hasImages && (
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                {(item.gambar_desain || item.ket_atasan || item.ket_bawahan) && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Referensi Desain</p>
                                                        {item.gambar_desain && <img src={`/storage/${item.gambar_desain}`} alt="Desain" className="max-h-36 rounded border object-contain" />}
                                                        {item.ket_atasan && <p className="text-xs"><span className="font-semibold">Atasan:</span> {item.ket_atasan}</p>}
                                                        {item.ket_bawahan && <p className="text-xs"><span className="font-semibold">Bawahan:</span> {item.ket_bawahan}</p>}
                                                    </div>
                                                )}
                                                {(item.gambar_kerah || item.jenis_kerah) && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Referensi Kerah</p>
                                                        {item.gambar_kerah && <img src={`/storage/${item.gambar_kerah}`} alt="Kerah" className="max-h-36 rounded border object-contain" />}
                                                        {item.jenis_kerah && <p className="text-xs"><span className="font-semibold">Jenis Kerah:</span> {item.jenis_kerah}</p>}
                                                    </div>
                                                )}
                                                {item.gambar_ket_tambahan && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Keterangan Tambahan</p>
                                                        <img src={`/storage/${item.gambar_ket_tambahan}`} alt="Ket Tambahan" className="max-h-36 rounded border object-contain" />
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        {/* Nameset */}
                                        {!item.is_addon && item.namesets?.length > 0 && (() => {
                                            const nss = item.namesets || [];
                                            const hasNamaPunggung = nss.some(ns => (ns.nama_punggung || '').toString().trim());
                                            const hasNoPunggung = nss.some(ns => (ns.nomor_punggung || '').toString().trim());
                                            const hasNamaDada = nss.some(ns => (ns.nama_dada || '').toString().trim());
                                            const hasNoDada = nss.some(ns => (ns.nomor_dada || '').toString().trim());
                                            const hasNamaLengan = nss.some(ns => (ns.nama_lengan || '').toString().trim());
                                            const hasNoLengan = nss.some(ns => (ns.nomor_lengan || '').toString().trim());
                                            const hasNoPunggung2 = nss.some(ns => (ns.nomor_punggung_2 || '').toString().trim());
                                            const hasNamaPunggung2 = nss.some(ns => (ns.nama_punggung_2 || '').toString().trim());
                                            const hasSA = nss.some(ns => ns.size_id || (ns.size_label || '').toString().trim());
                                            const hasSB = nss.some(ns => ns.size_celana_id || (ns.size_celana_label || '').toString().trim());
                                            const hasKet = nss.some(ns => (ns.keterangan || '').toString().trim());

                                            return (
                                                <details className="mt-1" open>
                                                    <summary className="cursor-pointer text-xs font-medium text-muted-foreground">Nameset ({item.namesets.length})</summary>
                                                    <div className="mt-2 overflow-x-auto">
                                                        <table className="w-full border-collapse text-xs">
                                                            <thead>
                                                                <tr className="bg-slate-100 text-slate-600 uppercase tracking-wide">
                                                                    <th className="px-2 py-1.5 border font-semibold w-8 text-center">No</th>
                                                                    {hasNamaPunggung && <th className="px-2 py-1.5 border font-semibold">Nama Punggung</th>}
                                                                    {hasNoPunggung && <th className="px-2 py-1.5 border font-semibold text-center">No. Punggung</th>}
                                                                    {hasNamaDada && <th className="px-2 py-1.5 border font-semibold">Nama Dada</th>}
                                                                    {hasNoDada && <th className="px-2 py-1.5 border font-semibold text-center">No. Dada</th>}
                                                                    {hasNamaLengan && <th className="px-2 py-1.5 border font-semibold">Nama Lengan</th>}
                                                                    {hasNoLengan && <th className="px-2 py-1.5 border font-semibold text-center">No. Lengan</th>}
                                                                    {hasNoPunggung2 && <th className="px-2 py-1.5 border font-semibold text-center">No. Punggung 2</th>}
                                                                    {hasNamaPunggung2 && <th className="px-2 py-1.5 border font-semibold">Nama Punggung 2</th>}
                                                                    {hasSA && <th className="px-2 py-1.5 border font-semibold text-center">Size</th>}
                                                                    {hasSB && <th className="px-2 py-1.5 border font-semibold text-center">Size Celana</th>}
                                                                    {hasKet && <th className="px-2 py-1.5 border font-semibold">Keterangan</th>}
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {nss.map((ns, ni) => (
                                                                    <tr key={ns.id || ni} className="border-b hover:bg-slate-50">
                                                                        <td className="px-2 py-1 border text-center font-bold text-slate-500">{ni + 1}</td>
                                                                        {hasNamaPunggung && <td className="px-2 py-1 border font-medium">{renderFormattedText(ns.nama_punggung) || '—'}</td>}
                                                                        {hasNoPunggung && <td className="px-2 py-1 border text-center font-mono">{renderFormattedText(ns.nomor_punggung) || '—'}</td>}
                                                                        {hasNamaDada && <td className="px-2 py-1 border font-medium">{renderFormattedText(ns.nama_dada) || '—'}</td>}
                                                                        {hasNoDada && <td className="px-2 py-1 border text-center font-mono">{renderFormattedText(ns.nomor_dada) || '—'}</td>}
                                                                        {hasNamaLengan && <td className="px-2 py-1 border font-medium">{renderFormattedText(ns.nama_lengan) || '—'}</td>}
                                                                        {hasNoLengan && <td className="px-2 py-1 border text-center font-mono">{renderFormattedText(ns.nomor_lengan) || '—'}</td>}
                                                                        {hasNoPunggung2 && <td className="px-2 py-1 border text-center font-mono">{renderFormattedText(ns.nomor_punggung_2) || '—'}</td>}
                                                                        {hasNamaPunggung2 && <td className="px-2 py-1 border font-medium">{renderFormattedText(ns.nama_punggung_2) || '—'}</td>}
                                                                        {hasSA && <td className="px-2 py-1 border text-center">{ns.size ? ns.size.ukuran : (ns.size_label || '—')}</td>}
                                                                        {hasSB && <td className="px-2 py-1 border text-center">{ns.size_celana ? ns.size_celana.ukuran : (ns.size_celana_label || '—')}</td>}
                                                                        {hasKet && <td className="px-2 py-1 border text-muted-foreground">{ns.keterangan || '—'}</td>}
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </details>
                                            );
                                        })()}
                                    </div>
                                );
                            })}
                            {order.items?.length === 0 && <p className="text-center text-sm text-muted-foreground">Belum ada item.</p>}
                        </CardContent>
                    )}
                </Card>
                )}

                {/* Produksi */}
                {activeSection === 'produksi' && (
                <>
                {/* Progress Timeline */}
                {order.progress_details?.length > 0 && (
                    <Card>
                        <CardHeader className="cursor-pointer select-none" onClick={() => toggleSection('progress')}>
                            <div className="flex items-center justify-between">
                                <div className="space-y-1">
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <ListChecks className="h-4 w-4 text-primary" /> Progress Produksi
                                    </CardTitle>
                                    <CardDescription>
                                        {order.status_po === 'selesai' ? (
                                            <span className="text-slate-500 font-medium">Progress produksi telah dikunci karena PO telah selesai.</span>
                                        ) : (
                                            <>
                                                Klik <Link className="font-medium text-primary underline" href={route('produksi.progress', order.id)} onClick={(e) => e.stopPropagation()}>halaman progress</Link> untuk update status per tahapan.
                                            </>
                                        )}
                                    </CardDescription>
                                </div>
                                <Button variant="ghost" size="icon" className="h-8 w-8 shrink-0 hover:bg-slate-100" onClick={(e) => { e.stopPropagation(); toggleSection('progress'); }}>
                                    {collapsedSections.progress ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                                </Button>
                            </div>
                        </CardHeader>
                        {!collapsedSections.progress && (
                            <CardContent>
                                <ol className="relative space-y-3 border-l-2 border-border pl-5">
                                    {order.progress_details
                                        .slice()
                                        .sort((a, b) => (a.progress?.urutan ?? 0) - (b.progress?.urutan ?? 0))
                                        .map((d) => {
                                            const ps = PROGRESS_STATUS[d.status] ?? { label: d.status, variant: 'outline' };
                                            return (
                                                <li key={d.id} className="relative">
                                                    <span className="absolute -left-[27px] flex h-4 w-4 items-center justify-center rounded-full ring-2 ring-background" style={{ background: d.progress?.warna || '#3B82F6' }} />
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium">{d.progress?.urutan}. {d.progress?.nama_progress}</span>
                                                        <Badge variant={ps.variant}>{ps.label}</Badge>
                                                        {d.has_reject && <Badge variant="destructive"><AlertTriangle className="mr-1 h-3 w-3" />Ada Rijek</Badge>}
                                                    </div>
                                                    {d.catatan && <p className="text-xs text-muted-foreground">{d.catatan}</p>}
                                                    {d.kendala && <p className="text-xs text-destructive">⚠ {d.kendala}</p>}
                                                    {d.completed_at && <p className="text-xs text-muted-foreground">Selesai: {formatDateTime(d.completed_at)}</p>}
                                                </li>
                                            );
                                        })}
                                </ol>
                            </CardContent>
                        )}
                    </Card>
                )}

                {/* Rijek & Refund Detailing */}
                <Card>
                    <CardHeader className="cursor-pointer select-none" onClick={() => toggleSection('rijekRefund')}>
                        <div className="flex items-center justify-between">
                            <div className="space-y-1">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <AlertTriangle className="h-4 w-4 text-amber-500" />
                                    Detailing & Total Laporan Rijek & Refund
                                </CardTitle>
                                <CardDescription>
                                    Ringkasan cacat produksi (rijek) dan pengembalian dana (refund) untuk PO ini.
                                </CardDescription>
                            </div>
                            <Button variant="ghost" size="icon" className="h-8 w-8 shrink-0 hover:bg-slate-100" onClick={(e) => { e.stopPropagation(); toggleSection('rijekRefund'); }}>
                                {collapsedSections.rijekRefund ? <ChevronDown className="h-4 w-4 text-slate-500" /> : <ChevronUp className="h-4 w-4 text-slate-500" />}
                            </Button>
                        </div>
                    </CardHeader>
                    {!collapsedSections.rijekRefund && (
                        <CardContent className="space-y-6">
                            {/* Summary Grid */}
                            <div className="grid grid-cols-2 gap-4 rounded-lg bg-muted/40 p-4">
                                <div className="text-center sm:text-left">
                                    <div className="text-xs text-muted-foreground">Total Item Rijek</div>
                                    <div className="mt-1 text-2xl font-bold text-amber-600 font-mono">
                                        {(order.rijeks ?? []).reduce((sum, r) => sum + Number(r.jumlah), 0)} pcs
                                    </div>
                                    <div className="text-[10px] text-muted-foreground mt-0.5">
                                        Dari {(order.rijeks ?? []).length} insiden produksi
                                    </div>
                                </div>
                                <div className="text-center sm:text-left border-l pl-4">
                                    <div className="text-xs text-muted-foreground">Total Refund Dana</div>
                                    <div className="mt-1 text-2xl font-bold text-emerald-600 font-mono">
                                        {formatRupiah((order.refunds ?? []).reduce((sum, r) => sum + Number(r.nominal_refund), 0))}
                                    </div>
                                    <div className="text-[10px] text-muted-foreground mt-0.5">
                                        Dari {(order.refunds ?? []).length} pengajuan refund
                                    </div>
                                </div>
                            </div>

                            {/* Rijek Detail Table */}
                            <div>
                                <h4 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Rincian Rijek Produksi ({(order.rijeks ?? []).length})
                                </h4>
                                {order.rijeks?.length > 0 ? (
<DataTable
                                        columns={rijekColumns}
                                        data={order.rijeks ?? []}
                                        searchPlaceholder="Cari tahapan, kendala..."
                                        exportFileName={`Rijek_${order.no_po}`}
                                        emptyMessage="Belum ada rijek tercatat pada PO ini."
                                    />
                                ) : (
                                    <p className="text-xs text-muted-foreground italic pl-1">Belum ada rijek tercatat pada PO ini.</p>
                                )}
                            </div>

                            {/* Refund Detail Table */}
                            <div>
                                <h4 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Rincian Refund Dana ({(order.refunds ?? []).length})
                                </h4>
                                {order.refunds?.length > 0 ? (
<DataTable
                                        columns={refundColumns}
                                        data={order.refunds ?? []}
                                        searchPlaceholder="Cari no refund, jenis..."
                                        exportFileName={`Refund_${order.no_po}`}
                                        emptyMessage="Belum ada pengajuan refund pada PO ini."
                                    />
                                ) : (
                                    <p className="text-xs text-muted-foreground italic pl-1">Belum ada pengajuan refund pada PO ini.</p>
                                )}
                            </div>
                        </CardContent>
                    )}
                </Card>
                </>
                )}
            </div>

            <UnlockDialog order={order} open={openUnlock} onOpenChange={setOpenUnlock} canUnlock={can?.unlock} />
            <RelockDialog order={order} open={openRelock} onOpenChange={setOpenRelock} canUnlock={can?.unlock} />
            <CompareVersionsDialog order={order} versions={versions} open={openCompare} onOpenChange={setOpenCompare} initialV1={selectedV1} initialV2={selectedV2} />
            <AddPaymentDialog order={order} open={openPayment} onOpenChange={setOpenPayment} banks={banks} jenis_pembayarans={jenis_pembayarans} />
            <EditPaymentDialog payment={selectedPayment} open={openEditPayment} onOpenChange={setOpenEditPayment} banks={banks} jenis_pembayarans={jenis_pembayarans} />
            <UpdateShippingDialog order={order} open={openShipping} onOpenChange={setOpenShipping} ekspedisis={ekspedisis} />

            <Dialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus PO Draft?</DialogTitle>
                        <DialogDescription>PO ini akan dihapus permanen.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmDelete(false)}>Batal</Button>
                        <Button variant="destructive" onClick={doDelete}>Hapus</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
