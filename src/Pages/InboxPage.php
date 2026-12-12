<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Pages;

use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use Siddiqar\FilamentGowa\Contracts\InboxStore;
use Siddiqar\FilamentGowa\Contracts\ProvidesInboxConversationDetails;
use Siddiqar\FilamentGowa\Contracts\SuggestsInboxReplies;
use Siddiqar\FilamentGowa\Dto\InboxConversation;
use Siddiqar\FilamentGowa\Dto\InboxConversationDetail;
use Siddiqar\FilamentGowa\Dto\InboxConversationPage;
use Siddiqar\FilamentGowa\Dto\InboxMessage;
use Siddiqar\FilamentGowa\Dto\InboxOrderSummary;
use Siddiqar\FilamentGowa\Dto\InboxPermissions;
use Siddiqar\FilamentGowa\FilamentGowaPlugin;
use Siddiqar\FilamentGowa\FilamentGowaScope;
use Siddiqar\FilamentGowa\Support\UserFacingError;
use Throwable;
use UnitEnum;

/**
 * The two-way Tenant customer inbox.
 *
 * The page owns presentation only: every read and write goes through the
 * InboxStore bound by the application, which enforces Tenant isolation and
 * reuses the existing Conversation/Message store. The assistant panel is
 * exposed as a Filament render hook so `siddiqar/filament-converse` can mount
 * without this package depending on it.
 *
 * @property-read InboxConversationPage $conversationPage
 * @property-read InboxConversation|null $activeConversation
 * @property-read InboxConversationDetail|null $conversationDetail
 * @property-read list<InboxMessage> $messageList
 * @property-read list<string> $contextBadges
 * @property-read array<string, string> $participantList
 * @property-read InboxPermissions $permissions
 */
class InboxPage extends Page
{
    use WithFileUploads;

    public const string ASSISTANT_PANEL_HOOK = 'filament-gowa::inbox.assistant-panel';

    public const string CONVERSATION_SELECTED_EVENT = 'converse:conversation-selected';

    protected static ?string $slug = 'inbox';

    protected static ?string $title = 'Kotak Masuk';

    protected static ?string $navigationLabel = 'Kotak Masuk';

    protected static string|UnitEnum|null $navigationGroup = 'Pesan';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament-gowa::inbox';

    #[Url(as: 'conversation', except: null)]
    public ?string $activeConversationId = null;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $assignmentFilter = 'all';

    public bool $unreadOnly = false;

    public bool $assistantOpen = false;

    private ?bool $assistantAvailableCache = null;

    public int $conversationLimit = 50;

    public int $pollSeconds = 10;

    public string $composerMode = 'text';

    public string $composerBody = '';

    public ?TemporaryUploadedFile $composerAttachment = null;

    public ?string $composerLatitude = null;

    public ?string $composerLongitude = null;

    public ?string $composerLocationLabel = null;

    public static function canAccess(): bool
    {
        return static::inboxScope()?->canAccess() ?? false;
    }

    public function mount(): void
    {
        $this->conversationLimit = $this->defaultConversationLimit();
        $this->pollSeconds = max(3, (int) config('filament-gowa.inbox.poll_seconds', 10));

        if ($this->activeConversationId === null) {
            return;
        }

        $conversation = $this->store()->conversation($this->activeConversationId);

        if (! $conversation instanceof InboxConversation) {
            $this->activeConversationId = null;

            return;
        }

        $this->store()->markRead($conversation->id);
    }

    #[Computed]
    public function conversationPage(): InboxConversationPage
    {
        return $this->store()->conversations([
            'q' => $this->search,
            'status' => $this->statusFilter,
            'unread' => $this->unreadOnly ? true : null,
            'filter' => match ($this->assignmentFilter) {
                'mine' => 'mine',
                'unassigned' => 'unassigned',
                default => null,
            },
            'limit' => $this->conversationLimit,
        ], $this->currentUserId());
    }

    #[Computed]
    public function activeConversation(): ?InboxConversation
    {
        if ($this->activeConversationId === null) {
            return null;
        }

        return $this->store()->conversation($this->activeConversationId);
    }

    /**
     * @return list<InboxMessage>
     */
    #[Computed]
    public function messageList(): array
    {
        $conversation = $this->activeConversation;

        if (! $conversation instanceof InboxConversation) {
            return [];
        }

        return $this->store()->messages(
            $conversation->id,
            max(1, min(500, (int) config('filament-gowa.inbox.message_limit', 300))),
        );
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function contextBadges(): array
    {
        $conversation = $this->activeConversation;

        if (! $conversation instanceof InboxConversation) {
            return [];
        }

        return $this->store()->context($conversation->id);
    }

    #[Computed]
    public function conversationDetail(): ?InboxConversationDetail
    {
        $conversation = $this->activeConversation;
        $store = $this->store();

        if (! $conversation instanceof InboxConversation || ! $store instanceof ProvidesInboxConversationDetails) {
            return null;
        }

        return $store->conversationDetail($conversation->id);
    }

    public function conversationDetailAvailable(): bool
    {
        return $this->store() instanceof ProvidesInboxConversationDetails;
    }

    public function replySuggestionAvailable(): bool
    {
        return $this->store() instanceof SuggestsInboxReplies;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function participantList(): array
    {
        return $this->store()->participants();
    }

    public function searchPlaceholder(): string
    {
        $scope = static::inboxScope();

        return $scope instanceof FilamentGowaScope && $scope->searchPlaceholder !== null
            ? $scope->searchPlaceholder
            : 'Cari nama atau nomor';
    }

    public function composerHint(): ?string
    {
        return static::inboxScope()?->composerHint;
    }

    #[Computed]
    public function permissions(): InboxPermissions
    {
        return $this->store()->permissions();
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['search', 'statusFilter', 'assignmentFilter', 'unreadOnly'], true)) {
            return;
        }

        $this->conversationLimit = $this->defaultConversationLimit();
        unset($this->conversationPage);
    }

    public function refreshInbox(): void
    {
        if ($this->activeConversationId !== null) {
            try {
                $this->store()->markRead($this->activeConversationId);
            } catch (ModelNotFoundException) {
                $this->activeConversationId = null;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        unset(
            $this->conversationPage,
            $this->activeConversation,
            $this->conversationDetail,
            $this->messageList,
            $this->contextBadges,
            $this->participantList,
            $this->permissions,
        );
    }

    public function selectConversation(string $conversationId): void
    {
        $conversation = $this->store()->conversation($conversationId);

        if (! $conversation instanceof InboxConversation) {
            $this->notifyError('Percakapan tidak ditemukan', 'Percakapan ini tidak tersedia.');

            return;
        }

        $this->activeConversationId = $conversation->id;
        $this->store()->markRead($conversation->id);
        $this->resetComposer();
        $this->flushConversationCaches();

        $this->dispatch(
            self::CONVERSATION_SELECTED_EVENT,
            conversationId: $conversation->id,
            activeConversationId: $conversation->id,
        );
    }

    public function loadMoreConversations(): void
    {
        $this->conversationLimit = min(200, $this->conversationLimit + 50);
        unset($this->conversationPage);
    }

    public function assistantAvailable(): bool
    {
        if ($this->assistantAvailableCache !== null) {
            return $this->assistantAvailableCache;
        }

        $panel = Filament::getCurrentPanel();

        if (! $panel?->hasPlugin('filament-converse')) {
            return $this->assistantAvailableCache = false;
        }

        $plugin = $panel->getPlugin('filament-converse');

        if (! method_exists($plugin, 'inboxScope')) {
            return $this->assistantAvailableCache = false;
        }

        $scope = $plugin->inboxScope();

        return $this->assistantAvailableCache = is_object($scope)
            && is_callable([$scope, 'canAccess'])
            && (bool) call_user_func([$scope, 'canAccess']);
    }

    public function toggleAssistant(): void
    {
        if (! $this->assistantAvailable()) {
            return;
        }

        $this->assistantOpen = ! $this->assistantOpen;
    }

    #[On('converse:inbox-assistant-closed')]
    public function closeAssistant(): void
    {
        $this->assistantOpen = false;
    }

    public function assignConversation(?string $userId): void
    {
        $userId = is_string($userId) && trim($userId) !== '' ? trim($userId) : null;

        $this->mutateConversation(
            fn (InboxConversation $conversation) => $this->store()->assign($conversation->id, $userId),
            'Penugasan gagal',
        );
    }

    public function toggleConversationStatus(): void
    {
        $this->mutateConversation(
            fn (InboxConversation $conversation) => $this->store()->setStatus(
                $conversation->id,
                $conversation->isClosed() ? 'open' : 'closed',
            ),
            'Status gagal diubah',
        );
    }

    public function convertConversationToCustomer(): void
    {
        $conversation = $this->activeConversation;
        $store = $this->store();

        if (! $conversation instanceof InboxConversation || ! $store instanceof ProvidesInboxConversationDetails) {
            return;
        }

        try {
            $converted = $store->convertConversationToCustomer($conversation->id);
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Kontak gagal dijadikan pelanggan')
                ->body('Silakan coba lagi. Jika masalah berlanjut, hubungi administrator.')
                ->send();

            return;
        }

        if (! $converted) {
            $this->notifyError('Kontak tidak dapat diubah', 'Kontak ini sudah tertaut atau Anda tidak memiliki izin.');

            return;
        }

        $this->flushConversationCaches();
        unset($this->conversationDetail);

        Notification::make()
            ->success()
            ->title('Kontak menjadi pelanggan')
            ->body('Profil kontak berhasil dibuat dan ditautkan ke percakapan ini.')
            ->send();
    }

    public function suggestReply(): void
    {
        $conversation = $this->activeConversation;
        $store = $this->store();

        if (! $conversation instanceof InboxConversation || ! $store instanceof SuggestsInboxReplies) {
            return;
        }

        if (! $this->permissions->send) {
            $this->notifyError('Tidak diizinkan', 'Anda tidak memiliki izin mengirim pesan.');

            return;
        }

        try {
            $suggestion = $store->suggestReply($conversation->id);
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Usulan balasan gagal')
                ->body('Asisten belum dapat membuat usulan saat ini. Silakan coba lagi.')
                ->send();

            return;
        }

        if ($suggestion === null || trim($suggestion) === '') {
            $this->notifyError('Usulan balasan kosong', 'Asisten tidak menghasilkan usulan. Coba lagi sebentar lagi.');

            return;
        }

        $this->composerMode = 'text';
        $this->composerBody = trim($suggestion);
        $this->resetValidation('composerBody');
        $this->dispatch('inbox-composer-filled');

        Notification::make()
            ->success()
            ->title('Usulan balasan siap')
            ->body('Periksa isinya, lalu kirim bila sudah sesuai.')
            ->send();
    }

    /**
     * @param  Closure(InboxConversation): void  $callback
     */
    private function mutateConversation(Closure $callback, string $errorTitle): void
    {
        $conversation = $this->activeConversation;

        if (! $conversation instanceof InboxConversation || ! $this->permissions->manage) {
            return;
        }

        try {
            $callback($conversation);
        } catch (Throwable $exception) {
            UserFacingError::notify($exception, $errorTitle);

            return;
        }

        unset($this->activeConversation, $this->conversationPage, $this->conversationDetail);
    }

    public function sendMessage(): void
    {
        $conversation = $this->activeConversation;

        if (! $conversation instanceof InboxConversation) {
            return;
        }

        if (! $this->permissions->send) {
            $this->notifyError('Tidak diizinkan', 'Anda tidak memiliki izin mengirim pesan.');

            return;
        }

        if ($this->composerMode === 'attachment' && ! $this->permissions->attach) {
            $this->notifyError('Tidak diizinkan', 'Perangkat ini tidak mendukung pengiriman lampiran.');

            return;
        }

        if ($this->composerMode === 'location' && ! $this->permissions->location) {
            $this->notifyError('Tidak diizinkan', 'Perangkat ini tidak mendukung pengiriman lokasi.');

            return;
        }

        $this->validate([
            'composerBody' => ['required_if:composerMode,text', 'nullable', 'string', 'max:4096'],
            'composerAttachment' => ['required_if:composerMode,attachment', 'nullable', 'file', 'max:25600'],
            'composerLatitude' => ['required_if:composerMode,location', 'nullable', 'numeric', 'between:-90,90'],
            'composerLongitude' => ['required_if:composerMode,location', 'nullable', 'numeric', 'between:-180,180'],
            'composerLocationLabel' => ['nullable', 'string', 'max:120'],
        ], [
            'composerBody.required_if' => 'Tulis pesan terlebih dahulu.',
            'composerAttachment.required_if' => 'Pilih berkas terlebih dahulu.',
            'composerLatitude.required_if' => 'Isi koordinat lokasi terlebih dahulu.',
            'composerLongitude.required_if' => 'Isi koordinat lokasi terlebih dahulu.',
        ]);

        try {
            $message = match ($this->composerMode) {
                'attachment' => $this->store()->sendAttachment(
                    $conversation->id,
                    $this->composerAttachment,
                    trim($this->composerBody) !== '' ? trim($this->composerBody) : null,
                ),
                'location' => $this->store()->sendLocation(
                    $conversation->id,
                    (float) $this->composerLatitude,
                    (float) $this->composerLongitude,
                    $this->composerLocationLabel,
                ),
                default => $this->store()->sendText($conversation->id, trim($this->composerBody)),
            };
        } catch (Throwable $exception) {
            UserFacingError::notify($exception, 'Pesan tidak terkirim');
            $this->flushConversationCaches();

            return;
        }

        $this->flushConversationCaches();

        if ($message->isFailed()) {
            UserFacingError::notifyMessage('Pesan gagal dikirim');

            return;
        }

        $this->resetComposer();

        Notification::make()
            ->success()
            ->title('Pesan terkirim')
            ->send();
    }

    public function retryMessage(string $messageId): void
    {
        $conversation = $this->activeConversation;

        if (! $conversation instanceof InboxConversation || ! $this->permissions->send) {
            return;
        }

        try {
            $message = $this->store()->retryMessage($conversation->id, $messageId);
        } catch (Throwable $exception) {
            UserFacingError::notify($exception, 'Pesan gagal dikirim ulang');

            return;
        }

        $this->flushConversationCaches();

        if ($message->isFailed()) {
            UserFacingError::notifyMessage('Pesan gagal dikirim ulang');

            return;
        }

        Notification::make()
            ->success()
            ->title('Pesan terkirim ulang')
            ->send();
    }

    public function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }

    public function statusIcon(string $status): Heroicon
    {
        return match ($status) {
            'queued' => Heroicon::OutlinedClock,
            'sent' => Heroicon::OutlinedCheck,
            'delivered', 'read' => Heroicon::OutlinedCheckCircle,
            default => Heroicon::OutlinedExclamationCircle,
        };
    }

    public function timeLabel(?string $isoDate): string
    {
        $date = $this->parseIsoDate($isoDate);

        return $date?->diffForHumans(short: true) ?? '';
    }

    public function messageTimeLabel(?string $isoDate): string
    {
        return $this->parseIsoDate($isoDate)?->format('H.i') ?? '';
    }

    public function dayLabel(?string $isoDate): string
    {
        $date = $this->parseIsoDate($isoDate);

        if ($date === null) {
            return '';
        }

        if ($date->isToday()) {
            return 'Hari ini';
        }

        if ($date->isYesterday()) {
            return 'Kemarin';
        }

        $date->locale('id');

        return $date->translatedFormat('d M Y');
    }

    public function dayKey(?string $isoDate): string
    {
        return $this->parseIsoDate($isoDate)?->toDateString() ?? '';
    }

    public function orderPeriod(InboxOrderSummary $order): string
    {
        $start = $this->parseIsoDate($order->startsAt);
        $end = $this->parseIsoDate($order->endsAt);

        if ($start === null && $end === null) {
            return 'Periode belum ditentukan';
        }

        if ($start !== null) {
            $start->locale('id');
        }

        if ($end !== null) {
            $end->locale('id');
        }

        if ($start !== null && $end !== null) {
            return $start->translatedFormat('d M Y H.i').' – '.$end->translatedFormat('d M Y H.i');
        }

        $remaining = $start ?? $end;

        return $remaining->translatedFormat('d M Y H.i');
    }

    public function moneyLabel(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    public function messageTypeIcon(string $type): Heroicon
    {
        return match ($type) {
            'image' => Heroicon::OutlinedPhoto,
            'video' => Heroicon::OutlinedFilm,
            'audio' => Heroicon::OutlinedMusicalNote,
            'document' => Heroicon::OutlinedDocumentText,
            'location' => Heroicon::OutlinedMapPin,
            'template' => Heroicon::OutlinedRectangleStack,
            default => Heroicon::OutlinedChatBubbleLeft,
        };
    }

    private function parseIsoDate(?string $isoDate): ?Carbon
    {
        if ($isoDate === null || trim($isoDate) === '') {
            return null;
        }

        try {
            return Carbon::parse($isoDate);
        } catch (Throwable) {
            return null;
        }
    }

    protected function defaultConversationLimit(): int
    {
        return max(10, min(200, (int) config('filament-gowa.inbox.conversation_limit', 50)));
    }

    protected static function inboxScope(): ?FilamentGowaScope
    {
        $plugin = Filament::getCurrentPanel()?->getPlugin(FilamentGowaPlugin::ID);

        if (! $plugin instanceof FilamentGowaPlugin) {
            return null;
        }

        return $plugin->inboxScope();
    }

    protected function store(): InboxStore
    {
        $scope = static::inboxScope()
            ?? throw new LogicException('The WhatsApp inbox is not registered on this panel.');

        $store = app($scope->store);

        if (! $store instanceof InboxStore) {
            throw new LogicException('The configured WhatsApp inbox store must implement InboxStore.');
        }

        return $store;
    }

    protected function currentUserId(): ?string
    {
        $id = Filament::auth()->id();

        return $id === null ? null : (string) $id;
    }

    protected function resetComposer(): void
    {
        $this->composerMode = 'text';
        $this->composerBody = '';
        $this->composerAttachment = null;
        $this->composerLatitude = null;
        $this->composerLongitude = null;
        $this->composerLocationLabel = null;

        $this->resetValidation();
        $this->dispatch('inbox-composer-reset');
    }

    protected function flushConversationCaches(): void
    {
        unset(
            $this->conversationPage,
            $this->activeConversation,
            $this->conversationDetail,
            $this->messageList,
            $this->contextBadges,
        );
    }

    protected function notifyError(string $title, string $body): void
    {
        Notification::make()
            ->danger()
            ->title($title)
            ->body($body)
            ->send();
    }
}
