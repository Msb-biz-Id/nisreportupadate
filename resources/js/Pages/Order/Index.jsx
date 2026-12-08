import { Head, Link, router } from '@inertiajs/react';
import { useState, useCallback, useRef, useEffect } from 'react';
import { Plus, Pencil, Trash2, Search, Eye, Package, RotateCw, Copy, Check, X, Calendar, Download, CheckCircle2, Archive, Clock } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import StickyTableWrapper from '@/Components/StickyTableWrapper';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { formatDate, formatRupiah } from '@/lib/utils';

const STATUS_LABEL = {
    draft:            { label: 'Draft',                    variant: 'outline',     color: '#94A3B8' },
    baru_masuk:       { label: 'Baru Masuk',                variant: 'info',        color: '#3B82F6' },
    review:           { label: 'Review Produksi',          variant: 'secondary',   color: '#8B5CF6' },
    published:        { label: 'Baru Masuk',                variant: 'info',        color: '#3B82F6' },
    on_progress:      { label: 'Sedang Produksi',          variant: 'warning',     color: '#F59E0B' },
    selesai_produksi: { label: 'Selesai Produksi',         variant: 'success',     color: '#22C55E' },
    siap_dikirim:     { label: 'Siap Dikirim',             variant: 'info',        color: '#06B6D4' },
    sudah_dikirim:    { label: 'Sudah Dikirim',            variant: 'secondary',   color: '#6366F1' },
    delay:            { label: 'Delay',                    variant: 'destructive', color: '#EF4444' },
    hold:             { label: 'Hold',                     variant: 'warning',     color: '#F97316' },
    selesai:          { label: 'Selesai',                  variant: 'success',     color: '#10B981' },
};

function getOrderStatus(o) {
    if (o.status_po === 'published') {
        return o.end_production_date ? STATUS_LABEL.review : STATUS_LABEL.baru_masuk;
    }
    return STATUS_LABEL[o.status_po] ?? { label: o.status_po, variant: 'outline' };
}

const NONE = '__none__';

export default function OrderIndex({ orders, filters, statuses, statusCounts, archiveCounts, brands, can }) {
    const [search, setSearch]     = useState(filters?.q ?? '');
    const [status, setStatus]     = useState(filters?.status ?? 'all');
    const [brandId, setBrandId]   = useState(filters?.brand_id ?? '');
    const [dateFrom, setDateFrom] = useState(filters?.date_from ?? '');
    const [dateTo, setDateTo]     = useState(filters?.date_to ?? '');
    const [confirmDelete, setConfirmDelete] = useState(null);
    const [confirmComplete, setConfirmComplete] = useState(null);
    const [copied, setCopied]     = useState(false);
    const [showDatePanel, setShowDatePanel] = useState(!!(filters?.date_from || filters?.date_to));
    const isArchiveTab = (filters?.tab ?? 'active') === 'archive';

    function applyFilters(overrides = {}) {
        const activeTab = overrides.hasOwnProperty('tab') ? overrides.tab : (filters?.tab ?? 'active');
        router.get(route('orders.index'), {
            q:         overrides.hasOwnProperty('q') ? overrides.q : search,
            status:    (overrides.hasOwnProperty('status') ? overrides.status : status) === 'all' ? '' : (overrides.hasOwnProperty('status') ? overrides.status : status),
            brand_id:  (overrides.hasOwnProperty('brand_id') ? overrides.brand_id : brandId) === NONE ? '' : (overrides.hasOwnProperty('brand_id') ? overrides.brand_id : brandId),
            date_from: overrides.hasOwnProperty('date_from') ? overrides.date_from : dateFrom,
            date_to:   overrides.hasOwnProperty('date_to') ? overrides.date_to : dateTo,
            tab:       activeTab,
            per_page:  overrides.hasOwnProperty('per_page') ? overrides.per_page : (filters?.per_page ?? 25),
        }, { preserveScroll: true, preserveState: true });
    }

    const calculateDateRange = (preset) => {
        const today = new Date();
        const formatDateStr = (date) => {
            const offset = date.getTimezoneOffset();
            const localDate = new Date(date.getTime() - (offset * 60 * 1000));
            return localDate.toISOString().split('T')[0];
        };

        switch (preset) {
            case 'today':
                return { start: formatDateStr(today), end: formatDateStr(today) };
            case 'yesterday': {
                const yesterday = new Date(today);
                yesterday.setDate(today.getDate() - 1);
                return { start: formatDateStr(yesterday), end: formatDateStr(yesterday) };
            }
            case 'last_7': {
                const last7 = new Date(today);
                last7.setDate(today.getDate() - 6);
                return { start: formatDateStr(last7), end: formatDateStr(today) };
            }
            case 'last_30': {
                const last30 = new Date(today);
                last30.setDate(today.getDate() - 29);
                return { start: formatDateStr(last30), end: formatDateStr(today) };
            }
            case 'this_month': {
                const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
                const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                return { start: formatDateStr(firstDay), end: formatDateStr(lastDay) };
            }
            case 'last_month': {
                const firstDay = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                const lastDay = new Date(today.getFullYear(), today.getMonth(), 0);
                return { start: formatDateStr(firstDay), end: formatDateStr(lastDay) };
            }
            case 'this_year': {
                const firstDay = new Date(today.getFullYear(), 0, 1);
                const lastDay = new Date(today.getFullYear(), 11, 31);
                return { start: formatDateStr(firstDay), end: formatDateStr(lastDay) };
            }
            default:
                return { start: '', end: '' };
        }
    };

    const getActivePreset = () => {
        if (!dateFrom && !dateTo) return 'all';

        const today = new Date();
        const formatDateStr = (d) => {
            const pad = (n) => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
        };

        const todayStr = formatDateStr(today);
        const yesterday = new Date(today);
        yesterday.setDate(today.getDate() - 1);
        const yesterdayStr = formatDateStr(yesterday);

        if (dateFrom === todayStr && dateTo === todayStr) return 'today';
        if (dateFrom === yesterdayStr && dateTo === yesterdayStr) return 'yesterday';

        const last7 = new Date(today);
        last7.setDate(today.getDate() - 6);
        if (dateFrom === formatDateStr(last7) && dateTo === todayStr) return 'last_7';

        const last30 = new Date(today);
        last30.setDate(today.getDate() - 29);
        if (dateFrom === formatDateStr(last30) && dateTo === todayStr) return 'last_30';

        const thisMonthStart = formatDateStr(new Date(today.getFullYear(), today.getMonth(), 1));
        const thisMonthEnd = formatDateStr(new Date(today.getFullYear(), today.getMonth() + 1, 0));
        if (dateFrom === thisMonthStart && (dateTo === thisMonthEnd || dateTo === todayStr)) return 'this_month';

        const lastMonthStart = formatDateStr(new Date(today.getFullYear(), today.getMonth() - 1, 1));
        const lastMonthEnd = formatDateStr(new Date(today.getFullYear(), today.getMonth(), 0));
        if (dateFrom === lastMonthStart && dateTo === lastMonthEnd) return 'last_month';

        const thisYearStart = formatDateStr(new Date(today.getFullYear(), 0, 1));
        const thisYearEnd = formatDateStr(new Date(today.getFullYear(), 11, 31));
        if (dateFrom === thisYearStart && (dateTo === thisYearEnd || dateTo === todayStr)) return 'this_year';

        // Cek apakah persis mencakup 1 bulan
        if (dateFrom && dateTo && dateFrom.length === 10 && dateTo.length === 10) {
            const [y1, m1, d1] = dateFrom.split('-').map(Number);
            const [y2, m2, d2] = dateTo.split('-').map(Number);
            if (y1 === y2 && m1 === m2 && d1 === 1) {
                const endOfMonth = new Date(y1, m1, 0).getDate();
                if (d2 === endOfMonth) return 'specific_month';
            }
        }

        return 'custom';
    };

    const handlePresetClick = (preset) => {
        const range = calculateDateRange(preset);
        setDateFrom(range.start);
        setDateTo(range.end);
        applyFilters({ date_from: range.start, date_to: range.end });
    };

    const handleSpecificMonthChange = (monthVal) => {
        if (!monthVal) return;
        const [year, month] = monthVal.split('-').map(Number);
        const pad = (n) => String(n).padStart(2, '0');
        const start = `${year}-${pad(month)}-01`;
        const lastDay = new Date(year, month, 0).getDate();
        const end = `${year}-${pad(month)}-${pad(lastDay)}`;
        setDateFrom(start);
        setDateTo(end);
        applyFilters({ date_from: start, date_to: end });
    };

    const getDateFilterLabel = () => {
        if (!dateFrom && !dateTo) return "Filter Tanggal";
        const active = getActivePreset();
        if (active === 'today') return "Hari Ini";
        if (active === 'yesterday') return "Kemarin";
        if (active === 'last_7') return "7 Hari Terakhir";
        if (active === 'last_30') return "30 Hari Terakhir";
        if (active === 'this_month') return "Bulan Ini";
        if (active === 'last_month') return "Bulan Lalu";
        if (active === 'this_year') return "Tahun Ini";
        if (active === 'specific_month') {
            const [y, m] = dateFrom.split('-').map(Number);
            const monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            return `${monthNames[m]} ${y}`;
        }
        
        return `${dateFrom ? formatDate(dateFrom) : ''} - ${dateTo ? formatDate(dateTo) : ''}`;
    };

    function resetFilters() {
        setSearch(''); setStatus('all'); setBrandId('');
        setDateFrom(''); setDateTo(''); setShowDatePanel(false);
        router.get(route('orders.index'), {
            tab: filters?.tab ?? 'active',
            per_page: filters?.per_page ?? 25
        }, { preserveScroll: true, preserveState: true });
    }

    function doDelete() {
        if (!confirmDelete) return;
        router.delete(route('orders.destroy', confirmDelete.id), {
            preserveScroll: true,
            onSuccess: () => setConfirmDelete(null),
        });
    }

    function doComplete() {
        if (!confirmComplete) return;
        router.post(route('orders.complete', confirmComplete.id), {}, {
            preserveScroll: true,
            onSuccess: () => setConfirmComplete(null),
        });
    }

    const hasActiveFilter = search || (status && status !== 'all') || brandId || dateFrom || dateTo;
    const totalPo = Object.values(statusCounts ?? {}).reduce((s, v) => Number(s) + Number(v), 0);
    const summaryItems = statuses.filter((s) => Number(statusCounts?.[s] ?? 0) > 0).map((s) => ({ key: s, ...STATUS_LABEL[s], count: Number(statusCounts[s]) }));
    const colsCount = isArchiveTab
        ? (can?.filter_by_brand && brands?.length > 0 ? 3 : 2)
        : (can?.filter_by_brand && brands?.length > 0 ? 5 : 4);

    function copyToClipboard() {
        const headers = ['Nama PO', 'No. PO', 'Brand', 'Pelanggan', 'Tgl Masuk', 'Deadline', 'Status', 'Total', 'Sisa/Tunggakan', 'Pcs'];
        const rows = orders.data.map((o) => [
            o.nama_po,
            o.no_po,
            o.brand?.nama_brand ?? '',
            o.pelanggan?.nama ?? '',
            formatDate(o.tanggal_masuk),
            formatDate(o.deadline_customer),
            getOrderStatus(o)?.label ?? o.status_po,
            o.total_tagihan ?? 0,
            o.is_special_order || o.is_lunas ? 0 : (o.sisa_tagihan ?? 0),
            o.core_items_sum_quantity ?? 0,
        ]);

        const tsv = [headers, ...rows].map((r) => r.join('\t')).join('\n');
        navigator.clipboard.writeText(tsv).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        });
    }

    return (
        <AppLayout title="Order Management">
            <Head title="Order" />

            <div className="space-y-4">
                {/* Summary Cards — Active Tab Only */}
                {!isArchiveTab && (
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-5">
                        <button
                            onClick={() => { setStatus('all'); applyFilters({ status: 'all' }); }}
                            className={`rounded-xl border p-3 text-left transition hover:shadow-md ${status === 'all' ? 'border-slate-800 bg-slate-800 text-white' : 'bg-white hover:border-slate-400'}`}
                        >
                            <p className={`text-[10px] font-bold uppercase tracking-wider ${status === 'all' ? 'text-slate-300' : 'text-slate-400'}`}>Total PO</p>
                            <p className="mt-1 text-2xl font-black tabular-nums">{totalPo}</p>
                        </button>
                        {summaryItems.map((item) => (
                            <button
                                key={item.key}
                                onClick={() => { setStatus(item.key); applyFilters({ status: item.key }); }}
                                className="rounded-xl border p-3 text-left transition hover:shadow-md"
                                style={status === item.key
                                    ? { backgroundColor: item.color, borderColor: item.color, color: '#fff' }
                                    : { borderColor: item.color + '50', backgroundColor: item.color + '10' }
                                }
                            >
                                <p className="text-[10px] font-bold uppercase tracking-wider" style={{ color: status === item.key ? '#fff' : item.color }}>
                                    {item.label}
                                </p>
                                <p className="mt-1 text-2xl font-black tabular-nums" style={{ color: status === item.key ? '#fff' : item.color }}>
                                    {item.count}
                                </p>
                            </button>
                        ))}
                    </div>
                )}

                {/* Archive Summary Cards */}
                {isArchiveTab && archiveCounts && (
                    <div className="grid grid-cols-3 gap-3">
                        {/* Total Arsip */}
                        <button
                            onClick={() => { setStatus('all'); applyFilters({ status: 'all' }); }}
                            className={`rounded-xl border p-4 text-left transition hover:shadow-md ${
                                !status || status === 'all'
                                    ? 'border-slate-700 bg-slate-800 text-white'
                                    : 'bg-white border-slate-200 hover:border-slate-400'
                            }`}
                        >
                            <div className={`flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider mb-1 ${
                                !status || status === 'all' ? 'text-slate-300' : 'text-slate-500'
                            }`}>
                                <Archive className="h-3.5 w-3.5" />
                                Total Arsip
                            </div>
                            <p className="text-2xl font-black tabular-nums">{archiveCounts.total}</p>
                        </button>

                        {/* Menunggu Diselesaikan Admin Brand */}
                        <button
                            onClick={() => { setStatus('sudah_dikirim'); applyFilters({ status: 'sudah_dikirim' }); }}
                            className={`rounded-xl border p-4 text-left transition hover:shadow-md relative overflow-hidden ${
                                status === 'sudah_dikirim'
                                    ? 'border-violet-600 bg-violet-600 text-white shadow-lg shadow-violet-200'
                                    : 'bg-violet-50 border-violet-200 hover:border-violet-400 hover:shadow-violet-100'
                            }`}
                        >
                            {archiveCounts.sudah_dikirim > 0 && status !== 'sudah_dikirim' && (
                                <span className="absolute top-2 right-2 flex h-5 w-5 items-center justify-center rounded-full bg-orange-500 text-[9px] font-black text-white animate-pulse">
                                    !
                                </span>
                            )}
                            <div className={`flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider mb-1 ${
                                status === 'sudah_dikirim' ? 'text-violet-100' : 'text-violet-500'
                            }`}>
                                <Clock className="h-3.5 w-3.5" />
                                Menunggu Diselesaikan
                            </div>
                            <p className={`text-2xl font-black tabular-nums ${
                                status === 'sudah_dikirim' ? 'text-white' : 'text-violet-700'
                            }`}>{archiveCounts.sudah_dikirim}</p>
                            {status !== 'sudah_dikirim' && archiveCounts.sudah_dikirim > 0 && (
                                <p className="text-[10px] text-violet-500 mt-0.5 font-medium">Perlu tindakan Admin Brand</p>
                            )}
                        </button>

                        {/* Sudah Selesai */}
                        <button
                            onClick={() => { setStatus('selesai'); applyFilters({ status: 'selesai' }); }}
                            className={`rounded-xl border p-4 text-left transition hover:shadow-md ${
                                status === 'selesai'
                                    ? 'border-emerald-600 bg-emerald-600 text-white shadow-lg shadow-emerald-200'
                                    : 'bg-emerald-50 border-emerald-200 hover:border-emerald-400'
                            }`}
                        >
                            <div className={`flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider mb-1 ${
                                status === 'selesai' ? 'text-emerald-100' : 'text-emerald-600'
                            }`}>
                                <CheckCircle2 className="h-3.5 w-3.5" />
                                Sudah Selesai
                            </div>
                            <p className={`text-2xl font-black tabular-nums ${
                                status === 'selesai' ? 'text-white' : 'text-emerald-700'
                            }`}>{archiveCounts.selesai}</p>
                        </button>
                    </div>
                )}

                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div className="flex items-center gap-2 text-xl font-semibold">
                                <Package className="h-5 w-5 text-primary" /> Daftar Purchase Order
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Kelola PO: draft → terbitkan → produksi → kirim.
                            </p>
                        </div>
                        <div className="flex gap-2 flex-wrap">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={copyToClipboard}
                                className={copied ? 'text-emerald-600 border-emerald-400' : ''}
                                title="Salin data halaman ini ke clipboard (untuk Excel)"
                            >
                                {copied ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                                {copied ? 'Tersalin!' : 'Salin Data'}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    const params = new URLSearchParams({
                                        q: search,
                                        status: status === 'all' ? '' : status,
                                        brand_id: brandId,
                                        date_from: dateFrom,
                                        date_to: dateTo,
                                        tab: filters?.tab ?? 'active'
                                    }).toString();
                                    window.open(route('orders.export-comprehensive') + '?' + params, '_blank');
                                }}
                                className="text-indigo-600 border-indigo-200 hover:bg-indigo-50 hover:text-indigo-700 hover:border-indigo-300 flex items-center gap-1.5"
                                title="Download Master Export (Semua Record: Progress, Rijek, Pembayaran)"
                            >
                                <Download className="h-4 w-4" />
                                Master Export
                            </Button>
                            {can?.create && (
                                <Button asChild>
                                    <Link href={route('orders.create')}>
                                        <Plus className="h-4 w-4" /> Buat PO
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {/* Tab Switcher */}
                        <div className="flex border-b border-slate-200 mb-6">
                            <button
                                onClick={() => { setStatus('all'); applyFilters({ tab: 'active', status: 'all' }); }}
                                className={`py-3 px-6 font-semibold text-sm border-b-2 transition-all ${
                                    !isArchiveTab
                                        ? 'border-indigo-600 text-indigo-600'
                                        : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300'
                                }`}
                            >
                                PO Aktif
                            </button>
                            <button
                                onClick={() => { setStatus('all'); applyFilters({ tab: 'archive', status: 'all' }); }}
                                className={`py-3 px-6 font-semibold text-sm border-b-2 transition-all relative ${
                                    isArchiveTab
                                        ? 'border-indigo-600 text-indigo-600'
                                        : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300'
                                }`}
                            >
                                Arsip PO
                                {archiveCounts?.sudah_dikirim > 0 && (
                                    <span className="ml-2 inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-orange-500 px-1.5 text-[10px] font-bold text-white">
                                        {archiveCounts.sudah_dikirim}
                                    </span>
                                )}
                            </button>
                        </div>

                        {/* Filter Bar */}
                        <div className="mb-6 space-y-4 bg-slate-50/50 p-4 rounded-xl border border-slate-100">
                            <div className={`grid grid-cols-1 md:grid-cols-2 lg:grid-cols-${colsCount} gap-3`}>
                                {/* Search */}
                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        placeholder="Cari no PO, nama, pelanggan..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                        className="pl-9 bg-white"
                                    />
                                </div>

                                {/* Status Select — active tab only (archive uses summary cards as filter) */}
                                {!isArchiveTab && (
                                    <Select value={status} onValueChange={(v) => { setStatus(v); applyFilters({ status: v }); }}>
                                        <SelectTrigger className="bg-white"><SelectValue placeholder="Status" /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Status</SelectItem>
                                            {statuses.map((s) => (
                                                <SelectItem key={s} value={s}>{STATUS_LABEL[s]?.label ?? s}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}

                                {/* Brand Filter — admin_brand bisa pilih semua brand atau satu */}
                                {can?.filter_by_brand && brands?.length > 0 ? (
                                    <Select value={brandId || NONE} onValueChange={(v) => { const val = v === NONE ? '' : v; setBrandId(val); applyFilters({ brand_id: val }); }}>
                                        <SelectTrigger className="bg-white"><SelectValue placeholder="📦 Semua Brand Saya" /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE}>📦 Semua Brand Saya</SelectItem>
                                            {brands.map((b) => (
                                                <SelectItem key={b.id} value={b.id}>{b.nama_brand}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                ) : (
                                    <div className="hidden lg:block"></div>
                                )}

                                {/* Collapsible Date Toggle */}
                                <Button 
                                    type="button" 
                                    variant={showDatePanel || dateFrom || dateTo ? "secondary" : "outline"} 
                                    onClick={() => setShowDatePanel(!showDatePanel)}
                                    className="bg-white hover:bg-slate-50 border flex justify-between items-center text-slate-700 font-medium w-full"
                                >
                                    <span className="flex items-center gap-2">
                                        <Calendar className="h-4 w-4 text-slate-500" />
                                        {getDateFilterLabel()}
                                    </span>
                                </Button>

                                {/* Action Buttons */}
                                <div className="flex gap-2">
                                    <Button className="flex-1" onClick={() => applyFilters()}>Filter</Button>
                                    <Button variant="outline" onClick={resetFilters}>Reset</Button>
                                </div>
                            </div>

                            {/* Collapsible Date Filter Panel */}
                            {showDatePanel && (
                                <div className="p-4 bg-white rounded-lg border border-slate-200/60 mt-2 space-y-4 animate-in fade-in slide-in-from-top-2 duration-200">
                                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                                        <div>
                                            <span className="text-xs font-semibold text-slate-500 block mb-2">Pilih Cepat Rentang Tanggal PO</span>
                                            <div className="flex flex-wrap gap-1.5">
                                                {[
                                                    { label: 'Bulan Ini', preset: 'this_month' },
                                                    { label: 'Bulan Lalu', preset: 'last_month' },
                                                    { label: '7 Hari Terakhir', preset: 'last_7' },
                                                    { label: '30 Hari Terakhir', preset: 'last_30' },
                                                    { label: 'Tahun Ini', preset: 'this_year' },
                                                    { label: 'Hari Ini', preset: 'today' },
                                                    { label: 'Kemarin', preset: 'yesterday' },
                                                    { label: 'Semua', preset: 'all' },
                                                ].map((opt) => (
                                                    <button
                                                        key={opt.preset}
                                                        type="button"
                                                        onClick={() => handlePresetClick(opt.preset)}
                                                        className={`text-xs px-3 py-1.5 rounded-full border transition font-medium ${
                                                            getActivePreset() === opt.preset
                                                                ? 'bg-primary text-white border-primary shadow-sm'
                                                                : 'bg-slate-50 hover:bg-slate-100 text-slate-600 border-slate-200'
                                                        }`}
                                                    >
                                                        {opt.label}
                                                    </button>
                                                ))}
                                            </div>

                                            <div className="mt-3 flex items-center gap-2">
                                                <span className="text-xs text-slate-500 font-medium">Atau Pilih Bulan Tertentu:</span>
                                                <input
                                                    type="month"
                                                    onChange={(e) => handleSpecificMonthChange(e.target.value)}
                                                    className="text-xs border rounded-md px-2.5 py-1 text-slate-700 bg-white focus:outline-none focus:ring-1 focus:ring-primary shadow-sm font-medium"
                                                />
                                            </div>
                                        </div>
                                        
                                        <div className="border-t md:border-t-0 md:border-l border-dashed border-slate-200 pt-3 md:pt-0 md:pl-6">
                                            <span className="text-xs font-semibold text-slate-500 block mb-2">Pilih Tanggal Manual</span>
                                            <div className="flex items-center gap-2">
                                                <input
                                                    type="date"
                                                    value={dateFrom}
                                                    onChange={(e) => { setDateFrom(e.target.value); applyFilters({ date_from: e.target.value }); }}
                                                    className="text-xs border rounded-md px-3 py-1.5 text-slate-700 bg-white focus:outline-none focus:ring-1 focus:ring-primary shadow-sm"
                                                />
                                                <span className="text-slate-400 text-xs">s/d</span>
                                                <input
                                                    type="date"
                                                    value={dateTo}
                                                    onChange={(e) => { setDateTo(e.target.value); applyFilters({ date_to: e.target.value }); }}
                                                    className="text-xs border rounded-md px-3 py-1.5 text-slate-700 bg-white focus:outline-none focus:ring-1 focus:ring-primary shadow-sm"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            )}

                            {/* Active Filters Display */}
                            <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground pt-3 border-t border-slate-100">
                                {hasActiveFilter ? (
                                    <>
                                        <span className="font-semibold text-slate-500 mr-1">Filter Aktif:</span>
                                        {search && <Badge variant="secondary" className="px-2 py-0.5">{search}</Badge>}
                                        {brandId && (
                                            <Badge variant="secondary" className="px-2 py-0.5">
                                                {brands.find(b => String(b.id) === String(brandId))?.nama_brand ?? 'Brand'}
                                            </Badge>
                                        )}
                                        {status && status !== 'all' && (
                                            <Badge variant="secondary" className="px-2 py-0.5">
                                                {STATUS_LABEL[status]?.label ?? status.toUpperCase()}
                                            </Badge>
                                        )}
                                        {(dateFrom || dateTo) && <Badge variant="secondary" className="px-2 py-0.5">{getDateFilterLabel()}</Badge>}
                                    </>
                                ) : (
                                    <span className="text-slate-400">Menampilkan semua PO tanpa filter.</span>
                                )}
                            </div>
                        </div>

                        <div className="relative w-full overflow-auto scrollbar-thin rounded-md border bg-white max-h-[calc(100vh-280px)]">
                            <Table noWrapper className="min-w-[1250px] border-collapse text-xs">
                                <TableHeader>
                                    <TableRow className="bg-slate-50">
                                        <TableHead className="sticky top-0 left-0 z-30 bg-slate-50 font-bold text-slate-700 min-w-[300px] max-w-[400px] shadow-[2px_0_5px_-2px_rgba(0,0,0,0.08)] py-3">Nama PO</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[160px] w-[160px] py-3">No. PO</TableHead>
                                        {can?.filter_by_brand && <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[65px] py-3">Brand</TableHead>}
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[130px] py-3">Pelanggan</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[90px] whitespace-nowrap py-3">Tgl Masuk</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[90px] whitespace-nowrap py-3">Deadline</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 text-right min-w-[130px] py-3">Jumlah & Sisa</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[90px] py-3">Paket</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 min-w-[95px] py-3">Status</TableHead>
                                        <TableHead className="sticky top-0 z-20 bg-slate-50 font-bold text-slate-700 text-center min-w-[60px] py-3">Pcs</TableHead>
                                        <TableHead className="sticky top-0 right-0 z-30 bg-slate-50 font-bold text-slate-700 text-right min-w-[100px] shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.08)] py-3">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {orders.data.length === 0 && (
                                        <TableRow>
                                            <TableCell colSpan={can?.filter_by_brand ? 11 : 10} className="py-8 text-center text-sm text-muted-foreground">
                                                {isArchiveTab && status === 'sudah_dikirim'
                                                    ? '🎉 Semua PO sudah diselesaikan! Tidak ada yang menunggu.'
                                                    : 'Belum ada PO yang cocok dengan filter.'}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                        {orders.data.map((o) => {
                                        const st = getOrderStatus(o);
                                        return (
                                     <TableRow key={o.id} className={`group hover:bg-slate-50/70 transition-colors ${
                                            isArchiveTab && o.status_po === 'sudah_dikirim'
                                                ? 'bg-violet-50/30 hover:bg-violet-50/60'
                                                : isArchiveTab && o.status_po === 'selesai'
                                                ? 'bg-emerald-50/20 hover:bg-emerald-50/40'
                                                : ''
                                        }`}>
                                                <TableCell className="sticky left-0 z-10 bg-white min-w-[300px] max-w-[400px] shadow-[2px_0_5px_-2px_rgba(0,0,0,0.08)] group-hover:bg-slate-50 transition-colors py-2.5">
                                                    <div className="font-semibold text-slate-800 whitespace-normal break-words leading-snug">{o.nama_po}</div>
                                                    {o.is_repeat_order && <Badge variant="outline" className="mt-0.5 text-[9px] px-1 py-0"><RotateCw className="mr-0.5 h-2.5 w-2.5" />Repeat</Badge>}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs font-bold text-slate-800 min-w-[160px] w-[160px] py-2.5">
                                                    <div className="truncate max-w-[155px]" title={o.no_po}>{o.no_po}</div>
                                                </TableCell>
                                                {can?.filter_by_brand && (
                                                    <TableCell className="text-xs text-muted-foreground min-w-[65px] py-2.5 font-medium">{o.brand?.kode ?? '-'}</TableCell>
                                                )}
                                                <TableCell className="min-w-[130px] py-2.5">
                                                    <div className="text-slate-700 truncate max-w-[140px]" title={o.pelanggan?.nama ?? '-'}>{o.pelanggan?.nama ?? '-'}</div>
                                                </TableCell>
                                                <TableCell className="text-xs min-w-[90px] whitespace-nowrap py-2.5 text-slate-600">{formatDate(o.tanggal_masuk)}</TableCell>
                                                <TableCell className="text-xs min-w-[90px] whitespace-nowrap py-2.5 text-slate-600">{formatDate(o.deadline_customer)}</TableCell>
                                                <TableCell className="text-right min-w-[130px] py-2.5">
                                                    <div className="font-mono text-xs font-bold text-slate-800">{formatRupiah(o.total_tagihan)}</div>
                                                    {o.is_special_order ? (
                                                        <span className="text-[10px] font-semibold text-purple-600 block">Support (Rp 0)</span>
                                                    ) : o.is_lunas || (o.sisa_tagihan ?? 0) <= 0 ? (
                                                        <span className="text-[10px] font-semibold text-emerald-600 flex items-center justify-end gap-0.5">
                                                            <CheckCircle2 className="h-3 w-3 inline text-emerald-500" /> Lunas
                                                        </span>
                                                    ) : (
                                                        <span className="text-[10px] font-bold text-rose-600 block whitespace-nowrap" title={`Terbayar: ${formatRupiah(o.total_paid ?? 0)}`}>
                                                            Sisa: {formatRupiah(o.sisa_tagihan)}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="min-w-[90px] py-2.5">
                                                    {o.paket_order ? (
                                                        <span
                                                            className="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-bold text-white whitespace-nowrap"
                                                            style={{ background: o.paket_order.warna || '#6B7280' }}
                                                        >
                                                            {o.paket_order.prioritas >= 2 ? '🚨' : o.paket_order.prioritas >= 1 ? '⚡' : ''}
                                                            {o.paket_order.nama}
                                                        </span>
                                                    ) : <span className="text-xs text-muted-foreground">-</span>}
                                                </TableCell>
                                                <TableCell className="min-w-[95px] py-2.5">
                                                    <Badge 
                                                        variant={st.variant} 
                                                        style={st.color ? { backgroundColor: st.color, color: '#fff', borderColor: 'transparent' } : {}}
                                                        className="text-[10px] px-2 py-0.5 font-semibold whitespace-nowrap shadow-2xs"
                                                    >
                                                        {st.label}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-center min-w-[60px] py-2.5">
                                                    <Badge variant="outline" className="text-xs font-semibold">{o.core_items_sum_quantity ?? 0}</Badge>
                                                </TableCell>
                                                <TableCell className="sticky right-0 z-10 bg-white text-right min-w-[100px] shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.08)] group-hover:bg-slate-50 transition-colors py-2.5">
                                                    <div className="flex justify-end gap-1">
                                                        {/* Quick Selesaikan — hanya di Arsip untuk PO sudah_dikirim */}
                                                        {isArchiveTab && o.status_po === 'sudah_dikirim' && can?.update && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                title="Selesaikan Pesanan"
                                                                className="h-7 px-2 text-emerald-600 hover:text-emerald-700 hover:bg-emerald-50 font-semibold text-[10px] flex items-center gap-1"
                                                                onClick={() => setConfirmComplete(o)}
                                                            >
                                                                <CheckCircle2 className="h-3 w-3" />
                                                                Selesai
                                                            </Button>
                                                        )}
                                                        <Button asChild size="icon" variant="ghost" className="h-7 w-7" title="Preview">
                                                            <Link href={route('orders.show', o.id)}>
                                                                <Eye className="h-3.5 w-3.5" />
                                                            </Link>
                                                        </Button>
                                                        {can?.update && o.status_po === 'draft' && (
                                                            <Button asChild size="icon" variant="ghost" className="h-7 w-7" title="Edit">
                                                                <Link href={route('orders.edit', o.id)}>
                                                                    <Pencil className="h-3.5 w-3.5" />
                                                                </Link>
                                                            </Button>
                                                        )}
                                                        {can?.delete && o.status_po === 'draft' && (
                                                            <Button size="icon" variant="ghost" title="Hapus" className="h-7 w-7 text-destructive hover:text-destructive" onClick={() => setConfirmDelete(o)}>
                                                                <Trash2 className="h-3.5 w-3.5" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="mt-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs text-muted-foreground">
                            <div className="flex items-center gap-4">
                                <span>
                                    {orders.total > 0
                                        ? `Menampilkan ${orders.from ?? 0}–${orders.to ?? 0} dari ${orders.total} PO`
                                        : '0 PO ditemukan'}
                                    {hasActiveFilter && <span className="ml-1 text-amber-600">(difilter)</span>}
                                </span>
                                <div className="flex items-center gap-1.5">
                                    <span>Tampilkan:</span>
                                    <select
                                        value={orders.per_page}
                                        onChange={(e) => {
                                            applyFilters({ per_page: e.target.value });
                                        }}
                                        className="h-7 rounded border border-slate-200 bg-white px-2 py-0 text-xs font-medium text-slate-700 outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                                    >
                                        <option value="10">10</option>
                                        <option value="25">25</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                        <option value="250">250</option>
                                    </select>
                                </div>
                            </div>
                            {orders.last_page > 1 && (
                                <div className="flex gap-1 flex-wrap">
                                    {orders.links.map((link, i) => (
                                        <Button key={i} variant={link.active ? 'default' : 'outline'} size="sm" disabled={!link.url}
                                            onClick={() => link.url && router.visit(link.url, { preserveScroll: true })}
                                            dangerouslySetInnerHTML={{ __html: link.label }} />
                                    ))}
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={!!confirmDelete} onOpenChange={(v) => !v && setConfirmDelete(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus PO Draft?</DialogTitle>
                        <DialogDescription>
                            PO <span className="font-mono font-semibold">{confirmDelete?.no_po}</span> akan dihapus.
                            Hanya PO draft yang bisa dihapus.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmDelete(null)}>Batal</Button>
                        <Button variant="destructive" onClick={doDelete}>Hapus</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Dialog Konfirmasi Selesaikan PO */}
            <Dialog open={!!confirmComplete} onOpenChange={(v) => !v && setConfirmComplete(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <CheckCircle2 className="h-5 w-5 text-emerald-500" />
                            Selesaikan Pesanan?
                        </DialogTitle>
                        <DialogDescription>
                            PO <span className="font-mono font-semibold">{confirmComplete?.no_po}</span> —{' '}
                            <span className="font-medium">{confirmComplete?.nama_po}</span> akan ditandai{' '}
                            <span className="font-bold text-emerald-700">Selesai</span>.
                            <br />
                            <span className="text-xs text-slate-500 mt-1 block">
                                Status ini bersifat final dan tidak dapat diubah kembali. Pastikan pesanan sudah diterima pelanggan dan pembayaran lunas.
                            </span>
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmComplete(null)}>Batal</Button>
                        <Button
                            className="bg-emerald-600 hover:bg-emerald-700 text-white"
                            onClick={doComplete}
                        >
                            <CheckCircle2 className="h-4 w-4 mr-1" /> Ya, Selesaikan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
