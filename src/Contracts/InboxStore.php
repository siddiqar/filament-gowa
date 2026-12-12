<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Contracts;

use Illuminate\Http\UploadedFile;
use Siddiqar\FilamentGowa\Dto\InboxConversation;
use Siddiqar\FilamentGowa\Dto\InboxConversationPage;
use Siddiqar\FilamentGowa\Dto\InboxMessage;
use Siddiqar\FilamentGowa\Dto\InboxPermissions;

/**
 * The application half of the customer inbox.
 *
 * `siddiqar/filament-gowa` renders the two-way inbox, but the application owns
 * the store: it maps the package DTOs onto the existing `Conversation`,
 * `Message`, and `Document` tables and reuses its own recorder/dispatcher. The
 * package therefore never introduces a second conversation or message table.
 *
 * Every implementation must scope reads and writes to the active Tenant.
 */
interface InboxStore
{
    /**
     * One filtered page of conversations, newest activity first.
     *
     * Supported params:
     *  - `q`: contact name, phone, e-mail, or linked order search
     *  - `status`: `all`, `open`, or `closed`
     *  - `unread`: only conversations with unread inbound messages
     *  - `filter`: `all`, `unassigned`, `mine`, or `followup`
     *  - `cursor`, `limit`
     *
     * @param  array{q?: string|null, status?: string|null, unread?: bool|null, filter?: string|null, cursor?: string|null, limit?: int|null}  $params
     */
    public function conversations(array $params = [], ?string $currentUserId = null): InboxConversationPage;

    /**
     * The conversation when it belongs to the active Tenant, otherwise null.
     */
    public function conversation(string $conversationId): ?InboxConversation;

    /**
     * The newest messages of one Tenant-scoped conversation, oldest first.
     *
     * @return list<InboxMessage>
     */
    public function messages(string $conversationId, int $limit = 300): array;

    /**
     * Context badges/labels for the active conversation sidebar.
     *
     * @return list<string>
     */
    public function context(string $conversationId): array;

    /**
     * @return array<string, string>
     */
    public function participants(): array;

    public function permissions(): InboxPermissions;

    /**
     * Reset the unread counter after the staff member opens the conversation.
     */
    public function markRead(string $conversationId): void;

    /**
     * Assign an active Tenant member, or unassign with null.
     */
    public function assign(string $conversationId, ?string $userId): void;

    /**
     * @param  string  $status  `open` or `closed`
     */
    public function setStatus(string $conversationId, string $status): void;

    public function sendText(string $conversationId, string $body): InboxMessage;

    public function sendAttachment(string $conversationId, UploadedFile $file, ?string $caption = null): InboxMessage;

    public function sendLocation(string $conversationId, float $latitude, float $longitude, ?string $label = null): InboxMessage;

    /**
     * Re-send an existing failed outbound bubble without creating a new row.
     */
    public function retryMessage(string $conversationId, string $messageId, ?string $body = null): InboxMessage;
}
