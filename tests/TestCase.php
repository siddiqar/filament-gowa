<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Siddiqar\FilamentGowa\FilamentGowaServiceProvider;
use Siddiqar\FilamentGowa\Services\GowaDeviceService;
use Siddiqar\FilamentGowa\Tests\Fixtures\AdminPanelProvider;
use Siddiqar\FilamentGowa\Tests\Fixtures\AppPanelProvider;
use Siddiqar\FilamentGowa\Tests\Fixtures\FakeGowaContactSyncStore;
use Siddiqar\FilamentGowa\Tests\Fixtures\FakeGowaDeviceStore;
use Siddiqar\FilamentGowa\Tests\Fixtures\FakeGowaGateway;
use Siddiqar\FilamentGowa\Tests\Fixtures\FakeInboxStore;
use Siddiqar\FilamentGowa\Tests\Fixtures\TestUser;

abstract class TestCase extends Orchestra
{
    protected FakeGowaDeviceStore $store;

    protected FakeGowaContactSyncStore $contactSync;

    protected FakeGowaGateway $gateway;

    protected FakeInboxStore $inbox;

    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('test.gowa.manage', static fn (?Authenticatable $user): bool => $user !== null);

        $user = new TestUser;
        $user->forceFill([
            'id' => 1,
            'name' => 'GOWA Tester',
            'email' => 'gowa@example.test',
        ]);

        $this->actingAs($user);

        $this->store = new FakeGowaDeviceStore;
        $this->app->instance(FakeGowaDeviceStore::class, $this->store);

        $this->contactSync = new FakeGowaContactSyncStore;
        $this->app->instance(FakeGowaContactSyncStore::class, $this->contactSync);

        $this->gateway = new FakeGowaGateway;
        $this->app->instance(GowaDeviceService::class, $this->gateway);

        $this->inbox = new FakeInboxStore;
        $this->app->instance(FakeInboxStore::class, $this->inbox);

        Filament::setCurrentPanel('admin');
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ActionsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentGowaServiceProvider::class,
            AdminPanelProvider::class,
            AppPanelProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:Ft9UkK5wkCnUKZFKSE7iZFMDUHUPd4w0FM31yzEjyqw=');
        $app['config']->set('auth.providers.users.model', TestUser::class);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');

        $app['config']->set('filament-gowa.connection.base_url', 'https://gowa.test');
        $app['config']->set('filament-gowa.connection.username', 'test-user');
        $app['config']->set('filament-gowa.connection.password', 'secret');
        $app['config']->set('filament-gowa.connection.timeout', 15);
        $app['config']->set('filament-gowa.pairing.qr_ttl_seconds', 30);
        $app['config']->set('filament-gowa.webhook.events', ['message', 'message.ack']);

        $app['config']->set('filament-gowa.platform.device_id', 'platform-assistant');
        $app['config']->set('filament-gowa.platform.webhook_secret', 'platform-webhook-secret');
        $app['config']->set('filament-gowa.platform.webhook_path', 'webhooks/gowa/platform');
    }
}
