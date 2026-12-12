<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Foundation\Auth\User;

final class TestUser extends User implements FilamentUser, HasName
{
    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getFilamentName(): string
    {
        return (string) $this->getAttribute('name');
    }
}
