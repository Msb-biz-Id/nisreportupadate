<?php

namespace App\Services\Purchasing;

use App\Models\Hcm\HcmEmployee;
use App\Models\Purchasing\PurchasingAsset;
use App\Models\Purchasing\PurchasingAssetMutation;
use App\Models\Purchasing\PurchasingAssetRetirement;
use App\Models\Purchasing\PurchasingAssetSuggestion;
use App\Models\Purchasing\PurchasingMasterOption;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PurchasingAssetService
{
    public function __construct(
        protected PurchasingAssetCodeService $codeService
    ) {}

    /**
     * Registrasi Aset Tahap 1: Quick Registration.
     *
     * @param  array<int, UploadedFile>  $productPhotos
     */
    public function quickRegister(
        array $data,
        ?User $user = null,
        array $productPhotos = [],
        ?UploadedFile $receiptPhoto = null
    ): PurchasingAsset {
        return DB::transaction(function () use ($data, $user, $productPhotos, $receiptPhoto) {
            $purchaseDate = !empty($data['purchase_date']) ? Carbon::parse($data['purchase_date']) : Carbon::today();
            $deptName = $data['department'] ?? 'Umum';
            $deptCode = $data['department_code'] ?? $this->codeService->resolveDepartmentCode($deptName);
            $catCode = $this->codeService->sanitizeCategoryCode($data['category_code']);

            $codeResult = $this->codeService->generateAssetCode(
                $catCode,
                $deptCode,
                (int) $purchaseDate->format('Y')
            );

            $picName = null;
            if (!empty($data['pic_employee_id'])) {
                $employee = HcmEmployee::find($data['pic_employee_id']);
                $picName = $employee?->name;
            } elseif (!empty($data['pic_employee_name'])) {
                $picName = $data['pic_employee_name'];
            }

            // Ambil ID kategori aset jika ada di purchasing_master_options
            $categoryOption = PurchasingMasterOption::where('category', 'asset_category')
                ->where('code', $catCode)
                ->first();

            $asset = PurchasingAsset::create([
                'asset_code' => $codeResult['asset_code'],
                'category_code' => $codeResult['category_code'],
                'department_code' => $codeResult['department_code'],
                'year_code' => $codeResult['year_code'],
                'sequence_number' => $codeResult['sequence_number'],
                'registration_stage' => 'QUICK_REGISTERED',
                'order_id' => $data['order_id'] ?? null,
                'pic_employee_id' => $data['pic_employee_id'] ?? null,
                'pic_employee_name' => $picName,
                'asset_name' => $data['asset_name'],
                'asset_category_id' => $categoryOption?->id ?? ($data['asset_category_id'] ?? null),
                'specification' => $data['specification'] ?? null,
                'unit' => $data['unit'] ?? 'Unit',
                'quantity' => (int) ($data['quantity'] ?? 1),
                'location_id' => $data['location_id'] ?? null,
                'department' => $deptName,
                'division' => $data['division'] ?? null,
                'position' => $data['position'] ?? 'Umum',
                'vendor_id' => $data['vendor_id'] ?? null,
                'supplier_name' => $data['supplier_name'] ?? null,
                'purchase_date' => $purchaseDate->toDateString(),
                'received_date' => $data['received_date'] ?? $purchaseDate->toDateString(),
                'acquisition_cost' => (float) ($data['acquisition_cost'] ?? 0.00),
                'warranty_duration' => $data['warranty_duration'] ?? null,
                'warranty_expires_at' => $data['warranty_expires_at'] ?? null,
                'receipt_number' => $data['receipt_number'] ?? null,
                'warranty_code' => $data['warranty_code'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'barcode_qr_code' => $data['barcode_qr_code'] ?? $codeResult['asset_code'],
                'status' => 'ACTIVE',
                'notes' => $data['notes'] ?? null,
            ]);

            $storedFiles = $this->storeAssetFiles($asset, $productPhotos, $receiptPhoto);
            if (!empty($storedFiles['product_photos']) || !empty($storedFiles['receipt_photo_path'])) {
                $asset->update(array_filter([
                    'product_photos' => !empty($storedFiles['product_photos']) ? $storedFiles['product_photos'] : null,
                    'receipt_photo_path' => $storedFiles['receipt_photo_path'],
                ], fn ($val) => $val !== null));
            }

            ActivityLogger::log(
                'create',
                'purchasing',
                $asset,
                "Registrasi cepat aset {$asset->asset_code}: {$asset->asset_name} ({$asset->department})"
            );

            return $asset;
        });
    }

    /** Buat atau perbarui aset otomatis dari satu barang RO. Kode hanya berganti bila departemennya berubah. */
    public function registerFromOrder(array $data, ?PurchasingAsset $asset, ?User $user): PurchasingAsset
    {
        if (!$asset) {
            return $this->quickRegister($data + ['category_code' => $this->categoryCodeFor($data['asset_name'])], $user);
        }

        if ($asset->department !== $data['department']) {
            $code = $this->codeService->generateMutatedAssetCode($asset, $data['department']);
            $data += array_intersect_key($code, array_flip(['asset_code', 'department_code', 'sequence_number'])) + ['barcode_qr_code' => $code['asset_code']];
        }
        $asset->update($data);

        return $asset;
    }

    /** Kategori aset dari kata kunci terpanjang yang ada di nama barang; bila tidak ada, Peralatan Kantor (KTK). */
    private function categoryCodeFor(string $itemName): string
    {
        $match = PurchasingAssetSuggestion::pluck('category_code', 'keyword')
            ->filter(fn ($code, $keyword) => $keyword !== '' && mb_stripos($itemName, (string) $keyword) !== false)
            ->sortKeysUsing(fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a))
            ->first();

        return $match ?? 'KTK';
    }

    /**
     * Registrasi Aset Tahap 2: Deep Registration (Lengkapi spesifikasi fisik, serial number, garansi, dll).
     *
     * @param  array<int, UploadedFile>  $productPhotos
     */
    public function completeRegistration(
        PurchasingAsset $asset,
        array $data,
        ?User $user = null,
        array $productPhotos = [],
        ?UploadedFile $receiptPhoto = null
    ): PurchasingAsset {
        $this->assertNotRetired($asset);

        return DB::transaction(function () use ($asset, $data, $productPhotos, $receiptPhoto) {
            $updates = [
                'registration_stage' => 'COMPLETED',
            ];

            if (array_key_exists('specification', $data)) {
                $updates['specification'] = $data['specification'];
            }
            if (array_key_exists('serial_number', $data)) {
                $updates['serial_number'] = $data['serial_number'];
            }
            if (array_key_exists('barcode_qr_code', $data)) {
                $updates['barcode_qr_code'] = $data['barcode_qr_code'];
            }
            if (array_key_exists('warranty_duration', $data)) {
                $updates['warranty_duration'] = $data['warranty_duration'];
            }
            if (array_key_exists('warranty_expires_at', $data)) {
                $updates['warranty_expires_at'] = $data['warranty_expires_at'];
            }
            if (array_key_exists('receipt_number', $data)) {
                $updates['receipt_number'] = $data['receipt_number'];
            }
            if (array_key_exists('warranty_code', $data)) {
                $updates['warranty_code'] = $data['warranty_code'];
            }
            if (array_key_exists('location_id', $data)) {
                $updates['location_id'] = $data['location_id'];
            }
            if (array_key_exists('unit', $data)) {
                $updates['unit'] = $data['unit'];
            }
            if (array_key_exists('notes', $data)) {
                $updates['notes'] = $data['notes'];
            }
            if (!empty($data['pic_employee_id'])) {
                $updates['pic_employee_id'] = $data['pic_employee_id'];
                $emp = HcmEmployee::find($data['pic_employee_id']);
                $updates['pic_employee_name'] = $emp?->name;
            }

            // Kelola daftar foto produk (hapus parsial + tambah foto baru)
            $existingPhotos = is_array($asset->product_photos) ? $asset->product_photos : [];
            $removedPhotos = is_array($data['removed_product_photos'] ?? null) ? $data['removed_product_photos'] : [];

            if (!empty($removedPhotos)) {
                foreach ($removedPhotos as $removePath) {
                    if (is_string($removePath) && in_array($removePath, $existingPhotos, true)) {
                        if (Storage::disk('public')->exists($removePath)) {
                            Storage::disk('public')->delete($removePath);
                        }
                    }
                }
                $existingPhotos = array_values(array_diff($existingPhotos, $removedPhotos));
            }

            $storedFiles = $this->storeAssetFiles($asset, $productPhotos, $receiptPhoto);

            if (!empty($storedFiles['product_photos']) || !empty($removedPhotos)) {
                $updates['product_photos'] = array_values(array_merge($existingPhotos, $storedFiles['product_photos']));
            }

            if (!empty($storedFiles['receipt_photo_path'])) {
                if ($asset->receipt_photo_path && Storage::disk('public')->exists($asset->receipt_photo_path)) {
                    Storage::disk('public')->delete($asset->receipt_photo_path);
                }
                $updates['receipt_photo_path'] = $storedFiles['receipt_photo_path'];
            }

            $asset->update($updates);

            ActivityLogger::log(
                'update',
                'purchasing',
                $asset,
                "Melengkapi data fisik aset {$asset->asset_code}: {$asset->asset_name}"
            );

            return $asset->fresh();
        });
    }

    /** Catat servis aset dan ubah status aset sesuai hasil servisnya. */
    public function recordMaintenance(PurchasingAsset $asset, array $data): void
    {
        $this->assertNotRetired($asset);

        DB::transaction(function () use ($asset, $data) {
            $asset->maintenances()->create($data);
            $asset->update(['status' => $data['status'] === 'IN_PROGRESS' ? 'MAINTENANCE' : 'ACTIVE']);
        });
    }

    private function assertNotRetired(PurchasingAsset $asset): void
    {
        if ($asset->status === 'RETIRED') {
            throw new InvalidArgumentException("Aset {$asset->asset_code} sudah dipensiunkan, jadi datanya tidak dapat diubah lagi.");
        }
    }

    /**
     * Mutasi Aset Antar-Departemen (Regenerasi kode resmi & catat riwayat permanen).
     */
    public function mutateAsset(PurchasingAsset $asset, array $data, User $user): PurchasingAssetMutation
    {
        $this->assertNotRetired($asset);

        return DB::transaction(function () use ($asset, $data, $user) {
            $toDepartmentName = $data['to_department'];
            $toDepartmentCode = $this->codeService->resolveDepartmentCode($toDepartmentName);

            // Kode aset hanya berganti bila departemennya memang pindah
            $codeResult = $toDepartmentCode === $asset->department_code
                ? $asset->only(['asset_code', 'department_code', 'sequence_number'])
                : $this->codeService->generateMutatedAssetCode($asset, $toDepartmentCode);

            // Simpan riwayat mutasi
            $mutation = PurchasingAssetMutation::create([
                'asset_id' => $asset->id,
                'old_asset_code' => $asset->asset_code,
                'new_asset_code' => $codeResult['asset_code'],
                'from_department_code' => $asset->department_code,
                'to_department_code' => $codeResult['department_code'],
                'from_department_name' => $asset->department,
                'to_department_name' => $toDepartmentName,
                'mutation_date' => $data['mutation_date'] ?? Carbon::today()->toDateString(),
                'pic_user_id' => $user->id,
                'notes' => $data['notes'] ?? null,
            ]);

            // Siapkan update untuk aset
            $assetUpdates = [
                'asset_code' => $codeResult['asset_code'],
                'department_code' => $codeResult['department_code'],
                'sequence_number' => $codeResult['sequence_number'],
                'department' => $toDepartmentName,
                'division' => $data['to_division'] ?? $asset->division,
                'position' => $data['to_position'] ?? $asset->position,
                'status' => 'ACTIVE',
            ];

            if (!empty($data['to_pic_employee_id'])) {
                $newPic = HcmEmployee::find($data['to_pic_employee_id']);
                $assetUpdates['pic_employee_id'] = $newPic?->id;
                $assetUpdates['pic_employee_name'] = $newPic?->name;
            }

            if (!empty($data['to_location_id'])) {
                $assetUpdates['location_id'] = $data['to_location_id'];
            }

            $asset->update($assetUpdates);

            ActivityLogger::log(
                'asset-mutate',
                'purchasing',
                $asset,
                "Mutasi aset dari {$mutation->from_department_name} ke {$mutation->to_department_name} (Kode baru: {$asset->asset_code})"
            );

            return $mutation;
        });
    }

    /**
     * Asset Retirement (Pelepasan/Pensiun Aset, Dampak Nilai Buku & Approval).
     */
    public function retireAsset(PurchasingAsset $asset, array $data, User $user): PurchasingAssetRetirement
    {
        $this->assertNotRetired($asset);

        return DB::transaction(function () use ($asset, $data, $user) {
            $retirement = PurchasingAssetRetirement::create([
                'asset_id' => $asset->id,
                'retired_at' => $data['retired_at'] ?? Carbon::today()->toDateString(),
                'department' => $asset->department,
                'division' => $asset->division,
                'position' => $asset->position,
                'location_id' => $data['location_id'] ?? $asset->location_id,
                'retirement_reason' => $data['retirement_reason'],
                'final_condition' => $data['final_condition'],
                'disposal_method' => $data['disposal_method'],
                'book_value' => (float) ($data['book_value'] ?? 0.00),
                'disposal_price' => isset($data['disposal_price']) ? (float) $data['disposal_price'] : null,
                'handover_document_path' => $data['handover_document_path'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $asset->update([
                'status' => 'RETIRED',
            ]);

            ActivityLogger::log(
                'retire',
                'purchasing',
                $asset,
                "Pelepasan aset {$asset->asset_code} ({$asset->asset_name}) - Metode: {$retirement->disposal_method}"
            );

            return $retirement;
        });
    }

    /**
     * Smart Suggestion Engine: Pencocokan keyword nama barang ke kategori aset resmi.
     *
     * @return array<int, array{category_code: string, category_name: string}>
     */
    public function suggestCategories(string $keyword): array
    {
        $clean = trim($keyword);
        if (empty($clean)) {
            return [];
        }

        // 1. Coba pencocokan kata kunci di purchasing_asset_suggestions
        $suggestions = PurchasingAssetSuggestion::where('keyword', 'LIKE', "%{$clean}%")
            ->limit(5)
            ->get(['category_code', 'category_name']);

        if ($suggestions->isNotEmpty()) {
            return $suggestions->toArray();
        }

        // 2. Fallback pencocokan kata di master option asset_category
        $masterCategories = PurchasingMasterOption::where('category', 'asset_category')
            ->where('is_active', true)
            ->where(function ($q) use ($clean) {
                $q->where('name', 'LIKE', "%{$clean}%")
                  ->orWhere('code', 'LIKE', "%{$clean}%");
            })
            ->limit(5)
            ->get(['code as category_code', 'name as category_name']);

        return $masterCategories->toArray();
    }

    /**
     * Tentukan nama folder direktori penyimpanan yang aman berdasarkan nama aset.
     */
    protected function resolveAssetFolder(PurchasingAsset $asset): string
    {
        $slug = Str::slug((string) $asset->asset_name);

        return $slug !== '' ? $slug : 'asset-' . ($asset->id ?? 'item');
    }

    /**
     * Simpan file foto produk (multi-upload) dan foto nota/kwitansi ke folder nama aset.
     *
     * @param  array<int, UploadedFile>  $productPhotos
     * @return array{product_photos: array<int, string>, receipt_photo_path: ?string}
     */
    protected function storeAssetFiles(
        PurchasingAsset $asset,
        array $productPhotos = [],
        ?UploadedFile $receiptPhoto = null
    ): array {
        $folder = $this->resolveAssetFolder($asset);
        $baseDir = "purchasing/assets/{$folder}";
        $storedProducts = [];

        foreach ($productPhotos as $idx => $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $ext = $file->extension() ?: 'jpg';
                $filename = time() . "_{$idx}_" . Str::random(6) . ".{$ext}";
                $storedProducts[] = $file->storeAs("{$baseDir}/products", $filename, 'public');
            }
        }

        $storedReceipt = null;
        if ($receiptPhoto instanceof UploadedFile && $receiptPhoto->isValid()) {
            $ext = $receiptPhoto->extension() ?: 'jpg';
            $filename = time() . '_nota_' . Str::random(6) . ".{$ext}";
            $storedReceipt = $receiptPhoto->storeAs("{$baseDir}/receipts", $filename, 'public');
        }

        return [
            'product_photos' => $storedProducts,
            'receipt_photo_path' => $storedReceipt,
        ];
    }
}
