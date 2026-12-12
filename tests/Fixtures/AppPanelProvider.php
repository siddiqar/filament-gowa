<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Siddiqar\FilamentGowa\FilamentGowaPlugin;
use Siddiqar\FilamentGowa\Pages\InboxPage;

final class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('app')
            ->plugins([
                FilamentGowaPlugin::make()
                    ->tenantScope(
                        store: FakeGowaDeviceStore::class,
                        permission: 'test.gowa.manage',
                        contactSyncStore: FakeGowaContactSyncStore::class,
                    )
                    ->inbox(
                        store: FakeInboxStore::class,
                        page: InboxPage::class,
                        permission: 'test.gowa.manage',
                    ),
            ]);
    }
}
