import { useEffect, useRef } from 'react';

/** Daftar semua alasan gagal simpan, digulir ke layar agar tidak ada penolakan yang diam-diam. */
export default function FormErrorSummary({ errors }) {
    const box = useRef(null);
    const messages = [...new Set(Object.values(errors))];
    useEffect(() => {
        if (messages.length) box.current?.scrollIntoView({ block: 'center' });
    }, [errors]);
    if (!messages.length) return null;

    return (
        <div ref={box} role="alert" className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300">
            <p className="font-semibold">Belum tersimpan. Perbaiki dulu:</p>
            <ul className="mt-1 list-disc space-y-0.5 pl-4">{messages.map((m) => <li key={m}>{m}</li>)}</ul>
        </div>
    );
}
