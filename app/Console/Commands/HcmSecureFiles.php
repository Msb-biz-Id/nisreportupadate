<?php

namespace App\Console\Commands;

use App\Services\HcmFileStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class HcmSecureFiles extends Command
{
    protected $signature = 'hcm:amankan-berkas';

    protected $description = 'Pindahkan KTP, kontrak, surat dokter, dan berkas pribadi HCM dari folder publik ke folder privat';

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

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
