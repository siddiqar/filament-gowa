<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Siddiqar\FilamentGowa\Dto\InboxConversation;
use Siddiqar\FilamentGowa\Dto\InboxMessage;
use Siddiqar\FilamentGowa\FilamentGowaScope;
use Siddiqar\FilamentGowa\Pages\InboxPage;
use Siddiqar\FilamentGowa\Support\UserFacingError;

beforeEach(function (): void {
    Filament::setCurrentPanel('app');

    foreach (inboxTestConversations() as $conversation) {
        $this->inbox->withConversation($conversation);
    }

    $this->inbox->withMessages('conversation-1', [
        inboxTestMessage('message-1', 'inbound', 'Halo, saya mau sewa mobil'),
        inboxTestMessage('message-2', 'outbound', 'Siap, kami bantu.', 'sent'),
        new InboxMessage(
            id: 'message-3',
            direction: 'outbound',
            type: 'text',
            typeLabel: 'Teks',
            body: 'Invoice Anda sudah terbit',
            status: 'sent',
            statusLabel: 'Terkirim',
            origin: 'notification',
            occurredAt: now()->subMinutes(2)->toIso8601String(),
        ),
    ]);
});

/**
 * @return list<InboxConversation>
 */
function inboxTestConversations(): array
{
    return [
        new InboxConversation(
            id: 'conversation-1',
            displayName: 'Sari Pelanggan',
            contactPhone: '+6281234567890',
            externalContactId: '+6281234567890',
            channelAccountLabel: 'WhatsApp Tenant',
            status: 'open',
            statusLabel: 'Terbuka',
            unreadCount: 2,
            lastMessagePreview: 'Halo, saya mau sewa mobil',
            lastMessageAt: now()->subMinutes(5)->toIso8601String(),
            assignedUserName: 'Petugas Satu',
            contactLabel: 'Sari',
        ),
        new InboxConversation(
            id: 'conversation-2',
            displayName: 'Budi Kontak',
            contactPhone: '+6287777777777',
            externalContactId: '+6287777777777',
            channelAccountLabel: 'WhatsApp Tenant',
            status: 'closed',
            statusLabel: 'Selesai',
            unreadCount: 0,
            lastMessagePreview: 'Terima kasih',
            lastMessageAt: now()->subDay()->toIso8601String(),
            assignedUserId: 'user-1',
            assignedUserName: 'Petugas Satu',
        ),
    ];
}

function inboxTestMessage(string $id, string $direction, ?string $body, string $status = 'delivered'): InboxMessage
{
    return new InboxMessage(
        id: $id,
        direction: $direction,
        type: 'text',
        typeLabel: 'Teks',
        body: $body,
        status: $status,
        statusLabel: ucfirst($status),
        origin: $direction === 'inbound' ? 'inbound_contact' : 'manual_staff',
        occurredAt: now()->subMinutes(5)->toIso8601String(),
    );
}

it('renders conversations, message history, party context, and delivery state', function (): void {
    Livewire::test(InboxPage::class)
        ->assertOk()
        ->assertSee('Sari Pelanggan')
        ->assertSee('Halo, saya mau sewa mobil')
        ->assertSee('Budi Kontak')
        ->call('selectConversation', 'conversation-1')
        ->assertSee('Halo, saya mau sewa mobil')
        ->assertSee('Siap, kami bantu.')
        ->assertSee('ORD-001')
        ->assertSee('Sari')
        ->assertSee('Notifikasi');
});

it('searches contacts and filters unread or closed conversations', function (): void {
    Livewire::test(InboxPage::class)
        ->set('search', 'Budi')
        ->assertSee('Budi Kontak')
        ->assertDontSee('Sari Pelanggan')
        ->set('search', '')
        ->set('unreadOnly', true)
        ->assertSee('Sari Pelanggan')
        ->assertDontSee('Budi Kontak')
        ->set('unreadOnly', false)
        ->set('statusFilter', 'closed')
        ->assertSee('Budi Kontak')
        ->assertDontSee('Sari Pelanggan');

    expect($this->inbox->lastParams)->toMatchArray([
        'status' => 'closed',
    ]);
});

it('opens a conversation, resets unread state, and notifies the assistant panel', function (): void {
    FilamentView::registerRenderHook(
        InboxPage::ASSISTANT_PANEL_HOOK,
        static fn (array $data): HtmlString => new HtmlString('ASSISTANT:'.($data['activeConversationId'] ?? 'none')),
        scopes: InboxPage::class,
    );

    Livewire::test(InboxPage::class)
        ->assertDontSee('ASSISTANT:')
        ->set('assistantOpen', true)
        ->assertSee('ASSISTANT:none')
        ->call('selectConversation', 'conversation-1')
        ->assertSet('activeConversationId', 'conversation-1')
        ->assertSee('ASSISTANT:conversation-1')
        ->assertDispatched(InboxPage::CONVERSATION_SELECTED_EVENT);

    expect($this->inbox->markedRead)->toBe(['conversation-1']);
});

it('rejects a conversation outside the active tenant', function (): void {
    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-other-tenant')
        ->assertSet('activeConversationId', null)
        ->assertNotified('Percakapan tidak ditemukan');
});

it('sends text through the configured store and clears the composer', function (): void {
    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->set('composerBody', 'Siap, kami bantu.')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('composerBody', '')
        ->assertNotified('Pesan terkirim');

    expect($this->inbox->sent)->toBe([
        ['type' => 'text', 'body' => 'Siap, kami bantu.', 'file' => null],
    ]);
});

it('sends attachments and location payloads', function (): void {
    $page = Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->set('composerMode', 'attachment')
        ->set('composerAttachment', UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'))
        ->set('composerBody', 'Berikut invoice.')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertNotified('Pesan terkirim');

    $page->set('composerMode', 'location')
        ->set('composerLatitude', '-6.2')
        ->set('composerLongitude', '106.8')
        ->set('composerLocationLabel', 'Kantor')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertNotified('Pesan terkirim');

    expect($this->inbox->sent)->toBe([
        ['type' => 'attachment', 'body' => 'Berikut invoice.', 'file' => 'invoice.pdf'],
        ['type' => 'location', 'body' => 'Kantor', 'file' => null],
    ]);
});

it('reports a failed provider send and keeps the composed body', function (): void {
    $this->inbox->failNextSend = true;

    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->set('composerBody', 'Halo pelanggan')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('composerBody', 'Halo pelanggan')
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Pesan gagal dikirim')
                ->body(UserFacingError::body())
        );
});

it('replaces an exception message with the friendly interruption message', function (): void {
    $this->inbox->throwOnSend = true;

    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->set('composerBody', 'Halo pelanggan')
        ->call('sendMessage')
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Pesan tidak terkirim')
                ->body(UserFacingError::body())
        )
        ->assertDontSee('provider_exception');
});

it('assigns staff and closes or reopens the conversation', function (): void {
    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->call('assignConversation', 'user-2')
        ->call('toggleConversationStatus');

    expect($this->inbox->assigned)->toBe(['conversation-1' => 'user-2'])
        ->and($this->inbox->statuses)->toBe(['conversation-1' => 'closed']);
});

it('hides the composer when the user cannot send messages', function (): void {
    $this->inbox->canSend = false;

    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->assertDontSee('Kirim');
});

it('enforces attach and location permissions server-side when sending', function (): void {
    $this->inbox->canAttach = false;
    $this->inbox->canShareLocation = false;

    Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1')
        ->set('composerMode', 'attachment')
        ->call('sendMessage')
        ->assertNotified('Tidak diizinkan')
        ->set('composerMode', 'location')
        ->call('sendMessage')
        ->assertNotified('Tidak diizinkan');

    expect($this->inbox->sent)->toBe([]);
});

it('flushes context badges when switching conversations', function (): void {
    $page = Livewire::test(InboxPage::class)
        ->call('selectConversation', 'conversation-1');

    expect($page->instance()->contextBadges)->toBe(['ORD-001 · Aktif']);

    $page->call('selectConversation', 'conversation-2');

    expect($page->instance()->activeConversation?->id)->toBe('conversation-2')
        ->and($page->instance()->contextBadges)->toBe(['ORD-001 · Aktif']);
});

it('allows scope access when permission is omitted', function (): void {
    $scope = new FilamentGowaScope(page: InboxPage::class);

    expect($scope->canAccess())->toBeTrue();
});
