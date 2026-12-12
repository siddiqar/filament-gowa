<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Contracts;

use Siddiqar\FilamentGowa\Dto\GowaContactImportResult;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncPreview;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncRow;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Exceptions\GowaContactSyncException;

/**
 * The host application's half of the WhatsApp contact sync.
 *
 * The package owns the device page, the review tabs, and the bulk action. The
 * host decides how a contact maps to its directory, which rows are safe to
 * import, and what the existing-profile link points at.
 */
interface GowaContactSyncStore
{
    /**
     * Read the device contacts and classify them for review.
     *
     * @throws GowaContactSyncException
     */
    public function preview(GowaDevice $device): GowaContactSyncPreview;

    /**
     * Import the selected rows that the host considers safe.
     *
     * @param  list<GowaContactSyncRow>  $rows
     * @param  list<string>  $keys
     */
    public function import(GowaDevice $device, array $rows, array $keys): GowaContactImportResult;
}
