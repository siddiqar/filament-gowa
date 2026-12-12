<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Pages\PlatformDevicePage;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

it('renders the platform assistant number from configuration', function (): void {
    Livewire::test(PlatformDevicePage::class)
        ->assertOk()
        ->assertSee('platform-assistant')
        ->assertSee('webhooks/gowa/platform')
        ->assertSee('Terputus');
});

it('does not create a tenant channel account when starting a qr pairing', function (): void {
    Livewire::test(PlatformDevicePage::class)
        ->mountAction('qr')
        ->assertSet('qrImage', 'data:image/png;base64,cXItaW1hZ2U=')
        ->assertSet('qrExpiresIn', 30);

    expect($this->store->provisionCalls)->toBe(0)
        ->and($this->gateway->calls)->toBe(['refresh', 'startQr']);
});

it('shows the pairing code returned by the gateway', function (): void {
    Livewire::test(PlatformDevicePage::class)
        ->callAction('pairingCode', data: ['phone' => '081234567890'])
        ->assertSet('pairCode', '12345678');

    expect($this->gateway->calls)->toBe(['refresh', 'startCode']);
});

it('refreshes the live device status', function (): void {
    $this->gateway->refreshResult = new GowaDevice(
        id: 'platform-assistant',
        deviceId: 'platform-assistant',
        label: 'Nomor Asisten Platform',
        status: GowaDeviceStatus::Connected,
        phone: '6281234567890',
    );

    Livewire::test(PlatformDevicePage::class)
        ->callAction('refresh')
        ->assertNotified('Status perangkat: Terhubung')
        ->assertSee('6281234567890');
});

it('logs out and updates the webhook through the gateway', function (): void {
    $this->gateway->refreshResult = new GowaDevice(
        id: 'platform-assistant',
        deviceId: 'platform-assistant',
        label: 'Nomor Asisten Platform',
        status: GowaDeviceStatus::Connected,
        phone: '6281234567890',
    );

    Livewire::test(PlatformDevicePage::class)
        ->callAction('logoutDevice')
        ->assertNotified('Perangkat WhatsApp diputus.')
        ->set('status', 'connected')
        ->callAction('updateWebhook')
        ->assertNotified('Koneksi WhatsApp disinkronkan ulang.');

    expect($this->gateway->calls)->toBe(['refresh', 'logout', 'updateWebhook']);
});

it('sends a test message through the gateway', function (): void {
    $this->gateway->refreshResult = new GowaDevice(
        id: 'platform-assistant',
        deviceId: 'platform-assistant',
        label: 'Nomor Asisten Platform',
        status: GowaDeviceStatus::Connected,
        phone: '6281234567890',
    );

    Livewire::test(PlatformDevicePage::class)
        ->callAction('testSend', data: [
            'phone' => '081234567890',
            'message' => 'Halo dari test',
        ])
        ->assertNotified('Pesan uji terkirim.');

    expect($this->gateway->calls)->toBe(['refresh', 'sendTest']);
});

it('hides the device actions when access is denied', function (): void {
    Gate::define('test.gowa.manage', static fn (): bool => false);

    expect(PlatformDevicePage::canAccess())->toBeFalse();
});

it('does not show a device when the platform identity is missing', function (): void {
    config(['filament-gowa.platform.device_id' => '']);

    Livewire::test(PlatformDevicePage::class)
        ->assertOk()
        ->assertSee('Nomor Asisten Platform belum dikonfigurasi')
        ->assertActionHidden('qr');
});
