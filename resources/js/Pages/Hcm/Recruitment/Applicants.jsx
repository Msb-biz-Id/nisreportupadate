import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, useMemo } from 'react';
import {
    Users,
    CheckCircle2,
    Clock,
    Briefcase,
    Eye,
    Rocket,
    Pencil,
    ShieldAlert,
    MessageCircle,
    RotateCcw,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { toDateInput } from '@/lib/utils';
import ApplicantDetailDialog, { applicantStatusBadge, INTERVIEW_RESULTS } from '@/Components/Hcm/ApplicantDetailDialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { TimePicker } from '@/Components/ui/time-picker';
import { Badge } from '@/Components/ui/badge';
import { Textarea } from '@/Components/ui/textarea';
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

/** Tahap seleksi, berurutan sesuai alur lamaran. */
const STAGES = [
    ['SUBMITTED', 'Berkas Masuk'],
    ['SCREENING', 'Review Berkas'],
    ['INTERVIEW', 'Wawancara'],
    ['ACCEPTED', 'Diterima'],
    ['REJECTED', 'Ditolak'],
];

const GOOD = 'bg-emerald-500/10 text-emerald-700 border-emerald-200';
const WARN = 'bg-amber-500/10 text-amber-700 border-amber-200';
const BAD = 'bg-rose-500/10 text-rose-700 border-rose-200';
const TONES = {
    'Disarankan Diterima': GOOD,
    'Diterima (Join)': GOOD,
    Diterima: GOOD,
    Hadir: GOOD,
    Dipertimbangkan: WARN,
    'Dipertimbangkan Kembali': WARN,
    Ditolak: BAD,
    'Ditolak Pelamar': BAD,
    'Tidak Hadir': BAD,
};

/** Data pelengkap; dimunculkan lewat Opsi Kolom. */
const HIDDEN_COLUMNS = {
    age: false,
    marital_status: false,
    education: false,
    last_experience: false,
    core_skills: false,
    daily_activity: false,
    expected_salary: false,
    offering_notes: false,
};

const latestInterview = (app) => app.interviews?.[0] || {};

const ageOf = (app) =>
    latestInterview(app).age || (app.birth_date ? Math.floor((new Date() - new Date(app.birth_date)) / 31557600000) : null);

/** Isi kolom status; diklik untuk mengubahnya. */
function StatusCell({ onClick, title = 'Klik untuk ubah status', children }) {
    return (
        <div className="text-center">
            <button type="button" onClick={onClick} title={title} className="rounded px-1.5 py-0.5 text-xs text-zinc-500 transition hover:bg-zinc-100 dark:hover:bg-zinc-800">
                {children}
            </button>
        </div>
    );
}

const toneBadge = (value) =>
    TONES[value] ? <Badge className={`text-[10px] ${TONES[value]}`}>{value}</Badge> : value || '-';

/** Kolom teks biasa. accessorFn membuatnya ikut tersalin ke Excel dan muncul di Opsi Kolom. */
const textColumn = (id, title, accessorFn, size, format = (value) => value) => ({
    id,
    accessorFn,
    size,
    minSize: size - 10,
    header: ({ column }) => <DataTableColumnHeader column={column} title={title} />,
    cell: ({ getValue }) => (
        <div className="line-clamp-2 text-xs text-zinc-600 dark:text-zinc-400" title={getValue() ? String(getValue()) : undefined}>
            {getValue() ? format(getValue()) : '-'}
        </div>
    ),
    meta: { title },
});

export default function ApplicantsIndex({
    applicants,
    filters = {},
    stageCounts = {},
    jobOptions = [],
    dropdowns = {},
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [jobFilter, setJobFilter] = useState(filters.job_id || 'all');
    const [blacklistFilter, setBlacklistFilter] = useState(filters.blacklist || 'all');

    const [selectedApplicant, setSelectedApplicant] = useState(null);
    const [isDetailModalOpen, setIsDetailModalOpen] = useState(false);
    const [isStatusModalOpen, setIsStatusModalOpen] = useState(false);
    const [isConvertModalOpen, setIsConvertModalOpen] = useState(false);

    // Form Status & Evaluasi Pelamar
    const statusForm = useForm({
        status: 'SUBMITTED',
        invitation_status: 'Belum Diundang',
        interview_result: '',
        onboarding_attendance: '',
        is_blacklisted: false,
        hcm_notes: '',
        interview_date: '',
        interview_location: '',
        rejection_reason: '',
    });

    // Form 1-Klik Konversi ke Karyawan
    const convertForm = useForm({
        employment_status: 'Trainee (Probation)',
        job_level: 'Staff',
        department: '',
        division: '',
        legal_entity: '',
        join_date: toDateInput(),
    });

    const handleFilterChange = (newSearch, newStatus, newJob, newBlacklist, page = 1, per_page = applicants.per_page) => {
        router.get(
            route('hcm.recruitment.applicants.index'),
            {
                search: newSearch,
                status: newStatus,
                job_id: newJob,
                blacklist: newBlacklist,
                page,
                per_page,
            },
            {
                preserveState: true,
                replace: true,
            }
        );
    };

    const handleResetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setJobFilter('all');
        setBlacklistFilter('all');
        router.get(route('hcm.recruitment.applicants.index'), {}, { preserveState: true });
    };

    const isFiltered =
        search !== '' || statusFilter !== 'all' || jobFilter !== 'all' || blacklistFilter !== 'all';

    const openDetailModal = (app) => {
        setSelectedApplicant(app);
        setIsDetailModalOpen(true);
    };

    const openStatusModal = (app) => {
        setSelectedApplicant(app);
        statusForm.clearErrors();
        statusForm.setData({
            status: app.status || 'SUBMITTED',
            invitation_status: app.invitation_status || 'Belum Diundang',
            interview_result: app.interview_result || '',
            onboarding_attendance: app.onboarding_attendance || '',
            is_blacklisted: Boolean(app.is_blacklisted),
            hcm_notes: app.hcm_notes || '',
            interview_date: app.interview_date ? app.interview_date.replace(' ', 'T').slice(0, 16) : '',
            interview_location: app.interview_location || '',
            rejection_reason: app.rejection_reason || '',
        });
        setIsStatusModalOpen(true);
    };

    const divisionsOf = (department) => dropdowns.department_division_map?.[department] || dropdowns.divisions || [];

    const openConvertModal = (app) => {
        setSelectedApplicant(app);
        const defaultTrainingStatus = dropdowns.employment_statuses?.find((s) => /trainee|probation|training/i.test(s)) || 'Trainee (Probation)';
        const posting = app.job_posting?.position;
        const department = dropdowns.departments?.includes(app.job_posting?.department) ? app.job_posting.department : '';
        convertForm.clearErrors();
        convertForm.setData({
            employment_status: defaultTrainingStatus,
            job_level: dropdowns.job_levels?.includes(posting) ? posting : 'Staff',
            department,
            // Lowongan lama mengisi jabatan dengan nama divisi; dipakai bila memang ada di departemennya.
            division: divisionsOf(department).includes(posting) ? posting : '',
            legal_entity: dropdowns.legal_entities?.[0] || '',
            join_date: toDateInput(),
        });
        setIsConvertModalOpen(true);
    };

    const handleStatusSubmit = (e) => {
        e.preventDefault();
        statusForm.patch(
            route('hcm.recruitment.applicants.update-status', selectedApplicant.applicant_code || selectedApplicant.id),
            {
                onSuccess: () => {
                    setIsStatusModalOpen(false);
                },
            }
        );
    };

    const handleConvertSubmit = (e) => {
        e.preventDefault();
        convertForm.post(
            route('hcm.recruitment.applicants.convert', selectedApplicant.applicant_code || selectedApplicant.id),
            {
                onSuccess: () => {
                    setIsConvertModalOpen(false);
                },
            }
        );
    };

    const getWaLink = (phone) => {
        if (!phone) return null;
        let clean = phone.replace(/[^0-9]/g, '');
        if (clean.startsWith('0')) clean = '62' + clean.slice(1);
        return `https://wa.me/${clean}`;
    };

    const columns = useMemo(
        () => [
            {
                accessorKey: 'apply_date',
                size: 120,
                minSize: 110,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Tgl Lamar" />,
                cell: ({ row }) => (
                    <span className="text-xs font-mono text-zinc-500 whitespace-nowrap">
                        {row.original.apply_date || row.original.created_at?.slice(0, 10) || '-'}
                    </span>
                ),
                meta: { title: 'Tgl Lamar' },
            },
            {
                accessorKey: 'name',
                size: 220,
                minSize: 200,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Nama Pelamar" />,
                cell: ({ row }) => {
                    const app = row.original;
                    return (
                        <div className="min-w-[160px]">
                            <div className="font-semibold text-xs text-zinc-900 dark:text-zinc-100">
                                {app.name}
                            </div>
                            <div className="text-[10px] text-zinc-400 font-mono">
                                {app.applicant_code}
                            </div>
                        </div>
                    );
                },
                meta: { title: 'Nama Pelamar' },
            },
            {
                accessorKey: 'phone_number',
                size: 160,
                minSize: 150,
                header: ({ column }) => <DataTableColumnHeader column={column} title="No HP / WA" />,
                cell: ({ row }) => {
                    const app = row.original;
                    return (
                        <div className="flex items-center gap-1.5 whitespace-nowrap">
                            <span className="font-mono text-xs text-zinc-700 dark:text-zinc-300">
                                {app.phone_number || '-'}
                            </span>
                            {app.phone_number && (
                                <a
                                    href={getWaLink(app.phone_number)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="p-1 rounded bg-emerald-50 text-emerald-600 hover:bg-emerald-100"
                                    title="Chat WhatsApp langsung"
                                >
                                    <MessageCircle className="w-3 h-3" />
                                </a>
                            )}
                        </div>
                    );
                },
                meta: { title: 'No HP / WA' },
            },
            {
                id: 'job_title',
                accessorFn: (app) => app.job_posting?.title || 'Umum',
                size: 170,
                minSize: 150,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Posisi Dilamar" />,
                cell: ({ getValue }) => <div className="line-clamp-2 text-xs text-zinc-700 dark:text-zinc-300">{getValue()}</div>,
                meta: { title: 'Posisi Dilamar' },
            },
            textColumn('age', 'Umur', ageOf, 90, (value) => `${value} Thn`),
            textColumn('marital_status', 'Status Nikah', (app) => latestInterview(app).marital_status || app.marital_status, 120),
            textColumn('education', 'Pendidikan', (app) => latestInterview(app).education || app.education, 130),
            textColumn('last_experience', 'Pengalaman Terakhir', (app) => latestInterview(app).last_experience || app.experience_summary, 180),
            textColumn('core_skills', 'Skill Utama', (app) => latestInterview(app).core_skills || app.skills, 170),
            textColumn('daily_activity', 'Kegiatan Saat Ini', (app) => latestInterview(app).daily_activity, 160),
            textColumn('expected_salary', 'Ekspektasi Gaji', (app) => app.expected_salary, 140, (value) => `Rp ${Number(value).toLocaleString('id-ID')}`),
            {
                id: 'status',
                accessorFn: (app) => STAGES.find(([key]) => key === app.status)?.[1] || app.status,
                size: 130,
                minSize: 120,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Tahap" className="justify-center" />,
                cell: ({ row }) => (
                    <StatusCell onClick={() => openStatusModal(row.original)}>{applicantStatusBadge(row.original.status)}</StatusCell>
                ),
                meta: { title: 'Tahap' },
            },
            {
                id: 'invitation_status',
                accessorFn: (app) => app.invitation_status || 'Belum Diundang',
                size: 140,
                minSize: 130,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Undangan" className="justify-center" />,
                cell: ({ row, getValue }) => (
                    <StatusCell onClick={() => openStatusModal(row.original)}>
                        <Badge variant="outline" className="text-[10px]">{getValue()}</Badge>
                        {row.original.interview_date && (
                            <span className="mt-0.5 block whitespace-nowrap font-mono text-[10px]">{row.original.interview_date.slice(0, 16)}</span>
                        )}
                    </StatusCell>
                ),
                meta: { title: 'Undangan' },
            },
            {
                accessorKey: 'interview_result',
                size: 150,
                minSize: 140,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Hasil Wawancara" className="justify-center" />,
                cell: ({ row, getValue }) => <StatusCell onClick={() => openStatusModal(row.original)}>{toneBadge(getValue())}</StatusCell>,
                meta: { title: 'Hasil Wawancara' },
            },
            ...[
                ['interview_decision', 'Keputusan', 120],
                ['offering_status', 'Offering', 160],
            ].map(([key, title, size]) => ({
                id: key,
                accessorFn: (app) => latestInterview(app)[key],
                size,
                minSize: size - 10,
                header: ({ column }) => <DataTableColumnHeader column={column} title={title} className="justify-center" />,
                cell: ({ row, getValue }) => (
                    <StatusCell onClick={() => openDetailModal(row.original)} title="Klik untuk isi lewat catatan wawancara">{toneBadge(getValue())}</StatusCell>
                ),
                meta: { title },
            })),
            {
                accessorKey: 'onboarding_attendance',
                size: 130,
                minSize: 120,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Kehadiran Kerja" className="justify-center" />,
                cell: ({ row, getValue }) => <StatusCell onClick={() => openStatusModal(row.original)}>{toneBadge(getValue())}</StatusCell>,
                meta: { title: 'Kehadiran Kerja' },
            },
            {
                id: 'is_blacklisted',
                accessorFn: (app) => (app.is_blacklisted ? 'Ya' : 'Tidak'),
                size: 110,
                minSize: 100,
                header: ({ column }) => <DataTableColumnHeader column={column} title="Blacklist" className="justify-center" />,
                cell: ({ row }) => (
                    <StatusCell onClick={() => openStatusModal(row.original)}>
                        {row.original.is_blacklisted ? (
                            <Badge className="bg-rose-600 text-white font-bold text-[10px] gap-1 shadow-xs">
                                <ShieldAlert className="w-3 h-3" />
                                Blacklist
                            </Badge>
                        ) : (
                            'Tidak'
                        )}
                    </StatusCell>
                ),
                meta: { title: 'Blacklist' },
            },
            textColumn('hcm_notes', 'Catatan HCM', (app) => app.hcm_notes || app.rejection_reason, 200),
            textColumn('offering_notes', 'Catatan Wawancara', (app) => latestInterview(app).offering_notes, 200),
            {
                id: 'actions',
                size: 100,
                minSize: 90,
                pinned: 'right',
                header: () => <div className="text-center text-xs font-semibold">Aksi</div>,
                cell: ({ row }) => {
                    const app = row.original;
                    return (
                        <div className="flex items-center justify-center gap-1">
                            <Button
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7 text-zinc-500 hover:text-indigo-600"
                                onClick={() => openDetailModal(app)}
                                title="Detail Berkas & Wawancara"
                            >
                                <Eye className="w-3.5 h-3.5" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7 text-zinc-500 hover:text-indigo-600"
                                onClick={() => openStatusModal(app)}
                                title="Ubah Status"
                            >
                                <Pencil className="w-3.5 h-3.5" />
                            </Button>
                            {app.converted_employee ? (
                                <Link
                                    href={route(
                                        'hcm.employees.show',
                                        app.converted_employee.employee_code || app.converted_employee.id
                                    )}
                                    className="p-1 rounded text-purple-600 hover:bg-purple-50"
                                    title={`Lihat Karyawan: ${app.converted_employee.employee_code}`}
                                >
                                    <CheckCircle2 className="w-4 h-4" />
                                </Link>
                            ) : (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7 text-indigo-600 hover:text-indigo-700 hover:bg-indigo-50"
                                    onClick={() => openConvertModal(app)}
                                    title="1-Klik Konversi Karyawan"
                                >
                                    <Rocket className="w-3.5 h-3.5" />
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
            title="Pipeline Pelamar"
            header={
                <div className="flex items-center gap-2 min-w-0">
                    <Users className="h-4 w-4 text-indigo-600 shrink-0" />
                    <span className="text-sm font-semibold truncate text-zinc-900 dark:text-zinc-100">
                        Pipeline Pelamar
                    </span>
                </div>
            }
        >
            <Head title="Pipeline Pelamar - HCM" />

            <div className="space-y-4">
                {/* Action Row */}
                <div className="flex items-center justify-end">
                    <Link
                        href={route('hcm.recruitment.jobs.index')}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-zinc-200 dark:border-zinc-800 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 shadow-xs transition"
                    >
                        <Briefcase className="w-3.5 h-3.5 text-indigo-600" />
                        Master Loker & Link Publik
                    </Link>
                </div>

                <div className="flex items-center gap-1.5 overflow-x-auto pb-1" role="group" aria-label="Tahap seleksi">
                    {[['all', 'Semua'], ...STAGES].map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={statusFilter === key}
                            onClick={() => {
                                setStatusFilter(key);
                                handleFilterChange(search, key, jobFilter, blacklistFilter, 1);
                            }}
                            className={`inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition-colors ${
                                statusFilter === key
                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                                    : 'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800'
                            }`}
                        >
                            {label}
                            <span className={stageCounts[key] ? 'font-bold text-zinc-900 dark:text-zinc-100' : 'text-zinc-400'}>{stageCounts[key] || 0}</span>
                        </button>
                    ))}
                </div>

                <DataTable
                    columns={columns}
                    initialColumnVisibility={HIDDEN_COLUMNS}
                    data={applicants.data || []}
                    serverPagination={applicants}
                    onServerPageChange={(page) => handleFilterChange(search, statusFilter, jobFilter, blacklistFilter, page)}
                    onServerPerPageChange={(per_page) => handleFilterChange(search, statusFilter, jobFilter, blacklistFilter, 1, per_page)}
                    onServerSearchChange={(val) => {
                        setSearch(val);
                        handleFilterChange(val, statusFilter, jobFilter, blacklistFilter, 1);
                    }}
                    searchValue={search}
                    searchPlaceholder="Cari nama, kode registrasi, no. WhatsApp..."
                    exportFileName="Pelamar"
                    filterSlot={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="min-w-[190px] w-auto">
                                <SearchableSelect
                                    value={jobFilter}
                                    onValueChange={(val) => {
                                        setJobFilter(val);
                                        handleFilterChange(search, statusFilter, val, blacklistFilter, 1);
                                    }}
                                    options={[
                                        { label: 'Semua Lowongan Kerja', value: 'all' },
                                        ...jobOptions.map((j) => ({
                                            label: `${j.title} (${j.department})`,
                                            value: j.slug,
                                        })),
                                    ]}
                                    placeholder="Pilih Loker"
                                    className="text-xs h-8"
                                />
                            </div>

                            <div className="min-w-[150px] w-auto">
                                <SearchableSelect
                                    value={blacklistFilter}
                                    onValueChange={(val) => {
                                        setBlacklistFilter(val);
                                        handleFilterChange(search, statusFilter, jobFilter, val, 1);
                                    }}
                                    options={[
                                        { label: 'Semua Pelamar', value: 'all' },
                                        { label: 'Bukan Blacklist', value: 'no' },
                                        { label: '⚠️ Masuk Blacklist', value: 'yes' },
                                    ]}
                                    placeholder="Filter Blacklist"
                                    className="text-xs h-8"
                                />
                            </div>

                            {isFiltered && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleResetFilters}
                                    className="h-8 text-xs text-zinc-500 hover:text-zinc-900 gap-1 px-2"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" />
                                    Reset
                                </Button>
                            )}
                        </div>
                    }
                />
            </div>

            {selectedApplicant && isDetailModalOpen && (
                <ApplicantDetailDialog
                    applicant={(applicants.data || []).find((a) => a.id === selectedApplicant.id) || selectedApplicant}
                    onClose={() => setIsDetailModalOpen(false)}
                />
            )}

            {/* MODAL 2: Ubah Status & Blacklist */}
            <Dialog open={isStatusModalOpen} onOpenChange={setIsStatusModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base font-bold text-indigo-600">
                            <Clock className="w-5 h-5" />
                            Tahapan Seleksi & Evaluasi Pelamar
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Pelamar: <strong>{selectedApplicant?.name}</strong> ({selectedApplicant?.applicant_code})
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleStatusSubmit} className="space-y-3 pt-1">
                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Tahapan Seleksi *</Label>
                            <SearchableSelect
                                value={statusForm.data.status}
                                onValueChange={(val) => statusForm.setData('status', val)}
                                options={[
                                    { label: 'Berkas Masuk (Submitted)', value: 'SUBMITTED' },
                                    { label: 'Review Berkas (Screening)', value: 'SCREENING' },
                                    { label: 'Panggilan Wawancara (Interview)', value: 'INTERVIEW' },
                                    { label: 'Diterima Bekerja (Accepted)', value: 'ACCEPTED' },
                                    { label: 'Ditolak / Belum Sesuai (Rejected)', value: 'REJECTED' },
                                ]}
                                placeholder="Pilih status"
                                className="text-xs"
                            />
                            {statusForm.errors.status && <p className="text-[11px] text-rose-500">{statusForm.errors.status}</p>}
                            {statusForm.data.status === 'ACCEPTED' && !selectedApplicant?.converted_employee && (
                                <p className="text-[11px] text-zinc-500">Pelamar otomatis menjadi karyawan setelah disimpan.</p>
                            )}
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Status Undangan</Label>
                                <SearchableSelect
                                    value={statusForm.data.invitation_status}
                                    onValueChange={(val) => statusForm.setData('invitation_status', val)}
                                    options={[
                                        { label: 'Belum Diundang', value: 'Belum Diundang' },
                                        { label: 'Diundang', value: 'Diundang' },
                                        { label: 'Hadir Interview', value: 'Hadir Interview' },
                                        { label: 'Tidak Diundang', value: 'Tidak Diundang' },
                                    ]}
                                    placeholder="Pilih status undangan"
                                    className="text-xs"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Hasil Interview</Label>
                                <SearchableSelect
                                    value={statusForm.data.interview_result}
                                    onValueChange={(val) => statusForm.setData('interview_result', val)}
                                    options={[
                                        { label: '- (Belum ada)', value: '' },
                                        ...INTERVIEW_RESULTS.map((value) => ({ label: value, value })),
                                    ]}
                                    placeholder="Pilih hasil interview"
                                    className="text-xs"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Status Kehadiran Kerja</Label>
                                <SearchableSelect
                                    value={statusForm.data.onboarding_attendance}
                                    onValueChange={(val) => statusForm.setData('onboarding_attendance', val)}
                                    options={[
                                        { label: '- (Belum ada)', value: '' },
                                        { label: 'Hadir', value: 'Hadir' },
                                        { label: 'Tidak Hadir', value: 'Tidak Hadir' },
                                    ]}
                                    placeholder="Pilih kehadiran"
                                    className="text-xs"
                                />
                            </div>

                            <div className="space-y-1 flex flex-col justify-end">
                                <Label className="text-xs font-semibold">Status Blacklist</Label>
                                <button
                                    type="button"
                                    onClick={() => statusForm.setData('is_blacklisted', !statusForm.data.is_blacklisted)}
                                    className={`h-8 rounded-md border px-3 text-xs text-left transition font-semibold ${
                                        statusForm.data.is_blacklisted
                                            ? 'border-rose-300 bg-rose-50 text-rose-700'
                                            : 'border-zinc-200 bg-white text-zinc-600'
                                    }`}
                                >
                                    {statusForm.data.is_blacklisted ? '⚠️ Masuk Blacklist' : 'Bukan Blacklist'}
                                </button>
                            </div>
                        </div>

                        {(statusForm.data.status === 'INTERVIEW' || statusForm.data.invitation_status === 'Diundang' || statusForm.data.interview_date) && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label className="text-xs font-semibold">Jadwal Wawancara</Label>
                                    <div className="flex gap-2">
                                        <Input
                                            type="date"
                                            aria-label="Tanggal wawancara"
                                            value={statusForm.data.interview_date.slice(0, 10)}
                                            onChange={(e) => statusForm.setData('interview_date', e.target.value && `${e.target.value}T${statusForm.data.interview_date.slice(11) || '09:00'}`)}
                                            className="h-9 min-w-0 text-xs"
                                        />
                                        <TimePicker
                                            aria-label="Jam wawancara"
                                            value={statusForm.data.interview_date.slice(11)}
                                            onChange={(time) => statusForm.setData('interview_date', `${statusForm.data.interview_date.slice(0, 10)}T${time}`)}
                                            disabled={!statusForm.data.interview_date}
                                            defaultHour="09"
                                            className="h-9 w-24 shrink-0"
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs font-semibold">Lokasi Wawancara</Label>
                                    <Input
                                        value={statusForm.data.interview_location}
                                        onChange={(e) => statusForm.setData('interview_location', e.target.value)}
                                        placeholder="Contoh: Ruang Meeting HCM"
                                        maxLength={200}
                                        className="h-9 text-xs"
                                    />
                                </div>
                            </div>
                        )}

                        {statusForm.data.status === 'REJECTED' && (
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Alasan Ditolak</Label>
                                <Input value={statusForm.data.rejection_reason} onChange={(e) => statusForm.setData('rejection_reason', e.target.value)} className="h-9 text-xs" />
                            </div>
                        )}

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Catatan Rekam Jejak HCM / Alasan</Label>
                            <Textarea
                                value={statusForm.data.hcm_notes}
                                onChange={(e) => statusForm.setData('hcm_notes', e.target.value)}
                                placeholder="Contoh: Dipanggil kerja/onboarding tapi tidak hadir..."
                                rows={2}
                                className="text-xs"
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsStatusModalOpen(false)}
                                disabled={statusForm.processing}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={statusForm.processing}
                                className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs"
                            >
                                {statusForm.processing ? 'Menyimpan...' : 'Simpan Status'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 3: 1-Klik Konversi Pelamar ke Karyawan Baru */}
            <Dialog open={isConvertModalOpen} onOpenChange={setIsConvertModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base font-bold text-indigo-600">
                            <Rocket className="w-5 h-5" />
                            1-Klik Konversi Jadi Karyawan Baru
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Pelamar: <strong>{selectedApplicant?.name}</strong> akan otomatis diterbitkan NIK & data master karyawan.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleConvertSubmit} className="space-y-3 pt-1">
                        {convertForm.errors.status && <p className="rounded-md bg-rose-50 p-2 text-xs text-rose-700">{convertForm.errors.status}</p>}
                        <div className="p-2.5 rounded-lg border border-indigo-200 bg-indigo-50/50 text-xs text-indigo-900 leading-relaxed">
                            💡 Data biodata, kontak, alamat, media sosial, dan foto pelamar akan disalin ke Master Karyawan. Kuota loker otomatis bertambah 1.
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Status Ketenagakerjaan Awal *</Label>
                            <SearchableSelect
                                value={convertForm.data.employment_status}
                                onValueChange={(val) => convertForm.setData('employment_status', val)}
                                options={(dropdowns.employment_statuses || ['Probation', 'Kontrak (PKWT)', 'Tetap (PKWTT)', 'Magang']).map(
                                    (s) => ({ label: s, value: s })
                                )}
                                placeholder="Pilih status"
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Jenjang Jabatan (Job Level) *</Label>
                        
                            <SearchableSelect
                                value={convertForm.data.job_level}
                                onValueChange={(val) => convertForm.setData('job_level', val)}
                                options={(dropdowns.job_levels || ['Staff', 'Operator', 'Trainee', 'Leader', 'Supervisor']).map((lvl) => ({
                                    label: lvl,
                                    value: lvl,
                                }))}
                                placeholder="Pilih jenjang"
                                className="text-xs"
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Departemen *</Label>
                                <SearchableSelect
                                    value={convertForm.data.department}
                                    onValueChange={(val) => convertForm.setData((current) => ({ ...current, department: val, division: '' }))}
                                    options={(dropdowns.departments || ['Produksi', 'Marketing', 'HCM']).map((d) => ({
                                        label: d,
                                        value: d,
                                    }))}
                                    placeholder="Pilih departemen"
                                    className="text-xs"
                                />
                                {convertForm.errors.department && <p className="text-[11px] text-rose-500">{convertForm.errors.department}</p>}
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Divisi Kerja *</Label>
                                <SearchableSelect
                                    value={convertForm.data.division}
                                    onValueChange={(val) => convertForm.setData('division', val)}
                                    options={divisionsOf(convertForm.data.department).map((d) => ({ label: d, value: d }))}
                                    placeholder="Pilih divisi"
                                    className="text-xs"
                                />
                            </div>
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Badan Usaha</Label>
                            <SearchableSelect
                                value={convertForm.data.legal_entity}
                                onValueChange={(val) => convertForm.setData('legal_entity', val)}
                                options={(dropdowns.legal_entities || []).map((cv) => ({ label: cv, value: cv }))}
                                placeholder="Pilih badan usaha"
                                className="text-xs"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Tanggal Mulai Bekerja (Join Date) *</Label>
                            <Input
                                type="date"
                                value={convertForm.data.join_date}
                                onChange={(e) => convertForm.setData('join_date', e.target.value)}
                                className="h-8 text-xs font-mono"
                                required
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsConvertModalOpen(false)}
                                disabled={convertForm.processing}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={convertForm.processing || !convertForm.data.department || !convertForm.data.division}
                                className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs gap-1.5 font-semibold"
                            >
                                <Rocket className="w-3.5 h-3.5" />
                                {convertForm.processing ? 'Mengonversi...' : 'Konfirmasi & Terbitkan Karyawan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

        </AppLayout>
    );
}
