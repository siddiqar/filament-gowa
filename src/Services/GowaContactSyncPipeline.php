<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Services;

use Closure;
use Siddiqar\FilamentGowa\Dto\GowaContact;
use Siddiqar\FilamentGowa\Dto\GowaContactImportResult;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncPreview;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncRow;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncSummary;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;
use Throwable;

/**
 * Reusable WhatsApp contact sync pipeline: read from GOWA, normalize,
 * group/deduplicate by phone, classify in batch, sort, summarize, and import.
 */
final readonly class GowaContactSyncPipeline
{
    public function __construct(private GowaClientFactory $clients = new GowaClientFactory) {}

    /**
     * @return list<GowaContact>
     */
    public function readContacts(GowaDevice $device): array
    {
        return (new GowaContactReader($this->clients->forDevice($device)))
            ->read($device->deviceId);
    }

    /**
     * @param  list<GowaContact>  $contacts
     * @param  Closure(string): ?string  $normalizePhone
     * @param  Closure(list<string>): array<string, array{status: GowaContactSyncStatus, existing_label?: string|null, existing_url?: string|null}>  $classify
     */
    public function buildPreview(
        array $contacts,
        Closure $normalizePhone,
        Closure $classify,
    ): GowaContactSyncPreview {
        $groups = [];
        $validPhones = [];

        foreach ($contacts as $contact) {
            $phone = $normalizePhone($contact->jid);
            $key = $phone !== null ? 'phone|'.$phone : 'invalid|'.$contact->jid;

            if (! isset($groups[$key])) {
                $groups[$key] = ['phone' => $phone, 'contacts' => []];
            }

            $groups[$key]['contacts'][] = $contact;

            if ($phone !== null) {
                $validPhones[$phone] = true;
            }
        }

        $classified = $validPhones === []
            ? []
            : $classify(array_keys($validPhones));

        $rows = [];

        foreach ($groups as $key => $group) {
            $phone = $group['phone'];
            $aliases = $this->aliases($group['contacts']);
            $sourceJids = array_values(array_unique(array_map(
                static fn (GowaContact $contact): string => $contact->jid,
                $group['contacts'],
            )));

            if ($phone === null) {
                $status = GowaContactSyncStatus::Invalid;
                $existingLabel = null;
                $existingUrl = null;
            } else {
                $match = $classified[$phone] ?? null;
                $status = $match['status'] ?? GowaContactSyncStatus::New;
                $existingLabel = $match['existing_label'] ?? null;
                $existingUrl = $match['existing_url'] ?? null;
            }

            $rows[] = new GowaContactSyncRow(
                key: $key,
                jid: $group['contacts'][0]->jid,
                phone: $phone,
                name: $this->displayName($aliases, $phone, $group['contacts'][0]->jid),
                aliases: $aliases,
                sourceJids: $sourceJids,
                sourceCount: count($group['contacts']),
                status: $status,
                existingLabel: $existingLabel,
                existingUrl: $existingUrl,
            );
        }

        $rows = $this->sort($rows);

        return new GowaContactSyncPreview(
            rows: $rows,
            summary: GowaContactSyncSummary::fromRows($rows),
        );
    }

    /**
     * @param  list<GowaContactSyncRow>  $rows
     * @param  list<string>  $keys
     * @param  Closure(GowaContactSyncRow): ?array{id: string, name: string, url: string|null}  $importOne
     */
    public function importSelected(array $rows, array $keys, Closure $importOne): GowaContactImportResult
    {
        $wanted = array_fill_keys($keys, true);
        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $created = [];
        $seen = [];

        foreach ($rows as $row) {
            if (! isset($wanted[$row->key]) || isset($seen[$row->key])) {
                continue;
            }

            $seen[$row->key] = true;

            if ($row->status !== GowaContactSyncStatus::New) {
                continue;
            }

            if ($row->phone === null || $row->phone === '') {
                $failed++;

                continue;
            }

            try {
                $entry = $importOne($row);

                if ($entry === null) {
                    $skipped++;

                    continue;
                }

                $imported++;
                $created[$row->key] = $entry;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        return new GowaContactImportResult(
            imported: $imported,
            skipped: $skipped,
            failed: $failed,
            created: $created,
        );
    }

    /**
     * @param  list<GowaContact>  $contacts
     * @return list<string>
     */
    private function aliases(array $contacts): array
    {
        $aliases = [];

        foreach ($contacts as $contact) {
            foreach ($contact->aliases as $alias) {
                $alias = trim($alias);

                if ($alias !== '') {
                    $aliases[$alias] = true;
                }
            }

            if (is_string($contact->name) && trim($contact->name) !== '') {
                $aliases[trim($contact->name)] = true;
            }
        }

        return array_keys($aliases);
    }

    /**
     * @param  list<string>  $aliases
     */
    private function displayName(array $aliases, ?string $phone, string $jid): string
    {
        if ($aliases === []) {
            return $phone ?? $jid;
        }

        usort(
            $aliases,
            static fn (string $a, string $b): int => (mb_strlen($b) <=> mb_strlen($a)) ?: strcmp($a, $b),
        );

        return $aliases[0];
    }

    /**
     * @param  list<GowaContactSyncRow>  $rows
     * @return list<GowaContactSyncRow>
     */
    private function sort(array $rows): array
    {
        $priority = [
            GowaContactSyncStatus::Conflict->value => 0,
            GowaContactSyncStatus::New->value => 1,
            GowaContactSyncStatus::Existing->value => 2,
            GowaContactSyncStatus::Archived->value => 3,
            GowaContactSyncStatus::Invalid->value => 4,
        ];

        usort(
            $rows,
            static fn (GowaContactSyncRow $a, GowaContactSyncRow $b): int => ($priority[$a->status->value] <=> $priority[$b->status->value])
                ?: strnatcasecmp($a->name, $b->name),
        );

        return $rows;
    }
}
