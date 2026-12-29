<?php

namespace App\Http\Controllers\Hcm;

use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmJobApplicant;
use App\Models\Hcm\HcmJobPosting;
use App\Models\Hcm\HcmMasterOption;
use App\Services\HcmFileStorageService;
use App\Support\HcmSocialMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HcmPublicCareerController extends Controller
{
    /**
     * Tampilkan direktori portal karir terbuka (/karir).
     */
    public function index(): Response
    {
        $jobs = HcmJobPosting::query()
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();

        $departments = HcmJobPosting::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department');

        return Inertia::render('Career/Index', [
            'jobs' => $jobs,
            'departments' => $departments,
            'company' => $this->getCareerCompanyInfo(),
        ]);
    }

    /**
     * Tampilkan formulir pendaftaran online publik berdasarkan slug loker (/karir/{slug}).
     */
    public function show(string $slug): Response
    {
        $job = HcmJobPosting::where('slug', $slug)->firstOrFail();

        // Increment hit counter
        $job->increment('views_count');

        return Inertia::render('Career/Apply', [
            'job' => $job,
            'company' => $this->getCareerCompanyInfo(),
            // Pilihan yang sama dengan form karyawan, supaya datanya cocok saat pelamar diterima.
            'dropdowns' => array_intersect_key(HcmMasterOption::getAllDropdowns(), array_flip(['educations', 'marital_statuses', 'shirt_sizes'])),
        ]);
    }

    /**
     * Helper resolusi profil divisi & logo HRIS untuk portal karir publik.
     */
    private function getCareerCompanyInfo(): array
    {
        $hcmProfile = \App\Models\Settings\SystemSetting::getGroup('hcm_profile');
        $divisionName = $hcmProfile['division_name'] ?? 'Divisi Human Capital Management';
        $companyName = $hcmProfile['company_name'] ?? 'PT Nusantara Inti Solusindo';

        // Warna tema resmi perusahaan (Default: #a8001c - Merah Maroon Khas Brand/NIS)
        $themeColor = \App\Models\Settings\SystemSetting::get('hcm_profile', 'theme_color', \App\Models\Settings\SystemSetting::get('system', 'theme_color', '#a8001c'));

        // Logo resolving: utamakan logo khusus HCM, lalu logo sistem
        $logoUrl = null;
        if (!empty($hcmProfile['logo'])) {
            $logoUrl = '/storage/' . $hcmProfile['logo'];
        } elseif (file_exists(storage_path('app/public/system/vHtjoYxbSXFbyBNfqOWKsiy3t310jJOhTlZhYcpD.png'))) {
            $logoUrl = '/storage/system/vHtjoYxbSXFbyBNfqOWKsiy3t310jJOhTlZhYcpD.png';
        } elseif (file_exists(storage_path('app/public/system/logo.svg'))) {
            $logoUrl = '/storage/system/logo.svg';
        }

        $portalTitle = $hcmProfile['career_portal_title'] ?? 'PORTAL KARIR & REKRUTMEN';

        return [
            'name' => $divisionName,
            'division_name' => $divisionName,
            'company_name' => $companyName,
            'portal_title' => $portalTitle,
            'theme_color' => $themeColor,
            'tagline' => $hcmProfile['company_tagline'] ?? $hcmProfile['kop_header_line1'] ?? 'People, Culture & Organizational Development',
            'logo_url' => $logoUrl,
            'logo_initial' => 'HCM',
            'footer_text' => $hcmProfile['document_footer_text'] ?? "© " . date('Y') . " {$companyName} — {$divisionName}. Seluruh Hak Cipta Dilindungi.",
        ];
    }

    /**
     * Simpan pengajuan lamaran kerja dari form publik.
     */
    public function apply(Request $request, string $slug): RedirectResponse
    {
        $job = HcmJobPosting::where('slug', $slug)->firstOrFail();

        if (! $job->is_open) {
            return redirect()->back()->withErrors([
                'general' => 'Mohon maaf, pendaftaran untuk posisi ini telah ditutup, lewat batas waktu, atau kuotanya sudah terpenuhi.'
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'nickname' => ['nullable', 'string', 'max:50'],
            'gender' => ['required', 'string', 'in:Laki Laki,Perempuan'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'phone_number' => ['required', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:100'],
            'education' => ['required', 'string', 'max:50'],
            'major' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            ...HcmJobApplicant::regionRules(),
            'kodepos' => ['nullable', 'digits:5'],
            ...HcmSocialMedia::rules(),
            'nik_ktp' => ['nullable', 'digits:16'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'shirt_size' => ['nullable', 'string', 'max:10'],
            'expected_salary' => ['nullable', 'numeric', 'min:0'],
            'available_start_date' => ['nullable', 'date'],
            'experience_summary' => ['nullable', 'string'],
            'skills' => ['nullable', 'string'],
            'resume_file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp', 'max:5120'], // Max 5MB
            'cover_letter_file' => ['required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp', 'max:5120'],
            'ktp_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'photo_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'], // Pasfoto resmi max 3MB
            'portfolio_url' => ['nullable', 'string', 'max:255'],
        ], [
            'cover_letter_file.required' => 'Surat lamaran kerja wajib diunggah.',
            'cover_letter_file.max' => 'Ukuran surat lamaran maksimal 5MB.',
            'cover_letter_file.mimes' => 'Format surat lamaran harus PDF, DOC, DOCX, atau foto (JPG/PNG).',
            'nik_ktp.digits' => 'NIK KTP harus 16 digit angka.',
            'kodepos.digits' => 'Kode pos harus 5 digit angka.',
        ], HcmSocialMedia::labels());

        $applicant = DB::transaction(function () use ($request, $job, $validated) {
            $applicant = HcmJobApplicant::create([
                'job_posting_id' => $job->id,
                'name' => $validated['name'],
                'nickname' => $validated['nickname'] ?? null,
                'gender' => $validated['gender'],
                'birth_place' => $validated['birth_place'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'phone_number' => $validated['phone_number'],
                'email' => $validated['email'] ?? null,
                'education' => $validated['education'],
                'major' => $validated['major'] ?? null,
                'address' => $validated['address'] ?? null,
                ...Arr::only($validated, [...array_keys(HcmJobApplicant::regionRules()), 'kodepos']),
                'social_media' => HcmSocialMedia::clean($validated['social_media'] ?? null),
                'nik_ktp' => $validated['nik_ktp'] ?? null,
                'marital_status' => $validated['marital_status'] ?? 'Belum Menikah',
                'shirt_size' => $validated['shirt_size'] ?? 'L',
                'expected_salary' => $validated['expected_salary'] ?? null,
                'available_start_date' => $validated['available_start_date'] ?? null,
                'experience_summary' => $validated['experience_summary'] ?? null,
                'skills' => $validated['skills'] ?? null,
                'portfolio_file_url' => $validated['portfolio_url'] ?? null,
                'status' => 'SUBMITTED',
            ]);

            // Berkas disimpan setelah kode pelamar ada, karena foldernya memakai kode itu.
            $store = fn (string $field, string $folder = HcmFileStorageService::FOLDER_RECRUITMENT) => $request->hasFile($field)
                ? HcmFileStorageService::uploadFile($request->file($field), $folder, $applicant)
                : null;
            $photo = $store('photo_file', HcmFileStorageService::FOLDER_APPLICANT_PHOTOS);
            $applicant->update([
                'cover_letter_url' => $store('cover_letter_file')['url'],
                'resume_file_url' => $store('resume_file')['url'] ?? null,
                'ktp_file_url' => $store('ktp_file')['url'] ?? null,
                'photo' => $photo['path'] ?? null,
                'photo_url' => $photo['url'] ?? null,
            ]);

            return $applicant;
        });

        return redirect()->back()->with('success', "Terima kasih, lamaran Anda telah berhasil dikirim dengan Kode Registrasi: {$applicant->applicant_code}. Tim HRD akan menghubungi Anda melalui WhatsApp / Email.");
    }
}
