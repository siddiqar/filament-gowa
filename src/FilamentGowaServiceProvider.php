<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentGowaServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-gowa';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile('filament-gowa')
            ->hasViews();
    }

    public function packageBooted(): void
    {
        FilamentAsset::register(
            [
                Css::make('filament-gowa', __DIR__.'/../resources/css/filament-gowa.css'),
            ],
            'siddiqar/filament-gowa',
        );
    }
}
