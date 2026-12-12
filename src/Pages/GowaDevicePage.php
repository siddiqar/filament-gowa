<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Pages;

use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use LogicException;
use Siddiqar\FilamentGowa\Contracts\GowaDeviceStore;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\FilamentGowaPlugin;
use Siddiqar\FilamentGowa\FilamentGowaScope;
use Siddiqar\FilamentGowa\Pages\Concerns\InteractsWithGowaContactSync;
use Siddiqar\FilamentGowa\Services\GowaDeviceService;
use Siddiqar\FilamentGowa\Stores\PlatformGowaDeviceStore;
use Siddiqar\FilamentGowa\Support\UserFacingError;
use Throwable;
use UnitEnum;

/**
 * Shared device-management page for the Tenant and Platform scopes.
 */
class GowaDevicePage extends Page implements HasTable
{
    use InteractsWithGowaContactSync;
    use InteractsWithTable;

    protected static bool $isPlatformScope = false;

    protected static ?string $slug = 'whatsapp-number';

    protected static ?string $title = 'Nomor WhatsApp';

    protected static ?string $navigationLabel = 'Nomor WhatsApp';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament-gowa::pages.device-page';

    public ?string $deviceId = null;

    public ?string $phone = null;

    public string $status = 'disconnected';

    public ?string $deviceLabel = null;

    public ?string $qrImage = null;

    public int $qrExpiresIn = 0;

    public ?string $qrError = null;

    public int $qrIssuedAt = 0;

    public bool $gatewayUnreachable = false;

    public bool $qrAlreadyConnected = false;

    public ?string $pairCode = null;

    public bool $pairCodeAlreadyConnected = false;

    public static function canAccess(): bool
    {
        return static::scopeConfig()?->canAccess() ?? false;
    }

    public function mount(): void
    {
        $this->loadDevice();

        $device = $this->currentDevice();

        if (! $device instanceof GowaDevice || $device->deviceId === '') {
            return;
        }

        try {
            $this->fillDeviceState($this->deviceService()->refresh($this->deviceStore(), $device));
        } catch (Throwable) {
            // Keep the stored status when GOWA cannot be reached right now.
            $this->gatewayUnreachable = true;
        }

        $this->bootContactSync();
    }

    public function table(Table $table): Table
    {
        return $this->configureContactSyncTable($table);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Perangkat WhatsApp')
                ->columns(2)
                ->visible(fn (): bool => $this->hasDevice())
                ->schema([
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->color(fn (): string => $this->statusEnum()->color())
                        ->state(fn (): string => $this->statusEnum()->label()),
                    TextEntry::make('phone')
                        ->label('Nomor terhubung')
                        ->placeholder('Belum tertaut')
                        ->state(fn (): ?string => $this->phone),
                    TextEntry::make('deviceId')
                        ->label('Device ID')
                        ->fontFamily(FontFamily::Mono)
                        ->copyable()
                        ->visible(fn (): bool => $this->showsSystemDetails())
                        ->state(fn (): ?string => $this->deviceId),
                    TextEntry::make('webhookUrl')
                        ->label('URL Webhook')
                        ->fontFamily(FontFamily::Mono)
                        ->copyable()
                        ->columnSpanFull()
                        ->visible(fn (): bool => $this->showsSystemDetails())
                        ->state(fn (): ?string => $this->webhookUrl()),
                ]),
            EmptyState::make(fn (): string => $this->emptyStateTitle())
                ->description(fn (): string => $this->emptyStateDescription())
                ->icon(Heroicon::OutlinedChatBubbleOvalLeftEllipsis)
                ->iconColor('gray')
                ->hidden(fn (): bool => $this->hasDevice()),
            $this->contactSyncSection(),
        ]);
    }

    /**
     * Actions follow the device state: a number that is not connected can be
     * linked, a connected one can only be tested or removed, so a scope never
     * ends up with a second number.
     *
     * @return array<int, Action|ActionGroup>
     */
    public function getHeaderActions(): array
    {
        return [
            $this->qrAction(),
            $this->testSendAction(),
            ActionGroup::make([
                $this->pairingCodeAction(),
                $this->refreshAction(),
                $this->updateWebhookAction(),
                $this->logoutAction(),
                $this->removeAction(),
            ])
                ->label('Aksi lainnya')
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Device ids and webhook URLs are operator data; tenants never see them.
     */
    protected function showsSystemDetails(): bool
    {
        return static::$isPlatformScope;
    }

    protected function webhookUrl(): ?string
    {
        $device = $this->currentDevice();

        if (! $device instanceof GowaDevice || $device->deviceId === '') {
            return null;
        }

        try {
            return $this->deviceStore()->webhookUrl($device);
        } catch (Throwable) {
            return null;
        }
    }

    protected function allowsReplace(): bool
    {
        $scope = static::scopeConfig();

        return $scope instanceof FilamentGowaScope
            ? $scope->allowReplace
            : ! static::$isPlatformScope;
    }

    public function hasDevice(): bool
    {
        return $this->deviceId !== null && $this->deviceId !== '';
    }

    public function isConnected(): bool
    {
        return $this->hasDevice() && $this->statusEnum() === GowaDeviceStatus::Connected;
    }

    public function statusEnum(): GowaDeviceStatus
    {
        return GowaDeviceStatus::tryFrom($this->status) ?? GowaDeviceStatus::Disconnected;
    }

    public function emptyStateTitle(): string
    {
        return 'Belum ada nomor WhatsApp';
    }

    public function emptyStateDescription(): string
    {
        return 'Gunakan tombol Hubungkan dengan QR atau Hubungkan dengan kode untuk menghubungkan nomor.';
    }

    protected static function scopeConfig(): ?FilamentGowaScope
    {
        $plugin = Filament::getCurrentPanel()?->getPlugin(FilamentGowaPlugin::ID);

        if (! $plugin instanceof FilamentGowaPlugin) {
            return null;
        }

        return static::$isPlatformScope
            ? $plugin->platformScopeConfig()
            : $plugin->tenantScopeConfig();
    }

    protected function deviceStore(): GowaDeviceStore
    {
        $scope = static::scopeConfig()
            ?? throw new LogicException('The WhatsApp scope is not registered on this panel.');

        $store = app($scope->store ?? PlatformGowaDeviceStore::class);

        if (! $store instanceof GowaDeviceStore) {
            throw new LogicException('The configured WhatsApp device store must implement GowaDeviceStore.');
        }

        return $store;
    }

    protected function deviceService(): GowaDeviceService
    {
        return app(GowaDeviceService::class);
    }

    protected function loadDevice(): void
    {
        $device = $this->deviceStore()->device();

        if (! $device instanceof GowaDevice) {
            $this->deviceId = null;
            $this->phone = null;
            $this->status = GowaDeviceStatus::Disconnected->value;
            $this->deviceLabel = null;

            return;
        }

        $this->fillDeviceState($device);
    }

    protected function fillDeviceState(GowaDevice $device): void
    {
        $this->deviceId = $device->deviceId !== '' ? $device->deviceId : null;
        $this->phone = $device->phone;
        $this->status = $device->status->value;
        $this->deviceLabel = $device->label;
        $this->gatewayUnreachable = false;
    }

    protected function currentDevice(): ?GowaDevice
    {
        return $this->deviceStore()->device();
    }

    protected function deviceAvailable(): bool
    {
        return $this->currentDevice() !== null || ! static::$isPlatformScope;
    }

    /**
     * @param  Closure(GowaDeviceStore, GowaDevice): GowaDevice  $callback
     * @param  Closure(GowaDevice): array{title: string, body?: string|null}  $feedback
     */
    private function runDeviceAction(Closure $callback, Closure $feedback): void
    {
        $device = $this->currentDevice();

        if (! $device instanceof GowaDevice) {
            return;
        }

        try {
            $result = $callback($this->deviceStore(), $device);
        } catch (Throwable $exception) {
            UserFacingError::notify($exception);

            return;
        }

        $this->fillDeviceState($result);

        $message = $feedback($result);
        $notification = Notification::make()->success()->title($message['title']);

        if (isset($message['body']) && $message['body'] !== '') {
            $notification->body($message['body']);
        }

        $notification->send();
    }

    public function qrAction(): Action
    {
        return Action::make('qr')
            ->label('Hubungkan dengan QR')
            ->icon(Heroicon::OutlinedQrCode)
            ->visible(fn (): bool => $this->deviceAvailable() && ! $this->isConnected())
            ->modalHeading('Hubungkan WhatsApp')
            ->modalWidth(Width::Small)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(function (): View {
                /** @var view-string $view */
                $view = 'filament-gowa::qr-modal';

                return view($view, [
                    'qr' => $this->qrImage,
                    'expiresIn' => $this->qrExpiresIn,
                    'error' => $this->qrError,
                    'alreadyConnected' => $this->qrAlreadyConnected,
                    'phone' => $this->phone,
                ]);
            })
            ->mountUsing(function (): void {
                $this->qrImage = null;
                $this->qrExpiresIn = 0;
                $this->qrError = null;
                $this->qrAlreadyConnected = false;

                $this->loadQr(provision: true);
            });
    }

    /**
     * Polled by the pairing modals: close them as soon as the phone linked the
     * device, and renew the QR image before it expires.
     */
    public function checkPairing(): void
    {
        $device = $this->currentDevice();

        if (! $device instanceof GowaDevice || $this->isConnected()) {
            return;
        }

        try {
            $updated = $this->deviceService()->refresh($this->deviceStore(), $device);
        } catch (Throwable) {
            return;
        }

        $this->fillDeviceState($updated);

        if ($updated->isConnected()) {
            $this->qrImage = null;
            $this->pairCode = null;
            $this->unmountAction();
            $this->bootContactSync();

            Notification::make()
                ->success()
                ->title('WhatsApp berhasil terhubung.')
                ->body($updated->phone !== null ? 'Nomor: '.$updated->phone : null)
                ->send();

            return;
        }

        if ($this->qrImage !== null && time() - $this->qrIssuedAt >= max(5, $this->qrExpiresIn - 2)) {
            $this->loadQr(provision: false);
        }
    }

    private function loadQr(bool $provision): void
    {
        try {
            $store = $this->deviceStore();
            $device = $provision ? $store->provision() : $this->currentDevice();

            if (! $device instanceof GowaDevice) {
                return;
            }

            $this->fillDeviceState($device);
            $result = $this->deviceService()->startQr($store, $device);

            $this->qrImage = $result['qr'];
            $this->qrExpiresIn = $result['expires_in'];
            $this->qrIssuedAt = time();
            $this->qrAlreadyConnected = $result['already_connected'];
            $this->qrError = null;

            if ($result['already_connected']) {
                $this->loadDevice();
                $this->status = GowaDeviceStatus::Connected->value;
                $this->phone = $result['phone'] ?? $this->phone;
            }
        } catch (Throwable $exception) {
            $this->qrError = UserFacingError::message($exception);
        }
    }

    public function pairingCodeAction(): Action
    {
        return Action::make('pairingCode')
            ->label('Hubungkan dengan kode')
            ->icon(Heroicon::OutlinedKey)
            ->visible(fn (): bool => $this->deviceAvailable() && ! $this->isConnected())
            ->modalHeading('Tautkan dengan kode')
            ->modalWidth(Width::Small)
            ->modalCancelActionLabel('Tutup')
            ->modalSubmitActionLabel('Buat kode')
            ->modalSubmitAction(fn (Action $action): Action|bool => $this->pairCode === null && ! $this->pairCodeAlreadyConnected
                ? $action
                : false)
            ->schema(fn (): array => $this->pairCode === null && ! $this->pairCodeAlreadyConnected
                ? [
                    TextInput::make('phone')
                        ->label('Nomor WhatsApp')
                        ->tel()
                        ->required()
                        ->placeholder('0812 3456 7890')
                        ->helperText('Masukkan nomor yang akan menautkan perangkat ini.'),
                ]
                : [])
            ->modalContent(function (): View {
                /** @var view-string $view */
                $view = 'filament-gowa::pair-code-modal';

                return view($view, [
                    'pairCode' => $this->pairCode,
                    'alreadyConnected' => $this->pairCodeAlreadyConnected,
                    'phone' => $this->phone,
                ]);
            })
            ->mountUsing(function (): void {
                $this->pairCode = null;
                $this->pairCodeAlreadyConnected = false;
            })
            ->action(function (array $data): void {
                try {
                    $device = $this->deviceStore()->provision();
                    $this->fillDeviceState($device);
                    $result = $this->deviceService()->startCode(
                        $this->deviceStore(),
                        $device,
                        (string) ($data['phone'] ?? ''),
                    );

                    $this->pairCode = $result['pair_code'];
                    $this->pairCodeAlreadyConnected = $result['already_connected'];

                    if ($result['already_connected']) {
                        $this->loadDevice();
                        $this->status = GowaDeviceStatus::Connected->value;
                        $this->phone = $result['phone'] ?? $this->phone;
                    }
                } catch (Throwable $exception) {
                    UserFacingError::notify($exception, 'Kode tautan tidak dapat dibuat');
                }

                // Keep the modal open so the generated code stays visible.
                throw new Halt;
            });
    }

    public function refreshAction(): Action
    {
        return Action::make('refresh')
            ->label('Segarkan status')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (): bool => $this->hasDevice())
            ->action(fn () => $this->runDeviceAction(
                fn (GowaDeviceStore $store, GowaDevice $device): GowaDevice => $this->deviceService()->refresh($store, $device),
                fn (GowaDevice $result): array => [
                    'title' => 'Status perangkat: '.$result->status->label(),
                    'body' => $result->phone !== null
                        ? 'Nomor: '.$result->phone
                        : 'Perangkat belum memiliki nomor tertaut.',
                ],
            ));
    }

    public function logoutAction(): Action
    {
        return Action::make('logoutDevice')
            ->label('Putuskan perangkat')
            ->icon(Heroicon::OutlinedPower)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Putuskan perangkat WhatsApp')
            ->modalDescription('Nomor tetap tersimpan; Anda dapat menautkannya kembali dengan QR atau kode tautan.')
            ->visible(fn (): bool => $this->hasDevice() && ! $this->allowsReplace())
            ->action(fn () => $this->runDeviceAction(
                fn (GowaDeviceStore $store, GowaDevice $device): GowaDevice => $this->deviceService()->logout($store, $device),
                fn (): array => ['title' => 'Perangkat WhatsApp diputus.'],
            ));
    }

    public function updateWebhookAction(): Action
    {
        return Action::make('updateWebhook')
            ->label('Sinkronkan ulang koneksi')
            ->icon(Heroicon::OutlinedLink)
            ->visible(fn (): bool => $this->isConnected())
            ->action(fn () => $this->runDeviceAction(
                fn (GowaDeviceStore $store, GowaDevice $device): GowaDevice => $this->deviceService()->updateWebhook($store, $device),
                fn (): array => ['title' => 'Koneksi WhatsApp disinkronkan ulang.'],
            ));
    }

    public function testSendAction(): Action
    {
        return Action::make('testSend')
            ->label('Kirim pesan uji')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (): bool => $this->isConnected())
            ->modalHeading('Kirim pesan uji')
            ->modalSubmitActionLabel('Kirim')
            ->schema([
                TextInput::make('phone')
                    ->label('Nomor tujuan')
                    ->tel()
                    ->required()
                    ->placeholder('0812 3456 7890'),
                TextInput::make('message')
                    ->label('Isi pesan')
                    ->maxLength(1000)
                    ->placeholder(GowaDeviceService::defaultTestMessage()),
            ])
            ->action(function (array $data): void {
                $device = $this->currentDevice();

                if (! $device instanceof GowaDevice) {
                    return;
                }

                try {
                    $messageId = $this->deviceService()->sendTest(
                        $device,
                        (string) ($data['phone'] ?? ''),
                        isset($data['message']) ? (string) $data['message'] : null,
                    );
                } catch (Throwable $exception) {
                    UserFacingError::notify($exception, 'Pesan uji tidak terkirim');

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Pesan uji terkirim.')
                    ->body('ID pesan: '.$messageId)
                    ->send();
            });
    }

    public function removeAction(): Action
    {
        return Action::make('removeDevice')
            ->label('Putuskan & hapus nomor')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading('Putuskan & hapus nomor WhatsApp')
            ->modalDescription(static::$isPlatformScope
                ? 'Nomor akan diputus dan perangkatnya dihapus dari layanan WhatsApp dan dari Reken. Riwayat percakapan di inbox tidak ikut dihapus. Setelah itu Anda dapat menghubungkan nomor dengan ID perangkat baru.'
                : 'Nomor akan diputus, perangkatnya dihapus dari layanan WhatsApp dan dari Reken, termasuk seluruh percakapan dan pesan yang tersimpan. Tindakan ini tidak dapat dibatalkan. Setelah itu Anda dapat menghubungkan nomor baru.')
            ->modalSubmitActionLabel('Ya, hapus nomor')
            ->visible(fn (): bool => $this->hasDevice() && $this->allowsReplace())
            ->action(function (): void {
                $device = $this->currentDevice();

                if (! $device instanceof GowaDevice) {
                    return;
                }

                try {
                    $this->deviceService()->remove($this->deviceStore(), $device);
                } catch (Throwable $exception) {
                    UserFacingError::notify($exception, 'Nomor belum dapat dihapus');

                    return;
                }

                $this->loadDevice();

                Notification::make()
                    ->success()
                    ->title('Nomor WhatsApp diputus dan dihapus.')
                    ->body('Gunakan Hubungkan dengan QR atau kode untuk menghubungkan nomor baru.')
                    ->send();
            });
    }
}
