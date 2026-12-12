<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Exceptions;

use RuntimeException;

final class GowaDeviceConflictException extends RuntimeException
{
    public static function platformDeviceId(): self
    {
        return new self('Nomor ini sudah dipakai nomor asisten platform. Gunakan nomor WhatsApp yang berbeda.');
    }

    public static function secondActiveNumber(): self
    {
        return new self('Akun sudah memiliki satu nomor WhatsApp aktif. Putuskan nomor lama terlebih dahulu.');
    }
}
