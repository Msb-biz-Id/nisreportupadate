import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CheckCircle2, Clock, Edit2, Eye, FileSpreadsheet, FileText, Printer, Trash2, XCircle } from 'lucide-react';
import { SocialLink } from '@/Components/Hcm/SocialMediaFields';
import UniversalDocumentViewer from '@/Components/Hcm/UniversalDocumentViewer';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { SearchableSelect } from '@/Components/ui/searchable-select';
import { Textarea } from '@/Components/ui/textarea';
import { SOCIAL_PLATFORMS, socialAccounts } from '@/lib/socialMedia';
import { formatDate, toDateInput } from '@/lib/utils';

export const applicantStatusBadge = (status) => {
    switch (status) {
        case 'SUBMITTED':
            return (
                <Badge variant="outline" className="border-blue-300 text-blue-600 bg-blue-50/50 text-[10px]">
                    Berkas Masuk
                </Badge>
            );
        case 'SCREENING':
            return (
                <Badge className="bg-sky-500/10 text-sky-700 dark:text-sky-400 border border-sky-200 text-[10px]">
                    Review Berkas
                </Badge>
            );
        case 'INTERVIEW':
            return (
                <Badge className="bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-200 text-[10px]">
                    <Clock className="w-3 h-3 mr-1" /> Wawancara
                </Badge>
            );
        case 'ACCEPTED':
            return (
                <Badge className="bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 text-[10px] font-semibold">
                    <CheckCircle2 className="w-3 h-3 mr-1" /> Diterima
                </Badge>
            );
        case 'REJECTED':
            return (
                <Badge variant="outline" className="border-rose-300 text-rose-600 bg-rose-50/50 text-[10px]">
                    <XCircle className="w-3 h-3 mr-1" /> Ditolak
                </Badge>
            );
        default:
            return <Badge variant="outline" className="text-[10px]">{status}</Badge>;
    }
};

export const INTERVIEW_RESULTS = ['Disarankan Diterima', 'Dipertimbangkan', 'Ditolak'];

const toOptions = (values) => values.map((value) => ({ label: value, value }));
const dateText = (value) => (value ? formatDate(value, { month: 'long' }) : '');

function DetailGrid({ title, items }) {
    return (
        <section className="rounded-lg border border-zinc-200 p-3 dark:border-zinc-800">
            <h3 className="mb-2 font-semibold text-zinc-800 dark:text-zinc-200">{title}</h3>
            <dl className="grid grid-cols-2 gap-x-3 gap-y-2">
                {items.map(([label, value, wide]) => (
                    <div key={label} className={wide ? 'col-span-2' : ''}>
                        <dt className="text-[10px] text-zinc-500">{label}</dt>
                        <dd className="whitespace-pre-line break-words font-medium text-zinc-900 dark:text-zinc-100">{value || '-'}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

/** Berkas, biodata, dan rekap wawancara satu pelamar. Dipakai di Pipeline Pelamar dan Laporan Rekrutmen. */
export default function ApplicantDetailDialog({ applicant, onClose }) {
    const [previewDoc, setPreviewDoc] = useState(null);

    // Form Rekap Wawancara
    const interviewForm = useForm({
        interview_round: '',
        interviewer_name: '',
        interview_date: toDateInput(),
        interview_result: '',
        offering_status: 'Pending',
        interview_decision: 'Pending',
        daily_activity: '',
        salary_expectation: '',
        offering_notes: '',
    });
    const [editingInterview, setEditingInterview] = useState(null);

    const resetInterviewForm = () => {
        setEditingInterview(null);
        interviewForm.reset();
        interviewForm.setData({
            interview_round: '',
            interviewer_name: '',
            interview_date: toDateInput(),
            interview_result: '',
            offering_status: 'Pending',
            interview_decision: 'Pending',
        daily_activity: '',
            salary_expectation: '',
            offering_notes: '',
        });
    };

    const openEditInterview = (iv) => {
        setEditingInterview(iv);
        interviewForm.setData({
            interview_round: iv.interview_round || '',
            interviewer_name: iv.interviewer_name || '',
            interview_date: (iv.interview_date || '').slice(0, 10),
            interview_result: iv.interview_result || '',
            offering_status: iv.offering_status || 'Pending',
            interview_decision: iv.interview_decision || 'Pending',
            daily_activity: iv.daily_activity || '',
            salary_expectation: iv.salary_expectation ?? '',
            offering_notes: iv.offering_notes || '',
        });
    };

    const handleInterviewSubmit = (e) => {
        e.preventDefault();
        if (editingInterview) {
            interviewForm.put(
                route('hcm.recruitment.interviews.update', editingInterview.uuid || editingInterview.id),
                {
                    preserveScroll: true,
                    onSuccess: () => resetInterviewForm(),
                }
            );
        } else {
            interviewForm.post(
                route(
                    'hcm.recruitment.applicants.interviews.store',
                    applicant.applicant_code || applicant.id
                ),
                {
                    preserveScroll: true,
                    onSuccess: () => resetInterviewForm(),
                }
            );
        }
    };

    const handleDeleteInterview = (iv) => {
        if (!confirm('Hapus rekap wawancara ini?')) return;
        if (editingInterview?.id === iv.id || editingInterview?.uuid === iv.uuid) setEditingInterview(null);
        router.delete(route('hcm.recruitment.interviews.destroy', iv.uuid || iv.id), { preserveScroll: true });
    };

    return (
        <>
            <Dialog open onOpenChange={(open) => !open && onClose()}>
                <DialogContent className="sm:max-w-xl max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base font-bold text-indigo-600">
                            <FileText className="w-5 h-5" />
                            Dossier Berkas & Wawancara Pelamar
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            No. Registrasi: <strong className="font-mono">{applicant.applicant_code}</strong>
                        </DialogDescription>
                    </DialogHeader>

                    {applicant && (
                        <div className="space-y-4 pt-1 text-xs">
                            {/* Profile Header */}
                            <div className="flex items-center gap-3 p-3 rounded-xl border border-zinc-200 bg-zinc-50/50">
                                {applicant.photo_url ? (
                                    <img
                                        src={applicant.photo_url}
                                        alt={applicant.name}
                                        className="w-14 h-16 rounded-lg object-cover border border-zinc-300 shadow-xs shrink-0"
                                    />
                                ) : (
                                    <div className="w-14 h-16 rounded-lg bg-zinc-200 text-zinc-500 flex flex-col items-center justify-center text-[10px] font-medium shrink-0">
                                        No Foto
                                    </div>
                                )}
                                <div className="space-y-0.5 min-w-0">
                                    <div className="font-bold text-sm text-zinc-900 truncate">
                                        {applicant.name}
                                    </div>
                                    <div className="text-[11px] text-zinc-500 font-mono">
                                        {applicant.applicant_code} - {applicant.gender}
                                    </div>
                                    <div className="text-[11px] font-semibold text-emerald-600">
                                        Ekspektasi Gaji:{' '}
                                        {applicant.expected_salary
                                            ? `Rp ${Number(applicant.expected_salary).toLocaleString('id-ID')} / bln`
                                            : 'Tidak dicantumkan'}
                                    </div>
                                </div>
                            </div>

                            <DetailGrid
                                title="Data Pribadi"
                                items={[
                                    ['Posisi Dilamar', applicant.job_posting?.title || 'Umum'],
                                    ['Tgl Melamar', dateText(applicant.apply_date)],
                                    ['No. WhatsApp / HP', applicant.phone_number],
                                    ['Email', applicant.email],
                                    ['No. KTP / NIK', applicant.nik_ktp],
                                    ['Tempat, Tgl Lahir', [applicant.birth_place, dateText(applicant.birth_date)].filter(Boolean).join(', ')],
                                    ['Status Pernikahan', applicant.marital_status],
                                    ['Ukuran Seragam', applicant.shirt_size],
                                    ['Pendidikan', [applicant.education, applicant.major].filter(Boolean).join(' - ')],
                                    ['Siap Bekerja', dateText(applicant.available_start_date)],
                                    ['Pengalaman Kerja', applicant.experience_summary, true],
                                    ['Keahlian', applicant.skills, true],
                                ]}
                            />
                            {/* RT/RW pelamar ditulis di kolom Jalan, jadi tidak punya baris sendiri */}
                            <DetailGrid title="Alamat Domisili" items={(applicant.address_details || []).filter(([label]) => !['RT', 'RW'].includes(label))} />
                            <DetailGrid
                                title="Media Sosial"
                                items={SOCIAL_PLATFORMS.map(({ key, label }) => {
                                    const account = socialAccounts(applicant.social_media).find((a) => a.key === key);
                                    return [label, account && <SocialLink account={account} />];
                                })}
                            />
                            {(applicant.interview_date || applicant.rejection_reason || applicant.hcm_notes || applicant.interviewer_notes) && (
                                <DetailGrid
                                    title="Catatan Seleksi"
                                    items={[
                                        ['Jadwal Wawancara', applicant.interview_date && `${dateText(applicant.interview_date.slice(0, 10))}, ${applicant.interview_date.slice(11, 16)}`],
                                        ['Lokasi Wawancara', applicant.interview_location],
                                        ['Catatan HCM', [applicant.hcm_notes, applicant.interviewer_notes].filter(Boolean).join('\n'), true],
                                        ...(applicant.rejection_reason ? [['Alasan Ditolak', applicant.rejection_reason, true]] : []),
                                    ]}
                                />
                            )}

                            {/* Attachments */}
                            <div className="space-y-1.5">
                                <div className="font-semibold text-zinc-700">Berkas Dokumen:</div>
                                <div className="flex flex-wrap gap-2">
                                    {applicant.resume_file_url ? (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPreviewDoc({
                                                    url: applicant.resume_file_url,
                                                    name: `CV / Resume - ${applicant.name}`,
                                                })
                                            }
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 font-semibold hover:bg-indigo-100 text-xs transition"
                                        >
                                            <Eye className="w-3.5 h-3.5" />
                                            Lihat CV / Resume (In-App)
                                        </button>
                                    ) : (
                                        <span className="text-zinc-400 italic text-xs">CV tidak dilampirkan</span>
                                    )}

                                    {applicant.cover_letter_url && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPreviewDoc({
                                                    url: applicant.cover_letter_url,
                                                    name: `Surat Lamaran - ${applicant.name}`,
                                                })
                                            }
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-zinc-200 bg-zinc-50 text-zinc-700 font-semibold hover:bg-zinc-100 text-xs transition"
                                        >
                                            <Eye className="w-3.5 h-3.5" />
                                            Lihat Surat Lamaran
                                        </button>
                                    )}

                                    {/^https?:\/\//i.test(applicant.portfolio_file_url || '') && (
                                    <a href={applicant.portfolio_file_url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-100">
                                        <Eye className="w-3.5 h-3.5" />
                                        Buka Portofolio
                                    </a>
                                )}

                                    {applicant.ktp_file_url && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPreviewDoc({
                                                    url: applicant.ktp_file_url,
                                                    name: `KTP - ${applicant.name}`,
                                                })
                                            }
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-zinc-200 bg-zinc-50 text-zinc-700 font-semibold hover:bg-zinc-100 text-xs transition"
                                        >
                                            <Eye className="w-3.5 h-3.5" />
                                            Lihat KTP
                                        </button>
                                    )}
                                </div>
                            </div>

                            {/* Sesi Wawancara */}
                            <div className="space-y-2 pt-2 border-t border-zinc-200">
                                <div className="font-semibold text-zinc-800">Catatan & Sesi Wawancara:</div>
                                <div className="space-y-2">
                                    {(applicant.interviews || []).length > 0 ? (
                                        applicant.interviews.map((iv) => (
                                            <div key={iv.id} className="rounded-lg border border-zinc-200 p-2.5 text-xs bg-zinc-50/50">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="font-semibold text-zinc-800">
                                                        {iv.interview_round || 'Wawancara'}
                                                        {iv.interviewer_name ? ` - ${iv.interviewer_name}` : ''}
                                                    </span>
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-[10px] text-zinc-400">
                                                            {(iv.interview_date || '').slice(0, 10) || '-'}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={() => openEditInterview(iv)}
                                                            className="text-indigo-600 hover:text-indigo-800"
                                                        >
                                                            <Edit2 className="w-3.5 h-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteInterview(iv)}
                                                            className="text-rose-600 hover:text-rose-800"
                                                        >
                                                            <Trash2 className="w-3.5 h-3.5" />
                                                        </button>
                                                    </div>
                                                </div>
                                                <div className="mt-1 flex flex-wrap gap-1.5">
                                                    {iv.interview_result && (
                                                        <Badge className="text-[10px] bg-sky-500/10 text-sky-700">
                                                            {iv.interview_result}
                                                        </Badge>
                                                    )}
                                                    {iv.offering_status && (
                                                        <Badge className="text-[10px] bg-emerald-500/10 text-emerald-700">
                                                            {iv.offering_status}
                                                        </Badge>
                                                    )}
                                                </div>
                                                {iv.offering_notes && (
                                                    <p className="mt-1 text-zinc-600 text-[11px]">{iv.offering_notes}</p>
                                                )}
                                            </div>
                                        ))
                                    ) : (
                                        <p className="text-zinc-400 italic text-xs">Belum ada sesi wawancara yang dicatat.</p>
                                    )}
                                </div>

                                {/* Form Tambah / Edit Wawancara */}
                                <form
                                    onSubmit={handleInterviewSubmit}
                                    className={`rounded-lg border p-3 space-y-2 ${
                                        editingInterview ? 'border-indigo-300 bg-indigo-50/30' : 'border-dashed border-zinc-200'
                                    }`}
                                >
                                    <div className="text-xs font-semibold text-zinc-700">
                                        {editingInterview ? 'Edit Sesi Wawancara' : '+ Catat Sesi Wawancara Baru'}
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <Input
                                            value={interviewForm.data.interview_round}
                                            onChange={(e) => interviewForm.setData('interview_round', e.target.value)}
                                            placeholder="Tahap (HRD / User / Praktik Jahit)"
                                            className="h-8 text-xs"
                                        />
                                        <Input
                                            value={interviewForm.data.interviewer_name}
                                            onChange={(e) => interviewForm.setData('interviewer_name', e.target.value)}
                                            placeholder="Nama Pewawancara"
                                            className="h-8 text-xs"
                                        />
                                        <Input
                                            type="date"
                                            value={interviewForm.data.interview_date}
                                            onChange={(e) => interviewForm.setData('interview_date', e.target.value)}
                                            className="h-8 text-xs"
                                        />
                                        <SearchableSelect
                                            value={interviewForm.data.interview_result}
                                            onValueChange={(v) => interviewForm.setData('interview_result', v)}
                                            options={toOptions(INTERVIEW_RESULTS)}
                                            placeholder="Hasil Wawancara"
                                            className="text-xs"
                                        />
                                        <SearchableSelect
                                            value={interviewForm.data.offering_status}
                                            onValueChange={(v) => interviewForm.setData('offering_status', v)}
                                            options={[
                                                { label: 'Offering: Diterima (Join)', value: 'Diterima (Join)' },
                                                { label: 'Offering: Dipertimbangkan Kembali', value: 'Dipertimbangkan Kembali' },
                                                { label: 'Offering: Ditolak Pelamar', value: 'Ditolak Pelamar' },
                                                { label: 'Offering: Pending', value: 'Pending' },
                                            ]}
                                            placeholder="Status Offering"
                                            className="text-xs"
                                        />
                                        <SearchableSelect
                                            value={interviewForm.data.interview_decision}
                                            onValueChange={(v) => interviewForm.setData('interview_decision', v)}
                                            options={['Pending', 'Diterima', 'Ditolak'].map((value) => ({ label: `Keputusan: ${value}`, value }))}
                                            placeholder="Keputusan"
                                            className="text-xs"
                                        />
                                        <Input
                                            value={interviewForm.data.daily_activity}
                                            onChange={(e) => interviewForm.setData('daily_activity', e.target.value)}
                                            placeholder="Kegiatan Saat Ini"
                                            maxLength={100}
                                            className="h-8 text-xs"
                                        />
                                        <Input
                                            type="number"
                                            min="0"
                                            value={interviewForm.data.salary_expectation}
                                            onChange={(e) => interviewForm.setData('salary_expectation', e.target.value)}
                                            placeholder="Ekspektasi Gaji (Rp)"
                                            className="h-8 text-xs font-mono"
                                        />
                                    </div>
                                    <Textarea
                                        value={interviewForm.data.offering_notes}
                                        onChange={(e) => interviewForm.setData('offering_notes', e.target.value)}
                                        placeholder="Catatan hasil wawancara & offering..."
                                        rows={2}
                                        className="text-xs"
                                    />
                                    <div className="flex justify-end gap-2 pt-1">
                                        {editingInterview && (
                                            <Button type="button" variant="outline" size="sm" onClick={resetInterviewForm} className="text-xs">
                                                Batal
                                            </Button>
                                        )}
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={interviewForm.processing}
                                            className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs"
                                        >
                                            {editingInterview ? 'Perbarui Wawancara' : 'Simpan Wawancara'}
                                        </Button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    )}

                    <DialogFooter className="pt-2 gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                window.open(
                                    route('hcm.recruitment.applicants.pdf', applicant.applicant_code || applicant.id) +
                                        '?action=stream',
                                    '_blank'
                                )
                            }
                            className="text-xs gap-1.5"
                        >
                            <Printer className="w-3.5 h-3.5" /> Cetak Profil
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                window.location.href = route(
                                    'hcm.recruitment.applicants.excel',
                                    applicant.applicant_code || applicant.id
                                );
                            }}
                            className="text-xs gap-1.5 text-emerald-700 hover:text-emerald-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/30"
                        >
                            <FileSpreadsheet className="w-3.5 h-3.5" /> Unduh Excel
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => onClose()} className="text-xs">
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <UniversalDocumentViewer
                isOpen={!!previewDoc}
                onClose={() => setPreviewDoc(null)}
                fileUrl={previewDoc?.url}
                fileName={previewDoc?.name || 'Dokumen Pelamar'}
            />
        </>
    );
}
