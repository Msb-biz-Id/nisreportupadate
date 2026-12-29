<?php

namespace App\Support;

/** Media sosial karyawan & pelamar. Daftarnya sama dengan resources/js/lib/socialMedia.js. */
class HcmSocialMedia
{
    public const PLATFORMS = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'x' => 'X (Twitter)',
        'threads' => 'Threads',
        'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn',
        'telegram' => 'Telegram',
    ];

    public static function rules(): array
    {
        return [
            'social_media' => ['nullable', 'array:' . implode(',', array_keys(self::PLATFORMS))],
            'social_media.*' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** Nama kolom untuk pesan error. */
    public static function labels(): array
    {
        return array_combine(array_map(fn ($key) => "social_media.{$key}", array_keys(self::PLATFORMS)), self::PLATFORMS);
    }

    /** Buang yang kosong dan tanda @ di depan; null bila tidak ada satu pun. */
    public static function clean(?array $accounts): ?array
    {
        $accounts = array_filter(array_map(fn ($value) => ltrim(trim((string) $value), '@'), $accounts ?? []), 'filled');

        return $accounts ?: null;
    }

    /** @return list<array{0: string, 1: string}> hanya akun yang terisi */
    public static function details(?array $accounts): array
    {
        return array_values(array_map(
            fn ($key) => [self::PLATFORMS[$key], $accounts[$key]],
            array_filter(array_keys(self::PLATFORMS), fn ($key) => filled($accounts[$key] ?? null)),
        ));
    }
}
