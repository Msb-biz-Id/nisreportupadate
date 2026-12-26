/** Persetujuan PIC terjadi di WhatsApp; di sini hanya dicentang sebagai catatan. */
export default function PicApprovalCheckbox({ checked, onChange, disabled = false, note }) {
    return (
        <label className={`flex items-start gap-3 ${disabled ? '' : 'cursor-pointer'}`}>
            <input
                type="checkbox"
                id="pic_approved"
                checked={checked}
                disabled={disabled}
                onChange={(e) => onChange(e.target.checked)}
                className="mt-0.5 h-5 w-5 rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-60"
            />
            <span className="text-sm">
                <span className="block font-medium text-slate-900 dark:text-slate-100">Sudah disetujui PIC</span>
                <span className="block text-xs text-slate-500">{note || 'Centang setelah PIC menyetujui lewat WhatsApp.'}</span>
            </span>
        </label>
    );
}
