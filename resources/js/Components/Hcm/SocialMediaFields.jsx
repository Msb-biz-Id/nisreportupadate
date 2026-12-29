import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SOCIAL_PLATFORMS, socialAccounts } from '@/lib/socialMedia';

/** Isian media sosial. Dipakai form karyawan dan form lamaran publik. */
export default function SocialMediaFields({ form }) {
    const { data, setData, errors } = form;

    return (
        <fieldset className="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-800">
            <legend className="px-1 text-xs font-semibold text-zinc-700 dark:text-zinc-300">Media Sosial (Opsional)</legend>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                {SOCIAL_PLATFORMS.map(({ key, label }) => (
                    <div key={key} className="space-y-1">
                        <Label className="text-xs font-medium">{label}</Label>
                        <Input
                            aria-label={label}
                            value={data.social_media?.[key] || ''}
                            onChange={(e) => {
                                const { value } = e.target;
                                setData((current) => ({ ...current, social_media: { ...current.social_media, [key]: value } }));
                            }}
                            placeholder="Username atau tautan profil"
                            maxLength={150}
                            className="text-xs"
                        />
                        {errors[`social_media.${key}`] && <p className="text-[11px] text-rose-500">{errors[`social_media.${key}`]}</p>}
                    </div>
                ))}
            </div>
        </fieldset>
    );
}

export function SocialLink({ account }) {
    if (!account.url) return account.value;

    return (
        <a href={account.url} target="_blank" rel="noopener noreferrer nofollow" className="text-indigo-600 hover:underline dark:text-indigo-400">
            {account.value}
        </a>
    );
}

export function SocialLinks({ accounts }) {
    const filled = socialAccounts(accounts);
    if (!filled.length) return '-';

    return (
        <ul className="grid grid-cols-2 gap-x-2 gap-y-1">
            {filled.map((account) => (
                <li key={account.key} className="break-words">
                    <span className="text-zinc-500">{account.label}:</span> <SocialLink account={account} />
                </li>
            ))}
        </ul>
    );
}
