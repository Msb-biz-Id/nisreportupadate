<?php

namespace App\Http\Controllers\Hcm;

use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmLetterTemplate;
use App\Models\Settings\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\HcmLetterNumberService as Numbers;
use App\Services\HcmLetterService;
use App\Support\HcmLetterDefaults;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan template surat & format nomor.
 */
class HcmLetterTemplateController extends Controller
{
    public static function settingsProps(): array
    {
        $templates = HcmLetterTemplate::orderBy('order_index')->orderBy('name')->get();
        $companies = HcmLetterService::companies();
        $service = app(Numbers::class);

        return [
            'templates' => $templates->map(fn ($t) => [...$t->toArray(), 'has_default' => HcmLetterDefaults::find($t->code) !== null]),
            'variables' => HcmLetterService::VARIABLES,
            'numbering' => Numbers::settings(),
            'tokens' => Numbers::TOKENS,
            'companies' => $companies,
            'counters' => $templates->mapWithKeys(fn ($t) => [$t->uuid => collect($companies)
                ->mapWithKeys(fn ($c) => [$c['code'] => $service->lastNumber($t, $c['code'], now())])]),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        $template = HcmLetterTemplate::create([...$this->validated($request), 'order_index' => (int) HcmLetterTemplate::max('order_index') + 1]);
        ActivityLogger::log('create', 'hcm', $template, "Menambah template surat: {$template->name}");

        return back()->with('success', "Template {$template->name} berhasil ditambahkan.");
    }

    public function update(Request $request, HcmLetterTemplate $template): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        $template->update($this->validated($request, $template));
        ActivityLogger::log('update', 'hcm', $template, "Mengubah template surat: {$template->name}");

        return back()->with('success', "Template {$template->name} tersimpan. Surat yang sudah terbit tidak berubah.");
    }

    public function reset(HcmLetterTemplate $template): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        $default = HcmLetterDefaults::find($template->code);
        abort_unless($default, 404);
        $template->update(['title' => $default['title'], 'body' => $default['body'], 'fields' => $default['fields']]);
        ActivityLogger::log('update', 'hcm', $template, "Mengembalikan template surat ke isi bawaan: {$template->name}");

        return back()->with('success', "Isi {$template->name} dikembalikan ke bawaan.");
    }

    public function destroy(HcmLetterTemplate $template): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        if ($template->letters()->exists()) {
            return back()->with('error', 'Template sudah pernah dipakai. Nonaktifkan saja agar tidak muncul di pilihan.');
        }
        $name = $template->name;
        $template->delete();
        ActivityLogger::log('delete', 'hcm', null, "Menghapus template surat: {$name}");

        return back()->with('success', "Template {$name} dihapus.");
    }

    public function updateNumbering(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        $data = $request->validate([
            'format' => ['required', 'string', 'max:100'],
            'digits' => ['required', 'integer', 'between:1,6'],
            'reset' => ['required', 'in:year,month,never'],
            'scope' => ['required', 'in:all,template,company,template_company'],
            'division_code' => ['required', 'string', 'max:15', 'regex:/^[A-Za-z0-9.-]+$/'],
        ]);
        if ($error = Numbers::formatError($data['format'], $data['reset'], $data['scope'])) {
            throw ValidationException::withMessages(['format' => $error]);
        }
        foreach (HcmLetterTemplate::whereNotNull('number_format')->get() as $template) {
            if ($error = Numbers::formatError($template->number_format, $data['reset'], $data['scope'])) {
                throw ValidationException::withMessages(['format' => "Format khusus pada template {$template->name} tidak cocok: {$error}"]);
            }
        }
        foreach ($data as $key => $value) {
            SystemSetting::set('hcm_letter_number', $key, (string) $value, false, 'Pengaturan nomor surat HCM');
        }
        ActivityLogger::log('update', 'hcm', null, "Mengubah format nomor surat menjadi {$data['format']}");

        return back()->with('success', 'Pengaturan nomor surat tersimpan. Surat yang sudah terbit tidak berubah.');
    }

    public function updateCounter(Request $request, HcmLetterTemplate $template, Numbers $numbers): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        $data = $request->validate([
            'company' => ['required', 'string', Rule::in(array_column(HcmLetterService::companies(), 'code'))],
            'last_number' => ['required', 'integer', 'between:0,999999'],
        ]);
        $numbers->setLastNumber($template, $data['company'], now(), $data['last_number']);
        ActivityLogger::log('update', 'hcm', $template, "Mengatur nomor terakhir {$template->code} {$data['company']} ke {$data['last_number']}");

        return back()->with('success', 'Nomor terakhir diperbarui. Surat berikutnya melanjutkan dari angka itu.');
    }

    private function validated(Request $request, ?HcmLetterTemplate $template = null): array
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:15', 'regex:/^[A-Z0-9.-]+$/', Rule::unique('hcm_letter_templates', 'code')->ignore($template?->id)],
            'name' => ['required', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:200000'],
            'agenda_type' => ['required', 'in:SURAT_KELUAR,INTERNAL_MEMO,SK_DIREKSI'],
            'employee_condition' => ['required', 'in:any,active,resigned'],
            'signature_layout' => ['required', 'in:company,both'],
            'uses_contract' => ['required', 'boolean'],
            'number_format' => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'fields' => ['nullable', 'array', 'max:20'],
            'fields.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', 'in:text,textarea,date,money,select'],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.options' => ['nullable', 'array', 'max:30'],
            'fields.*.options.*' => ['string', 'max:100'],
        ], [
            'code.unique' => 'Kode ini sudah dipakai template lain.',
            'code.regex' => 'Kode hanya boleh huruf, angka, titik, dan tanda hubung.',
            'fields.*.key.distinct' => 'Ada dua isian dengan nama kode yang sama.',
        ]);

        // Kode & kontrak dikunci setelah dipakai agar urutan nomor tidak terputus.
        if ($template && $template->letters()->exists() && $template->code !== $data['code']) {
            throw ValidationException::withMessages(['code' => 'Kode tidak bisa diubah karena surat dengan kode ini sudah terbit.']);
        }

        $reserved = HcmLetterService::variableLabels();
        $fields = [];
        foreach ($data['fields'] ?? [] as $i => $field) {
            if (isset($reserved[$field['key']])) {
                throw ValidationException::withMessages(["fields.{$i}.key" => "Kode {$field['key']} sudah dipakai isian otomatis."]);
            }
            $options = array_values(array_filter(array_map('trim', $field['options'] ?? [])));
            if ($field['type'] === 'select' && ! $options) {
                throw ValidationException::withMessages(["fields.{$i}.options" => "Isi pilihan untuk {$field['label']}."]);
            }
            $fields[] = ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'required' => (bool) ($field['required'] ?? false)]
                + ($field['type'] === 'select' ? ['options' => $options] : []);
        }
        $data['fields'] = $fields;
        $data['body'] = HtmlSanitizer::clean($data['body']);

        preg_match_all('/\{\{\s*(\w+)\s*\}\}/', $data['title'] . ' ' . $data['body'], $m);
        if ($unknown = array_diff($m[1], array_keys($reserved), array_column($fields, 'key'))) {
            throw ValidationException::withMessages(['body' => 'Isian {{' . implode('}}, {{', array_unique($unknown)) . '}} tidak dikenal. Pilih dari daftar isian atau tambahkan sebagai pertanyaan.']);
        }
        if (! empty($data['number_format'])) {
            $settings = Numbers::settings();
            if ($error = Numbers::formatError($data['number_format'], $settings['reset'], $settings['scope'])) {
                throw ValidationException::withMessages(['number_format' => $error]);
            }
        }

        return $data;
    }
}
