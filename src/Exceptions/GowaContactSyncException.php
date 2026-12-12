<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Exceptions;

use RuntimeException;
use Siddiqar\FilamentGowa\Support\UserFacingError;

/**
 * A safe, user-facing failure while reading or importing WhatsApp contacts.
 *
 * Provider messages are logged by the caller and never rethrown to the
 * browser, because they can contain device ids or connection details.
 */
final class GowaContactSyncException extends RuntimeException
{
    public static function missingAccount(): self
    {
        return new self(
            'Belum ada nomor WhatsApp resmi yang aktif. Hubungkan nomor terlebih dahulu di halaman Nomor WhatsApp.',
        );
    }

    public static function notConnected(): self
    {
        return new self(
            'Nomor WhatsApp belum terhubung. Pindai QR atau tautkan ulang perangkat terlebih dahulu.',
        );
    }

    public static function fetchFailed(): self
    {
        return new self(
            'Daftar kontak WhatsApp tidak dapat diambil. Coba lagi; jika masalah berlanjut, hubungi '.UserFacingError::supportContact().'.',
        );
    }
}
