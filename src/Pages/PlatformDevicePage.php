<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Pages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Platform scope: the single platform WhatsApp device read from configuration.
 */
final class PlatformDevicePage extends GowaDevicePage
{
    protected static bool $isPlatformScope = true;

    protected static ?string $slug = 'whatsapp-assistant';

    protected static ?string $title = 'Nomor Asisten WhatsApp';

    protected static ?string $navigationLabel = 'Nomor Asisten WhatsApp';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    public function emptyStateTitle(): string
    {
        return 'Nomor Asisten Platform belum dikonfigurasi';
    }

    public function emptyStateDescription(): string
    {
        return 'Konfigurasikan ID perangkat dan rahasia webhook pada pengaturan WhatsApp platform agar nomor asisten dapat dikelola dari panel ini.';
    }
}
