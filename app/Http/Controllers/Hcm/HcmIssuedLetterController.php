<?php

namespace App\Http\Controllers\Hcm;

use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmIssuedLetter;
use App\Models\Hcm\HcmLetterTemplate;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\HcmLetterNumberService;
use App\Services\HcmLetterService;
use App\Support\HcmAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Surat karyawan: daftar surat terbit, pratinjau, penerbitan, dan pembatalan.
 */
class HcmIssuedLetterController extends Controller
{
    public function __construct(private HcmLetterService $letters) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeLetters($request->user());

        $search = (string) $request->query('search', '');
        $term = addcslashes($search, '%_\\');
        $code = (string) $request->query('code', 'all');
        $canManage = Gate::allows('hcm.manage-settings');

        $letters = HcmIssuedLetter::with(['creator:id,name', 'employee:id,employee_code'])
            ->when(! HcmAccess::canView($request->user(), 'compensation'), fn ($q) => $q->where('contains_salary', false))
            ->when($code !== 'all', fn ($q) => $q->where('template_code', $code))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%{$term}%")
                ->orWhere('employee_name', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%")))
            ->orderByDesc('letter_date')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return Inertia::render('Hcm/IssuedLetters/Index', [
            'letters' => $letters,
            'filters' => ['search' => $search, 'code' => $code],
            'templates' => self::templatesFor($request->user()),
            'employees' => HcmEmployee::regular()->orderBy('name')->get(['id', 'name', 'employee_code', 'is_active'])
                ->each->setAppends([]),
            'canManageTemplates' => $canManage,
            // Pengaturan template & nomor hanya dikirim ke pengelola.
            'settings' => $canManage ? HcmLetterTemplateController::settingsProps() : null,
        ]);
    }

    /**
     * Data awal dialog "Buat Surat" untuk satu karyawan.
     */
    public function options(Request $request, HcmEmployee $employee): JsonResponse
    {
        $this->authorizeLetters($request->user());

        return response()->json([
            'employee' => ['name' => $employee->name, 'code' => $employee->employee_code, 'is_active' => $employee->is_active, 'exit_date' => $employee->offboarding?->exit_date?->toDateString()],
            'templates' => self::templatesFor($request->user()),
            'contracts' => $employee->contracts()->get(['id', 'uuid', 'contract_number', 'start_date', 'end_date'])->each->setAppends([]),
        ]);
    }

    public function preview(Request $request): Response
    {
        [$template, $employee, $inputs, $date, $contract] = $this->resolve($request);
        $letter = $this->letters->compose($template, $employee, $inputs, $date, $contract);

        if ($request->expectsJson()) {
            return response()->json(['number' => $letter['number'], 'title' => $letter['title'], 'missing' => $letter['missing'], 'warnings' => $letter['warnings']]);
        }

        return $this->letters->pdf($letter, $template, $employee, $date)->stream('Pratinjau.pdf');
    }

    public function store(Request $request): RedirectResponse
    {
        [$template, $employee, $inputs, $date, $contract] = $this->resolve($request);
        $letter = $this->letters->issue($template, $employee, $inputs, $date, $contract);

        return back()->with('success', "{$letter->template_name} No. {$letter->number} berhasil diterbitkan dan dicatat di Buku Agenda.");
    }

    public function pdf(Request $request, HcmIssuedLetter $letter): Response
    {
        $this->authorizeLetters($request->user());
        abort_if($letter->contains_salary && ! HcmAccess::canView($request->user(), 'compensation'), 403);

        ActivityLogger::log('export', 'hcm', $letter, "Membuka PDF surat No. {$letter->number}");
        $pdf = $this->letters->pdf($letter);
        $filename = Str::slug("{$letter->template_name} {$letter->employee_name} {$letter->number}") . '.pdf';

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function void(Request $request, HcmIssuedLetter $letter): RedirectResponse
    {
        $this->authorizeLetters($request->user());
        abort_if($letter->contains_salary && ! HcmAccess::canView($request->user(), 'compensation'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Alasan pembatalan wajib diisi.']);
        if ($letter->status === 'VOID') {
            return back()->with('error', 'Surat ini sudah dibatalkan.');
        }
        $this->letters->void($letter, $data['reason']);

        return back()->with('success', "Surat No. {$letter->number} dibatalkan. Nomornya tidak dipakai ulang.");
    }

    /**
     * Halaman publik dari QR: hanya menampilkan data minimum untuk memeriksa keaslian.
     */
    public function verify(string $uuid): View
    {
        return view('hcm.letter-verify', ['letter' => HcmIssuedLetter::where('uuid', $uuid)->firstOrFail()]);
    }

    private function resolve(Request $request): array
    {
        $this->authorizeLetters($request->user());
        $data = $request->validate([
            'template' => ['required', 'uuid'],
            'employee' => ['required', 'string'],
            'letter_date' => ['required', 'date', 'after:2000-01-01', 'before:2100-01-01'],
            'contract_id' => ['nullable', 'uuid'],
            'inputs' => ['nullable', 'array'],
        ]);

        $template = HcmLetterTemplate::where('uuid', $data['template'])->where('is_active', true)->firstOrFail();
        self::authorizeTemplate($request->user(), $template);
        $employee = HcmEmployee::where('employee_code', $data['employee'])->firstOrFail();
        $contract = ! empty($data['contract_id']) ? $employee->contracts()->where('uuid', $data['contract_id'])->first() : null;

        $rules = $names = [];
        foreach ($template->fields ?? [] as $field) {
            $rules["inputs.{$field['key']}"] = [
                ! empty($field['required']) ? 'required' : 'nullable',
                ...match ($field['type']) {
                    'date' => ['date'],
                    'money' => ['numeric', 'min:0', 'max:9999999999999'],
                    'select' => ['string', \Illuminate\Validation\Rule::in($field['options'] ?? [])],
                    default => ['string', 'max:3000'],
                },
            ];
            $names["inputs.{$field['key']}"] = $field['label'];
        }
        $request->validate($rules, ['required' => ':attribute wajib diisi.', 'date' => ':attribute bukan tanggal yang valid.', 'in' => ':attribute tidak ada di pilihan.'], $names);

        return [$template, $employee, $request->input('inputs', []) ?? [], Carbon::parse($data['letter_date'])->startOfDay(), $contract];
    }

    private function authorizeLetters(User $user): void
    {
        abort_unless($user->canAny(['hcm.manage-documents', 'hcm.manage-employees']), 403);
    }

    private static function authorizeTemplate(User $user, HcmLetterTemplate $template): void
    {
        abort_unless(self::allowed($user, $template), 403);
    }

    private static function allowed(User $user, HcmLetterTemplate $template): bool
    {
        return (! $template->uses_contract || $user->can('hcm.manage-contracts'))
            && (! $template->usesSalary() || HcmAccess::canView($user, 'compensation'));
    }

    private static function templatesFor(User $user): array
    {
        return HcmLetterTemplate::where('is_active', true)->orderBy('order_index')->orderBy('name')->get()
            ->filter(fn ($t) => self::allowed($user, $t))
            ->map(fn ($t) => $t->only(['uuid', 'code', 'name', 'fields', 'employee_condition', 'uses_contract']))
            ->values()->all();
    }
}
