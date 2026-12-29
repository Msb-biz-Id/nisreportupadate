import { Head, Link, router, useForm } from '@inertiajs/react';
import { formatDate, formatRupiah } from '@/lib/utils';
import { useState, useMemo } from 'react';
import OvertimeDispatcher from '@/Components/Hcm/OvertimeDispatcher';
import EmployeeFilter, { useEmployeeFilter } from '@/Components/Hcm/EmployeeFilter';
import OvertimeConfirmation from '@/Components/Hcm/OvertimeConfirmation';
import { TimePicker } from '@/Components/ui/time-picker';
import { countedHours, estimateAmount, hoursBetween, hoursText, OVERTIME_STATUS, parseTime, timeRange } from '@/lib/overtime';
import {
    ArrowLeft,
    ShieldCheck,
    CheckCircle2,
    DollarSign,
    Lock,
    Trash2,
    Printer,
    FileSpreadsheet,
    FileText,
    Eye,
    Pencil,
    Plus,
} from 'lucide-react';
import { useCan } from '@/lib/permissions';
import AppLayout from '@/Layouts/AppLayout';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Badge } from '@/Components/ui/badge';
import { Textarea } from '@/Components/ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { SearchableSelect } from '@/Components/ui/searchable-select';
import { DataTable, DataTableColumnHeader } from '@/Components/DataTable';

export default function OvertimeShow({
    batch,
    rates,
    employees = [],
}) {
    const canManage = useCan('hcm.manage-overtime');
    const canSign = useCan('hcm.sign-overtime');
    const [unsavedCount, setUnsavedCount] = useState(0);
    const [isCorrecting, setIsCorrecting] = useState(false);
    const [isAdding, setIsAdding] = useState(false);

    // State Modals
    const [isRenameOpen, setIsRenameOpen] = useState(false);
    const [isPaymentModalOpen, setIsPaymentModalOpen] = useState(false);
    const [viewItemModal, setViewItemModal] = useState({ isOpen: false, item: null });
    const [editItemModal, setEditItemModal] = useState({ isOpen: false, item: null });
    const [deleteItemModal, setDeleteItemModal] = useState({ isOpen: false, item: null });

    // Form Edit Item Lembur
    const editItemForm = useForm({
        overtime_date: '',
        day_type: 'Lembur Hari Kerja',
        start_time: '',
        end_time: '',
        task_description: '',
    });

    // Form catat pembayaran
    const paymentForm = useForm({
        payment_method: 'Kas Tunai',
        finance_notes: '',
        payout_proof: null,
    });

    const renameForm = useForm({ name: batch.name || '' });
    const openRename = () => {
        renameForm.clearErrors();
        renameForm.setData('name', batch.name || '');
        setIsRenameOpen(true);
    };
    const handleRenameSubmit = (e) => {
        e.preventDefault();
        renameForm.put(route('hcm.overtime.batches.rename', batch.batch_code), { preserveScroll: true, onSuccess: () => setIsRenameOpen(false) });
    };

    const editHours = countedHours(hoursBetween(editItemForm.data.start_time, editItemForm.data.end_time), rates.block_minutes);
    const editEstimatedAmount = estimateAmount(editHours, editItemForm.data.day_type, rates);

    // Open Edit Modal
    const openEditModal = (item) => {
        setEditItemModal({ isOpen: true, item });
        editItemForm.setData({
            overtime_date: item.overtime_date,
            day_type: item.day_type,
            start_time: item.planned_start || '',
            end_time: item.planned_end || '',
            task_description: item.task_description || '',
        });
    };

    const handleEditItemSubmit = (e) => {
        e.preventDefault();
        if (!editItemModal.item) return;

        editItemForm.transform((data) => ({ ...data, start_time: parseTime(data.start_time), end_time: parseTime(data.end_time) }));
        editItemForm.put(route('hcm.overtime.items.update', [batch.batch_code || batch.id, editItemModal.item.uuid || editItemModal.item.id]), {
            onSuccess: () => {
                setEditItemModal({ isOpen: false, item: null });
            },
        });
    };

    // Delete item lembur
    const handleDeleteItemSubmit = () => {
        if (!deleteItemModal.item) return;

        router.delete(route('hcm.overtime.items.destroy', [batch.batch_code || batch.id, deleteItemModal.item.uuid || deleteItemModal.item.id]), {
            onSuccess: () => {
                setDeleteItemModal({ isOpen: false, item: null });
            },
        });
    };

    const closeAdding = () => { setIsAdding(false); setUnsavedCount(0); };

    // Otorisasi Sign-off HCM
    const handleSignHcm = () => {
        if (confirm(`Setujui ${pendingRows.length} pengajuan lembur? Jam pengajuannya akan dikunci, lalu menunggu konfirmasi realisasi.`)) {
            router.post(route('hcm.overtime.sign-hcm', batch.batch_code || batch.id), {}, { preserveScroll: true });
        }
    };

    // Catat pembayaran oleh HCM
    const handlePaymentSubmit = (e) => {
        e.preventDefault();
        paymentForm.post(route('hcm.overtime.mark-paid', batch.batch_code || batch.id), {
            forceFormData: true,
            onSuccess: () => {
                setIsPaymentModalOpen(false);
            },
        });
    };

    const dayTypeOptions = [
        { value: 'Lembur Hari Kerja', label: `Lembur Hari Kerja (${formatRupiah(rates.weekday_hourly_rate)}/jam)` },
        { value: 'Lembur Hari Libur', label: `Lembur Hari Libur (${formatRupiah(rates.weekend_hourly_rate)}/jam)` },
    ];

    const paymentMethodOptions = [
        { value: 'Kas Tunai', label: 'Kas Tunai (Petty Cash)' },
        { value: 'Transfer Bank', label: 'Transfer Bank (Payroll BRI)' },
    ];

    const overtimes = useMemo(() => batch.overtimes || [], [batch.overtimes]);
    const isPaid = batch.status === 'PAID_COMPLETED';
    // Setelah approval, pengajuan tambahan yang belum disetujui dipisah dari entri yang sudah disetujui.
    const pendingRows = useMemo(() => (batch.overtimes || []).filter((o) => !o.approved_at), [batch.overtimes]);
    const approvedRows = useMemo(() => (batch.overtimes || []).filter((o) => o.approved_at), [batch.overtimes]);
    const hasAdditions = batch.status !== 'DRAFT' && !isPaid && pendingRows.length > 0;
    const mainRows = batch.status === 'DRAFT' ? overtimes : hasAdditions ? approvedRows : overtimes;
    const people = useMemo(() => mainRows.map((o) => o.employee), [mainRows]);
    const tableFilter = useEmployeeFilter(people);
    const { department: tableDepartment, division: tableDivision, matches: tableMatches } = tableFilter;
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const tableRows = useMemo(() => mainRows.filter((o) => tableMatches(o.employee)), [mainRows, tableDepartment, tableDivision]);
    const confirmedCount = overtimes.filter((o) => o.confirmed_at).length;
    const plannedHours = overtimes.reduce((sum, o) => sum + parseFloat(o.planned_hours), 0);
    const plannedAmount = overtimes.reduce((sum, o) => sum + Number(o.planned_amount), 0);
    const actualHours = overtimes.reduce((sum, o) => sum + (o.confirmed_at ? parseFloat(o.duration_hours) : 0), 0);
    const actualAmount = overtimes.reduce((sum, o) => sum + (o.confirmed_at ? Number(o.total_amount) : 0), 0);
    const stage = OVERTIME_STATUS[batch.status] || OVERTIME_STATUS.DRAFT;
    const showConfirmation = canManage && (batch.status === 'APPROVED_BY_HCM' || (batch.status === 'CONFIRMED' && isCorrecting));

    const isDraft = canManage && batch.status === 'DRAFT';
    const canAdd = canManage && ['APPROVED_BY_HCM', 'CONFIRMED'].includes(batch.status);

    const approveButton = (label) => canSign && (
        <div className="flex flex-wrap items-center gap-2">
            {unsavedCount > 0 && <span className="text-xs text-amber-600">Simpan dulu, ada {unsavedCount} isian belum tersimpan.</span>}
            <Button onClick={handleSignHcm} size="sm" disabled={unsavedCount > 0 || pendingRows.length === 0} className="gap-1.5 bg-amber-600 text-xs text-white hover:bg-amber-700">
                <ShieldCheck className="h-4 w-4" />
                {label}
            </Button>
        </div>
    );

    const overtimeColumns = useMemo(() => [
        {
            id: 'no',
            size: 50,
            minSize: 44,
            meta: { title: 'No', cellClassName: 'text-center text-zinc-400 font-mono' },
            header: () => <div className="text-center">No</div>,
            cell: ({ row }) => <span className="block text-center text-zinc-400 font-mono">{row.index + 1}</span>,
        },
        {
            id: 'employee',
            size: 220,
            minSize: 200,
            accessorFn: (row) => row.employee?.name || '',
            meta: { title: 'Karyawan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Karyawan" />,
            cell: ({ row }) => (
                <div>
                    <div className="font-semibold text-xs text-zinc-900 dark:text-zinc-100">{row.original.employee?.name}</div>
                    <div className="text-[10px] text-zinc-400">
                        {row.original.employee?.employee_code} - {row.original.employee?.department || '-'} / {row.original.employee?.division || '-'}
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'overtime_date',
            size: 120,
            minSize: 110,
            meta: { title: 'Tanggal', cellClassName: 'font-mono' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tanggal" />,
            cell: ({ row }) => <span className="text-xs font-mono">{formatDate(row.original.overtime_date)}</span>,
        },
        {
            accessorKey: 'day_type',
            size: 140,
            minSize: 130,
            meta: { title: 'Jenis Hari' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Jenis Hari" />,
            cell: ({ row }) => (
                <Badge
                    variant="outline"
                    className={`text-[11px] ${
                        row.original.day_type === 'Lembur Hari Libur'
                            ? 'border-amber-300 text-amber-600 bg-amber-50/50'
                            : 'border-zinc-200 text-zinc-600'
                    }`}
                >
                    {row.original.day_type === 'Lembur Hari Libur' ? 'Weekend / Libur' : 'Hari Kerja'}
                </Badge>
            ),
        },
        {
            id: 'planned_hours',
            size: 110,
            minSize: 100,
            accessorFn: (row) => parseFloat(row.planned_hours) || 0,
            meta: { title: 'Pengajuan (jam)', cellClassName: 'text-center' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Pengajuan" className="justify-center" />,
            cell: ({ row }) => <div className="text-xs text-zinc-500">
                    {timeRange(row.original.planned_start, row.original.planned_end) && <div>{timeRange(row.original.planned_start, row.original.planned_end)}</div>}
                    <div>{hoursText(row.original.planned_hours)}</div>
                </div>,
        },
        {
            id: 'duration_hours',
            size: 110,
            minSize: 100,
            accessorFn: (row) => (row.confirmed_at ? parseFloat(row.duration_hours) : ''),
            meta: { title: 'Realisasi (jam)', cellClassName: 'text-center' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Realisasi" className="justify-center" />,
            cell: ({ row }) => (row.original.confirmed_at
                ? <div className="text-xs font-semibold" title={row.original.realization_note || undefined}>
                    {timeRange(row.original.actual_start, row.original.actual_end) && <div>{timeRange(row.original.actual_start, row.original.actual_end)}</div>}
                    <div>{!row.original.actual_start && parseFloat(row.original.duration_hours) === 0 ? 'Tidak jadi' : hoursText(row.original.duration_hours)}</div>
                </div>
                : <span className="text-xs text-zinc-400">Menunggu</span>),
        },
        {
            id: 'hourly_rate',
            size: 130,
            minSize: 120,
            accessorFn: (row) => row.hourly_rate ?? '',
            meta: { title: 'Tarif / Jam', cellClassName: 'text-right font-mono' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tarif / Jam" className="justify-end" />,
            cell: ({ row }) => <span className="text-xs font-mono text-zinc-500">{formatRupiah(row.original.hourly_rate)}</span>,
        },
        {
            id: 'total_amount',
            size: 140,
            minSize: 130,
            accessorFn: (row) => row.total_amount ?? '',
            meta: { title: 'Total Upah', cellClassName: 'text-right font-mono font-bold' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Total Upah" className="justify-end" />,
            cell: ({ row }) => (
                <div>
                    <div className="text-xs font-mono font-bold text-zinc-900 dark:text-zinc-100">{formatRupiah(row.original.total_amount)}</div>
                    {!row.original.confirmed_at && <div className="text-[10px] font-normal text-zinc-400">estimasi</div>}
                </div>
            ),
        },
        {
            accessorKey: 'task_description',
            size: 220,
            minSize: 180,
            meta: { title: 'Tugas / Penugasan' },
            header: ({ column }) => <DataTableColumnHeader column={column} title="Tugas / Penugasan" />,
            cell: ({ row }) => (
                <span className="text-xs text-zinc-600 dark:text-zinc-400">{row.original.task_description || '-'}</span>
            ),
        },
        {
            id: 'actions',
            size: 160,
            minSize: 150,
            pinned: 'right',
            meta: { title: 'Aksi' },
            header: () => <div className="text-right pr-2">Aksi</div>,
            cell: ({ row }) => {
                const item = row.original;
                const editable = canManage && !isPaid && !item.approved_at && !item.settled_at && !item.payroll_id;
                return (
                    <div className="flex items-center justify-end gap-1">
                        <a
                            href={route('hcm.overtime.employee-slip', [batch.batch_code, item.employee_id])}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center justify-center h-7 px-1.5 text-orange-600 hover:text-orange-700 hover:bg-orange-50 dark:hover:bg-orange-950/40 rounded transition"
                            title="Cetak Slip Lembur Karyawan"
                        >
                            <FileText className="h-3.5 w-3.5" />
                        </a>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => setViewItemModal({ isOpen: true, item })}
                            className="h-7 px-1.5 text-indigo-600 hover:text-indigo-700 hover:bg-indigo-50 dark:hover:bg-indigo-950/40"
                            title="Lihat Rincian"
                        >
                            <Eye className="h-3.5 w-3.5" />
                        </Button>
                        {editable && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => openEditModal(item)}
                                className="h-7 px-1.5 text-amber-600 hover:text-amber-700 hover:bg-amber-50 dark:hover:bg-amber-950/40"
                                title="Edit Rincian Lembur"
                            >
                                <Pencil className="h-3.5 w-3.5" />
                            </Button>
                        )}
                        {editable && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => setDeleteItemModal({ isOpen: true, item })}
                                className="h-7 px-1.5 text-zinc-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40"
                                title="Hapus lembur ini"
                            >
                                <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                        )}
                    </div>
                );
            },
        },
    ], [canManage, isPaid]);

    return (
        <AppLayout
            header={
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Link
                            href={route('hcm.overtime.index')}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 shadow-xs"
                            title="Kembali ke Daftar Batch"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="max-w-[45vw] truncate text-base font-bold tracking-tight text-zinc-900 dark:text-zinc-100 sm:text-xl" title={batch.name || batch.batch_code}>
                                    {batch.name || batch.batch_code}
                                </h1>
                                {canManage && (
                                    <button type="button" onClick={openRename} title="Ubah nama batch" aria-label="Ubah nama batch" className="rounded p-1 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800">
                                        <Pencil className="h-3.5 w-3.5" />
                                    </button>
                                )}
                                <Badge variant="outline" className={`text-xs ${stage.class}`}>{stage.short}</Badge>
                            </div>
                        </div>
                    </div>
                </div>
            }
        >
            <Head title={`Lembar Lembur ${batch.name || batch.batch_code} - Kepegawaian`} />

            <div className="space-y-4">
                <div className="flex items-center gap-2 flex-wrap">
                    <p className="w-full text-xs text-zinc-500 lg:mr-auto lg:w-auto">
                        {batch.name && `${batch.batch_code}, `}Periode {formatDate(batch.period_start)} s.d. {formatDate(batch.period_end)}, dibayar {formatDate(batch.payout_date)}
                    </p>
                    {canAdd && !isAdding && (
                        <Button variant="outline" size="sm" onClick={() => setIsAdding(true)} className="text-xs gap-1.5">
                            <Plus className="h-3.5 w-3.5" /> Tambah pengajuan
                        </Button>
                    )}
                    {batch.status === 'CONFIRMED' && canManage && (
                        <Button variant="outline" size="sm" onClick={() => setIsCorrecting((v) => !v)} className="text-xs gap-1.5">
                            <Pencil className="h-3.5 w-3.5" />
                            {isCorrecting ? 'Tutup koreksi' : 'Koreksi realisasi'}
                        </Button>
                    )}

                    {batch.status === 'CONFIRMED' && (
                        canSign && (<Button
                            onClick={() => setIsPaymentModalOpen(true)}
                            size="sm"
                            className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5 shadow-sm"
                        >
                            <DollarSign className="h-4 w-4" />
                            Catat Pembayaran
                        </Button>)
                    )}

                    {batch.status === 'PAID_COMPLETED' && (
                        <Badge className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border-emerald-300 text-xs gap-1 py-1 px-2.5">
                            <Lock className="h-3.5 w-3.5" />
                            Terkunci Permanen (Lunas)
                        </Badge>
                    )}

                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => window.open(route('hcm.overtime.pdf', batch.batch_code || batch.id) + '?action=stream', '_blank')}
                        className="text-xs gap-1.5"
                    >
                        <Printer className="h-3.5 w-3.5" /> Cetak PDF
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => { window.location.href = route('hcm.overtime.export', batch.batch_code || batch.id); }}
                        className="text-xs gap-1.5 border-emerald-200 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-400"
                    >
                        <FileSpreadsheet className="h-3.5 w-3.5" /> Excel
                    </Button>
                </div>
                <Card className="grid divide-y divide-zinc-100 dark:divide-zinc-800 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                    <div className="p-4">
                        <div className="text-xs text-zinc-500">1. Pengajuan</div>
                        <div className="mt-0.5 text-lg font-semibold text-zinc-900 dark:text-zinc-100">{hoursText(plannedHours)}</div>
                        <div className="text-xs text-zinc-500">{overtimes.length} entri, estimasi {formatRupiah(plannedAmount)}</div>
                    </div>
                    <div className="p-4">
                        <div className="text-xs text-zinc-500">2. Approval</div>
                        <div className="mt-0.5 text-lg font-semibold text-zinc-900 dark:text-zinc-100">{batch.hcm_signed_at ? 'Disetujui' : 'Menunggu'}</div>
                        <div className="text-xs text-zinc-500">
                            {hasAdditions
                                ? <span className="text-amber-600">{pendingRows.length} pengajuan tambahan menunggu persetujuan</span>
                                : batch.hcm_signed_at ? `${batch.hcm_signer?.name || '-'}, ${formatDate(batch.hcm_signed_at)}` : 'Pengajuan belum disetujui'}
                        </div>
                    </div>
                    <div className="p-4">
                        <div className="text-xs text-zinc-500">3. Realisasi (dasar pembayaran)</div>
                        <div className={`mt-0.5 flex items-center gap-1.5 text-lg font-semibold ${batch.status === 'DRAFT' ? 'text-zinc-400' : 'text-indigo-700 dark:text-indigo-300'}`}>
                            {batch.status === 'DRAFT' && <Lock className="h-4 w-4" />}
                            {batch.status === 'DRAFT' ? 'Terkunci' : confirmedCount > 0 ? `${hoursText(actualHours)}, ${formatRupiah(actualAmount)}` : 'Belum ada'}
                        </div>
                        <div className="text-xs text-zinc-500">
                            {batch.status === 'DRAFT' ? 'Setujui pengajuan dulu untuk mengisi jam realisasi' : `${confirmedCount} dari ${overtimes.length} entri terkonfirmasi`}
                            {batch.finance_signed_at && `, dibayar ${formatDate(batch.finance_signed_at)} (${batch.payment_method})`}
                        </div>
                    </div>
                </Card>

                {isDraft && (
                    <OvertimeDispatcher batch={batch} rates={rates} employees={employees} onUnsavedChange={setUnsavedCount} />
                )}

                {canAdd && isAdding && (
                    <div className="space-y-2">
                        <OvertimeDispatcher additional batch={batch} rates={rates} employees={employees} onUnsavedChange={setUnsavedCount} onSaved={closeAdding} />
                        <div className="flex justify-end">
                            <Button variant="ghost" size="sm" onClick={() => { if (unsavedCount === 0 || confirm(`${unsavedCount} isian belum disimpan akan hilang. Tutup form?`)) closeAdding(); }} className="text-xs">Tutup form tambahan</Button>
                        </div>
                    </div>
                )}

                {hasAdditions && (
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                Pengajuan tambahan <span className="font-normal text-zinc-500">({pendingRows.length} entri, belum disetujui)</span>
                            </h3>
                            {approveButton(`Setujui ${pendingRows.length} tambahan`)}
                        </div>
                        <DataTable
                            columns={overtimeColumns}
                            data={pendingRows}
                            searchPlaceholder="Cari karyawan, tanggal, tugas..."
                            exportFileName={`Tambahan_Lembur_${batch.batch_code}`}
                        />
                    </div>
                )}

                {showConfirmation ? (
                    <OvertimeConfirmation batch={batch} overtimes={approvedRows} rates={rates} />
                ) : (
                <div className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                            {batch.status === 'DRAFT' ? 'Draft tersimpan' : 'Rincian lembur'} <span className="font-normal text-zinc-500">({mainRows.length} entri)</span>
                        </h3>
                        {batch.status === 'DRAFT' && approveButton(`Setujui ${pendingRows.length} pengajuan`)}
                    </div>
                <DataTable
                        columns={overtimeColumns}
                        data={tableRows}
                        filterSlot={<EmployeeFilter filter={tableFilter} withSearch={false} />}
                        searchPlaceholder="Cari karyawan, tanggal, tugas..."
                        exportFileName={`Rincian_Lembur_${batch.batch_code || batch.id}`}
                        emptyMessage={overtimes.length > 0 ? 'Tidak ada karyawan yang cocok dengan filter.' : 'Belum ada pengajuan lembur pada batch ini.'}
                    />
                </div>
                )}

                {batch.status === 'DRAFT' && (
                    <Card className="flex items-start gap-3 border-dashed bg-zinc-50/60 p-4 dark:bg-zinc-900/40">
                        <Lock className="mt-0.5 h-4 w-4 shrink-0 text-zinc-400" />
                        <div>
                            <h3 className="text-sm font-semibold text-zinc-500">Konfirmasi Realisasi Lembur (terkunci)</h3>
                            <p className="text-xs text-zinc-500">Setujui pengajuan dulu. Setelah itu jam mulai dan selesai yang sebenarnya diisi di sini, per karyawan dan per tanggal.</p>
                        </div>
                    </Card>
                )}
            </div>

            <Dialog open={isRenameOpen} onOpenChange={setIsRenameOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base">Nama Batch Lembur</DialogTitle>
                        <DialogDescription className="text-xs">Kode {batch.batch_code} tetap sama. Kosongkan nama untuk kembali memakai kode.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleRenameSubmit} className="space-y-3">
                        <Input value={renameForm.data.name} maxLength={100} autoFocus aria-label="Nama batch" onChange={(e) => renameForm.setData('name', e.target.value)} placeholder="Contoh: Lembur Kejar Order Jersey" className="text-xs" />
                        {renameForm.errors.name && <p className="text-[11px] text-rose-600">{renameForm.errors.name}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsRenameOpen(false)} className="text-xs">Batal</Button>
                            <Button type="submit" disabled={renameForm.processing} className="text-xs">Simpan Nama</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 1: Detail Rincian Lembur (LIHAT) */}
            <Dialog open={viewItemModal.isOpen} onOpenChange={(open) => setViewItemModal({ isOpen: open, item: open ? viewItemModal.item : null })}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2 text-indigo-600">
                            <Eye className="h-4 w-4" />
                            Detail Rincian Penugasan Lembur
                        </DialogTitle>
                    </DialogHeader>

                    {viewItemModal.item && (
                        <div className="space-y-3 text-xs pt-1">
                            <div className="p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg space-y-1.5 border border-zinc-200/80 dark:border-zinc-700">
                                <div className="flex justify-between items-center">
                                    <span className="text-zinc-500">Nama Karyawan:</span>
                                    <strong className="text-zinc-900 dark:text-zinc-100">{viewItemModal.item.employee?.name}</strong>
                                </div>
                                <div className="flex justify-between items-center">
                                    <span className="text-zinc-500">NIK / Kode:</span>
                                    <span className="font-mono">{viewItemModal.item.employee?.employee_code || '-'}</span>
                                </div>
                                <div className="flex justify-between items-center">
                                    <span className="text-zinc-500">Departemen:</span>
                                    <span>{viewItemModal.item.employee?.department || '-'}</span>
                                </div>
                                <div className="flex justify-between items-center">
                                    <span className="text-zinc-500">Divisi:</span>
                                    <Badge variant="outline">{viewItemModal.item.employee?.division || '-'}</Badge>
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-2">
                                <div className="p-2.5 bg-zinc-50 dark:bg-zinc-800/40 rounded border border-zinc-200/60 dark:border-zinc-700">
                                    <span className="text-zinc-400 block text-[10px]">TANGGAL LEMBUR</span>
                                    <span className="font-mono font-bold text-zinc-800 dark:text-zinc-200">{formatDate(viewItemModal.item.overtime_date)}</span>
                                </div>
                                <div className="p-2.5 bg-zinc-50 dark:bg-zinc-800/40 rounded border border-zinc-200/60 dark:border-zinc-700">
                                    <span className="text-zinc-400 block text-[10px]">JENIS HARI</span>
                                    <span className="font-medium text-zinc-800 dark:text-zinc-200">{viewItemModal.item.day_type}</span>
                                </div>
                                <div className="p-2.5 bg-zinc-50 dark:bg-zinc-800/40 rounded border border-zinc-200/60 dark:border-zinc-700">
                                    <span className="text-zinc-400 block text-[10px]">PENGAJUAN / REALISASI</span>
                                    <span className="font-mono font-bold text-zinc-800 dark:text-zinc-200">
                                        <span className="block">{timeRange(viewItemModal.item.planned_start, viewItemModal.item.planned_end)} {hoursText(viewItemModal.item.planned_hours)}</span>
                                        <span className="block">{viewItemModal.item.confirmed_at ? `${timeRange(viewItemModal.item.actual_start, viewItemModal.item.actual_end) || ''} ${hoursText(viewItemModal.item.duration_hours)}` : 'Realisasi menunggu'}</span>
                                    </span>
                                </div>
                                <div className="p-2.5 bg-indigo-50/60 dark:bg-indigo-950/30 rounded border border-indigo-200/60 dark:border-indigo-800">
                                    <span className="text-indigo-500 block text-[10px]">TOTAL UPAH LEMBUR</span>
                                    <span className="font-mono font-bold text-indigo-700 dark:text-indigo-300">{formatRupiah(viewItemModal.item.total_amount)}</span>
                                </div>
                            </div>

                            <div className="p-2.5 bg-zinc-50 dark:bg-zinc-800/40 rounded border border-zinc-200/60 dark:border-zinc-700">
                                <span className="text-zinc-400 block text-[10px]">TUGAS / DESKRIPSI PENUGASAN</span>
                                <p className="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {viewItemModal.item.task_description || 'Tidak ada catatan spesifik.'}
                                </p>
                                {viewItemModal.item.confirmed_at && (
                                    <p className="mt-1.5 text-zinc-500">
                                        Realisasi dikonfirmasi {viewItemModal.item.confirmer?.name || '-'}, {formatDate(viewItemModal.item.confirmed_at)}
                                        {viewItemModal.item.realization_note && `: ${viewItemModal.item.realization_note}`}
                                    </p>
                                )}
                            </div>

                            <DialogFooter className="pt-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setViewItemModal({ isOpen: false, item: null })}
                                    className="text-xs"
                                >
                                    Tutup
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* MODAL 2: Edit Rincian Lembur (EDIT) */}
            <Dialog open={editItemModal.isOpen} onOpenChange={(open) => setEditItemModal({ isOpen: open, item: open ? editItemModal.item : null })}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2 text-amber-600">
                            <Pencil className="h-4 w-4" />
                            Edit Pengajuan Lembur
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            <strong>{editItemModal.item?.employee?.name}</strong> ({editItemModal.item?.employee?.employee_code}). Yang diubah di sini jam pengajuan; jam realisasi diisi setelah pengajuan disetujui.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleEditItemSubmit} className="space-y-3 pt-2">
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Tanggal Lembur *</Label>
                            <Input
                                type="date"
                                required
                                min={batch.period_start}
                                max={batch.period_end}
                                value={editItemForm.data.overtime_date}
                                onChange={(e) => editItemForm.setData('overtime_date', e.target.value)}
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Jenis Hari *</Label>
                            <SearchableSelect
                                value={editItemForm.data.day_type}
                                onValueChange={(val) => editItemForm.setData('day_type', val)}
                                options={dayTypeOptions}
                                placeholder="Pilih Jenis Hari..."
                                clearable={false}
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Jam Pengajuan *</Label>
                            <div className="flex items-center gap-2">
                                <TimePicker value={editItemForm.data.start_time} onChange={(v) => editItemForm.setData('start_time', v)} aria-label="Jam mulai" className="h-9 w-24" />
                                <span className="text-xs text-zinc-500">s.d.</span>
                                <TimePicker value={editItemForm.data.end_time} onChange={(v) => editItemForm.setData('end_time', v)} aria-label="Jam selesai" className="h-9 w-24" />
                                <span className="text-xs text-zinc-600 dark:text-zinc-300">
                                    {editHours === null ? 'Isi jam mulai dan selesai' : editHours === 0 ? `Kurang dari ${rates.block_minutes} menit, tidak dihitung` : `${hoursText(editHours)}, ${formatRupiah(editEstimatedAmount)}`}
                                </span>
                            </div>
                            {Object.values(editItemForm.errors)[0] && <p className="text-[11px] text-rose-600">{Object.values(editItemForm.errors)[0]}</p>}
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Catatan / Deskripsi Penugasan</Label>
                            <Input
                                value={editItemForm.data.task_description}
                                onChange={(e) => editItemForm.setData('task_description', e.target.value)}
                                placeholder="Tugas kerja lembur"
                                className="text-xs"
                            />
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditItemModal({ isOpen: false, item: null })}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={editItemForm.processing || !editHours}
                                className="bg-amber-600 hover:bg-amber-700 text-white text-xs"
                            >
                                {editItemForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 3: Konfirmasi Hapus Rincian Lembur (HAPUS) */}
            <Dialog open={deleteItemModal.isOpen} onOpenChange={(open) => setDeleteItemModal({ isOpen: open, item: open ? deleteItemModal.item : null })}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2 text-rose-600">
                            <Trash2 className="h-4 w-4" />
                            Konfirmasi Hapus Rincian Lembur
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Hapus penugasan lembur karyawan <strong>{deleteItemModal.item?.employee?.name}</strong> pada tanggal <strong>{deleteItemModal.item?.overtime_date}</strong> ({hoursText(deleteItemModal.item?.duration_hours)} - {formatRupiah(deleteItemModal.item?.total_amount)}) dari batch ini?
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter className="gap-2 pt-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteItemModal({ isOpen: false, item: null })}
                            className="text-xs"
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            onClick={handleDeleteItemSubmit}
                            className="bg-rose-600 hover:bg-rose-700 text-white text-xs gap-1.5"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                            <span>Hapus Lembur</span>
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* MODAL 4: Catat pembayaran */}
            <Dialog open={isPaymentModalOpen} onOpenChange={setIsPaymentModalOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2 text-emerald-600">
                            <DollarSign className="h-5 w-5" />
                            Catat Pembayaran Lembur
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Pencairan upah lembur batch <strong>{batch.batch_code}</strong> sebesar <strong>{formatRupiah(batch.total_amount)}</strong>. Nilai ini dihitung dari jam realisasi. Setelah disimpan, lembar lembur akan terkunci permanen.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handlePaymentSubmit} className="space-y-3 pt-2">
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Metode Pembayaran Dana *</Label>
                            <SearchableSelect
                                value={paymentForm.data.payment_method}
                                onValueChange={(val) => paymentForm.setData('payment_method', val)}
                                options={paymentMethodOptions}
                                placeholder="Pilih Metode..."
                                clearable={false}
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Catatan / No. Voucher Kas</Label>
                            <Textarea
                                rows={2}
                                value={paymentForm.data.finance_notes}
                                onChange={(e) => paymentForm.setData('finance_notes', e.target.value)}
                                placeholder="e.g. Dicairkan via kas kasir produksi / Diserahkan Sabtu 3 Okt"
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Bukti Bayar / Transfer (Opsional)</Label>
                            <Input
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                onChange={(e) => {
                                    if (e.target.files && e.target.files[0]) {
                                        paymentForm.setData('payout_proof', e.target.files[0]);
                                    }
                                }}
                                className="text-xs file:text-xs"
                            />
                            {paymentForm.errors.payout_proof && (
                                <p className="text-[11px] text-rose-500">{paymentForm.errors.payout_proof}</p>
                            )}
                            <p className="text-[10px] text-zinc-500">
                                Tanda terima / slip transfer. Jika kosong, cukup catatan voucher.
                            </p>
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsPaymentModalOpen(false)}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={paymentForm.processing}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1"
                            >
                                <CheckCircle2 className="h-4 w-4" />
                                {paymentForm.processing ? 'Memproses...' : 'Simpan & Tandai Lunas'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
