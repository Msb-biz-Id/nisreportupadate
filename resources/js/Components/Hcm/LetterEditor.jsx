import { useEffect, useRef, useState } from 'react';
import { AlignCenter, AlignJustify, AlignLeft, Bold, Heading, Italic, List, ListOrdered, Pilcrow, Redo2, Underline, Undo2 } from 'lucide-react';

const ALLOWED = new Set(['P', 'BR', 'B', 'STRONG', 'I', 'EM', 'U', 'OL', 'UL', 'LI', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'HR', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD']);

/** Rapikan hasil tempel dari Word/web: buang gaya & tag asing, sisakan struktur dasar. Server menyaring ulang saat disimpan. */
function cleanPasted(html) {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script,style,meta,link,title,iframe,object').forEach((el) => el.remove());
    [...doc.body.querySelectorAll('*')].reverse().forEach((el) => {
        const align = /^(center|right|justify)$/.exec(el.style?.textAlign || el.getAttribute('align') || '')?.[1];
        [...el.attributes].forEach((a) => el.removeAttribute(a.name));
        if (el.tagName === 'DIV') {
            const p = doc.createElement('p');
            p.append(...el.childNodes);
            el.replaceWith(p);
        } else if (el.tagName === 'H1') {
            const h = doc.createElement('h3');
            h.append(...el.childNodes);
            el.replaceWith(h);
        } else if (!ALLOWED.has(el.tagName)) {
            el.replaceWith(...el.childNodes);
        } else if (align) {
            el.style.textAlign = align;
        }
    });
    return doc.body.innerHTML;
}

const TOOLS = [
    ['bold', Bold, 'Tebal'],
    ['italic', Italic, 'Miring'],
    ['underline', Underline, 'Garis bawah'],
    null,
    ['formatBlock:h3', Heading, 'Judul pasal'],
    ['formatBlock:p', Pilcrow, 'Paragraf biasa'],
    ['insertOrderedList', ListOrdered, 'Daftar bernomor'],
    ['insertUnorderedList', List, 'Daftar poin'],
    null,
    ['justifyLeft', AlignLeft, 'Rata kiri'],
    ['justifyCenter', AlignCenter, 'Rata tengah'],
    ['justifyFull', AlignJustify, 'Rata kiri-kanan'],
    null,
    ['undo', Undo2, 'Urungkan'],
    ['redo', Redo2, 'Ulangi'],
];

export default function LetterEditor({ value, onChange, variables, fields = [] }) {
    const ref = useRef(null);
    const range = useRef(null);
    const [filter, setFilter] = useState('');

    // Isi hanya ditulis ulang bila berubah dari luar (ganti template / kembalikan bawaan), agar kursor tidak lompat.
    useEffect(() => {
        if (ref.current && ref.current.innerHTML !== value) ref.current.innerHTML = value || '';
    }, [value]);

    const remember = () => {
        const selection = window.getSelection();
        if (selection.rangeCount && ref.current?.contains(selection.anchorNode)) range.current = selection.getRangeAt(0).cloneRange();
    };

    const run = (command, argument) => {
        ref.current.focus();
        if (range.current) {
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range.current);
        }
        document.execCommand(command, false, argument);
        remember();
        onChange(ref.current.innerHTML);
    };

    const groups = {
        ...(fields.length ? { 'Pertanyaan surat ini': Object.fromEntries(fields.filter((f) => f.key).map((f) => [f.key, f.label])) } : {}),
        ...variables,
    };
    const term = filter.trim().toLowerCase();

    return (
        <div className="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_240px] gap-3">
            <div className="rounded-lg border border-zinc-200 dark:border-zinc-800 overflow-hidden">
                <div className="flex flex-wrap items-center gap-0.5 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900 p-1">
                    {TOOLS.map((tool, i) => {
                        if (!tool) return <span key={i} className="mx-1 h-5 w-px bg-zinc-200 dark:bg-zinc-700" />;
                        const [command, Icon, label] = tool;
                        const [name, argument] = command.split(':');
                        return (
                            <button
                                key={command}
                                type="button"
                                title={label}
                                aria-label={label}
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => run(name, argument)}
                                className="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-800"
                            >
                                <Icon className="h-4 w-4" />
                            </button>
                        );
                    })}
                </div>
                <div
                    ref={ref}
                    contentEditable
                    suppressContentEditableWarning
                    role="textbox"
                    aria-multiline="true"
                    aria-label="Isi surat"
                    onFocus={() => document.execCommand('defaultParagraphSeparator', false, 'p')}
                    onInput={() => onChange(ref.current.innerHTML)}
                    onBlur={remember}
                    onKeyUp={remember}
                    onMouseUp={remember}
                    onPaste={(e) => {
                        e.preventDefault();
                        const html = e.clipboardData.getData('text/html');
                        if (html) document.execCommand('insertHTML', false, cleanPasted(html));
                        else document.execCommand('insertText', false, e.clipboardData.getData('text/plain'));
                    }}
                    className="min-h-[420px] max-h-[65vh] overflow-y-auto bg-white p-5 text-sm leading-relaxed text-zinc-900 outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500 [&_blockquote]:border-l-4 [&_blockquote]:border-zinc-300 [&_blockquote]:pl-3 [&_h3]:my-3 [&_h3]:text-center [&_h3]:font-semibold [&_li]:mb-1 [&_ol]:mb-3 [&_ol]:list-decimal [&_ol]:pl-6 [&_ol[type=a]]:list-[lower-alpha] [&_p]:mb-3 [&_table]:mb-3 [&_table]:w-full [&_td]:border [&_td]:border-zinc-300 [&_td]:p-1 [&_ul]:mb-3 [&_ul]:list-disc [&_ul]:pl-6"
                />
            </div>

            <div className="rounded-lg border border-zinc-200 dark:border-zinc-800 p-3">
                <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">Isian otomatis</p>
                <p className="mt-0.5 text-xs text-zinc-500">Klik untuk menyisipkan di posisi kursor. Nilainya diisi sistem saat surat dibuat.</p>
                <input
                    value={filter}
                    onChange={(e) => setFilter(e.target.value)}
                    placeholder="Cari isian..."
                    aria-label="Cari isian"
                    className="mt-2 h-8 w-full rounded-md border border-zinc-200 dark:border-zinc-700 bg-transparent px-2 text-xs"
                />
                <div className="mt-2 max-h-[48vh] space-y-3 overflow-y-auto">
                    {Object.entries(groups).map(([group, items]) => {
                        const visible = Object.entries(items).filter(([key, label]) => !term || `${key} ${label}`.toLowerCase().includes(term));
                        if (!visible.length) return null;
                        return (
                            <div key={group}>
                                <p className="mb-1 text-xs font-medium text-zinc-500">{group}</p>
                                <div className="flex flex-wrap gap-1">
                                    {visible.map(([key, label]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            title={`{{${key}}}`}
                                            onMouseDown={(e) => e.preventDefault()}
                                            onClick={() => run('insertText', `{{${key}}}`)}
                                            className="rounded border border-zinc-200 dark:border-zinc-700 px-1.5 py-0.5 text-left text-xs text-zinc-700 dark:text-zinc-300 hover:border-indigo-400 hover:text-indigo-700"
                                        >
                                            {label || key}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
