<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Siddiqar\FilamentGowa\FilamentGowaPlugin;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->plugins([
                FilamentGowaPlugin::make()->platformScope(
                    permission: 'test.gowa.manage',
                ),
            ]);
    }
}
