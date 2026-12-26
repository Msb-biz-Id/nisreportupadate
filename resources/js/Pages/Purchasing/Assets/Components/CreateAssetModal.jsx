import { toDateInput } from '@/lib/utils';
import React, { useState, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { X, Plus, Sparkles, Save, ShieldCheck, Camera, Receipt, Eye, Trash2, FileText } from 'lucide-react';
import AssetPhotoPreviewModal from './AssetPhotoPreviewModal';

export default function CreateAssetModal({ 
    isOpen, 
    onClose, 
    categories = [], 
    departments = [], 
    departmentDivisionMap = {},
    employees = [], 
    locations = [], 
    units = [] 
}) {
    if (!isOpen) return null;

    const [suggestions, setSuggestions] = useState([]);
    const [isSuggesting, setIsSuggesting] = useState(false);
    const [productPreviews, setProductPreviews] = useState([]);
    const [receiptPreview, setReceiptPreview] = useState(null);
    const [previewModal, setPreviewModal] = useState({ open: false, photos: [], index: 0, title: '' });

    const form = useForm({
        asset_name: '',
        category_code: '',
        department: '',
        department_code: '',
        division: '',
        position: '',
        pic_employee_id: '',
        location_id: '',
        unit: 'Unit',
        quantity: 1,
        purchase_date: toDateInput(),
        acquisition_cost: '',
        specification: '',
        notes: '',
        receipt_number: '',
        warranty_code: '',
        warranty_expires_at: '',
        product_photos: [],
        receipt_photo: null,
    });

    useEffect(() => {
        return () => {
            productPreviews.forEach((p) => URL.revokeObjectURL(p.url));
            if (receiptPreview?.url) URL.revokeObjectURL(receiptPreview.url);
        };
    }, []);

    // Smart Suggestion Debounce saat mengetik nama barang
    useEffect(() => {
        const query = form.data.asset_name.trim();
        if (query.length < 2) {
            setSuggestions([]);
            return;
        }

        const timeout = setTimeout(async () => {
            setIsSuggesting(true);
            try {
                const res = await fetch(`/purchasing/assets/suggest-category?keyword=${encodeURIComponent(query)}`);
                const data = await res.json();
                setSuggestions(data.suggestions || []);
            } catch (err) {
                console.error('Failed to fetch suggestions', err);
            } finally {
                setIsSuggesting(false);
            }
        }, 300);

        return () => clearTimeout(timeout);
    }, [form.data.asset_name]);

    // Opsi divisi dinamis terikat departemen terpilih
    const availableDivisions = form.data.department && departmentDivisionMap[form.data.department]
        ? departmentDivisionMap[form.data.department]
        : Object.values(departmentDivisionMap).flat().filter((v, i, a) => a.indexOf(v) === i);

    const handleSelectDepartment = (e) => {
        const selectedDeptName = e.target.value;
        const found = departments.find(d => d.name === selectedDeptName);
        const validDivs = selectedDeptName ? (departmentDivisionMap[selectedDeptName] || []) : [];
        form.setData({
            ...form.data,
            department: selectedDeptName,
            department_code: found ? found.code : '',
            division: validDivs.includes(form.data.division) ? form.data.division : '',
        });
    };

    const handleApplySuggestion = (catCode) => {
        form.setData('category_code', catCode);
        setSuggestions([]);
    };

    const handleProductPhotosChange = (e) => {
        const files = Array.from(e.target.files || []);
        if (!files.length) return;

        const newPreviews = files.map((file) => ({
            url: URL.createObjectURL(file),
            title: file.name,
        }));

        const mergedFiles = [...(form.data.product_photos || []), ...files].slice(0, 10);
        const mergedPreviews = [...productPreviews, ...newPreviews].slice(0, 10);

        form.setData('product_photos', mergedFiles);
        setProductPreviews(mergedPreviews);
        e.target.value = '';
    };

    const handleRemoveProductPhoto = (index) => {
        const target = productPreviews[index];
        if (target?.url) URL.revokeObjectURL(target.url);

        form.setData(
            'product_photos',
            (form.data.product_photos || []).filter((_, i) => i !== index)
        );
        setProductPreviews((prev) => prev.filter((_, i) => i !== index));
    };

    const handleReceiptPhotoChange = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (receiptPreview?.url) URL.revokeObjectURL(receiptPreview.url);

        form.setData('receipt_photo', file);
        setReceiptPreview({
            url: URL.createObjectURL(file),
            title: file.name,
            isPdf: file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'),
        });
        e.target.value = '';
    };

    const handleRemoveReceiptPhoto = () => {
        if (receiptPreview?.url) URL.revokeObjectURL(receiptPreview.url);
        form.setData('receipt_photo', null);
        setReceiptPreview(null);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route('purchasing.assets.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                productPreviews.forEach((p) => URL.revokeObjectURL(p.url));
                if (receiptPreview?.url) URL.revokeObjectURL(receiptPreview.url);
                setProductPreviews([]);
                setReceiptPreview(null);
                form.reset();
                onClose();
            }
        });
    };

    return (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
            <div className="w-full max-w-2xl max-h-[90vh] flex flex-col bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                {/* Header */}
                <div className="p-5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50 dark:bg-slate-800/50">
                    <div className="flex items-center gap-2.5">
                        <div className="p-2 bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 rounded-lg">
                            <Plus className="w-5 h-5" />
                        </div>
                        <div>
                            <h3 className="text-base font-bold text-slate-900 dark:text-slate-100">Registrasi Cepat Aset Baru (Quick)</h3>
                            <p className="text-xs text-slate-500">Kode aset resmi akan digenerate otomatis: [Kategori].[Dept].[026].[Urut]</p>
                        </div>
                    </div>
                    <button onClick={onClose} className="p-1.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-lg">
                        <X className="w-5 h-5" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="p-5 space-y-4 overflow-y-auto">
                    {/* Nama Barang & Smart Suggestion Engine */}
                    <div>
                        <div className="flex items-center justify-between mb-1">
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                Nama Barang / Aset <span className="text-rose-500">*</span>
                            </label>
                            {isSuggesting && (
                                <span className="text-[10px] text-indigo-500 flex items-center gap-1">
                                    <Sparkles className="w-3 h-3 animate-spin" /> Menganalisis kategori...
                                </span>
                            )}
                        </div>
                        <input
                            type="text"
                            required
                            placeholder="Contoh: Laptop ThinkPad T14, Mesin Jahit Singer, Meja Staff..."
                            value={form.data.asset_name}
                            onChange={(e) => form.setData('asset_name', e.target.value)}
                            className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                        />
                        {form.errors.asset_name && (
                            <p className="text-[11px] text-rose-500 mt-1">{form.errors.asset_name}</p>
                        )}

                        {/* Chips Smart Suggestion */}
                        {suggestions.length > 0 && (
                            <div className="mt-2 p-2.5 bg-indigo-50/70 dark:bg-indigo-950/40 rounded-xl border border-indigo-100 dark:border-indigo-900/40">
                                <div className="text-[10px] font-bold text-indigo-700 dark:text-indigo-300 flex items-center gap-1 mb-1.5">
                                    <Sparkles className="w-3 h-3" />
                                    Smart Suggestion Kategori Aset:
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    {suggestions.map((s, idx) => (
                                        <button
                                            key={idx}
                                            type="button"
                                            onClick={() => handleApplySuggestion(s.category_code)}
                                            className="px-2 py-1 text-[11px] font-semibold bg-white dark:bg-slate-800 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-lg hover:bg-indigo-600 hover:text-white dark:hover:bg-indigo-600 transition-colors shadow-xs"
                                        >
                                            [{s.category_code}] {s.category_name}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Kategori Resmi (20 Opsi) & Departemen (HRIS) */}
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Kategori Aset Resmi <span className="text-rose-500">*</span>
                            </label>
                            <select
                                required
                                value={form.data.category_code}
                                onChange={(e) => form.setData('category_code', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 focus:ring-indigo-500"
                            >
                                <option value="">Pilih Kategori</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.code}>[{c.code}] {c.name}</option>
                                ))}
                            </select>
                            {form.errors.category_code && (
                                <p className="text-[11px] text-rose-500">{form.errors.category_code}</p>
                            )}
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Departemen Penanggung Jawab <span className="text-rose-500">*</span>
                            </label>
                            <select
                                required
                                value={form.data.department}
                                onChange={handleSelectDepartment}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 focus:ring-indigo-500"
                            >
                                <option value="">Pilih Departemen (HRIS)</option>
                                {departments.map((d, idx) => (
                                    <option key={idx} value={d.name}>{d.name} ({d.code})</option>
                                ))}
                            </select>
                            {form.errors.department && (
                                <p className="text-[11px] text-rose-500">{form.errors.department}</p>
                            )}
                        </div>
                    </div>

                    {/* Divisi (Cascaded dari Departemen) & Pemegang Fisik */}
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Divisi Operasional (HRIS)
                            </label>
                            <select
                                value={form.data.division}
                                onChange={(e) => form.setData('division', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 focus:ring-indigo-500"
                            >
                                <option value="">-- Pilih Divisi {form.data.department ? `(${form.data.department})` : ''} --</option>
                                {availableDivisions.map((div, idx) => (
                                    <option key={idx} value={div}>{div}</option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Pemegang Fisik (PIC Karyawan)
                            </label>
                            <select
                                value={form.data.pic_employee_id}
                                onChange={(e) => {
                                    const empId = e.target.value;
                                    const emp = employees.find(em => String(em.id) === String(empId));
                                    if (emp) {
                                        const foundDept = departments.find(d => d.name === emp.department);
                                        form.setData({
                                            ...form.data,
                                            pic_employee_id: empId,
                                            ...(emp.department ? {
                                                department: emp.department,
                                                department_code: foundDept ? foundDept.code : form.data.department_code,
                                            } : {}),
                                            ...(emp.division ? { division: emp.division } : {}),
                                            ...(emp.position ? { position: emp.position } : {}),
                                        });
                                    } else {
                                        form.setData('pic_employee_id', empId);
                                    }
                                }}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="">Pilih Karyawan HRIS</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.name} ({emp.department || 'Umum'}{emp.division ? ` - ${emp.division}` : ''})
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {/* Lokasi Ruko & Satuan Barang */}
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Lokasi Ruko / Gudang
                            </label>
                            <select
                                value={form.data.location_id}
                                onChange={(e) => form.setData('location_id', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="">Pilih Lokasi</option>
                                {locations.map((loc, idx) => {
                                    const id = typeof loc === 'object' ? loc.id : loc;
                                    const name = typeof loc === 'object' ? loc.name : loc;
                                    return <option key={id || idx} value={id}>{name}</option>;
                                })}
                            </select>
                        </div>
                    </div>

                    {/* Biaya Perolehan & Tanggal */}
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Biaya Perolehan (Rp)
                            </label>
                            <input
                                type="number"
                                min="0"
                                placeholder="0"
                                value={form.data.acquisition_cost}
                                onChange={(e) => form.setData('acquisition_cost', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Tanggal Perolehan
                            </label>
                            <input
                                type="date"
                                value={form.data.purchase_date}
                                onChange={(e) => form.setData('purchase_date', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                    </div>

                    {/* Satuan & Jumlah */}
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah (Qty)</label>
                            <input
                                type="number"
                                min="1"
                                value={form.data.quantity}
                                onChange={(e) => form.setData('quantity', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Satuan Aset</label>
                            <select
                                value={form.data.unit}
                                onChange={(e) => form.setData('unit', e.target.value)}
                                className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="Unit">Unit</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.name}>{u.name}</option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <div>
                        <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Spesifikasi Singkat</label>
                        <textarea
                            rows={2}
                            placeholder="Merek, tipe atau catatan kondisi barang..."
                            value={form.data.specification}
                            onChange={(e) => form.setData('specification', e.target.value)}
                            className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    {/* Section Khusus: Informasi Garansi & Bukti Pembelian */}
                    <div className="p-4 rounded-xl bg-emerald-50/50 dark:bg-emerald-950/20 border border-emerald-200/80 dark:border-emerald-900/50 space-y-3">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                            <div>
                                <h4 className="text-xs font-bold text-slate-800 dark:text-slate-200">
                                    Informasi Garansi Produk &amp; Bukti Pembelian
                                </h4>
                                <p className="text-[11px] text-slate-500">
                                    Foto akan tersimpan otomatis di folder berdasarkan nama aset.
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Nomor Nota
                                </label>
                                <input
                                    type="text"
                                    placeholder="No. bukti pembelian..."
                                    value={form.data.receipt_number}
                                    onChange={(e) => form.setData('receipt_number', e.target.value)}
                                    className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                                />
                                {form.errors.receipt_number && (
                                    <p className="text-[11px] text-rose-500 mt-1">{form.errors.receipt_number}</p>
                                )}
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Kode Garansi
                                </label>
                                <input
                                    type="text"
                                    placeholder="Kode / registrasi garansi..."
                                    value={form.data.warranty_code}
                                    onChange={(e) => form.setData('warranty_code', e.target.value)}
                                    className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                                />
                                {form.errors.warranty_code && (
                                    <p className="text-[11px] text-rose-500 mt-1">{form.errors.warranty_code}</p>
                                )}
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Tanggal Maksimal Garansi
                                </label>
                                <input
                                    type="date"
                                    value={form.data.warranty_expires_at}
                                    onChange={(e) => form.setData('warranty_expires_at', e.target.value)}
                                    className="w-full text-xs rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800"
                                />
                                {form.errors.warranty_expires_at && (
                                    <p className="text-[11px] text-rose-500 mt-1">{form.errors.warranty_expires_at}</p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            {/* Multi Upload Foto Produk */}
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Foto Produk (Bisa &gt; 1 foto)
                                </label>
                                <label className="flex items-center justify-center gap-2 px-3 py-2.5 rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 hover:border-indigo-400 cursor-pointer text-xs text-slate-600 dark:text-slate-300 transition">
                                    <Camera className="w-4 h-4 text-indigo-500" />
                                    <span>Tambah Foto Produk ({productPreviews.length}/10)</span>
                                    <input
                                        type="file"
                                        multiple
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={handleProductPhotosChange}
                                        className="hidden"
                                    />
                                </label>
                                {(form.errors.product_photos || form.errors['product_photos.0']) && (
                                    <p className="text-[11px] text-rose-500 mt-1">
                                        {form.errors.product_photos || form.errors['product_photos.0']}
                                    </p>
                                )}

                                {productPreviews.length > 0 && (
                                    <div className="grid grid-cols-4 gap-2 mt-2">
                                        {productPreviews.map((p, idx) => (
                                            <div key={idx} className="relative group aspect-square rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 bg-white">
                                                <img
                                                    src={p.url}
                                                    alt={p.title}
                                                    className="w-full h-full object-cover cursor-pointer"
                                                    onClick={() => setPreviewModal({ open: true, photos: productPreviews, index: idx, title: 'Foto Produk' })}
                                                />
                                                <div className="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition flex items-center justify-center gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => setPreviewModal({ open: true, photos: productPreviews, index: idx, title: 'Foto Produk' })}
                                                        className="p-1 rounded bg-white/90 text-slate-800 hover:bg-white"
                                                        title="Lihat Foto"
                                                    >
                                                        <Eye className="w-3 h-3" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveProductPhoto(idx)}
                                                        className="p-1 rounded bg-rose-600 text-white hover:bg-rose-700"
                                                        title="Hapus"
                                                    >
                                                        <Trash2 className="w-3 h-3" />
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Upload Foto Nota / Kwitansi */}
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Foto Nota / Kwitansi
                                </label>
                                <label className="flex items-center justify-center gap-2 px-3 py-2.5 rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 hover:border-emerald-400 cursor-pointer text-xs text-slate-600 dark:text-slate-300 transition">
                                    <Receipt className="w-4 h-4 text-emerald-500" />
                                    <span>{receiptPreview ? 'Ganti Foto Nota' : 'Upload Nota / Kwitansi'}</span>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                        onChange={handleReceiptPhotoChange}
                                        className="hidden"
                                    />
                                </label>
                                {form.errors.receipt_photo && (
                                    <p className="text-[11px] text-rose-500 mt-1">{form.errors.receipt_photo}</p>
                                )}

                                {receiptPreview && (
                                    <div className="mt-2 flex items-center justify-between gap-2 p-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900">
                                        <div className="flex items-center gap-2 min-w-0">
                                            {receiptPreview.isPdf ? (
                                                <FileText className="w-6 h-6 text-rose-500 shrink-0" />
                                            ) : (
                                                <img
                                                    src={receiptPreview.url}
                                                    alt={receiptPreview.title}
                                                    className="w-9 h-9 rounded object-cover border cursor-pointer shrink-0"
                                                    onClick={() => setPreviewModal({ open: true, photos: [receiptPreview], index: 0, title: 'Foto Nota / Kwitansi' })}
                                                />
                                            )}
                                            <span className="text-[11px] text-slate-700 dark:text-slate-300 truncate">{receiptPreview.title}</span>
                                        </div>
                                        <div className="flex items-center gap-1 shrink-0">
                                            {!receiptPreview.isPdf && (
                                                <button
                                                    type="button"
                                                    onClick={() => setPreviewModal({ open: true, photos: [receiptPreview], index: 0, title: 'Foto Nota / Kwitansi' })}
                                                    className="p-1 text-indigo-600 hover:bg-indigo-50 rounded"
                                                    title="Lihat Foto"
                                                >
                                                    <Eye className="w-3.5 h-3.5" />
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={handleRemoveReceiptPhoto}
                                                className="p-1 text-rose-600 hover:bg-rose-50 rounded"
                                                title="Hapus"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="pt-3 border-t border-slate-200 dark:border-slate-800 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={onClose}
                            className="px-4 py-2 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold shadow-sm flex items-center gap-1.5 disabled:opacity-50"
                        >
                            <Save className="w-4 h-4" />
                            Simpan & Generate Kode
                        </button>
                    </div>
                </form>
            </div>

            <AssetPhotoPreviewModal
                isOpen={previewModal.open}
                onClose={() => setPreviewModal((prev) => ({ ...prev, open: false }))}
                photos={previewModal.photos}
                initialIndex={previewModal.index}
                title={previewModal.title}
            />
        </div>
    );
}
