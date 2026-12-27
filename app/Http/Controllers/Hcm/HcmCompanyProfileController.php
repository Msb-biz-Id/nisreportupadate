<?php

namespace App\Http\Controllers\Hcm;

use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmCompanyProfile;
use App\Models\Hcm\HcmMasterOption;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Data lengkap CV/PT dari master "Entitas Legal" (dipakai kop, penandatangan, dan nomor surat).
 */
class HcmCompanyProfileController extends Controller
{
    private const CATEGORY_CODES = ['entitas_cv', 'legal_entity', 'legal_entities'];

    public static function props(): array
    {
        $profiles = HcmCompanyProfile::get()->keyBy('master_option_id');

        return HcmMasterOption::whereHas('category', fn ($q) => $q->whereIn('code', self::CATEGORY_CODES))
            ->where('is_active', true)->orderBy('order_index')->orderBy('name')->get()
            ->map(function ($option) use ($profiles) {
                $profile = $profiles->get($option->id);
                $data = ['uuid' => $option->uuid, 'name' => $option->name, 'default_code' => HcmCompanyProfile::defaultCode($option->name)];
                foreach (HcmCompanyProfile::FIELDS as $field) {
                    $data[$field] = $profile?->{$field};
                }
                foreach (HcmCompanyProfile::IMAGES as $image) {
                    $data["{$image}_url"] = $profile?->{$image} ? '/storage/' . $profile->{$image} : null;
                }

                return $data;
            })->all();
    }

    public function update(Request $request, HcmMasterOption $option): RedirectResponse
    {
        Gate::authorize('hcm.manage-settings');
        abort_unless(in_array($option->category?->code, self::CATEGORY_CODES, true), 404);
        $profile = HcmCompanyProfile::firstOrNew(['master_option_id' => $option->id]);
        $request->merge(['short_code' => mb_strtoupper(trim((string) $request->input('short_code'))) ?: HcmCompanyProfile::defaultCode($option->name)]);

        $data = $request->validate([
            'short_code' => ['required', 'string', 'max:15', 'regex:/^[A-Z0-9.-]+$/', Rule::unique('hcm_company_profiles', 'short_code')->ignore($profile->id)],
            'business_type' => ['nullable', 'string', 'max:150'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'max:200'],
            'socials' => ['nullable', 'string', 'max:200'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nib' => ['nullable', 'string', 'max:40'],
            'license_text' => ['nullable', 'string', 'max:255'],
            'signer_name' => ['nullable', 'string', 'max:150'],
            'signer_role' => ['nullable', 'string', 'max:150'],
            'signer_nik' => ['nullable', 'string', 'max:50'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:3072'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'stamp' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_signature' => ['nullable', 'boolean'],
            'remove_stamp' => ['nullable', 'boolean'],
        ], ['short_code.unique' => 'Singkatan ini sudah dipakai CV/PT lain.', 'short_code.regex' => 'Singkatan hanya boleh huruf, angka, titik, dan tanda hubung.']);

        // Singkatan otomatis CV lain yang belum disimpan juga tidak boleh sama: nomor surat bisa kembar.
        foreach (self::props() as $other) {
            if ($other['uuid'] !== $option->uuid && ($other['short_code'] ?: $other['default_code']) === $data['short_code']) {
                throw ValidationException::withMessages(['short_code' => "Singkatan ini sama dengan {$other['name']}. Gunakan yang lain."]);
            }
        }

        $profile->fill(array_intersect_key($data, array_flip(HcmCompanyProfile::FIELDS)));
        foreach (HcmCompanyProfile::IMAGES as $image) {
            // Berkas lama sengaja tidak dihapus: surat yang sudah terbit masih memakainya.
            if ($request->hasFile($image)) {
                $profile->{$image} = $request->file($image)->store('hcm/perusahaan', 'public');
            } elseif ($request->boolean("remove_{$image}")) {
                $profile->{$image} = null;
            }
        }
        $profile->save();
        ActivityLogger::log('update', 'hcm', $profile, "Memperbarui data perusahaan {$option->name}");

        return back()->with('success', "Data {$option->name} tersimpan. Kop surat berikutnya memakai data ini.");
    }
}
