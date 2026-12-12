<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * The outcome of importing selected contact rows.
 */
final readonly class GowaContactImportResult
{
    /**
     * @param  array<string, array{id: string, name: string, url: string|null}>  $created
     */
    public function __construct(
        public int $imported,
        public int $skipped,
        public int $failed,
        public array $created = [],
    ) {}
}
