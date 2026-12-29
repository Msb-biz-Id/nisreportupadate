<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Models\Settings\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class IdealNotificationService
{
    /**
     * Dispatch system event notification to target users with deduplication lock.
     */
    public static function dispatch(string $eventKey, array $payload): array
    {
        $noPo = $payload['no_po'] ?? '';
        $stage = $payload['stage'] ?? '';
        $status = $payload['status'] ?? '';
        $brandId = $payload['brand_id'] ?? null;

        // Automatically resolve reseller brand to enforce strict brand isolation for notifications
        if (!empty($noPo)) {
            if (str_starts_with($noPo, 'Tanda Jadi ')) {
                $depNo = str_replace('Tanda Jadi ', '', $noPo);
                $deposit = \App\Models\Order\DesignDeposit::where('deposit_number', $depNo)->with('customer.brand')->first();
                if ($deposit && $deposit->customer && $deposit->customer->brand && $deposit->customer->brand->isReseller()) {
                    $resellerBrand = $deposit->customer->brand;
                    $brandId = $resellerBrand->id;
                    $payload['brand_id'] = $resellerBrand->id;
                    $payload['brand_nama'] = $resellerBrand->nama_brand;
                }
            } else {
                $order = \App\Models\Order\Order::where('no_po', $noPo)->first();
                if ($order) {
                    $resellerBrand = $order->resolveResellerBrand();
                    if ($resellerBrand) {
                        $brandId = $resellerBrand->id;
                        $payload['brand_id'] = $resellerBrand->id;
                        $payload['brand_nama'] = $resellerBrand->nama_brand;
                    }
                }
            }
        }

        // 1. Deduplication Lock (Cache lock for 3 seconds to prevent double clicks but allow quick sequential actions)
        $fingerprint = md5($eventKey . '_' . $noPo . '_' . $stage . '_' . $status . '_' . $brandId . '_' . serialize($payload));
        $lockKey = 'notif_lock_' . $fingerprint;

        if (Cache::has($lockKey)) {
            \Illuminate\Support\Facades\Log::info("Notification deduplicated. Key: {$eventKey}, PO: {$noPo}");
            return []; // Ignore duplicate request
        }
        Cache::put($lockKey, true, 3);

        \Illuminate\Support\Facades\Log::info("Dispatching Notification. Key: {$eventKey}, PO: {$noPo}, Fingerprint: {$fingerprint}");

        // 2. Fetch Notification Matrix Configuration
        $settingsJson = SystemSetting::get('notification_matrix', $eventKey);
        $settings = $settingsJson ? json_decode($settingsJson, true) : null;

        if (empty($settings)) {
            $defaults = [
                'order_published' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_produksi', 'owner'],
                    'sound' => 'success-tada'
                ],
                'special_order_created' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_keuangan', 'owner'],
                    'sound' => 'warning-alert'
                ],
                'progress_updated' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'admin_reseller', 'owner'],
                    'sound' => 'bell-chime'
                ],
                'rijek_reported' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'owner'],
                    'sound' => 'warning-alert'
                ],
                'refund_submitted' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_keuangan', 'owner'],
                    'sound' => 'cash-register'
                ],
                'refund_processed' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'admin_reseller', 'owner'],
                    'sound' => 'bell-chime'
                ],
                'payment_submitted' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_keuangan', 'owner'],
                    'sound' => 'cash-register'
                ],
                'payment_verified' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'owner'],
                    'sound' => 'success-tada'
                ],
                'unlock_requested' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['superadmin', 'owner', 'supervisor'],
                    'sound' => 'warning-alert'
                ],
                'order_unlocked' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'admin_reseller', 'owner'],
                    'sound' => 'success-tada'
                ],
                'relock_requested' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['superadmin', 'owner', 'supervisor'],
                    'sound' => 'warning-alert'
                ],
                'order_locked' => [
                    'in_app' => true,
                    'whatsapp' => false,
                    'telegram' => false,
                    'os_desktop' => true,
                    'roles' => ['admin_brand', 'admin_reseller', 'owner'],
                    'sound' => 'success-tada'
                ],
                // ===== Modul Purchasing (hanya di aplikasi, tanpa email/WhatsApp) =====
                'purchasing_payment_due_today' => [
                    'in_app' => true, 'whatsapp' => false, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_purchasing', 'owner'], 'sound' => 'warning-alert',
                ],
                'purchasing_payment_overdue' => [
                    'in_app' => true, 'whatsapp' => false, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_purchasing', 'owner'], 'sound' => 'warning-alert',
                ],
                // ===== Modul Kepegawaian (HCM) =====
                'hcm_probation_warning' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => true,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'warning-alert',
                ],
                'hcm_contract_expired_warning' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => true,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'warning-alert',
                ],
                'hcm_unexcused_absence' => [
                    'in_app' => true, 'whatsapp' => false, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'warning-alert',
                ],
                'hcm_leave_proof' => [
                    'in_app' => true, 'whatsapp' => false, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'warning-alert',
                ],
                'hcm_overtime_validation_reminder' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'bell-chime',
                ],
                'hcm_overtime_ready_to_pay' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => true,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'cash-register',
                ],
                'hcm_meal_allowance_ready_to_pay' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => true,
                    'os_desktop' => true, 'roles' => ['admin_hcm'], 'sound' => 'cash-register',
                ],
                'hcm_payout_completed' => [
                    'in_app' => true, 'whatsapp' => false, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_hcm', 'owner'], 'sound' => 'success-tada',
                ],
                'hcm_event_reminder' => [
                    'in_app' => true, 'whatsapp' => true, 'telegram' => false,
                    'os_desktop' => true, 'roles' => ['admin_hcm', 'staff_hcm'], 'sound' => 'bell-chime',
                ],
            ];
            $settings = $defaults[$eventKey] ?? [
                'in_app' => true,
                'whatsapp' => false,
                'telegram' => false,
                'os_desktop' => true,
                'roles' => ['owner'],
                'sound' => 'bell-chime'
            ];
        }

        // 3. Resolve Target Users by RBAC Roles
        $roles = $settings['roles'] ?? [];
        if (empty($roles)) {
            return [];
        }

        $rolesToQuery = $roles;
        if (!in_array('superadmin', $rolesToQuery, true)) {
            $rolesToQuery[] = 'superadmin';
        }

        try {
            $existingRoles = \Spatie\Permission\Models\Role::whereIn('name', $rolesToQuery)->pluck('name')->toArray();
            if (empty($existingRoles)) {
                return [];
            }
            $usersQuery = User::role($existingRoles);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Failed to query users by roles for notification {$eventKey}: " . $e->getMessage());
            return [];
        }

        // 4. Filter by Brand Access (unless superadmin, owner, keuangan, or produksi)
        if ($brandId) {
            $users = $usersQuery->get()->filter(function ($u) use ($brandId) {
                return $u->isSuperadmin() || 
                       $u->hasRole(['owner', 'admin_keuangan', 'admin_produksi']) || 
                       $u->hasAccessToBrand($brandId);
            });
        } else {
            $users = $usersQuery->get();
        }

        // 5. Send Notification
        if ($users->isNotEmpty()) {
            try {
                Notification::send($users, new SystemEventNotification($eventKey, $payload, $settings));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Failed to send notification for event {$eventKey}: " . $e->getMessage(), [
                    'payload' => $payload,
                    'exception' => $e
                ]);
            }
        }

        return $users->pluck('id')->toArray();
    }

    /**
     * Mark all unread notifications of a certain type/event and PO number as read for all users.
     */
    public static function markAsReadForResource(string $eventKey, string $noPo): void
    {
        if (empty($noPo)) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('notifications')
            ->whereNull('read_at')
            ->where(function ($query) use ($eventKey) {
                $query->where('type', SystemEventNotification::class)
                      ->orWhere('type', 'like', '%' . $eventKey . '%');
            })
            ->where(function ($query) use ($eventKey) {
                $query->where('data', 'like', '%"event_key":"' . $eventKey . '"%')
                      ->orWhere('data', 'like', '%"event_key": "' . $eventKey . '"%')
                      ->orWhere('data', 'like', '%"type":"' . $eventKey . '"%')
                      ->orWhere('data', 'like', '%"type": "' . $eventKey . '"%');
            })
            ->where(function ($query) use ($noPo) {
                $query->where('data', 'like', '%"no_po":"' . $noPo . '"%')
                      ->orWhere('data', 'like', '%"no_po": "' . $noPo . '"%');
            })
            ->update(['read_at' => now()]);
    }
}
