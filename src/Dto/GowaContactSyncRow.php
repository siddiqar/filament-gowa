<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;

/**
 * One review row produced by a host application's contact sync store.
 *
 * The package renders the row; the host decides why it is new, existing,
 * conflicting, archived, or invalid, and supplies the existing-profile label
 * and URL when one applies.
 */
final readonly class GowaContactSyncRow
{
    /**
     * @param  list<string>  $aliases
     * @param  list<string>  $sourceJids
     */
    public function __construct(
        public string $key,
        public string $jid,
        public ?string $phone,
        public string $name,
        public array $aliases,
        public array $sourceJids,
        public int $sourceCount,
        public GowaContactSyncStatus $status,
        public ?string $existingLabel = null,
        public ?string $existingUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'jid' => $this->jid,
            'phone' => $this->phone,
            'name' => $this->name,
            'aliases' => $this->aliases,
            'source_jids' => $this->sourceJids,
            'source_count' => $this->sourceCount,
            'status' => $this->status->value,
            'existing_label' => $this->existingLabel,
            'existing_url' => $this->existingUrl,
        ];
    }

    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || ! is_string($data['key'] ?? null)) {
            return null;
        }

        $aliases = [];
        foreach ((array) ($data['aliases'] ?? []) as $alias) {
            if (is_string($alias) && $alias !== '') {
                $aliases[] = $alias;
            }
        }

        $sourceJids = [];
        foreach ((array) ($data['source_jids'] ?? []) as $jid) {
            if (is_string($jid) && $jid !== '') {
                $sourceJids[] = $jid;
            }
        }

        return new self(
            key: $data['key'],
            jid: is_string($data['jid'] ?? null) ? $data['jid'] : '',
            phone: is_string($data['phone'] ?? null) ? $data['phone'] : null,
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            aliases: $aliases,
            sourceJids: $sourceJids,
            sourceCount: is_int($data['source_count'] ?? null) ? $data['source_count'] : 0,
            status: GowaContactSyncStatus::tryFrom((string) ($data['status'] ?? '')) ?? GowaContactSyncStatus::Invalid,
            existingLabel: is_string($data['existing_label'] ?? null) ? $data['existing_label'] : null,
            existingUrl: is_string($data['existing_url'] ?? null) ? $data['existing_url'] : null,
        );
    }

    public function withExisting(string $label, ?string $url): self
    {
        return new self(
            key: $this->key,
            jid: $this->jid,
            phone: $this->phone,
            name: $this->name,
            aliases: $this->aliases,
            sourceJids: $this->sourceJids,
            sourceCount: $this->sourceCount,
            status: GowaContactSyncStatus::Existing,
            existingLabel: $label,
            existingUrl: $url,
        );
    }
}
