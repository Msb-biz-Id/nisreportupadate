import { useMemo, useState } from 'react';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { SearchableSelect } from '@/Components/ui/searchable-select';

const unique = (list) => Array.from(new Set(list.filter(Boolean))).sort((a, b) => a.localeCompare(b));
const options = (all, list) => [{ value: 'all', label: all }, ...list.map((v) => ({ value: v, label: v }))];

/** State filter karyawan. `people` = daftar { name, employee_code, department, division }; pilihannya diambil dari daftar itu. */
export function useEmployeeFilter(people) {
    const [department, setDepartmentValue] = useState('all');
    const [division, setDivision] = useState('all');
    const [search, setSearch] = useState('');

    const departments = useMemo(() => unique(people.map((p) => p?.department)), [people]);
    // Divisi mengikuti departemen yang dipilih.
    const divisions = useMemo(
        () => unique(people.filter((p) => department === 'all' || p?.department === department).map((p) => p?.division)),
        [people, department],
    );
    const term = search.toLowerCase().trim();

    return {
        department, division, search, departments, divisions, setDivision, setSearch,
        setDepartment: (value) => { setDepartmentValue(value); setDivision('all'); },
        active: department !== 'all' || division !== 'all' || term !== '',
        matches: (p) =>
            (department === 'all' || p?.department === department) &&
            (division === 'all' || p?.division === division) &&
            (!term || `${p?.name} ${p?.employee_code}`.toLowerCase().includes(term)),
    };
}

export default function EmployeeFilter({ filter, withSearch = true }) {
    return (
        <>
            <div className="w-full sm:w-44">
                <SearchableSelect value={filter.department} onValueChange={filter.setDepartment} options={options('Semua Departemen', filter.departments)} clearable={false} className="h-8 text-xs" />
            </div>
            <div className="w-full sm:w-44">
                <SearchableSelect value={filter.division} onValueChange={filter.setDivision} options={options('Semua Divisi', filter.divisions)} clearable={false} className="h-8 text-xs" />
            </div>
            {withSearch && (
                <div className="relative w-full sm:w-52">
                    <Search className="absolute left-2.5 top-2 h-3.5 w-3.5 text-zinc-400" />
                    <Input value={filter.search} onChange={(e) => filter.setSearch(e.target.value)} placeholder="Cari nama / ID..." className="h-8 pl-8 text-xs" />
                </div>
            )}
        </>
    );
}
