import { Head, router, useForm } from '@inertiajs/react';
import { useState, useMemo } from 'react';
import {
    Award,
    Plus,
    DollarSign,
    CheckCircle2,
    Clock,
    ExternalLink,
    Edit2,
    Trash2,
    Gift,
    FileSpreadsheet,
    RotateCcw,
    ChevronDown,
} from 'lucide-react';
import { useCan } from '@/lib/permissions';
import AppLayout from '@/Layouts/AppLayout';
import { toDateInput } from '@/lib/utils';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Badge } from '@/Components/ui/badge';
import { Textarea } from '@/Components/ui/textarea';
import { DataTable } from '@/Components/DataTable/DataTable';
import { DataTableColumnHeader } from '@/Components/DataTable/DataTableColumnHeader';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { SearchableSelect } from '@/Components/ui/searchable-select';

export default function RewardsIndex({
    rewards,
    filters,
    metrics,
    employees,
    distributionStatuses,
}) {
    const canManage = useCan('hcm.manage-rewards');
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [yearFilter, setYearFilter] = useState(filters.year || 'all');

    const [isFormModalOpen, setIsFormModalOpen] = useState(false);
    const [editingReward, setEditingReward] = useState(null);

    const currentYear = new Date().getFullYear();
    const yearOptions = [
        { label: 'Semua Tahun', value: 'all' },
        { label: `${currentYear + 1}`, value: `${currentYear + 1}` },
        { label: `${currentYear}`, value: `${currentYear}` },
        { label: `${currentYear - 1}`, value: `${currentYear - 1}` },
        { label: `${currentYear - 2}`, value: `${currentYear - 2}` },
    ];

    const employeeOptions = employees.map((emp) => ({
        label: `${emp.name} (${emp.employee_code}) - ${emp.department || 'Umum'}`,
        value: emp.id.toString(),
    }));

    const statusOptions = [
        { label: 'Semua Status Penyaluran', value: 'all' },
        ...distributionStatuses.map((st) => ({ label: st, value: st })),
    ];

    // Form Tambah / Edit Reward
    const form = useForm({
        employee_id: '',
        reward_name: '',
        reward_year: currentYear,
        distribution_status: 'Belum Diterima',
        received_date: '',
        document_status: 'Berita Acara Terlampir',
        budget_amount: 0,
        proof_url: '',
        notes: '',
    });

    const formatRp = (val) => {
        if (!val) return 'Rp 0';
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(val);
    };

    const handleFilterChange = (newSearch = search, newStatus = statusFilter, newYear = yearFilter, page = 1, perPage = rewards?.per_page || 12) => {
        router.get(
            route('hcm.rewards.index'),
            {
                search: newSearch,
                status: newStatus,
                year: newYear,
                page,
                per_page: perPage,
            },
            {
                preserveState: true,
                replace: true,
            }
        );
    };

    const openAddModal = () => {
        setEditingReward(null);
        form.reset();
        form.setData({
            employee_id: employees.length > 0 ? employees[0].id.toString() : '',
            reward_name: '',
            reward_year: currentYear,
            distribution_status: 'Belum Diterima',
            received_date: '',
            document_status: 'Berita Acara Terlampir',
            budget_amount: 0,
            proof_url: '',
            notes: '',
        });
        setIsFormModalOpen(true);
    };

    const openEditModal = (reward) => {
        setEditingReward(reward);
        form.setData({
            employee_id: reward.employee_id.toString(),
            reward_name: reward.reward_name,
            reward_year: reward.reward_year,
            distribution_status: reward.distribution_status,
            received_date: reward.received_date || '',
            document_status: reward.document_status || 'Berita Acara Terlampir',
            budget_amount: reward.budget_amount || 0,
            proof_url: reward.proof_url || '',
            notes: reward.notes || '',
        });
        setIsFormModalOpen(true);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editingReward) {
            form.put(route('hcm.rewards.update', editingReward.uuid || editingReward.id), {
                onSuccess: () => {
                    setIsFormModalOpen(false);
                    form.reset();
                },
            });
        } else {
            form.post(route('hcm.rewards.store'), {
                onSuccess: () => {
                    setIsFormModalOpen(false);
                    form.reset();
                },
            });
        }
    };

    const handleDelete = (reward) => {
        if (confirm(`Hapus catatan reward "${reward.reward_name}" untuk ${reward.employee?.name}?`)) {
            router.delete(route('hcm.rewards.destroy', reward.uuid || reward.id));
        }
    };

    const getStatusBadge = (st) => {
        if (st === 'Sudah Diterima (Serah Terima Langsung)') {
            return (
                <Badge className="bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 text-[11px] font-semibold">
                    <CheckCircle2 className="w-3 h-3 mr-1" /> Serah Terima
                </Badge>
            );
        }
        if (st === 'Sudah Ditransfer') {
            return (
                <Badge className="bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-500/30 text-[11px] font-semibold">
                    <CheckCircle2 className="w-3 h-3 mr-1" /> Ditransfer
                </Badge>
            );
        }
        if (st === 'Tertunda / Pending') {
            return (
                <Badge className="bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30 text-[11px] font-semibold">
                    <Clock className="w-3 h-3 mr-1" /> Tertunda
                </Badge>
            );
        }
        if (st === 'Dibatalkan') {
            return (
                <Badge variant="outline" className="border-rose-300 text-rose-600 text-[11px]">
                    Dibatalkan
                </Badge>
            );
        }
        return (
            <Badge variant="outline" className="border-zinc-300 text-zinc-600 text-[11px]">
                Belum Diterima
            </Badge>
        );
    };

    const columns = useMemo(() => [
        {
            id: 'no',
            size: 50,
            minSize: 44,
            meta: { title: 'No' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="No" className="justify-center" />,
            cell: ({ row }) => (
                <div className="text-center text-xs text-zinc-400 font-mono">
                    {(rewards.current_page - 1) * rewards.per_page + row.index + 1}
                </div>
            ),
        },
        {
            id: 'employee',
            size: 220,
            minSize: 200,
            meta: { title: 'Karyawan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Karyawan" />,
            cell: ({ row }) => {
                const item = row.original;
                return (
                    <div>
                        <div className="font-semibold text-xs text-zinc-900 dark:text-zinc-100">
                            {item.employee?.name}
                        </div>
                        <div className="text-[10px] text-zinc-400">
                            {item.employee?.employee_code} - {item.employee?.department || '-'}
                        </div>
                    </div>
                );
            },
        },
        {
            accessorKey: 'reward_name',
            size: 240,
            minSize: 200,
            meta: { title: 'Nama Apresiasi / Reward' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Nama Apresiasi / Reward" />,
            cell: ({ row }) => {
                const item = row.original;
                return (
                    <div>
                        <div className="font-semibold text-xs text-zinc-800 dark:text-zinc-200 flex items-center gap-1.5">
                            <Gift className="w-3.5 h-3.5 text-amber-500 shrink-0" />
                            {item.reward_name}
                        </div>
                        {item.notes && (
                            <div className="text-[10px] text-zinc-400 line-clamp-1 italic mt-0.5">
                                {item.notes}
                            </div>
                        )}
                    </div>
                );
            },
        },
        {
            accessorKey: 'reward_year',
            size: 100,
            minSize: 90,
            meta: { title: 'Tahun' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tahun" className="justify-center" />,
            cell: ({ row }) => (
                <div className="text-center text-xs font-mono font-bold">
                    {row.original.reward_year}
                </div>
            ),
        },
        {
            accessorKey: 'budget_amount',
            size: 150,
            minSize: 140,
            meta: { title: 'Nominal / Nilai' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Nominal / Nilai" className="justify-end" />,
            cell: ({ row }) => (
                <div className="text-right text-xs font-mono font-bold text-zinc-900 dark:text-zinc-100">
                    {row.original.budget_amount > 0 ? formatRp(row.original.budget_amount) : 'Non-Finansial'}
                </div>
            ),
        },
        {
            accessorKey: 'distribution_status',
            size: 160,
            minSize: 150,
            meta: { title: 'Status Penyaluran' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Status Penyaluran" className="justify-center" />,
            cell: ({ row }) => (
                <div className="text-center">
                    {canManage ? (
                        <span className="relative inline-flex items-center gap-1" title="Klik untuk mengubah status">
                            {getStatusBadge(row.original.distribution_status)}
                            <ChevronDown className="h-3 w-3 text-zinc-400" />
                            <select
                                aria-label={`Ubah status ${row.original.reward_name}`}
                                value={row.original.distribution_status}
                                onChange={(e) => router.patch(route('hcm.rewards.update-status', row.original.uuid || row.original.id), { distribution_status: e.target.value }, { preserveScroll: true })}
                                className="absolute inset-0 w-full cursor-pointer opacity-0"
                            >
                                {[...new Set([row.original.distribution_status, ...distributionStatuses])].map((st) => <option key={st} value={st}>{st}</option>)}
                            </select>
                        </span>
                    ) : getStatusBadge(row.original.distribution_status)}
                </div>
            ),
        },
        {
            accessorKey: 'received_date',
            size: 130,
            minSize: 120,
            meta: { title: 'Tanggal Diterima' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tanggal Diterima" />,
            cell: ({ row }) => (
                <span className="text-xs font-mono text-zinc-600 dark:text-zinc-400">
                    {row.original.received_date || '-'}
                </span>
            ),
        },
        {
            id: 'document',
            size: 140,
            minSize: 130,
            meta: { title: 'Dokumen / Bukti' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Dokumen / Bukti" />,
            cell: ({ row }) => {
                const item = row.original;
                return (
                    <div className="space-y-1">
                        <div className="text-[11px] text-zinc-600 dark:text-zinc-400">
                            {item.document_status || 'Belum Ada'}
                        </div>
                        {item.proof_url && (
                            <a
                                href={item.proof_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1 text-[10px] text-blue-600 hover:underline"
                            >
                                <ExternalLink className="w-3 h-3" />
                                Lihat Bukti
                            </a>
                        )}
                    </div>
                );
            },
        },
        {
            id: 'actions',
            size: 100,
            minSize: 90,
            pinned: 'right',
            meta: { title: 'Aksi' },
            header: () => <div className="text-right pr-2">Aksi</div>,
            cell: ({ row }) => {
                const item = row.original;
                return (
                    <div className="flex items-center justify-end gap-1">
                        {canManage && (<Button
                            variant="ghost"
                            size="icon"
                            className="h-7 w-7 text-zinc-500 hover:text-blue-600"
                            onClick={() => openEditModal(item)}
                        >
                            <Edit2 className="w-3.5 h-3.5" />
                        </Button>)}
                        {canManage && (<Button
                            variant="ghost"
                            size="icon"
                            className="h-7 w-7 text-zinc-500 hover:text-rose-600"
                            onClick={() => handleDelete(item)}
                        >
                            <Trash2 className="w-3.5 h-3.5" />
                        </Button>)}
                    </div>
                );
            },
        },
    ], [rewards.current_page, rewards.per_page]);

    return (
        <AppLayout
            title="Reward & Apresiasi"
            header={
                <div className="flex items-center gap-2 min-w-0">
                    <Award className="h-4 w-4 text-amber-500 shrink-0" />
                    <span className="text-sm font-semibold truncate text-zinc-900 dark:text-zinc-100">
                        Reward &amp; Apresiasi Karyawan
                    </span>
                </div>
            }
        >
            <Head title="Reward &amp; Apresiasi Karyawan" />

            <div className="space-y-4">
                {/* 1. Clean Top Action Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p className="text-xs text-zinc-500 dark:text-zinc-400">
                        Pencatatan penghargaan, piagam prestasi, bonus loyalitas kerja, dan serah terima reward.
                    </p>

                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                        <Button
                            variant="outline"
                            onClick={() => { window.location.href = route('hcm.rewards.export', { status: statusFilter, year: yearFilter, search }); }}
                            className="gap-1.5 text-xs font-semibold w-full sm:w-auto border-emerald-300 dark:border-emerald-800 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50"
                        >
                            <FileSpreadsheet className="w-4 h-4 text-emerald-600" />
                            <span>Export Excel</span>
                        </Button>
                        {canManage && (<Button
                            onClick={openAddModal}
                            className="bg-indigo-600 hover:bg-indigo-700 text-white gap-1.5 text-xs font-semibold shadow-xs w-full sm:w-auto"
                        >
                            <Plus className="w-4 h-4" />
                            <span>Catat Reward Baru</span>
                        </Button>)}
                    </div>
                </div>

                {/* 2. KPI Metrics Grid */}
                <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <Card className="border border-zinc-200/80 dark:border-zinc-800/80 bg-white dark:bg-zinc-900 shadow-xs">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-600">
                                <Award className="w-5 h-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] text-zinc-500 truncate">Total Penghargaan</div>
                                <div className="text-lg font-bold text-zinc-900 dark:text-zinc-100 font-mono truncate">
                                    {metrics.total_rewards} Kegiatan
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border border-zinc-200/80 dark:border-zinc-800/80 bg-white dark:bg-zinc-900 shadow-xs">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600">
                                <CheckCircle2 className="w-5 h-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] text-zinc-500 truncate">Diserahkan / Transfer</div>
                                <div className="text-lg font-bold text-emerald-600 dark:text-emerald-400 font-mono truncate">
                                    {(metrics.delivered || 0) + (metrics.transferred || 0)}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border border-zinc-200/80 dark:border-zinc-800/80 bg-white dark:bg-zinc-900 shadow-xs">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-600">
                                <Clock className="w-5 h-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] text-zinc-500 truncate">Pending / Tertunda</div>
                                <div className="text-lg font-bold text-amber-600 dark:text-amber-400 font-mono truncate">
                                    {metrics.pending}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border border-zinc-200/80 dark:border-zinc-800/80 bg-white dark:bg-zinc-900 shadow-xs">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2 rounded-xl bg-purple-50 dark:bg-purple-950/40 text-purple-600">
                                <DollarSign className="w-5 h-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] text-zinc-500 truncate">Anggaran Reward</div>
                                <div className="text-base font-bold text-zinc-900 dark:text-zinc-100 font-mono truncate">
                                    {formatRp(metrics.total_budget)}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* 3. Tabel Daftar Reward with DataTable */}
                <DataTable
                    columns={columns}
                    data={rewards.data || []}
                    serverPagination={rewards}
                    tableClassName="table-fixed min-w-[950px] border-collapse whitespace-nowrap text-xs"
                    onServerPageChange={(page) => handleFilterChange(search, statusFilter, yearFilter, page)}
                    onServerPerPageChange={(per_page) => handleFilterChange(search, statusFilter, yearFilter, 1, per_page)}
                    onServerSearchChange={(val) => {
                        setSearch(val);
                        handleFilterChange(val, statusFilter, yearFilter, 1);
                    }}
                    searchValue={search}
                    searchPlaceholder="Cari reward / nama karyawan..."
                    exportFileName={`Reward_Apresiasi_${toDateInput()}`}
                    filterSlot={
                        <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <div className="w-full sm:w-[130px]">
                                <SearchableSelect
                                    value={yearFilter}
                                    onValueChange={(val) => {
                                        setYearFilter(val);
                                        handleFilterChange(search, statusFilter, val, 1);
                                    }}
                                    options={yearOptions}
                                    placeholder="Pilih Tahun"
                                    clearable={false}
                                    className="h-8 text-xs w-full"
                                />
                            </div>
                            <div className="w-full sm:w-[190px]">
                                <SearchableSelect
                                    value={statusFilter}
                                    onValueChange={(val) => {
                                        setStatusFilter(val);
                                        handleFilterChange(search, val, yearFilter, 1);
                                    }}
                                    options={statusOptions}
                                    placeholder="Status Distribusi"
                                    clearable={false}
                                    className="h-8 text-xs w-full"
                                />
                            </div>
                            {(statusFilter !== 'all' || yearFilter !== 'all' || search !== '') && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        setSearch('');
                                        setStatusFilter('all');
                                        setYearFilter('all');
                                        handleFilterChange('', 'all', 'all', 1);
                                    }}
                                    className="h-8 text-xs text-zinc-500 hover:text-rose-600 gap-1 px-2"
                                    title="Reset filter"
                                >
                                    <RotateCcw className="h-3 w-3" />
                                    <span>Reset</span>
                                </Button>
                            )}
                        </div>
                    }
                />

                {/* 5. Modal Tambah / Edit Reward */}
                <Dialog open={isFormModalOpen} onOpenChange={setIsFormModalOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-bold">
                                <Award className="w-5 h-5 text-amber-500" />
                                {editingReward ? 'Edit Data Apresiasi' : 'Catat Reward & Apresiasi Baru'}
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Masukkan rincian penghargaan dan berita acara penyerahan.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSubmit} className="space-y-3.5 pt-1">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold">Penerima Apresiasi (Karyawan) *</Label>
                                <SearchableSelect
                                    value={form.data.employee_id}
                                    onValueChange={(val) => form.setData('employee_id', val)}
                                    options={employeeOptions}
                                    placeholder="Pilih atau cari karyawan..."
                                />
                                {form.errors.employee_id && (
                                    <p className="text-[11px] text-rose-500">{form.errors.employee_id}</p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold">Nama / Jenis Apresiasi *</Label>
                                <Input
                                    value={form.data.reward_name}
                                    onChange={(e) => form.setData('reward_name', e.target.value)}
                                    placeholder="Contoh: Karyawan Teladan Semester 1 / Sertifikat Dedikasi"
                                    className="text-xs"
                                    required
                                />
                                {form.errors.reward_name && (
                                    <p className="text-[11px] text-rose-500">{form.errors.reward_name}</p>
                                )}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Tahun Penghargaan *</Label>
                                    <Input
                                        type="number"
                                        value={form.data.reward_year}
                                        onChange={(e) => form.setData('reward_year', parseInt(e.target.value))}
                                        className="text-xs font-mono"
                                        required
                                    />
                                    {form.errors.reward_year && (
                                        <p className="text-[11px] text-rose-500">{form.errors.reward_year}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Nominal / Nilai Hadiah (Rp)</Label>
                                    <Input
                                        type="number"
                                        value={form.data.budget_amount}
                                        onChange={(e) => form.setData('budget_amount', parseFloat(e.target.value) || 0)}
                                        placeholder="0 jika non-finansial"
                                        className="text-xs font-mono"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Status Penyaluran *</Label>
                                    <SearchableSelect
                                        value={form.data.distribution_status}
                                        onValueChange={(val) => form.setData('distribution_status', val)}
                                        options={distributionStatuses.map((st) => ({ label: st, value: st }))}
                                        placeholder="Pilih status"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Tanggal Diterima</Label>
                                    <Input
                                        type="date"
                                        value={form.data.received_date}
                                        onChange={(e) => form.setData('received_date', e.target.value)}
                                        className="text-xs"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Status Dokumen</Label>
                                    <Input
                                        value={form.data.document_status}
                                        onChange={(e) => form.setData('document_status', e.target.value)}
                                        placeholder="Berita Acara Terlampir"
                                        className="text-xs"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Tautan Dokumen / Foto Bukti</Label>
                                    <Input
                                        value={form.data.proof_url}
                                        onChange={(e) => form.setData('proof_url', e.target.value)}
                                        placeholder="https://..."
                                        className="text-xs"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold">Catatan / Keterangan</Label>
                                <Textarea
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                    placeholder="Prestasi khusus, alasan penghargaan, atau catatan serah terima..."
                                    rows={2}
                                    className="text-xs"
                                />
                            </div>

                            <DialogFooter className="pt-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsFormModalOpen(false)}
                                    disabled={form.processing}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                    className="bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs"
                                >
                                    {form.processing ? 'Menyimpan...' : (editingReward ? 'Perbarui Data' : 'Simpan Data')}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
