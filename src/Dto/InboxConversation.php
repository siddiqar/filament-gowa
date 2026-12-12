<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * One customer conversation rendered in the inbox list and chat header.
 *
 * The package never sees the application's Conversation model; the configured
 * InboxStore maps it onto this DTO.
 */
final readonly class InboxConversation
{
    public function __construct(
        public string $id,
        public string $displayName,
        public ?string $contactPhone = null,
        public ?string $contactEmail = null,
        public ?string $externalContactId = null,
        public ?string $channelAccountLabel = null,
        public string $status = 'open',
        public string $statusLabel = 'Terbuka',
        public int $unreadCount = 0,
        public ?string $lastMessagePreview = null,
        public ?string $lastMessageAt = null,
        public ?string $assignedUserId = null,
        public ?string $assignedUserName = null,
        public ?string $contactLabel = null,
    ) {}

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
