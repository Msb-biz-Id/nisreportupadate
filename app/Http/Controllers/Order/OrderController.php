<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Master\BahanKain;
use App\Models\Master\JenisProduk;
use App\Models\Master\JenisSetelan;
use App\Models\Master\PaketOrder;
use App\Models\Master\ModelProduksi;
use App\Models\Master\BankAccount;
use App\Models\Master\Customer;
use App\Models\Master\Iklan;
use App\Models\Master\JenisOrder;
use App\Models\Master\KategoriOrder;
use App\Models\Master\Logo;
use App\Models\Master\PolaJahitan;
use App\Models\Master\Printing;
use App\Models\Master\Progress;
use App\Models\Master\Product;
use App\Models\Master\Resleting;
use App\Models\Master\Size;
use App\Models\Master\SumberOrder;
use App\Models\Order\Invoice;
use App\Models\Order\InvoiceItem;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderNameset;
use App\Models\Order\OrderPayment;
use App\Services\NumberGenerator;
use App\Services\POStatusManager;
use App\Support\BrandContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Exports\POComprehensiveExport;
use Maatwebsite\Excel\Facades\Excel;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly POStatusManager $statusManager,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('order.view');

        $user             = $request->user();
        $brandId          = BrandContext::current($request);
        $canSeeMultiBrand = $user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi', 'admin_reseller', 'admin_brand']);

        $filterBrandId    = $request->string('brand_id')->toString();
        $userBrandIds     = $user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi'])
            ? null
            : $user->brands()->pluck('brands.id')->toArray();

        $effectiveId      = $this->getEffectiveId($user, $filterBrandId, $userBrandIds, $brandId, $request);
        $tab              = $request->string('tab', 'active')->toString();

        $query            = $this->getIndexQuery($request, $effectiveId, $tab, $user, $canSeeMultiBrand, $filterBrandId);
        $statusCounts     = $this->getStatusCounts($request, $effectiveId, $tab, $user, $canSeeMultiBrand, $filterBrandId);
        $archiveCounts    = $tab === 'archive' ? $this->getArchiveCounts($request, $effectiveId, $user, $canSeeMultiBrand, $filterBrandId) : null;

        $perPage = $request->integer('per_page', 25);
        if (!in_array($perPage, [10, 25, 50, 100, 250], true)) {
            $perPage = 25;
        }
        $orders = $query->paginate($perPage)->withQueryString();
        $orders->through(function (Order $order) {
            $coreItems = $order->items->filter(fn($i) => empty($i->is_addon));
            $hasAnyJmlAtasan = $coreItems->contains(fn($i) => $i->jml_atasan !== null && $i->jml_atasan !== '');
            $order->core_items_sum_quantity = (int) $coreItems->sum(function ($i) use ($hasAnyJmlAtasan) {
                if ($i->jml_atasan !== null && $i->jml_atasan !== '') {
                    return (int)$i->jml_atasan;
                }
                return $hasAnyJmlAtasan ? 0 : (int)$i->quantity;
            });

            $totalTagihan = $order->totalTagihan();
            $totalPaid = $order->totalPaid();
            $isLunas = (bool) ($order->is_lunas || $order->is_special_order);
            $sisa = $isLunas ? 0.0 : max(0.0, $totalTagihan - $totalPaid);
            if ($sisa <= 0.0) {
                $isLunas = true;
            }

            $order->total_paid = $totalPaid;
            $order->sisa_tagihan = $sisa;
            $order->is_lunas = $isLunas;

            return $order;
        });

        $brands          = $this->getBrandsList($user, $canSeeMultiBrand, $request);
        $visibleStatuses = $this->getVisibleStatuses($user, $tab);

        return Inertia::render('Order/Index', [
            'orders' => $orders,
            'filters' => [
                'q'         => $request->string('q')->toString(),
                'status'    => $request->string('status')->toString(),
                'brand_id'  => $request->string('brand_id')->toString(),
                'date_from' => $request->string('date_from')->toString(),
                'date_to'   => $request->string('date_to')->toString(),
                'tab'       => $tab,
                'per_page'  => $perPage,
            ],
            'statuses'     => $visibleStatuses,
            'archiveCounts' => $archiveCounts,
            'statusCounts' => $statusCounts,
            'brands'       => $brands,
            'can' => [
                'create'          => $user->can('order.create'),
                'update'          => $user->can('order.update'),
                'delete'          => $user->can('order.delete'),
                'publish'         => $user->can('order.publish'),
                'filter_by_brand' => $canSeeMultiBrand && count($brands) > 1,
            ],
        ]);
    }

    private function getEffectiveId(\App\Models\User $user, string $filterBrandId, ?array $userBrandIds, ?string $brandId, Request $request)
    {
        return match(true) {
            $user->hasRole(['admin_produksi', 'admin_keuangan']) => null,
            $user->hasRole('admin_reseller')  => BrandContext::effectiveBrandIds($request),
            $user->hasRole('admin_brand') && ($filterBrandId === 'all' || empty($filterBrandId))
                => $userBrandIds ?? $brandId,
            default => $brandId,
        };
    }

    private function getIndexQuery(Request $request, mixed $effectiveId, string $tab, \App\Models\User $user, bool $canSeeMultiBrand, string $filterBrandId): \Illuminate\Database\Eloquent\Builder
    {
        $query = Order::query()
            ->forBrand($effectiveId)
            ->with([
                'pelanggan:id,nama',
                'brand:id,nama_brand,kode',
                'paketOrder:id,nama,warna,prioritas',
                'items:id,order_id,is_addon,quantity,jml_atasan,subtotal',
                'payments.masterJenisPembayaran'
            ])
            ->withCount(['items', 'progressDetails'])
            ->withSum(['items as core_items_sum_quantity' => fn($q) => $q->where('is_addon', false)], 'quantity');

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('no_po', 'like', "%{$search}%")
                  ->orWhere('nama_po', 'like', "%{$search}%")
                  ->orWhereHas('pelanggan', fn ($x) => $x->where('nama', 'like', "%{$search}%"));
            });
        }

        if ($user->hasRole('admin_produksi')) {
            $query->where('status_po', '!=', 'draft');
        }

        if ($tab === 'archive') {
            // Default: show all archive (sudah_dikirim + selesai)
            // If a specific status filter is requested within archive, apply it
            $status = $request->string('status')->toString();
            if ($status && $status !== 'all' && in_array($status, ['sudah_dikirim', 'selesai'], true)) {
                $query->where('orders.status_po', $status);
            } else {
                $query->whereIn('orders.status_po', ['sudah_dikirim', 'selesai']);
            }
        } else {
            $query->whereNotIn('orders.status_po', ['sudah_dikirim', 'selesai']);

            $status = $request->string('status')->toString();
            if ($status && $status !== 'all') {
                if (in_array($status, ['sudah_dikirim', 'selesai'], true)) {
                    $query->whereRaw('1 = 0');
                } elseif ($status === 'delay') {
                    $today = now()->startOfDay()->format('Y-m-d');
                    $query->where(function ($q) use ($today) {
                        $q->where('orders.status_po', 'delay')
                          ->orWhere(function ($q2) use ($today) {
                              $q2->whereNotIn('orders.status_po', ['selesai_produksi', 'siap_dikirim', 'sudah_dikirim', 'selesai', 'draft'])
                                 ->whereRaw("DATE(COALESCE(orders.end_production_date, orders.deadline_customer)) < ?", [$today]);
                          });
                    });
                } elseif ($status === 'baru_masuk') {
                    $query->where('orders.status_po', 'published')
                          ->where(function ($q) {
                              $q->whereNull('orders.end_production_date')
                                ->orWhere(function ($q2) {
                                    $q2->where(function ($q3) {
                                        $q3->where('orders.is_repeat_order', 1)
                                           ->orWhereNotNull('orders.repeat_from_po_id');
                                    })
                                    ->whereColumn('orders.end_production_date', '<', 'orders.tanggal_masuk');
                                });
                          });
                } elseif ($status === 'review') {
                    $query->where('orders.status_po', 'published')
                          ->whereNotNull('orders.end_production_date')
                          ->where(function ($q) {
                              $q->where(function ($q2) {
                                  $q2->where('orders.is_repeat_order', 0)
                                     ->whereNull('orders.repeat_from_po_id');
                              })
                              ->orWhereColumn('orders.end_production_date', '>=', 'orders.tanggal_masuk');
                          });
                } else {
                    $query->where('orders.status_po', $status);
                }
            }
        }

        if ($canSeeMultiBrand && $filterBrandId && $filterBrandId !== 'all') {
            $query->where('orders.brand_id', $filterBrandId);
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->where('tanggal_masuk', '>=', $dateFrom . ' 00:00:00');
        }
        if ($dateTo = $request->string('date_to')->toString()) {
            $query->where('tanggal_masuk', '<=', $dateTo . ' 23:59:59');
        }

        /** @var \Illuminate\Database\Eloquent\Builder $query */
        $query = $query->orderByDesc('created_at');

        return $query;
    }

    private function getStatusCounts(Request $request, mixed $effectiveId, string $tab, \App\Models\User $user, bool $canSeeMultiBrand, string $filterBrandId): array
    {
        $baseQuery = Order::query()
            ->forBrand($effectiveId)
            ->when($user->hasRole('admin_produksi'), fn ($q) => $q->where('orders.status_po', '!=', 'draft'))
            ->when($canSeeMultiBrand && $filterBrandId && $filterBrandId !== 'all', fn ($q) => $q->where('orders.brand_id', $filterBrandId))
            ->when($request->string('q')->toString(), fn ($q, $v) => $q->where(function ($w) use ($v) {
                $w->where('no_po', 'like', "%{$v}%")->orWhere('nama_po', 'like', "%{$v}%");
            }))
            ->when($request->string('date_from')->toString(), fn ($q, $v) => $q->where('tanggal_masuk', '>=', $v . ' 00:00:00'))
            ->when($request->string('date_to')->toString(), fn ($q, $v) => $q->where('tanggal_masuk', '<=', $v . ' 23:59:59'))
            ->when($tab === 'archive', fn ($q) => $q->whereIn('orders.status_po', ['sudah_dikirim', 'selesai']))
            ->when($tab === 'active', fn ($q) => $q->whereNotIn('orders.status_po', ['sudah_dikirim', 'selesai']));

        $counts = (clone $baseQuery)
            ->selectRaw('status_po, count(*) as total')
            ->groupBy('status_po')
            ->pluck('total', 'status_po')
            ->map(fn ($total) => (int) $total)
            ->toArray();

        if ($tab === 'active') {
            $today = now()->startOfDay()->format('Y-m-d');
            $delayCount = (clone $baseQuery)
                ->where(function ($q) use ($today) {
                    $q->where('orders.status_po', 'delay')
                      ->orWhere(function ($q2) use ($today) {
                          $q2->whereNotIn('orders.status_po', ['selesai_produksi', 'siap_dikirim', 'sudah_dikirim', 'selesai', 'draft'])
                             ->whereRaw("DATE(COALESCE(orders.end_production_date, orders.deadline_customer)) < ?", [$today]);
                      });
                })
                ->count();
            $counts['delay'] = $delayCount;
            $counts['baru_masuk'] = (clone $baseQuery)
                ->where('orders.status_po', 'published')
                ->where(function ($q) {
                    $q->whereNull('orders.end_production_date')
                      ->orWhere(function ($q2) {
                          $q2->where(function ($q3) {
                              $q3->where('orders.is_repeat_order', 1)
                                 ->orWhereNotNull('orders.repeat_from_po_id');
                          })
                          ->whereColumn('orders.end_production_date', '<', 'orders.tanggal_masuk');
                      });
                })
                ->count();
            $counts['review'] = (clone $baseQuery)
                ->where('orders.status_po', 'published')
                ->whereNotNull('orders.end_production_date')
                ->where(function ($q) {
                    $q->where(function ($q2) {
                        $q2->where('orders.is_repeat_order', 0)
                           ->whereNull('orders.repeat_from_po_id');
                    })
                    ->orWhereColumn('orders.end_production_date', '>=', 'orders.tanggal_masuk');
                })
                ->count();
            unset($counts['published']);
        }

        return $counts;
    }

    private function getBrandsList(\App\Models\User $user, bool $canSeeMultiBrand, Request $request)
    {
        $brands = [];
        if ($canSeeMultiBrand) {
            if ($user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_produksi', 'admin_keuangan'])) {
                $brands = Brand::orderBy('nama_brand')->get(['id', 'nama_brand', 'kode']);
            } else {
                $effectiveBrandIds = BrandContext::effectiveBrandIds($request);
                $brands = Brand::whereIn('id', $effectiveBrandIds)
                    ->orderBy('nama_brand')
                    ->get(['id', 'nama_brand', 'kode']);
            }
        }
        return $brands;
    }

    private function getVisibleStatuses(\App\Models\User $user, string $tab): array
    {
        $statuses = ['draft', 'baru_masuk', 'review', 'on_progress', 'selesai_produksi', 'siap_dikirim', 'delay', 'hold'];
        if ($user->hasRole('admin_produksi')) {
            $statuses = array_values(array_filter($statuses, fn ($s) => $s !== 'draft'));
        }

        if ($tab === 'active') {
            return $statuses;
        } else {
            return ['sudah_dikirim', 'selesai'];
        }
    }

    private function getArchiveCounts(Request $request, mixed $effectiveId, \App\Models\User $user, bool $canSeeMultiBrand, string $filterBrandId): array
    {
        $baseQuery = Order::query()
            ->forBrand($effectiveId)
            ->when($user->hasRole('admin_produksi'), fn ($q) => $q->where('orders.status_po', '!=', 'draft'))
            ->when($canSeeMultiBrand && $filterBrandId && $filterBrandId !== 'all', fn ($q) => $q->where('orders.brand_id', $filterBrandId))
            ->when($request->string('q')->toString(), fn ($q, $v) => $q->where(function ($w) use ($v) {
                $w->where('no_po', 'like', "%{$v}%")->orWhere('nama_po', 'like', "%{$v}%");
            }))
            ->when($request->string('date_from')->toString(), fn ($q, $v) => $q->where('tanggal_masuk', '>=', $v . ' 00:00:00'))
            ->when($request->string('date_to')->toString(), fn ($q, $v) => $q->where('tanggal_masuk', '<=', $v . ' 23:59:59'))
            ->whereIn('orders.status_po', ['sudah_dikirim', 'selesai']);

        $counts = (clone $baseQuery)
            ->selectRaw('status_po, count(*) as total')
            ->groupBy('status_po')
            ->pluck('total', 'status_po')
            ->map(fn ($total) => (int) $total)
            ->toArray();

        return [
            'sudah_dikirim' => (int) ($counts['sudah_dikirim'] ?? 0),
            'selesai'       => (int) ($counts['selesai'] ?? 0),
            'total'         => (int) (($counts['sudah_dikirim'] ?? 0) + ($counts['selesai'] ?? 0)),
        ];
    }

    public function exportComprehensive(Request $request)
    {
        Gate::authorize('order.view');

        $user      = $request->user();
        $brandId   = BrandContext::current($request);
        $canSeeMultiBrand = $user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi', 'admin_reseller', 'admin_brand']);

        $filterBrandId = $request->string('brand_id')->toString();
        $userBrandIds  = $user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi'])
            ? null
            : $user->brands()->pluck('brands.id')->toArray();

        $effectiveId = match(true) {
            $user->hasRole(['admin_produksi', 'admin_keuangan']) => null,
            $user->hasRole('admin_reseller')  => BrandContext::effectiveBrandIds($request),
            $user->hasRole('admin_brand') && ($filterBrandId === 'all' || empty($filterBrandId))
                => $userBrandIds ?? $brandId,
            default => $brandId,
        };

        $statusPoCol = 'status_po';
        $ordersStatusPoCol = 'orders.status_po';
        $ordersBrandIdCol = 'orders.brand_id';
        $createdAtCol = 'created_at';

        $tab = $request->string('tab', 'active')->toString();

        $query = Order::query()
            ->forBrand($effectiveId)
            ->with([
                'brand:id,nama_brand,kode',
                'pelanggan:id,nama',
                'progressDetails.progress',
                'rijeks.progress',
                'payments.bank',
                'payments.masterJenisPembayaran'
            ]);

        if ($search = $request->string('q')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('no_po', 'like', "%{$search}%")
                  ->orWhere('nama_po', 'like', "%{$search}%")
                  ->orWhereHas('pelanggan', fn ($x) => $x->where('nama', 'like', "%{$search}%"));
            });
        }

        if ($user->hasRole('admin_produksi')) {
            $query->where($statusPoCol, '!=', 'draft');
        }

        $status = $request->string('status')->toString();
        if ($status && $status !== 'all') {
            $query->where($ordersStatusPoCol, $status);
        } else {
            if ($tab === 'archive') {
                $query->where($ordersStatusPoCol, 'sudah_dikirim');
            } else {
                $query->where($ordersStatusPoCol, '!=', 'sudah_dikirim');
            }
        }

        if ($canSeeMultiBrand && $filterBrandId && $filterBrandId !== 'all') {
            $query->where($ordersBrandIdCol, $filterBrandId);
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->where('tanggal_masuk', '>=', $dateFrom . ' 00:00:00');
        }
        if ($dateTo = $request->string('date_to')->toString()) {
            $query->where('tanggal_masuk', '<=', $dateTo . ' 23:59:59');
        }

        $orders = $query->orderByDesc($createdAtCol)->get()->all();

        $activeBrandId = BrandContext::current($request);
        $activeBrand = ($activeBrandId && $activeBrandId !== 'all') ? Brand::find($activeBrandId) : null;
        $primaryColor = ($activeBrand?->warna_primary)
            ?? \App\Models\Settings\SystemSetting::get('system', 'theme_color', '#a8001c');
        $hexColor = ltrim($primaryColor, '#');

        $filename = 'comprehensive-po-export-' . now()->format('Ymd-His') . '.xlsx';

        return Excel::download(
            new POComprehensiveExport('Master PO Export', $orders, $hexColor),
            $filename
        );
    }

    public function create(Request $request)
    {
        Gate::authorize('order.create');
        $user    = $request->user();
        $brandId = BrandContext::current($request);
        abort_unless(!empty($brandId), 400, 'Brand aktif belum dipilih');

        $masterBrandId = BrandContext::masterDataId($request, $brandId);

        $brandTypeCol = 'brand_type';
        $namaBrandCol = 'nama_brand';
        $resellerHubs = Brand::where($brandTypeCol, Brand::TYPE_RESELLER_HUB)
            ->where('parent_brand_id', $brandId)
            ->active()
            ->orderBy($namaBrandCol)
            ->get(['id', 'nama_brand', 'kode'])
            ->toArray();

        return Inertia::render('Order/Form', [
            'mode'    => 'create',
            'masters' => $this->mastersForForm($masterBrandId, $brandId),
            'order'   => null,
            'current_brand_id' => $brandId,
            // Untuk admin_reseller: kirim brand lain yang mereka kelola sebagai opsi di form
            'reseller_branches' => $user->hasRole('admin_reseller')
                ? $this->resolveResellerBrandsForForm($user, $brandId)
                : [],
            'is_reseller_hub' => $user->hasRole('admin_reseller') && $user->brands()->count() > 1,
            'reseller_hubs' => $resellerHubs,
        ]);
    }

    public function edit(Request $request, Order $order)
    {
        Gate::authorize('order.update');
        $this->guardBrandOwnership($request, $order);

        if (! $order->isDraft() && $order->isLocked()) {
            return redirect()->route('orders.show', $order->id)
                ->with('error', 'PO sudah ter-lock. Untuk edit, lakukan unlock dengan alasan dari halaman preview.');
        }

        $order->load(['items.namesets', 'items.polaJahitan', 'items.polaJahitanLengan', 'items.bahanKain', 'items.bahanKainBawahan', 'items.logo', 'payments.bank']);
        $order->bank_id = $order->invoices()->first()?->bank_id;

        $masterBrandId = BrandContext::masterDataId($request, $order->brand_id);

        $brandTypeCol = 'brand_type';
        $namaBrandCol = 'nama_brand';
        $resellerHubs = Brand::where($brandTypeCol, Brand::TYPE_RESELLER_HUB)
            ->where('parent_brand_id', $order->brand_id)
            ->active()
            ->orderBy($namaBrandCol)
            ->get(['id', 'nama_brand', 'kode'])
            ->toArray();

        return Inertia::render('Order/Form', [
            'mode' => 'edit',
            'masters' => $this->mastersForForm($masterBrandId, $order->brand_id),
            'order' => $order,
            'current_brand_id' => $order->brand_id,
            'reseller_branches' => [],
            'is_reseller_hub' => false,
            'reseller_hubs' => $resellerHubs,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('order.create');
        $brandId = BrandContext::current($request);
        abort_unless(!empty($brandId), 400);

        $data = $this->validatePayload($request);
        $user = $request->user();

        // Jika admin_reseller memilih brand lain dari dropdown, gunakan brand tersebut
        // (bisa hub independen lain seperti Pamos, Sfitt, dll)
        $effectiveBrandId = $brandId;
        if (! empty($data['branch_brand_id'])) {
            // Validasi: brand yang dipilih harus accessible oleh user ini
            $selectedBrand = Brand::find($data['branch_brand_id']);
            abort_unless(
                $selectedBrand && ($user->isSuperadmin() || $user->hasAccessToBrand($selectedBrand->id)),
                403, 'Tidak memiliki akses ke brand tersebut.'
            );
            $effectiveBrandId = $selectedBrand->id;
        }

        $brand = Brand::findOrFail($effectiveBrandId);

         $order = DB::transaction(function () use ($brand, $data, $user) {
            $order = Order::create([
                'brand_id' => $brand->id,
                'reseller_display_brand_id' => $data['reseller_display_brand_id'] ?? null,
                'no_po' => $this->numbers->generateOrderNumber($brand, $data['nama_po']),
                'nama_po' => $data['nama_po'],
                'status_po' => 'draft',
                'is_special_order' => $data['is_special_order'] ?? false,
                'is_free_ongkir' => ($data['tipe_pengiriman'] ?? '') === 'free_ongkir' || ($data['is_free_ongkir'] ?? false),
                'tipe_pengiriman' => $data['tipe_pengiriman'] ?? (($data['is_free_ongkir'] ?? false) ? 'free_ongkir' : 'ongkir'),
                'is_reseller_price' => $data['is_reseller_price'] ?? false,
                'ongkir' => (in_array(($data['tipe_pengiriman'] ?? ''), ['free_ongkir', 'pickup_cod'], true) || ($data['is_free_ongkir'] ?? false)) ? 0.0 : ($data['ongkir'] ?? 0.0),
                'voucher_discount_amount' => $data['voucher_discount_amount'] ?? 0.0,
                'tanggal_masuk' => $data['tanggal_masuk'],
                'deadline_customer' => $data['deadline_customer'],
                'kategori_order_id' => $data['kategori_order_id'] ?? null,
                'jenis_order_id' => $data['jenis_order_id'] ?? null,
                'sumber_order_id' => $data['sumber_order_id'] ?? null,
                'paket_order_id'   => $data['paket_order_id'] ?? null,
                'jenis_setelan_id' => $data['jenis_setelan_id'] ?? null,
                'model_produksi_id' => $data['model_produksi_id'] ?? null,
                'pelanggan_id' => $data['pelanggan_id'],
                'printing_ids' => $data['printing_ids'] ?? null,
                'iklan_id' => $data['iklan_id'] ?? null,
                'ekspedisi_id' => $data['ekspedisi_id'] ?? null,
                'nama_ekspedisi' => !empty($data['ekspedisi_id']) ? \App\Models\Master\Ekspedisi::find($data['ekspedisi_id'])?->nama : null,
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $user->id,
            ]);

            $this->syncItems($order, $data['items'] ?? []);
            $order->update(['total_tagihan' => $order->totalTagihan()]);

            $order->load('items');
            $totalTagihan = (float) $order->total_tagihan;
            $dp = 0;
            $diskonNominalFromOrder = (float) $order->items->sum('discount_amount');

            $isSpecial = (bool) $order->is_special_order;
            $biayaPengiriman = $order->is_free_ongkir ? 0.0 : (float) $order->ongkir;

            if ($isSpecial) {
                $invoiceTotalTagihan = 0.0;
                $diskonType = 'persen';
                $diskonValue = 100.0;
            } else {
                $invoiceTotalTagihan = $totalTagihan;
                $diskonType = $diskonNominalFromOrder > 0 ? 'nominal' : null;
                $diskonValue = $diskonNominalFromOrder > 0 ? $diskonNominalFromOrder : 0.0;
            }

            $invoice = Invoice::create([
                'brand_id'        => $order->brand_id,
                'order_id'        => $order->id,
                'invoice_number'  => $this->numbers->generateInvoiceNumber($brand, $order),
                'tanggal_terbit'  => $order->tanggal_masuk,
                'jatuh_tempo'     => $order->deadline_customer,
                'status'          => 'draft',
                'biaya_pengiriman' => $biayaPengiriman,
                'jasa_pengiriman'  => $order->nama_ekspedisi,
                'total_tagihan'   => $invoiceTotalTagihan,
                'bank_id'         => $data['bank_id'],
                'dp_amount'       => $dp,
                'sisa_pembayaran' => max(0, $invoiceTotalTagihan - $dp),
                'diskon_type'     => $diskonType,
                'diskon_value'    => $diskonValue,
                'voucher_discount_amount' => $order->voucher_discount_amount,
                'created_by'      => $user->id,
            ]);

            foreach ($order->items as $item) {
                $itemSubtotal = $isSpecial ? 0.0 : $item->subtotal;
                $itemDiscountType = $isSpecial ? 'persen' : $item->discount_type;
                $itemDiscountValue = $isSpecial ? 100.0 : $item->discount_value;
                $itemDiscountAmount = $isSpecial ? $item->subtotal : $item->discount_amount;

                InvoiceItem::create([
                    'invoice_id'   => $invoice->id,
                    'produk'       => $item->nama_produk . ($item->varian_label ? " ({$item->varian_label})" : '') . ((float)$item->harga_satuan === 0.0 ? ' (Bonus)' : ''),
                    'jumlah'       => $item->quantity,
                    'harga_satuan' => $item->harga_satuan,
                    'subtotal'     => $itemSubtotal,
                    'is_addon'     => (bool) $item->is_addon,
                    'discount_type' => $itemDiscountType,
                    'discount_value' => $itemDiscountValue,
                    'discount_amount' => $itemDiscountAmount,
                ]);
            }

            return $order;
        });

        if ($order->is_special_order) {
            \App\Services\Notifications\IdealNotificationService::dispatch('special_order_created', [
                'no_po' => $order->no_po,
                'brand_id' => $order->brand_id,
                'brand_nama' => $order->brand?->nama_brand ?? $order->brand_id,
                'action_url' => route('orders.show', $order->id)
            ]);
        }

        return redirect()->route('orders.show', $order->id)->with('success', 'PO draft berhasil dibuat.');
    }

    public function update(Request $request, Order $order)
    {
        Gate::authorize('order.update');
        $this->guardBrandOwnership($request, $order);

        if (! $order->isDraft() && $order->isLocked()) {
            abort(403, 'PO ter-lock');
        }

        $wasSpecial = (bool) $order->is_special_order;
        $data = $this->validatePayload($request);
        $user = $request->user();

        $versionManager = app(\App\Services\POVersionManager::class);

        // Ensure baseline version exists
        if ($order->versions()->count() === 0) {
            $versionManager->saveVersion($order, $user, 'Initial baseline state');
        }

        $oldSnapshot = $versionManager->buildSnapshot($order);

        DB::transaction(function () use ($order, $data, $user, $versionManager, $oldSnapshot) {
            $updateData = [
                'nama_po' => $data['nama_po'],
                'reseller_display_brand_id' => $data['reseller_display_brand_id'] ?? null,
                'is_special_order' => $data['is_special_order'] ?? false,
                'is_free_ongkir' => ($data['tipe_pengiriman'] ?? '') === 'free_ongkir' || ($data['is_free_ongkir'] ?? false),
                'tipe_pengiriman' => $data['tipe_pengiriman'] ?? (($data['is_free_ongkir'] ?? false) ? 'free_ongkir' : 'ongkir'),
                'is_reseller_price' => $data['is_reseller_price'] ?? false,
                'ongkir' => (in_array(($data['tipe_pengiriman'] ?? ''), ['free_ongkir', 'pickup_cod'], true) || ($data['is_free_ongkir'] ?? false)) ? 0.0 : ($data['ongkir'] ?? 0.0),
                'voucher_discount_amount' => $data['voucher_discount_amount'] ?? 0.0,
                'tanggal_masuk' => $data['tanggal_masuk'],
                'deadline_customer' => $data['deadline_customer'],
                'kategori_order_id' => $data['kategori_order_id'] ?? null,
                'jenis_order_id' => $data['jenis_order_id'] ?? null,
                'sumber_order_id' => $data['sumber_order_id'] ?? null,
                'paket_order_id'   => $data['paket_order_id'] ?? null,
                'jenis_setelan_id' => $data['jenis_setelan_id'] ?? null,
                'model_produksi_id' => $data['model_produksi_id'] ?? null,
                'pelanggan_id' => $data['pelanggan_id'],
                'printing_ids' => $data['printing_ids'] ?? null,
                'iklan_id' => $data['iklan_id'] ?? null,
                'ekspedisi_id' => $data['ekspedisi_id'] ?? null,
                'nama_ekspedisi' => !empty($data['ekspedisi_id']) ? \App\Models\Master\Ekspedisi::find($data['ekspedisi_id'])?->nama : null,
                'catatan' => $data['catatan'] ?? null,
                'updated_by' => $user->id,
            ];

            if ($order->isDraft()) {
                if ($order->is_repeat_order || !empty($order->repeat_from_po_id)) {
                    $updateData['start_production_date'] = null;
                    $updateData['end_production_date'] = null;
                } elseif (!empty($order->end_production_date)) {
                    if (\Carbon\Carbon::parse($order->end_production_date)->gt(\Carbon\Carbon::parse($data['deadline_customer']))) {
                        $updateData['end_production_date'] = $data['deadline_customer'];
                    }
                }
            }


            $cleanSlug = (string) str($data['nama_po'])->slug('-')->upper();
            $cleanSlug = substr($cleanSlug, 0, 30);
            $cleanSlug = rtrim($cleanSlug, '-');
            $expectedPrefix = "PO-{$order->brand->kode}-{$cleanSlug}";

            $namaPoChanged = (trim((string)$data['nama_po']) !== trim((string)$order->nama_po));
            $noPoMismatch = !empty($cleanSlug) && !str_starts_with($order->no_po, $expectedPrefix);

            if ($namaPoChanged || $noPoMismatch) {
                $parts = explode('-', $order->no_po);
                $lastPart = end($parts);
                if (is_numeric($lastPart)) {
                    $newNoPo = "PO-{$order->brand->kode}-{$cleanSlug}-{$lastPart}";
                } else {
                    $newNoPo = $this->numbers->generateOrderNumber($order->brand, $data['nama_po']);
                }
                $updateData['no_po'] = $newNoPo;
            }

            $order->update($updateData);

            if (($namaPoChanged || $noPoMismatch) && isset($newNoPo)) {
                $newInvNum = str_starts_with($newNoPo, 'PO-') ? ('INV-' . substr($newNoPo, 3)) : ('INV-' . $newNoPo);
                $order->invoices()->update(['invoice_number' => $newInvNum]);
            }

            $this->syncItems($order, $data['items'] ?? []);
            $order->load('items');
            $order->update(['total_tagihan' => $order->totalTagihan()]);

            // Sync invoice
            /** @var Invoice|null $invoice */
            $invoice = $order->invoices()->first();
            if ($invoice) {
                $invoice->items()->delete();
                foreach ($order->items as $item) {
                    InvoiceItem::create([
                        'invoice_id'   => $invoice->id,
                        'produk'       => $item->nama_produk . ($item->varian_label ? " ({$item->varian_label})" : '') . ((float)$item->harga_satuan === 0.0 ? ' (Bonus)' : ''),
                        'jumlah'       => $item->quantity,
                        'harga_satuan' => $item->harga_satuan,
                        'subtotal'     => $item->subtotal,
                        'is_addon'     => (bool) $item->is_addon,
                        'discount_type' => $item->discount_type,
                        'discount_value' => $item->discount_value,
                        'discount_amount' => $item->discount_amount,
                    ]);
                }

                $totalTagihan = $order->totalTagihan();
                $totalPaid = $order->totalPaid();
                $newSisa = max(0, $totalTagihan - $totalPaid);

                $diskonNominalFromOrder = (float) $order->items->sum('discount_amount');

                if ($order->is_special_order) {
                    $diskonType = 'persen';
                    $diskonValue = 100.0;
                } else {
                    $diskonType = $diskonNominalFromOrder > 0 ? 'nominal' : null;
                    $diskonValue = $diskonNominalFromOrder > 0 ? $diskonNominalFromOrder : 0.0;
                }

                $invoice->update([
                    'biaya_pengiriman' => $order->is_free_ongkir ? 0.0 : (float) $order->ongkir,
                    'jasa_pengiriman' => $order->nama_ekspedisi,
                    'total_tagihan' => $totalTagihan,
                    'total_bayar' => $totalPaid,
                    'sisa_pembayaran' => $newSisa,
                    'status' => $newSisa <= 0 ? 'paid' : $invoice->status,
                    'bank_id' => $data['bank_id'],
                    'tanggal_terbit' => $order->tanggal_masuk,
                    'jatuh_tempo' => $order->deadline_customer,
                    'diskon_type'     => $diskonType,
                    'diskon_value'    => $diskonValue,
                    'voucher_discount_amount' => $order->voucher_discount_amount,
                ]);
            }

            // Invoice lain milik order yang sama tetap ikut tersinkron
            $extraInvoices = $order->invoices()
                ->when($invoice, fn ($q) => $q->where('id', '!=', $invoice->id))
                ->get();
            foreach ($extraInvoices as $extraInvoice) {
                $extraInvoice->syncWithOrder();
            }

            // Save new version and log unified changes
            $changeReason = $data['change_reason'] ?? 'Pembaruan detail PO';
            $order->load(['items.namesets']);
            $versionManager->saveVersion($order, $user, $changeReason);

            $newSnapshot = $versionManager->buildSnapshot($order);
            $versionManager->logChanges($order, $user, $oldSnapshot, $newSnapshot, $changeReason);
        });

        if ($order->is_special_order && ! $wasSpecial) {
            \App\Services\Notifications\IdealNotificationService::dispatch('special_order_created', [
                'no_po' => $order->no_po,
                'brand_id' => $order->brand_id,
                'brand_nama' => $order->brand?->nama_brand ?? $order->brand_id,
                'action_url' => route('orders.show', $order->id)
            ]);
        }

        return redirect()->route('orders.show', $order->id)->with('success', 'PO berhasil diperbarui.');
    }

    public function getVersionComparison(Request $request, Order $order)
    {
        Gate::authorize('order.view');
        $this->guardBrandOwnership($request, $order);

        $v1Number = (int) $request->query('v1');
        $v2Number = (int) $request->query('v2');

        $v1 = $order->versions()->where('version', $v1Number)->firstOrFail();
        $v2 = $order->versions()->where('version', $v2Number)->firstOrFail();

        $versionManager = app(\App\Services\POVersionManager::class);
        $diffs = $versionManager->compareSnapshots($v1->metadata, $v2->metadata);

        return response()->json([
            'v1' => [
                'version' => $v1->version,
                'creator' => $v1->creator?->name,
                'created_at' => $v1->created_at->toIso8601String(),
                'change_reason' => $v1->change_reason,
            ],
            'v2' => [
                'version' => $v2->version,
                'creator' => $v2->creator?->name,
                'created_at' => $v2->created_at->toIso8601String(),
                'change_reason' => $v2->change_reason,
            ],
            'diffs' => $diffs,
        ]);
    }

    public function show(Request $request, Order $order)
    {
        Gate::authorize('order.view');
        $this->guardBrandOwnership($request, $order);

        if ($request->user()->hasRole('admin_produksi') && $order->status_po === 'draft') {
            abort(403, 'Draft PO tidak dapat diakses oleh Admin Produksi.');
        }

        $order->load([
            'brand', 'pelanggan', 'kategoriOrder', 'jenisOrder', 'sumberOrder', 'paketOrder', 'iklan',
            'items.namesets.size', 'items.namesets.sizeCelana',
            'items.bahanKain', 'items.bahanKainBawahan',
            'items.logo', 'items.printing', 'items.resleting',
            'items.polaJahitan', 'items.polaJahitanLengan',
            'items.jenisProduk', 'items.jenisSetelan', 'items.modelProduksi',
            'payments.bank', 'payments.recorder', 'payments.verifier', 'payments.masterJenisPembayaran',
            'progressDetails.progress', 'progressDetails.updater',
            'rijeks.progress', 'rijeks.creator',
            'lockStatus.lockedBy', 'lockStatus.unlockRequestedBy.roles', 'lockStatus.relockRequestedBy.roles',
            'changeLogs.changer.roles',
            'invoices',
            'refunds.creator', 'refunds.publisher',
            'repeats', 'repeatFrom',
        ]);

        $this->resolveItemNamesInBatch($order);

        if ($order->invoices->isEmpty()) {
            try {
                DB::transaction(function () use ($order) {
                    $brand = $order->brand;
                    $totalTagihan = (float) $order->totalTagihan();
                    $dp = 0.0;
                    $diskonNominalFromOrder = (float) $order->items->sum('discount_amount');

                    $isSpecial = (bool) $order->is_special_order;
                    $biayaPengiriman = $order->is_free_ongkir ? 0.0 : (float) $order->ongkir;

                    if ($isSpecial) {
                        // PO Support/Special gratis 100%: tagihan invoice selalu 0
                        $invoiceTotalTagihan = 0.0;
                        $diskonType = 'persen';
                        $diskonValue = 100.0;
                    } else {
                        $invoiceTotalTagihan = $totalTagihan;
                        $diskonType = $diskonNominalFromOrder > 0 ? 'nominal' : null;
                        $diskonValue = $diskonNominalFromOrder > 0 ? $diskonNominalFromOrder : 0.0;
                    }

                    $bank = BankAccount::where('brand_id', $order->brand_id)->active()->first();
                    $bankId = $bank?->id;

                    $invoice = Invoice::create([
                        'brand_id'        => $order->brand_id,
                        'order_id'        => $order->id,
                        'invoice_number'  => $this->numbers->generateInvoiceNumber($brand, $order),
                        'tanggal_terbit'  => $order->tanggal_masuk ?: now()->toDateString(),
                        'jatuh_tempo'     => $order->deadline_customer ?: now()->addDays(7)->toDateString(),
                        'status'          => $order->status_po === 'draft' ? 'draft' : 'published',
                        'biaya_pengiriman' => $biayaPengiriman,
                        'total_tagihan'   => $invoiceTotalTagihan,
                        'bank_id'         => $bankId,
                        'dp_amount'       => $dp,
                        'sisa_pembayaran' => max(0, $invoiceTotalTagihan - $dp),
                        'diskon_type'     => $diskonType,
                        'diskon_value'    => $diskonValue,
                        'voucher_discount_amount' => $order->voucher_discount_amount,
                        'created_by'      => $order->created_by ?: 1,
                    ]);

                    foreach ($order->items as $item) {
                        $itemSubtotal = $isSpecial ? 0.0 : $item->subtotal;
                        $itemDiscountType = $isSpecial ? 'persen' : $item->discount_type;
                        $itemDiscountValue = $isSpecial ? 100.0 : $item->discount_value;
                        $itemDiscountAmount = $isSpecial ? $item->subtotal : $item->discount_amount;

                        InvoiceItem::create([
                            'invoice_id'   => $invoice->id,
                            'produk'       => $item->nama_produk . ($item->varian_label ? " ({$item->varian_label})" : '') . ((float)$item->harga_satuan === 0.0 ? ' (Bonus)' : ''),
                            'harga_satuan' => $isSpecial ? 0.0 : $item->harga_satuan,
                            'jumlah'       => $item->quantity,
                            'subtotal'     => $itemSubtotal,
                            'discount_type'   => $itemDiscountType,
                            'discount_value'  => $itemDiscountValue,
                            'discount_amount' => $itemDiscountAmount,
                        ]);
                    }
                });
                $order->load('invoices');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Failed to repair missing invoice for order {$order->id}: " . $e->getMessage());
            }
        }

        $printings = collect();
        if (!empty($order->printing_ids)) {
            $printings = Printing::whereIn('id', $order->printing_ids)->get(['id', 'nama']);
        }

        $brandId = $order->brand_id;
        $brandIdCol = 'brand_id';
        $bankCol = 'bank';
        $namaCol = 'nama';
        $banks = BankAccount::active()->where($brandIdCol, BrandContext::masterDataId($request, $brandId))->orderBy($bankCol)->get(['id', 'bank', 'atas_nama', 'nomor_rekening']);
        $jenis_pembayarans = \App\Models\Finance\MasterJenisPembayaran::active()->orderBy($namaCol)->get(['id', 'nama', 'tipe_keuangan', 'efek_tagihan', 'deskripsi']);

        // Computed DP info — frontend uses these exact values to stay in sync with backend
        $minDpPct      = $order->brand ? (float) ($order->brand->min_dp_percentage ?? 0.50) : 0.50;
        $computedTotal = (float) $order->totalTagihan();
        $computedPaid  = (float) $order->totalPaid();

        $versions = $order->versions()->with('creator:id,name')->orderBy('version', 'desc')->get();

        return Inertia::render('Order/Preview', [
            'order' => $order,
            'printings' => $printings,
            'banks' => $banks,
            'jenis_pembayarans' => $jenis_pembayarans,
            'versions' => $versions,
            'ekspedisis' => \App\Models\Master\Ekspedisi::active()->orderBy('nama')->get(['id', 'nama']),
            'dp_info' => [
                'total_tagihan'    => $computedTotal,
                'total_paid'       => $computedPaid,
                'min_dp_percentage' => $minDpPct,
                'min_dp'           => $computedTotal * $minDpPct,
                'is_sufficient'    => $computedPaid >= ($computedTotal * $minDpPct) || $order->is_dp_bypassed,
            ],
            'can' => [
                'edit' => $request->user()->can('order.update') && ($order->isDraft() || ! $order->isLocked()),
                'delete' => $request->user()->can('order.delete') && $order->isDraft(),
                'publish' => $request->user()->can('order.publish') && $order->isDraft(),
                'unlock' => $order->status_po === 'selesai'
                    ? $request->user()->isSuperadmin()
                    : $request->user()->can('order.lock-unlock'),
                'bypass_dp' => $request->user()->hasRole('superadmin') || $request->user()->hasRole('owner') || $request->user()->hasRole('admin_keuangan'),
                'repeat' => $request->user()->can('order.create') && ! $order->isDraft(),
                'manage_invoice' => $request->user()->can('finance.manage-invoice'),
                'delete_payment' => $request->user()->can('finance.manage-invoice') && !$request->user()->hasRole('admin_brand'),
                'edit_payment' => $request->user()->can('finance.manage-invoice') && !$request->user()->hasRole('admin_brand'),
                'add_payment' => ! $request->user()->hasRole('admin_produksi'),
                'edit_timeline' => $request->user()->hasRole('admin_produksi'),
                'mark_lunas' => $request->user()->isSuperadmin() || $request->user()->hasRole('admin_keuangan'),
                'hold' => $request->user()->can('production.update-progress'),
            ],
        ]);
    }

    public function publish(Request $request, Order $order)
    {
        Gate::authorize('order.publish');
        $this->guardBrandOwnership($request, $order);
        abort_unless($order->isDraft(), 422, 'PO sudah diterbitkan.');
        abort_if($order->items()->count() === 0, 422, 'PO tanpa produk tidak bisa diterbitkan.');

        if (!app()->environment('testing') && !$order->isFreeOngkir() && !$order->isPickupCod() && (float)$order->ongkir <= 0) {
            return back()->with('error', 'PO tidak bisa diterbitkan. Harap edit PO terlebih dahulu untuk mengisi Biaya Ongkir atau memilih Gratis Ongkir / Ambil di Tempat.');
        }

        // DP check: total verified payments must reach the brand's minimum DP percentage.
        // Invoice is NOT required — production can start once DP is validated by admin keuangan.
        $brand = $order->brand;
        $minDpPercentage = $brand ? (float) ($brand->min_dp_percentage ?? 0.50) : 0.50;

        $totalTagihan = (float) $order->totalTagihan();
        $totalPaid    = (float) $order->totalPaid();
        $minDp        = $totalTagihan * $minDpPercentage;
        $minDpPercent = number_format($minDpPercentage * 100, 0) . '%';

        if ($order->is_special_order) {
            if (! $order->is_dp_bypassed) {
                return back()->with('error', 'PO tidak bisa diterbitkan. Untuk Special Order, silakan hubungi Admin Keuangan untuk menyetujui/melakukan bypass terlebih dahulu.');
            }
        } else {
            if ($totalPaid < $minDp && ! $order->is_dp_bypassed) {
                return back()->with('error',
                    'PO tidak bisa diterbitkan. Pembayaran terverifikasi Rp ' .
                    number_format($totalPaid, 0, ',', '.') .
                    ' belum mencapai minimal ' . $minDpPercent . ' DP (Rp ' .
                    number_format($minDp, 0, ',', '.') . '). ' .
                    'Minta Admin Keuangan memvalidasi pembayaran DP atau lakukan bypass.'
                );
            }
        }

        $this->statusManager->publish($order, $request->user());

        \App\Services\CacheService::forgetProductionViews($order->brand_id);
        \App\Services\CacheService::forgetDashboard();

        \App\Services\ActivityLogger::log('publish', 'order', $order, "Publish PO {$order->no_po}");
        \App\Services\Notifications\IdealNotificationService::dispatch('order_published', [
            'no_po' => $order->no_po,
            'brand_id' => $order->brand_id,
            'brand_nama' => $order->brand?->nama_brand ?? $order->brand_id,
            'action_url' => route('orders.show', $order->id)
        ]);

        return back()->with('success', 'PO berhasil diterbitkan dan masuk ke dashboard produksi.');
    }

    public function complete(Request $request, Order $order)
    {
        Gate::authorize('order.update');
        $this->guardBrandOwnership($request, $order);

        $user = $request->user();
        if (!$user->hasRole(['admin_brand', 'admin_reseller', 'owner', 'superadmin'])) {
            return back()->with('error', 'Hanya Admin Brand atau Admin Reseller yang dapat menyelesaikan pesanan.');
        }

        if ($order->status_po !== 'sudah_dikirim') {
            return back()->with('error', 'Pesanan hanya dapat diselesaikan jika statusnya Sudah Dikirim.');
        }

        if (!$order->is_lunas && !$order->is_special_order) {
            return back()->with('error', 'Pesanan hanya dapat diselesaikan jika sudah Lunas.');
        }

        $hasActiveRefunds = $order->refunds()->whereIn('status', ['draft', 'pending_review', 'approved'])->exists();
        if ($hasActiveRefunds) {
            return back()->with('error', 'Pesanan tidak dapat diselesaikan karena masih terdapat klaim refund aktif.');
        }

        DB::transaction(function () use ($order, $user) {
            $completedAt = now();
            $customerDaysLate = 0;
            if ($order->deadline_customer) {
                $deadlineDate = \Carbon\Carbon::parse($order->deadline_customer)->startOfDay();
                $finishDate = \Carbon\Carbon::parse($completedAt)->startOfDay();
                $diffDays = (int) $deadlineDate->diffInDays($finishDate, false);
                $customerDaysLate = $diffDays > 0 ? $diffDays : 0;
            }

            $order->update([
                'status_po' => 'selesai',
                'completed_at' => $completedAt,
                'customer_days_late' => $customerDaysLate,
                'days_late_on_completion' => $customerDaysLate,
                'was_delayed_on_completion' => $customerDaysLate > 0,
            ]);

            \App\Models\Order\POChangeLog::where('order_id', $order->id)->delete();

            \App\Services\ActivityLogger::log('complete', 'order', $order, "Selesaikan PO {$order->no_po}");
        });
        try {
            \App\Services\Notifications\IdealNotificationService::dispatch('order_completed', [
                'no_po' => $order->no_po,
                'brand_id' => $order->brand_id,
                'brand_nama' => $order->brand?->nama_brand ?? $order->brand_id,
                'action_url' => route('orders.show', $order->id)
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to dispatch order_completed notification: {$e->getMessage()}", [
                'order_id' => $order->id,
                'exception' => $e
            ]);
        }

        return back()->with('success', 'PO berhasil diselesaikan.');
    }

    public function repeat(Request $request, Order $order)
    {
        Gate::authorize('order.create');
        $this->guardBrandOwnership($request, $order);

        $request->validate([
            'nama_po'           => ['nullable', 'string', 'max:255'],
            'tanggal_masuk'     => ['nullable', 'date'],
            'deadline_customer' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        $brand = $order->brand;

        $newNamaPo = trim((string) $request->input('nama_po', ''));
        if (empty($newNamaPo)) {
            $newNamaPo = $order->nama_po;
        }

        // Tanggal Masuk PO Baru (default: hari ini)
        $newTanggalMasukStr = $request->input('tanggal_masuk') ?: now()->toDateString();
        $newTanggalMasuk = \Carbon\Carbon::parse($newTanggalMasukStr)->startOfDay();

        // Hitung durasi/lead time dari PO lama jika ada
        $leadDays = 14;
        if ($order->tanggal_masuk && $order->deadline_customer) {
            $origLead = (int) \Carbon\Carbon::parse($order->tanggal_masuk)->startOfDay()
                ->diffInDays(\Carbon\Carbon::parse($order->deadline_customer)->startOfDay(), false);
            if ($origLead > 0) {
                $leadDays = $origLead;
            }
        }

        // Hitung deadline customer baru
        if ($request->filled('deadline_customer')) {
            $newDeadlineCustomer = \Carbon\Carbon::parse($request->input('deadline_customer'))->startOfDay()->toDateString();
        } else {
            $newDeadlineCustomer = $newTanggalMasuk->copy()->addDays($leadDays)->toDateString();
        }

        $newOrder = DB::transaction(function () use (
            $order, $user, $brand, $newNamaPo,
            $newTanggalMasuk, $newDeadlineCustomer
        ) {
            $clone = $order->replicate([
                'no_po', 'nama_po', 'status_po', 'is_repeat_order', 'repeat_from_po_id',
                'published_at', 'published_by', 'created_at', 'updated_at',
                'tanggal_masuk', 'deadline_customer', 'start_production_date', 'end_production_date',
                'packing_completed_at', 'completed_at',
                'production_days_late', 'customer_days_late',
                'was_delayed_on_completion', 'days_late_on_completion',
                'no_resi',
                'is_lunas', 'lunas_at', 'lunas_by',
                'is_dp_bypassed', 'dp_bypassed_at', 'dp_bypassed_by',
            ]);
            $clone->nama_po = $newNamaPo;
            $clone->no_po = $this->numbers->generateOrderNumber($brand, $newNamaPo);
            $clone->status_po = 'draft';
            $clone->is_repeat_order = true;
            $clone->repeat_from_po_id = $order->id;
            $clone->tanggal_masuk = $newTanggalMasuk->toDateString();
            $clone->deadline_customer = $newDeadlineCustomer;
            $clone->start_production_date = null;
            $clone->end_production_date = null; // Timeline dan deadline produksi diatur oleh tim produksi seperti biasanya
            $clone->packing_completed_at = null;
            $clone->completed_at = null;
            $clone->production_days_late = 0;
            $clone->customer_days_late = 0;
            $clone->was_delayed_on_completion = false;
            $clone->days_late_on_completion = 0;
            $clone->no_resi = null;
            $clone->is_lunas = false;
            $clone->lunas_at = null;
            $clone->lunas_by = null;
            $clone->is_dp_bypassed = false;
            $clone->dp_bypassed_at = null;
            $clone->dp_bypassed_by = null;
            $clone->published_at = null;
            $clone->published_by = null;
            $clone->created_by = $user->id;
            $clone->updated_by = null;
            $clone->save();

            foreach ($order->items as $item) {
                $newItem = $item->replicate(['order_id']);
                $newItem->order_id = $clone->id;
                $newItem->save();

                foreach ($item->namesets as $ns) {
                    $newNs = $ns->replicate(['order_item_id']);
                    $newNs->order_item_id = $newItem->id;
                    $newNs->save();
                }
            }
            $clone->update(['total_tagihan' => $clone->items()->sum('subtotal')]);

            // Create new invoice for the repeat order
            $parentInvoice = $order->invoices()->first();
            $bankId = $parentInvoice?->bank_id;

            $clone->load('items');
            $totalTagihan = (float) $clone->total_tagihan;
            $dp = 0.0;
            $diskonNominalFromOrder = (float) $clone->items->sum('discount_amount');

            $isSpecial = (bool) $clone->is_special_order;
            $biayaPengiriman = $clone->is_free_ongkir ? 0.0 : (float) $clone->ongkir;

            if ($isSpecial) {
                $invoiceTotalTagihan = $biayaPengiriman;
                $diskonType = 'persen';
                $diskonValue = 100.0;
            } else {
                $invoiceTotalTagihan = $totalTagihan;
                $diskonType = $diskonNominalFromOrder > 0 ? 'nominal' : null;
                $diskonValue = $diskonNominalFromOrder > 0 ? $diskonNominalFromOrder : 0.0;
            }

            $invoice = Invoice::create([
                'brand_id'        => $clone->brand_id,
                'order_id'        => $clone->id,
                'invoice_number'  => $this->numbers->generateInvoiceNumber($brand, $clone),
                'tanggal_terbit'  => $clone->tanggal_masuk,
                'jatuh_tempo'     => $clone->deadline_customer,
                'status'          => 'draft',
                'biaya_pengiriman' => $biayaPengiriman,
                'total_tagihan'   => $invoiceTotalTagihan,
                'bank_id'         => $bankId,
                'dp_amount'       => $dp,
                'sisa_pembayaran' => max(0, $invoiceTotalTagihan - $dp),
                'diskon_type'     => $diskonType,
                'diskon_value'    => $diskonValue,
                'voucher_discount_amount' => $clone->voucher_discount_amount,
                'created_by'      => $user->id,
            ]);

            foreach ($clone->items as $newItem) {
                $itemSubtotal = $isSpecial ? 0.0 : $newItem->subtotal;
                $itemDiscountType = $isSpecial ? 'persen' : $newItem->discount_type;
                $itemDiscountValue = $isSpecial ? 100.0 : $newItem->discount_value;
                $itemDiscountAmount = $isSpecial ? $newItem->subtotal : $newItem->discount_amount;

                InvoiceItem::create([
                    'invoice_id'   => $invoice->id,
                    'produk'       => $newItem->nama_produk . ($newItem->varian_label ? " ({$newItem->varian_label})" : '') . ((float)$newItem->harga_satuan === 0.0 ? ' (Bonus)' : ''),
                    'harga_satuan' => $isSpecial ? 0.0 : $newItem->harga_satuan,
                    'jumlah'       => $newItem->quantity,
                    'subtotal'     => $itemSubtotal,
                    'discount_type'   => $itemDiscountType,
                    'discount_value'  => $itemDiscountValue,
                    'discount_amount' => $itemDiscountAmount,
                ]);
            }

            return $clone;
        });

        \App\Services\CacheService::forgetProductionViews($brand->id);
        \App\Services\CacheService::forgetDashboard();

        return redirect()->route('orders.edit', $newOrder->id)
            ->with('success', 'PO baru hasil repeat order. Silakan review & terbitkan.');
    }

    public function destroy(Request $request, Order $order)
    {
        Gate::authorize('order.delete');
        $this->guardBrandOwnership($request, $order);
        abort_unless($order->isDraft(), 422, 'Hanya PO draft yang bisa dihapus.');

        if ($order->payments()->exists()) {
            return back()->with('error', 'PO draft yang sudah memiliki transaksi pembayaran tidak dapat dihapus. Anda harus menyelesaikan transaksi pembayaran tersebut (misalnya, dengan menghapus pembayaran jika belum diverifikasi, atau memproses pengembalian dana/refund jika pembayaran sudah diverifikasi).');
        }

        $order->delete();
        return redirect()->route('orders.index')->with('success', 'PO draft berhasil dihapus.');
    }

    public function unlock(Request $request, Order $order)
    {
        $this->guardBrandOwnership($request, $order);
        abort_if($order->isDraft(), 422);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $user = $request->user();
        $isFinished = $order->status_po === 'selesai';

        // Jika PO selesai: HANYA Superadmin yang bisa unlock langsung.
        // Jika PO belum selesai: User dengan permission order.lock-unlock (Superadmin/Owner/Supervisor) bisa unlock langsung.
        $canDirectUnlock = $isFinished ? $user->isSuperadmin() : $user->can('order.lock-unlock');

        if ($canDirectUnlock) {
            $this->statusManager->unlock($order, $user);
            
            // Clear any pending unlock requests
            $lock = $order->lockStatus;
            if ($lock) {
                $lock->update([
                    'unlock_requested_by' => null,
                    'unlock_request_reason' => null,
                    'unlock_requested_at' => null,
                ]);
            }

            $this->statusManager->logChange($order, $user, $data['reason'], '_unlock', 'locked', 'unlocked');
            \App\Services\ActivityLogger::log('unlock', 'order', $order, "Unlock PO {$order->no_po} secara langsung dengan alasan: " . $data['reason']);

            \App\Services\Notifications\IdealNotificationService::dispatch('order_unlocked', [
                'no_po' => $order->no_po,
                'brand_id' => $order->brand_id,
                'brand_nama' => $order->brand?->nama_brand ?? $order->brand_id,
                'action_url' => route('orders.show', $order->id),
            ]);

            return back()->with('info', 'PO di-unlock. Lakukan perubahan, kemudian re-lock untuk mengembalikan proteksi.');
        }

        // Jika user tidak berhak unlock langsung (Admin Brand/Reseller/Produksi dll), ajukan permohonan!
        $lock = $order->lockStatus;
        if ($lock) {
            $lock->update([
                'unlock_requested_by' => $user->id,
                'unlock_request_reason' => $data['reason'],
                'unlock_requested_at' => now(),
            ]);
        } else {
            $order->lockStatus()->create([
                'is_locked' => true,
                'locked_at' => now(),
                'locked_by' => $user->id,
                'unlock_requested_by' => $user->id,
                'unlock_request_reason' => $data['reason'],
                'unlock_requested_at' => now(),
            ]);
        }

        \App\Services\ActivityLogger::log('unlock_request', 'order', $order, "Mengajukan permohonan unlock PO {$order->no_po} dengan alasan: " . $data['reason']);

        \App\Services\Notifications\IdealNotificationService::dispatch('unlock_requested', [
            'no_po' => $order->no_po,
            'brand_id' => $order->brand_id,
            'brand_nama' => $order->brand?->nama_brand ?? 'Circle Sportwear',
            'action_url' => route('orders.show', $order->id),
            'reason' => $data['reason'],
        ]);

        return back()->with('success', 'Permohonan unlock PO telah diajukan ke Superadmin/Supervisor.');
    }

    public function approveUnlock(Request $request, Order $order)
    {
        if ($order->status_po === 'selesai') {
            abort_unless($request->user()->isSuperadmin(), 403, 'Hanya Superadmin yang memiliki hak untuk menyetujui unlock PO yang sudah selesai.');
        } else {
            abort_unless($request->user()->can('order.lock-unlock'), 403, 'Anda tidak memiliki hak untuk menyetujui unlock PO.');
        }
        $this->guardBrandOwnership($request, $order);

        $lock = $order->lockStatus;
        if (!$lock || !$lock->unlock_requested_by) {
            return back()->with('error', 'Tidak ada permohonan unlock aktif.');
        }

        $requester = \App\Models\User::find($lock->unlock_requested_by);
        $reason = $lock->unlock_request_reason;

        $this->statusManager->unlock($order, $request->user());

        // Log change with requester as changer and approver as approved_by
        \App\Models\Order\POChangeLog::create([
            'order_id' => $order->id,
            'changed_by' => $requester->id,
            'approved_by' => $request->user()->id,
            'change_reason' => $reason,
            'field_changed' => '_unlock',
            'old_value' => 'locked',
            'new_value' => 'unlocked',
        ]);

        // Clear request
        $lock->update([
            'unlock_requested_by' => null,
            'unlock_request_reason' => null,
            'unlock_requested_at' => null,
        ]);

        try {
            \App\Services\Notifications\IdealNotificationService::markAsReadForResource('unlock_requested', $order->no_po);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to mark unlock_requested notification as read', ['error' => $e->getMessage()]);
        }

        \App\Services\ActivityLogger::log('unlock_approve', 'order', $order, "Menyetujui permohonan unlock PO {$order->no_po} oleh {$requester->name}");

        \App\Services\Notifications\IdealNotificationService::dispatch('order_unlocked', [
            'no_po' => $order->no_po,
            'brand_id' => $order->brand_id,
            'brand_nama' => $order->brand?->nama_brand ?? 'Circle Sportwear',
            'action_url' => route('orders.show', $order->id),
        ]);

        return back()->with('info', 'Permohonan unlock disetujui. PO berhasil dibuka kuncinya.');
    }

    public function rejectUnlock(Request $request, Order $order)
    {
        if ($order->status_po === 'selesai') {
            abort_unless($request->user()->isSuperadmin(), 403, 'Hanya Superadmin yang memiliki hak untuk menolak permohonan unlock PO yang sudah selesai.');
        } else {
            abort_unless($request->user()->can('order.lock-unlock'), 403, 'Anda tidak memiliki hak untuk menolak permohonan unlock PO.');
        }
        $this->guardBrandOwnership($request, $order);

        $lock = $order->lockStatus;
        if (!$lock || !$lock->unlock_requested_by) {
            return back()->with('error', 'Tidak ada permohonan unlock aktif.');
        }

        $requester = \App\Models\User::find($lock->unlock_requested_by);

        // Clear request
        $lock->update([
            'unlock_requested_by' => null,
            'unlock_request_reason' => null,
            'unlock_requested_at' => null,
        ]);

        try {
            \App\Services\Notifications\IdealNotificationService::markAsReadForResource('unlock_requested', $order->no_po);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to mark unlock_requested notification as read', ['error' => $e->getMessage()]);
        }

        \App\Services\ActivityLogger::log('unlock_reject', 'order', $order, "Menolak permohonan unlock PO {$order->no_po} oleh {$requester->name}");

        return back()->with('info', 'Permohonan unlock PO telah ditolak.');
    }

    public function relock(Request $request, Order $order)
    {
        $this->guardBrandOwnership($request, $order);
        $user = $request->user();
        $isFinished = $order->status_po === 'selesai';

        // Jika PO selesai: HANYA Superadmin yang bisa re-lock langsung.
        // Jika PO belum selesai: User dengan permission order.lock-unlock (Superadmin/Owner/Supervisor) bisa re-lock langsung.
        $canDirectRelock = $isFinished ? $user->isSuperadmin() : $user->can('order.lock-unlock');

        if ($canDirectRelock) {
            $this->statusManager->relock($order, $user);

            // Clear any pending relock requests
            $lock = $order->lockStatus;
            if ($lock) {
                $lock->update([
                    'relock_requested_by' => null,
                    'relock_request_reason' => null,
                    'relock_requested_at' => null,
                ]);
            }

            $this->statusManager->logChange($order, $user, 'Re-lock PO secara langsung', '_relock', 'unlocked', 'locked');
            \App\Services\ActivityLogger::log('relock', 'order', $order, "Re-lock PO {$order->no_po} secara langsung");

            \App\Services\Notifications\IdealNotificationService::dispatch('order_locked', [
                'no_po' => $order->no_po,
                'brand_id' => $order->brand_id,
                'brand_nama' => $order->brand?->nama_brand ?? 'Circle Sportwear',
                'action_url' => route('orders.show', $order->id),
            ]);

            return back()->with('success', 'PO kembali ter-lock.');
        }

        // Jika user tidak berhak re-lock langsung (Admin Brand/Reseller/Produksi dll), ajukan permohonan!
        $reason = $request->input('reason', 'Re-lock PO requested by Admin');
        $lock = $order->lockStatus;
        if ($lock) {
            $lock->update([
                'relock_requested_by' => $user->id,
                'relock_request_reason' => $reason,
                'relock_requested_at' => now(),
            ]);
        } else {
            $order->lockStatus()->create([
                'is_locked' => false,
                'locked_at' => now(),
                'locked_by' => $user->id,
                'relock_requested_by' => $user->id,
                'relock_request_reason' => $reason,
                'relock_requested_at' => now(),
            ]);
        }

        \App\Services\ActivityLogger::log('relock_request', 'order', $order, "Mengajukan permohonan re-lock PO {$order->no_po}");

        \App\Services\Notifications\IdealNotificationService::dispatch('relock_requested', [
            'no_po' => $order->no_po,
            'brand_id' => $order->brand_id,
            'brand_nama' => $order->brand?->nama_brand ?? 'Circle Sportwear',
            'action_url' => route('orders.show', $order->id),
            'reason' => $reason,
        ]);

        return back()->with('success', 'Permohonan re-lock PO telah diajukan ke Superadmin/Supervisor.');
    }

    public function approveRelock(Request $request, Order $order)
    {
        if ($order->status_po === 'selesai') {
            abort_unless($request->user()->isSuperadmin(), 403, 'Hanya Superadmin yang memiliki hak untuk menyetujui re-lock PO yang sudah selesai.');
        } else {
            abort_unless($request->user()->can('order.lock-unlock'), 403, 'Anda tidak memiliki hak untuk menyetujui re-lock PO.');
        }
        $this->guardBrandOwnership($request, $order);

        $lock = $order->lockStatus;
        if (!$lock || !$lock->relock_requested_by) {
            return back()->with('error', 'Tidak ada permohonan re-lock aktif.');
        }

        $requester = \App\Models\User::find($lock->relock_requested_by);
        $reason = $lock->relock_request_reason;

        $this->statusManager->relock($order, $request->user());

        // Log change
        \App\Models\Order\POChangeLog::create([
            'order_id' => $order->id,
            'changed_by' => $requester->id,
            'approved_by' => $request->user()->id,
            'change_reason' => $reason,
            'field_changed' => '_relock',
            'old_value' => 'unlocked',
            'new_value' => 'locked',
        ]);

        // Clear request
        $lock->update([
            'relock_requested_by' => null,
            'relock_request_reason' => null,
            'relock_requested_at' => null,
        ]);

        try {
            \App\Services\Notifications\IdealNotificationService::markAsReadForResource('relock_requested', $order->no_po);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to mark relock_requested notification as read', ['error' => $e->getMessage()]);
        }

        \App\Services\ActivityLogger::log('relock_approve', 'order', $order, "Menyetujui permohonan re-lock PO {$order->no_po} oleh {$requester->name}");

        \App\Services\Notifications\IdealNotificationService::dispatch('order_locked', [
            'no_po' => $order->no_po,
            'brand_id' => $order->brand_id,
            'brand_nama' => $order->brand?->nama_brand ?? 'Circle Sportwear',
            'action_url' => route('orders.show', $order->id),
        ]);

        return back()->with('success', 'Permohonan re-lock disetujui. PO berhasil dikunci.');
    }

    public function rejectRelock(Request $request, Order $order)
    {
        if ($order->status_po === 'selesai') {
            abort_unless($request->user()->isSuperadmin(), 403, 'Hanya Superadmin yang memiliki hak untuk menolak permohonan re-lock PO yang sudah selesai.');
        } else {
            abort_unless($request->user()->can('order.lock-unlock'), 403, 'Anda tidak memiliki hak untuk menolak permohonan re-lock PO.');
        }
        $this->guardBrandOwnership($request, $order);

        $lock = $order->lockStatus;
        if (!$lock || !$lock->relock_requested_by) {
            return back()->with('error', 'Tidak ada permohonan re-lock aktif.');
        }

        $requester = \App\Models\User::find($lock->relock_requested_by);

        // Clear request
        $lock->update([
            'relock_requested_by' => null,
            'relock_request_reason' => null,
            'relock_requested_at' => null,
        ]);

        try {
            \App\Services\Notifications\IdealNotificationService::markAsReadForResource('relock_requested', $order->no_po);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to mark relock_requested notification as read', ['error' => $e->getMessage()]);
        }

        \App\Services\ActivityLogger::log('relock_reject', 'order', $order, "Menolak permohonan re-lock PO {$order->no_po} oleh {$requester->name}");

        return back()->with('info', 'Permohonan re-lock PO telah ditolak.');
    }

    public function bypassDp(Request $request, Order $order)
    {
        $user = $request->user();
        abort_unless(
            $user->hasRole('superadmin') || $user->hasRole('owner') || $user->hasRole('admin_keuangan'),
            403, 'Anda tidak memiliki akses bypass DP.'
        );
        abort_unless($order->isDraft(), 422, 'Bypass DP hanya berlaku untuk PO yang masih draft.');
        $this->guardBrandOwnership($request, $order);

        $enabling = ! $order->is_dp_bypassed;

        $order->update([
            'is_dp_bypassed' => $enabling,
            'dp_bypassed_by' => $enabling ? $user->id : null,
            'dp_bypassed_at' => $enabling ? now()      : null,
        ]);

        $logMsg = $enabling
            ? "Melakukan bypass minimal DP untuk PO {$order->no_po}"
            : "Membatalkan bypass minimal DP untuk PO {$order->no_po}";
        \App\Services\ActivityLogger::log('bypass_dp', 'order', $order, $logMsg);

        $msg = $enabling
            ? 'Bypass DP diaktifkan. Admin Brand sekarang dapat menerbitkan PO meskipun DP belum ' . number_format(($order->brand?->min_dp_percentage ?? 0.5) * 100, 0) . '%.'
            : 'Bypass DP dinonaktifkan. Syarat DP minimal berlaku kembali.';

        return back()->with('success', $msg);
    }



    public function addPayment(Request $request, Order $order)
    {
        Gate::authorize('order.update');
        $this->guardBrandOwnership($request, $order);

        $data = $request->validate([
            'master_jenis_pembayaran_id' => ['required', 'uuid', 'exists:master_jenis_pembayarans,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_date' => ['required', 'date'],
            'bank_id' => ['required', 'uuid', 'exists:bank_accounts,id'],
            'notes' => ['nullable', 'string'],
            'customer_bank_name' => ['nullable', 'string', 'max:255'],
            'customer_bank_account' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $isFinanceOrAdmin = $user->isSuperadmin() || $user->hasRole('admin_keuangan');

        $payment = OrderPayment::create([
            ...$data,
            'order_id' => $order->id,
            'recorded_by' => $user->id,
            'verified_by' => $isFinanceOrAdmin ? $user->id : null,
            'verified_at' => $isFinanceOrAdmin ? now() : null,
        ]);

        // Also dynamically recalculate/update order's total_tagihan field to match dynamic totalTagihan()
        if ($payment->verified_at !== null) {
            $order->update(['total_tagihan' => $order->totalTagihan()]);
        }

        if (!$isFinanceOrAdmin) {
            return back()->with('success', 'Transaksi berhasil dicatat. Menunggu validasi dari Admin Keuangan.');
        }

        // For verified ones, immediately update the order total_tagihan
        $order->update(['total_tagihan' => $order->totalTagihan()]);

        return back()->with('success', 'Transaksi berhasil dicatat dan diverifikasi.');
    }

    /**
     * Resolve and map raw items with their dynamic relationships for draft/preview generation.
     */
    private function resolveItemsForDraft(array $rawItems, array $printingIds): \Illuminate\Support\Collection
    {
        $bahanKainIds = [];
        $logoIds = [];
        $polaJahitanIds = [];
        $resletingIds = [];
        $printingIdsAll = $printingIds;
        $jenisSetelanIds = [];
        $modelProduksiIds = [];
        $sizeIds = [];

        foreach ($rawItems as $item) {
            if (!empty($item['bahan_kain_id'])) $bahanKainIds[] = $item['bahan_kain_id'];
            if (!empty($item['bahan_kain_ids']) && is_array($item['bahan_kain_ids'])) {
                $bahanKainIds = array_merge($bahanKainIds, $item['bahan_kain_ids']);
            }
            if (!empty($item['bahan_kain_bawahan_id'])) $bahanKainIds[] = $item['bahan_kain_bawahan_id'];
            if (!empty($item['bahan_kain_bawahan_ids']) && is_array($item['bahan_kain_bawahan_ids'])) {
                $bahanKainIds = array_merge($bahanKainIds, $item['bahan_kain_bawahan_ids']);
            }

            if (!empty($item['logo_id'])) $logoIds[] = $item['logo_id'];
            if (!empty($item['logo_ids']) && is_array($item['logo_ids'])) {
                $logoIds = array_merge($logoIds, $item['logo_ids']);
            }

            if (!empty($item['resleting_id'])) $resletingIds[] = $item['resleting_id'];
            if (!empty($item['printing_id'])) $printingIdsAll[] = $item['printing_id'];
            if (!empty($item['jenis_setelan_id'])) $jenisSetelanIds[] = $item['jenis_setelan_id'];
            if (!empty($item['model_produksi_id'])) $modelProduksiIds[] = $item['model_produksi_id'];

            if (!empty($item['pola_jahitan_id'])) $polaJahitanIds[] = $item['pola_jahitan_id'];
            if (!empty($item['pola_jahitan_lengan_id'])) $polaJahitanIds[] = $item['pola_jahitan_lengan_id'];
            if (!empty($item['pola_jahitan_config']) && is_array($item['pola_jahitan_config'])) {
                foreach ($item['pola_jahitan_config'] as $id) {
                    if ($id) $polaJahitanIds[] = $id;
                }
            }

            foreach ($item['namesets'] ?? [] as $ns) {
                if (!empty($ns['size_id'])) $sizeIds[] = $ns['size_id'];
                if (!empty($ns['size_celana_id'])) $sizeIds[] = $ns['size_celana_id'];
            }
        }

        $idCol = 'id';
        $bahanKains = !empty($bahanKainIds) ? BahanKain::whereIn($idCol, array_unique($bahanKainIds))->pluck('nama', 'id')->toArray() : [];
        $logos = !empty($logoIds) ? Logo::whereIn($idCol, array_unique($logoIds))->pluck('nama', 'id')->toArray() : [];
        $polaJahitans = !empty($polaJahitanIds) ? PolaJahitan::whereIn($idCol, array_unique($polaJahitanIds))->pluck('nama', 'id')->toArray() : [];
        $resletings = !empty($resletingIds) ? Resleting::whereIn($idCol, array_unique($resletingIds))->pluck('nama', 'id')->toArray() : [];
        $printings = !empty($printingIdsAll) ? Printing::whereIn($idCol, array_unique($printingIdsAll))->pluck('nama', 'id')->toArray() : [];
        $jenisSetelans = !empty($jenisSetelanIds) ? JenisSetelan::whereIn($idCol, array_unique($jenisSetelanIds))->pluck('nama', 'id')->toArray() : [];
        $modelProduksis = !empty($modelProduksiIds) ? ModelProduksi::whereIn($idCol, array_unique($modelProduksiIds))->pluck('nama', 'id')->toArray() : [];
        
        $sizes = collect();
        if (!empty($sizeIds)) {
            $sizes = Size::whereIn($idCol, array_unique($sizeIds))->get()->keyBy($idCol);
        }

        return collect($rawItems)->map(function ($item) use ($bahanKains, $logos, $polaJahitans, $resletings, $printings, $jenisSetelans, $modelProduksis, $sizes) {
            $item['_bahan_kain'] = !empty($item['bahan_kain_id']) ? ($bahanKains[$item['bahan_kain_id']] ?? null) : null;
            
            $itemBahanKainNames = [];
            if (!empty($item['bahan_kain_ids']) && is_array($item['bahan_kain_ids'])) {
                foreach ($item['bahan_kain_ids'] as $id) {
                    if (isset($bahanKains[$id])) $itemBahanKainNames[] = $bahanKains[$id];
                }
            }
            $item['_bahan_kain_names'] = !empty($itemBahanKainNames) ? implode(', ', $itemBahanKainNames) : ($item['_bahan_kain'] ?? null);

            $item['_bahan_kain_bawahan'] = !empty($item['bahan_kain_bawahan_id']) ? ($bahanKains[$item['bahan_kain_bawahan_id']] ?? null) : null;

            $itemBahanKainBawahanNames = [];
            if (!empty($item['bahan_kain_bawahan_ids']) && is_array($item['bahan_kain_bawahan_ids'])) {
                foreach ($item['bahan_kain_bawahan_ids'] as $id) {
                    if (isset($bahanKains[$id])) $itemBahanKainBawahanNames[] = $bahanKains[$id];
                }
            }
            $item['_bahan_kain_bawahan_names'] = !empty($itemBahanKainBawahanNames) ? implode(', ', $itemBahanKainBawahanNames) : ($item['_bahan_kain_bawahan'] ?? null);

            $item['_logo'] = !empty($item['logo_id']) ? ($logos[$item['logo_id']] ?? null) : null;

            $itemLogos = [];
            if (!empty($item['logo_ids']) && is_array($item['logo_ids'])) {
                foreach ($item['logo_ids'] as $id) {
                    if (isset($logos[$id])) $itemLogos[] = $logos[$id];
                }
            }
            $item['_logos'] = $itemLogos;

            $item['_pola_jahitan_config'] = [];
            if (!empty($item['pola_jahitan_config']) && is_array($item['pola_jahitan_config'])) {
                foreach ($item['pola_jahitan_config'] as $jenis => $id) {
                    if ($id && isset($polaJahitans[$id])) {
                        $item['_pola_jahitan_config'][$jenis] = $polaJahitans[$id];
                    }
                }
            }

            $item['_resleting'] = !empty($item['resleting_id']) ? ($resletings[$item['resleting_id']] ?? null) : null;
            $item['_printing'] = !empty($item['printing_id']) ? ($printings[$item['printing_id']] ?? null) : null;
            
            $item['_pola_jahitan'] = !empty($item['pola_jahitan_id']) ? ['nama' => $polaJahitans[$item['pola_jahitan_id']] ?? ''] : null;
            $item['_pola_jahitan_lengan'] = !empty($item['pola_jahitan_lengan_id']) ? ['nama' => $polaJahitans[$item['pola_jahitan_lengan_id']] ?? ''] : null;

            $item['_jenis_setelan'] = !empty($item['jenis_setelan_id']) ? ($jenisSetelans[$item['jenis_setelan_id']] ?? null) : ($item['jenis_setelan'] ?? null);
            $item['_model_produksi'] = !empty($item['model_produksi_id']) ? ($modelProduksis[$item['model_produksi_id']] ?? null) : ($item['model'] ?? null);

            $item['namesets'] = collect($item['namesets'] ?? [])->map(function ($ns) use ($sizes) {
                if (!empty($ns['size_id'])) {
                    $sz = $sizes->get($ns['size_id']);
                    $ns['_size_label'] = $sz ? $sz->ukuran : ($ns['size_label'] ?? '-');
                } else {
                    $ns['_size_label'] = $ns['size_label'] ?? '-';
                }

                if (!empty($ns['size_celana_id'])) {
                    $szc = $sizes->get($ns['size_celana_id']);
                    $ns['_size_celana_label'] = $szc ? $szc->ukuran : ($ns['size_celana_label'] ?? '-');
                } else {
                    $ns['_size_celana_label'] = $ns['size_celana_label'] ?? '-';
                }
                return $ns;
            })->all();

            return $item;
        });
    }

    public function draftPdf(Request $request): \Illuminate\Http\Response
    {
        ini_set('max_execution_time', 120);
        ini_set('memory_limit', '512M');
        abort_unless(Auth::check(), 401);

        $brandId = BrandContext::current($request);
        $brand   = Brand::with('parentBrand')->findOrFail($brandId);
        $raw     = $request->all();

        $pelanggan  = !empty($raw['pelanggan_id'])      ? Customer::find($raw['pelanggan_id'])           : null;
        $resellerDisplayBrand = !empty($raw['reseller_display_brand_id']) ? Brand::find($raw['reseller_display_brand_id']) : null;
        $kategori   = !empty($raw['kategori_order_id']) ? KategoriOrder::find($raw['kategori_order_id']) : null;
        $jenisOrder = !empty($raw['jenis_order_id'])    ? JenisOrder::find($raw['jenis_order_id'])       : null;
        $sumber     = !empty($raw['sumber_order_id'])   ? SumberOrder::find($raw['sumber_order_id'])     : null;
        $paketOrder = !empty($raw['paket_order_id'])    ? PaketOrder::find($raw['paket_order_id'])       : null;
        $repeatFromPo = !empty($raw['repeat_from_po_id']) ? Order::find($raw['repeat_from_po_id']) : null;

        $rawItems = $raw['items'] ?? [];
        $printingIds = $raw['printing_ids'] ?? [];

        $items = $this->resolveItemsForDraft($rawItems, $printingIds);

        $headerBrand = $brand->getHeaderBrand();
        $logoData = $headerBrand ? $this->logoDataUri($headerBrand->logo) : '';

        $printingNames = collect();
        if (!empty($printingIds) && is_array($printingIds)) {
            $printings = Printing::whereIn('id', array_unique($printingIds))->pluck('nama', 'id')->toArray();
            foreach ($printingIds as $pid) {
                if (isset($printings[$pid])) {
                    $printingNames->push($printings[$pid]);
                }
            }
        }

        $progresses = Progress::active()->ordered()->get();

        $groupedItems = \App\Support\PoGroupHelper::group(collect($items));
        $nonAddonItems = $groupedItems->filter(fn($item) => !$item['is_addon'])->values();
        $addonItems = $groupedItems->filter(fn($item) => $item['is_addon'])->values();

        $pdf = Pdf::loadView('pdf.fo_draft', compact('brand', 'resellerDisplayBrand', 'headerBrand', 'logoData', 'raw', 'pelanggan', 'kategori', 'jenisOrder', 'sumber', 'paketOrder', 'repeatFromPo', 'items', 'printingNames', 'progresses', 'nonAddonItems', 'addonItems'))
            ->setPaper('a4', 'portrait');

        $filename = 'FO-DRAFT-' . $brand->kode . '-' . now()->format('YmdHis') . '.pdf';
        return $pdf->download($filename);
    }

    public function foPdf(Request $request, Order $order)
    {
        ini_set('max_execution_time', 120);
        ini_set('memory_limit', '512M');
        Gate::authorize('order.view');
        $this->guardBrandOwnership($request, $order);

        $order->load([
            'brand.parentBrand', 'resellerDisplayBrand', 'pelanggan', 'kategoriOrder', 'jenisOrder', 'sumberOrder', 'paketOrder',
            'items.bahanKain', 'items.bahanKainBawahan', 'items.logo', 'items.resleting', 'items.printing',
            'items.polaJahitan', 'items.polaJahitanLengan',
            'items.jenisSetelan', 'items.modelProduksi',
            'items.namesets.size', 'items.namesets.sizeCelana',
            'creator.brands', 'repeatFrom:id,no_po,nama_po',
        ]);

        $resellerBrand = $order->resolveResellerBrand();
        if ($resellerBrand) {
            $resellerBrand->load('parentBrand');
            $order->setRelation('brand', $resellerBrand);
        }

        $this->resolveItemNamesInBatch($order);
        $headerBrand = $order->brand ? $order->brand->getHeaderBrand() : null;
        $logoData = $headerBrand ? $this->logoDataUri($headerBrand->logo) : '';
        $progresses = Progress::active()->ordered()->get();

        $groupedItems = \App\Support\PoGroupHelper::group($order->items);
        $nonAddonItems = $groupedItems->filter(fn($item) => !$item->is_addon)->values();
        $addonItems = $groupedItems->filter(fn($item) => $item->is_addon)->values();

        $pdf = Pdf::loadView('pdf.fo', [
            'order' => $order,
            'headerBrand' => $headerBrand,
            'logoData' => $logoData,
            'progresses' => $progresses,
            'nonAddonItems' => $nonAddonItems,
            'addonItems' => $addonItems,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("FO-{$order->no_po}.pdf");
    }

    public function foPreview(Request $request, Order $order)
    {
        Gate::authorize('order.view');
        $this->guardBrandOwnership($request, $order);

        $order->load([
            'brand', 'resellerDisplayBrand', 'pelanggan', 'kategoriOrder', 'jenisOrder', 'sumberOrder', 'paketOrder',
            'items.bahanKain', 'items.bahanKainBawahan', 'items.logo', 'items.resleting', 'items.printing',
            'items.polaJahitan', 'items.polaJahitanLengan',
            'items.jenisSetelan', 'items.modelProduksi',
            'items.namesets.size', 'items.namesets.sizeCelana',
            'creator.brands', 'repeatFrom:id,no_po,nama_po',
        ]);

        $resellerBrand = $order->resolveResellerBrand();
        if ($resellerBrand) {
            $resellerBrand->load('parentBrand');
            $order->setRelation('brand', $resellerBrand);
        }

        $this->resolveItemNamesInBatch($order);

        $printings = collect();
        $printingNames = collect();
        if (!empty($order->printing_ids)) {
            $printings = Printing::whereIn('id', $order->printing_ids)->pluck('nama');
            $printingNames = $printings;
        }
        $printingStr = $printingNames && $printingNames->count() > 0 ? $printingNames->join(', ') : '';

        $progresses = Progress::active()->ordered()->get();

        // Get header brand for FO display (uses getHeaderBrand() to respect system settings)
        $headerBrand = $order->brand ? $order->brand->getHeaderBrand() : null;

        $groupedItems = \App\Support\PoGroupHelper::group($order->items);

        return Inertia::render('Order/FoPreview', [
            'order' => $order,
            'printings' => $printings,
            'printingStr' => $printingStr,
            'progresses' => $progresses,
            'headerBrand' => $headerBrand,
            'groupedNonAddonItems' => $groupedItems->filter(fn($item) => !$item->is_addon)->values(),
        ]);
    }

    public function publicFoPreview(Request $request, string $noPo)
    {
        $noPoCol = 'no_po';
        $order = Order::where($noPoCol, $noPo)->firstOrFail();

        $order->load([
            'brand', 'resellerDisplayBrand', 'pelanggan', 'kategoriOrder', 'jenisOrder', 'sumberOrder', 'paketOrder',
            'items.bahanKain', 'items.bahanKainBawahan', 'items.logo', 'items.resleting', 'items.printing',
            'items.polaJahitan', 'items.polaJahitanLengan',
            'items.jenisSetelan', 'items.modelProduksi',
            'items.namesets.size', 'items.namesets.sizeCelana',
            'creator.brands', 'repeatFrom:id,no_po,nama_po',
        ]);

        $resellerBrand = $order->resolveResellerBrand();
        if ($resellerBrand) {
            $resellerBrand->load('parentBrand');
            $order->setRelation('brand', $resellerBrand);
        }

        $this->resolveItemNamesInBatch($order);

        $printings = collect();
        $printingNames = collect();
        if (!empty($order->printing_ids)) {
            $printings = Printing::whereIn('id', $order->printing_ids)->pluck('nama');
            $printingNames = $printings;
        }
        $printingStr = $printingNames && $printingNames->count() > 0 ? $printingNames->join(', ') : '';

        $progresses = Progress::active()->ordered()->get();

        // Get header brand for FO display (uses getHeaderBrand() to respect system settings)
        $headerBrand = $order->brand ? $order->brand->getHeaderBrand() : null;

        $groupedItems = \App\Support\PoGroupHelper::group($order->items);

        return Inertia::render('Order/FoPreview', [
            'order' => $order,
            'printings' => $printings,
            'printingStr' => $printingStr,
            'progresses' => $progresses,
            'headerBrand' => $headerBrand,
            'groupedNonAddonItems' => $groupedItems->filter(fn($item) => !$item->is_addon)->values(),
            'isPublic' => true,
        ]);
    }

    public function publicFoPdf(Request $request, string $noPo)
    {
        ini_set('max_execution_time', 120);
        ini_set('memory_limit', '512M');
        $noPoCol = 'no_po';
        $order = Order::where($noPoCol, $noPo)->firstOrFail();

        $order->load([
            'brand.parentBrand', 'pelanggan', 'kategoriOrder', 'jenisOrder', 'sumberOrder', 'paketOrder',
            'items.bahanKain', 'items.bahanKainBawahan', 'items.logo', 'items.resleting', 'items.printing',
            'items.polaJahitan', 'items.polaJahitanLengan',
            'items.jenisSetelan', 'items.modelProduksi',
            'items.namesets.size', 'items.namesets.sizeCelana',
            'creator.brands',
        ]);

        $resellerBrand = $order->resolveResellerBrand();
        if ($resellerBrand) {
            $resellerBrand->load('parentBrand');
            $order->setRelation('brand', $resellerBrand);
        }

        $this->resolveItemNamesInBatch($order);
        $headerBrand = $order->brand ? $order->brand->getHeaderBrand() : null;
        $logoData = $headerBrand ? $this->logoDataUri($headerBrand->logo) : '';
        $progresses = Progress::active()->ordered()->get();

        $groupedItems = \App\Support\PoGroupHelper::group($order->items);
        $nonAddonItems = $groupedItems->filter(fn($item) => !$item->is_addon)->values();
        $addonItems = $groupedItems->filter(fn($item) => $item->is_addon)->values();

        $pdf = Pdf::loadView('pdf.fo', [
            'order' => $order,
            'headerBrand' => $headerBrand,
            'logoData' => $logoData,
            'progresses' => $progresses,
            'nonAddonItems' => $nonAddonItems,
            'addonItems' => $addonItems,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("FO-{$order->no_po}.pdf");
    }

    public function updateTimeline(Request $request, Order $order)
    {
        Gate::authorize('production.update-progress');
        $this->guardBrandOwnership($request, $order);

        $data = $request->validate([
            'start_production_date' => ['nullable', 'date'],
            'end_production_date'   => ['nullable', 'date', 'after_or_equal:start_production_date'],
        ]);

        $oldStart = $order->start_production_date;
        $oldEnd = $order->end_production_date;

        $order->update($data);

        $newStart = $order->fresh()->start_production_date;
        $newEnd = $order->fresh()->end_production_date;

        $user = $request->user();

        // Format dates consistently to check for changes
        $oldStartStr = $oldStart instanceof \DateTimeInterface ? $oldStart->format('Y-m-d') : ($oldStart ? \Carbon\Carbon::parse((string) $oldStart)->format('Y-m-d') : null);
        $newStartStr = $newStart instanceof \DateTimeInterface ? $newStart->format('Y-m-d') : ($newStart ? \Carbon\Carbon::parse((string) $newStart)->format('Y-m-d') : null);
        if ($oldStartStr !== $newStartStr) {
            \App\Models\Order\POChangeLog::create([
                'order_id' => $order->id,
                'changed_by' => $user->id,
                'field_changed' => 'start_production_date',
                'old_value' => $oldStartStr,
                'new_value' => $newStartStr,
                'change_reason' => 'Perubahan tanggal mulai produksi',
            ]);
        }

        $oldEndStr = $oldEnd instanceof \DateTimeInterface ? $oldEnd->format('Y-m-d') : ($oldEnd ? \Carbon\Carbon::parse((string) $oldEnd)->format('Y-m-d') : null);
        $newEndStr = $newEnd instanceof \DateTimeInterface ? $newEnd->format('Y-m-d') : ($newEnd ? \Carbon\Carbon::parse((string) $newEnd)->format('Y-m-d') : null);
        if ($oldEndStr !== $newEndStr) {
            \App\Models\Order\POChangeLog::create([
                'order_id' => $order->id,
                'changed_by' => $user->id,
                'field_changed' => 'end_production_date',
                'old_value' => $oldEndStr,
                'new_value' => $newEndStr,
                'change_reason' => 'Perubahan tanggal selesai produksi',
            ]);
        }

        \App\Services\CacheService::forgetProductionViews($order->brand_id);

        return back()->with('success', 'Timeline produksi berhasil diperbarui.');
    }

    public function markLunas(Request $request, Order $order)
    {
        abort_if($order->is_special_order, 422, 'Special Order tidak memerlukan konfirmasi lunas.');
        abort_unless(
            $request->user()->isSuperadmin() || $request->user()->hasRole('admin_keuangan'),
            403
        );
        $this->guardBrandOwnership($request, $order);

        $toggle = ! $order->is_lunas;

        DB::transaction(function () use ($order, $toggle, $request) {
            $order->update([
                'is_lunas'  => $toggle,
                'lunas_at'  => $toggle ? now() : null,
                'lunas_by'  => $toggle ? $request->user()->id : null,
            ]);

            foreach ($order->invoices()->get() as $invoice) {
                if ($invoice->status === 'draft') {
                    continue;
                }
                if ($toggle) {
                    // Toleransi manual: lunaskan invoice mengikuti tanda lunas PO
                    $invoice->update([
                        'status' => 'paid',
                        'sisa_pembayaran' => 0,
                    ]);
                } else {
                    // Batal tanda lunas: kembalikan invoice ke perhitungan live
                    $invoice->syncWithOrder();
                }
            }
        });

        return back()->with('success', $toggle ? 'Order ditandai LUNAS.' : 'Status lunas dibatalkan.');
    }

    /**
     * @param string $masterBrandId  Brand ID untuk lookup master data (hub jika reseller branch)
     * @param string $currentBrandId Brand ID aktif (untuk pelanggan & bank yang tetap per-branch/hub)
     */
    /**
     * Untuk admin_reseller: kumpulkan semua brand yang bisa dipilih di form order.
     * Exclude brand yang sedang aktif (current) karena sudah jadi default.
     */
    private function resolveResellerBrandsForForm(\App\Models\User $user, string $currentBrandId): array
    {
        $brandsIdCol = 'brands.id';
        $namaBrandCol = 'nama_brand';
        return $user->brands()
            ->where($brandsIdCol, '!=', $currentBrandId)
            ->orderBy($namaBrandCol)
            ->get(['brands.id', 'brands.nama_brand', 'brands.kode'])
            ->toArray();
    }

    /**
     * Get order related master data for form options.
     *
     * @return array<string, mixed>
     */
    private function getOrderRelatedMasters(\Closure $masterQ, string $masterBrandId, ?string $currentBrandId = null): array
    {
        $namaCol = 'nama';
        $currentBrandId = $currentBrandId ?? $masterBrandId;

        // Kumpulkan semua brand yang relevan:
        // brand aktif saat ini, master brand, serta seluruh cabang/hub dalam ekosistem brand tersebut
        $targetBrandIds = array_filter(array_unique(array_merge(
            [$currentBrandId, $masterBrandId],
            BrandContext::effectiveBrandIds(request(), $currentBrandId),
            BrandContext::effectiveBrandIds(request(), $masterBrandId)
        )));

        $pelanggan = Customer::active()
            ->where(function ($w) use ($targetBrandIds) {
                if (!empty($targetBrandIds)) {
                    $w->whereIn('brand_id', $targetBrandIds);
                }
                $w->orWhereNull('brand_id');
            })
            ->orderBy($namaCol)
            ->limit(2500)
            ->get(['id', 'kode', 'nama', 'nomor_hp', 'brand_id']);

        return [
            'kategori_orders' => KategoriOrder::active()->where($masterQ)->orderBy($namaCol)->get(['id', 'nama']),
            'jenis_orders' => JenisOrder::active()->where($masterQ)->orderBy($namaCol)->get(['id', 'nama']),
            'sumber_orders' => SumberOrder::active()
                ->where($masterQ)
                ->with('parent:id,nama')
                ->get(['id', 'nama', 'parent_id'])
                ->map(fn($s) => [
                    'id' => $s->id,
                    'nama' => $s->parent_id && $s->parent ? "{$s->parent->nama} — {$s->nama}" : $s->nama,
                ])
                ->sortBy('nama')
                ->values()
                ->toArray(),
            'iklans' => Iklan::active()->where($masterQ)->orderBy($namaCol)->get(['id', 'nama', 'platform']),
            'pelanggan' => $pelanggan,
        ];
    }

    /**
     * Get production related master data for form options.
     *
     * @return array<string, mixed>
     */
    private function getProductionRelatedMasters(\Closure $masterQ): array
    {
        $namaCol = 'nama';
        $prioritasCol = 'prioritas';
        $jenisPolaCol = 'jenis_pola';
        $urutanCol = 'urutan';

        $staticMasters = \Illuminate\Support\Facades\Cache::remember('master_production_static', 300, function () use ($namaCol, $prioritasCol, $jenisPolaCol, $urutanCol) {
            return [
                'jenis_setelan'  => JenisSetelan::active()->orderBy($namaCol)->get(['id', 'nama', 'deskripsi']),
                'model_produksi'  => ModelProduksi::active()->orderBy($namaCol)->get(['id', 'nama', 'deskripsi']),
                'jenis_produk'  => JenisProduk::active()->orderBy($namaCol)->get(['id', 'nama']),
                'paket_orders'  => PaketOrder::active()->orderBy($prioritasCol)->orderBy($namaCol)->get(['id', 'nama', 'warna', 'prioritas']),
                'bahan_kains' => BahanKain::active()->orderBy($namaCol)->get(['id', 'nama']),
                'logos' => Logo::active()->orderBy($namaCol)->get(['id', 'nama']),
                'printings' => Printing::active()->orderBy($namaCol)->get(['id', 'nama']),
                'resletings' => Resleting::active()->orderBy($namaCol)->get(['id', 'nama']),
                'pola_jahitans' => PolaJahitan::active()->orderBy($jenisPolaCol)->orderBy($namaCol)->get(['id', 'jenis_pola', 'nama']),
                'pola_jahitans_lengan' => PolaJahitan::active()->where($jenisPolaCol, 'like', '%Lengan%')->orderBy($namaCol)->get(['id', 'jenis_pola', 'nama']),
                'sizes' => Size::active()->orderBy($urutanCol)->get(['id', 'ukuran']),
                'ekspedisis' => \App\Models\Master\Ekspedisi::active()->orderBy($namaCol)->get(['id', 'nama', 'deskripsi']),
            ];
        });

        return array_merge($staticMasters, [
            'produk' => Product::active()->where($masterQ)->orderBy($namaCol)->get(['id', 'nama', 'harga']),
        ]);
    }

    /**
     * Get bank accounts accessible by the current authenticated user and current brand context.
     */
    private function getAccessibleBanks(string $masterBrandId, ?string $currentBrandId): \Illuminate\Support\Collection
    {
        $currentBrandId = $currentBrandId ?? $masterBrandId;
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $userBrandIds = ($user && ($user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi'])))
            ? null
            : ($user ? $user->brands()->pluck('brands.id')->toArray() : []);

        $banksQuery = BankAccount::active();
        $brandIdCol = 'brand_id';
        $bankCol = 'bank';
        if ($userBrandIds !== null) {
            $allRelevantBrandIds = array_unique(array_merge($userBrandIds, [$masterBrandId, $currentBrandId]));
            $banksQuery->whereIn($brandIdCol, $allRelevantBrandIds);
        }
        $rawBanks = $banksQuery->orderBy($bankCol)->get(['id', 'bank', 'atas_nama', 'nomor_rekening', 'brand_id']);

        $banks = collect();
        $accessibleBrands = ($user && ($user->isSuperadmin() || $user->hasRole(['owner', 'supervisor', 'admin_keuangan', 'admin_produksi'])))
            ? Brand::all()
            : ($user ? $user->brands : collect());

        foreach ($accessibleBrands as $brand) {
            $brandId = $brand->id;
            $mBrandId = BrandContext::masterDataId(request(), $brandId);

            foreach ($rawBanks as $bank) {
                if ($bank->brand_id === $brandId) {
                    $banks->push($bank);
                } elseif ($mBrandId && $bank->brand_id === $mBrandId) {
                    $cloned = clone $bank;
                    $cloned->brand_id = $brandId;
                    $banks->push($cloned);
                }
            }
        }

        foreach ($rawBanks as $bank) {
            $banks->push($bank);
        }

        return $banks->unique(function ($item) {
            return $item->id . '-' . $item->brand_id;
        })->values();
    }

    private function mastersForForm(string $masterBrandId, ?string $currentBrandId = null): array
    {
        $currentBrandId = $currentBrandId ?? $masterBrandId;

        $masterQ = fn ($q) => $q->where(function ($w) use ($masterBrandId) {
            $w->where('brand_id', $masterBrandId)->orWhereNull('brand_id');
        });

        $orderMasters = $this->getOrderRelatedMasters($masterQ, $masterBrandId, $currentBrandId);
        $productionMasters = $this->getProductionRelatedMasters($masterQ);
        $banks = $this->getAccessibleBanks($masterBrandId, $currentBrandId);

        $namaCol = 'nama';
        return array_merge($orderMasters, $productionMasters, [
            'banks' => $banks,
            'jenis_pembayarans' => \App\Models\Finance\MasterJenisPembayaran::active()->orderBy($namaCol)->get(['id', 'nama', 'tipe_keuangan', 'efek_tagihan', 'deskripsi']),
        ]);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'nama_po' => ['required', 'string', 'max:255'],
            'change_reason' => ['nullable', 'string', 'max:255'],
            'is_special_order' => ['nullable', 'boolean'],
            'is_free_ongkir' => ['nullable', 'boolean'],
            'tipe_pengiriman' => ['nullable', 'string', 'in:ongkir,free_ongkir,pickup_cod'],
            'is_reseller_price' => ['nullable', 'boolean'],
            'ongkir' => ['nullable', 'numeric', 'min:0'],
            'voucher_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tanggal_masuk' => ['required', 'date'],
            'deadline_customer' => ['required', 'date', 'after_or_equal:tanggal_masuk'],
            'kategori_order_id' => ['nullable', 'uuid'],
            'jenis_order_id' => ['nullable', 'uuid'],
            'sumber_order_id' => ['nullable', 'uuid'],
            'paket_order_id'    => ['nullable', 'uuid', 'exists:paket_orders,id'],
            'jenis_setelan_id'  => ['nullable', 'uuid', 'exists:jenis_setelan,id'],
            'model_produksi_id'  => ['nullable', 'uuid', 'exists:model_produksi,id'],
            'pelanggan_id' => ['required', 'uuid', 'exists:customers,id'],
            'branch_brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'reseller_display_brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'printing_ids' => ['nullable', 'array'],
            'printing_ids.*' => ['uuid', 'exists:printings,id'],
            'iklan_id' => ['nullable', 'uuid', 'exists:iklans,id'],
            'ekspedisi_id' => ['nullable', 'uuid', 'exists:ekspedisi,id'],
            'catatan' => ['nullable', 'string'],
            'items' => ['array'],
            'items.*.is_addon' => ['nullable', 'boolean'],
            'items.*.product_id' => ['nullable', 'uuid'],
            'items.*.jenis_produk_id' => ['nullable', 'uuid', 'exists:jenis_produks,id'],
            'items.*.nama_produk' => ['required', 'string', 'max:255'],
            'items.*.varian_label' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0'],
            'items.*.discount_type' => ['nullable', 'string', Rule::in(['persen', 'nominal', ''])],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.bahan_kain_id' => ['nullable', 'uuid'],
            'items.*.bahan_kain_ids' => ['nullable', 'array'],
            'items.*.bahan_kain_ids.*' => ['uuid', 'exists:bahan_kains,id'],
            'items.*.bahan_kain_bawahan_id' => ['nullable', 'uuid'],
            'items.*.bahan_kain_bawahan_ids' => ['nullable', 'array'],
            'items.*.bahan_kain_bawahan_ids.*' => ['uuid', 'exists:bahan_kains,id'],
            'items.*.jenis_setelan' => ['nullable', Rule::in(['stell', 'non_stell', 'atasan_saja', 'bawahan_saja'])],
            'items.*.jenis_setelan_id' => ['nullable', 'uuid', 'exists:jenis_setelan,id'],
            'items.*.model' => ['nullable', 'string', 'max:50'],
            'items.*.model_produksi_id' => ['nullable', 'uuid', 'exists:model_produksi,id'],
            'items.*.logo_id' => ['nullable', 'uuid'],
            'items.*.logo_ids' => ['nullable', 'array'],
            'items.*.logo_ids.*' => ['uuid', 'exists:logos,id'],
            'items.*.printing_id' => ['nullable', 'uuid'],
            'items.*.resleting_id' => ['nullable', 'uuid'],
            'items.*.jenis_rib' => ['nullable', 'string', 'max:100'],
            'items.*.tutup_kerah' => ['nullable', 'string', 'max:100'],
            'items.*.list_kerah' => ['nullable', 'string', 'max:100'],
            'items.*.list_lengan' => ['nullable', 'string', 'max:100'],
            'items.*.list_samping_celana' => ['nullable', 'string', 'max:100'],
            'items.*.list_bawah_celana' => ['nullable', 'string', 'max:100'],
            'items.*.pola_jahitan_lengan_id' => ['nullable', 'uuid'],
            'items.*.pola_jahitan_kerah_id' => ['nullable', 'uuid'],
            'items.*.pola_jahitan_bawah_id' => ['nullable', 'uuid'],
            'items.*.pola_jahitan_pundak_id' => ['nullable', 'uuid'],
            'items.*.pola_jahitan_id' => ['nullable', 'uuid'],
            'items.*.pola_jahitan_config' => ['nullable', 'array'],
            'items.*.jahitan_list_lengan' => ['nullable', Rule::in(['overdeck', 'stick'])],
            'items.*.warna' => ['nullable', 'string', 'max:100'],
            'items.*.jml_atasan' => ['nullable', 'string', 'max:100'],
            'items.*.jml_bawahan' => ['nullable', 'string', 'max:100'],
            'items.*.jenis_kerah' => ['nullable', 'string', 'max:100'],
            'items.*.catatan' => ['nullable', 'string'],
            'items.*.gambar_desain' => ['nullable', 'string', 'max:255'],
            'items.*.ket_atasan' => ['nullable', 'string'],
            'items.*.ket_bawahan' => ['nullable', 'string'],
            'items.*.gambar_kerah' => ['nullable', 'string', 'max:255'],
            'items.*.gambar_ket_tambahan' => ['nullable', 'string', 'max:255'],
            'items.*.namesets' => ['array'],
            'items.*.namesets.*.nama_punggung' => ['nullable', 'string', 'max:100'],
            'items.*.namesets.*.nomor_punggung' => ['nullable', 'string', 'max:20'],
            'items.*.namesets.*.nama_dada' => ['nullable', 'string', 'max:100'],
            'items.*.namesets.*.nomor_dada' => ['nullable', 'string', 'max:20'],
            'items.*.namesets.*.nama_lengan' => ['nullable', 'string', 'max:100'],
            'items.*.namesets.*.nomor_lengan' => ['nullable', 'string', 'max:20'],
            'items.*.namesets.*.nomor_punggung_2' => ['nullable', 'string', 'max:20'],
            'items.*.namesets.*.nama_punggung_2' => ['nullable', 'string', 'max:100'],
            'items.*.namesets.*.size_id' => ['nullable', 'uuid'],
            'items.*.namesets.*.size_label' => ['nullable', 'string', 'max:50'],
            'items.*.namesets.*.size_celana_id' => ['nullable', 'uuid'],
            'items.*.namesets.*.size_celana_label' => ['nullable', 'string', 'max:50'],
            'items.*.namesets.*.keterangan' => ['nullable', 'string'],
            'bank_id' => ['required', 'uuid', 'exists:bank_accounts,id'],
        ], [
            'nama_po.required' => 'Nama PO wajib diisi.',
            'pelanggan_id.required' => 'Customer / Pelanggan wajib dipilih.',
            'bank_id.required' => 'Rekening Bank wajib dipilih.',
            'items.*.nama_produk.required' => 'Nama produk pada setiap modul produk wajib diisi.',
            'items.*.quantity.min' => 'Jumlah (quantity) pada setiap modul produk minimal 1 pcs.',
            'items.*.quantity.required' => 'Jumlah (quantity) pada setiap modul produk wajib diisi.',
            'deadline_customer.after_or_equal' => 'Deadline customer tidak boleh sebelum tanggal masuk.',
        ]);
    }

    private function syncItems(Order $order, array $items): void
    {
        // ✅ BULK DELETE — 2 query saja, bukan N×2 query
        $itemIds = $order->items()->pluck('id');
        if ($itemIds->isNotEmpty()) {
            OrderNameset::whereIn('order_item_id', $itemIds)->delete();
            $order->items()->delete();
        }

        $allNamesets = [];
        $now = now();

        foreach ($items as $item) {
            $namesets = $item['namesets'] ?? [];
            unset($item['namesets']);

            // Hapus field _key dari frontend (React key, bukan kolom DB)
            unset($item['_key'], $item['id']);

            // Sanitize string fields: convert empty trimmed strings to null (WYSIWYG: empty remains empty/null)
            foreach ($item as $key => $val) {
                if (is_string($val) && trim($val) === '') {
                    $item[$key] = null;
                }
            }

            // Sanitize and filter out empty nameset records
            $filteredNamesets = [];
            foreach ($namesets as $originalIdx => $ns) {
                $hasData = false;
                foreach ([
                    'nama_punggung', 'nomor_punggung', 'nama_dada', 'nomor_dada',
                    'nama_lengan', 'nomor_lengan', 'nomor_punggung_2', 'nama_punggung_2',
                    'size_id', 'size_label', 'size_celana_id', 'size_celana_label', 'keterangan'
                ] as $field) {
                    if (isset($ns[$field]) && trim((string)$ns[$field]) !== '') {
                        $hasData = true;
                        break;
                    }
                }

                if ($hasData) {
                    $sanitizedNs = [];
                    foreach ($ns as $key => $val) {
                        if (is_string($val)) {
                            $trimmed = trim($val);
                            $sanitizedNs[$key] = ($trimmed === '') ? null : $trimmed;
                        } else {
                            $sanitizedNs[$key] = $val;
                        }
                    }
                    $sanitizedNs['_original_index'] = $originalIdx;
                    $filteredNamesets[] = $sanitizedNs;
                }
            }

            $item['order_id'] = $order->id;

            $qty = $item['quantity'] ?? 0;
            $price = $item['harga_satuan'] ?? 0;
            $raw = $qty * $price;

            $discountType = $item['discount_type'] ?? '';
            $discountValue = $item['discount_value'] ?? 0;

            $discountAmount = 0;
            if ($discountType === 'persen') {
                $discountAmount = $raw * ($discountValue / 100);
            } elseif ($discountType === 'nominal') {
                $discountAmount = $qty * (float) $discountValue;
            }

            $discountAmount = min($raw, max(0, $discountAmount));

            $item['discount_amount'] = $discountAmount;
            $item['subtotal'] = max(0, $raw - $discountAmount);

            // Gunakan Eloquent create agar casts (array -> json untuk logo_ids, bahan_kain_ids, dll)
            // dan fillable diterapkan dengan benar tanpa error "Array to string conversion"
            $created = OrderItem::create($item);

            foreach ($filteredNamesets as $idx => $ns) {
                $allNamesets[] = [
                    'id'              => (string) \Illuminate\Support\Str::uuid(),
                    'order_item_id'   => $created->id,
                    'nama_punggung'   => $ns['nama_punggung'] ?? null,
                    'nomor_punggung'  => $ns['nomor_punggung'] ?? null,
                    'nama_dada'       => $ns['nama_dada'] ?? null,
                    'nomor_dada'      => $ns['nomor_dada'] ?? null,
                    'nama_lengan'     => $ns['nama_lengan'] ?? null,
                    'nomor_lengan'    => $ns['nomor_lengan'] ?? null,
                    'nomor_punggung_2'=> $ns['nomor_punggung_2'] ?? null,
                    'nama_punggung_2' => $ns['nama_punggung_2'] ?? null,
                    'size_id'         => !empty($ns['size_id']) ? $ns['size_id'] : null,
                    'size_label'      => $ns['size_label'] ?? null,
                    'size_celana_id'  => !empty($ns['size_celana_id']) ? $ns['size_celana_id'] : null,
                    'size_celana_label' => $ns['size_celana_label'] ?? null,
                    'keterangan'      => $ns['keterangan'] ?? null,
                    'urutan'          => $idx,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ];
            }
        }

        // Bulk insert semua namesets sekaligus (sangat efisien untuk puluhan/ratusan record pemain)
        if (!empty($allNamesets)) {
            foreach (array_chunk($allNamesets, 500) as $chunk) {
                OrderNameset::insert($chunk);
            }
        }
    }

    private function syncPayments(Order $order, array $payments, int $userId): void
    {
        // Untuk simplicity, payment hanya ditambah (tidak overwrite existing).
        // CRUD pembayaran lengkap tersedia via addPayment().
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $isFinanceOrAdmin = $user && ($user->hasRole('superadmin') || $user->hasRole('owner') || $user->hasRole('admin_keuangan'));

        foreach ($payments as $p) {
            OrderPayment::create([
                ...$p,
                'order_id' => $order->id,
                'recorded_by' => $userId,
                'verified_by' => $isFinanceOrAdmin ? $userId : null,
                'verified_at' => $isFinanceOrAdmin ? now() : null,
            ]);
        }
    }

    private function guardBrandOwnership(Request $request, Order $order): void
    {
        $user = $request->user();
        if ($user->isSuperadmin()) return;

        // owner & other roles that can see all their brands
        if ($user->hasRole('owner')) {
            abort_unless($user->hasAccessToBrand($order->brand_id), 403);
            return;
        }

        // admin_reseller can access orders on any brand they have access to
        // (hub context + all its branches, or a specific branch context)
        abort_unless($user->hasAccessToBrand($order->brand_id), 403);
    }

    private function logoDataUri(?string $logoPath): string
    {
        return \App\Support\PdfHelper::resolveImageForPdf($logoPath);
    }

    private function resolveItemNamesInBatch(Order $order): void
    {
        $allLogoIds = [];
        $allBahanKainIds = [];
        foreach ($order->items as $item) {
            if (!empty($item->logo_ids) && is_array($item->logo_ids)) {
                $allLogoIds = array_merge($allLogoIds, $item->logo_ids);
            }
            if (!empty($item->bahan_kain_ids) && is_array($item->bahan_kain_ids)) {
                $allBahanKainIds = array_merge($allBahanKainIds, $item->bahan_kain_ids);
            }
            if (!empty($item->bahan_kain_bawahan_ids) && is_array($item->bahan_kain_bawahan_ids)) {
                $allBahanKainIds = array_merge($allBahanKainIds, $item->bahan_kain_bawahan_ids);
            }
        }
        $allLogoIds = array_unique(array_filter($allLogoIds));
        $allBahanKainIds = array_unique(array_filter($allBahanKainIds));

        $logos = !empty($allLogoIds)
            ? Logo::whereIn('id', $allLogoIds)->pluck('nama', 'id')->toArray()
            : [];
        $bahanKains = !empty($allBahanKainIds)
            ? BahanKain::whereIn('id', $allBahanKainIds)->pluck('nama', 'id')->toArray()
            : [];

        foreach ($order->items as $item) {
            $itemLogos = [];
            if (!empty($item->logo_ids) && is_array($item->logo_ids)) {
                foreach ($item->logo_ids as $lid) {
                    if (isset($logos[$lid])) {
                        $itemLogos[] = $logos[$lid];
                    }
                }
            }
            $item->logo_names = $itemLogos;

            $itemBahanKains = [];
            if (!empty($item->bahan_kain_ids) && is_array($item->bahan_kain_ids)) {
                foreach ($item->bahan_kain_ids as $bkid) {
                    if (isset($bahanKains[$bkid])) {
                        $itemBahanKains[] = $bahanKains[$bkid];
                    }
                }
            }
            $item->bahan_kains_names = !empty($itemBahanKains) ? implode(', ', $itemBahanKains) : null;

            $itemBahanKainBawahans = [];
            if (!empty($item->bahan_kain_bawahan_ids) && is_array($item->bahan_kain_bawahan_ids)) {
                foreach ($item->bahan_kain_bawahan_ids as $bkid) {
                    if (isset($bahanKains[$bkid])) {
                        $itemBahanKainBawahans[] = $bahanKains[$bkid];
                    }
                }
            }
            $item->bahan_kain_bawahan_names = !empty($itemBahanKainBawahans) ? implode(', ', $itemBahanKainBawahans) : null;
        }
    }

    public function updateShipping(Request $request, Order $order)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        abort_unless($user && ($user->can('order.update') || $user->can('production.update-progress') || $user->hasRole(['supervisor', 'superadmin', 'admin_produksi', 'owner'])), 403, 'Unauthorized');

        $data = $request->validate([
            'ekspedisi_id' => ['nullable', 'uuid', 'exists:ekspedisi,id'],
            'no_resi' => ['nullable', 'string', 'max:100'],
        ]);

        $ekspedisiName = $data['ekspedisi_id'] ? \App\Models\Master\Ekspedisi::find($data['ekspedisi_id'])?->nama : null;

        $oldEkspedisi = $order->nama_ekspedisi;
        $oldResi = $order->no_resi;

        DB::transaction(function () use ($order, $data, $ekspedisiName, $user, $oldEkspedisi, $oldResi) {
            $order->update([
                'ekspedisi_id' => $data['ekspedisi_id'],
                'nama_ekspedisi' => $ekspedisiName,
                'no_resi' => $data['no_resi'],
            ]);

            // Sync with Invoice
            /** @var Invoice|null $invoice */
            $invoice = $order->invoices()->first();
            if ($invoice) {
                $invoice->update([
                    'jasa_pengiriman' => $ekspedisiName,
                ]);
            }

            // Log changes to POChangeLog for audit
            if ($oldEkspedisi !== $ekspedisiName) {
                \App\Models\Order\POChangeLog::create([
                    'order_id' => $order->id,
                    'field_changed' => 'nama_ekspedisi',
                    'old_value' => $oldEkspedisi,
                    'new_value' => $ekspedisiName,
                    'change_reason' => 'Perubahan Ekspedisi via Pengiriman',
                    'changed_by' => $user->id,
                ]);
            }

            if ($oldResi !== $data['no_resi']) {
                \App\Models\Order\POChangeLog::create([
                    'order_id' => $order->id,
                    'field_changed' => 'no_resi',
                    'old_value' => $oldResi,
                    'new_value' => $data['no_resi'],
                    'change_reason' => 'Perubahan No Resi via Pengiriman',
                    'changed_by' => $user->id,
                ]);
            }
        });

        // Invalidate dashboard & gantt/kanban cache specifically without wiping global caches
        \App\Services\CacheService::forgetDashboard();
        \App\Services\CacheService::forgetProductionViews($order->brand_id);

        return back()->with('success', 'Data pengiriman berhasil diperbarui.');
    }
}
