import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import RegionPicker from '@/Components/RegionPicker';

const REGION_KEYS = ['provinsi', 'kabupaten', 'kecamatan', 'desa'].flatMap((level) => [`${level}_code`, `${level}_nama`]);

/** Alamat domisili per kolom: Provinsi s.d. Desa, RT, RW, jalan, kode pos. Dipakai form tambah & edit karyawan. */
export default function AddressFields({ form }) {
    const { data, setData, errors } = form;
    const field = (key, label, placeholder) => (
        <div className="space-y-1">
            <Label className="text-xs font-medium">{label}</Label>
            <Input aria-label={label} value={data[key] || ''} onChange={(e) => setData(key, e.target.value)} placeholder={placeholder} className="text-xs" />
            {errors[key] && <p className="text-[11px] text-rose-500">{errors[key]}</p>}
        </div>
    );

    return (
        <fieldset className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-800">
            <legend className="px-1 text-xs font-semibold text-zinc-700 dark:text-zinc-300">Alamat Domisili</legend>
            <RegionPicker
                value={Object.fromEntries(REGION_KEYS.map((key) => [key, data[key] || '']))}
                onChange={(patch) => setData((current) => ({ ...current, ...patch }))}
            />
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {field('rt', 'RT', '001')}
                {field('rw', 'RW', '002')}
                {field('kodepos', 'Kode Pos', '62218')}
            </div>
            {field('address', 'Jalan / Dusun & No. Rumah', 'Contoh: Jl. Raya Kenjeran No. 100')}
        </fieldset>
    );
}
