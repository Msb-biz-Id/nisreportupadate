import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { FileSignature, Plus, Search } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import IssueLetterDialog from '@/Components/Hcm/IssueLetterDialog';
import IssuedLetterTable from '@/Components/Hcm/IssuedLetterTable';
import TemplateManager from './Partials/TemplateManager';
import NumberingSettings from './Partials/NumberingSettings';

export default function IssuedLettersIndex({ letters, filters, templates, employees, canManageTemplates, settings }) {
    const [tab, setTab] = useState('letters');
    const [isIssuing, setIsIssuing] = useState(false);
    const [search, setSearch] = useState(filters.search);

    const apply = (patch) => router.get(route('hcm.issued-letters.index'), { ...filters, search, ...patch }, { preserveState: true, replace: true });
    const tabs = [['letters', 'Surat Terbit'], ...(canManageTemplates ? [['templates', 'Template Surat'], ['numbering', 'Nomor Surat']] : [])];

    return (
        <AppLayout
            title="Surat Karyawan"
            header={
                <div className="flex items-center gap-2 min-w-0">
                    <FileSignature className="h-4 w-4 text-indigo-600 shrink-0" />
                    <span className="text-sm sm:text-base font-semibold truncate">Surat Karyawan</span>
                </div>
            }
        >
            <Head title="Surat Karyawan" />
            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-zinc-200 dark:border-zinc-800">
                    <div className="flex gap-1 overflow-x-auto" role="tablist">
                        {tabs.map(([id, label]) => (
                            <button
                                key={id}
                                type="button"
                                role="tab"
                                aria-selected={tab === id}
                                onClick={() => setTab(id)}
                                className={`whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium ${
                                    tab === id ? 'border-indigo-600 text-indigo-700 dark:text-indigo-300' : 'border-transparent text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-zinc-100'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    {tab === 'letters' && (
                        <Button onClick={() => setIsIssuing(true)} className="mb-2 bg-indigo-600 hover:bg-indigo-700 text-white">
                            <Plus className="h-4 w-4 mr-2" /> Buat Surat
                        </Button>
                    )}
                </div>

                {tab === 'letters' && (
                    <>
                        <div className="flex flex-col sm:flex-row gap-2">
                            <form
                                className="relative flex-1 sm:max-w-sm"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    apply({});
                                }}
                            >
                                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-zinc-400" />
                                <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nomor, nama, atau judul..." aria-label="Cari surat" className="pl-8" />
                            </form>
                            <Select value={filters.code} onValueChange={(code) => apply({ code })}>
                                <SelectTrigger className="sm:w-72" aria-label="Jenis surat"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua jenis surat</SelectItem>
                                    {templates.map((t) => (
                                        <SelectItem key={t.code} value={t.code}>{t.name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <IssuedLetterTable
                            letters={letters.data}
                            showEmployee
                            empty={filters.search || filters.code !== 'all' ? 'Tidak ada surat yang cocok dengan pencarian.' : 'Belum ada surat. Klik Buat Surat untuk menerbitkan yang pertama.'}
                        />
                        {letters.last_page > 1 && (
                            <div className="flex items-center justify-between text-sm text-zinc-500">
                                <span>Halaman {letters.current_page} dari {letters.last_page}</span>
                                <div className="flex gap-2">
                                    {[['Sebelumnya', letters.prev_page_url], ['Berikutnya', letters.next_page_url]].map(([label, url]) => (
                                        <Button key={label} variant="outline" size="sm" disabled={!url} asChild={!!url}>
                                            {url ? <Link href={url} preserveState>{label}</Link> : label}
                                        </Button>
                                    ))}
                                </div>
                            </div>
                        )}
                    </>
                )}
                {tab === 'templates' && <TemplateManager settings={settings} />}
                {tab === 'numbering' && <NumberingSettings settings={settings} />}
            </div>
            <IssueLetterDialog isOpen={isIssuing} onClose={() => setIsIssuing(false)} employees={employees} />
        </AppLayout>
    );
}
