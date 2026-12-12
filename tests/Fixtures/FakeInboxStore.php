<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use LogicException;
use Siddiqar\FilamentGowa\Contracts\InboxStore;
use Siddiqar\FilamentGowa\Dto\InboxConversation;
use Siddiqar\FilamentGowa\Dto\InboxConversationPage;
use Siddiqar\FilamentGowa\Dto\InboxMessage;
use Siddiqar\FilamentGowa\Dto\InboxPermissions;

/**
 * In-memory Tenant inbox used by the package Livewire tests.
 */
final class FakeInboxStore implements InboxStore
{
    /** @var array<string, InboxConversation> */
    public array $conversations = [];

    /** @var array<string, list<InboxMessage>> */
    public array $messages = [];

    /** @var list<string> */
    public array $markedRead = [];

    /** @var array<string, string|null> */
    public array $assigned = [];

    /** @var array<string, string> */
    public array $statuses = [];

    /** @var list<array{type: string, body: string|null, file: string|null}> */
    public array $sent = [];

    /** @var array<string, mixed> */
    public array $lastParams = [];

    public bool $failNextSend = false;

    public bool $throwOnSend = false;

    public bool $canSend = true;

    public bool $canManage = true;

    public bool $canAttach = true;

    public bool $canShareLocation = true;

    public function withConversation(InboxConversation $conversation): self
    {
        $this->conversations[$conversation->id] = $conversation;

        return $this;
    }

    /**
     * @param  list<InboxMessage>  $messages
     */
    public function withMessages(string $conversationId, array $messages): self
    {
        $this->messages[$conversationId] = $messages;

        return $this;
    }

    public function conversations(array $params = [], ?string $currentUserId = null): InboxConversationPage
    {
        $this->lastParams = $params;

        $items = array_values($this->conversations);

        $query = mb_strtolower(trim((string) ($params['q'] ?? '')));

        if ($query !== '') {
            $items = array_values(array_filter(
                $items,
                static fn (InboxConversation $conversation): bool => str_contains(mb_strtolower($conversation->displayName), $query)
                    || str_contains(mb_strtolower((string) $conversation->contactPhone), $query)
                    || str_contains(mb_strtolower((string) $conversation->lastMessagePreview), $query),
            ));
        }

        $status = (string) ($params['status'] ?? 'all');

        if ($status === 'open' || $status === 'closed') {
            $items = array_values(array_filter(
                $items,
                static fn (InboxConversation $conversation): bool => $conversation->status === $status,
            ));
        }

        if ((bool) ($params['unread'] ?? false)) {
            $items = array_values(array_filter(
                $items,
                static fn (InboxConversation $conversation): bool => $conversation->unreadCount > 0,
            ));
        }

        $filter = (string) ($params['filter'] ?? '');

        if ($filter === 'mine' && $currentUserId !== null) {
            $items = array_values(array_filter(
                $items,
                static fn (InboxConversation $conversation): bool => $conversation->assignedUserId === $currentUserId,
            ));
        }

        if ($filter === 'unassigned') {
            $items = array_values(array_filter(
                $items,
                static fn (InboxConversation $conversation): bool => $conversation->assignedUserId === null,
            ));
        }

        return new InboxConversationPage($items);
    }

    public function conversation(string $conversationId): ?InboxConversation
    {
        return $this->conversations[$conversationId] ?? null;
    }

    public function messages(string $conversationId, int $limit = 300): array
    {
        return array_slice($this->messages[$conversationId] ?? [], -$limit);
    }

    /**
     * @return list<string>
     */
    public function context(string $conversationId): array
    {
        return ['ORD-001 · Aktif'];
    }

    /**
     * @return array<string, string>
     */
    public function participants(): array
    {
        return [
            'user-1' => 'Petugas Satu',
            'user-2' => 'Petugas Dua',
        ];
    }

    public function permissions(): InboxPermissions
    {
        return new InboxPermissions(
            send: $this->canSend,
            manage: $this->canManage,
            attach: $this->canAttach,
            location: $this->canShareLocation,
        );
    }

    public function markRead(string $conversationId): void
    {
        $this->markedRead[] = $conversationId;

        $conversation = $this->conversations[$conversationId] ?? null;

        if ($conversation instanceof InboxConversation) {
            $this->conversations[$conversationId] = new InboxConversation(
                id: $conversation->id,
                displayName: $conversation->displayName,
                contactPhone: $conversation->contactPhone,
                contactEmail: $conversation->contactEmail,
                externalContactId: $conversation->externalContactId,
                channelAccountLabel: $conversation->channelAccountLabel,
                status: $conversation->status,
                statusLabel: $conversation->statusLabel,
                unreadCount: 0,
                lastMessagePreview: $conversation->lastMessagePreview,
                lastMessageAt: $conversation->lastMessageAt,
                assignedUserId: $conversation->assignedUserId,
                assignedUserName: $conversation->assignedUserName,
                contactLabel: $conversation->contactLabel,
            );
        }
    }

    public function assign(string $conversationId, ?string $userId): void
    {
        if (! isset($this->conversations[$conversationId])) {
            throw new InvalidArgumentException('Percakapan tidak ditemukan.');
        }

        $this->assigned[$conversationId] = $userId;
    }

    public function setStatus(string $conversationId, string $status): void
    {
        if (! isset($this->conversations[$conversationId])) {
            throw new InvalidArgumentException('Percakapan tidak ditemukan.');
        }

        if (! in_array($status, ['open', 'closed'], true)) {
            throw new InvalidArgumentException('Status percakapan tidak dikenal.');
        }

        $this->statuses[$conversationId] = $status;
    }

    public function sendText(string $conversationId, string $body): InboxMessage
    {
        $this->assertConversation($conversationId);
        $this->sent[] = ['type' => 'text', 'body' => $body, 'file' => null];

        if ($this->throwOnSend) {
            throw new LogicException('provider_exception: gagal');
        }

        return $this->record($conversationId, 'text', $body, null);
    }

    public function sendAttachment(string $conversationId, UploadedFile $file, ?string $caption = null): InboxMessage
    {
        $this->assertConversation($conversationId);
        $this->sent[] = ['type' => 'attachment', 'body' => $caption, 'file' => $file->getClientOriginalName()];

        $mime = (string) $file->getMimeType();

        return $this->record($conversationId, $mime === 'application/pdf' ? 'document' : 'image', $caption, [
            'url' => 'https://example.test/documents/1',
            'file_name' => $file->getClientOriginalName(),
            'is_image' => $mime !== 'application/pdf',
            'is_write_only' => false,
        ]);
    }

    public function sendLocation(string $conversationId, float $latitude, float $longitude, ?string $label = null): InboxMessage
    {
        $this->assertConversation($conversationId);
        $this->sent[] = ['type' => 'location', 'body' => $label, 'file' => null];

        return $this->record($conversationId, 'location', $label, null, [
            'url' => 'https://maps.google.com/?q='.$latitude.','.$longitude,
            'label' => $label,
        ]);
    }

    public function retryMessage(string $conversationId, string $messageId, ?string $body = null): InboxMessage
    {
        $this->assertConversation($conversationId);

        return $this->record($conversationId, 'text', $body ?? 'Pesan ulang', null);
    }

    private function assertConversation(string $conversationId): void
    {
        if (! isset($this->conversations[$conversationId])) {
            throw new LogicException('Percakapan tidak tersedia untuk tenant aktif.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $document
     * @param  array<string, mixed>|null  $location
     */
    private function record(
        string $conversationId,
        string $type,
        ?string $body,
        ?array $document,
        ?array $location = null,
    ): InboxMessage {
        $failed = $this->failNextSend;
        $this->failNextSend = false;

        $message = new InboxMessage(
            id: 'sent-'.count($this->sent),
            direction: 'outbound',
            type: $type,
            typeLabel: ucfirst($type),
            body: $body,
            status: $failed ? 'failed' : 'sent',
            statusLabel: $failed ? 'Gagal' : 'Terkirim',
            origin: 'manual_staff',
            occurredAt: now()->toIso8601String(),
            document: $document,
            location: $location,
            errorMessage: $failed ? 'provider_exception: gagal' : null,
        );

        $this->messages[$conversationId][] = $message;

        return $message;
    }
}
