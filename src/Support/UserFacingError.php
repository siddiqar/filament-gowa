<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Support;

use Filament\Notifications\Notification;
use Throwable;

/**
 * Presents WhatsApp channel failures without leaking provider internals.
 */
final class UserFacingError
{
    public const string TITLE = 'Terjadi gangguan pada layanan WhatsApp';

    public static function supportContact(): string
    {
        $configured = config('filament-gowa.support_contact');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return 'administrator';
    }

    public static function body(): string
    {
        return 'Silakan coba lagi. Jika masalah berlanjut, hubungi '.self::supportContact().'.';
    }

    public static function notify(Throwable $exception, string $title = self::TITLE): void
    {
        report($exception);

        self::notifyMessage($title);
    }

    public static function notifyMessage(string $title): void
    {
        Notification::make()
            ->danger()
            ->title($title)
            ->body(self::body())
            ->send();
    }

    public static function message(Throwable $exception): string
    {
        report($exception);

        return self::TITLE.'. '.self::body();
    }
}
