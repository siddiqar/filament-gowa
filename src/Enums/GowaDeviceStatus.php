<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Enums;

enum GowaDeviceStatus: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Terhubung',
            self::Disconnected => 'Terputus',
            self::Error => 'Bermasalah',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Connected => 'success',
            self::Disconnected => 'danger',
            self::Error => 'danger',
        };
    }
}
