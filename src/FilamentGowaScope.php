<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa;

use BackedEnum;
use Closure;
use Illuminate\Support\Facades\Gate;
use Siddiqar\FilamentGowa\Contracts\GowaContactSyncStore;

final readonly class FilamentGowaScope
{
    /**
     * @param  class-string  $page
     * @param  class-string|null  $store
     * @param  class-string<GowaContactSyncStore>|null  $contactSyncStore
     */
    public function __construct(
        public string $page,
        public ?string $store = null,
        public string|BackedEnum|Closure|null $permission = null,
        public ?Closure $feature = null,
        public bool $allowReplace = true,
        public ?string $contactSyncStore = null,
        public ?Closure $canViewContactSync = null,
        public ?Closure $canImportContacts = null,
        public ?string $searchPlaceholder = null,
        public ?string $composerHint = null,
    ) {}

    public function canAccess(): bool
    {
        $authorized = match (true) {
            $this->permission instanceof Closure => (bool) ($this->permission)(),
            $this->permission instanceof BackedEnum,
            is_string($this->permission) && $this->permission !== '' => Gate::allows($this->permission),
            default => true,
        };

        if (! $authorized) {
            return false;
        }

        return ! ($this->feature instanceof Closure) || (bool) ($this->feature)();
    }
}
