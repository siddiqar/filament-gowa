<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * The reviewed contact list returned by a host application's sync store.
 */
final readonly class GowaContactSyncPreview
{
    /**
     * @param  list<GowaContactSyncRow>  $rows
     */
    public function __construct(
        public array $rows,
        public GowaContactSyncSummary $summary,
    ) {}
}
