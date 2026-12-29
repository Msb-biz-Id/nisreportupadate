<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Broadcasting\PrivateChannel;
use App\Channels\WhatsappChannel;
use App\Channels\TelegramChannel;

class SystemEventNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public string $eventKey,
        public array $payload,
        public array $settings
    ) {
        if (app()->environment('local') && config('queue.default') === 'sync') {
            $this->connection = 'sync';
        }
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        $channels = [];

        if ($this->settings['in_app'] ?? true) {
            $channels[] = 'database';
            $broadcastDriver = config('broadcasting.default');
            if ($broadcastDriver && $broadcastDriver !== 'null') {
                $channels[] = 'broadcast';
            }
        }

        if ($this->settings['whatsapp'] ?? false) {
            if ((bool) \App\Models\Settings\SystemSetting::get('system', 'whatsapp_enabled', true)) {
                $channels[] = WhatsappChannel::class;
            }
        }

        if ($this->settings['telegram'] ?? false) {
            if ((bool) \App\Models\Settings\SystemSetting::get('system', 'telegram_enabled', false)) {
                $channels[] = TelegramChannel::class;
            }
        }

        if ($this->settings['email'] ?? false) {
            if ((bool) \App\Models\Settings\SystemSetting::get('system', 'email_enabled', true)) {
                $channels[] = 'mail';
            }
        }

        return $channels;
    }

    /**
     * Get Mail representation of the notification.
     */
    public function toMail(mixed $notifiable): \Illuminate\Notifications\Messages\MailMessage
    {
        $title = $this->getTitle();
        $body = $this->getBody();
        $actionUrl = $this->payload['action_url'] ?? null;
        $appName = \App\Models\Settings\SystemSetting::get('seo', 'site_name', config('app.name', 'ProTrack'));

        $mailMessage = (new \Illuminate\Notifications\Messages\MailMessage)
            ->subject("[{$appName}] {$title}")
            ->greeting("Halo " . ($notifiable->name ?? 'User') . ",")
            ->line($body);

        if ($actionUrl) {
            $mailMessage->action($this->payload['action_label'] ?? 'Buka Halaman', url($actionUrl));
        }

        return $mailMessage;
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [
            'type' => $this->eventKey,
            'event_key' => $this->eventKey,
            'title' => $this->getTitle(),
            'body' => $this->getBody(),
            'no_po' => $this->payload['no_po'] ?? null,
            'action_url' => $this->payload['action_url'] ?? null,
            'sound' => $this->settings['sound'] ?? 'bell-chime',
        ];
    }

    /**
     * Get the broadcastable representation of the notification.
     */
    public function toBroadcast($notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'id' => $this->id,
            'type' => $this->eventKey,
            'event_key' => $this->eventKey,
            'title' => $this->getTitle(),
            'body' => $this->getBody(),
            'no_po' => $this->payload['no_po'] ?? null,
            'action_url' => $this->payload['action_url'] ?? null,
            'sound' => $this->settings['sound'] ?? 'bell-chime',
        ]);
    }



    /**
     * Get WhatsApp formatted message.
     */
    public function toWhatsapp($notifiable): ?string
    {
        $emoji = $this->getEmoji();
        $title = $this->getTitle();
        $body = $this->getBody();
        $actionUrl = $this->payload['action_url'] ?? null;

        $appName = \App\Models\Settings\SystemSetting::get('seo', 'site_name', config('app.name', 'ProTrack'));
        $msg = "*[{$appName}]* {$emoji} *{$title}*\n\n{$body}";
        if ($actionUrl) {
            $msg .= "\n\nDetail: " . url($actionUrl);
        }
        return $msg;
    }

    /**
     * Get Telegram formatted message.
     */
    public function toTelegram($notifiable): ?string
    {
        $emoji = $this->getEmoji();
        $title = $this->getTitle();
        $body = $this->getBody();
        $actionUrl = $this->payload['action_url'] ?? null;

        $appName = \App\Models\Settings\SystemSetting::get('seo', 'site_name', config('app.name', 'ProTrack'));
        $msg = "*[{$appName}]* {$emoji} *{$title}*\n\n{$body}";
        if ($actionUrl) {
            // Escapes or formats URL for MarkdownV2 if required, but standard Markdown is fine
            $msg .= "\n\nDetail: [Buka Halaman](" . url($actionUrl) . ")";
        }
        return $msg;
    }

    // Helper functions
    public function getTitle(): string
    {
        if ($this->eventKey === 'payment_submitted') {
            $type = $this->payload['payment_type'] ?? 'pembayaran';
            return match($type) {
                'dp' => 'DP PO Diajukan',
                'pelunasan' => 'Pelunasan PO Diajukan',
                'ongkir' => 'Ongkir PO Diajukan',
                'tambahan_produk' => 'Tambahan Produk PO Diajukan',
                'cashback' => 'Cashback PO Diajukan',
                'return' => 'Return PO Diajukan',
                default => 'Pembayaran PO Diajukan',
            };
        }

        if ($this->eventKey === 'payment_verified') {
            $type = $this->payload['payment_type'] ?? 'pembayaran';
            return match($type) {
                'dp' => 'DP PO Diverifikasi',
                'pelunasan' => 'Pelunasan PO Diverifikasi',
                'ongkir' => 'Ongkir PO Diverifikasi',
                'tambahan_produk' => 'Tambahan Produk PO Diverifikasi',
                'cashback' => 'Cashback PO Diverifikasi',
                'return' => 'Return PO Diverifikasi',
                default => 'Pembayaran PO Diverifikasi',
            };
        }

        return match ($this->eventKey) {
            'special_order_created' => 'Special Order Baru Dibuat',
            'order_published' => 'PO Baru Diterbitkan',
            'order_completed' => 'PO Selesai',
            'progress_updated' => 'Progress PO Diperbarui',
            'rijek_reported' => 'Laporan Rijek Baru',
            'refund_submitted' => 'Pengajuan Refund Dana',
            'refund_processed' => 'Pengajuan Refund Diproses',
            'unlock_requested' => 'Permohonan Unlock PO Diajukan',
            'order_unlocked' => 'PO Berhasil Di-unlock',
            'relock_requested' => 'Permohonan Re-lock PO Diajukan',
            'order_locked' => 'PO Berhasil Di-lock',
            // Modul Purchasing
            'purchasing_payment_due_today' => 'Tagihan RO Jatuh Tempo Hari Ini',
            'purchasing_payment_overdue' => 'Tagihan RO Lewat Tempo',
            // Modul Kepegawaian (HCM)
            'hcm_probation_warning' => 'Evaluasi Probation Karyawan',
            'hcm_contract_expired_warning' => 'Peringatan Berakhirnya Kontrak PKWT',
            'hcm_unexcused_absence' => 'Peringatan Mangkir (Unexcused Absence)',
            'hcm_leave_proof' => 'Bukti Izin Karyawan',
            'hcm_overtime_validation_reminder' => 'Pengingat Validasi Lembur Mingguan',
            'hcm_overtime_ready_to_pay' => 'Rekap Lembur Siap Dicairkan',
            'hcm_meal_allowance_ready_to_pay' => 'Rekap Uang Makan Siap Dibayarkan',
            'hcm_payout_completed' => 'Pencairan Kas Selesai',
            'hcm_event_reminder' => 'Pengingat Agenda / Event',
            default => $this->payload['title'] ?? 'Notifikasi Sistem',
        };
    }

    public function getBody(): string
    {
        $noPo = $this->payload['no_po'] ?? '-';
        $brandNama = $this->payload['brand_nama'] ?? 'Circle Sportwear';
        $nominal = $this->payload['nominal'] ?? 'Rp 0';
        $stage = $this->payload['stage'] ?? '-';
        $status = $this->payload['status'] ?? '-';

        if ($this->eventKey === 'payment_submitted') {
            $type = $this->payload['payment_type'] ?? 'pembayaran';
            $label = match($type) {
                'dp' => 'DP',
                'pelunasan' => 'Pelunasan',
                'ongkir' => 'Biaya ongkir',
                'tambahan_produk' => 'Tambahan produk',
                'cashback' => 'Cashback',
                'return' => 'Return/Refund',
                default => 'Pembayaran',
            };
            return "{$label} untuk PO {$noPo} ({$brandNama}) senilai {$nominal} telah diajukan.";
        }

        if ($this->eventKey === 'payment_verified') {
            $type = $this->payload['payment_type'] ?? 'pembayaran';
            $label = match($type) {
                'dp' => 'DP',
                'pelunasan' => 'Pelunasan',
                'ongkir' => 'Biaya ongkir',
                'tambahan_produk' => 'Tambahan produk',
                'cashback' => 'Cashback',
                'return' => 'Return/Refund',
                default => 'Pembayaran',
            };
            return "{$label} untuk PO {$noPo} ({$brandNama}) senilai {$nominal} telah diverifikasi.";
        }

        return match ($this->eventKey) {
            'special_order_created' => "PO {$noPo} ({$brandNama}) ditandai sebagai Special Order dan membutuhkan bypass DP.",
            'order_published' => "PO {$noPo} dari Brand {$brandNama} baru saja diterbitkan.",
            'order_completed' => "PO {$noPo} dari Brand {$brandNama} telah diselesaikan.",
            'progress_updated' => "Progress PO {$noPo} ({$brandNama}) pada tahapan {$stage} telah diperbarui.",
            'rijek_reported' => "Terdapat laporan rijek baru pada tahapan {$stage} untuk PO {$noPo} ({$brandNama}).",
            'refund_submitted' => "Pengajuan refund untuk PO {$noPo} ({$brandNama}) senilai {$nominal} telah dibuat.",
            'refund_processed' => "Refund untuk PO {$noPo} ({$brandNama}) telah diperbarui dengan status: {$status}.",
            'unlock_requested' => "Admin mengajukan permohonan unlock untuk PO {$noPo} ({$brandNama}) dengan alasan: " . ($this->payload['reason'] ?? '-'),
            'order_unlocked' => "Kunci PO {$noPo} ({$brandNama}) telah dibuka.",
            'relock_requested' => "Admin mengajukan permohonan re-lock untuk PO {$noPo} ({$brandNama}) dengan alasan: " . ($this->payload['reason'] ?? '-'),
            'order_locked' => "PO {$noPo} ({$brandNama}) telah dikunci kembali.",
            default => $this->payload['body'] ?? $this->payload['message'] ?? 'Aktivitas sistem baru.',
        };
    }

    public function getEmoji(): string
    {
        if ($this->eventKey === 'payment_submitted' || $this->eventKey === 'payment_verified') {
            $type = $this->payload['payment_type'] ?? 'pembayaran';
            return match($type) {
                'cashback' => '🎁',
                'return' => '🔄',
                default => $this->eventKey === 'payment_submitted' ? '📥' : '💸',
            };
        }

        return match ($this->eventKey) {
            'special_order_created' => '⭐',
            'order_published' => '📦',
            'order_completed' => '✅',
            'progress_updated' => '⚙️',
            'rijek_reported' => '⚠️',
            'refund_submitted' => '🪙',
            'refund_processed' => '💳',
            'unlock_requested' => '🔓',
            'order_unlocked' => '🔓',
            'relock_requested' => '🔒',
            'order_locked' => '🔒',
            // Modul Kepegawaian (HCM)
            'hcm_probation_warning' => '⏳',
            'hcm_contract_expired_warning' => '📄',
            'hcm_unexcused_absence' => '🚨',
            'hcm_leave_proof' => '📷',
            'hcm_overtime_validation_reminder' => '⏰',
            'hcm_overtime_ready_to_pay' => '💸',
            'hcm_meal_allowance_ready_to_pay' => '🍽️',
            'hcm_payout_completed' => '✅',
            'hcm_event_reminder' => '📅',
            default => $this->payload['emoji'] ?? '🔔',
        };
    }

    private function getNotifiableId(array $payload): ?string
    {
        return $payload['user_id'] ?? null;
    }
}
