<?php

namespace App\Http\Controllers\Hcm;

use App\Exports\HcmEmployeeImportTemplate;
use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmCompensation;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmEmployeeFieldHistory;
use App\Models\Hcm\HcmIntern;
use App\Models\Hcm\HcmMasterOption;
use App\Models\Hcm\HcmOffboarding;
use App\Models\Hcm\HcmOnboarding;
use App\Services\ActivityLogger;
use App\Services\HcmEmployeeImportService;
use App\Services\HcmFileStorageService;
use App\Services\HcmLetterNumberService;
use App\Services\HcmSalaryService;
use App\Support\HcmAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HcmEmployeeController extends Controller
{
    /**
     * Tampilkan daftar seluruh karyawan & peserta magang.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('hcm.manage-employees');

        $category = $request->query('category', 'regular'); // 'regular' atau 'intern'
        $search = $request->query('search', '');
        $departmentFilter = $request->query('department', 'all');
        $divisionFilter = $request->query('division', 'all');
        $tenureFilter = $request->query('tenure_bucket', 'all');
        $jobLevelFilter = $request->query('job_level', 'all');
        $statusFilter = $request->query('status', 'all');
        $schoolFilter = $request->query('school', 'all');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        $employeesQuery = HcmEmployee::with([
            'intern',
            'activeContract',
        ])
            ->when($category === 'intern', function ($query) {
                $query->interns();
            })
            ->when($category === 'regular', function ($query) {
                $query->regular();
            })
            ->when($escapedSearch, function ($query, $term) {
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                      ->orWhere('nickname', 'like', "%{$term}%")
                      ->orWhere('employee_code', 'like', "%{$term}%")
                      ->orWhere('nik_ktp', 'like', "%{$term}%")
                      ->orWhere('phone_number', 'like', "%{$term}%")
                      ->orWhereHas('intern', function ($iq) use ($term) {
                          $iq->where('school_name', 'like', "%{$term}%")
                            ->orWhere('nis', 'like', "%{$term}%")
                            ->orWhere('major', 'like', "%{$term}%");
                      });
                });
            })
            ->when($departmentFilter !== 'all', fn ($q) => $q->where('department', $departmentFilter))
            ->when($divisionFilter !== 'all', fn ($q) => $q->where('division', $divisionFilter))
            ->when($tenureFilter !== 'all', fn ($q) => $q->tenureBucket($tenureFilter))
            ->when($jobLevelFilter !== 'all', fn ($q) => $q->where('job_level', $jobLevelFilter))
            ->when($schoolFilter !== 'all' && $category === 'intern', function ($q) use ($schoolFilter) {
                $q->whereHas('intern', fn ($iq) => $iq->where('school_name', $schoolFilter));
            })
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id', 'desc');

        $perPage = min(max((int) $request->query('per_page', 15), 5), 200);
        $employees = $employeesQuery->paginate($perPage)->withQueryString();

        // Dropdown dinamis dari master data
        $dropdowns = HcmMasterOption::getAllDropdowns();

        // Daftar sekolah SMK untuk filter peserta magang
        $schools = HcmIntern::whereNotNull('school_name')
            ->select('school_name')
            ->distinct()
            ->orderBy('school_name')
            ->pluck('school_name')
            ->values()
            ->all();

        // Ringkasan metrik statistik terpisah
        $regularBase = HcmEmployee::regular();
        $internBase = HcmEmployee::interns();

        $metrics = [
            // Metrik Karyawan Reguler
            'total_active_regular' => (clone $regularBase)->where('is_active', true)->count(),
            'total_permanent' => (clone $regularBase)->whereIn('employment_status', ['Karyawan Tetap', 'Tetap (PKWTT)'])->where('is_active', true)->count(),
            'total_contract' => (clone $regularBase)->whereIn('employment_status', ['PKWT', 'PKWT Lanjutan', 'Kontrak (PKWT)'])->where('is_active', true)->count(),
            'total_freelance' => (clone $regularBase)->whereIn('job_level', ['Borongan', 'Harian'])->where('is_active', true)->count(),

            // Metrik Peserta Magang SMK
            'total_interns_active' => (clone $internBase)->where('is_active', true)->count(),
            'interns_expiring_soon' => HcmIntern::whereHas('employee', fn ($q) => $q->where('is_active', true))
                ->whereNotNull('end_date')
                ->whereBetween('end_date', [now()->startOfDay(), now()->addDays(30)->endOfDay()])
                ->count(),
            'total_intern_schools' => count($schools),
            'interns_completed' => HcmIntern::whereNotNull('end_date')
                ->where('end_date', '<', now()->startOfDay())
                ->count(),

            // Keseluruhan
            'total_all_active' => HcmEmployee::where('is_active', true)->count(),
        ];

        return Inertia::render('Hcm/Employees/Index', [
            'employees' => $employees,
            'filters' => [
                'category' => $category,
                'search' => $search,
                'department' => $departmentFilter,
                'division' => $divisionFilter,
                'tenure_bucket' => $tenureFilter,
                'job_level' => $jobLevelFilter,
                'status' => $statusFilter,
                'school' => $schoolFilter,
            ],
            'metrics' => $metrics,
            'dropdowns' => $dropdowns,
            'schools' => $schools,
        ]);
    }

    /**
     * Simpan data karyawan baru beserta kontrak/magang/kompensasi awal.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $validated = $request->validate([
            'employee_category' => ['nullable', 'string', 'in:REGULAR,INTERN'],
            'name' => ['required', 'string', 'max:150'],
            'nickname' => ['required', 'string', 'max:50'],
            'department' => ['required', 'string', 'max:100'],
            'division' => ['required', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'job_level' => ['required', 'string', 'max:50'],
            'employment_status' => ['required', 'string', 'max:50'],
            'legal_entity' => ['nullable', 'string', 'max:100'],
            'phone_number' => ['required', 'string', 'max:25'],
            'gender' => ['required', 'string', 'in:Laki Laki,Laki-Laki,Perempuan'],
            'religion' => ['nullable', 'string', 'max:30'],
            'education' => ['nullable', 'string', 'max:50'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'nik_ktp' => ['required', 'string', 'digits:16', 'unique:hcm_employees,nik_ktp'],
            'bpjs_kesehatan_no' => ['nullable', 'string', 'max:50'],
            'bpjs_ketenagakerjaan_no' => ['nullable', 'string', 'max:50'],
            'shirt_size' => ['required', 'string', 'max:10'],
            'weekly_off_day' => ['nullable', 'string', 'in:Sunday,Monday,Tuesday,Wednesday,Thursday,Friday,Saturday'],
            'address' => ['nullable', 'string', 'max:500'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
            'provinsi_code' => ['nullable', 'string', 'max:10'],
            'provinsi_nama' => ['nullable', 'string', 'max:100'],
            'kabupaten_code' => ['nullable', 'string', 'max:10'],
            'kabupaten_nama' => ['nullable', 'string', 'max:100'],
            'kecamatan_code' => ['nullable', 'string', 'max:10'],
            'kecamatan_nama' => ['nullable', 'string', 'max:100'],
            'desa_code' => ['nullable', 'string', 'max:15'],
            'desa_nama' => ['nullable', 'string', 'max:100'],
            'kodepos' => ['nullable', 'string', 'max:10'],
            'bank_account_no' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:100', 'unique:hcm_employees,email'],
            'join_date' => ['nullable', 'date'],
            'original_join_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],

            // Data Magang (Opsional jika job_level Magang)
            'intern_school_name' => ['nullable', 'string', 'max:150'],
            'intern_class' => ['nullable', 'string', 'max:20'],
            'intern_major' => ['nullable', 'string', 'max:100'],
            'intern_nis' => ['nullable', 'string', 'max:50'],
            'intern_student_phone' => ['nullable', 'string', 'max:25'],
            'intern_student_address' => ['nullable', 'string'],
            'intern_start_date' => ['nullable', 'date'],
            'intern_end_date' => ['nullable', 'date'],
            'intern_duration_text' => ['nullable', 'string', 'max:50'],
            'intern_mentor_teacher' => ['nullable', 'string', 'max:100'],
            'intern_mentor_phone' => ['nullable', 'string', 'max:25'],

            // Data Kontrak Awal (Opsional)
            'contract_number' => ['nullable', 'string', 'max:100', 'unique:hcm_contracts,contract_number'],
            'contract_duration_text' => ['nullable', 'string', 'max:50'],
            'contract_start_date' => ['nullable', 'date'],
            'contract_end_date' => ['nullable', 'date', ...($request->filled('contract_start_date') ? ['after_or_equal:contract_start_date'] : [])],

            // Data Kompensasi Awal (Opsional)
            'initial_salary' => Gate::allows('hcm.manage-compensation') ? ['nullable', 'numeric', 'min:0'] : ['prohibited'],

            // Foto Karyawan
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], $this->photoValidationMessages() + [
            'contract_number.unique' => 'Nomor kontrak ini sudah dipakai karyawan lain.',
            'initial_salary.prohibited' => 'Anda tidak memiliki izin mengisi gaji.',
        ], $this->fieldLabels());

        $photoPath = null;
        $photoUrl = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storeEmployeePhoto($request->file('photo'), $validated['name']);
            $photoUrl = '/storage/' . $photoPath;
        }

        $employee = null;
        try {
            DB::transaction(function () use ($validated, $photoPath, $photoUrl, &$employee) {
                // Tentukan kategori karyawan
                $category = $validated['employee_category'] ?? null;
                if (!$category) {
                    $category = ($validated['job_level'] === 'Magang' || $validated['employment_status'] === 'Magang') ? 'INTERN' : 'REGULAR';
                }
                $isIntern = ($category === 'INTERN');

                // Generate auto ID Karyawan (full numeric seperti NIK)
                $joinYear = !empty($validated['join_date']) ? date('Y', strtotime((string) $validated['join_date'])) : date('Y');
                $code = HcmEmployee::generateEmployeeCode($joinYear);

                $employee = HcmEmployee::create([
                'employee_code' => $code,
                'employee_category' => $category,
                'name' => $validated['name'],
                'nickname' => $validated['nickname'],
                'department' => $validated['department'],
                'division' => $validated['division'],
                'position' => $validated['position'] ?? $validated['division'],
                'job_level' => $validated['job_level'],
                'employment_status' => $validated['employment_status'],
                'legal_entity' => $validated['legal_entity'] ?? null,
                'phone_number' => $validated['phone_number'],
                'gender' => $validated['gender'],
                'religion' => $validated['religion'] ?? 'Islam',
                'education' => $validated['education'] ?? 'SMA Sederajat',
                'marital_status' => $validated['marital_status'] ?? 'Belum Menikah',
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'nik_ktp' => $validated['nik_ktp'],
                'bpjs_kesehatan_no' => $validated['bpjs_kesehatan_no'] ?? null,
                'bpjs_ketenagakerjaan_no' => $validated['bpjs_ketenagakerjaan_no'] ?? null,
                'shirt_size' => $validated['shirt_size'],
                'weekly_off_day' => $validated['weekly_off_day'] ?? 'Sunday',
                'address' => $validated['address'] ?? null,
                'rt' => $validated['rt'] ?? null,
                'rw' => $validated['rw'] ?? null,
                'provinsi_code' => $validated['provinsi_code'] ?? null,
                'provinsi_nama' => $validated['provinsi_nama'] ?? null,
                'kabupaten_code' => $validated['kabupaten_code'] ?? null,
                'kabupaten_nama' => $validated['kabupaten_nama'] ?? null,
                'kecamatan_code' => $validated['kecamatan_code'] ?? null,
                'kecamatan_nama' => $validated['kecamatan_nama'] ?? null,
                'desa_code' => $validated['desa_code'] ?? null,
                'desa_nama' => $validated['desa_nama'] ?? null,
                'kodepos' => $validated['kodepos'] ?? null,
                'bank_account_no' => $validated['bank_account_no'] ?? null,
                'bank_name' => $validated['bank_name'] ?? 'Bank BRI',
                'email' => $validated['email'] ?? null,
                'join_date' => $validated['join_date'] ?? now()->toDateString(),
                'original_join_date' => $validated['original_join_date'] ?? $validated['join_date'] ?? now()->toDateString(),
                'notes' => $validated['notes'] ?? null,
                'photo' => $photoPath,
                'photo_url' => $photoUrl,
                'is_active' => true,
            ]);

            // Jika peserta magang, simpan data hcm_interns
            if ($isIntern && !empty($validated['intern_school_name'])) {
                HcmIntern::create([
                    'employee_id' => $employee->id,
                    'school_name' => $validated['intern_school_name'],
                    'class' => $validated['intern_class'] ?? 'XII',
                    'major' => $validated['intern_major'] ?? null,
                    'nis' => $validated['intern_nis'] ?? null,
                    'student_phone' => $validated['intern_student_phone'] ?? null,
                    'student_address' => $validated['intern_student_address'] ?? null,
                    'start_date' => $validated['intern_start_date'] ?? $validated['join_date'] ?? null,
                    'end_date' => $validated['intern_end_date'] ?? null,
                    'duration_text' => $validated['intern_duration_text'] ?? null,
                    'mentor_teacher_name' => $validated['intern_mentor_teacher'] ?? null,
                    'mentor_teacher_phone' => $validated['intern_mentor_phone'] ?? null,
                ]);
            }

            $defaultLegalEntity = HcmMasterOption::getOptions('legal_entities')[0] ?? null;

            // Jika ada kontrak awal
            if (!empty($validated['contract_number'])) {
                HcmContract::create([
                    'employee_id' => $employee->id,
                    'contract_number' => $validated['contract_number'],
                    'contract_sequence' => 1,
                    'employment_status' => $validated['employment_status'],
                    'position' => $employee->position,
                    'legal_entity' => $validated['legal_entity'] ?? $defaultLegalEntity,
                    'duration_text' => $validated['contract_duration_text'] ?? '1 Tahun',
                    'start_year' => date('Y'),
                    'start_date' => $validated['contract_start_date'] ?? now()->toDateString(),
                    'end_date' => $validated['contract_end_date'] ?? null,
                    'review_status' => 'Aktif',
                ]);
            }

            // Jika ada gaji awal
            if (isset($validated['initial_salary']) && $validated['initial_salary'] > 0) {
                HcmCompensation::create([
                    'employee_id' => $employee->id,
                    'employment_status' => $validated['employment_status'],
                    'legal_entity' => $validated['legal_entity'] ?? $defaultLegalEntity,
                    'contract_number' => $validated['contract_number'] ?? null,
                    'duration_text' => $validated['contract_duration_text'] ?? null,
                    'initial_salary' => $validated['initial_salary'],
                    'current_salary' => $validated['initial_salary'],
                    'evaluation_cycle_months' => 6,
                    'salary_increment_count' => 0,
                    'salary_status' => 'Telah Berlaku',
                ]);
            }

                // Modul 12: buat rekap onboarding karyawan baru.
                HcmOnboarding::syncFor($employee);
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                $this->deleteEmployeePhotoFile($photoPath);
            }
            throw $e;
        }

        if ($employee) {
            ActivityLogger::log('create', 'hcm', $employee, "Menambahkan karyawan baru: {$employee->name} ({$employee->employee_code})");
        }

        return redirect()->route('hcm.employees.index')->with('success', 'Data karyawan baru berhasil ditambahkan.');
    }

    /**
     * Unduh template Excel import karyawan (dropdown mengikuti Master Data HCM terkini).
     */
    public function downloadImportTemplate(Request $request): StreamedResponse
    {
        Gate::authorize('hcm.manage-employees');

        $book = HcmEmployeeImportTemplate::build($request->user());

        return response()->streamDownload(
            fn () => (new XlsxWriter($book))->save('php://output'),
            'Template Import Karyawan.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /**
     * Unduh data karyawan aktif dalam format template import, untuk diedit lalu diunggah kembali.
     */
    public function downloadImportData(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $department = $request->query('department', 'all');
        $employees = HcmEmployee::regular()
            ->where('is_active', true)
            ->when($department !== 'all', fn ($q) => $q->where('department', $department))
            ->orderBy('department')
            ->orderBy('name')
            ->limit(HcmEmployeeImportService::MAX_ROWS + 1)
            ->get();

        if ($employees->isEmpty()) {
            return redirect()->route('hcm.employees.index')->with('error', 'Tidak ada karyawan aktif untuk diunduh.');
        }
        if ($employees->count() > HcmEmployeeImportService::MAX_ROWS) {
            return redirect()->route('hcm.employees.index')
                ->with('error', 'Karyawan lebih dari ' . HcmEmployeeImportService::MAX_ROWS . ' orang. Unduh per departemen.');
        }

        $book = HcmEmployeeImportTemplate::build($request->user(), $employees);
        ActivityLogger::log('export', 'hcm', null, "Mengunduh data {$employees->count()} karyawan untuk diedit di Excel");

        return response()->streamDownload(
            fn () => (new XlsxWriter($book))->save('php://output'),
            'Data Karyawan ' . now()->format('Y-m-d') . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /**
     * Import karyawan massal dari template Excel. Satu baris salah = tidak ada yang disimpan.
     * replace=1 memperbarui karyawan lama (dicocokkan lewat NIK); preview=1 hanya mengembalikan rencana perubahan.
     */
    public function import(Request $request, HcmEmployeeImportService $importer): RedirectResponse|JsonResponse
    {
        Gate::authorize('hcm.manage-employees');

        $request->validate(
            [
                'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
                'replace' => ['nullable', 'boolean'],
                'preview' => ['nullable', 'boolean'],
            ],
            [
                'file.required' => 'Pilih file Excel terlebih dahulu.',
                'file.mimes' => 'File harus berformat Excel (.xlsx).',
                'file.max' => 'Ukuran file maksimal 5MB.',
                'file.uploaded' => 'File gagal diunggah. Periksa ukuran file.',
            ]
        );

        $preview = $request->boolean('preview');
        $result = $importer->import($request->file('file')->getRealPath(), $request->user(), $request->boolean('replace'), $preview);

        if ($errors = $result['errors']) {
            if (isset($errors[0])) {
                throw ValidationException::withMessages(['file' => $errors[0]]);
            }
            $messages = ['file' => count($errors) . ' baris perlu diperbaiki. Belum ada data yang disimpan.'];
            foreach (array_slice($errors, 0, 100, true) as $row => $message) {
                $messages["row_{$row}"] = $message;
            }
            throw ValidationException::withMessages($messages);
        }

        if ($preview) {
            return response()->json(array_diff_key($result, ['errors' => true]));
        }

        $summary = implode(', ', array_filter([
            $result['created'] ? "{$result['created']} karyawan baru ditambahkan" : null,
            $result['updated'] ? "{$result['updated']} karyawan diperbarui" : null,
            $result['unchanged'] ? "{$result['unchanged']} tidak berubah" : null,
        ]));
        ActivityLogger::log('import', 'hcm', null, "Import karyawan dari Excel: {$summary}");

        return redirect()->route('hcm.employees.index')->with('success', "Import selesai: {$summary}.");
    }

    /**
     * Tampilkan Buku Induk Profil Karyawan 360° (6 Tab Interaktif).
     */
    public function show(Request $request, HcmEmployee $employee): Response
    {
        Gate::authorize('hcm.manage-employees');

        // Parameter filter tahun dan bulan
        $selectedYear = (int) $request->query('year', now()->year);
        if ($selectedYear < 2000 || $selectedYear > 2100) {
            $selectedYear = (int) now()->year;
        }

        $selectedMonth = $request->query('month', 'all'); // 'all', '1'..'12', atau 'YYYY-MM'
        $monthNum = null;
        if ($selectedMonth !== 'all' && $selectedMonth !== '') {
            if (str_contains($selectedMonth, '-')) {
                $parts = explode('-', $selectedMonth);
                $selectedYear = (int) ($parts[0] ?? $selectedYear);
                $monthNum = (int) ($parts[1] ?? 1);
            } else {
                $monthNum = (int) $selectedMonth;
            }
            $monthNum = max(1, min(12, $monthNum));
        }

        $yearStart = Carbon::create($selectedYear, 1, 1)->startOfYear();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->endOfYear();

        $monthNamesIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $monthFormatExpr = $isSqlite ? "strftime('%m', attendance_date)" : "DATE_FORMAT(attendance_date, '%m')";

        // Agregat bulanan (Januari - Desember) untuk tahun yang dipilih
        $monthlyAggregates = HcmAttendance::select(
            DB::raw("CAST({$monthFormatExpr} AS UNSIGNED) as month_num"),
            DB::raw("SUM(CASE WHEN attendance_category = 'Terlambat' THEN 1 ELSE 0 END) as count_terlambat"),
            DB::raw("SUM(CASE WHEN attendance_category IN ('Izin', 'Dinas Luar') THEN 1 ELSE 0 END) as count_izin"),
            DB::raw("SUM(CASE WHEN attendance_category = 'Sakit' THEN 1 ELSE 0 END) as count_sakit"),
            DB::raw("SUM(CASE WHEN attendance_category LIKE '%Cuti%' THEN 1 ELSE 0 END) as count_cuti"),
            DB::raw("SUM(CASE WHEN attendance_category = 'Alpha/Mangkir' THEN 1 ELSE 0 END) as count_alpha"),
            DB::raw("SUM(CASE WHEN attendance_category = 'Pulang Cepat' THEN 1 ELSE 0 END) as count_pulang_cepat"),
            DB::raw("SUM(CASE WHEN attendance_category != 'Hadir' THEN 1 ELSE 0 END) as count_exceptions")
        )
        ->where('employee_id', $employee->id)
        ->whereBetween('attendance_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
        ->groupBy(DB::raw("CAST({$monthFormatExpr} AS UNSIGNED)"))
        ->get()
        ->keyBy('month_num');

        $monthlySummaries = [];
        $annualTotals = [
            'terlambat' => 0,
            'izin' => 0,
            'sakit' => 0,
            'cuti' => 0,
            'alpha' => 0,
            'pulang_cepat' => 0,
            'total_exceptions' => 0,
        ];

        for ($m = 1; $m <= 12; $m++) {
            $rec = $monthlyAggregates->get($m);
            $t = (int) ($rec->count_terlambat ?? 0);
            $i = (int) ($rec->count_izin ?? 0);
            $s = (int) ($rec->count_sakit ?? 0);
            $c = (int) ($rec->count_cuti ?? 0);
            $a = (int) ($rec->count_alpha ?? 0);
            $pc = (int) ($rec->count_pulang_cepat ?? 0);
            $exc = (int) ($rec->count_exceptions ?? ($t + $i + $s + $c + $a + $pc));

            $annualTotals['terlambat'] += $t;
            $annualTotals['izin'] += $i;
            $annualTotals['sakit'] += $s;
            $annualTotals['cuti'] += $c;
            $annualTotals['alpha'] += $a;
            $annualTotals['pulang_cepat'] += $pc;
            $annualTotals['total_exceptions'] += $exc;

            $monthlySummaries[] = [
                'month_num' => $m,
                'month_name' => $monthNamesIndo[$m],
                'month_short' => substr($monthNamesIndo[$m], 0, 3),
                'year_month' => sprintf('%04d-%02d', $selectedYear, $m),
                'terlambat' => $t,
                'izin' => $i,
                'sakit' => $s,
                'cuti' => $c,
                'alpha' => $a,
                'pulang_cepat' => $pc,
                'total_exceptions' => $exc,
            ];
        }

        // Query record data pengecualian (izin, telat, sakit, alpha, cuti, dll)
        $recordsQuery = HcmAttendance::with(['shift', 'creator:id,name'])
            ->where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->where(function ($q) {
                $q->where('attendance_category', '!=', 'Hadir')
                  ->orWhereNotNull('notes')
                  ->orWhere('attendance_category', 'Terlambat');
            });

        if ($monthNum !== null) {
            $mStart = Carbon::create($selectedYear, $monthNum, 1)->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $recordsQuery->whereBetween('attendance_date', [$mStart->toDateString(), $mEnd->toDateString()]);
        }

        $attendanceRecords = $recordsQuery->orderBy('attendance_date', 'desc')->get();

        // Opsi tahun yang tersedia
        $yearExpr = $isSqlite ? "strftime('%Y', attendance_date)" : "YEAR(attendance_date)";
        $firstAttYear = HcmAttendance::where('employee_id', $employee->id)->min(DB::raw($yearExpr));
        $joinYear = $employee->join_date ? Carbon::parse($employee->join_date)->year : now()->year;
        $minYear = (int) ($firstAttYear ?: $joinYear);
        $minYear = min($minYear, (int) now()->year);
        $maxYear = (int) now()->year + 1;
        $availableYears = range(max(2020, $minYear), max((int) now()->year, $maxYear));
        rsort($availableYears);

        // Data gaji hanya dikirim ke browser bila user berhak melihatnya.
        $canViewSalary = HcmAccess::canView($request->user(), 'compensation');

        $employee->load([
            'intern',
            'contracts',
            ...($canViewSalary ? ['compensation.histories.approver', 'salaryDeductions.creator:id,name'] : []),
            'onboarding',
            'offboarding',
            'leaveRequests' => fn ($q) => $q->whereBetween('start_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
                ->orderBy('start_date', 'desc'),
            'overtimes' => fn ($q) => $q->with('batch')->orderBy('overtime_date', 'desc')->limit(20),
            'rewards' => fn ($q) => $q->orderByDesc('reward_year')->orderByDesc('id'),
            'fieldHistories.creator:id,name',
            'issuedLetters' => fn ($q) => $q->with('creator:id,name')
                ->when(! $canViewSalary, fn ($w) => $w->where('contains_salary', false)),
        ]);

        return Inertia::render('Hcm/Employees/Show', [
            'employee' => $employee->append(['address_details', 'tenure_text']),
            'dropdowns' => HcmMasterOption::getAllDropdowns(),
            'attendanceYear' => $selectedYear,
            'attendanceMonth' => $monthNum ? (string) $monthNum : 'all',
            'attendanceMonthlySummaries' => $monthlySummaries,
            'attendanceAnnualTotals' => $annualTotals,
            'attendanceRecords' => $attendanceRecords,
            'availableYears' => $availableYears,
        ]);
    }

    /**
     * Perbarui data profil karyawan.
     */
    public function update(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        // Data lama memakai kategori lain (mis. "Kantor", "Pabrik / Lapangan"): samakan ke model yang berlaku.
        if ($request->filled('employee_category') && ! in_array($request->input('employee_category'), ['REGULAR', 'INTERN'], true)) {
            $request->merge(['employee_category' => $employee->is_intern ? 'INTERN' : 'REGULAR']);
        }

        $validated = $request->validate([
            'employee_category' => ['nullable', 'string', 'in:REGULAR,INTERN'],
            'name' => ['required', 'string', 'max:150'],
            'nickname' => ['required', 'string', 'max:50'],
            'department' => ['required', 'string', 'max:100'],
            'division' => ['required', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'job_level' => ['required', 'string', 'max:50'],
            'employment_status' => ['required', 'string', 'max:50'],
            'legal_entity' => ['nullable', 'string', 'max:100'],
            'phone_number' => ['required', 'string', 'max:25'],
            'gender' => ['required', 'string', 'in:Laki Laki,Laki-Laki,Perempuan'],
            'religion' => ['nullable', 'string', 'max:30'],
            'education' => ['nullable', 'string', 'max:50'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'nik_ktp' => ['required', 'string', 'digits:16', 'unique:hcm_employees,nik_ktp,' . $employee->id],
            'bpjs_kesehatan_no' => ['nullable', 'string', 'max:50'],
            'bpjs_ketenagakerjaan_no' => ['nullable', 'string', 'max:50'],
            'shirt_size' => ['required', 'string', 'max:10'],
            'weekly_off_day' => ['nullable', 'string', 'in:Sunday,Monday,Tuesday,Wednesday,Thursday,Friday,Saturday'],
            'address' => ['nullable', 'string', 'max:500'],
            'rt' => ['nullable', 'string', 'max:10'],
            'rw' => ['nullable', 'string', 'max:10'],
            'provinsi_code' => ['nullable', 'string', 'max:10'],
            'provinsi_nama' => ['nullable', 'string', 'max:100'],
            'kabupaten_code' => ['nullable', 'string', 'max:10'],
            'kabupaten_nama' => ['nullable', 'string', 'max:100'],
            'kecamatan_code' => ['nullable', 'string', 'max:10'],
            'kecamatan_nama' => ['nullable', 'string', 'max:100'],
            'desa_code' => ['nullable', 'string', 'max:15'],
            'desa_nama' => ['nullable', 'string', 'max:100'],
            'kodepos' => ['nullable', 'string', 'max:10'],
            'bank_account_no' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:100', 'unique:hcm_employees,email,' . $employee->id],
            'join_date' => ['nullable', 'date'],
            'original_join_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],

            // Data Magang (jika ada)
            'intern_school_name' => ['nullable', 'string', 'max:150'],
            'intern_class' => ['nullable', 'string', 'max:20'],
            'intern_major' => ['nullable', 'string', 'max:100'],
            'intern_nis' => ['nullable', 'string', 'max:50'],
            'intern_student_phone' => ['nullable', 'string', 'max:25'],
            'intern_student_address' => ['nullable', 'string'],
            'intern_start_date' => ['nullable', 'date'],
            'intern_end_date' => ['nullable', 'date'],
            'intern_duration_text' => ['nullable', 'string', 'max:50'],
            'intern_mentor_teacher' => ['nullable', 'string', 'max:100'],
            'intern_mentor_phone' => ['nullable', 'string', 'max:25'],

            // Foto Profil Karyawan
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], $this->photoValidationMessages(), $this->fieldLabels());

        $oldDiskPath = $employee->photo ?: str_replace('/storage/', '', (string) $employee->photo_url);
        $removePhoto = $request->boolean('remove_photo');
        $newPhotoPath = null;
        if (! $removePhoto && $request->hasFile('photo')) {
            $newPhotoPath = $this->storeEmployeePhoto($request->file('photo'), $validated['name'] ?? $employee->name);
        }

        try {
            $oldPhotoToDelete = null;
            DB::transaction(function () use ($validated, $employee, $removePhoto, $newPhotoPath, $oldDiskPath, &$oldPhotoToDelete) {
                $photoPath = $employee->photo;
                $photoUrl = $employee->photo_url;

                if ($removePhoto) {
                    $photoPath = null;
                    $photoUrl = null;
                } elseif ($newPhotoPath) {
                    $photoPath = $newPhotoPath;
                    $photoUrl = '/storage/' . $newPhotoPath;
                }

                if (($removePhoto || $newPhotoPath) && $oldDiskPath && $oldDiskPath !== $newPhotoPath) {
                    $oldPhotoToDelete = $oldDiskPath;
                }

                // Tentukan kategori jika diberikan atau inferensi
                $category = $validated['employee_category'] ?? null;
                if (!$category) {
                    $category = ($validated['job_level'] === 'Magang' || $validated['employment_status'] === 'Magang') ? 'INTERN' : ($employee->employee_category ?? 'REGULAR');
                }

                $oldPositional = [
                    'department' => $employee->department,
                    'division' => $employee->division,
                    'position' => $employee->position,
                ];

                $employee->update([
                    'photo' => $photoPath,
                    'photo_url' => $photoUrl,
                'employee_category' => $category,
                'name' => $validated['name'],
                'nickname' => $validated['nickname'],
                'department' => $validated['department'],
                'division' => $validated['division'],
                'position' => $validated['position'] ?? $validated['division'],
                'job_level' => $validated['job_level'],
                'employment_status' => $validated['employment_status'],
                'legal_entity' => $validated['legal_entity'] ?? null,
                'phone_number' => $validated['phone_number'],
                'gender' => $validated['gender'],
                'religion' => $validated['religion'] ?? 'Islam',
                'education' => $validated['education'] ?? 'SMA Sederajat',
                'marital_status' => $validated['marital_status'] ?? 'Belum Menikah',
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'nik_ktp' => $validated['nik_ktp'],
                'bpjs_kesehatan_no' => $validated['bpjs_kesehatan_no'] ?? null,
                'bpjs_ketenagakerjaan_no' => $validated['bpjs_ketenagakerjaan_no'] ?? null,
                'shirt_size' => $validated['shirt_size'],
                'weekly_off_day' => $validated['weekly_off_day'] ?? 'Sunday',
                'address' => $validated['address'] ?? null,
                'rt' => $validated['rt'] ?? null,
                'rw' => $validated['rw'] ?? null,
                'provinsi_code' => $validated['provinsi_code'] ?? null,
                'provinsi_nama' => $validated['provinsi_nama'] ?? null,
                'kabupaten_code' => $validated['kabupaten_code'] ?? null,
                'kabupaten_nama' => $validated['kabupaten_nama'] ?? null,
                'kecamatan_code' => $validated['kecamatan_code'] ?? null,
                'kecamatan_nama' => $validated['kecamatan_nama'] ?? null,
                'desa_code' => $validated['desa_code'] ?? null,
                'desa_nama' => $validated['desa_nama'] ?? null,
                'kodepos' => $validated['kodepos'] ?? null,
                'bank_account_no' => $validated['bank_account_no'] ?? null,
                'bank_name' => $validated['bank_name'] ?? 'Bank BRI',
                'email' => $validated['email'] ?? null,
                'join_date' => $validated['join_date'] ?? $employee->join_date,
                'original_join_date' => $validated['original_join_date'] ?? $employee->original_join_date ?? $validated['join_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            HcmEmployeeFieldHistory::recordChanges($employee, $oldPositional);

            // Update atau create intern record jika status/job_level Magang
            if (!empty($validated['intern_school_name'])) {
                HcmIntern::updateOrCreate(
                    ['employee_id' => $employee->id],
                    [
                        'school_name' => $validated['intern_school_name'],
                        'class' => $validated['intern_class'] ?? 'XII',
                        'major' => $validated['intern_major'] ?? null,
                        'nis' => $validated['intern_nis'] ?? null,
                        'student_phone' => $validated['intern_student_phone'] ?? null,
                        'student_address' => $validated['intern_student_address'] ?? null,
                        'start_date' => $validated['intern_start_date'] ?? null,
                        'end_date' => $validated['intern_end_date'] ?? null,
                        'duration_text' => $validated['intern_duration_text'] ?? null,
                        'mentor_teacher_name' => $validated['intern_mentor_teacher'] ?? null,
                        'mentor_teacher_phone' => $validated['intern_mentor_phone'] ?? null,
                    ]
                );
            }

                // Modul 12: sinkronkan kelengkapan rekap onboarding.
                HcmOnboarding::syncFor($employee);
            });

            if ($oldPhotoToDelete) {
                $this->deleteEmployeePhotoFile($oldPhotoToDelete);
            }
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                $this->deleteEmployeePhotoFile($newPhotoPath);
            }
            throw $e;
        }

        ActivityLogger::log('update', 'hcm', $employee, "Memperbarui data profil karyawan: {$employee->name} ({$employee->employee_code})");

        return redirect()->back()->with('success', 'Data profil karyawan berhasil diperbarui.');
    }

    /**
     * Tambah naskah perpanjangan kontrak kerja baru pada profil karyawan.
     */
    public function storeContract(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-contracts');

        $validated = $request->validate([
            'contract_number' => ['nullable', 'string', 'max:100', 'unique:hcm_contracts,contract_number'],
            'employment_status' => ['required', 'string', 'max:50'],
            'division' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'legal_entity' => ['required', 'string', 'max:100'],
            'duration_text' => ['required', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'review_status' => ['required', 'string', 'max:100'],
            'file_contract' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
            'file_contract_url' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $fileUrl = $validated['file_contract_url'] ?? null;
        if ($request->hasFile('file_contract')) {
            $uploaded = HcmFileStorageService::uploadFile(
                $request->file('file_contract'),
                HcmFileStorageService::FOLDER_CONTRACTS,
                $employee->name
            );
            $fileUrl = $uploaded['url'];
        }

        $nextSequence = ($employee->contracts()->max('contract_sequence') ?? 0) + 1;
        $division = $validated['division'] ?? $validated['position'] ?? $employee->division;
        $position = $division;

        $contract = DB::transaction(fn () => $employee->contracts()->create([
            'contract_number' => $validated['contract_number'] ?? app(HcmLetterNumberService::class)->nextContractNumber($validated['legal_entity']),
            'contract_sequence' => $nextSequence,
            'employment_status' => $validated['employment_status'],
            'position' => $position,
            'legal_entity' => $validated['legal_entity'],
            'duration_text' => $validated['duration_text'],
            'start_year' => date('Y', strtotime($validated['start_date'])),
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'review_status' => $validated['review_status'],
            'file_contract_url' => $fileUrl,
            'notes' => $validated['notes'] ?? null,
        ]));

        // Perbarui juga employment_status & divisi di master jika berubah
        $oldPositional = [
            'department' => $employee->department,
            'division' => $employee->division,
            'position' => $employee->position,
        ];
        if ($contract->isNewest()) {
            $employee->update([
                'employment_status' => $validated['employment_status'],
                'division' => $division,
                'position' => $position,
                'legal_entity' => $validated['legal_entity'],
            ]);
        }
        HcmEmployeeFieldHistory::recordChanges($employee, $oldPositional);

        // Modul 12: kontrak baru menuntaskan checklist onboarding "Tanda Tangan Kontrak".
        HcmOnboarding::syncFor($employee);

        ActivityLogger::log('create', 'hcm', $employee, "Menambahkan naskah kontrak kerja baru #{$contract->contract_number} untuk {$employee->name}");

        return redirect()->back()->with('success', "Kontrak baru No. {$contract->contract_number} berhasil ditambahkan.");
    }

    /**
     * Tambah riwayat kenaikan gaji / kompensasi karyawan.
     */
    public function storeCompensationHistory(Request $request, HcmEmployee $employee, HcmSalaryService $salaries): RedirectResponse
    {
        Gate::authorize('hcm.manage-compensation');

        $validated = $request->validate([
            'new_salary' => ['required', 'numeric', 'min:0'],
            'increment_amount' => ['required', 'numeric', 'min:0'],
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $defaultLegalEntity = HcmMasterOption::getOptions('legal_entities')[0] ?? null;

        $compensation = $employee->compensation()->firstOrCreate(
            ['employee_id' => $employee->id],
            [
                'employment_status' => $employee->employment_status,
                'legal_entity' => $employee->legal_entity ?? $defaultLegalEntity,
                'initial_salary' => max(0, $validated['new_salary'] - $validated['increment_amount']),
                'current_salary' => max(0, $validated['new_salary'] - $validated['increment_amount']),
                'evaluation_cycle_months' => 6,
                'salary_status' => 'Telah Berlaku',
            ]
        );

        // Kompensasi baru dibuat dengan gaji sebelum kenaikan, lalu kenaikannya dicatat seperti biasa.
        $salaries->applyIncrement($compensation, (float) $validated['new_salary'], $validated['effective_date'], $validated['reason']);

        ActivityLogger::log('update', 'hcm', $employee, "Kenaikan honor/gaji karyawan {$employee->name} menjadi Rp " . number_format($validated['new_salary'], 0, ',', '.'));

        return redirect()->back()->with('success', 'Riwayat kenaikan honor/gaji berhasil dicatat.');
    }

    /**
     * Toggle status aktif / keluar karyawan.
     */
    public function toggle(HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        DB::transaction(function () use ($employee) {
            $employee->update([
                'is_active' => !$employee->is_active,
            ]);

            if ($employee->is_active) {
                // Karyawan aktif kembali: rekap offboarding dibatalkan.
                HcmOffboarding::where('employee_id', $employee->id)->delete();
            } else {
                // Karyawan keluar: buka rekap offboarding & sinkronkan onboarding.
                HcmOnboarding::syncFor($employee);
                HcmOffboarding::openFor($employee);
            }
        });

        $status = $employee->is_active ? 'diaktifkan kembali' : 'dinonaktifkan (offboarding)';
        ActivityLogger::log('toggle', 'hcm', $employee, "Status karyawan {$employee->name} {$status}");

        return redirect()->back()->with('success', "Karyawan '{$employee->name}' berhasil {$status}.");
    }

    /**
     * Perbarui rekap onboarding karyawan baru (Modul 12).
     */
    public function updateOnboarding(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $validated = $request->validate([
            'position' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'join_date' => ['nullable', 'date'],
            'checklist' => ['nullable', 'array'],
            'checklist.ktp' => ['nullable', 'boolean'],
            'checklist.bpjs' => ['nullable', 'boolean'],
            'checklist.kontrak' => ['nullable', 'boolean'],
            'checklist.seragam' => ['nullable', 'boolean'],
            'approve' => ['nullable', 'boolean'],
        ]);

        $onboarding = HcmOnboarding::firstOrNew(['employee_id' => $employee->id]);

        $onboarding->position = $validated['position'] ?? $onboarding->position ?? ($employee->division ?: $employee->position);
        $onboarding->department = $validated['department'] ?? $onboarding->department ?? $employee->department;
        $onboarding->join_date = $validated['join_date'] ?? $onboarding->join_date ?? $employee->join_date;

        $manual = collect($request->input('checklist', []))
            ->map(fn ($v) => (bool) $v)
            ->all();
        $onboarding->status_checklist = array_merge($onboarding->status_checklist ?? [], $manual);

        if ($request->boolean('approve')) {
            $onboarding->approved_date = $onboarding->approved_date ?: now()->toDateString();
        }

        $onboarding->save();

        // Rekonsiliasi dengan data karyawan terkini (auto-approve jika lengkap).
        HcmOnboarding::syncFor($employee);

        ActivityLogger::log('update', 'hcm', $employee, "Memperbarui rekap onboarding {$employee->name} ({$employee->employee_code})");

        return redirect()->back()->with('success', 'Rekap onboarding berhasil diperbarui.');
    }

    /**
     * Perbarui rekap offboarding karyawan keluar (Modul 12).
     */
    public function updateOffboarding(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $validated = $request->validate([
            'position' => ['nullable', 'string', 'max:100'],
            'exit_date' => ['required', 'date'],
            'exit_reason' => ['nullable', 'string', 'max:150'],
            'notice_compliance' => ['nullable', 'string', 'max:100'],
            'rights_status' => ['nullable', 'string', 'max:100'],
            'asset_clearance' => ['nullable', 'string', 'max:100'],
            'clearance_status' => ['nullable', 'string', 'max:50'],
            'offboarding_notes' => ['nullable', 'string'],
        ]);

        $offboarding = HcmOffboarding::firstOrCreate(
            ['employee_id' => $employee->id],
            ['position' => $employee->division ?: $employee->position, 'exit_date' => now()->toDateString()]
        );

        $offboarding->update($validated);

        ActivityLogger::log('update', 'hcm', $employee, "Memperbarui rekap offboarding {$employee->name} ({$employee->employee_code})");

        return redirect()->back()->with('success', 'Rekap offboarding berhasil diperbarui.');
    }

    /**
     * Proses karyawan keluar (offboarding) sekaligus: nonaktifkan + simpan data keluar (Modul 12).
     */
    public function offboard(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $validated = $request->validate([
            'position' => ['nullable', 'string', 'max:100'],
            'exit_date' => ['required', 'date'],
            'exit_reason' => ['required', 'string', 'max:150'],
            'notice_compliance' => ['nullable', 'string', 'max:100'],
            'rights_status' => ['nullable', 'string', 'max:100'],
            'asset_clearance' => ['nullable', 'string', 'max:100'],
            'clearance_status' => ['nullable', 'string', 'max:50'],
            'offboarding_notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($employee, $validated) {
            $employee->update(['is_active' => false]);

            HcmOnboarding::syncFor($employee);

            $offboarding = HcmOffboarding::firstOrNew(['employee_id' => $employee->id]);
            $offboarding->fill($validated);
            $offboarding->position = $validated['position'] ?? ($employee->division ?: $employee->position);
            $offboarding->save();
        });

        ActivityLogger::log('update', 'hcm', $employee, "Memproses karyawan keluar: {$employee->name} ({$employee->employee_code})");

        return redirect()->back()->with('success', "Karyawan '{$employee->name}' telah diproses keluar (offboarding).");
    }

    /**
     * Hapus data karyawan secara permanen.
     */
    public function destroy(HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $name = $employee->name;
        $code = $employee->employee_code;

        // Riwayat pembayaran wajib tersimpan: karyawan seperti ini dinonaktifkan, bukan dihapus.
        $hasPayHistory = $employee->payrollItems()->whereHas('payroll', fn ($q) => $q->where('status', '!=', 'DRAFT_HCM'))->exists()
            || $employee->mealAllowanceItems()->whereHas('batch', fn ($q) => $q->where('status', '!=', 'DRAFT'))->exists()
            || $employee->overtimes()->whereHas('batch', fn ($q) => $q->where('status', '!=', 'DRAFT'))->exists();
        if ($hasPayHistory) {
            return redirect()->back()->with('error', "{$name} tidak bisa dihapus karena punya riwayat gaji, lembur, atau uang makan. Gunakan Proses Keluar agar riwayatnya tetap tersimpan.");
        }

        $employee->delete();
        ActivityLogger::log('delete', 'hcm', null, "Menghapus data karyawan: {$name} ({$code})");

        return redirect()->route('hcm.employees.index')->with('success', "Data karyawan '{$name}' berhasil dihapus.");
    }

    /**
     * Upload / Ganti / Hapus Foto Profil Karyawan (Direct Action).
     */
    public function updatePhoto(Request $request, HcmEmployee $employee): RedirectResponse
    {
        Gate::authorize('hcm.manage-employees');

        $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], $this->photoValidationMessages());

        $oldDiskPath = $employee->photo ?: str_replace('/storage/', '', (string) $employee->photo_url);

        if ($request->boolean('remove_photo')) {
            $employee->update([
                'photo' => null,
                'photo_url' => null,
            ]);
            if ($oldDiskPath) {
                $this->deleteEmployeePhotoFile($oldDiskPath);
            }
            ActivityLogger::log('update', 'hcm', $employee, "Menghapus foto profil karyawan {$employee->name}");

            return redirect()->back()->with('success', "Foto profil karyawan berhasil dihapus.");
        }

        if ($request->hasFile('photo')) {
            $path = $this->storeEmployeePhoto($request->file('photo'), $employee->name);
            try {
                $employee->update([
                    'photo' => $path,
                    'photo_url' => '/storage/' . $path,
                ]);
            } catch (\Throwable $e) {
                $this->deleteEmployeePhotoFile($path);
                throw $e;
            }

            if ($oldDiskPath && $oldDiskPath !== $path) {
                $this->deleteEmployeePhotoFile($oldDiskPath);
            }
            ActivityLogger::log('update', 'hcm', $employee, "Memperbarui foto profil karyawan {$employee->name}");

            return redirect()->back()->with('success', "Foto profil karyawan berhasil diperbarui.");
        }

        return redirect()->back();
    }

    /** Nama kolom di pesan error, sama dengan label di form. */
    private function fieldLabels(): array
    {
        return [
            'name' => 'Nama Lengkap', 'nickname' => 'Nama Panggilan', 'nik_ktp' => 'NIK KTP', 'email' => 'Email Pribadi',
            'phone_number' => 'No. HP / WhatsApp', 'gender' => 'Jenis Kelamin', 'birth_place' => 'Tempat Lahir', 'birth_date' => 'Tanggal Lahir',
            'religion' => 'Agama', 'education' => 'Pendidikan Terakhir', 'marital_status' => 'Status Pernikahan', 'shirt_size' => 'Ukuran Baju Seragam',
            'department' => 'Departemen', 'division' => 'Divisi Kerja', 'position' => 'Jabatan', 'job_level' => 'Job Level',
            'employment_status' => 'Status Ketenagakerjaan', 'legal_entity' => 'Badan Usaha', 'join_date' => 'Tanggal Masuk',
            'address' => 'Jalan / Dusun', 'rt' => 'RT', 'rw' => 'RW', 'kodepos' => 'Kode Pos', 'provinsi_nama' => 'Provinsi',
            'kabupaten_nama' => 'Kabupaten / Kota', 'kecamatan_nama' => 'Kecamatan', 'desa_nama' => 'Desa / Kelurahan',
            'bank_name' => 'Bank', 'bank_account_no' => 'No. Rekening', 'intern_school_name' => 'Asal Sekolah', 'contract_start_date' => 'Mulai Kontrak', 'contract_end_date' => 'Akhir Kontrak',
        ];
    }

    /**
     * Pesan validasi foto profil dalam Bahasa Indonesia.
     */
    private function photoValidationMessages(): array
    {
        return [
            'photo.uploaded' => 'Pasfoto gagal diunggah. Pastikan ukuran file tidak melebihi batas server (2MB).',
            'photo.image' => 'Pasfoto harus berupa gambar yang valid (JPG, PNG, atau WebP).',
            'photo.mimes' => 'Format pasfoto harus JPG, JPEG, PNG, atau WebP.',
            'photo.max' => 'Ukuran pasfoto maksimal 2MB.',
        ];
    }

    /**
     * Simpan foto karyawan (diperkecil ke JPEG agar ringan dan tidak gagal karena batas upload).
     * Foto disimpan di folder karyawan masing-masing: hcm/karyawan/{nama}/00-foto-karyawan/.
     */
    private function storeEmployeePhoto(UploadedFile $file, ?string $employeeName = null): string
    {
        $directory = HcmFileStorageService::directory(HcmFileStorageService::FOLDER_PHOTO, $employeeName);
        $path = $directory . '/' . Str::uuid() . '.jpg';
        $processed = $this->resizeImageToJpeg($file);

        if ($processed !== null) {
            Storage::disk('public')->put($path, $processed);

            return $path;
        }

        return $file->store($directory, 'public');
    }

    /**
     * Konversi & perkecil gambar unggahan menjadi JPEG (maks 800px, kualitas 85%).
     */
    private function resizeImageToJpeg(UploadedFile $file): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $realPath = $file->getRealPath();
        if (! $realPath) {
            return null;
        }

        $info = @getimagesize($realPath);
        if (! $info || empty($info[0]) || empty($info[1])) {
            return null;
        }

        [$width, $height] = $info;
        if ($width * $height > 24_000_000) {
            return null;
        }

        $contents = @file_get_contents($realPath);
        if ($contents === false) {
            return null;
        }

        $source = @imagecreatefromstring($contents);
        if (! $source) {
            return null;
        }

        try {
            $maxDimension = 800;
            $scale = min(1, $maxDimension / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            imagejpeg($canvas, null, 85);
            $jpeg = ob_get_clean();
            imagedestroy($canvas);

            return ($jpeg !== false && $jpeg !== '') ? $jpeg : null;
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * Hapus file foto karyawan dari storage publik.
     */
    private function deleteEmployeePhotoFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $cleanPath = str_replace('/storage/', '', $path);
        if (str_starts_with($cleanPath, 'http')) {
            return;
        }

        if (Storage::disk('public')->exists($cleanPath)) {
            Storage::disk('public')->delete($cleanPath);
        }
    }
}
