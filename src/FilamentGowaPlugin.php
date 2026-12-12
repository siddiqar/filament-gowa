<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa;

use BackedEnum;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Siddiqar\FilamentGowa\Contracts\GowaContactSyncStore;
use Siddiqar\FilamentGowa\Pages\GowaDevicePage;
use Siddiqar\FilamentGowa\Pages\InboxPage;
use Siddiqar\FilamentGowa\Pages\PlatformDevicePage;

final class FilamentGowaPlugin implements Plugin
{
    public const string ID = 'filament-gowa';

    private ?FilamentGowaScope $platform = null;

    private ?FilamentGowaScope $tenant = null;

    private ?FilamentGowaScope $inbox = null;

    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return self::ID;
    }

    /**
     * @param  class-string  $page
     */
    public function platformScope(
        string $page = PlatformDevicePage::class,
        string|BackedEnum|Closure|null $permission = null,
        ?Closure $feature = null,
        ?string $store = null,
        bool $allowReplace = false,
    ): static {
        $this->platform = new FilamentGowaScope(
            page: $page,
            store: $store,
            permission: $permission,
            feature: $feature,
            allowReplace: $allowReplace,
        );

        return $this;
    }

    /**
     * @param  class-string  $store
     * @param  class-string  $page
     * @param  class-string<GowaContactSyncStore>|null  $contactSyncStore
     */
    public function device(
        string $store,
        string $page = GowaDevicePage::class,
        string|BackedEnum|Closure|null $permission = null,
        ?Closure $feature = null,
        bool $allowReplace = true,
        ?string $contactSyncStore = null,
        ?Closure $canViewContactSync = null,
        ?Closure $canImportContacts = null,
    ): static {
        $this->tenant = new FilamentGowaScope(
            page: $page,
            store: $store,
            permission: $permission,
            feature: $feature,
            allowReplace: $allowReplace,
            contactSyncStore: $contactSyncStore,
            canViewContactSync: $canViewContactSync,
            canImportContacts: $canImportContacts,
        );

        return $this;
    }

    /**
     * @param  class-string  $store
     * @param  class-string  $page
     * @param  class-string<GowaContactSyncStore>|null  $contactSyncStore
     */
    public function tenantScope(
        string $store,
        string $page = GowaDevicePage::class,
        string|BackedEnum|Closure|null $permission = null,
        ?Closure $feature = null,
        ?string $contactSyncStore = null,
        ?Closure $canViewContactSync = null,
        ?Closure $canImportContacts = null,
    ): static {
        return $this->device(
            store: $store,
            page: $page,
            permission: $permission,
            feature: $feature,
            allowReplace: true,
            contactSyncStore: $contactSyncStore,
            canViewContactSync: $canViewContactSync,
            canImportContacts: $canImportContacts,
        );
    }

    /**
     * @param  class-string  $store
     * @param  class-string  $page
     */
    public function inbox(
        string $store,
        string $page = InboxPage::class,
        string|BackedEnum|Closure|null $permission = null,
        ?Closure $feature = null,
        ?string $searchPlaceholder = null,
        ?string $composerHint = null,
    ): static {
        $this->inbox = new FilamentGowaScope(
            page: $page,
            store: $store,
            permission: $permission,
            feature: $feature,
            searchPlaceholder: $searchPlaceholder,
            composerHint: $composerHint,
        );

        return $this;
    }

    public function register(Panel $panel): void
    {
        $pages = array_values(array_unique(array_map(
            static fn (FilamentGowaScope $scope): string => $scope->page,
            array_filter([$this->platform, $this->tenant, $this->inbox]),
        )));

        if ($pages !== []) {
            $panel->pages($pages);
        }
    }

    public function boot(Panel $panel): void {}

    public function platformScopeConfig(): ?FilamentGowaScope
    {
        return $this->platform;
    }

    public function tenantScopeConfig(): ?FilamentGowaScope
    {
        return $this->tenant;
    }

    public function inboxScope(): ?FilamentGowaScope
    {
        return $this->inbox;
    }
}
