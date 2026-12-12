<?php

declare(strict_types=1);

use Siddiqar\FilamentGowa\FilamentGowaServiceProvider;

it('boots the package service provider', function (): void {
    expect(app()->getProvider(FilamentGowaServiceProvider::class))->not->toBeNull();
});
