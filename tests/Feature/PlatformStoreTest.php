<?php

declare(strict_types=1);

use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Stores\PlatformGowaDeviceStore;

it('uses the platform webhook route for the platform device', function (): void {
    config(['filament-gowa.webhook.url' => 'http://example.test/webhooks/gowa']);

    $store = new PlatformGowaDeviceStore;

    $url = $store->webhookUrl(new GowaDevice(
        id: 'platform-assistant',
        deviceId: 'platform-assistant',
        label: 'Nomor Asisten Platform',
    ));

    expect($url)->toBe('http://localhost/webhooks/gowa/platform');
});

it('never persists a platform device', function (): void {
    $store = new PlatformGowaDeviceStore;

    $device = $store->device();

    expect($device)->not->toBeNull()
        ->and($device?->deviceId)->toBe('platform-assistant');

    $store->save($device);
    $store->activate($device);
    $store->archive($device);

    expect($store->device()?->deviceId)->toBe('platform-assistant');
});
