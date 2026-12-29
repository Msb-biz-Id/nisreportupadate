<?php

namespace App\Http\Controllers\Hcm;

use App\Exports\HcmApplicantDossierExport;
use App\Exports\HcmRecruitmentReportExport;
use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmApplicantInterview;
use App\Models\Hcm\HcmJobApplicant;
use App\Models\Hcm\HcmJobPosting;
use App\Models\Hcm\HcmMasterOption;
use App\Models\Hcm\HcmOffboarding;
use App\Models\Hcm\HcmOnboarding;
use App\Services\ActivityLogger;
use App\Services\HcmFileStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HcmRecruitmentController extends Controller
{
    /**
     * Tampilkan Modul Master Lowongan Kerja (Job Postings).
     */
    public function jobs(Request $request): Response
    {
        Gate::authorize('hcm.manage-recruitment');

        $search = $request->query('search', '');
        $statusFilter = $request->query('status', 'all');
        $deptFilter = $request->query('department', 'all');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [10, 20, 25, 50, 100]) ? $perPage : 10;

        $jobs = HcmJobPosting::withCount(['applicants'])
            ->with('creator:id,name')
            ->when($escapedSearch, fn ($q, $t) => $q->where(fn ($sub) =>
                $sub->where('title', 'like', "%{$t}%")
                    ->orWhere('department', 'like', "%{$t}%")
                    ->orWhere('position', 'like', "%{$t}%")
            ))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($deptFilter !== 'all', fn ($q) => $q->where('department', $deptFilter))
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $metrics = [
            'total_jobs' => HcmJobPosting::count(),
            'active_jobs' => HcmJobPosting::where('is_active', true)->count(),
            'total_applicants' => HcmJobApplicant::count(),
            'hired_applicants' => HcmJobApplicant::where('status', 'ACCEPTED')->count(),
        ];

        // Ambil opsi master departemen, jenjang jabatan, & saluran rekrutmen
        $departments = HcmMasterOption::getOptions('departemen') ?: HcmMasterOption::getOptions('divisi');

        $channels = [
            'Instagram',
            'WhatsApp Group',
            'Walk-in / Pabrik',
            'Jobstreet / Portal Karir',
            'Referral / Rekomendasi Karyawan',
            'Spanduk / Banner Mading Pabrik',
            'Sekolah / Kampus (BKK)',
            'Website Resmi',
        ];

        return Inertia::render('Hcm/Recruitment/Jobs', [
            'jobs' => $jobs,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'department' => $deptFilter,
            ],
            'metrics' => $metrics,
            'departments' => $departments,
            'positions' => HcmMasterOption::getOptions('job_level'),
            'benefitOptions' => HcmJobPosting::benefitOptions(),
            'channels' => $channels,
        ]);
    }

    /** Jabatan lowongan memakai master Job Level yang sama dengan form karyawan. */
    private function jobRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'department' => ['required', 'string', 'max:100'],
            'position' => ['required', 'string', Rule::in(HcmMasterOption::getOptions('job_level'))],
            'job_type' => ['required', 'string', 'max:50'],
            'location' => ['required', 'string', 'max:100'],
            'quota' => ['required', 'integer', 'min:1'],
            'min_education' => ['required', 'string', 'max:50'],
            'min_experience_years' => ['required', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'recruitment_channel' => ['nullable', 'string', 'max:100'],
            'recruiter_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', 'max:50'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'benefits' => ['nullable', 'array'],
            'benefits.*' => ['string', 'distinct', Rule::in(HcmJobPosting::benefitOptions())],
            'deadline' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }

    private function jobMessages(): array
    {
        return [
            'position.required' => 'Pilih Posisi / Jabatan.',
            'position.in' => 'Posisi / Jabatan harus dipilih dari jenjang jabatan di Master Data.',
            'benefits.*.in' => 'Fasilitas & Benefit hanya boleh dari pilihan yang tersedia.',
        ];
    }

    /**
     * Simpan Master Lowongan Kerja baru.
     */
    public function storeJob(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $validated = $request->validate($this->jobRules(), $this->jobMessages());

        $slug = Str::slug($validated['title']) . '-' . Str::random(5);

        $job = HcmJobPosting::create([
            ...$validated,
            'slug' => $slug,
            'status' => $validated['status'] ?? 'Aktif',
            'created_by' => Auth::id(),
        ]);

        ActivityLogger::log('create', 'hcm', $job, "Membuat lowongan kerja baru: {$job->title} ({$job->department})");

        return redirect()->back()->with('success', "Lowongan kerja '{$validated['title']}' berhasil dibuat. Link publik siap dibagikan.");
    }

    /**
     * Perbarui data Lowongan Kerja.
     */
    public function updateJob(Request $request, HcmJobPosting $job): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $validated = $request->validate($this->jobRules(), $this->jobMessages());

        $validated['status'] = $validated['status'] ?? $job->status ?? 'Aktif';

        $job->update($validated);

        ActivityLogger::log('update', 'hcm', $job, "Memperbarui lowongan kerja: {$job->title}");

        return redirect()->back()->with('success', "Lowongan kerja '{$job->title}' berhasil diperbarui.");
    }

    /**
     * Hapus Lowongan Kerja.
     */
    public function destroyJob(HcmJobPosting $job): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $title = $job->title;
        $job->delete();

        ActivityLogger::log('delete', 'hcm', null, "Menghapus lowongan kerja: {$title}");

        return redirect()->back()->with('success', "Lowongan kerja '{$title}' berhasil dihapus.");
    }

    /**
     * Generate QR Code SVG untuk link publik pendaftaran loker (/karir/{slug}).
     * Disajikan sebagai endpoint GET yang dapat ditampilkan sebagai <img src=...>.
     */
    public function jobQrCode(HcmJobPosting $job): HttpResponse
    {
        // Link publik formulir pendaftaran loker untuk calon pelamar
        $url = url("/karir/{$job->slug}");

        $svg = QrCode::format('svg')
            ->size(300)
            ->margin(1)
            ->errorCorrection('H')
            ->generate($url);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Tampilkan Pipeline Pelamar Masuk (Recruitment Funnel & Interview Recap).
     */
    public function applicants(Request $request): Response
    {
        Gate::authorize('hcm.manage-recruitment');

        $search = $request->query('search', '');
        $statusFilter = $request->query('status', 'all');
        $jobFilter = $request->query('job_id', 'all');
        $blacklistFilter = $request->query('blacklist', 'all');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        $perPage = (int) $request->query('per_page', 15);
        $perPage = in_array($perPage, [10, 15, 20, 25, 50, 100]) ? $perPage : 15;

        $filtered = HcmJobApplicant::query()
            ->when($escapedSearch, fn ($q, $t) => $q->where(fn ($sub) =>
                $sub->where('name', 'like', "%{$t}%")
                    ->orWhere('applicant_code', 'like', "%{$t}%")
                    ->orWhere('phone_number', 'like', "%{$t}%")
                    ->orWhere('email', 'like', "%{$t}%")
            ))
            ->when($blacklistFilter === 'yes', fn ($q) => $q->where('is_blacklisted', true))
            ->when($blacklistFilter === 'no', fn ($q) => $q->where('is_blacklisted', false))
            ->when($jobFilter !== 'all', function ($q) use ($jobFilter) {
                if (is_numeric($jobFilter)) {
                    $q->where('job_posting_id', (int) $jobFilter);
                } else {
                    $q->whereHas('jobPosting', fn ($jq) => $jq->where('slug', $jobFilter));
                }
            });

        // Jumlah tiap tahap mengikuti pencarian dan filter lain yang sedang dipakai.
        $stageCounts = (clone $filtered)->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $applicants = $filtered
            ->with([
                'jobPosting:id,slug,title,department,position',
                'convertedEmployee:id,employee_code,name',
                'interviews',
            ])
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $jobOptions = HcmJobPosting::select('id', 'slug', 'title', 'department')
            ->orderBy('title')
            ->get();

        $dropdowns = HcmMasterOption::getAllDropdowns();

        return Inertia::render('Hcm/Recruitment/Applicants', [
            'applicants' => $applicants,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'job_id' => $jobFilter,
                'blacklist' => $blacklistFilter,
            ],
            'stageCounts' => ['all' => $stageCounts->sum()] + $stageCounts->all(),
            'jobOptions' => $jobOptions,
            'dropdowns' => $dropdowns,
        ]);
    }

    /**
     * Perbarui Status Tahap Seleksi Pelamar & Jadwal Interview.
     */
    public function updateApplicantStatus(Request $request, HcmJobApplicant $applicant): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:SUBMITTED,SCREENING,INTERVIEW,ACCEPTED,REJECTED'],
            'invitation_status' => ['nullable', 'string', 'max:50'],
            'interview_result' => ['nullable', 'string', 'max:50'],
            'onboarding_attendance' => ['nullable', 'string', 'max:50'],
            'is_blacklisted' => ['nullable', 'boolean'],
            'hcm_notes' => ['nullable', 'string'],
            'interview_date' => ['nullable', 'date'],
            'interview_location' => ['nullable', 'string', 'max:200'],
            'rejection_reason' => ['nullable', 'string'],
        ]);

        if (! empty($validated['interview_date'])) {
            $validated['interview_date'] = \Illuminate\Support\Carbon::parse($validated['interview_date'])->toDateTimeString();
        }

        if ($applicant->converted_employee_id && $validated['status'] !== 'ACCEPTED') {
            throw ValidationException::withMessages(['status' => 'Pelamar ini sudah menjadi karyawan, tahapnya tidak bisa diubah. Gunakan Proses Keluar di data karyawan.']);
        }

        $newEmployee = DB::transaction(function () use ($applicant, $validated) {
            $applicant->update($validated);

            if ($validated['status'] === 'ACCEPTED' && !$applicant->converted_employee_id) {
                return $this->convertApplicantToEmployee($applicant);
            }

            return null;
        });

        ActivityLogger::log('update', 'hcm', $applicant, "Memperbarui status pelamar {$applicant->name} menjadi {$applicant->status_label}");

        if ($newEmployee) {
            ActivityLogger::log('create', 'hcm', $newEmployee, "Konversi otomatis pelamar {$applicant->name} (ACCEPTED) menjadi karyawan Training ({$newEmployee->employee_code})");

            return redirect()->back()->with('success', "Status pelamar {$applicant->name} diperbarui menjadi Diterima dan otomatis terdaftar sebagai karyawan Trainee (Probation) dengan NIK {$newEmployee->employee_code}.");
        }

        $absent = $applicant->converted_employee_id && $applicant->onboarding_attendance === 'Tidak Hadir';

        return redirect()->back()->with('success', "Data seleksi {$applicant->name} tersimpan (tahap: {$applicant->status_label})."
            . ($absent ? ' Data karyawannya masih aktif, gunakan Proses Keluar bila batal bekerja.' : ''));
    }

    /**
     * 1-KLIK KONVERSI PELAMAR MENJADI KARYAWAN BARU (Instant Onboarding).
     */
    public function convertApplicant(Request $request, HcmJobApplicant $applicant): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        if ($applicant->converted_employee_id) {
            return redirect()->back()->with('error', "Pelamar ini sudah pernah dikonversi menjadi karyawan sebelumnya.");
        }

        $validated = $request->validate([
            'employment_status' => ['required', 'string', 'max:50'],
            'job_level' => ['required', 'string', 'max:50'],
            'department' => ['required', 'string', 'max:100'],
            'division' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'legal_entity' => ['nullable', 'string', 'max:100'],
            'join_date' => ['required', 'date'],
        ]);

        $newEmployee = DB::transaction(fn () => $this->convertApplicantToEmployee($applicant, $validated));

        ActivityLogger::log('create', 'hcm', $newEmployee, "Konversi pelamar {$applicant->name} menjadi karyawan ({$newEmployee->employee_code})");

        return redirect()->route('hcm.employees.show', $newEmployee->employee_code)
            ->with('success', "Pelamar {$applicant->name} berhasil dikonversi menjadi Karyawan Baru dengan NIK {$newEmployee->employee_code}.");
    }

    /**
     * Helper bersama untuk mengonversi data pelamar menjadi record HcmEmployee + sinkronisasi kuota & onboarding.
     */
    private function convertApplicantToEmployee(HcmJobApplicant $applicant, array $overrides = []): HcmEmployee
    {
        if ($applicant->is_blacklisted) {
            throw ValidationException::withMessages(['status' => 'Pelamar ini masuk blacklist. Lepas dulu status blacklist-nya sebelum diterima.']);
        }

        $applicant->loadMissing('jobPosting');
        $posting = $applicant->jobPosting;

        $joinDate = $overrides['join_date']
            ?? $applicant->available_start_date?->toDateString()
            ?? now()->toDateString();

        $joinYear = date('Y', strtotime((string) $joinDate));
        $code = HcmEmployee::generateEmployeeCode($joinYear);

        $department = $overrides['department'] ?? ($posting?->department ?: 'Umum');
        // Jabatan lowongan = Job Level. Lowongan lama masih mengisinya dengan nama divisi.
        $postingIsLevel = in_array($posting?->position, HcmMasterOption::getOptions('job_level'), true);
        $div = $overrides['division'] ?? $overrides['position'] ?? ($postingIsLevel ? $department : ($posting?->position ?: $department));
        $jobLevel = $overrides['job_level'] ?? ($postingIsLevel ? $posting->position : 'Staff');
        $legalEntity = $overrides['legal_entity'] ?? $posting?->legal_entity;

        // Alamat pelamar per kolom disalin apa adanya; alamat lama satu baris dipecah dulu.
        $parser = app(\App\Services\HcmAddressParser::class);
        $address = $applicant->kabupaten_code
            ? $applicant->only([...array_keys(HcmJobApplicant::regionRules()), 'kodepos']) + $parser->splitRtRw($applicant->address)
            : ($parser->parse($applicant->address) ?: ['address' => $applicant->address, 'kodepos' => $applicant->kodepos]);

        // NIK yang sama = orang yang sama. Mantan karyawan diaktifkan kembali dengan ID & riwayat lamanya.
        $former = $applicant->nik_ktp ? HcmEmployee::where('nik_ktp', $applicant->nik_ktp)->first() : null;
        if ($former?->is_active) {
            throw ValidationException::withMessages(['status' => "NIK pelamar ini milik karyawan aktif {$former->name} ({$former->employee_code}). Periksa datanya dulu."]);
        }
        if ($former) {
            $former->update(array_filter([
                'department' => $department,
                'division' => $div,
                'position' => $div,
                'job_level' => $jobLevel,
                'employment_status' => $overrides['employment_status'] ?? 'Trainee (Probation)',
                'legal_entity' => $legalEntity,
                'phone_number' => $applicant->phone_number,
                'email' => $applicant->email,
                'social_media' => array_merge($former->social_media ?? [], $applicant->social_media ?? []),
                ...($applicant->kabupaten_code ? $address : []),
                'join_date' => $joinDate,
                'is_active' => true,
                'notes' => trim("{$former->notes}\nBergabung kembali {$joinDate} lewat rekrutmen {$applicant->applicant_code}."),
            ]));
            HcmOffboarding::where('employee_id', $former->id)->delete();
        }

        $employee = $former ?? HcmEmployee::create([
            'employee_code' => $code,
            'name' => $applicant->name,
            'nickname' => $applicant->nickname ?? Str::before($applicant->name, ' '),
            'gender' => $applicant->gender ?: 'Laki Laki',
            'birth_place' => $applicant->birth_place,
            'birth_date' => $applicant->birth_date,
            'phone_number' => $applicant->phone_number ?: '-',
            'email' => $applicant->email,
            'education' => $applicant->education ?: 'SMA Sederajat',
            ...$address,
            'social_media' => $applicant->social_media,
            'nik_ktp' => $applicant->nik_ktp ?: ('AUTO-' . Str::random(10)),
            'marital_status' => $applicant->marital_status ?? 'Belum Menikah',
            'shirt_size' => $applicant->shirt_size ?? 'L',
            'department' => $department,
            'division' => $div,
            'position' => $div,
            'job_level' => $jobLevel,
            'employment_status' => $overrides['employment_status'] ?? 'Trainee (Probation)',
            'legal_entity' => $legalEntity,
            'join_date' => $joinDate,
            'original_join_date' => $joinDate,
            'is_active' => true,
            'notes' => "Dikonversi otomatis dari rekrutmen pelamar #{$applicant->applicant_code}. Posisi lamaran: {$posting?->title}",
        ]);

        // Foto disalin ke folder karyawan, tidak menumpang folder pelamar.
        if (! $former && $applicant->photo && Storage::disk('public')->exists($applicant->photo)) {
            $photo = HcmFileStorageService::directory(HcmFileStorageService::FOLDER_PHOTO, $employee) . '/' . basename($applicant->photo);
            Storage::disk('public')->copy($applicant->photo, $photo);
            $employee->update(['photo' => $photo, 'photo_url' => '/storage/' . $photo]);
        }

        $applicant->update([
            'status' => 'ACCEPTED',
            'converted_employee_id' => $employee->id,
            'converted_at' => now(),
        ]);

        if ($posting) {
            $posting->increment('fulfilled_count');
            $posting->refresh();
            if ($posting->fulfilled_count >= $posting->quota) {
                $posting->update(['status' => 'Terpenuhi', 'is_active' => false]);
            }
        }

        HcmOnboarding::syncFor($employee);

        return $employee;
    }

    /**
     * Simpan satu sesi rekap hasil wawancara kandidat (Modul 11.4).
     */
    public function storeInterview(Request $request, HcmJobApplicant $applicant): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $validated = $this->validateInterview($request);

        // Auto-isi profil dari data pelamar bila belum diisi pewawancara.
        $validated['applicant_id'] = $applicant->id;
        $validated['age'] = $validated['age'] ?? ($applicant->birth_date ? $applicant->birth_date->age : null);
        $validated['marital_status'] = $validated['marital_status'] ?? $applicant->marital_status;
        $validated['education'] = $validated['education'] ?? $applicant->education;
        $validated['last_experience'] = $validated['last_experience'] ?? $applicant->experience_summary;
        $validated['core_skills'] = $validated['core_skills'] ?? $applicant->skills;
        $validated['salary_expectation'] = $validated['salary_expectation'] ?? $applicant->expected_salary;
        $validated['created_by'] = Auth::id();

        $interview = HcmApplicantInterview::create($validated);

        $this->syncApplicantFromInterviews($applicant);
        // Sudah diwawancara berarti sudah hadir; tahap awal ikut maju ke Wawancara.
        $applicant->update(['invitation_status' => 'Hadir Interview']
            + (in_array($applicant->status, ['SUBMITTED', 'SCREENING'], true) ? ['status' => 'INTERVIEW'] : []));

        ActivityLogger::log('create', 'hcm', $interview, "Menambah rekap wawancara {$applicant->name} ({$applicant->applicant_code})");

        return redirect()->back()->with('success', 'Rekap wawancara berhasil disimpan.');
    }

    /**
     * Perbarui sesi wawancara.
     */
    public function updateInterview(Request $request, HcmApplicantInterview $interview): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $interview->update($this->validateInterview($request));

        $this->syncApplicantFromInterviews($interview->applicant);

        ActivityLogger::log('update', 'hcm', $interview, "Memperbarui rekap wawancara #{$interview->id}");

        return redirect()->back()->with('success', 'Rekap wawancara berhasil diperbarui.');
    }

    /**
     * Hapus sesi wawancara.
     */
    public function destroyInterview(HcmApplicantInterview $interview): RedirectResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $applicant = $interview->applicant;
        $interview->delete();

        if ($applicant) {
            $this->syncApplicantFromInterviews($applicant);
        }

        return redirect()->back()->with('success', 'Rekap wawancara berhasil dihapus.');
    }

    /**
     * Validasi payload wawancara (dipakai store & update).
     */
    private function validateInterview(Request $request): array
    {
        return $request->validate([
            'interview_round' => ['nullable', 'string', 'max:50'],
            'interviewer_name' => ['nullable', 'string', 'max:100'],
            'interview_date' => ['nullable', 'date'],
            'interview_result' => ['nullable', 'string', 'max:50'],
            'age' => ['nullable', 'integer', 'min:15', 'max:80'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'education' => ['nullable', 'string', 'max:50'],
            'last_experience' => ['nullable', 'string'],
            'daily_activity' => ['nullable', 'string', 'max:100'],
            'core_skills' => ['nullable', 'string'],
            'salary_expectation' => ['nullable', 'numeric', 'min:0'],
            'offering_status' => ['nullable', 'string', 'max:50'],
            'interview_decision' => ['nullable', 'string', 'max:50'],
            'offering_notes' => ['nullable', 'string'],
        ]);
    }

    /**
     * Selaraskan ringkasan hasil wawancara terbaru ke data pelamar.
     */
    private function syncApplicantFromInterviews(HcmJobApplicant $applicant): void
    {
        $latest = $applicant->interviews()->first();

        $applicant->update(['interview_result' => $latest ? ($latest->interview_result ?: $applicant->interview_result) : null]);
    }

    /**
     * Halaman Laporan Performa Rekrutmen per Loker (Beserta Detail).
     */
    public function reports(Request $request): Response
    {
        Gate::authorize('hcm.manage-recruitment');

        return Inertia::render('Hcm/Recruitment/Reports', [
            ...self::reportData($request->query('job_id')),
            'filters' => ['job_id' => $request->query('job_id')],
        ]);
    }

    /**
     * Isi laporan rekrutmen untuk halaman, PDF, dan Excel. Bila satu loker dipilih, semuanya hanya milik loker itu.
     */
    public static function reportData(?string $jobId): array
    {
        $selectedJob = $jobId ? (new HcmJobPosting)->resolveRouteBinding($jobId) : null;
        $rows = self::buildJobPerformance($selectedJob?->id)->values();

        return [
            'rows' => $rows,
            'summary' => [
                'total_jobs' => $rows->count(),
                'total_applicants' => $rows->sum('total_applicants'),
                'total_hired' => $rows->sum('hired'),
                'avg_fulfillment' => round($rows->avg('fulfillment_rate') ?? 0, 1),
            ],
            'channels' => self::channelPerformance($selectedJob?->id),
            'selectedJob' => $selectedJob,
            'selectedApplicants' => $selectedJob
                ? HcmJobApplicant::with(['interviews.creator:id,name', 'jobPosting', 'convertedEmployee:id,employee_code'])->where('job_posting_id', $selectedJob->id)->orderByDesc('id')->get()
                : collect(),
        ];
    }

    /**
     * Export Excel laporan performa rekrutmen (semua loker atau satu loker + detail pelamar).
     */
    public function exportReport(Request $request): BinaryFileResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        ['rows' => $rows, 'channels' => $channels, 'selectedJob' => $selectedJob, 'selectedApplicants' => $applicants] = self::reportData($request->query('job_id'));
        if (! $selectedJob) {
            $applicants = HcmJobApplicant::with(['interviews', 'jobPosting'])->orderByDesc('id')->get();
        }

        $scope = $selectedJob ? Str::slug($selectedJob->title) : 'Semua-Loker';
        $filename = 'Laporan_Rekrutmen_' . $scope . '_' . now()->format('Ymd') . '.xlsx';

        ActivityLogger::log('export', 'hcm', $selectedJob, 'Export Excel laporan rekrutmen' . ($selectedJob ? ": {$selectedJob->title}" : ' (semua loker)'));

        return Excel::download(
            new HcmRecruitmentReportExport($rows, $selectedJob, $applicants, Auth::user()?->name, $channels->toArray()),
            $filename
        );
    }

    /**
     * Export Excel berkas kandidat pelamar (Biodata & Riwayat Wawancara).
     */
    public function exportApplicantExcel(HcmJobApplicant $applicant): BinaryFileResponse
    {
        Gate::authorize('hcm.manage-recruitment');

        $applicant->load(['jobPosting', 'interviews.creator:id,name', 'convertedEmployee:id,employee_code']);
        $filename = 'Profil_Pelamar_' . Str::slug($applicant->name) . '_' . ($applicant->applicant_code ?: $applicant->id) . '.xlsx';

        ActivityLogger::log('export', 'hcm', $applicant, "Export Excel profil pelamar: {$applicant->name} ({$applicant->applicant_code})");

        return Excel::download(
            new HcmApplicantDossierExport($applicant),
            $filename
        );
    }

    /**
     * Bangun data performa rekrutmen agregat per loker.
     */
    public static function buildJobPerformance(?int $jobId = null): \Illuminate\Support\Collection
    {
        $jobs = HcmJobPosting::with('applicants:id,job_posting_id,status,converted_employee_id,apply_date,converted_at')
            ->when($jobId, fn ($q) => $q->whereKey($jobId))->orderByDesc('id')->get();
        $interviews = HcmApplicantInterview::join('hcm_job_applicants as a', 'a.id', '=', 'hcm_applicant_interviews.applicant_id')
            ->when($jobId, fn ($q) => $q->where('a.job_posting_id', $jobId))
            ->groupBy('a.job_posting_id')->selectRaw('a.job_posting_id, count(*) as total')->pluck('total', 'job_posting_id');

        return $jobs->map(function (HcmJobPosting $job) use ($interviews) {
            $applicants = $job->applicants;

            $byStage = fn ($status) => $applicants->where('status', $status)->count();
            $hired = $applicants->whereNotNull('converted_employee_id')->count();

            // Time-to-hire: rata-rata hari dari apply_date ke converted_at. Tanggal yang terbalik diabaikan.
            $tth = $applicants
                ->filter(fn ($a) => $a->apply_date && $a->converted_at && $a->apply_date <= $a->converted_at)
                ->map(fn ($a) => $a->apply_date->startOfDay()->diffInDays($a->converted_at->startOfDay()));

            $total = $applicants->count();
            $quota = (int) $job->quota;

            return [
                'id' => $job->id,
                'slug' => $job->slug,
                'job_code' => $job->job_code,
                'title' => $job->title,
                'department' => $job->department,
                'position' => $job->position,
                'status' => $job->status ?? ($job->is_active ? 'Aktif' : 'Ditutup'),
                'quota' => $quota,
                'target_hires' => $quota,
                'fulfilled_count' => $hired,
                'total_applicants' => $total,
                'submitted' => $byStage('SUBMITTED'),
                'screening' => $byStage('SCREENING'),
                'reviewing' => $byStage('SCREENING'),
                'interview' => $byStage('INTERVIEW'),
                'accepted' => $byStage('ACCEPTED'),
                'rejected' => $byStage('REJECTED'),
                'hired' => $hired,
                'fulfillment_rate' => $quota > 0 ? round(min(100, $hired / $quota * 100), 1) : 0,
                'conversion_rate' => $total > 0 ? round($hired / $total * 100, 1) : 0,
                'avg_time_to_hire' => $tth->count() > 0 ? round($tth->avg(), 1) : null,
                'interviewed' => (int) $interviews->get($job->id, 0),
            ];
        });
    }

    /**
     * Performa per saluran rekrutmen (ROI / efektivitas sumber kandidat).
     */
    public static function channelPerformance(?int $jobId = null): \Illuminate\Support\Collection
    {
        return HcmJobPosting::query()
            ->when($jobId, fn ($q) => $q->whereKey($jobId))
            ->withCount(['applicants', 'applicants as hired_count' => fn ($q) => $q->whereNotNull('converted_employee_id')])
            ->get()
            ->groupBy(fn ($j) => $j->recruitment_channel ?: 'Tidak Disebutkan')
            ->map(function ($jobs, $channel) {
                $total = $jobs->sum('applicants_count');
                $hired = $jobs->sum('hired_count');

                return [
                    'channel' => $channel,
                    'jobs' => $jobs->count(),
                    'applicants' => $total,
                    'hired' => $hired,
                    'conversion_rate' => $total > 0 ? round($hired / $total * 100, 1) : 0,
                ];
            })
            ->sortByDesc('applicants')
            ->values();
    }
}
