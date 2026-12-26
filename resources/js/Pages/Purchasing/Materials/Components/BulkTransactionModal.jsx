import { toDateInput } from '@/lib/utils';
import React, { useState, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
    Layers,
    Plus,
    Trash2,
    AlertTriangle,
    PackageCheck,
    Palette,
    FileText,
    Droplets,
    Sparkles
} from 'lucide-react';
import { toast } from 'sonner';

const CATEGORY_META = {
    KAIN_PUTIH: { label: 'Kain Putih', icon: Layers, color: 'text-blue-600 bg-blue-50 border-blue-200' },
    KAIN_WARNA: { label: 'Kain Warna', icon: Palette, color: 'text-purple-600 bg-purple-50 border-purple-200' },
    KERTAS: { label: 'Kertas Printing', icon: FileText, color: 'text-amber-600 bg-amber-50 border-amber-200' },
    TINTA: { label: 'Tinta Printing', icon: Droplets, color: 'text-rose-600 bg-rose-50 border-rose-200' },
};

export default function BulkTransactionModal({
    isOpen,
    onClose,
    allStocks = [],
    locations = [],
    divisions = []
}) {
    const [selectedCategoryFilter, setSelectedCategoryFilter] = useState('ALL');

    const { data, setData, post, processing, reset } = useForm({
        transaction_type: 'OUT',
        usage_date: toDateInput(),
        location_id: locations.length > 0 ? (typeof locations[0] === 'object' ? String(locations[0].id) : String(locations[0])) : '',
        department: 'Produksi',
        division: 'Produksi',
        operator_name: '',
        production_ref: '',
        general_notes: '',
        items: [
            { material_stock_id: '', quantity: '', notes: '' }
        ]
    });

    useEffect(() => {
        if (isOpen) {
            setData(prev => ({
                ...prev,
                items: prev.items.length > 0 ? prev.items : [{ material_stock_id: allStocks[0] ? String(allStocks[0].id) : '', quantity: '', notes: '' }]
            }));
        }
    }, [isOpen]);

    const handleAddItemRow = (presetStockId = '') => {
        setData('items', [
            ...data.items,
            { material_stock_id: presetStockId || (allStocks[0] ? String(allStocks[0].id) : ''), quantity: '', notes: '' }
        ]);
    };

    const handleRemoveItemRow = (index) => {
        if (data.items.length <= 1) {
            toast.error('Minimal harus ada 1 material dalam transaksi massal.');
            return;
        }
        const updated = [...data.items];
        updated.splice(index, 1);
        setData('items', updated);
    };

    const handleItemChange = (index, field, value) => {
        const updated = [...data.items];
        updated[index] = { ...updated[index], [field]: value };
        setData('items', updated);
    };

    const handleSubmit = (e) => {
        e.preventDefault();

        if (!data.items || data.items.length === 0) {
            toast.error('Tambahkan minimal 1 item material.');
            return;
        }

        for (let i = 0; i < data.items.length; i++) {
            const item = data.items[i];
            if (!item.material_stock_id) {
                toast.error(`Baris #${i + 1}: Silakan pilih material.`);
                return;
            }
            if (!item.quantity || Number(item.quantity) <= 0) {
                toast.error(`Baris #${i + 1}: Kuantitas harus lebih dari 0.`);
                return;
            }
        }

        post(route('purchasing.materials.transactions.bulkStore'), {
            onSuccess: () => {
                toast.success('Pemakaian material berhasil disimpan.');
                reset();
                onClose();
            },
            onError: (errs) => {
                const msg = Object.values(errs)[0] || 'Periksa kembali kelengkapan form input.';
                toast.error(msg);
            }
        });
    };

    const filteredCatalogStocks = allStocks.filter(s => {
        const matchCat = selectedCategoryFilter === 'ALL' || s.material_type === selectedCategoryFilter;
        return matchCat;
    });

    const getStockById = (id) => allStocks.find(s => String(s.id) === String(id));

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-w-4xl max-h-[92vh] flex flex-col bg-white dark:bg-slate-900 rounded-2xl p-0 shadow-2xl overflow-hidden border border-slate-200 dark:border-slate-800">
                {/* Header */}
                <DialogHeader className="p-5 pb-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <DialogTitle className="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
                            <div className="p-2 rounded-xl text-white shadow-xs bg-rose-600">
                                <PackageCheck className="h-5 w-5" />
                            </div>
                            <div>
                                <span>
                                    Pencatatan Pemakaian Massal (Bulk Keluar SPK)
                                </span>
                                <p className="text-xs font-normal text-slate-500 mt-0.5">
                                    Catat pengeluaran beberapa material produksi sekaligus ke operator tanpa harus berpindah-pindah tab kategori.
                                </p>
                            </div>
                        </DialogTitle>

                    </div>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="flex-1 flex flex-col overflow-hidden">
                    <div className="flex-1 overflow-y-auto p-5 space-y-5">
                        
                        {/* 1. Header Informasi Referensi & Pemakai/Penerima */}
                        <div className="p-4 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-800 space-y-3">
                            <div className="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
                                <Sparkles className="w-3.5 h-3.5 text-indigo-500" />
                                Informasi Surat Tugas / SPK Produksi
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        No. SPK / No. Order Keluar *
                                    </Label>
                                    <Input
                                        type="text"
                                        value={data.production_ref}
                                        onChange={(e) => setData('production_ref', e.target.value)}
                                        placeholder="Contoh: SPK-2026-081"
                                        className="mt-1 h-8 text-xs font-semibold"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        Tanggal Transaksi *
                                    </Label>
                                    <Input
                                        type="date"
                                        value={data.usage_date}
                                        onChange={(e) => setData('usage_date', e.target.value)}
                                        className="mt-1 h-8 text-xs font-medium"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        Lokasi Gudang / Ruko
                                    </Label>
                                    <Select
                                        value={String(data.location_id)}
                                        onValueChange={(val) => setData('location_id', val)}
                                    >
                                        <SelectTrigger className="mt-1 h-8 text-xs">
                                            <SelectValue placeholder="Pilih Lokasi" />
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
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
                                <div>
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        Divisi Pemohon
                                    </Label>
                                    <Select
                                        value={data.division}
                                        onValueChange={(val) => setData('division', val)}
                                    >
                                        <SelectTrigger className="mt-1 h-8 text-xs">
                                            <SelectValue placeholder="Pilih Divisi" />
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
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        Operator / Pemegang SPK
                                    </Label>
                                    <Input
                                        type="text"
                                        value={data.operator_name}
                                        onChange={(e) => setData('operator_name', e.target.value)}
                                        placeholder="Nama staf pemotong / penjahit"
                                        className="mt-1 h-8 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-[11px] font-semibold text-slate-600 dark:text-slate-400">
                                        Catatan Umum Transaksi
                                    </Label>
                                    <Input
                                        type="text"
                                        value={data.general_notes}
                                        onChange={(e) => setData('general_notes', e.target.value)}
                                        placeholder="Nama proyek / baju jersey..."
                                        className="mt-1 h-8 text-xs"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* 2. Daftar Material Multi-Row */}
                        <div className="space-y-2">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <Label className="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
                                    <Layers className="w-3.5 h-3.5 text-indigo-600" />
                                    Daftar Material yang Dikeluarkan ({data.items.length} Item)
                                </Label>

                                {/* Filter Kelompok untuk mempermudah pemilihan */}
                                <div className="flex flex-wrap items-center gap-1">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedCategoryFilter('ALL')}
                                        className={`px-2 py-1 rounded-md text-[11px] font-semibold transition ${
                                            selectedCategoryFilter === 'ALL'
                                                ? 'bg-slate-900 text-white dark:bg-indigo-600'
                                                : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 hover:bg-slate-200'
                                        }`}
                                    >
                                        Semua Kelompok
                                    </button>
                                    {Object.entries(CATEGORY_META).map(([key, meta]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() => setSelectedCategoryFilter(key)}
                                            className={`px-2 py-1 rounded-md text-[11px] font-semibold transition flex items-center gap-1 ${
                                                selectedCategoryFilter === key
                                                    ? 'bg-slate-900 text-white dark:bg-indigo-600'
                                                    : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 hover:bg-slate-200'
                                            }`}
                                        >
                                            {meta.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {/* Multi-Item Table Rows */}
                            <div className="space-y-2.5">
                                {data.items.map((item, idx) => {
                                    const stock = getStockById(item.material_stock_id);
                                    const isExceeding = stock && Number(item.quantity || 0) > stock.current_stock;
                                    const meta = stock ? CATEGORY_META[stock.material_type] : null;

                                    return (
                                        <div
                                            key={idx}
                                            className={`p-3.5 rounded-xl border transition-all ${
                                                isExceeding
                                                    ? 'bg-rose-50/50 border-rose-300 dark:bg-rose-950/20 dark:border-rose-900'
                                                    : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-800 shadow-2xs'
                                            }`}
                                        >
                                            <div className="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
                                                {/* Nomor urut & Kelompok */}
                                                <div className="sm:col-span-5 space-y-1">
                                                    <div className="flex items-center justify-between">
                                                        <span className="text-[10px] font-bold text-slate-400 uppercase">
                                                            Item #{idx + 1} {meta && <span className={`ml-1 px-1.5 py-0.2 rounded text-[9px] ${meta.color}`}>{meta.label}</span>}
                                                        </span>
                                                        {stock && (
                                                            <span className="text-[10px] font-mono text-slate-500">
                                                                <>Sisa: <strong className={stock.is_critical ? 'text-rose-600' : 'text-emerald-600'}>{stock.current_stock} {stock.unit}</strong></>
                                                            </span>
                                                        )}
                                                    </div>
                                                    <Select
                                                        value={String(item.material_stock_id)}
                                                        onValueChange={(val) => handleItemChange(idx, 'material_stock_id', val)}
                                                    >
                                                        <SelectTrigger className="h-8 text-xs font-semibold">
                                                            <SelectValue placeholder="— Pilih Material —" />
                                                        </SelectTrigger>
                                                        <SelectContent className="max-h-60">
                                                            {allStocks.map((s) => (
                                                                <SelectItem key={s.id} value={String(s.id)}>
                                                                    [{CATEGORY_META[s.material_type]?.label.slice(0, 4) || s.material_type}] {s.name} ({s.code}) — {s.current_stock} {s.unit}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </div>

                                                {/* Kuantitas Input */}
                                                <div className="sm:col-span-3 space-y-1">
                                                    <Label className="text-[10px] font-bold text-slate-500 uppercase block">
                                                        Qty Keluar {stock ? `(${stock.unit})` : ''} *
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        min="0.01"
                                                        value={item.quantity}
                                                        onChange={(e) => handleItemChange(idx, 'quantity', e.target.value)}
                                                        placeholder="0.00"
                                                        className={`h-8 text-xs font-mono font-bold ${
                                                            isExceeding ? 'border-rose-500 text-rose-600 focus:ring-rose-500' : ''
                                                        }`}
                                                        required
                                                    />
                                                </div>

                                                {/* Catatan Item */}
                                                <div className="sm:col-span-3 space-y-1">
                                                    <Label className="text-[10px] font-bold text-slate-500 uppercase block">
                                                        Keterangan Item
                                                    </Label>
                                                    <Input
                                                        type="text"
                                                        value={item.notes}
                                                        onChange={(e) => handleItemChange(idx, 'notes', e.target.value)}
                                                        placeholder="Pola potong / kebutuhan..."
                                                        className="h-8 text-xs"
                                                    />
                                                </div>

                                                {/* Action Hapus Row */}
                                                <div className="sm:col-span-1 flex items-end justify-center pt-3 sm:pt-0">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => handleRemoveItemRow(idx)}
                                                        className="h-8 w-8 p-0 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg"
                                                        title="Hapus Baris"
                                                    >
                                                        <Trash2 className="w-4 h-4" />
                                                    </Button>
                                                </div>
                                            </div>

                                            {/* Preview Saldo Baru */}
                                            {stock && Number(item.quantity) > 0 && (
                                                <div className="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px]">
                                                    <span className="text-slate-500">
                                                        <span className={isExceeding ? 'text-rose-600 font-semibold' : 'text-slate-600'}>
                                                                Sisa stok akhir: {Math.max(0, Number(stock.current_stock) - Number(item.quantity)).toLocaleString()} {stock.unit}
                                                            </span>
                                                    </span>
                                                    {isExceeding && (
                                                        <span className="text-rose-600 font-bold flex items-center gap-1">
                                                            <AlertTriangle className="w-3 h-3" /> Melebihi saldo fisik!
                                                        </span>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>

                            {/* Tombol Tambah Baris */}
                            <div className="pt-1 flex items-center justify-between">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => handleAddItemRow()}
                                    className="text-xs font-semibold text-indigo-600 border-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-950/40"
                                >
                                    <Plus className="w-3.5 h-3.5 mr-1" />
                                    Tambah Baris Material
                                </Button>

                                <span className="text-xs text-slate-400 font-medium">
                                    Total <strong>{data.items.length}</strong> material dalam batch ini
                                </span>
                            </div>
                        </div>

                        {/* Quick Add Presets: Klik Cepat untuk menambahkan material */}
                        <div className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-800 space-y-2">
                            <div className="flex items-center justify-between text-xs font-semibold text-slate-500">
                                <span className="flex items-center gap-1">
                                    <Sparkles className="w-3.5 h-3.5 text-amber-500" />
                                    Katalog Cepat (Klik untuk langsung menambahkan ke tabel input)
                                </span>
                                <span className="text-[11px] text-slate-400">{filteredCatalogStocks.length} item</span>
                            </div>
                            <div className="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto pr-1">
                                {filteredCatalogStocks.slice(0, 16).map((stock) => (
                                    <button
                                        key={stock.id}
                                        type="button"
                                        onClick={() => handleAddItemRow(String(stock.id))}
                                        className="text-[11px] px-2.5 py-1 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:border-indigo-400 text-slate-700 dark:text-slate-300 flex items-center gap-1.5 transition shadow-2xs hover:bg-indigo-50/50"
                                    >
                                        <Plus className="w-3 h-3 text-indigo-500" />
                                        <span className="font-medium truncate max-w-[150px]">{stock.name}</span>
                                        <span className="text-[10px] text-slate-400 font-mono">({stock.current_stock} {stock.unit})</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Footer */}
                    <DialogFooter className="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60 flex items-center justify-between gap-3">
                        <div className="text-xs text-slate-500">
                            Mode: <strong className="text-rose-600">
                                Pemakaian Keluar (Outbound)
                            </strong> - Ref: <strong>{data.production_ref || '-'}</strong>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onClose}
                                disabled={processing}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={processing}
                                className="text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-sm"
                            >
                                {processing 
                                    ? 'Menyimpan...' 
                                    : `Simpan Semua ${data.items.length} Pengeluaran (Bulk)`}
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
