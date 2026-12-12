<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Stores;

use Siddiqar\FilamentGowa\Contracts\GowaDeviceStore;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceException;

/**
 * The platform WhatsApp device is global configuration, never a Tenant-owned
 * ChannelAccount. Nothing in this store is written to the database.
 */
final class PlatformGowaDeviceStore implements GowaDeviceStore
{
    public function device(): ?GowaDevice
    {
        $deviceId = trim((string) config('filament-gowa.platform.device_id'));

        if ($deviceId === '') {
            return null;
        }

        $secret = trim((string) config('filament-gowa.platform.webhook_secret'));
        $label = trim((string) config('filament-gowa.platform.label', 'Nomor Asisten Platform'));

        return new GowaDevice(
            id: 'platform-assistant',
            deviceId: $deviceId,
            label: $label !== '' ? $label : 'Nomor Asisten Platform',
            status: GowaDeviceStatus::Disconnected,
            webhookSecret: $secret !== '' ? $secret : null,
            isActive: true,
        );
    }

    public function provision(): GowaDevice
    {
        return $this->device() ?? throw GowaDeviceException::missingDeviceId();
    }

    public function save(GowaDevice $device): void {}

    public function activate(GowaDevice $device): void {}

    public function archive(GowaDevice $device): void {}

    public function delete(GowaDevice $device): void {}

    public function webhookUrl(GowaDevice $device): string
    {
        $configured = trim((string) config('filament-gowa.platform.webhook_url'));

        if ($configured !== '') {
            return $configured;
        }

        $path = trim((string) config('filament-gowa.platform.webhook_path', 'webhooks/gowa/platform'), '/');

        return url($path);
    }

    public function ensureWebhookSecret(GowaDevice $device): GowaDevice
    {
        return $device;
    }
}
