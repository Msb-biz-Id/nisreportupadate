import { Head, Link, router, useForm } from '@inertiajs/react';
import { cn, formatDate, formatDateTime, toDateInput } from '@/lib/utils';
import { useState, useMemo } from 'react';
import { CalendarDays, Plus, AlertCircle, Check, X, Trash2, Upload, Eye, History } from 'lucide-react';
import { useCan } from '@/lib/permissions';
import AppLayout from '@/Layouts/AppLayout';
import { attendanceCode, LEAVE_STATUS } from '@/lib/attendance';
import UniversalDocumentViewer from '@/Components/Hcm/UniversalDocumentViewer';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Badge } from '@/Components/ui/badge';
import { DataTable, DataTableColumnHeader } from '@/Components/DataTable';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { SearchableSelect } from '@/Components/ui/searchable-select';

export default function LeavesIndex({
    leaveRequests,
    filters,
    metrics,
    employees,
    leaveTypes,
    proofDays,
}) {
    const canManage = useCan('hcm.manage-attendance');
    // State Filter
    const [status, setStatus] = useState(filters.status || 'all');
    const [leaveType, setLeaveType] = useState(filters.leave_type || 'all');
    const [search, setSearch] = useState(filters.search || '');

    // State Modals
    const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
    const [isRejectModalOpen, setIsRejectModalOpen] = useState(false);
    const [selectedRequest, setSelectedRequest] = useState(null);
    const [previewFile, setPreviewFile] = useState(null); // { url, name }
    const [proofRequest, setProofRequest] = useState(null);
    const [historyRequest, setHistoryRequest] = useState(null);

    // Form Pengajuan Cuti / Izin Baru
    const createForm = useForm({
        employee_id: employees?.[0]?.id || '',
        leave_type: leaveTypes.find((t) => attendanceCode(t) === 'C') || leaveTypes[0] || '',
        start_date: toDateInput(),
        end_date: toDateInput(),
        reason: '',
    });

    // Form Penolakan Cuti / Izin
    const rejectForm = useForm({
        rejection_reason: '',
    });

    const proofForm = useForm({ attachment_file: null, note: '' });

    const openProofModal = (req) => {
        proofForm.reset();
        proofForm.clearErrors();
        setProofRequest(req);
    };

    const handleProofSubmit = (e) => {
        e.preventDefault();
        proofForm.post(route('hcm.leaves.confirm', proofRequest.uuid), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setProofRequest(null),
        });
    };

    const previewAttachment = (req) => setPreviewFile({ url: req.attachment_url, name: `Bukti - ${req.employee?.name} (${req.leave_type})` });

    // Handle submit pengajuan cuti
    const handleCreateSubmit = (e) => {
        e.preventDefault();
        createForm.post(route('hcm.leaves.store'), {
            onSuccess: () => {
                setIsCreateModalOpen(false);
                createForm.reset();
            },
        });
    };

    // Handle persetujuan cuti
    const handleApprove = (req) => {
        const key = req?.uuid || req?.id || req;
        if (confirm('Setujui permohonan izin ini? Tanggalnya langsung tercatat di presensi, lalu menunggu bukti foto.')) {
            router.post(route('hcm.leaves.approve', key));
        }
    };

    // Buka modal tolak
    const openRejectModal = (req) => {
        setSelectedRequest(req);
        rejectForm.setData('rejection_reason', '');
        setIsRejectModalOpen(true);
    };

    // Handle submit penolakan
    const handleRejectSubmit = (e) => {
        e.preventDefault();
        if (!selectedRequest) return;

        rejectForm.post(route('hcm.leaves.reject', selectedRequest.uuid || selectedRequest.id), {
            onSuccess: () => {
                setIsRejectModalOpen(false);
                setSelectedRequest(null);
            },
        });
    };

    // Handle hapus tiket
    const handleDelete = (req) => {
        const key = req?.uuid || req?.id || req;
        if (confirm('Hapus tiket permohonan cuti ini?')) {
            router.delete(route('hcm.leaves.destroy', key));
        }
    };

    // Filter perubahan
    const handleApplyFilter = (newStatus = status, newType = leaveType, newSearch = search, page = 1, per_page = leaveRequests.per_page) => {
        router.get(
            route('hcm.leaves.index'),
            {
                status: newStatus,
                leave_type: newType,
                search: newSearch,
                page,
                per_page,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    // Format opsi karyawan untuk SearchableSelect
    const employeeOptions = (employees || []).map((emp) => ({
        value: emp.id,
        label: `${emp.name} (${emp.employee_code}) - ${emp.department}`,
    }));

    // Format opsi jenis cuti untuk SearchableSelect
    const leaveTypeOptions = [
        { value: 'all', label: 'Semua Kategori Izin' },
        ...(leaveTypes || []).map((t) => ({ value: t, label: t })),
    ];

    const leaveTypeFormOptions = (leaveTypes || []).map((t) => ({ value: t, label: t }));

    const statusOptions = [
        { value: 'all', label: 'Semua Status' },
        ...Object.entries(LEAVE_STATUS).map(([value, { label }]) => ({ value, label })),
    ];

    const columns = useMemo(
        () => [
            {
                accessorKey: 'employee.name',
                size: 220,
                minSize: 200,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Karyawan" />,
                cell: ({ row }) => {
                    const req = row.original;
                    return (
                        <div className="min-w-[160px]">
                            <div className="font-semibold text-xs text-zinc-900 dark:text-zinc-100">
                                {req.employee?.name}
                            </div>
                            <div className="text-[10px] text-zinc-400">
                                {req.employee?.employee_code} - {req.employee?.department}
                            </div>
                        </div>
                    );
                },
                meta: { title: 'Karyawan' },
            },
            {
                accessorKey: 'status',
                size: 170,
                minSize: 140,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Status" className="justify-center" />,
                cell: ({ row }) => {
                    const req = row.original;
                    const badge = LEAVE_STATUS[req.status] || LEAVE_STATUS.PENDING_REVIEW;
                    return (
                        <div className="text-center">
                            <Badge className={`text-xs border whitespace-nowrap ${badge.class}`}>{badge.label}</Badge>
                            {req.status === 'APPROVED' && req.proof_due_date && (
                                <div className={cn('mt-1 text-[11px]', req.proof_due_date <= toDateInput() ? 'text-rose-600 font-medium' : 'text-zinc-500')}>
                                    Batas {formatDate(req.proof_due_date)}
                                </div>
                            )}
                        </div>
                    );
                },
                meta: { title: 'Status' },
            },
            {
                accessorKey: 'leave_type',
                size: 140,
                minSize: 130,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Jenis Izin" />,
                cell: ({ row }) => (
                    <Badge variant="outline" className="text-xs font-medium whitespace-nowrap">
                        {row.original.leave_type}
                    </Badge>
                ),
                meta: { title: 'Jenis Izin' },
            },
            {
                accessorKey: 'start_date',
                size: 180,
                minSize: 170,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Periode Tanggal" />,
                cell: ({ row }) => {
                    const req = row.original;
                    return (
                        <div className="text-xs font-mono font-medium text-zinc-700 dark:text-zinc-300 whitespace-nowrap">
                            {formatDate(req.start_date)}
                            {req.start_date !== req.end_date && ` s.d. ${formatDate(req.end_date)}`}
                            <div className="font-sans font-normal text-[11px] text-zinc-500">{req.total_days} hari</div>
                        </div>
                    );
                },
                meta: { title: 'Periode Tanggal' },
            },
            {
                accessorKey: 'reason',
                size: 240,
                minSize: 200,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Alasan / Catatan" />,
                cell: ({ row }) => {
                    const req = row.original;
                    return (
                        <div className="min-w-[180px]">
                            <div className="text-xs text-zinc-700 dark:text-zinc-300 line-clamp-2">
                                {req.reason}
                            </div>
                            {req.attachment_url && (
                                <div className="flex items-center gap-1.5 mt-1">
                                    <button
                                        type="button"
                                        onClick={() => previewAttachment(req)}
                                        className="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 hover:underline bg-indigo-50 dark:bg-indigo-950/40 px-2 py-0.5 rounded border border-indigo-200 dark:border-indigo-800"
                                    >
                                        <Eye className="h-3 w-3" />
                                        Pratinjau Berkas
                                    </button>
                                </div>
                            )}
                        </div>
                    );
                },
                meta: { title: 'Alasan / Catatan' },
            },
            {
                id: 'actions',
                size: 190,
                minSize: 180,
                pinned: 'right',
                header: () => <div className="text-center text-xs font-semibold">Aksi</div>,
                cell: ({ row }) => {
                    const req = row.original;
                    return (
                        <div className="flex items-center justify-center gap-1">
                            {canManage && req.status === 'PENDING_REVIEW' && (
                                <>
                                    <Button size="sm" onClick={() => handleApprove(req)} className="h-7 px-2 text-xs bg-emerald-600 hover:bg-emerald-700 text-white gap-1">
                                        <Check className="h-3 w-3" />
                                        Setujui
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => openRejectModal(req)} className="h-7 px-2 text-xs border-rose-300 text-rose-600 hover:bg-rose-50 dark:border-rose-800 gap-1">
                                        <X className="h-3 w-3" />
                                        Tolak
                                    </Button>
                                </>
                            )}
                            {canManage && ['APPROVED', 'EXPIRED'].includes(req.status) && (
                                <Button
                                    size="sm"
                                    variant={req.status === 'APPROVED' ? 'default' : 'outline'}
                                    onClick={() => openProofModal(req)}
                                    className={cn('h-7 px-2 text-xs gap-1', req.status === 'APPROVED' && 'bg-indigo-600 hover:bg-indigo-700 text-white')}
                                >
                                    <Upload className="h-3 w-3" />
                                    {req.status === 'APPROVED' ? 'Unggah Bukti' : 'Bukti Susulan'}
                                </Button>
                            )}
                            {canManage && req.status === 'REJECTED' && (
                                <Button asChild size="sm" variant="outline" className="h-7 px-2 text-xs">
                                    <Link href={route('hcm.attendance.index', { tab: 'daily', date: req.start_date, month: req.start_date.slice(0, 7), search: req.employee?.name })}>
                                        Catat Kehadiran
                                    </Link>
                                </Button>
                            )}
                            <Button size="sm" variant="ghost" onClick={() => setHistoryRequest(req)} className="h-7 px-1.5 text-zinc-400 hover:text-indigo-600" title="Riwayat status">
                                <History className="h-3.5 w-3.5" />
                            </Button>
                            {canManage && req.status === 'APPROVED' && (
                                <Button size="sm" variant="ghost" onClick={() => openRejectModal(req)} className="h-7 px-1.5 text-zinc-400 hover:text-rose-600" title="Batalkan persetujuan">
                                    <X className="h-3.5 w-3.5" />
                                </Button>
                            )}
                            {canManage && ['PENDING_REVIEW', 'REJECTED'].includes(req.status) && (
                                <Button size="sm" variant="ghost" onClick={() => handleDelete(req)} className="h-7 px-1.5 text-zinc-400 hover:text-rose-600" title="Hapus permohonan">
                                    <Trash2 className="h-3.5 w-3.5" />
                                </Button>
                            )}
                        </div>
                    );
                },
                enableSorting: false,
                meta: { title: 'Aksi' },
            },
        ],
        []
    );

    return (
        <AppLayout
            title="Cuti & Perizinan"
            header={
                <div className="flex items-center gap-2 min-w-0">
                    <CalendarDays className="h-4 w-4 text-indigo-600 shrink-0" />
                    <span className="text-sm font-semibold truncate text-zinc-900 dark:text-zinc-100">
                        Cuti &amp; Perizinan Karyawan
                    </span>
                </div>
            }
        >
            <Head title="Cuti &amp; Perizinan" />

            <div className="space-y-4">
                {/* Clean Top Action Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p className="text-xs text-zinc-500 dark:text-zinc-400">
                        Pengajuan, persetujuan, lalu bukti foto. Tanpa bukti sampai {proofDays} hari setelah izin selesai, statusnya menjadi Alpha.
                    </p>

                    {canManage && (<Button
                        onClick={() => setIsCreateModalOpen(true)}
                        size="sm"
                        className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs gap-1.5 shadow-xs w-full sm:w-auto"
                    >
                        <Plus className="h-3.5 w-3.5" />
                        <span>Ajukan Cuti / Izin Baru</span>
                    </Button>)}
                </div>
                {/* 1. Ringkasan per tahap, klik untuk menyaring */}
                <Card className="grid grid-cols-2 sm:grid-cols-5 divide-x divide-zinc-100 dark:divide-zinc-800 overflow-hidden shadow-sm">
                    {Object.entries(LEAVE_STATUS).map(([key, { label }]) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={status === key}
                            onClick={() => {
                                const next = status === key ? 'all' : key;
                                setStatus(next);
                                handleApplyFilter(next, leaveType, search, 1);
                            }}
                            className={cn('px-4 py-3 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/50', status === key && 'bg-indigo-50 dark:bg-indigo-950/40')}
                        >
                            <div className="text-xs text-zinc-500">{label}</div>
                            <div className="text-xl font-semibold text-zinc-900 dark:text-zinc-100">{metrics[key]}</div>
                            <div className="text-[11px] text-zinc-400">{['PENDING_REVIEW', 'APPROVED'].includes(key) ? 'perlu diproses' : 'bulan ini'}</div>
                        </button>
                    ))}
                </Card>

                {/* 2. Riwayat Pengajuan Cuti DataTable */}
                <DataTable
                    columns={columns}
                    data={leaveRequests.data || []}
                    serverPagination={leaveRequests}
                    onServerPageChange={(page) => handleApplyFilter(status, leaveType, search, page)}
                    onServerPerPageChange={(per_page) => handleApplyFilter(status, leaveType, search, 1, per_page)}
                    onServerSearchChange={(val) => {
                        setSearch(val);
                        handleApplyFilter(status, leaveType, val, 1);
                    }}
                    searchValue={search}
                    searchPlaceholder="Cari nama karyawan / alasan..."
                    exportFileName={`Riwayat_Cuti_Izin_${toDateInput()}`}
                    filterSlot={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="min-w-[170px] w-auto">
                                <SearchableSelect
                                    value={status}
                                    onValueChange={(val) => {
                                        setStatus(val);
                                        handleApplyFilter(val, leaveType, search, 1);
                                    }}
                                    options={statusOptions}
                                    placeholder="Semua Status..."
                                    clearable={false}
                                    className="h-8 text-xs w-full"
                                />
                            </div>

                            <div className="min-w-[180px] w-auto">
                                <SearchableSelect
                                    value={leaveType}
                                    onValueChange={(val) => {
                                        setLeaveType(val);
                                        handleApplyFilter(status, val, search, 1);
                                    }}
                                    options={leaveTypeOptions}
                                    placeholder="Semua Kategori..."
                                    clearable={false}
                                    className="h-8 text-xs w-full"
                                />
                            </div>
                        </div>
                    }
                />
            </div>

            {/* MODAL 1: Ajukan Cuti / Izin Baru */}
            <Dialog open={isCreateModalOpen} onOpenChange={setIsCreateModalOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2">
                            <CalendarDays className="h-4 w-4 text-indigo-600" />
                            Formulir Pengajuan Cuti / Izin / Sakit
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Tersimpan sebagai draft sampai disetujui HCM. Bukti foto diunggah setelah disetujui.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateSubmit} className="space-y-3 pt-2">
                        {/* Pilih Karyawan */}
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Karyawan Pemohon *</Label>
                            <SearchableSelect
                                value={createForm.data.employee_id}
                                onValueChange={(val) => createForm.setData('employee_id', val)}
                                options={employeeOptions}
                                placeholder="Pilih / Cari Karyawan..."
                                clearable={false}
                                className="text-xs"
                            />
                        </div>

                        {/* Jenis Izin */}
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Kategori Izin *</Label>
                            <SearchableSelect
                                value={createForm.data.leave_type}
                                onValueChange={(val) => createForm.setData('leave_type', val)}
                                options={leaveTypeFormOptions}
                                placeholder="Pilih Kategori Izin..."
                                clearable={false}
                                className="text-xs"
                            />
                        </div>

                        {/* Tanggal Mulai & Tanggal Selesai */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-medium">Tanggal Mulai *</Label>
                                <Input
                                    type="date"
                                    required
                                    value={createForm.data.start_date}
                                    onChange={(e) => createForm.setData('start_date', e.target.value)}
                                    className="text-xs"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs font-medium">Tanggal Selesai *</Label>
                                <Input
                                    type="date"
                                    required
                                    value={createForm.data.end_date}
                                    onChange={(e) => createForm.setData('end_date', e.target.value)}
                                    className="text-xs"
                                />
                            </div>
                        </div>

                        {/* Alasan */}
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Alasan / Keperluan *</Label>
                            <Textarea
                                required
                                rows={2}
                                value={createForm.data.reason}
                                onChange={(e) => createForm.setData('reason', e.target.value)}
                                placeholder="e.g. Acara keluarga di luar kota / Sakit demam tinggi..."
                                className="text-xs"
                            />
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsCreateModalOpen(false)}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={createForm.processing}
                                className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs"
                            >
                                {createForm.processing ? 'Menyimpan...' : 'Simpan Pengajuan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 2: Tolak Permohonan Cuti */}
            <Dialog open={isRejectModalOpen} onOpenChange={setIsRejectModalOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base flex items-center gap-2 text-rose-600">
                            <AlertCircle className="h-4 w-4" />
                            Tolak Permohonan Cuti / Izin
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Sesuai aturan operasional Blueprint HCM, Anda wajib memberikan alasan penolakan secara jelas.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleRejectSubmit} className="space-y-3 pt-2">
                        <div className="space-y-1">
                            <Label className="text-xs font-medium">Alasan Penolakan *</Label>
                            <Textarea
                                required
                                rows={3}
                                value={rejectForm.data.rejection_reason}
                                onChange={(e) => rejectForm.setData('rejection_reason', e.target.value)}
                                placeholder="e.g. Jadwal produksi padat / Kuota izin regu sewing telah maksimal..."
                                className="text-xs"
                            />
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsRejectModalOpen(false)}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={rejectForm.processing}
                                variant="destructive"
                                className="text-xs"
                            >
                                {rejectForm.processing ? 'Menolak...' : 'Konfirmasi Tolak Permohonan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 3: Konfirmasi dengan bukti foto */}
            <Dialog open={!!proofRequest} onOpenChange={(open) => !open && setProofRequest(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base">Konfirmasi Bukti Izin</DialogTitle>
                        <DialogDescription className="text-xs">
                            {proofRequest?.employee?.name}, {proofRequest?.leave_type}, {formatDate(proofRequest?.start_date)}
                            {proofRequest?.start_date !== proofRequest?.end_date && ` s.d. ${formatDate(proofRequest?.end_date)}`}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleProofSubmit} className="space-y-3 pt-2">
                        {proofRequest?.status === 'EXPIRED' && (
                            <p className="text-xs text-amber-600">Setelah bukti disimpan, Alpha di presensi kembali menjadi {proofRequest.leave_type}.</p>
                        )}
                        <div className="space-y-1">
                            <Label htmlFor="proof_file" className="text-xs font-medium">Bukti foto *</Label>
                            <Input
                                id="proof_file"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                required
                                onChange={(e) => proofForm.setData('attachment_file', e.target.files?.[0] || null)}
                                className="text-xs"
                            />
                            <p className="text-[11px] text-zinc-500">JPG, PNG, atau WEBP, maksimal 5 MB.</p>
                            {proofForm.errors.attachment_file && <p className="text-xs text-rose-600">{proofForm.errors.attachment_file}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="proof_note" className="text-xs font-medium">Catatan</Label>
                            <Input id="proof_note" maxLength={255} value={proofForm.data.note} onChange={(e) => proofForm.setData('note', e.target.value)} className="text-xs" />
                        </div>
                        <DialogFooter className="gap-2 pt-2">
                            <Button type="button" variant="outline" onClick={() => setProofRequest(null)} className="text-xs">Batal</Button>
                            <Button type="submit" disabled={proofForm.processing} className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs">
                                {proofForm.processing ? 'Menyimpan...' : 'Simpan & Konfirmasi'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 4: Riwayat perubahan status */}
            <Dialog open={!!historyRequest} onOpenChange={(open) => !open && setHistoryRequest(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base">Riwayat Status</DialogTitle>
                        <DialogDescription className="text-xs">{historyRequest?.employee?.name}, {historyRequest?.leave_type}, {formatDate(historyRequest?.start_date)}</DialogDescription>
                    </DialogHeader>
                    <ol className="space-y-3 border-l border-zinc-200 dark:border-zinc-800 pl-4">
                        {(historyRequest?.history || []).map((entry, index) => (
                            <li key={index} className="text-xs">
                                <div className="font-medium text-zinc-900 dark:text-zinc-100">{LEAVE_STATUS[entry.status]?.label || entry.status}</div>
                                <div className="text-zinc-500">{formatDateTime(entry.at)}, {entry.by}</div>
                                {entry.note && <div className="text-zinc-600 dark:text-zinc-400">{entry.note}</div>}
                            </li>
                        ))}
                    </ol>
                </DialogContent>
            </Dialog>

            {/* MODAL 5: In-App Document Preview Modal */}
            <UniversalDocumentViewer
                isOpen={!!previewFile}
                onClose={() => setPreviewFile(null)}
                fileUrl={previewFile?.url}
                fileName={previewFile?.name || 'Bukti Surat Dokter / Izin'}
            />
        </AppLayout>
    );
}
