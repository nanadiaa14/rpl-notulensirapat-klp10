<?php

namespace App\Support;

/**
 * Membedakan error AI yang layak dicoba ulang (server sibuk, kuota, jaringan)
 * dari error permanen (konfigurasi atau audio bermasalah) yang percuma diulang.
 */
class AiErrorClassifier
{
    private const PERMANENT = [
        'belum dikonfigurasi',
        'belum diunggah',
        'tidak dapat dibaca',
        'api key not valid',
        'api_key_invalid',
        'permission_denied',
        'permission denied',
        'unsupported',
        'tidak didukung',
        'terpotong karena melebihi batas',
        'diblokir oleh gemini',
    ];

    public static function isPermanent(string $message): bool
    {
        $message = strtolower($message);

        foreach (self::PERMANENT as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function isTransient(string $message): bool
    {
        return ! self::isPermanent($message);
    }
}