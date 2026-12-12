<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;

/**
 * Counts shown by the tabs and the import confirmation.
 */
final readonly class GowaContactSyncSummary
{
    public function __construct(
        public int $total,
        public int $new,
        public int $existing,
        public int $conflict,
        public int $archived,
        public int $invalid,
        public int $sourceDuplicates,
        public int $importable,
    ) {}

    /**
     * @param  list<GowaContactSyncRow>  $rows
     */
    public static function fromRows(array $rows): self
    {
        $counts = [];

        foreach (GowaContactSyncStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        $sourceDuplicates = 0;

        foreach ($rows as $row) {
            $counts[$row->status->value]++;

            if ($row->sourceCount > 1) {
                $sourceDuplicates++;
            }
        }

        return new self(
            total: count($rows),
            new: $counts[GowaContactSyncStatus::New->value],
            existing: $counts[GowaContactSyncStatus::Existing->value],
            conflict: $counts[GowaContactSyncStatus::Conflict->value],
            archived: $counts[GowaContactSyncStatus::Archived->value],
            invalid: $counts[GowaContactSyncStatus::Invalid->value],
            sourceDuplicates: $sourceDuplicates,
            importable: $counts[GowaContactSyncStatus::New->value],
        );
    }
}
