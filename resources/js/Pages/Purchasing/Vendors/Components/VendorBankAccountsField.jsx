import { CreditCard, Plus, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

const FIELDS = [
    { name: 'bank_name', label: 'Nama Bank *', placeholder: 'BCA, Mandiri, BRI' },
    { name: 'account_no', label: 'Nomor Rekening *', placeholder: '1234567890', className: 'font-mono', inputMode: 'numeric' },
    { name: 'account_holder', label: 'Atas Nama', placeholder: 'PT Sumber Makmur' },
];

export default function VendorBankAccountsField({ accounts = [], multiple = true, errors = {}, onChange }) {
    const add = () =>
        onChange([
            ...accounts,
            { bank_name: '', account_no: '', account_holder: '', is_primary: accounts.length === 0 },
        ]);

    const remove = (idx) => {
        const next = accounts.filter((_, i) => i !== idx);
        if (next.length > 0 && !next.some((a) => a.is_primary)) {
            next[0] = { ...next[0], is_primary: true };
        }
        onChange(next);
    };

    const setField = (idx, field, value) =>
        onChange(accounts.map((a, i) => (i === idx ? { ...a, [field]: value } : a)));

    const setPrimary = (idx) => onChange(accounts.map((a, i) => ({ ...a, is_primary: i === idx })));

    return (
        <div className="space-y-2.5">
            <div className="flex items-center justify-between gap-2">
                <Label className="text-xs">Rekening Bank ({accounts.length})</Label>
                {(multiple || accounts.length === 0) && (
                    <Button type="button" size="xs" variant="outline" onClick={add} className="h-7 text-xs">
                        <Plus className="mr-1 h-3 w-3" />
                        Tambah Rekening
                    </Button>
                )}
            </div>

            {errors.bank_accounts && <p className="text-[10px] text-destructive">{errors.bank_accounts}</p>}

            {accounts.length === 0 && (
                <p className="rounded-lg border border-dashed px-3 py-4 text-center text-xs text-muted-foreground">
                    Belum ada rekening. Klik "Tambah Rekening" untuk mengisi.
                </p>
            )}

            {accounts.map((account, idx) => (
                <div key={idx} className="space-y-2 rounded-lg border border-border/80 bg-muted/20 p-3">
                    <div className="flex items-center justify-between">
                        <span className="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                            <CreditCard className="h-3 w-3" />
                            Rekening #{idx + 1}
                        </span>
                        <div className="flex items-center gap-3">
                            <label className="flex cursor-pointer items-center gap-1.5">
                                <input
                                    type="radio"
                                    name="primary_bank_account_radio"
                                    checked={Boolean(account.is_primary)}
                                    onChange={() => setPrimary(idx)}
                                    className="text-emerald-600 focus:ring-emerald-500"
                                />
                                <span className="text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                    Rekening Utama
                                </span>
                            </label>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                onClick={() => remove(idx)}
                                title="Hapus rekening"
                                aria-label={`Hapus rekening #${idx + 1}`}
                                className="h-6 w-6 text-muted-foreground hover:text-destructive"
                            >
                                <Trash2 className="h-3 w-3" />
                            </Button>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        {FIELDS.map((f) => {
                            const error = errors[`bank_accounts.${idx}.${f.name}`];
                            const id = `bank_accounts_${idx}_${f.name}`;
                            return (
                                <div key={f.name} className="space-y-1">
                                    <Label htmlFor={id} className="text-[11px] text-muted-foreground">
                                        {f.label}
                                    </Label>
                                    <Input
                                        id={id}
                                        value={account[f.name]}
                                        onChange={(e) => setField(idx, f.name, e.target.value)}
                                        placeholder={f.placeholder}
                                        inputMode={f.inputMode}
                                        className={`h-8 text-xs ${f.className || ''}`}
                                    />
                                    {error && <p className="text-[10px] text-destructive">{error}</p>}
                                </div>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}
