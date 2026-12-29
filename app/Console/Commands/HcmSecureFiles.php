<?php

namespace App\Console\Commands;

use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmJobApplicant;
use App\Models\Hcm\HcmLeaveRequest;
use App\Models\Hcm\HcmOfficeExitPermit;
use App\Services\HcmFileStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class HcmSecureFiles extends Command
{
    protected $signature = 'hcm:amankan-berkas';

    protected $description = 'Pindahkan KTP, kontrak, surat dokter, dan berkas pribadi HCM ke folder privat dan ke folder masing-masing karyawan/pelamar';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $moved = 0;
        $failed = 0;

        foreach ($public->allFiles('hcm') as $path) {
            if (! HcmFileStorageService::requiredAbilities($path)) {
                continue;
            }
            // Hapus dari folder publik hanya setelah salinannya terbukti utuh.
            if (! $private->exists($path)) {
                $stream = $public->readStream($path);
                $private->writeStream($path, $stream);
                is_resource($stream) && fclose($stream); // Windows menolak hapus selama berkas masih terbuka
            }
            $copied = $private->exists($path) && $private->size($path) === $public->size($path);
            if ($copied && $public->delete($path)) {
                $moved++;
            } else {
                $failed++;
                $this->error("Gagal memindahkan: {$path}");
            }
        }

        $this->info("{$moved} berkas pribadi dipindahkan ke folder privat. Tautan lama tetap berlaku.");

        $failed += $this->isolateOwners();

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Berkas lama di folder yang hanya memakai nama dipindahkan ke folder ber-ID, tautannya ikut diperbarui. */
    private function isolateOwners(): int
    {
        $sources = [
            [HcmEmployee::class, ['photo', 'photo_url']],
            [HcmJobApplicant::class, ['photo', 'photo_url', 'cover_letter_url', 'resume_file_url', 'ktp_file_url']],
            [HcmContract::class, ['file_contract_url']],
            [HcmLeaveRequest::class, ['attachment_url']],
            [HcmAttendance::class, ['attachment_url']],
            [HcmOfficeExitPermit::class, ['attachment_url']],
        ];
        $old = [];
        $moved = $failed = 0;

        foreach ($sources as [$model, $columns]) {
            $rows = $model::query()->whereAny($columns, 'like', '%hcm/%')->lazyById();
            foreach ($rows as $row) {
                $owner = $row instanceof HcmEmployee || $row instanceof HcmJobApplicant ? $row : $row->employee;
                foreach ($columns as $column) {
                    $path = preg_replace('#^/storage/#', '', (string) $row->getRawOriginal($column));
                    if (! $owner || ! preg_match('#^hcm/(?:karyawan|rekrutmen)/[^/]+/([^/]+/[^/]+)$#', $path, $m)) {
                        continue;
                    }
                    $target = HcmFileStorageService::ownerFolder($owner) . '/' . $m[1];
                    $disk = HcmFileStorageService::diskFor($path);
                    if ($target === $path || ! $disk) {
                        continue;
                    }
                    $storage = Storage::disk($disk);
                    $storage->exists($target) || $storage->copy($path, $target);
                    if (! $storage->exists($target) || $storage->size($target) !== $storage->size($path)) {
                        $failed++;
                        $this->error("Gagal memindahkan: {$path}");

                        continue;
                    }
                    $model::whereKey($row->getKey())->toBase()->update([$column => str_replace($path, $target, (string) $row->getRawOriginal($column))]);
                    $old[$path] = $disk;
                }
            }
        }

        // Berkas lama dihapus hanya bila sudah tidak dipakai data mana pun.
        foreach ($old as $path => $disk) {
            $used = collect($sources)->contains(fn ($s) => collect($s[1])->contains(fn ($c) => $s[0]::whereIn($c, [$path, "/storage/{$path}"])->exists()));
            if (! $used && Storage::disk($disk)->delete($path)) {
                $moved++;
            }
        }
        $this->info("{$moved} berkas dipindahkan ke folder karyawan/pelamar masing-masing.");

        return $failed;
    }
}
