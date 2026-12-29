<?php

namespace App\Http\Controllers\Hcm;

use App\Support\HcmAccess;
use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmLeaveRequest;
use App\Services\ActivityLogger;
use App\Services\HcmFileStorageService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HcmLeaveRequestController extends Controller
{
    /**
     * Tampilkan daftar tiket permohonan Cuti / Izin / Sakit.
     */
    public function index(Request $request): Response
    {
        HcmAccess::authorizeView('attendance');

        $statusFilter = $request->query('status', 'all');
        $typeFilter = $request->query('leave_type', 'all');
        $search = $request->query('search', '');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        $query = HcmLeaveRequest::with([
            'employee:id,employee_code,name,nickname,department,division',
            'reviewer:id,name',
            'creator:id,name',
        ])
            ->when($escapedSearch, function ($q, $term) {
                $q->where(fn ($sub) => $sub->whereHas('employee', function ($eq) use ($term) {
                    $eq->where('name', 'like', "%{$term}%")
                       ->orWhere('employee_code', 'like', "%{$term}%");
                })->orWhere('reason', 'like', "%{$term}%"));
            })
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($typeFilter !== 'all', fn ($q) => $q->whereIn('leave_type', [$typeFilter, ...array_keys(HcmLeaveRequest::LEGACY_TYPES, $typeFilter, true)]))
            ->orderBy('id', 'desc');

        $perPage = (int) $request->query('per_page', 15);
        $perPage = in_array($perPage, [10, 15, 20, 25, 50, 100]) ? $perPage : 15;

        $leaveRequests = $query->paginate($perPage)->withQueryString();

        $thisMonth = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $monthly = HcmLeaveRequest::whereBetween('start_date', $thisMonth)->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');

        // Yang masih perlu dikerjakan dihitung semua; yang sudah selesai hanya bulan ini.
        $metrics = [
            'PENDING_REVIEW' => HcmLeaveRequest::pending()->count(),
            'APPROVED' => HcmLeaveRequest::where('status', 'APPROVED')->count(),
            'CONFIRMED' => $monthly['CONFIRMED'] ?? 0,
            'EXPIRED' => $monthly['EXPIRED'] ?? 0,
            'REJECTED' => $monthly['REJECTED'] ?? 0,
        ];

        // Daftar karyawan aktif untuk dropdown form pengajuan
        $employees = HcmEmployee::where('is_active', true)
            ->select('id', 'employee_code', 'name', 'department', 'division')
            ->orderBy('name')
            ->get();

        return Inertia::render('Hcm/Attendance/Leaves', [
            'leaveRequests' => $leaveRequests,
            'filters' => [
                'status' => $statusFilter,
                'leave_type' => $typeFilter,
                'search' => $search,
            ],
            'metrics' => $metrics,
            'employees' => $employees,
            'leaveTypes' => HcmAttendance::categories(),
            'proofDays' => HcmLeaveRequest::proofDays(),
        ]);
    }

    /**
     * Ajukan tiket permohonan Cuti / Izin / Sakit baru.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:hcm_employees,id'],
            'leave_type' => ['required', 'string', Rule::in(HcmAttendance::categories())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $employee = HcmEmployee::find($validated['employee_id']);

        $startDate = Carbon::parse($validated['start_date']);
        $endDate = Carbon::parse($validated['end_date']);
        $totalDays = $startDate->diffInDays($endDate) + 1;

        $leaveRequest = HcmLeaveRequest::create([
            'employee_id' => $validated['employee_id'],
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'total_days' => $totalDays,
            'reason' => $validated['reason'],
            'status' => 'PENDING_REVIEW',
            'created_by' => Auth::id(),
        ]);

        ActivityLogger::log('create', 'hcm', $leaveRequest, "Pengajuan {$leaveRequest->leave_type} untuk {$employee?->name} ({$totalDays} hari)");

        return redirect()->back()->with('success', 'Permohonan Cuti/Izin berhasil diajukan dan menunggu persetujuan HCM.');
    }

    /**
     * Setujui tiket Cuti / Izin dan sinkronkan otomatis ke tabel Presensi Harian.
     */
    public function approve(HcmLeaveRequest $leaveRequest): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        if ($leaveRequest->status !== 'PENDING_REVIEW') {
            return redirect()->back()->with('error', 'Hanya pengajuan yang masih menunggu persetujuan yang bisa disetujui.');
        }

        // Bukti ditunggu sejak izin selesai, atau sejak disetujui bila persetujuannya menyusul.
        $needsProof = $leaveRequest->needsProof();
        $dueDate = $needsProof ? $leaveRequest->end_date->max(today())->addDays(HcmLeaveRequest::proofDays()) : null;

        DB::transaction(function () use ($leaveRequest, $needsProof, $dueDate) {
            $leaveRequest->moveTo('APPROVED', [
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'rejection_reason' => null,
                'proof_due_date' => $dueDate,
            ]);
            $leaveRequest->syncAttendance($leaveRequest->attendanceCategory(), "Disetujui: {$leaveRequest->reason}");
            if (! $needsProof) {
                $leaveRequest->moveTo('CONFIRMED', note: 'Jenis ini tidak memerlukan bukti');
            }
        });

        ActivityLogger::log('approve', 'hcm', $leaveRequest, "Menyetujui {$leaveRequest->leave_type} {$leaveRequest->employee?->name} ({$leaveRequest->start_date} s/d {$leaveRequest->end_date})");

        return redirect()->back()->with('success', "Permohonan {$leaveRequest->leave_type} disetujui dan tercatat di presensi." . ($dueDate ? " Unggah buktinya paling lambat {$dueDate->translatedFormat('d M Y')}." : ''));
    }

    /**
     * Konfirmasi: unggah bukti pelaksanaan izin. Bukti yang menyusul mengembalikan Alpha menjadi izin.
     */
    public function confirm(Request $request, HcmLeaveRequest $leaveRequest): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        if (! in_array($leaveRequest->status, ['APPROVED', 'EXPIRED'], true)) {
            return redirect()->back()->with('error', 'Bukti hanya bisa diunggah untuk izin yang sudah disetujui.');
        }

        $request->validate([
            'attachment_file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['attachment_file.required' => 'Bukti foto wajib diunggah.'], ['attachment_file' => 'Bukti foto', 'note' => 'Catatan']);

        $url = HcmFileStorageService::uploadFile($request->file('attachment_file'), HcmFileStorageService::FOLDER_ATTENDANCE, $leaveRequest->employee)['url'];

        DB::transaction(function () use ($request, $leaveRequest, $url) {
            $wasExpired = $leaveRequest->status === 'EXPIRED';
            $leaveRequest->moveTo('CONFIRMED', ['attachment_url' => $url], $request->input('note'));
            if ($wasExpired) {
                $leaveRequest->syncAttendance($leaveRequest->attendanceCategory(), "Disetujui: {$leaveRequest->reason}", HcmAttendance::alphaCategory());
            }
            HcmAttendance::where('leave_request_id', $leaveRequest->id)->update(['attachment_status' => 'Terlampir', 'attachment_url' => $url]);
        });

        ActivityLogger::log('confirm', 'hcm', $leaveRequest, "Mengonfirmasi bukti {$leaveRequest->leave_type} {$leaveRequest->employee?->name}");

        return redirect()->back()->with('success', "Bukti {$leaveRequest->leave_type} {$leaveRequest->employee?->name} tersimpan. Izin selesai dikonfirmasi.");
    }

    /**
     * Tolak tiket Cuti / Izin (Wajib mengisi alasan penolakan).
     */
    public function reject(Request $request, HcmLeaveRequest $leaveRequest): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        if (! in_array($leaveRequest->status, ['PENDING_REVIEW', 'APPROVED'], true)) {
            return redirect()->back()->with('error', 'Pengajuan ini sudah selesai diproses dan tidak bisa ditolak.');
        }

        $removed = 0;
        DB::transaction(function () use ($leaveRequest, $validated, &$removed) {
            // Membatalkan persetujuan: catatan presensi yang dibuat oleh tiket ini ikut dihapus.
            if ($leaveRequest->status === 'APPROVED') {
                $removed = HcmAttendance::where('employee_id', $leaveRequest->employee_id)
                    ->where(fn ($q) => $q->where('leave_request_id', $leaveRequest->id)
                        ->orWhere(fn ($old) => $old->whereNull('leave_request_id')
                            ->whereBetween('attendance_date', [Carbon::parse($leaveRequest->start_date)->toDateString(), Carbon::parse($leaveRequest->end_date)->toDateString()])
                            ->where('notes', "Disetujui: {$leaveRequest->reason}")))
                    ->delete();
            }

            $leaveRequest->moveTo('REJECTED', [
                'rejection_reason' => $validated['rejection_reason'],
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'proof_due_date' => null,
            ], $validated['rejection_reason']);
        });

        ActivityLogger::log('reject', 'hcm', $leaveRequest, "Menolak {$leaveRequest->leave_type} {$leaveRequest->employee?->name}. Alasan: {$validated['rejection_reason']}");

        return redirect()->back()->with('success', 'Permohonan ditolak dan tidak masuk rekap izin.' . ($removed ? " {$removed} catatan presensinya dibatalkan." : '') . ' Catat status kehadirannya di Presensi bila tetap tidak masuk.');
    }

    /**
     * Hapus tiket yang tidak pernah berlaku di rekap (masih menunggu atau ditolak).
     */
    public function destroy(HcmLeaveRequest $leaveRequest): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        if (! in_array($leaveRequest->status, ['PENDING_REVIEW', 'REJECTED'], true)) {
            return redirect()->back()->with('error', 'Tiket yang telah disetujui tidak dapat dihapus.');
        }

        $leaveRequest->delete();

        return redirect()->back()->with('success', 'Tiket permohonan berhasil dihapus.');
    }
}
