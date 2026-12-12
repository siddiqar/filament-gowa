<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The review state of one WhatsApp contact before it is imported.
 *
 * `conflict` and `archived` never import automatically: they need a human to
 * inspect the existing directory rows, so a sync cannot silently create a
 * second profile for the same number.
 */
enum GowaContactSyncStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Existing = 'existing';
    case Conflict = 'conflict';
    case Archived = 'archived';
    case Invalid = 'invalid';

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Existing => 'gray',
            self::Conflict, self::Archived => 'warning',
            self::Invalid => 'danger',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Existing => 'Sudah terdaftar',
            self::Conflict => 'Perlu tinjauan',
            self::Archived => 'Pernah dihapus',
            self::Invalid => 'Tidak valid',
        };
    }

    public function isImportable(): bool
    {
        return $this === self::New;
    }
}
