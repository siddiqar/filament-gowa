<?php

declare(strict_types=1);

use Siddiqar\FilamentGowa\Dto\GowaContact;
use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;
use Siddiqar\FilamentGowa\Services\GowaContactSyncPipeline;

it('groups duplicate contacts, classifies in batch, and sorts by priority', function (): void {
    $pipeline = new GowaContactSyncPipeline;

    $contacts = [
        new GowaContact(jid: '628111@s.whatsapp.net', name: 'Budi', aliases: ['Budi']),
        new GowaContact(jid: '628111:4@s.whatsapp.net', name: 'Budi Santoso', aliases: ['Budi Santoso']),
        new GowaContact(jid: '628222@s.whatsapp.net', name: 'Sari', aliases: ['Sari']),
        new GowaContact(jid: 'invalid@s.whatsapp.net', name: 'Rusak', aliases: ['Rusak']),
    ];

    $batchCalls = 0;

    $preview = $pipeline->buildPreview(
        contacts: $contacts,
        normalizePhone: static fn (string $jid): ?string => str_starts_with($jid, 'invalid')
            ? null
            : '+'.explode(':', explode('@', $jid)[0])[0],
        classify: static function (array $phones) use (&$batchCalls): array {
            $batchCalls++;

            return [
                '+628222' => [
                    'status' => GowaContactSyncStatus::Conflict,
                    'existing_label' => '2 kontak: Sari A; Sari B',
                    'existing_url' => 'https://example.test/sari',
                ],
            ];
        },
    );

    expect($batchCalls)->toBe(1)
        ->and($preview->summary->total)->toBe(3)
        ->and($preview->summary->new)->toBe(1)
        ->and($preview->summary->conflict)->toBe(1)
        ->and($preview->summary->invalid)->toBe(1)
        ->and($preview->summary->sourceDuplicates)->toBe(1)
        ->and($preview->rows[0]->status)->toBe(GowaContactSyncStatus::Conflict)
        ->and($preview->rows[1]->status)->toBe(GowaContactSyncStatus::New)
        ->and($preview->rows[1]->name)->toBe('Budi Santoso')
        ->and($preview->rows[1]->sourceCount)->toBe(2)
        ->and($preview->rows[2]->status)->toBe(GowaContactSyncStatus::Invalid);
});

it('imports only selected new rows and handles skips and failures', function (): void {
    $pipeline = new GowaContactSyncPipeline;

    $preview = $pipeline->buildPreview(
        contacts: [
            new GowaContact(jid: '628111@s.whatsapp.net', name: 'Satu'),
            new GowaContact(jid: '628222@s.whatsapp.net', name: 'Dua'),
            new GowaContact(jid: '628333@s.whatsapp.net', name: 'Tiga'),
        ],
        normalizePhone: static fn (string $jid): string => '+'.explode('@', $jid)[0],
        classify: static fn (): array => [],
    );

    $keys = array_map(static fn ($row): string => $row->key, $preview->rows);

    $result = $pipeline->importSelected(
        rows: $preview->rows,
        keys: $keys,
        importOne: static function ($row): ?array {
            if ($row->phone === '+628222') {
                return null;
            }

            if ($row->phone === '+628333') {
                throw new RuntimeException('db error');
            }

            return ['id' => 'id-1', 'name' => $row->name, 'url' => null];
        },
    );

    expect($result->imported)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($result->failed)->toBe(1)
        ->and($result->created)->toHaveKey('phone|+628111');
});
