import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { ChevronDown, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { cn, roleLabel } from '@/lib/utils';

const moduleNames = (mod) => mod.groups.flatMap((group) => group.permissions.map((perm) => perm.name));
const sameSet = (a, b) => a.length === b.length && a.every((item) => b.includes(item));
const slugify = (name) => name.trim().toLowerCase().replace(/\s+/g, '_');

const checkboxClass = 'mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-slate-400 text-primary focus:ring-2 dark:border-slate-500 dark:bg-transparent focus:ring-ring focus:ring-offset-0';

function CheckAll({ values, selected, onChange, label }) {
    const count = values.filter((value) => selected.includes(value)).length;
    return (
        <input
            type="checkbox"
            aria-label={label}
            title={label}
            checked={count === values.length}
            ref={(el) => { if (el) el.indeterminate = count > 0 && count < values.length; }}
            onChange={(e) => onChange(values, e.target.checked)}
            className={checkboxClass}
        />
    );
}

/** Satu modul: judul yang bisa dilipat, lalu satu baris per kelompok izin. */
function ModuleSection({ title, groups, selected, onChange, open, onToggle }) {
    const values = groups.flatMap((group) => group.items.map((item) => item.value));
    const active = values.filter((value) => selected.includes(value)).length;

    return (
        <section className="overflow-hidden rounded-lg border">
            <div className="flex items-center gap-3 bg-muted/50 px-4">
                <CheckAll values={values} selected={selected} onChange={onChange} label={`Pilih semua ${title}`} />
                <button type="button" onClick={onToggle} aria-expanded={open} className="flex min-w-0 flex-1 items-center gap-2 py-2.5 text-left focus-visible:outline-none focus-visible:underline">
                    <span className="truncate text-sm font-semibold">{title}</span>
                    <span className="shrink-0 text-xs tabular-nums text-muted-foreground">{active} dari {values.length}</span>
                    <ChevronDown className={cn('ml-auto h-4 w-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} />
                </button>
            </div>
            {open && (
                <div className="divide-y border-t">
                    {groups.map((group) => {
                        const groupValues = group.items.map((item) => item.value);
                        return (
                            <div key={group.title} className="grid gap-x-4 gap-y-1 px-4 py-2 md:grid-cols-[150px_minmax(0,1fr)] 2xl:grid-cols-[210px_minmax(0,1fr)]">
                                <label className="flex cursor-pointer items-start gap-3 self-start py-1.5 text-sm font-medium">
                                    <CheckAll values={groupValues} selected={selected} onChange={onChange} label={`Pilih semua ${group.title}`} />
                                    {group.title}
                                </label>
                                <div className="grid grid-cols-1 gap-x-1 pl-7 min-[480px]:grid-cols-[repeat(auto-fill,minmax(176px,1fr))] md:pl-0 2xl:grid-cols-[repeat(auto-fill,minmax(210px,1fr))]">
                                    {group.items.map((item) => {
                                        const checked = selected.includes(item.value);
                                        return (
                                            <label
                                                key={item.value}
                                                title={item.description || undefined}
                                                className={cn(
                                                    'flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-muted/60',
                                                    checked ? 'text-foreground' : 'text-muted-foreground',
                                                )}
                                            >
                                                <input
                                                    type="checkbox"
                                                    id={`toggle-${item.value}`}
                                                    checked={checked}
                                                    onChange={(e) => onChange([item.value], e.target.checked)}
                                                    className={checkboxClass}
                                                />
                                                <span className="min-w-0">{item.label}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </section>
    );
}

function RoleEditor({ role, modules, reports, savedReports, onDirtyChange, onRename, onDelete }) {
    const [permissions, setPermissions] = useState(role.permissions);
    const [allowedReports, setAllowedReports] = useState(savedReports);
    // Layar lebar: semua modul terbuka. HP: hanya modul pertama, supaya tidak panjang.
    const [closed, setClosed] = useState(() => (window.innerWidth < 768 ? [...modules.slice(1).map((mod) => mod.module), 'Laporan'] : []));
    const [search, setSearch] = useState('');
    const [saving, setSaving] = useState(false);

    const isSuperadmin = role.name === 'superadmin';
    const permissionsDirty = !sameSet(permissions, role.permissions);
    const reportsDirty = !sameSet(allowedReports, savedReports);
    const dirty = permissionsDirty || reportsDirty;
    const query = search.trim().toLowerCase();

    useEffect(() => {
        onDirtyChange(dirty);
        return () => onDirtyChange(false);
    }, [dirty]);

    function togglePermissions(names, on) {
        if (!on) {
            setPermissions((current) => current.filter((name) => !names.includes(name)));
            return;
        }
        // Izin HCM/Purchasing tidak berguna tanpa izin buka modulnya, jadi ikut dinyalakan
        const bases = modules
            .filter((mod) => mod.base && moduleNames(mod).some((name) => names.includes(name)))
            .map((mod) => mod.base);
        setPermissions((current) => [...new Set([...current, ...bases, ...names])]);
    }

    function toggleReports(slugs, on) {
        setAllowedReports((current) => (on ? [...new Set([...current, ...slugs])] : current.filter((slug) => !slugs.includes(slug))));
    }

    function saveReports() {
        router.put(route('roles.report-visibility.update'), { role: role.name, allowed_reports: allowedReports }, {
            preserveScroll: true,
            onFinish: () => setSaving(false),
        });
    }

    function save() {
        setSaving(true);
        if (!permissionsDirty) {
            saveReports();
            return;
        }
        let saved = false;
        router.put(route('roles.update', role.id), { name: role.name, permissions }, {
            preserveScroll: true,
            onSuccess: () => { saved = true; },
            onFinish: () => (saved && reportsDirty ? saveReports() : setSaving(false)),
        });
    }

    const matches = (item) => !query || `${item.value} ${item.label} ${item.description ?? ''}`.toLowerCase().includes(query);
    const sections = [
        ...modules.map((mod) => ({
            title: mod.module,
            selected: permissions,
            onChange: togglePermissions,
            groups: mod.groups.map((group) => ({
                title: group.title,
                items: group.permissions.map((perm) => ({ value: perm.name, label: perm.label, description: perm.description })),
            })),
        })),
        {
            title: 'Laporan',
            selected: allowedReports,
            onChange: toggleReports,
            groups: [...new Set(reports.map((report) => report.group))].map((title) => ({
                title,
                items: reports.filter((report) => report.group === title).map((report) => ({ value: report.slug, label: report.name })),
            })),
        },
    ]
        .map((section) => ({
            ...section,
            groups: section.groups.map((group) => ({ ...group, items: group.items.filter(matches) })).filter((group) => group.items.length > 0),
        }))
        .filter((section) => section.groups.length > 0);

    const toggleSection = (title) => setClosed((current) => (current.includes(title) ? current.filter((item) => item !== title) : [...current, title]));

    return (
        <div className="min-w-0">
            <div className="sticky top-[63px] z-10 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-t-xl border-b bg-card px-4 py-3 sm:px-5">
                <div className="min-w-0 flex-1">
                    <h2 className="truncate text-base font-semibold">{roleLabel(role.name)}</h2>
                    <p className="text-xs text-muted-foreground">
                        {dirty ? 'Ada perubahan yang belum disimpan' : `${role.users_count} user memakai role ini`}
                    </p>
                </div>
                {!role.is_system && !dirty && (
                    <div className="flex">
                        <Button variant="ghost" size="icon" onClick={onRename} title="Ganti nama role" aria-label="Ganti nama role">
                            <Pencil className="h-4 w-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            onClick={onDelete}
                            disabled={role.users_count > 0}
                            title={role.users_count > 0 ? 'Masih dipakai user, tidak dapat dihapus' : 'Hapus role'}
                            aria-label="Hapus role"
                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                        >
                            <Trash2 className="h-4 w-4" />
                        </Button>
                    </div>
                )}
                {!isSuperadmin && (
                    <div className="flex gap-2">
                        {dirty && (
                            <Button variant="outline" size="sm" disabled={saving} onClick={() => { setPermissions(role.permissions); setAllowedReports(savedReports); }}>
                                Batalkan
                            </Button>
                        )}
                        <Button size="sm" disabled={!dirty || saving} onClick={save}>{saving ? 'Menyimpan...' : 'Simpan'}</Button>
                    </div>
                )}
            </div>

            {isSuperadmin ? (
                <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                    Superadmin selalu punya semua izin dan semua laporan, jadi tidak ada yang perlu diatur.
                </p>
            ) : (
                <div className="space-y-3 p-4 sm:p-5">
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari izin atau laporan" aria-label="Cari izin atau laporan" className="pl-9" />
                    </div>
                    {sections.map((section) => (
                        <ModuleSection
                            key={section.title}
                            {...section}
                            open={!!query || !closed.includes(section.title)}
                            onToggle={() => toggleSection(section.title)}
                        />
                    ))}
                    {sections.length === 0 && (
                        <p className="py-12 text-center text-sm text-muted-foreground">Tidak ada yang cocok dengan "{search}".</p>
                    )}
                </div>
            )}
        </div>
    );
}

/** Dialog nama role: membuat role baru atau mengganti nama role buatan sendiri. */
function RoleNameDialog({ role, onClose, onSaved }) {
    const { data, setData, post, put, processing, errors } = useForm({ name: role ? roleLabel(role.name) : '' });

    function submit(e) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onSaved(slugify(data.name)) };
        role ? put(route('roles.update', role.id), options) : post(route('roles.store'), options);
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-md">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{role ? 'Ganti nama role' : 'Role baru'}</DialogTitle>
                        <DialogDescription>
                            {role ? 'Izin dan user pada role ini tidak berubah.' : 'Setelah dibuat, atur izinnya di halaman ini.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div>
                        <Label htmlFor="role-name">Nama role</Label>
                        <Input id="role-name" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Contoh: Supervisor Outlet" required autoFocus className="mt-1.5" />
                        {errors.name && <p className="mt-1.5 text-xs text-destructive">{errors.name}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose} disabled={processing}>Batal</Button>
                        <Button type="submit" disabled={processing}>{role ? 'Simpan nama' : 'Buat role'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ConfirmDialog({ title, description, confirmLabel, onConfirm, onClose }) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" onClick={onClose}>Kembali</Button>
                    <Button variant="destructive" onClick={onConfirm}>{confirmLabel}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function RolesIndex({ roles, permission_modules = [], reports = [], report_visibility = {} }) {
    const [selectedName, setSelectedName] = useState(() => (roles.find((role) => role.name !== 'superadmin') ?? roles[0])?.name);
    const [nameDialog, setNameDialog] = useState(null); // null | { role }
    const [deleting, setDeleting] = useState(null);
    const [pending, setPending] = useState(null); // tindakan yang menunggu konfirmasi "buang perubahan"
    const dirtyRef = useRef(false);

    const selected = roles.find((role) => role.name === selectedName) ?? roles[0];

    function leaveEditor(action) {
        dirtyRef.current ? setPending(() => action) : action();
    }

    const selectRole = (name) => name !== selected?.name && leaveEditor(() => setSelectedName(name));

    function destroy() {
        router.delete(route('roles.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) });
    }

    return (
        <AppLayout title="Role & Izin">
            <Head title="Role & Izin" />

            <div>
                <div className="grid gap-4 lg:grid-cols-[230px_minmax(0,1fr)]">
                    <select
                        value={selected?.name}
                        onChange={(e) => selectRole(e.target.value)}
                        aria-label="Pilih role"
                        className="h-11 w-full rounded-lg border border-input bg-background px-3 text-base focus:border-ring focus:ring-ring lg:hidden"
                    >
                        {roles.map((role) => <option key={role.id} value={role.name}>{roleLabel(role.name)} ({role.users_count} user)</option>)}
                    </select>

                    <Button variant="outline" onClick={() => leaveEditor(() => setNameDialog({ role: null }))} className="gap-1.5 lg:hidden">
                        <Plus className="h-4 w-4" /> Role baru
                    </Button>

                    <nav aria-label="Daftar role" className="hidden self-start rounded-xl border bg-card p-2 lg:sticky lg:top-20 lg:block">
                        <div className="flex items-center justify-between pb-1 pl-3">
                            <span className="text-sm font-semibold">Role</span>
                            <Button variant="ghost" size="sm" onClick={() => leaveEditor(() => setNameDialog({ role: null }))} className="gap-1 px-2 text-primary hover:text-primary">
                                <Plus className="h-4 w-4" /> Baru
                            </Button>
                        </div>
                        <ul className="space-y-0.5">
                            {roles.map((role) => {
                                const active = role.name === selected?.name;
                                return (
                                    <li key={role.id}>
                                        <button
                                            type="button"
                                            aria-current={active ? 'true' : undefined}
                                            onClick={() => selectRole(role.name)}
                                            className={cn(
                                                'flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                                active ? 'bg-primary/10 font-medium text-primary' : 'text-foreground hover:bg-muted/60',
                                            )}
                                        >
                                            <span className="truncate">{roleLabel(role.name)}</span>
                                            <span title={`${role.users_count} user`} className="text-xs font-normal tabular-nums text-muted-foreground">{role.users_count}</span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>

                    {selected && (
                        <div className="min-w-0 rounded-xl border bg-card">
                            <RoleEditor
                                key={selected.id}
                                role={selected}
                                modules={permission_modules}
                                reports={reports}
                                savedReports={report_visibility[selected.name] ?? []}
                                onDirtyChange={(dirty) => { dirtyRef.current = dirty; }}
                                onRename={() => leaveEditor(() => setNameDialog({ role: selected }))}
                                onDelete={() => setDeleting(selected)}
                            />
                        </div>
                    )}
                </div>
            </div>

            {nameDialog && (
                <RoleNameDialog
                    role={nameDialog.role}
                    onClose={() => setNameDialog(null)}
                    onSaved={(name) => { setSelectedName(name); setNameDialog(null); }}
                />
            )}
            {pending && (
                <ConfirmDialog
                    title="Buang perubahan?"
                    description={`Perubahan izin ${roleLabel(selected?.name)} belum disimpan.`}
                    confirmLabel="Buang perubahan"
                    onClose={() => setPending(null)}
                    onConfirm={() => { pending(); setPending(null); }}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={`Hapus role ${roleLabel(deleting.name)}?`}
                    description="Role dihapus permanen dan tidak dapat dikembalikan."
                    confirmLabel="Hapus role"
                    onClose={() => setDeleting(null)}
                    onConfirm={destroy}
                />
            )}
        </AppLayout>
    );
}
