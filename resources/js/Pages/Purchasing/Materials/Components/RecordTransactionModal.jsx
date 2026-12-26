import { toDateInput } from '@/lib/utils';
import React, { useState, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
    ArrowUpRight,
    Layers
} from 'lucide-react';
import { toast } from 'sonner';

const CATEGORY_LABELS = {
    KAIN_PUTIH: 'Kain Putih',
    KAIN_WARNA: 'Kain Warna',
    KERTAS: 'Kertas Printing',
    TINTA: 'Tinta Printing',
};

export default function RecordTransactionModal({ 
    isOpen, 
    onClose, 
    stocks = [], 
    allStocks = [],
    locations = [],
    divisions = [],
    onOpenBulk,
    presetStock = null,
}) {
    const [useAllStocks, setUseAllStocks] = useState(false);

    const { data, setData, post, processing, reset } = useForm({
        material_stock_id: '',
        transaction_type: 'OUT',
        quantity: '',
        usage_date: toDateInput(),
        location_id: '',
        department: 'Produksi',
        division: 'Produksi',
        operator_name: '',
        production_ref: '',
        notes: '',
    });

    const activeStockList = useAllStocks || stocks.length === 0 ? (allStocks.length > 0 ? allStocks : stocks) : stocks;

    // Inisialisasi default stock atau preset
    useEffect(() => {
        if (isOpen) {
            if (presetStock) {
                setData(prev => ({
                    ...prev,
                    material_stock_id: String(presetStock.id),
                }));
            } else if (stocks.length > 0 && !data.material_stock_id) {
                setData('material_stock_id', String(stocks[0].id));
            }
        }
    }, [isOpen, stocks, presetStock]);

    const selectedStock = (allStocks.length > 0 ? allStocks : stocks).find(
        s => String(s.id) === String(data.material_stock_id)
    );

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!data.material_stock_id) {
            toast.error('Pilih material terlebih dahulu.');
            return;
        }
        if (!data.quantity || Number(data.quantity) <= 0) {
            toast.error('Jumlah kuantitas harus lebih dari 0.');
            return;
        }

        post(route('purchasing.materials.transactions.store'), {
            onSuccess: () => {
                toast.success('Pemakaian material berhasil dicatat dan saldo stok diperbarui.');
                reset();
                onClose();
            },
            onError: (errs) => {
                const msg = Object.values(errs)[0] || 'Periksa kembali kelengkapan form input.';
                toast.error(msg);
            }
        });
    };

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-w-xl max-h-[92vh] flex flex-col bg-white dark:bg-slate-900 rounded-2xl p-0 shadow-2xl overflow-hidden border border-slate-200 dark:border-slate-800">
                {/* Header */}
                <DialogHeader className="p-5 pb-3 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60">
                    <div className="flex items-start justify-between gap-3">
                        <DialogTitle className="text-base font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2.5">
                            <div className="p-2 rounded-xl shadow-2xs bg-rose-600 text-white">
                                <ArrowUpRight className="h-5 w-5" />
                            </div>
                            <div>
                                <span>Pencatatan Material Keluar</span>
                                <p className="text-xs font-normal text-slate-500 mt-0.5">
                                    Catat pemakaian material untuk SPK atau produksi.
                                </p>
                            </div>
                        </DialogTitle>
                    </div>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="flex-1 flex flex-col overflow-hidden">
                    <div className="flex-1 overflow-y-auto p-5 space-y-4">
                        {/* Banner shortcut ke Bulk Record */}
                        {onOpenBulk && (
                            <div className="p-3 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-900/60 flex items-center justify-between gap-3 text-xs">
                                <div className="flex items-center gap-2 text-indigo-900 dark:text-indigo-200">
                                    <Layers className="w-4 h-4 text-indigo-600 shrink-0" />
                                    <span>
                                        Mengeluarkan banyak material sekaligus untuk 1 SPK?
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => { onClose(); onOpenBulk(); }}
                                    className="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold shrink-0 text-[11px] shadow-2xs"
                                >
                                    Buka Mode Massal (Bulk Keluar)
                                </button>
                            </div>
                        )}

                        {/* 3. Pilih Material Stock */}
                        <div>
                            <div className="flex items-center justify-between">
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Pilih Material
                                </Label>
                                {allStocks.length > stocks.length && (
                                    <button
                                        type="button"
                                        onClick={() => setUseAllStocks(!useAllStocks)}
                                        className="text-[11px] text-indigo-600 dark:text-indigo-400 hover:underline font-medium"
                                    >
                                        {useAllStocks ? 'Batasi Tab Ini' : 'Tampilkan Semua Kelompok'}
                                    </button>
                                )}
                            </div>

                            <Select 
                                value={String(data.material_stock_id)} 
                                onValueChange={(val) => setData('material_stock_id', val)}
                            >
                                <SelectTrigger className="mt-1 h-9 text-xs">
                                    <SelectValue placeholder="— Pilih Item Material —" />
                                </SelectTrigger>
                                <SelectContent className="max-h-60">
                                    {activeStockList.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            [{CATEGORY_LABELS[s.material_type] || s.material_type}] {s.name} ({s.code}) — Sisa: {s.current_stock} {s.unit}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            {selectedStock && (
                                <div className="flex items-center justify-between text-[11px] mt-1.5 p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-800">
                                    <span>Satuan: <strong className="text-slate-800 dark:text-slate-200">{selectedStock.unit}</strong></span>
                                    <span>Batas Min: <strong className="text-slate-800 dark:text-slate-200">{selectedStock.minimum_threshold} {selectedStock.unit}</strong></span>
                                    <span>Stok Fisik: <strong className={selectedStock.is_critical ? 'text-rose-600 font-bold' : 'text-emerald-600 font-bold'}>{selectedStock.current_stock} {selectedStock.unit}</strong></span>
                                </div>
                            )}
                        </div>

                        {/* 4. Kuantitas & Tanggal Transaksi */}
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Kuantitas {selectedStock ? `(${selectedStock.unit})` : ''} *
                                </Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={data.quantity}
                                    onChange={(e) => setData('quantity', e.target.value)}
                                    placeholder="0.00"
                                    className="mt-1 h-9 text-xs font-mono font-bold"
                                    required
                                />
                            </div>
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Tanggal Transaksi *
                                </Label>
                                <Input
                                    type="date"
                                    value={data.usage_date}
                                    onChange={(e) => setData('usage_date', e.target.value)}
                                    className="mt-1 h-9 text-xs"
                                    required
                                />
                            </div>
                        </div>

                        {/* 5. Lokasi & Referensi SPK / RO */}
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Lokasi Ruko / Gudang
                                </Label>
                                <Select 
                                    value={String(data.location_id)} 
                                    onValueChange={(val) => setData('location_id', val)}
                                >
                                    <SelectTrigger className="mt-1 h-9 text-xs">
                                        <SelectValue placeholder="— Pilih Lokasi —" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {locations.map((loc, idx) => {
                                            const id = typeof loc === 'object' ? String(loc.id) : String(loc);
                                            const name = typeof loc === 'object' ? loc.name : loc;
                                            return (
                                                <SelectItem key={id || idx} value={id}>
                                                    {name}
                                                </SelectItem>
                                            );
                                        })}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    No. SPK / No. PO Produksi / Referensi
                                </Label>
                                <Input
                                    type="text"
                                    value={data.production_ref}
                                    onChange={(e) => setData('production_ref', e.target.value)}
                                    placeholder="Contoh: SPK-2026-081"
                                    className="mt-1 h-9 text-xs font-semibold"
                                />
                            </div>
                        </div>

                        {/* 6. Divisi & Operator */}
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Divisi Pemohon / Pemakai
                                </Label>
                                <Select 
                                    value={data.division} 
                                    onValueChange={(val) => setData('division', val)}
                                >
                                    <SelectTrigger className="mt-1 h-9 text-xs">
                                        <SelectValue placeholder="— Pilih Divisi —" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {divisions.map((div) => (
                                            <SelectItem key={div} value={div}>
                                                {div}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                    Operator / Penerima
                                </Label>
                                <Input
                                    type="text"
                                    value={data.operator_name}
                                    onChange={(e) => setData('operator_name', e.target.value)}
                                    placeholder="Nama staf / operator"
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                        </div>

                        {/* 7. Catatan / Keterangan */}
                        <div>
                            <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase">
                                Keterangan / Catatan
                            </Label>
                            <Input
                                type="text"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                placeholder="Alasan pemakaian atau kondisi kain..."
                                className="mt-1 h-9 text-xs"
                            />
                        </div>
                    </div>

                    {/* Footer */}
                    <DialogFooter className="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60 flex items-center justify-end gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={onClose} disabled={processing} className="text-xs">
                            Batal
                        </Button>
                        <Button 
                            type="submit" 
                            size="sm" 
                            disabled={processing}
                            className="font-bold text-xs bg-rose-600 hover:bg-rose-700 text-white shadow-2xs"
                        >
                            {processing ? 'Menyimpan...' : 'Simpan Transaksi'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
