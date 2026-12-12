<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Siddiqar\FilamentGowa\Contracts\GowaContactSyncStore;
use Siddiqar\FilamentGowa\Dto\GowaContactImportResult;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncPreview;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncRow;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncSummary;
use Siddiqar\FilamentGowa\Dto\GowaDevice;

final class FakeGowaContactSyncStore implements GowaContactSyncStore
{
    /**
     * @var list<GowaContactSyncRow>
     */
    public array $rows = [];

    public function preview(GowaDevice $device): GowaContactSyncPreview
    {
        return new GowaContactSyncPreview(
            rows: $this->rows,
            summary: GowaContactSyncSummary::fromRows($this->rows),
        );
    }

    public function import(GowaDevice $device, array $rows, array $keys): GowaContactImportResult
    {
        return new GowaContactImportResult(imported: 0, skipped: 0, failed: 0);
    }
}
