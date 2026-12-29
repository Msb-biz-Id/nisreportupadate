import { useLayoutEffect, useRef, useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { Clock } from 'lucide-react';
import { cn } from '@/lib/utils';

const range = (n) => Array.from({ length: n }, (_, i) => String(i).padStart(2, '0'));
const HOURS = range(24);
const MINUTES = range(60);

function Column({ label, options, selected, scrollTo, onSelect }) {
    const list = useRef(null);
    // Saat dibuka, pilihan yang aktif langsung terlihat di atas.
    useLayoutEffect(() => {
        const item = list.current?.querySelector(`[data-value="${scrollTo}"]`);
        if (item) list.current.scrollTop = item.offsetTop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <div className="flex-1">
            <div className="border-b border-zinc-100 py-1.5 text-center text-[11px] font-medium text-zinc-500 dark:border-zinc-800">{label}</div>
            <div ref={list} role="listbox" aria-label={label} className="relative h-56 overflow-y-auto overscroll-contain p-1 scrollbar-thin">
                {options.map((option) => (
                    <button
                        key={option}
                        type="button"
                        role="option"
                        aria-selected={option === selected}
                        data-value={option}
                        onClick={() => onSelect(option)}
                        className={cn(
                            'block h-8 w-full rounded-md text-center text-sm tabular-nums',
                            option === selected
                                ? 'bg-indigo-600 font-semibold text-white'
                                : 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-800',
                        )}
                    >
                        {option}
                    </button>
                ))}
            </div>
        </div>
    );
}

/** TimePicker 24 jam. Nilai "HH:MM" atau kosong. */
export function TimePicker({ value, onChange, className, disabled, defaultHour = '17', ...props }) {
    const [open, setOpen] = useState(false);
    const [hour, minute] = value ? value.split(':') : [null, null];

    const setNow = () => {
        const now = new Date();
        onChange(`${HOURS[now.getHours()]}:${MINUTES[now.getMinutes()]}`);
        setOpen(false);
    };

    return (
        // modal: supaya kolomnya tetap bisa digulir saat dipakai di dalam Dialog
        <Popover.Root open={open} onOpenChange={setOpen} modal>
            <Popover.Trigger asChild>
                <button
                    type="button"
                    disabled={disabled}
                    className={cn(
                        'inline-flex h-8 w-[76px] items-center justify-between gap-1 rounded-md border border-zinc-200 bg-white px-2 text-xs tabular-nums outline-none transition hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-500/40 disabled:pointer-events-none disabled:opacity-50 data-[state=open]:border-indigo-500 dark:border-zinc-700 dark:bg-zinc-900',
                        value ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400',
                        className,
                    )}
                    {...props}
                >
                    {value || '--:--'}
                    <Clock className="h-3.5 w-3.5 shrink-0 text-zinc-400" />
                </button>
            </Popover.Trigger>
            <Popover.Portal>
                <Popover.Content align="start" sideOffset={4} collisionPadding={8} className="z-[100] w-40 overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                    <div className="flex divide-x divide-zinc-100 dark:divide-zinc-800">
                        <Column label="Jam" options={HOURS} selected={hour} scrollTo={hour || defaultHour} onSelect={(h) => onChange(`${h}:${minute || '00'}`)} />
                        <Column label="Menit" options={MINUTES} selected={minute} scrollTo={minute || '00'} onSelect={(m) => onChange(`${hour || defaultHour}:${m}`)} />
                    </div>
                    <div className="flex items-center justify-between border-t border-zinc-100 px-2 py-1.5 text-xs dark:border-zinc-800">
                        {value
                            ? <button type="button" onClick={() => { onChange(''); setOpen(false); }} className="px-1 text-zinc-500 hover:text-rose-600">Hapus</button>
                            : <button type="button" onClick={setNow} className="px-1 text-indigo-600 hover:underline">Sekarang</button>}
                        <button type="button" onClick={() => setOpen(false)} className="rounded-md bg-indigo-600 px-3 py-1 font-medium text-white hover:bg-indigo-700">OK</button>
                    </div>
                </Popover.Content>
            </Popover.Portal>
        </Popover.Root>
    );
}
