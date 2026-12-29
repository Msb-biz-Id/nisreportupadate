import React, { useState, useMemo } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Badge } from '@/Components/ui/badge';
import { countedHours, estimateAmount, HOLIDAY, hoursText, WORKDAY } from '@/lib/overtime';
import CompanyProfilesTab from '@/Components/Hcm/CompanyProfilesTab';
import {
    Building2,
    Clock,
    UtensilsCrossed,
    SlidersHorizontal,
    UploadCloud,
    Trash2,
    Eye,
    Save,
    Calculator,
    Info,
    Mail,
    FileText,
    Calendar,
    PenTool,
    Stamp,
} from 'lucide-react';

const SETTING_TABS = [
    { value: 'profile', label: 'Profil Umum HCM', icon: Building2 },
    { value: 'companies', label: 'Data Perusahaan (CV/PT)', icon: Stamp },
    { value: 'overtime', label: 'Biaya Lembur Dinamis', icon: Clock },
    { value: 'meal', label: 'Aturan Uang Makan', icon: UtensilsCrossed },
    { value: 'payroll', label: 'Distribusi Slip & Email BRI', icon: Mail },
];

export default function HcmSettingsIndex({ profile = {}, overtime = {}, meal_allowance = {}, payroll = {}, companies = [] }) {
    const [activeTab, setActiveTab] = useState('profile');
    const [logoPreview, setLogoPreview] = useState(profile.logo_url || null);
    const [signaturePreview, setSignaturePreview] = useState(profile.signature_url || null);
    const [stampPreview, setStampPreview] = useState(profile.stamp_url || null);

    // Form 1: Profil Divisi, Instansi, Kop Dokumen & Penandatangan Otomatis
    const profileForm = useForm({
        company_name: profile.company_name || '',
        division_name: profile.division_name || 'Divisi Human Capital Management',
        company_tagline: profile.company_tagline || '',
        company_address: profile.company_address || '',
        company_city: profile.company_city || 'Klaten',
        company_email: profile.company_email || '',
        company_phone: profile.company_phone || '',
        company_website: profile.company_website || '',
        company_socials: profile.company_socials || '',
        kop_header_line1: profile.kop_header_line1 || '',
        kop_header_line2: profile.kop_header_line2 || '',
        document_footer_text: profile.document_footer_text || '',
        document_footer_disclaimer: profile.document_footer_disclaimer || '',

        // Penandatangan Otomatis & TTD Digital
        signer_name: profile.signer_name || 'Ahmad Fauzi, S.Psi., CHRP',
        signer_role: profile.signer_role || 'Head of Human Capital Management',
        signer_nik: profile.signer_nik || 'HCM-2021-001',
        show_signature_on_pdf: profile.show_signature_on_pdf ?? true,
        show_stamp_on_pdf: profile.show_stamp_on_pdf ?? true,

        logo: null,
        remove_logo: false,
        signature: null,
        remove_signature: false,
        stamp: null,
        remove_stamp: false,
    });

    // Form 2: Biaya Lembur Dinamis
    const overtimeForm = useForm({
        weekday_hourly_rate: overtime.weekday_hourly_rate ?? 10000,
        weekday_first_half_rate: overtime.weekday_first_half_rate ?? 5000,
        weekend_hourly_rate: overtime.weekend_hourly_rate ?? 15000,
        weekend_first_half_rate: overtime.weekend_first_half_rate ?? 10000,
        block_minutes: overtime.block_minutes ?? 30,
    });

    // Form 3: Uang Makan & Payroll Cut-off
    const mealForm = useForm({
        monthly_rate: meal_allowance.monthly_rate ?? 250000,
        alpha_deduction_rate: meal_allowance.alpha_deduction_rate ?? 25000,
        half_day_deduction_rate: meal_allowance.half_day_deduction_rate ?? 12500,
        max_late_tolerance: meal_allowance.max_late_tolerance ?? 3,
        max_permit_bonus_limit: meal_allowance.max_permit_bonus_limit ?? 2,
        leave_proof_days: meal_allowance.leave_proof_days ?? 3,
        cutoff_day: payroll.cutoff_day ?? 25,
    });

    // Form 4: Distribusi Slip & Notifikasi Email Otomatis (Delay Setor Bank BRI)
    const payrollForm = useForm({
        auto_send_slip_email: Boolean(payroll.auto_send_slip_email),
        slip_email_delay_minutes: payroll.slip_email_delay_minutes ?? 60,
        send_salary_slip_email: payroll.send_salary_slip_email ?? true,
        send_meal_slip_email: payroll.send_meal_slip_email ?? true,
        send_overtime_slip_email: payroll.send_overtime_slip_email ?? true,
    });

    // Interactive Simulator State for Overtime
    const [simMinutes, setSimMinutes] = useState(100);
    const [simIsWeekend, setSimIsWeekend] = useState(false);
    const simBlock = Number(overtimeForm.data.block_minutes);
    const simHours = countedHours(simMinutes / 60, simBlock);
    const simType = simIsWeekend ? HOLIDAY : WORKDAY;
    const calculatedSimAmount = estimateAmount(simHours, simType, overtimeForm.data);

    const handleLogoChange = (e) => {
        const file = e.target.files[0];
        if (file) {
            profileForm.setData((prev) => ({
                ...prev,
                logo: file,
                remove_logo: false,
            }));
            const reader = new FileReader();
            reader.onloadend = () => {
                setLogoPreview(reader.result);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleRemoveLogo = () => {
        profileForm.setData((prev) => ({
            ...prev,
            logo: null,
            remove_logo: true,
        }));
        setLogoPreview(null);
    };

    const handleSignatureChange = (e) => {
        const file = e.target.files[0];
        if (file) {
            profileForm.setData((prev) => ({
                ...prev,
                signature: file,
                remove_signature: false,
            }));
            const reader = new FileReader();
            reader.onloadend = () => {
                setSignaturePreview(reader.result);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleRemoveSignature = () => {
        profileForm.setData((prev) => ({
            ...prev,
            signature: null,
            remove_signature: true,
        }));
        setSignaturePreview(null);
    };

    const handleStampChange = (e) => {
        const file = e.target.files[0];
        if (file) {
            profileForm.setData((prev) => ({
                ...prev,
                stamp: file,
                remove_stamp: false,
            }));
            const reader = new FileReader();
            reader.onloadend = () => {
                setStampPreview(reader.result);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleRemoveStamp = () => {
        profileForm.setData((prev) => ({
            ...prev,
            stamp: null,
            remove_stamp: true,
        }));
        setStampPreview(null);
    };

    const submitProfile = (e) => {
        e.preventDefault();
        profileForm.post(route('hcm.settings.profile.update'), {
            forceFormData: true,
            preserveScroll: true,
            // Berkas yang sudah terkirim tidak ikut terunggah lagi pada simpan berikutnya.
            onSuccess: () => profileForm.setData((prev) => ({ ...prev, logo: null, signature: null, stamp: null, remove_logo: false, remove_signature: false, remove_stamp: false })),
        });
    };

    const submitOvertime = (e) => {
        e.preventDefault();
        overtimeForm.post(route('hcm.settings.overtime.update'), {
            preserveScroll: true,
        });
    };

    const submitMeal = (e) => {
        e.preventDefault();
        mealForm.post(route('hcm.settings.meal-allowance.update'), {
            preserveScroll: true,
        });
    };

    const submitPayroll = (e) => {
        e.preventDefault();
        payrollForm.post(route('hcm.settings.payroll.update'), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout
            title="Pengaturan HCM"
            header={
                <div className="flex items-center gap-2 min-w-0">
                    <SlidersHorizontal className="h-4 w-4 text-indigo-600 shrink-0" />
                    <span className="text-sm font-semibold truncate text-zinc-900 dark:text-zinc-100">
                        Pengaturan HCM
                    </span>
                </div>
            }
        >
            <Head title="Pengaturan HCM - NISGroup" />

            <div className="space-y-6">
                {/* Header Action Row */}
                <div className="flex items-center justify-end">
                    <Link
                        href={route('hcm.dashboard.index')}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-zinc-700 bg-white border border-zinc-300 rounded-lg hover:bg-zinc-50 dark:bg-zinc-800 dark:text-zinc-200 dark:border-zinc-700 dark:hover:bg-zinc-750 transition"
                    >
                        Ke Dashboard HCM
                    </Link>
                </div>

                <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <nav className="grid shrink-0 gap-1 lg:sticky lg:top-20 lg:w-56" aria-label="Menu pengaturan HCM">
                    {SETTING_TABS.map(({ value, label, icon: Icon }) => (
                        <button
                            key={value}
                            type="button"
                            aria-current={activeTab === value ? 'page' : undefined}
                            onClick={() => setActiveTab(value)}
                            className={`flex items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm font-medium transition ${
                                activeTab === value
                                    ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-400'
                                    : 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200'
                            }`}
                        >
                            <Icon className="h-4 w-4 shrink-0" />
                            {label}
                        </button>
                    ))}
                </nav>

                <div className="min-w-0 flex-1">
                {activeTab === 'companies' && <CompanyProfilesTab companies={companies} />}

                {/* TAB 1: PROFIL DIVISI, INSTANSI, PENANDATANGAN OTOMATIS & KOP SURAT BAKU */}
                {activeTab === 'profile' && (
                    <div className="grid grid-cols-1 xl:grid-cols-12 gap-6">
                        <div className="xl:col-span-7 space-y-6">
                            <form onSubmit={submitProfile} className="space-y-6">
                                {/* CARD 1: IDENTITAS DIVISI HCM & PERUSAHAAN */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base flex items-center gap-2">
                                            <Building2 className="h-4 w-4 text-red-600" />
                                            Profil Divisi HCM & Identitas Entitas
                                        </CardTitle>
                                        <CardDescription>
                                            Identitas resmi divisi kepegawaian dan perusahaan yang dicantumkan pada kop surat, formulir, dan berkas administrasi legal.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="division_name">Nama Divisi Kepegawaian (HCM) *</Label>
                                                <Input
                                                    id="division_name"
                                                    value={profileForm.data.division_name}
                                                    onChange={(e) => profileForm.setData('division_name', e.target.value)}
                                                    placeholder="Contoh: Divisi Human Capital Management"
                                                    required
                                                />
                                                {profileForm.errors.division_name && (
                                                    <p className="text-xs text-red-500">{profileForm.errors.division_name}</p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="company_name">Nama Perusahaan / Holding Legal *</Label>
                                                <Input
                                                    id="company_name"
                                                    value={profileForm.data.company_name}
                                                    onChange={(e) => profileForm.setData('company_name', e.target.value)}
                                                    placeholder="Contoh: NIS Group / PT Natural Indah Sukses"
                                                    required
                                                />
                                                {profileForm.errors.company_name && (
                                                    <p className="text-xs text-red-500">{profileForm.errors.company_name}</p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="company_tagline">Tagline / Sub-Identitas</Label>
                                                <Input
                                                    id="company_tagline"
                                                    value={profileForm.data.company_tagline}
                                                    onChange={(e) => profileForm.setData('company_tagline', e.target.value)}
                                                    placeholder="Contoh: People, Culture & Organizational Development"
                                                />
                                            </div>

                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="company_address">Alamat Lengkap Kantor / Pabrik *</Label>
                                                <Textarea
                                                    id="company_address"
                                                    rows={2}
                                                    value={profileForm.data.company_address}
                                                    onChange={(e) => profileForm.setData('company_address', e.target.value)}
                                                    placeholder="Jl. Raya Utama Kawasan Industri, RT/RW, Kecamatan, Kabupaten/Kota"
                                                    required
                                                />
                                                {profileForm.errors.company_address && (
                                                    <p className="text-xs text-red-500">{profileForm.errors.company_address}</p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="company_city">Kota Domisili Surat</Label>
                                                <Input
                                                    id="company_city"
                                                    value={profileForm.data.company_city}
                                                    onChange={(e) => profileForm.setData('company_city', e.target.value)}
                                                    placeholder="Contoh: Klaten"
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="company_phone">No. Telepon / Hotline HRD</Label>
                                                <Input
                                                    id="company_phone"
                                                    value={profileForm.data.company_phone}
                                                    onChange={(e) => profileForm.setData('company_phone', e.target.value)}
                                                    placeholder="Contoh: 0812-3456-7890"
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="company_email">Email Resmi Divisi HCM</Label>
                                                <Input
                                                    id="company_email"
                                                    type="email"
                                                    value={profileForm.data.company_email}
                                                    onChange={(e) => profileForm.setData('company_email', e.target.value)}
                                                    placeholder="Contoh: hrd@nisgroup.co.id"
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="company_website">Website Resmi</Label>
                                                <Input
                                                    id="company_website"
                                                    value={profileForm.data.company_website}
                                                    onChange={(e) => profileForm.setData('company_website', e.target.value)}
                                                    placeholder="Contoh: https://nisgroup.co.id"
                                                />
                                            </div>

                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="company_socials">Akun Media Sosial / Saluran Komunikasi</Label>
                                                <Input
                                                    id="company_socials"
                                                    value={profileForm.data.company_socials}
                                                    onChange={(e) => profileForm.setData('company_socials', e.target.value)}
                                                    placeholder="Contoh: @nisgroup.apparel (IG) | LinkedIn: NIS Group"
                                                />
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>

                                {/* CARD 2: PEJABAT PENANDATANGAN RESMI & TTD DIGITAL (AUTOMATIC SIGNER) */}
                                <Card className="border-indigo-200 dark:border-indigo-900/50 bg-gradient-to-b from-indigo-50/20 to-transparent">
                                    <CardHeader>
                                        <CardTitle className="text-base flex items-center gap-2 text-indigo-950 dark:text-indigo-200">
                                            <PenTool className="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                                            Pejabat Penandatangan Resmi & Tanda Tangan Digital
                                        </CardTitle>
                                        <CardDescription>
                                            Nama pejabat penandatangan otomatis tercetak di lembar pengesahan (Surat Pengalaman Kerja, Surat Rekomendasi, Laporan Presensi, dsb).
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                            <div className="space-y-1.5 sm:col-span-2">
                                                <Label htmlFor="signer_name">Nama Lengkap Pejabat Penandatangan *</Label>
                                                <Input
                                                    id="signer_name"
                                                    value={profileForm.data.signer_name}
                                                    onChange={(e) => profileForm.setData('signer_name', e.target.value)}
                                                    placeholder="Contoh: Ahmad Fauzi, S.Psi., CHRP"
                                                    required
                                                />
                                                <p className="text-[11px] text-zinc-500">
                                                    Nama akan dicetak tebal dengan garis bawah resmi: <strong><u>Ahmad Fauzi, S.Psi., CHRP</u></strong>
                                                </p>
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="signer_role">Jabatan Resmi Pejabat *</Label>
                                                <Input
                                                    id="signer_role"
                                                    value={profileForm.data.signer_role}
                                                    onChange={(e) => profileForm.setData('signer_role', e.target.value)}
                                                    placeholder="Contoh: Head of Human Capital Management"
                                                    required
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="signer_nik">NIK / NIP Pejabat</Label>
                                                <Input
                                                    id="signer_nik"
                                                    value={profileForm.data.signer_nik}
                                                    onChange={(e) => profileForm.setData('signer_nik', e.target.value)}
                                                    placeholder="Contoh: HCM-2021-001"
                                                />
                                            </div>
                                        </div>

                                        {/* UPLOAD TTD DIGITAL & STEMPEL */}
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-zinc-200 dark:border-zinc-800">
                                            {/* UPLOAD TTD DIGITAL */}
                                            <div className="p-3 border border-zinc-200 dark:border-zinc-700 rounded-lg bg-white dark:bg-zinc-900 space-y-2">
                                                <div className="flex items-center justify-between">
                                                    <Label className="text-xs font-semibold flex items-center gap-1.5">
                                                        <PenTool className="h-3.5 w-3.5 text-indigo-600" />
                                                        Tanda Tangan Digital (PNG)
                                                    </Label>
                                                    <Badge variant="outline" className="text-[10px]">
                                                        {signaturePreview ? 'Aktif' : 'Kosong'}
                                                    </Badge>
                                                </div>

                                                <div className="h-20 border border-dashed border-zinc-300 dark:border-zinc-700 rounded-md flex items-center justify-center bg-zinc-50 dark:bg-zinc-950 overflow-hidden">
                                                    {signaturePreview ? (
                                                        <img
                                                            src={signaturePreview}
                                                            alt="TTD Preview"
                                                            className="max-h-16 max-w-full object-contain p-1"
                                                        />
                                                    ) : (
                                                        <span className="text-[11px] text-zinc-400 italic">
                                                            Belum ada TTD digital
                                                        </span>
                                                    )}
                                                </div>

                                                <div className="flex items-center gap-2">
                                                    <input
                                                        type="file"
                                                        id="signature_file"
                                                        accept=".png,.jpg,.jpeg,.webp"
                                                        onChange={handleSignatureChange}
                                                        className="hidden"
                                                    />
                                                    <label
                                                        htmlFor="signature_file"
                                                        className="flex-1 text-center py-1.5 px-2 text-xs font-medium bg-zinc-800 hover:bg-zinc-900 text-white rounded cursor-pointer transition"
                                                    >
                                                        Upload TTD (PNG)
                                                    </label>
                                                    {signaturePreview && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={handleRemoveSignature}
                                                            className="text-xs text-red-600 hover:bg-red-50"
                                                        >
                                                            Hapus
                                                        </Button>
                                                    )}
                                                </div>
                                                <p className="text-[10px] text-zinc-500">
                                                    Disarankan format PNG transparan tanpa background.
                                                </p>
                                            </div>

                                            {/* UPLOAD STEMPEL CAP */}
                                            <div className="p-3 border border-zinc-200 dark:border-zinc-700 rounded-lg bg-white dark:bg-zinc-900 space-y-2">
                                                <div className="flex items-center justify-between">
                                                    <Label className="text-xs font-semibold flex items-center gap-1.5">
                                                        <Stamp className="h-3.5 w-3.5 text-indigo-600" />
                                                        Stempel / Cap Resmi Divisi (PNG)
                                                    </Label>
                                                    <Badge variant="outline" className="text-[10px]">
                                                        {stampPreview ? 'Aktif' : 'Kosong'}
                                                    </Badge>
                                                </div>

                                                <div className="h-20 border border-dashed border-zinc-300 dark:border-zinc-700 rounded-md flex items-center justify-center bg-zinc-50 dark:bg-zinc-950 overflow-hidden">
                                                    {stampPreview ? (
                                                        <img
                                                            src={stampPreview}
                                                            alt="Stempel Preview"
                                                            className="max-h-16 max-w-full object-contain p-1"
                                                        />
                                                    ) : (
                                                        <span className="text-[11px] text-zinc-400 italic">
                                                            Belum ada stempel cap
                                                        </span>
                                                    )}
                                                </div>

                                                <div className="flex items-center gap-2">
                                                    <input
                                                        type="file"
                                                        id="stamp_file"
                                                        accept=".png,.jpg,.jpeg,.webp"
                                                        onChange={handleStampChange}
                                                        className="hidden"
                                                    />
                                                    <label
                                                        htmlFor="stamp_file"
                                                        className="flex-1 text-center py-1.5 px-2 text-xs font-medium bg-zinc-800 hover:bg-zinc-900 text-white rounded cursor-pointer transition"
                                                    >
                                                        Upload Cap (PNG)
                                                    </label>
                                                    {stampPreview && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={handleRemoveStamp}
                                                            className="text-xs text-red-600 hover:bg-red-50"
                                                        >
                                                            Hapus
                                                        </Button>
                                                    )}
                                                </div>
                                                <p className="text-[10px] text-zinc-500">
                                                    Cap akan dirender natural berdampingan dengan TTD.
                                                </p>
                                            </div>
                                        </div>

                                        {/* TOGGLE OPTIONS */}
                                        <div className="space-y-2 pt-2">
                                            <label className="flex items-center gap-2 text-xs text-zinc-700 dark:text-zinc-300 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={profileForm.data.show_signature_on_pdf}
                                                    onChange={(e) => profileForm.setData('show_signature_on_pdf', e.target.checked)}
                                                    className="rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500"
                                                />
                                                <span>Tampilkan Tanda Tangan Digital secara otomatis pada berkas PDF</span>
                                            </label>

                                            <label className="flex items-center gap-2 text-xs text-zinc-700 dark:text-zinc-300 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={profileForm.data.show_stamp_on_pdf}
                                                    onChange={(e) => profileForm.setData('show_stamp_on_pdf', e.target.checked)}
                                                    className="rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500"
                                                />
                                                <span>Tampilkan Stempel / Cap Resmi secara otomatis pada berkas PDF</span>
                                            </label>
                                        </div>
                                    </CardContent>
                                </Card>

                                {/* CARD 3: KOP SURAT & FOOTER */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base flex items-center gap-2">
                                            <FileText className="h-4 w-4 text-red-600" />
                                            Teks Kop Surat & Footer Dokumen Legal
                                        </CardTitle>
                                        <CardDescription>
                                            Kustomisasi teks header kop surat dan klausul catatan kaki dokumen cetak PDF.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="kop_header_line1">Baris Judul Kop Dokumen (Line 1)</Label>
                                            <Input
                                                id="kop_header_line1"
                                                value={profileForm.data.kop_header_line1}
                                                onChange={(e) => profileForm.setData('kop_header_line1', e.target.value)}
                                                placeholder="Contoh: DIVISI HUMAN CAPITAL & MANAJEMEN OPERASIONAL"
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="kop_header_line2">Sub-Baris Legalitas / KBLI / Izin (Line 2)</Label>
                                            <Input
                                                id="kop_header_line2"
                                                value={profileForm.data.kop_header_line2}
                                                onChange={(e) => profileForm.setData('kop_header_line2', e.target.value)}
                                                placeholder="Contoh: No. Izin KBLI 14111 / 14120 - Manajemen SDM Terpadu"
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="document_footer_text">Catatan Kaki Dokumen (Footer Line)</Label>
                                            <Textarea
                                                id="document_footer_text"
                                                rows={2}
                                                value={profileForm.data.document_footer_text}
                                                onChange={(e) => profileForm.setData('document_footer_text', e.target.value)}
                                                placeholder="Contoh: Dokumen resmi diterbitkan otomatis oleh Sistem Kepegawaian terintegrasi."
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="document_footer_disclaimer">Klausul Disclaimer Keabsahan Dokumen</Label>
                                            <Textarea
                                                id="document_footer_disclaimer"
                                                rows={2}
                                                value={profileForm.data.document_footer_disclaimer}
                                                onChange={(e) => profileForm.setData('document_footer_disclaimer', e.target.value)}
                                                placeholder="Contoh: Keabsahan dokumen dapat diverifikasi langsung melalui portal HCM atau QR code tertera."
                                            />
                                        </div>
                                    </CardContent>
                                </Card>

                                {/* CARD 4: LOGO RESMI */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base flex items-center gap-2">
                                            <UploadCloud className="h-4 w-4 text-red-600" />
                                            Logo Resmi Kop Dokumen HCM
                                        </CardTitle>
                                        <CardDescription>
                                            Upload file logo perusahaan (PNG, JPG, WebP, maks. 3MB) untuk disematkan di kop surat dan berkas PDF.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="flex flex-col sm:flex-row items-center gap-5 p-4 border border-dashed border-zinc-300 dark:border-zinc-700 rounded-xl bg-zinc-50/50 dark:bg-zinc-900/50">
                                            <div className="w-24 h-24 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 flex items-center justify-center overflow-hidden shrink-0 shadow-sm">
                                                {logoPreview ? (
                                                    <img
                                                        src={logoPreview}
                                                        alt="Logo Preview"
                                                        className="w-full h-full object-contain p-2"
                                                    />
                                                ) : (
                                                    <span className="text-2xl font-bold text-zinc-400">
                                                        {profileForm.data.company_name?.charAt(0) || 'N'}
                                                    </span>
                                                )}
                                            </div>

                                            <div className="space-y-2 flex-1 text-center sm:text-left">
                                                <input
                                                    type="file"
                                                    id="logo"
                                                    accept=".png,.jpg,.jpeg,.webp"
                                                    onChange={handleLogoChange}
                                                    className="hidden"
                                                />
                                                <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                                                    <label
                                                        htmlFor="logo"
                                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white rounded-lg cursor-pointer transition shadow-sm"
                                                    >
                                                        <UploadCloud className="h-3.5 w-3.5" />
                                                        Pilih File Logo
                                                    </label>

                                                    {logoPreview && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={handleRemoveLogo}
                                                            className="text-xs text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5 mr-1" />
                                                            Hapus Logo
                                                        </Button>
                                                    )}
                                                </div>
                                                <p className="text-xs text-zinc-500">
                                                    Format disarankan: PNG transparan dengan resolusi minimal 300x120px untuk hasil cetak tajam.
                                                </p>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>

                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={profileForm.processing}
                                        className="bg-red-600 hover:bg-red-700 text-white min-w-44 shadow-sm"
                                    >
                                        <Save className="h-4 w-4 mr-2" />
                                        {profileForm.processing ? 'Menyimpan...' : 'Simpan Profil & Penandatangan'}
                                    </Button>
                                </div>
                            </form>
                        </div>

                        {/* LIVE PREVIEW KOP SURAT BAKU & BLOK TANDA TANGAN */}
                        <div className="xl:col-span-5 space-y-4">
                            <div className="sticky top-6">
                                <Card className="border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-md">
                                    <CardHeader className="border-b border-zinc-100 dark:border-zinc-800 pb-3">
                                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                                            <span className="flex items-center gap-1.5 text-zinc-800 dark:text-zinc-200">
                                                <Eye className="h-4 w-4 text-emerald-600" />
                                                Live Preview Surat & TTD Resmi
                                            </span>
                                            <Badge variant="outline" className="text-[10px] uppercase font-mono">
                                                Standar Baku Indonesia
                                            </Badge>
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="p-5 space-y-6 text-zinc-800 dark:text-zinc-200 font-sans">
                                        {/* Mock Paper Surat Resmi */}
                                        <div className="p-4 bg-white dark:bg-zinc-950 border border-zinc-300 dark:border-zinc-800 rounded-lg shadow-sm">
                                            {/* Susunannya sama dengan partials/kop.blade.php */}
                                            <div className="pb-2">
                                                <table className="w-full border-collapse">
                                                    <tbody>
                                                        <tr>
                                                            <td className="w-14 align-middle pr-3">
                                                                <div className="w-12 h-12 rounded border border-zinc-200 dark:border-zinc-700 flex items-center justify-center bg-zinc-50 dark:bg-zinc-900 overflow-hidden">
                                                                    {logoPreview ? (
                                                                        <img
                                                                            src={logoPreview}
                                                                            alt="Logo"
                                                                            className="w-full h-full object-contain p-1"
                                                                        />
                                                                    ) : (
                                                                        <span className="text-lg font-bold text-zinc-600">
                                                                            {profileForm.data.company_name?.charAt(0) || 'N'}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </td>
                                                            <td className="align-middle text-center">
                                                                <h3 className="font-extrabold text-xs uppercase tracking-wider text-zinc-900 dark:text-zinc-100">
                                                                    {profileForm.data.company_name || 'NAMA PERUSAHAAN LEGAL'}
                                                                </h3>
                                                                <p className="text-[10.5px] font-bold text-indigo-900 dark:text-indigo-400 uppercase tracking-tight mt-0.5">
                                                                    {profileForm.data.division_name || 'DIVISI HUMAN CAPITAL MANAGEMENT'}
                                                                </p>
                                                                {profileForm.data.company_tagline && <p className="text-[8px] text-zinc-500 mt-0.5">{profileForm.data.company_tagline}</p>}
                                                                <p className="text-[9px] text-zinc-600 dark:text-zinc-400 line-clamp-2 mt-0.5">
                                                                    {profileForm.data.company_address || 'Alamat Lengkap Perusahaan / Kawasan Pabrik'}
                                                                </p>
                                                                <p className="text-[8px] text-zinc-500 dark:text-zinc-500 mt-0.5">
                                                                    {[
                                                                        profileForm.data.company_phone && `Tel: ${profileForm.data.company_phone}`,
                                                                        profileForm.data.company_email && `Email: ${profileForm.data.company_email}`,
                                                                        profileForm.data.company_website && `Web: ${profileForm.data.company_website}`,
                                                                    ].filter(Boolean).join(' | ')}
                                                                </p>
                                                                {profileForm.data.kop_header_line2 && <p className="text-[8px] text-zinc-500 mt-0.5">{profileForm.data.kop_header_line2}</p>}
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>

                                                <div className="mt-2.5 w-full border-t border-red-800"></div>
                                            </div>

                                            {/* DUMMY BADAN SURAT */}
                                            <div className="py-3 space-y-1.5 text-center border-b border-zinc-100 dark:border-zinc-800">
                                                <span className="text-[10.5px] font-extrabold uppercase tracking-wider text-zinc-800 dark:text-zinc-200 underline underline-offset-2">
                                                    SURAT KETERANGAN PENGALAMAN KERJA
                                                </span>
                                                <p className="text-[8.5px] text-zinc-500 font-mono">
                                                    Nomor: SKP/042/10/{new Date().getFullYear()}
                                                </p>
                                                <div className="py-3 px-2 text-[9px] text-zinc-500 italic text-left bg-zinc-50/60 dark:bg-zinc-900/40 rounded">
                                                    Yang bertanda tangan di bawah ini menerangkan bahwa nama karyawan yang bersangkutan telah bekerja dengan dedikasi dan integritas yang baik...
                                                </div>
                                            </div>

                                            {/* BLOK TANDA TANGAN OTOMATIS */}
                                            <div className="flex justify-end text-right pt-3">
                                                <div className="text-center min-w-[190px]">
                                                    <p className="text-[9px] text-zinc-600 dark:text-zinc-400">
                                                        {profileForm.data.company_city || 'Klaten'}, {new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}
                                                    </p>
                                                    <p className="text-[9px] font-semibold text-zinc-700 dark:text-zinc-300 mt-0.5">
                                                        {profileForm.data.signer_role || 'Head of Human Capital Management'}
                                                    </p>

                                                    {/* WADAH TTD & STEMPEL */}
                                                    <div className="relative h-14 w-40 mx-auto my-1 flex items-center justify-center">
                                                        {/* Stempel Cap Preview */}
                                                        {profileForm.data.show_stamp_on_pdf && stampPreview && (
                                                            <div className="absolute left-1 top-0 w-14 h-14 z-0 opacity-80 pointer-events-none">
                                                                <img
                                                                    src={stampPreview}
                                                                    alt="Stempel"
                                                                    className="w-full h-full object-contain"
                                                                />
                                                            </div>
                                                        )}

                                                        {/* TTD Digital Preview */}
                                                        {profileForm.data.show_signature_on_pdf && signaturePreview ? (
                                                            <div className="relative z-10 max-h-12 max-w-full">
                                                                <img
                                                                    src={signaturePreview}
                                                                    alt="TTD"
                                                                    className="max-h-12 max-w-36 object-contain"
                                                                />
                                                            </div>
                                                        ) : (
                                                            <div className="h-10"></div>
                                                        )}
                                                    </div>

                                                    {/* Nama Pejabat Bergaris Bawah Baku */}
                                                    <p className="text-[9.5px] font-extrabold text-zinc-900 dark:text-zinc-100 underline decoration-zinc-900 dark:decoration-zinc-100">
                                                        {profileForm.data.signer_name || '( ________________________ )'}
                                                    </p>
                                                    {profileForm.data.signer_nik && (
                                                        <p className="text-[8px] text-zinc-500 mt-0.5">
                                                            NIK. {profileForm.data.signer_nik}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>

                                            {/* FOOTER CATATAN KAKI */}
                                            <div className="mt-4 pt-2 border-t border-zinc-200 dark:border-zinc-800 text-[7.5px] text-zinc-400 text-center space-y-0.5">
                                                <p>{profileForm.data.document_footer_text || 'Dokumen resmi diterbitkan otomatis oleh Sistem Kepegawaian terintegrasi.'}</p>
                                                <p className="italic text-zinc-500">
                                                    {profileForm.data.document_footer_disclaimer || 'Keabsahan dokumen dapat diverifikasi langsung melalui portal HCM.'}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="text-xs text-zinc-500 bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/50 p-3 rounded-lg flex items-start gap-2">
                                            <Info className="h-4 w-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" />
                                            <p>
                                                CV/PT yang datanya sudah diisi di tab Data Perusahaan memakai kop dan penandatangannya sendiri.
                                            </p>
                                        </div>
                                    </CardContent>
                                </Card>
                            </div>
                        </div>
                    </div>
                )}

                {/* TAB 2: BIAYA LEMBUR DINAMIS */}
                {activeTab === 'overtime' && (
                    <div className="grid grid-cols-1 xl:grid-cols-12 gap-6">
                        <div className="xl:col-span-7 space-y-6">
                            <form onSubmit={submitOvertime} className="space-y-6">
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base flex items-center gap-2">
                                            <Clock className="h-4 w-4 text-red-600" />
                                            Konfigurasi Tarif Lembur Dinamis
                                        </CardTitle>
                                        <CardDescription>
                                            Tarif tetap per jam dan 30 menit pertama. Berlaku untuk pengajuan baru; yang sudah dikonfirmasi tidak berubah.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-5">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="block_minutes">Kelipatan Waktu yang Dihitung *</Label>
                                            <select
                                                id="block_minutes"
                                                value={overtimeForm.data.block_minutes}
                                                onChange={(e) => overtimeForm.setData('block_minutes', Number(e.target.value))}
                                                className="h-9 w-full rounded-md border border-zinc-200 bg-transparent px-3 text-sm dark:border-zinc-800 dark:bg-zinc-900"
                                            >
                                                <option value={30}>Per 30 menit</option>
                                                <option value={60}>Per 1 jam penuh</option>
                                            </select>
                                            <p className="text-xs text-zinc-500">
                                                Kurang dari {overtimeForm.data.block_minutes} menit tidak dihitung, begitu juga sisa menitnya. Contoh hari kerja: {[20, 30, 80, 100].map((m) => `${hoursText(m / 60)} = Rp ${estimateAmount(countedHours(m / 60, simBlock), WORKDAY, overtimeForm.data).toLocaleString('id-ID')}`).join('; ')}.
                                            </p>
                                            {overtimeForm.errors.block_minutes && <p className="text-xs text-rose-600">{overtimeForm.errors.block_minutes}</p>}
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                            {/* Hari Kerja */}
                                            <div className="space-y-3 p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/50">
                                                <div className="flex items-center gap-2">
                                                    <span className="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                                    <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-300">
                                                        Lembur Hari Kerja
                                                    </h4>
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="weekday_hourly_rate">Tarif Dasar Per Jam (Rp) *</Label>
                                                    <Input
                                                        id="weekday_hourly_rate"
                                                        type="number"
                                                        min="0"
                                                        step="500"
                                                        value={overtimeForm.data.weekday_hourly_rate}
                                                        onChange={(e) => overtimeForm.setData('weekday_hourly_rate', e.target.value)}
                                                        required
                                                    />
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="weekday_first_half_rate">Tarif 30 Menit Pertama (Rp) *</Label>
                                                    <Input
                                                        id="weekday_first_half_rate"
                                                        type="number"
                                                        min="0"
                                                        step="500"
                                                        value={overtimeForm.data.weekday_first_half_rate}
                                                        onChange={(e) => overtimeForm.setData('weekday_first_half_rate', e.target.value)}
                                                        required
                                                    />
                                                </div>
                                            </div>

                                            {/* Hari Libur */}
                                            <div className="space-y-3 p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/50">
                                                <div className="flex items-center gap-2">
                                                    <span className="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                                    <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-300">
                                                        Lembur Hari Libur (Rest Day / Tanggal Merah)
                                                    </h4>
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="weekend_hourly_rate">Tarif Dasar Per Jam (Rp) *</Label>
                                                    <Input
                                                        id="weekend_hourly_rate"
                                                        type="number"
                                                        min="0"
                                                        step="500"
                                                        value={overtimeForm.data.weekend_hourly_rate}
                                                        onChange={(e) => overtimeForm.setData('weekend_hourly_rate', e.target.value)}
                                                        required
                                                    />
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="weekend_first_half_rate">Tarif 30 Menit Pertama (Rp) *</Label>
                                                    <Input
                                                        id="weekend_first_half_rate"
                                                        type="number"
                                                        min="0"
                                                        step="500"
                                                        value={overtimeForm.data.weekend_first_half_rate}
                                                        onChange={(e) => overtimeForm.setData('weekend_first_half_rate', e.target.value)}
                                                        required
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                    </CardContent>
                                </Card>

                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={overtimeForm.processing}
                                        className="bg-red-600 hover:bg-red-700 text-white min-w-44 shadow-sm"
                                    >
                                        <Save className="h-4 w-4 mr-2" />
                                        {overtimeForm.processing ? 'Menyimpan...' : 'Simpan Konfigurasi Lembur'}
                                    </Button>
                                </div>
                            </form>
                        </div>

                        {/* LIVE OVERTIME SIMULATOR */}
                        <div className="xl:col-span-5 space-y-4">
                            <Card className="border-zinc-300 dark:border-zinc-700 shadow-md">
                                <CardHeader className="border-b border-zinc-100 dark:border-zinc-800 pb-3">
                                    <CardTitle className="text-sm font-semibold flex items-center justify-between">
                                        <span className="flex items-center gap-1.5 text-zinc-800 dark:text-zinc-200">
                                            <Calculator className="h-4 w-4 text-blue-600" />
                                            Simulasi Real-Time Kalkulator Lembur
                                        </span>
                                        <Badge className="bg-blue-600 text-white text-[10px]">
                                            Uji Coba Formula
                                        </Badge>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-5 space-y-5">
                                    <div className="space-y-2">
                                        <div className="flex justify-between items-center text-xs font-medium">
                                            <span>Durasi Lembur yang Diuji:</span>
                                            <span className="font-bold text-sm text-red-600 dark:text-red-400">
                                                {hoursText(simMinutes / 60)}
                                            </span>
                                        </div>
                                        <input
                                            type="range"
                                            min="0"
                                            max="720"
                                            step="10"
                                            value={simMinutes}
                                            onChange={(e) => setSimMinutes(Number(e.target.value))}
                                            className="w-full accent-red-600 cursor-pointer"
                                        />
                                        <div className="flex justify-between text-[10px] text-zinc-400">
                                            <span>0 jam</span>
                                            <span>4 jam</span>
                                            <span>8 jam</span>
                                            <span>12 jam</span>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={!simIsWeekend ? 'default' : 'outline'}
                                            onClick={() => setSimIsWeekend(false)}
                                            className={`flex-1 text-xs ${!simIsWeekend ? 'bg-zinc-900 text-white' : ''}`}
                                        >
                                            Hari Kerja (Weekday)
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={simIsWeekend ? 'default' : 'outline'}
                                            onClick={() => setSimIsWeekend(true)}
                                            className={`flex-1 text-xs ${simIsWeekend ? 'bg-amber-600 text-white' : ''}`}
                                        >
                                            Hari Libur / Weekend
                                        </Button>
                                    </div>

                                    {/* Hasil Kalkulasi Simulasi */}
                                    <div className="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 space-y-2 text-center">
                                        <div className="text-xs text-zinc-500">Estimasi Upah Lembur Karyawan:</div>
                                        <div className="text-3xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight font-mono">
                                            Rp {calculatedSimAmount.toLocaleString('id-ID')}
                                        </div>
                                        <div className="text-[11px] text-zinc-400">
                                            {simHours === 0
                                                ? `Kurang dari ${simBlock} menit, tidak dihitung`
                                                : simHours < 1
                                                ? 'Memakai tarif 30 menit pertama'
                                                : `${hoursText(simHours)} × Rp ${Number(simIsWeekend ? overtimeForm.data.weekend_hourly_rate : overtimeForm.data.weekday_hourly_rate).toLocaleString('id-ID')} / jam`}
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {/* TAB 3: UANG MAKAN & CUT-OFF PAYROLL */}
                {activeTab === 'meal' && (
                    <div className="max-w-4xl space-y-6">
                        <form onSubmit={submitMeal} className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base flex items-center gap-2">
                                        <UtensilsCrossed className="h-4 w-4 text-emerald-600" />
                                        Aturan Uang Makan Bulanan & Disiplin Presensi
                                    </CardTitle>
                                    <CardDescription>
                                        Tentukan plafon uang makan standar per bulan serta besaran penalti kehadiran (alpha, mangkir, setengah hari).
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-5">
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                        <div className="space-y-1.5 sm:col-span-3">
                                            <Label htmlFor="monthly_rate">Plafon Uang Makan Bulanan Standar (Rp) *</Label>
                                            <Input
                                                id="monthly_rate"
                                                type="number"
                                                min="0"
                                                step="5000"
                                                value={mealForm.data.monthly_rate}
                                                onChange={(e) => mealForm.setData('monthly_rate', e.target.value)}
                                                required
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="alpha_deduction_rate">Potongan Alpha / Mangkir (Rp) *</Label>
                                            <Input
                                                id="alpha_deduction_rate"
                                                type="number"
                                                min="0"
                                                step="1000"
                                                value={mealForm.data.alpha_deduction_rate}
                                                onChange={(e) => mealForm.setData('alpha_deduction_rate', e.target.value)}
                                                required
                                            />
                                            <p className="text-[10px] text-zinc-400">Dipotongkan per 1 hari absen tanpa keterangan.</p>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="half_day_deduction_rate">Potongan Setengah Hari (Rp) *</Label>
                                            <Input
                                                id="half_day_deduction_rate"
                                                type="number"
                                                min="0"
                                                step="1000"
                                                value={mealForm.data.half_day_deduction_rate}
                                                onChange={(e) => mealForm.setData('half_day_deduction_rate', e.target.value)}
                                                required
                                            />
                                            <p className="text-[10px] text-zinc-400">Dipotongkan jika izin pulang lebih awal.</p>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="max_late_tolerance">Toleransi Terlambat (Kali) *</Label>
                                            <Input
                                                id="max_late_tolerance"
                                                type="number"
                                                min="0"
                                                value={mealForm.data.max_late_tolerance}
                                                onChange={(e) => mealForm.setData('max_late_tolerance', e.target.value)}
                                                required
                                            />
                                            <p className="text-[10px] text-zinc-400">Maks. keterlambatan sebelum status hold.</p>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="max_permit_bonus_limit">Batas Izin untuk Bonus (Kali) *</Label>
                                            <Input
                                                id="max_permit_bonus_limit"
                                                type="number"
                                                min="0"
                                                value={mealForm.data.max_permit_bonus_limit}
                                                onChange={(e) => mealForm.setData('max_permit_bonus_limit', e.target.value)}
                                                required
                                            />
                                            <p className="text-[10px] text-zinc-400">Izin melebihi batas ini membatalkan hak bonus bulan itu.</p>
                                        </div>
                                    </div>

                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base flex items-center gap-2">
                                        <Calendar className="h-4 w-4 text-amber-600" />
                                        Pengingat Cut-Off & Bukti Izin
                                    </CardTitle>
                                    <CardDescription>
                                        Tanggal pengingat rekap absensi di Dashboard HCM, dan batas unggah bukti izin.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="max-w-xs space-y-1.5">
                                        <Label htmlFor="cutoff_day">Tanggal Cut-Off Bulanan (1 - 31) *</Label>
                                        <Input
                                            id="cutoff_day"
                                            type="number"
                                            min="1"
                                            max="31"
                                            value={mealForm.data.cutoff_day}
                                            onChange={(e) => mealForm.setData('cutoff_day', parseInt(e.target.value) || 25)}
                                            required
                                        />
                                        <p className="text-xs text-zinc-500">
                                            Dashboard mengingatkan mulai 3 hari sebelumnya. Payroll dan uang makan tetap dihitung per bulan kalender (tanggal 1 s/d akhir bulan).
                                        </p>
                                    </div>
                                    <div className="max-w-xs space-y-1.5">
                                        <Label htmlFor="leave_proof_days">Batas Unggah Bukti Izin (1 - 3 Hari) *</Label>
                                        <Input
                                            id="leave_proof_days"
                                            type="number"
                                            min="1"
                                            max="3"
                                            value={mealForm.data.leave_proof_days}
                                            onChange={(e) => mealForm.setData('leave_proof_days', e.target.value)}
                                            required
                                        />
                                        <p className="text-xs text-zinc-500">
                                            Izin tanpa bukti sampai batas ini setelah izin selesai otomatis menjadi Alpha. Berlaku untuk izin yang disetujui setelah pengaturan disimpan.
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={mealForm.processing}
                                    className="bg-red-600 hover:bg-red-700 text-white min-w-44 shadow-sm"
                                >
                                    <Save className="h-4 w-4 mr-2" />
                                    {mealForm.processing ? 'Menyimpan...' : 'Simpan Uang Makan & Cut-Off'}
                                </Button>
                            </div>
                        </form>
                    </div>
                )}

                {/* TAB: DISTRIBUSI SLIP & NOTIFIKASI EMAIL OTOMATIS (DELAY SETOR BRI) */}
                {activeTab === 'payroll' && (
                    <div className="max-w-4xl space-y-6">
                        {!payroll.auto_slip_email_available && (
                            <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                                <Info className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                                <p>
                                    <strong>Fitur ini dinonaktifkan sementara.</strong> Tidak ada slip yang dikirim otomatis ke email karyawan. Slip tetap bisa diunduh dari halaman payroll, uang makan, dan lembur.
                                </p>
                            </div>
                        )}
                        <form onSubmit={submitPayroll} className={payroll.auto_slip_email_available ? 'space-y-6' : 'pointer-events-none space-y-6 opacity-60'} inert={payroll.auto_slip_email_available ? undefined : ''}>
                            {/* CARD 1: SAKLAR OTOMASI PENGIRIMAN EMAIL */}
                            <Card className="border-l-4 border-l-red-600">
                                <CardHeader>
                                    <div className="flex items-center justify-between">
                                        <div className="space-y-1">
                                            <CardTitle className="text-base flex items-center gap-2">
                                                <Mail className="h-5 w-5 text-red-600" />
                                                Pengiriman Otomatis Slip ke Email Karyawan
                                            </CardTitle>
                                            <CardDescription>
                                                Kirimkan slip digital resmi (PDF terlampir) ke alamat email masing-masing karyawan secara terjadwal setelah pembayaran dicatat.
                                            </CardDescription>
                                        </div>
                                        <Badge
                                            className={
                                                payrollForm.data.auto_send_slip_email
                                                    ? 'bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-400 border-emerald-200'
                                                    : 'bg-zinc-500/10 text-zinc-600 border-zinc-200'
                                            }
                                        >
                                            {payrollForm.data.auto_send_slip_email ? 'Otomasi Aktif' : 'Otomasi Nonaktif'}
                                        </Badge>
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex items-start gap-3 p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-900/50">
                                        <input
                                            type="checkbox"
                                            id="auto_send_slip_email"
                                            checked={payrollForm.data.auto_send_slip_email}
                                            onChange={(e) => payrollForm.setData('auto_send_slip_email', e.target.checked)}
                                            className="h-5 w-5 rounded border-zinc-300 text-red-600 focus:ring-red-500 mt-0.5 cursor-pointer"
                                        />
                                        <div className="space-y-1 cursor-pointer" onClick={() => payrollForm.setData('auto_send_slip_email', !payrollForm.data.auto_send_slip_email)}>
                                            <Label htmlFor="auto_send_slip_email" className="font-bold text-sm cursor-pointer text-zinc-900 dark:text-zinc-100">
                                                Aktifkan Pengiriman Slip Otomatis Setelah Pembayaran Dicatat
                                            </Label>
                                            <p className="text-xs text-zinc-500 leading-relaxed">
                                                Ketika HCM mencatat pembayaran batch (status <code className="bg-zinc-200 dark:bg-zinc-800 px-1 py-0.5 rounded text-[11px]">PAID_COMPLETED</code>), sistem akan memproses antrean email secara otomatis ke email pribadi masing-masing karyawan yang terdaftar.
                                            </p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>

                            {/* CARD 2: JEDA WAKTU PENGIRIMAN (SETOR BRI DELAY) */}
                            <Card className={!payrollForm.data.auto_send_slip_email ? 'opacity-60 pointer-events-none' : ''}>
                                <CardHeader>
                                    <CardTitle className="text-base flex items-center gap-2">
                                        <Clock className="h-4 w-4 text-amber-600" />
                                        Selang Waktu Tunda Pengiriman (Delay Penyetoran Bank BRI)
                                    </CardTitle>
                                    <CardDescription>
                                        Atur jeda waktu tunda sebelum slip email dikirim ke karyawan agar ada waktu yang cukup untuk menyetorkan dana ke Bank BRI.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="p-4 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 rounded-xl flex items-start gap-3">
                                        <Info className="h-5 w-5 text-amber-600 shrink-0 mt-0.5" />
                                        <div className="text-xs text-amber-900 dark:text-amber-200 space-y-1">
                                            <p className="font-semibold">
                                                Mengapa Selang Waktu Penyetoran Diperlukan?
                                            </p>
                                            <p className="leading-relaxed opacity-90">
                                                Setelah pembayaran dicatat, biasanya masih diperlukan waktu perjalanan/antrean untuk <strong>setor tunai fisik</strong> atau <strong>pemrosesan transfer massal ke Bank BRI</strong>. Dengan jeda waktu ini, slip tidak langsung sampai ke karyawan secara instan, mencegah karyawan bertanya sebelum uangnya masuk ke rekening.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="space-y-3 pt-2">
                                        <div className="flex items-center gap-4">
                                            <div className="max-w-xs space-y-1.5 flex-1">
                                                <Label htmlFor="slip_email_delay_minutes">Jeda Waktu Penundaan (Menit) *</Label>
                                                <div className="relative">
                                                    <Input
                                                        id="slip_email_delay_minutes"
                                                        type="number"
                                                        min="0"
                                                        max="1440"
                                                        value={payrollForm.data.slip_email_delay_minutes}
                                                        onChange={(e) => payrollForm.setData('slip_email_delay_minutes', parseInt(e.target.value) || 0)}
                                                        className="pr-16 font-mono font-bold text-base"
                                                        required
                                                    />
                                                    <div className="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-zinc-400 font-medium">
                                                        Menit
                                                    </div>
                                                </div>
                                                {payrollForm.errors.slip_email_delay_minutes && (
                                                    <p className="text-xs text-red-500">{payrollForm.errors.slip_email_delay_minutes}</p>
                                                )}
                                            </div>

                                            <div className="p-3 bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl flex-1 text-center">
                                                <div className="text-[11px] text-zinc-400">Estimasi Tiba di Email Karyawan:</div>
                                                <div className="text-base font-bold text-zinc-800 dark:text-zinc-200 mt-0.5">
                                                    {payrollForm.data.slip_email_delay_minutes === 0 ? (
                                                        <span className="text-emerald-600">Langsung Terkirim Seketika</span>
                                                    ) : payrollForm.data.slip_email_delay_minutes < 60 ? (
                                                        `+ ${payrollForm.data.slip_email_delay_minutes} Menit setelah Dibayar`
                                                    ) : (
                                                        `+ ${(payrollForm.data.slip_email_delay_minutes / 60).toFixed(1)} Jam setelah Dibayar`
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {/* Preset Tombol Cepat */}
                                        <div className="flex flex-wrap items-center gap-2 pt-1">
                                            <span className="text-xs text-zinc-400 mr-1">Pilihan Cepat:</span>
                                            {[
                                                { label: '0 Menit (Langsung)', val: 0 },
                                                { label: '30 Menit', val: 30 },
                                                { label: '60 Menit (1 Jam)', val: 60 },
                                                { label: '120 Menit (2 Jam - Rekomendasi BRI)', val: 120 },
                                                { label: '240 Menit (4 Jam)', val: 240 },
                                            ].map((preset) => (
                                                <button
                                                    key={preset.val}
                                                    type="button"
                                                    onClick={() => payrollForm.setData('slip_email_delay_minutes', preset.val)}
                                                    className={`px-2.5 py-1 text-xs rounded-lg border transition ${
                                                        payrollForm.data.slip_email_delay_minutes === preset.val
                                                            ? 'bg-amber-600 text-white border-amber-600 font-semibold'
                                                            : 'bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100'
                                                    }`}
                                                >
                                                    {preset.label}
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>

                            {/* CARD 3: PILIHAN JENIS SLIP YANG DIKIRIMKAN OTOMATIS */}
                            <Card className={!payrollForm.data.auto_send_slip_email ? 'opacity-60 pointer-events-none' : ''}>
                                <CardHeader>
                                    <CardTitle className="text-base flex items-center gap-2">
                                        <FileText className="h-4 w-4 text-blue-600" />
                                        Jenis Slip yang Masuk Jadwal Pengiriman Otomatis
                                    </CardTitle>
                                    <CardDescription>
                                        Pilih tipe dokumen slip apa saja yang akan diproses pengirimannya ke email karyawan.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {/* 1. Slip Gaji */}
                                    <label className="flex items-start gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-800 hover:bg-zinc-50 dark:hover:bg-zinc-900 cursor-pointer transition">
                                        <input
                                            type="checkbox"
                                            checked={payrollForm.data.send_salary_slip_email}
                                            onChange={(e) => payrollForm.setData('send_salary_slip_email', e.target.checked)}
                                            className="h-4 w-4 rounded border-zinc-300 text-red-600 focus:ring-red-500 mt-0.5 cursor-pointer"
                                        />
                                        <div className="space-y-0.5">
                                            <div className="text-sm font-semibold text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
                                                <span>Slip Gaji Bulanan (Official Payroll Slip)</span>
                                                <Badge variant="outline" className="text-[10px] bg-red-50 text-red-700 border-red-200">Gaji Pokok & Tunjangan</Badge>
                                            </div>
                                            <p className="text-xs text-zinc-500">
                                                Slip gaji lengkap mencakup rincian take-home pay, potongan, terbilang, dan QR verifikasi resmi saat penggajian bulanan cair.
                                            </p>
                                        </div>
                                    </label>

                                    {/* 2. Slip Uang Makan */}
                                    <label className="flex items-start gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-800 hover:bg-zinc-50 dark:hover:bg-zinc-900 cursor-pointer transition">
                                        <input
                                            type="checkbox"
                                            checked={payrollForm.data.send_meal_slip_email}
                                            onChange={(e) => payrollForm.setData('send_meal_slip_email', e.target.checked)}
                                            className="h-4 w-4 rounded border-zinc-300 text-emerald-600 focus:ring-emerald-500 mt-0.5 cursor-pointer"
                                        />
                                        <div className="space-y-0.5">
                                            <div className="text-sm font-semibold text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
                                                <span>Slip Uang Makan Bulanan (Meal Allowance Slip)</span>
                                                <Badge variant="outline" className="text-[10px] bg-emerald-50 text-emerald-700 border-emerald-200">Presensi & Uang Makan</Badge>
                                            </div>
                                            <p className="text-xs text-zinc-500">
                                                Slip individual memuat rekap hari hadir, potongan mangkir/setengah hari, penambahan hold, dan nominal transfer bersih ke rekening Bank BRI.
                                            </p>
                                        </div>
                                    </label>

                                    {/* 3. Slip Lembur */}
                                    <label className="flex items-start gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-800 hover:bg-zinc-50 dark:hover:bg-zinc-900 cursor-pointer transition">
                                        <input
                                            type="checkbox"
                                            checked={payrollForm.data.send_overtime_slip_email}
                                            onChange={(e) => payrollForm.setData('send_overtime_slip_email', e.target.checked)}
                                            className="h-4 w-4 rounded border-zinc-300 text-orange-600 focus:ring-orange-500 mt-0.5 cursor-pointer"
                                        />
                                        <div className="space-y-0.5">
                                            <div className="text-sm font-semibold text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
                                                <span>Slip Upah Lembur Mingguan (Overtime Slip)</span>
                                                <Badge variant="outline" className="text-[10px] bg-orange-50 text-orange-700 border-orange-200">Lembur & Jam Kerja</Badge>
                                            </div>
                                            <p className="text-xs text-zinc-500">
                                                Slip rincian tanggal pelaksanaan lembur, jam kerja, tarif dasar, total jam, dan total upah lembur yang dibayarkan.
                                            </p>
                                        </div>
                                    </label>
                                </CardContent>
                            </Card>

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={payrollForm.processing}
                                    className="bg-red-600 hover:bg-red-700 text-white min-w-44 shadow-sm"
                                >
                                    <Save className="h-4 w-4 mr-2" />
                                    {payrollForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan Distribusi Slip'}
                                </Button>
                            </div>
                        </form>
                    </div>
                )}
                </div>
                </div>
            </div>
        </AppLayout>
    );
}
