<?php

namespace App\Http\Controllers;

use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /** Nama role ini dirujuk langsung oleh kode (akses brand, order, dashboard, notifikasi), jadi tidak boleh diganti. */
    private const SYSTEM_ROLES = [
        'superadmin', 'owner', 'supervisor', 'admin_brand', 'admin_reseller', 'admin_produksi', 'admin_keuangan',
        'admin_hcm', 'staff_hcm', 'admin_purchasing', 'staff_purchasing',
    ];

    /** "Admin HCM" -> "admin_hcm", dilakukan sebelum validasi agar nama kembar tertangkap. */
    private function normalizeName(Request $request): void
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => strtolower(preg_replace('/\s+/', '_', trim($request->input('name'))))]);
        }
    }

    public function index(Request $request)
    {
        Gate::authorize('user.assign-role');

        $roles = Role::withCount('users')
            ->orderBy('name')
            ->get()
            ->map(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => $role->users_count,
                    'permissions' => $role->permissions->pluck('name'),
                    'is_system' => in_array($role->name, self::SYSTEM_ROLES, true),
                ];
            });

        $permissions = Permission::orderBy('name')->get(['id', 'name']);

        $reports = array_merge(
            array_values(array_map(fn ($r) => [
                'slug' => $r['slug'],
                'name' => $r['label'],
                'group' => \App\Support\ReportRegistry::groups()[$r['group']] ?? ucfirst($r['group']),
            ], \App\Support\ReportRegistry::all())),
            [[
                'slug' => 'comparison',
                'name' => 'Comparison Multi-Brand',
                'group' => 'Keuangan',
            ]]
        );

        $reportVisibility = [];
        foreach ($roles as $role) {
            $setting = \App\Models\Settings\SystemSetting::get('report_visibility', $role['name']);
            if (!is_null($setting)) {
                $reportVisibility[$role['name']] = json_decode($setting, true) ?: [];
            } else {
                $defaults = [
                    'superadmin' => array_column($reports, 'slug'),
                    'owner' => array_column($reports, 'slug'),
                    'admin_brand' => [
                        'analisis-marketing', 'penjualan-produk', 'pelanggan', 'wilayah',
                        'jenis-po', 'status-po', 'monitoring-deadline', 'rijek', 'comparison'
                    ],
                    'admin_reseller' => [
                        'jenis-po', 'status-po', 'monitoring-deadline'
                    ],
                    'admin_keuangan' => [
                        'refund', 'pemasukan', 'pengeluaran', 'arus-kas-bank', 'comparison'
                    ],
                    'admin_produksi' => [
                        'status-po', 'monitoring-deadline', 'rijek'
                    ],
                ];
                $reportVisibility[$role['name']] = $defaults[$role['name']] ?? [];
            }
        }

        return Inertia::render('Settings/Roles', [
            'roles' => $roles,
            'all_permissions' => $permissions,
            'permission_modules' => PermissionCatalog::modules($permissions->pluck('name')),
            'reports' => $reports,
            'report_visibility' => $reportVisibility,
        ]);
    }

    public function updateReportVisibility(Request $request)
    {
        Gate::authorize('user.assign-role');

        $data = $request->validate([
            'role' => ['required', 'string', 'exists:roles,name'],
            'allowed_reports' => ['nullable', 'array'],
            'allowed_reports.*' => ['string'],
        ]);

        $role = $data['role'];
        $allowedReports = $data['allowed_reports'] ?? [];

        \App\Models\Settings\SystemSetting::set('report_visibility', $role, json_encode(array_values($allowedReports)));

        return redirect()->route('roles.index')->with('success', 'Hak akses laporan untuk role ' . $role . ' berhasil diperbarui.');
    }

    public function store(Request $request)
    {
        Gate::authorize('user.assign-role');
        $this->normalizeName($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
        ]);

        if (!empty($data['permissions'])) {
            $role->syncPermissions($data['permissions']);
        }

        return redirect()->route('roles.index')->with('success', 'Role baru berhasil dibuat.');
    }

    public function update(Request $request, Role $role)
    {
        Gate::authorize('user.assign-role');
        $this->normalizeName($request);

        // Prevent modifying the superadmin role names to avoid system lockout
        if ($role->name === 'superadmin') {
            $data = $request->validate([
                'permissions' => ['required', 'array'],
                'permissions.*' => ['string', 'exists:permissions,name'],
            ]);
        } else {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role->id)],
                'permissions' => ['nullable', 'array'],
                'permissions.*' => ['string', 'exists:permissions,name'],
            ]);

            if ($data['name'] !== $role->name && in_array($role->name, self::SYSTEM_ROLES, true)) {
                return back()->withErrors(['name' => 'Nama role bawaan sistem tidak dapat diganti. Izinnya tetap bisa diatur.']);
            }

            // Hak akses laporan disimpan per nama role, jadi ikut dipindahkan
            $reportSetting = \App\Models\Settings\SystemSetting::get('report_visibility', $role->name);
            if ($data['name'] !== $role->name && ! is_null($reportSetting)) {
                \App\Models\Settings\SystemSetting::set('report_visibility', $data['name'], $reportSetting);
            }

            $role->update([
                'name' => $data['name'],
            ]);
        }

        if (isset($data['permissions'])) {
            $role->syncPermissions($data['permissions']);
        }

        return redirect()->route('roles.index')->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(Role $role)
    {
        Gate::authorize('user.assign-role');

        if (in_array($role->name, ['superadmin', 'owner'], true)) {
            return back()->with('error', 'Role bawaan sistem tidak dapat dihapus.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Role tidak dapat dihapus karena masih digunakan oleh user.');
        }

        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role berhasil dihapus.');
    }
}
