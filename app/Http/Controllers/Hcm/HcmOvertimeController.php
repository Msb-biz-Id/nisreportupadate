<?php

namespace App\Http\Controllers\Hcm;

use App\Support\HcmAccess;
use App\Http\Controllers\Controller;
use App\Exports\HcmOvertimeBatchExport;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmOvertime;
use App\Models\Hcm\HcmOvertimeBatch;
use App\Jobs\Hcm\SendHcmSlipEmailJob;
use App\Models\Settings\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\HcmAttendanceYearService;
use App\Services\HcmPayoutService;
use App\Services\Notifications\IdealNotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HcmOvertimeController extends Controller
{
    /**
     * Dapatkan tarif lembur dinamis dari system settings.
     */
    public static function getDynamicRates(): array
    {
        return [
            'weekday_hourly_rate' => (float) SystemSetting::get('hcm_overtime', 'weekday_hourly_rate', 10000),
            'weekday_first_half_rate' => (float) SystemSetting::get('hcm_overtime', 'weekday_first_half_rate', 5000),
            'weekend_hourly_rate' => (float) SystemSetting::get('hcm_overtime', 'weekend_hourly_rate', 15000),
            'weekend_first_half_rate' => (float) SystemSetting::get('hcm_overtime', 'weekend_first_half_rate', 10000),
            'block_minutes' => max(1, (int) SystemSetting::get('hcm_overtime', 'block_minutes', 30)),
            'coa_code' => (string) SystemSetting::get('hcm_overtime', 'coa_code', '5-50100'),
            'coa_name' => (string) SystemSetting::get('hcm_overtime', 'coa_name', 'Beban Upah Lembur Karyawan Pabrik'),
        ];
    }

    /**
     * Kalkulasi upah lembur berdasarkan formula dinamis.
     */
    public static function calculateAmount(float $hours, string $dayType, array $rates): array
    {
        $isWeekend = ($dayType === 'Lembur Hari Libur');
        $hourlyRate = $isWeekend ? $rates['weekend_hourly_rate'] : $rates['weekday_hourly_rate'];
        $firstHalfRate = $isWeekend ? $rates['weekend_first_half_rate'] : $rates['weekday_first_half_rate'];

        return [
            'hourly_rate' => $hourlyRate,
            'first_half_rate' => $firstHalfRate,
            'total_amount' => HcmOvertime::amountFor($hours, $hourlyRate, $firstHalfRate),
        ];
    }

    /**
     * Halaman Utama: Daftar Batch Lembur Mingguan & Statistik.
     */
    public function index(Request $request): Response
    {
        HcmAccess::authorizeView('overtime');

        $statusFilter = $request->query('status', 'all');
        $search = $request->query('search', '');
        $monthFilter = $request->query('month', 'all');
        $yearFilter = $request->query('year', 'all');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        $batchesQuery = HcmOvertimeBatch::with([
            'hcmSigner:id,name',
            'financeSigner:id,name',
            'creator:id,name',
        ])
            ->withSum('overtimes as planned_hours', 'planned_hours')
            ->withCount(['overtimes', 'overtimes as confirmed_count' => fn ($q) => $q->whereNotNull('confirmed_at'), 'overtimes as unapproved_count' => fn ($q) => $q->whereNull('approved_at')])
            ->when($escapedSearch, function ($q, $term) {
                $q->where(fn ($sub) => $sub->where('batch_code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
            })
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($monthFilter !== 'all', function ($q) use ($monthFilter) {
                $q->where(function ($sub) use ($monthFilter) {
                    $sub->whereMonth('period_start', (int) $monthFilter)
                        ->orWhereMonth('period_end', (int) $monthFilter)
                        ->orWhereMonth('payout_date', (int) $monthFilter);
                });
            })
            ->when($yearFilter !== 'all', function ($q) use ($yearFilter) {
                $q->where(function ($sub) use ($yearFilter) {
                    $sub->whereYear('period_start', (int) $yearFilter)
                        ->orWhereYear('payout_date', (int) $yearFilter);
                });
            })
            ->orderBy('period_start', 'desc')
            ->orderBy('id', 'desc');

        $perPage = min(max((int) $request->query('per_page', 12), 5), 100);
        $batches = $batchesQuery->paginate($perPage)->withQueryString();

        $rates = self::getDynamicRates();

        // Metrik Ringkasan
        $metrics = [
            'draft_batches' => HcmOvertimeBatch::where('status', 'DRAFT')->count(),
            'pending_confirmation' => HcmOvertimeBatch::where('status', 'APPROVED_BY_HCM')->count(),
            'pending_payment' => HcmOvertimeBatch::where('status', 'CONFIRMED')->count(),
            'paid_completed' => HcmOvertimeBatch::where('status', 'PAID_COMPLETED')->count(),
            'total_paid_amount' => HcmOvertimeBatch::where('status', 'PAID_COMPLETED')->sum('total_amount'),
        ];

        // Daftar tahun yang ada pada batch
        $years = HcmOvertimeBatch::select('period_start')
            ->get()
            ->map(fn ($b) => Carbon::parse($b->period_start)->format('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        if (empty($years)) {
            $years = [(string) date('Y')];
        }

        return Inertia::render('Hcm/Overtime/Index', [
            'batches' => $batches,
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
                'month' => $monthFilter,
                'year' => $yearFilter,
            ],
            'availableYears' => $years,
            'rates' => $rates,
            'metrics' => $metrics,
        ]);
    }

    /**
     * Tampilkan Detail Lembar Kerja Batch Lembur Mingguan.
     */
    public function show(HcmOvertimeBatch $batch, HcmAttendanceYearService $attendance): Response
    {
        HcmAccess::authorizeView('overtime');

        $batch->load([
            'overtimes.employee:id,employee_code,name,nickname,department,division',
            'overtimes.creator:id,name',
            'overtimes.confirmer:id,name',
            'overtimes.payroll:id,period_code',
            'hcmSigner:id,name',
            'financeSigner:id,name',
            'creator:id,name',
        ]);

        $rates = self::getDynamicRates();

        // Karyawan aktif untuk form pengajuan, beserta tanggal liburnya (menentukan tarif hari libur).
        $employees = collect();
        if ($batch->acceptsSubmissions()) {
            $active = HcmEmployee::where('is_active', true)->orderBy('department')->orderBy('division')->orderBy('name')->get();
            $labels = $attendance->dayLabels($active, $batch->period_start, $batch->period_end, true);
            $employees = $active->map(fn ($e) => $e->only(['id', 'employee_code', 'name', 'department', 'division'])
                + ['off_dates' => array_keys($labels[$e->id] ?? [], 'Libur', true)]);
        }

        return Inertia::render('Hcm/Overtime/Show', [
            'batch' => $batch,
            'rates' => $rates,
            'employees' => $employees,
        ]);
    }

    /**
     * Buat Batch Mingguan Baru (Cut-Off Sabtu - Jumat, Pencairan Sabtu).
     */
    public function storeBatch(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date'],
            'payout_date' => ['required', 'date'],
        ]);

        // Cut-off dibakukan: Sabtu 00:00 s.d. Jumat 23:59, pencairan Sabtu berikutnya.
        $payout = Carbon::parse($validated['payout_date'])->startOfDay();
        if (!$payout->isSaturday()) {
            $payout = $payout->next('Saturday');
        }
        $periodEnd = $payout->copy()->subDay();          // Jumat
        $periodStart = $periodEnd->copy()->subDays(6);   // Sabtu pekan sebelumnya

        // Cegah dobel batch untuk periode cut-off yang sama persis
        $existing = HcmOvertimeBatch::where('period_start', $periodStart->toDateString())
            ->where('period_end', $periodEnd->toDateString())
            ->first();

        if ($existing) {
            return redirect()->route('hcm.overtime.show', $existing)->with('warning', "Batch lembur untuk periode {$periodStart->format('d/m/Y')} s.d. {$periodEnd->format('d/m/Y')} sudah ada dengan kode {$existing->batch_code}. Anda diarahkan ke lembar kerja tersebut.");
        }

        $year = $periodStart->format('Y');
        $weekNumber = $periodStart->weekOfYear;

        $batchCode = "OT-{$year}-W" . str_pad($weekNumber, 2, '0', STR_PAD_LEFT);

        // Jika batch code sudah ada, beri nomor urut yang benar-benar belum dipakai
        $baseCode = $batchCode;
        for ($n = 2; HcmOvertimeBatch::where('batch_code', $batchCode)->exists(); $n++) {
            $batchCode = "{$baseCode}-{$n}";
        }

        $rates = self::getDynamicRates();

        $batch = HcmOvertimeBatch::create([
            'batch_code' => $batchCode,
            'name' => $validated['name'] ?? null,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'payout_date' => $payout->toDateString(),
            'status' => 'DRAFT',
            'coa_code' => $rates['coa_code'],
            'created_by' => Auth::id(),
        ]);

        ActivityLogger::log('create', 'hcm', $batch, "Membuat batch lembur baru: {$batchCode} ({$periodStart->toDateString()} s/d {$periodEnd->toDateString()})");

        return redirect()->route('hcm.overtime.show', $batch)->with('success', "Batch lembur mingguan {$batchCode} berhasil dibuat.");
    }

    /**
     * Perbarui Informasi Batch Mingguan (Hanya jika DRAFT).
     */
    public function updateBatch(Request $request, HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        if ($batch->status !== 'DRAFT') {
            return redirect()->back()->with('error', 'Batch yang sudah ditandatangani atau dicairkan tidak dapat diubah.');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'payout_date' => ['required', 'date'],
            'coa_code' => ['nullable', 'string', 'max:50'],
        ]);

        $outside = $batch->overtimes()
            ->where(fn ($q) => $q->where('overtime_date', '<', $validated['period_start'])->orWhere('overtime_date', '>', $validated['period_end']))
            ->count();
        if ($outside > 0) {
            return redirect()->back()->with('error', "Ada {$outside} entri lembur di luar periode baru. Ubah atau hapus entri itu dulu.");
        }

        // Cek bentrok dengan batch lain
        $conflict = HcmOvertimeBatch::where('id', '!=', $batch->id)
            ->where('period_start', $validated['period_start'])
            ->where('period_end', $validated['period_end'])
            ->first();

        if ($conflict) {
            return redirect()->back()->with('error', "Periode cut-off tersebut bentrok dengan batch {$conflict->batch_code}.");
        }

        $batch->update([
            'name' => array_key_exists('name', $validated) ? $validated['name'] : $batch->name,
            'period_start' => $validated['period_start'],
            'period_end' => $validated['period_end'],
            'payout_date' => $validated['payout_date'],
            'coa_code' => $validated['coa_code'] ?? $batch->coa_code,
        ]);

        ActivityLogger::log('update', 'hcm', $batch, "Memperbarui batch lembur: {$batch->batch_code}");

        return redirect()->back()->with('success', "Informasi batch {$batch->batch_code} berhasil diperbarui.");
    }

    /**
     * Ubah nama batch. Boleh di semua status karena hanya label, tidak mengubah jam atau upah.
     */
    public function renameBatch(Request $request, HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        $validated = $request->validate(['name' => ['nullable', 'string', 'max:100']]);
        $batch->update(['name' => $validated['name'] ?? null]);

        ActivityLogger::log('update', 'hcm', $batch, "Mengubah nama batch lembur: {$batch->label()}");

        return redirect()->back()->with('success', $batch->name ? "Nama batch disimpan: {$batch->name}." : "Nama batch dikosongkan, kembali memakai kode {$batch->batch_code}.");
    }

    /**
     * Hapus Batch Mingguan (Hanya jika DRAFT).
     */
    public function destroyBatch(HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        if ($batch->status !== 'DRAFT') {
            return redirect()->back()->with('error', 'Hanya batch berstatus DRAF yang dapat dihapus.');
        }

        if ($batch->overtimes()->where(fn ($q) => $q->whereNotNull('settled_at')->orWhereNotNull('payroll_id'))->exists()) {
            return redirect()->back()->with('error', 'Sebagian lembur di batch ini sudah dibayar atau sudah masuk payroll, jadi batch tidak bisa dihapus.');
        }

        $batchCode = $batch->batch_code;

        DB::transaction(function () use ($batch) {
            $batch->overtimes()->delete();
            $batch->delete();
        });

        ActivityLogger::log('delete', 'hcm', $batch, "Menghapus batch lembur {$batchCode}");

        return redirect()->route('hcm.overtime.index')->with('success', "Batch lembur {$batchCode} beserta seluruh entri rinciannya berhasil dihapus.");
    }

    /**
     * Input / Dispatch Lembur Karyawan Massal ke dalam Batch (Bulk Overtime Dispatcher).
     */
    public function storeOvertimeItems(Request $request, HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        if (! $batch->acceptsSubmissions()) {
            return redirect()->back()->with('error', 'Batch ini sudah dibayar, jadi pengajuan lembur tidak bisa ditambah lagi.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.employee_id' => ['required', 'integer'],
            'items.*.overtime_date' => ['required', 'date'],
            'items.*.day_type' => ['required', 'string', 'in:Lembur Hari Kerja,Lembur Hari Libur'],
            'items.*.start_time' => ['required', 'date_format:H:i'],
            'items.*.end_time' => ['required', 'date_format:H:i'],
            'items.*.task_description' => ['nullable', 'string', 'max:500'],
        ], [], ['items' => 'daftar lembur', 'items.*.start_time' => 'jam mulai', 'items.*.end_time' => 'jam selesai']);
        $entries = $validated['items'];

        $employees = HcmEmployee::where('is_active', true)->whereIn('id', array_unique(array_column($entries, 'employee_id')))->get()->keyBy('id');
        foreach ($entries as $entry) {
            if (! $employees->has($entry['employee_id'])) {
                throw ValidationException::withMessages(['items' => 'Ada karyawan yang tidak ditemukan atau sudah tidak aktif.']);
            }
        }
        $this->guardEntries($batch, $entries);

        $rates = self::getDynamicRates();
        DB::transaction(function () use ($batch, $entries, $employees, $rates) {
            // Batch bisa saja dibayar orang lain saat form ini masih terbuka.
            $batch->setRawAttributes(HcmOvertimeBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if (! $batch->acceptsSubmissions()) {
                throw ValidationException::withMessages(['items' => 'Batch ini baru saja dibayar, jadi pengajuan lembur tidak bisa ditambah lagi.']);
            }
            foreach ($entries as $entry) {
                $employee = $employees[$entry['employee_id']];
                HcmOvertime::create([
                    'batch_id' => $batch->id,
                    'overtime_date' => $entry['overtime_date'],
                    'employee_id' => $employee->id,
                    'position' => $employee->division ?? $employee->department,
                    'day_type' => $entry['day_type'],
                    'task_description' => $entry['task_description'] ?? null,
                    'created_by' => Auth::id(),
                ] + self::plannedAttributes($entry, $rates));
            }
            $batch->refreshProgress();
        });

        $summary = count($entries) . ' pengajuan lembur untuk ' . $employees->count() . ' karyawan';
        ActivityLogger::log('create', 'hcm', $batch, "Input {$summary} pada batch {$batch->batch_code}");

        return redirect()->back()->with('success', $batch->status === 'DRAFT'
            ? "Draft tersimpan: {$summary}."
            : "Pengajuan tambahan tersimpan: {$summary}. Setujui dulu sebelum realisasinya diisi.");
    }

    /** Jam pengajuan beserta durasi dan estimasi upahnya. */
    private static function plannedAttributes(array $entry, array $rates): array
    {
        $hours = HcmOvertime::countedHours(HcmOvertime::hoursBetween($entry['start_time'], $entry['end_time']), $rates['block_minutes']);

        return [
            'planned_start' => $entry['start_time'],
            'planned_end' => $entry['end_time'],
            'planned_hours' => round($hours, 2),
            'duration_hours' => round($hours, 2),
        ] + self::calculateAmount($hours, $entry['day_type'], $rates);
    }

    /**
     * Tolak entri di luar periode batch, kurang dari durasi minimal, atau yang jamnya bertabrakan dengan lembur lain
     * milik karyawan yang sama (data tersimpan maupun sesama baris dalam satu kiriman).
     */
    private function guardEntries(HcmOvertimeBatch $batch, array $entries, ?int $exceptId = null): void
    {
        $dates = array_map(fn ($entry) => Carbon::parse($entry['overtime_date'])->toDateString(), $entries);
        if (min($dates) < $batch->period_start->toDateString() || max($dates) > $batch->period_end->toDateString()) {
            throw ValidationException::withMessages(['overtime_date' => "Tanggal lembur harus di dalam periode batch: {$batch->period_start->format('d/m/Y')} s.d. {$batch->period_end->format('d/m/Y')}."]);
        }

        $employeeIds = array_unique(array_column($entries, 'employee_id'));
        $names = HcmEmployee::whereIn('id', $employeeIds)->pluck('name', 'id');

        // Sehari sebelum dan sesudahnya ikut dicek karena lembur bisa melewati tengah malam.
        $slots = [];
        $around = [Carbon::parse(min($dates))->subDay()->toDateString(), Carbon::parse(max($dates))->addDay()->toDateString()];
        foreach (HcmOvertime::whereIn('employee_id', $employeeIds)->whereBetween('overtime_date', $around)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->get() as $row) {
            if ($slot = $row->currentSlot()) {
                $slots[$row->employee_id][] = $slot;
            }
        }

        $minimum = self::getDynamicRates()['block_minutes'];
        foreach ($entries as $i => $entry) {
            $who = ($names[$entry['employee_id']] ?? 'Karyawan') . ' tanggal ' . Carbon::parse($dates[$i])->format('d/m/Y');
            if (HcmOvertime::countedHours(HcmOvertime::hoursBetween($entry['start_time'], $entry['end_time']), $minimum) <= 0) {
                throw ValidationException::withMessages(['end_time' => "Lembur {$who} kurang dari {$minimum} menit, jadi tidak dihitung."]);
            }
            $slot = HcmOvertime::slot($dates[$i], $entry['start_time'], $entry['end_time']);
            foreach ($slots[$entry['employee_id']] ?? [] as $other) {
                if (self::overlaps($slot, $other)) {
                    throw ValidationException::withMessages(['start_time' => "Jam lembur {$who} ({$entry['start_time']}-{$entry['end_time']}) bertabrakan dengan lembur {$other[0]->format('d/m/Y H:i')}-{$other[1]->format('H:i')}."]);
                }
            }
            $slots[$entry['employee_id']][] = $slot;
        }
    }

    private static function overlaps(array $a, array $b): bool
    {
        return $a[0]->lt($b[1]) && $a[1]->gt($b[0]);
    }

    /**
     * Perbarui satu item rincian lembur karyawan (hanya yang belum disetujui).
     */
    public function updateOvertimeItem(Request $request, HcmOvertimeBatch $batch, HcmOvertime $overtime): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        abort_unless($overtime->batch_id === $batch->id, 404);
        if (! $batch->acceptsSubmissions() || $overtime->approved_at) {
            return redirect()->back()->with('error', 'Entri ini sudah disetujui atau batch-nya sudah dibayar, jadi pengajuannya tidak bisa diubah atau dihapus.');
        }
        if ($overtime->settled_at || $overtime->payroll_id) {
            return redirect()->back()->with('error', 'Entri ini sudah dibayar atau sudah masuk payroll, jadi tidak bisa diubah atau dihapus.');
        }

        $validated = $request->validate([
            'overtime_date' => ['required', 'date'],
            'day_type' => ['required', 'string', 'in:Lembur Hari Kerja,Lembur Hari Libur'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'task_description' => ['nullable', 'string', 'max:500'],
        ], [], ['start_time' => 'jam mulai', 'end_time' => 'jam selesai']);
        $this->guardEntries($batch, [['employee_id' => $overtime->employee_id] + $validated], $overtime->id);

        $overtime->update([
            'overtime_date' => $validated['overtime_date'],
            'day_type' => $validated['day_type'],
            'task_description' => $validated['task_description'] ?? null,
        ] + self::plannedAttributes($validated, self::getDynamicRates()));

        $batch->refreshProgress();

        ActivityLogger::log('update', 'hcm', $batch, "Memperbarui rincian lembur karyawan {$overtime->employee?->name} pada batch {$batch->batch_code}");

        return redirect()->back()->with('success', "Rincian lembur karyawan berhasil diperbarui.");
    }

    /**
     * Hapus satu item lembur dari batch (hanya yang belum disetujui).
     */
    public function destroyOvertimeItem(HcmOvertimeBatch $batch, HcmOvertime $overtime): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        abort_unless($overtime->batch_id === $batch->id, 404);
        if (! $batch->acceptsSubmissions() || $overtime->approved_at) {
            return redirect()->back()->with('error', 'Entri ini sudah disetujui atau batch-nya sudah dibayar, jadi pengajuannya tidak bisa diubah atau dihapus.');
        }
        if ($overtime->settled_at || $overtime->payroll_id) {
            return redirect()->back()->with('error', 'Entri ini sudah dibayar atau sudah masuk payroll, jadi tidak bisa diubah atau dihapus.');
        }

        $overtime->delete();

        $batch->refreshProgress();

        return redirect()->back()->with('success', 'Rincian lembur karyawan berhasil dihapus.');
    }

    /**
     * Tahap 2: Approval pengajuan. Jam pengajuan terkunci, lalu menunggu konfirmasi realisasi.
     * Dipakai juga untuk menyetujui pengajuan tambahan pada batch yang sudah disetujui; entri lama tidak tersentuh.
     */
    public function signHcm(HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.sign-overtime');

        $pending = $batch->overtimes()->whereNull('approved_at')->count();
        if (! $batch->acceptsSubmissions() || $pending === 0) {
            return redirect()->back()->with('error', 'Tidak ada pengajuan lembur yang menunggu persetujuan di batch ini.');
        }

        DB::transaction(function () use ($batch) {
            HcmOvertime::where('batch_id', $batch->id)->whereNull('approved_at')->update(['approved_at' => now(), 'approved_by' => Auth::id()]);
            if ($batch->status === 'DRAFT') {
                $batch->update(['status' => 'APPROVED_BY_HCM', 'hcm_signed_by' => Auth::id(), 'hcm_signed_at' => now()]);
            }
        });

        ActivityLogger::log('sign-off', 'hcm', $batch, "Menyetujui {$pending} pengajuan lembur {$batch->batch_code}");

        return redirect()->back()->with('success', 'Pengajuan lembur disetujui. Setelah lembur dilaksanakan, konfirmasi durasi aktualnya.');
    }

    /**
     * Tahap 3: Konfirmasi realisasi dengan jam mulai-selesai aktual; durasinya dihitung sistem.
     * Boleh lebih lama, lebih singkat, atau ditandai tidak jadi lembur (0 jam),
     * boleh dicicil per karyawan, dan masih bisa dikoreksi selama belum dibayar / belum masuk payroll.
     */
    public function confirmRealization(Request $request, HcmOvertimeBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-overtime');

        if (! in_array($batch->status, ['APPROVED_BY_HCM', 'CONFIRMED'], true)) {
            return redirect()->back()->with('error', $batch->status === 'DRAFT'
                ? 'Pengajuan harus disetujui dulu sebelum realisasinya dikonfirmasi.'
                : 'Batch ini sudah dibayar, jadi realisasinya tidak bisa diubah.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.cancelled' => ['nullable', 'boolean'],
            'items.*.actual_start' => ['nullable', 'required_unless:items.*.cancelled,true,1', 'date_format:H:i'],
            'items.*.actual_end' => ['nullable', 'required_unless:items.*.cancelled,true,1', 'date_format:H:i'],
            'items.*.realization_note' => ['nullable', 'string', 'max:255'],
        ], [], ['items' => 'daftar realisasi', 'items.*.actual_start' => 'jam mulai aktual', 'items.*.actual_end' => 'jam selesai aktual']);
        $input = collect($validated['items'])->keyBy('id');
        $blockMinutes = self::getDynamicRates()['block_minutes'];

        $completed = DB::transaction(function () use ($batch, $input, $blockMinutes) {
            $rows = $batch->overtimes()->with('employee:id,name')->whereIn('id', $input->keys())->lockForUpdate()->get();
            if ($rows->count() !== $input->count()) {
                throw ValidationException::withMessages(['items' => 'Ada entri yang tidak termasuk batch ini. Muat ulang halaman.']);
            }

            foreach ($rows as $row) {
                $who = ($row->employee?->name ?? 'Karyawan') . ' tanggal ' . $row->overtime_date->format('d/m/Y');
                if ($row->payroll_id || $row->settled_at) {
                    throw ValidationException::withMessages(['items' => "Lembur {$who} sudah masuk payroll atau sudah dibayar."]);
                }
                if (! $row->approved_at) {
                    throw ValidationException::withMessages(['items' => "Pengajuan lembur {$who} belum disetujui."]);
                }
                if ($row->overtime_date->isFuture()) {
                    throw ValidationException::withMessages(['items' => "Lembur {$who} belum dilaksanakan."]);
                }
                $cancelled = (bool) ($input[$row->id]['cancelled'] ?? false);
                $start = $cancelled ? null : $input[$row->id]['actual_start'];
                $end = $cancelled ? null : $input[$row->id]['actual_end'];
                $hours = $cancelled ? 0.0 : HcmOvertime::hoursBetween($start, $end);
                if (! $cancelled && $hours <= 0) {
                    throw ValidationException::withMessages(['items' => "Jam mulai dan selesai {$who} sama. Bila tidak jadi lembur, centang Tidak jadi."]);
                }
                $hours = HcmOvertime::countedHours($hours, $blockMinutes);
                $row->update([
                    'actual_start' => $start,
                    'actual_end' => $end,
                    'duration_hours' => round($hours, 2),
                    'total_amount' => HcmOvertime::amountFor($hours, (float) $row->hourly_rate, (float) $row->first_half_rate),
                    'realization_note' => $input[$row->id]['realization_note'] ?? null,
                    'confirmed_at' => now(),
                    'confirmed_by' => Auth::id(),
                ]);
            }

            // Realisasi tidak boleh bertabrakan dengan realisasi lain milik karyawan yang sama.
            $confirmed = HcmOvertime::confirmed()->whereIn('employee_id', $rows->pluck('employee_id')->unique())
                ->whereBetween('overtime_date', [$rows->min('overtime_date')->copy()->subDay()->toDateString(), $rows->max('overtime_date')->copy()->addDay()->toDateString()])
                ->get()->groupBy('employee_id');
            foreach ($rows as $row) {
                if (! $slot = $row->currentSlot()) {
                    continue;
                }
                foreach ($confirmed->get($row->employee_id, []) as $other) {
                    if ($other->id !== $row->id && ($taken = $other->currentSlot()) && self::overlaps($slot, $taken)) {
                        throw ValidationException::withMessages(['items' => "Jam realisasi {$row->employee?->name} tanggal {$row->overtime_date->format('d/m/Y')} bertabrakan dengan lembur {$taken[0]->format('d/m/Y H:i')}-{$taken[1]->format('H:i')}."]);
                    }
                }
            }

            $before = $batch->status;
            $batch->refreshProgress();

            return $before !== 'CONFIRMED' && $batch->status === 'CONFIRMED';
        });

        ActivityLogger::log('update', 'hcm', $batch, "Konfirmasi realisasi {$input->count()} entri lembur pada batch {$batch->batch_code}");

        if ($completed) {
            IdealNotificationService::dispatch('hcm_overtime_ready_to_pay', [
                'title' => 'Rekap Lembur Siap Dicairkan',
                'body' => "Rekap Lembur {$batch->batch_code} periode " . $batch->period_start->isoFormat('D MMM') . ' s/d ' . $batch->period_end->isoFormat('D MMM Y') . ' sudah dikonfirmasi realisasinya & siap dicairkan.',
                'action_url' => route('hcm.overtime.index'),
                'batch_code' => $batch->batch_code,
                'emoji' => '💸',
                'sound' => 'cash-register',
            ]);
        }

        return redirect()->back()->with('success', $batch->status === 'CONFIRMED'
            ? 'Realisasi lembur tersimpan. Semua sudah dikonfirmasi dan siap dibayar.'
            : "{$input->count()} realisasi lembur dikonfirmasi. Masih ada yang menunggu konfirmasi.");
    }

    /**
     * Catat pembayaran batch oleh HCM. Tanpa validasi Keuangan (lihat Note.md).
     * Kolom finance_signed_* dipakai sebagai pencatat pembayaran agar riwayat lama tetap terbaca.
     */
    public function markPaid(Request $request, HcmOvertimeBatch $batch, HcmPayoutService $payouts): RedirectResponse
    {
        Gate::authorize('hcm.sign-overtime');

        if ($batch->status !== 'CONFIRMED') {
            return redirect()->back()->with('error', 'Realisasi lembur harus dikonfirmasi semua terlebih dahulu sebelum dibayarkan.');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:Kas Tunai,Transfer Bank'],
            'coa_code' => ['nullable', 'string', 'max:50'],
            'finance_notes' => ['nullable', 'string', 'max:500'],
            'payout_proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'payout_proof_url' => ['nullable', 'string', 'max:255'],
        ]);

        $payoutProofUrl = $validated['payout_proof_url'] ?? null;
        if ($request->hasFile('payout_proof')) {
            $uploaded = \App\Services\HcmFileStorageService::uploadFile(
                $request->file('payout_proof'),
                \App\Services\HcmFileStorageService::FOLDER_PAYROLL_PROOFS
            );
            $payoutProofUrl = $uploaded['url'];
        }

        $payout = $payouts->settleBatch($batch);
        if ($payout['error']) {
            return redirect()->back()->with('error', $payout['error']);
        }

        $batch->update([
            'status' => 'PAID_COMPLETED',
            'finance_signed_by' => Auth::id(),
            'finance_signed_at' => now(),
            'payment_method' => $validated['payment_method'],
            'coa_code' => $validated['coa_code'] ?? $batch->coa_code,
            'finance_notes' => $validated['finance_notes'] ?? null,
            'payout_proof_url' => $payoutProofUrl ?? $batch->payout_proof_url,
        ]);

        ActivityLogger::log('sign-off', 'hcm', $batch, "Pencairan lunas batch lembur {$batch->batch_code} oleh HCM ({$validated['payment_method']})");

        IdealNotificationService::dispatch('hcm_payout_completed', [
            'title' => 'Pencairan Kas Selesai',
            'body' => "Pencairan Lembur {$batch->batch_code} sebesar Rp " . number_format($payout['total'], 0, ',', '.') . " telah berstatus Lunas (PAID_COMPLETED).",
            'action_url' => route('hcm.overtime.index'),
            'batch_code' => $batch->batch_code,
            'emoji' => '✅',
            'sound' => 'success-tada',
        ]);

        // Distribusi Slip Lembur Otomatis ke Email Karyawan (dengan Jeda Waktu Setor BRI)
        $autoSend = in_array(SystemSetting::get('hcm_payroll', 'auto_send_slip_email', '0'), ['1', 1, true, 'true'], true);
        $sendOvertime = in_array(SystemSetting::get('hcm_payroll', 'send_overtime_slip_email', '1'), ['1', 1, true, 'true'], true);
        $delayMinutes = (int) SystemSetting::get('hcm_payroll', 'slip_email_delay_minutes', 60);

        if (config('hcm.auto_slip_email_enabled') && $autoSend && $sendOvertime) {
            $batch->load(['overtimes.employee']);
            $employeeIds = $batch->overtimes->pluck('employee_id')->filter()->unique();
            $dispatchedCount = 0;
            foreach ($employeeIds as $empId) {
                $employee = $batch->overtimes->firstWhere('employee_id', $empId)?->employee;
                if (!empty($employee?->email)) {
                    SendHcmSlipEmailJob::dispatch('overtime', $batch->id, $empId)->delay(now()->addMinutes($delayMinutes));
                    $dispatchedCount++;
                }
            }
            if ($dispatchedCount > 0) {
                ActivityLogger::log('email', 'hcm', $batch, "Menjadwalkan pengiriman {$dispatchedCount} slip lembur ke email karyawan dengan jeda {$delayMinutes} menit.");
            }
        }

        return redirect()->back()->with('success', "Pencairan lembur {$batch->batch_code} sebesar Rp " . number_format($payout['total'], 0, ',', '.') . ' berhasil dicatat lunas.');
    }

    /**
     * Export Excel rekap batch lembur mingguan.
     */
    public function exportBatchExcel(HcmOvertimeBatch $batch): BinaryFileResponse
    {
        HcmAccess::authorizeExport('overtime');

        $batch->load(['overtimes.employee:id,employee_code,name,department,division']);

        $filename = 'Rekap_Lembur_' . $batch->batch_code . '_' . now()->format('Ymd') . '.xlsx';

        ActivityLogger::log('export', 'hcm', $batch, "Export Excel rekap lembur {$batch->batch_code}");

        return Excel::download(new HcmOvertimeBatchExport($batch, Auth::user()?->name), $filename);
    }
}
