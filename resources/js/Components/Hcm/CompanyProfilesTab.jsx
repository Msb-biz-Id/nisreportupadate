import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

const SECTIONS = [
    ['Identitas', [['short_code', 'Singkatan', 'Dipakai di nomor surat'], ['business_type', 'Jenis usaha', 'Wajib ada di kontrak PKWT'], ['tagline', 'Tagline']]],
    ['Alamat & kontak', [['address', 'Alamat lengkap', null, 'textarea'], ['city', 'Kota', 'Tercetak di samping tanggal surat'], ['postal_code', 'Kode pos'], ['phone', 'Telepon'], ['whatsapp', 'WhatsApp'], ['email', 'Email', null, 'email'], ['website', 'Website'], ['socials', 'Media sosial']]],
    ['Legalitas', [['npwp', 'NPWP'], ['nib', 'NIB'], ['license_text', 'Izin lain', 'Baris terakhir di kop surat']]],
    ['Penandatangan', [['signer_name', 'Nama'], ['signer_role', 'Jabatan'], ['signer_nik', 'NIK / nomor pegawai']]],
];
const IMAGES = [['logo', 'Logo'], ['signature', 'Tanda tangan'], ['stamp', 'Stempel']];

export default function CompanyProfilesTab({ companies }) {
    const [selected, setSelected] = useState(companies[0]?.uuid);
    const company = companies.find((c) => c.uuid === selected);

    if (!company) return <p className="text-sm text-zinc-500">Belum ada CV/PT. Tambahkan di Master Data, kategori Entitas Legal.</p>;

    return (
        <div className="grid grid-cols-1 lg:grid-cols-[260px_minmax(0,1fr)] gap-6">
            <nav aria-label="Daftar CV/PT" className="space-y-1">
                {companies.map((c) => (
                    <button
                        key={c.uuid} type="button" onClick={() => setSelected(c.uuid)} aria-current={c.uuid === selected}
                        className={`flex w-full items-start gap-2 rounded-lg border p-3 text-left ${c.uuid === selected ? 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/30' : 'border-transparent hover:bg-zinc-100 dark:hover:bg-zinc-800'}`}
                    >
                        <Building2 className="mt-0.5 h-4 w-4 shrink-0 text-zinc-500" />
                        <span className="min-w-0">
                            <span className="block text-sm font-medium">{c.name}</span>
                            <span className="block text-xs text-zinc-500">{c.address && c.signer_name ? 'Lengkap' : 'Belum lengkap, memakai data umum HCM'}</span>
                        </span>
                    </button>
                ))}
                <Link href={route('hcm.master-data.index', { category: 'entitas_cv' })} className="block px-3 pt-2 text-xs text-indigo-600 hover:underline">Tambah atau ganti nama CV/PT di Master Data</Link>
            </nav>
            <CompanyForm key={company.uuid} company={company} />
        </div>
    );
}

function CompanyForm({ company }) {
    const { data, setData, post, processing, errors } = useForm({
        ...Object.fromEntries(SECTIONS.flatMap(([, fields]) => fields.map(([key]) => [key, company[key] || '']))),
        short_code: company.short_code || company.default_code,
        ...Object.fromEntries(IMAGES.flatMap(([key]) => [[key, null], [`remove_${key}`, false]])),
    });

    return (
        <form
            className="space-y-6"
            onSubmit={(e) => {
                e.preventDefault();
                post(route('hcm.settings.companies.update', company.uuid), {
                    forceFormData: true, preserveScroll: true,
                    onSuccess: () => setData((prev) => ({ ...prev, logo: null, signature: null, stamp: null, remove_logo: false, remove_signature: false, remove_stamp: false })),
                });
            }}
        >
            <div>
                <h2 className="text-base font-semibold">{company.name}</h2>
                <p className="text-sm text-zinc-600 dark:text-zinc-400">Dipakai di kop, tanda tangan, dan isi surat karyawan CV/PT ini. Kolom kosong memakai data umum HCM.</p>
            </div>
            {SECTIONS.map(([title, fields]) => (
                <fieldset key={title} className="rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4">
                    <legend className="px-1 text-sm font-medium">{title}</legend>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        {fields.map(([key, label, hint, type]) => {
                            const props = { id: `company-${key}`, value: data[key], onChange: (e) => setData(key, e.target.value) };
                            return (
                                <div key={key} className={`space-y-1.5 ${type === 'textarea' ? 'sm:col-span-2' : ''}`}>
                                    <Label htmlFor={props.id}>{label}</Label>
                                    {type === 'textarea' ? <Textarea rows={2} {...props} /> : <Input type={type || 'text'} {...props} />}
                                    {errors[key] ? <p className="text-xs text-rose-600">{errors[key]}</p> : hint && <p className="text-xs text-zinc-500">{hint}</p>}
                                </div>
                            );
                        })}
                    </div>
                </fieldset>
            ))}
            <fieldset className="rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4">
                <legend className="px-1 text-sm font-medium">Gambar (PNG atau JPG)</legend>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    {IMAGES.map(([key, label]) => (
                        <div key={key} className="space-y-1.5">
                            <Label htmlFor={`company-${key}`}>{label}</Label>
                            {company[`${key}_url`] && !data[`remove_${key}`] && !data[key] && (
                                <div className="flex items-center gap-2">
                                    <img src={company[`${key}_url`]} alt={`${label} ${company.name}`} className="h-16 max-w-[140px] rounded border border-zinc-200 bg-white object-contain p-1" />
                                    <button type="button" className="text-xs text-rose-600 hover:underline" onClick={() => setData(`remove_${key}`, true)}>Hapus</button>
                                </div>
                            )}
                            <Input id={`company-${key}`} type="file" accept="image/png,image/jpeg" onChange={(e) => setData((prev) => ({ ...prev, [key]: e.target.files[0] || null, [`remove_${key}`]: false }))} />
                            {errors[key] && <p className="text-xs text-rose-600">{errors[key]}</p>}
                        </div>
                    ))}
                </div>
            </fieldset>
            <Button type="submit" disabled={processing} className="bg-red-600 hover:bg-red-700 text-white">{processing ? 'Menyimpan...' : `Simpan Data ${company.name}`}</Button>
        </form>
    );
}
