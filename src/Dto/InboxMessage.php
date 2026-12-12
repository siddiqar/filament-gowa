<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * One message bubble in a conversation timeline.
 *
 * `direction` is `inbound` or `outbound`; `status` follows the application's
 * queued → sent → delivered → read lifecycle with `failed` as a terminal state.
 *
 * @phpstan-type InboxMessageDocument array{
 *     url: string|null,
 *     file_name: string|null,
 *     is_image: bool,
 *     is_write_only: bool
 * }
 * @phpstan-type InboxMessageLocation array{
 *     url: string|null,
 *     label: string|null
 * }
 */
final readonly class InboxMessage
{
    /**
     * @param  InboxMessageDocument|null  $document
     * @param  InboxMessageLocation|null  $location
     */
    public function __construct(
        public string $id,
        public string $direction,
        public string $type,
        public string $typeLabel,
        public ?string $body,
        public string $status,
        public string $statusLabel,
        public string $origin,
        public string $occurredAt,
        public ?array $document = null,
        public ?array $location = null,
        public ?string $errorMessage = null,
        public ?string $originLabel = null,
        public ?string $sentByName = null,
    ) {}

    public function isOutbound(): bool
    {
        return $this->direction === 'outbound';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isNotification(): bool
    {
        return $this->origin === 'notification';
    }
}
