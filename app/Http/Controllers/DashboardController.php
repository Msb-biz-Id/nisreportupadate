<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Support\BrandContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $service) {}

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $brandId = BrandContext::current($request);
        $role = $user->getRoleNames()->first();

        // User tanpa brand (mis. role baru khusus HCM/Purchasing) tidak punya data order untuk ditampilkan.
        // Jangan biarkan brand kosong: null berarti "semua brand" di sebagian query.
        if (! $brandId && ! $user->hasRole(BrandContext::CROSS_BRAND_ROLES)) {
            if ($user->can('hcm.view')) {
                return redirect()->route('hcm.dashboard.index');
            }
            if ($user->can('purchasing.view')) {
                return redirect()->route('purchasing.dashboard');
            }
        }

        $filterBrand = $request->string('brand_id')->toString() ?: null;

        $filters = [
            'date_filter' => $request->string('date_filter', 'bulanan')->toString(),
            'from' => $request->string('from')->toString() ?: null,
            'to' => $request->string('to')->toString() ?: null,
        ];

        // For admin_reseller: resolve to branch IDs (hub has no orders of its own)
        $effectiveIds = in_array($role, ['admin_reseller'])
            ? BrandContext::effectiveBrandIds($request)
            : null;

        $cacheKey = "dashboard:{$role}:{$user->id}:{$brandId}:{$filterBrand}:" . md5(json_encode($filters));

        $data = Cache::remember($cacheKey, 60, fn () => match ($role) {
            'superadmin' => [
                'view' => 'Superadmin',
                'stats' => $this->service->superadminStats($filterBrand ?: $brandId),
            ],
            'owner' => [
                'view' => 'Owner',
                'stats' => $this->service->ownerStats($user, $filterBrand ?: $brandId),
            ],
            // admin_produksi & admin_keuangan = lintas-brand (lihat semua brand + reseller)
            // null = tanpa filter brand → tampilkan semua
            'admin_produksi' => [
                'view' => 'AdminProduksi',
                'stats' => $this->service->adminProduksiStats($brandId),
            ],
            'admin_keuangan' => [
                'view' => 'Finance',
                'stats' => $this->service->financeStats($filterBrand ?: $brandId),
            ],
            'admin_brand' => [
                'view' => 'AdminBrand',
                'stats' => $this->service->adminBrandStats(BrandContext::queryScope($request), $filters),
            ],
            'admin_reseller' => [
                'view' => 'AdminBrand',
                // Pass array of branch IDs so hub context shows all branch data
                'stats' => $this->service->adminBrandStats($effectiveIds ?: BrandContext::queryScope($request), $filters),
            ],
            default => [
                'view' => 'AdminBrand',
                'stats' => $this->service->adminBrandStats(BrandContext::queryScope($request), $filters),
            ],
        });

        return Inertia::render('Dashboard', [
            'role' => $role ?? 'guest',
            'view' => $data['view'],
            'stats' => $data['stats'],
            'filters' => $filters,
        ]);
    }
}
