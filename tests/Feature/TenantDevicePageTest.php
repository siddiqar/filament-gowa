<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Livewire\Livewire;
use RuntimeException;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncRow;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Pages\GowaDevicePage;
use Siddiqar\FilamentGowa\Pages\PlatformDevicePage;
use Siddiqar\FilamentGowa\Support\UserFacingError;

beforeEach(function (): void {
    Filament::setCurrentPanel('app');
});

it('renders the page action modal outlet before a number exists', function (): void {
    Livewire::test(GowaDevicePage::class)
        ->assertSee('wire:partial="action-modals"', escape: false);
});

it('renders the tenant number stored in the channel account', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
        webhookSecret: 'tenant-webhook-secret',
        isActive: true,
    ));

    Livewire::test(GowaDevicePage::class)
        ->assertOk()
        ->assertSee('628111222333')
        ->assertSee('Terhubung');
});

it('filters contacts by name or phone', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
        webhookSecret: 'tenant-webhook-secret',
        isActive: true,
    ));

    $this->contactSync->rows = [
        new GowaContactSyncRow(
            key: 'budi',
            jid: '628111@s.whatsapp.net',
            phone: '628111',
            name: 'Budi Santoso',
            aliases: [],
            sourceJids: [],
            sourceCount: 1,
            status: GowaContactSyncStatus::New,
        ),
        new GowaContactSyncRow(
            key: 'siti',
            jid: '628222@s.whatsapp.net',
            phone: '628222',
            name: 'Siti Aminah',
            aliases: [],
            sourceJids: [],
            sourceCount: 1,
            status: GowaContactSyncStatus::New,
        ),
    ];

    Livewire::test(GowaDevicePage::class)
        ->assertSee('Cari nama atau nomor')
        ->assertSee('Budi Santoso')
        ->assertSee('Siti Aminah')
        ->set('tableSearch', 'siti')
        ->assertSee('Siti Aminah')
        ->assertDontSee('Budi Santoso');
});

it('shows a friendly interruption message instead of the provider error', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Disconnected,
        webhookSecret: 'tenant-webhook-secret',
    ));

    $this->gateway->failure = new RuntimeException('cURL error 7: Failed to connect to gowa.test');

    Livewire::test(GowaDevicePage::class)
        ->callAction('refresh')
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Terjadi gangguan pada layanan WhatsApp')
                ->body(UserFacingError::body())
        )
        ->assertDontSee('cURL error 7');
});

it('provisions the first channel account when scanning a qr code', function (): void {
    Livewire::test(GowaDevicePage::class)
        ->assertSee('Belum ada nomor WhatsApp')
        ->mountAction('qr')
        ->assertSet('qrImage', 'data:image/png;base64,cXItaW1hZ2U=')
        ->assertSet('qrExpiresIn', 30);

    expect($this->store->provisionCalls)->toBe(1)
        ->and($this->gateway->calls)->toBe(['startQr']);
});

it('shows the tenant pairing code and keeps the modal open', function (): void {
    Livewire::test(GowaDevicePage::class)
        ->callAction('pairingCode', data: ['phone' => '081234567890'])
        ->assertSet('pairCode', '12345678')
        ->assertActionMounted('pairingCode');

    expect($this->gateway->calls)->toBe(['startCode']);
});

it('removes the tenant number and shows the empty state', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
        webhookSecret: 'tenant-webhook-secret',
        isActive: true,
    ));

    Livewire::test(GowaDevicePage::class)
        ->callAction('removeDevice')
        ->assertNotified('Nomor WhatsApp diputus dan dihapus.')
        ->assertSee('Belum ada nomor WhatsApp');

    expect($this->gateway->calls)->toBe(['refresh', 'remove'])
        ->and($this->store->deleted)->toBeTrue();
});

it('does not delete anything when removing the number fails', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Disconnected,
        webhookSecret: 'tenant-webhook-secret',
    ));

    $this->gateway->failure = new RuntimeException('cURL error 7');

    Livewire::test(GowaDevicePage::class)
        ->callAction('removeDevice')
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Nomor belum dapat dihapus')
                ->body(UserFacingError::body())
        );

    expect($this->store->deleted)->toBeFalse();
});

it('offers linking actions only while the number is not connected', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Disconnected,
        webhookSecret: 'tenant-webhook-secret',
    ));

    Livewire::test(GowaDevicePage::class)
        ->assertActionVisible('qr')
        ->assertActionVisible('pairingCode')
        ->assertActionVisible('refresh')
        ->assertActionVisible('removeDevice')
        ->assertActionHidden('testSend')
        ->assertActionHidden('updateWebhook')
        ->assertActionHidden('logoutDevice');
});

it('prevents linking a second number while one is connected', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
        webhookSecret: 'tenant-webhook-secret',
        isActive: true,
    ));

    $this->gateway->refreshResult = $this->store->device();

    Livewire::test(GowaDevicePage::class)
        ->assertActionHidden('qr')
        ->assertActionHidden('pairingCode')
        ->assertActionVisible('testSend')
        ->assertActionVisible('removeDevice')
        ->assertActionVisible('refresh');
});

it('hides system identifiers from the device page', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
        webhookSecret: 'tenant-webhook-secret',
        isActive: true,
    ));

    Livewire::test(GowaDevicePage::class)
        ->assertSee('628111222333')
        ->assertDontSee('tenant-device')
        ->assertDontSee('tenant-webhook-secret')
        ->assertDontSee('/webhooks/gowa');
});

it('closes the pairing modal once the phone has linked the device', function (): void {
    $this->store->withDevice(new GowaDevice(
        id: 'tenant-channel-account',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        status: GowaDeviceStatus::Disconnected,
        webhookSecret: 'tenant-webhook-secret',
    ));

    $component = Livewire::test(GowaDevicePage::class)
        ->mountAction('qr')
        ->assertActionMounted('qr');

    $this->gateway->refreshResult = $this->store->device()->with(
        status: GowaDeviceStatus::Connected,
        phone: '628111222333',
    );

    $component->call('checkPairing')
        ->assertNotified('WhatsApp berhasil terhubung.')
        ->assertSet('status', 'connected')
        ->assertActionNotMounted('qr');
});

it('does not expose the remove flow on the platform scope', function (): void {
    Filament::setCurrentPanel('admin');

    Livewire::test(PlatformDevicePage::class)
        ->assertActionHidden('removeDevice');
});
