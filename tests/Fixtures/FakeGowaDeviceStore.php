<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Siddiqar\FilamentGowa\Contracts\GowaDeviceStore;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceConflictException;

final class FakeGowaDeviceStore implements GowaDeviceStore
{
    public ?GowaDevice $current = null;

    public int $provisionCalls = 0;

    public bool $activated = false;

    public bool $archived = false;

    public bool $deleted = false;

    public int $saveCalls = 0;

    public string $webhookUrl = 'https://reken.test/webhooks/gowa/tenant-device';

    public string $webhookSecret = 'tenant-webhook-secret';

    public function withDevice(?GowaDevice $device): self
    {
        $this->current = $device;

        return $this;
    }

    public function device(): ?GowaDevice
    {
        return $this->current;
    }

    public function provision(): GowaDevice
    {
        $this->provisionCalls++;

        $this->current = new GowaDevice(
            id: 'tenant-channel-account',
            deviceId: 'tenant-device',
            label: 'WhatsApp Tenant',
            status: GowaDeviceStatus::Disconnected,
            webhookSecret: $this->webhookSecret,
        );

        return $this->current;
    }

    public function save(GowaDevice $device): void
    {
        $this->saveCalls++;
        $this->current = $device;
    }

    public function activate(GowaDevice $device): void
    {
        if ($this->activated === false && $this->current !== null && $this->current->id !== $device->id) {
            throw GowaDeviceConflictException::secondActiveNumber();
        }

        $this->activated = true;
        $this->current = $device->with(isActive: true);
    }

    public function archive(GowaDevice $device): void
    {
        $this->archived = true;
        $this->current = null;
    }

    public function delete(GowaDevice $device): void
    {
        $this->deleted = true;
        $this->current = null;
    }

    public function webhookUrl(GowaDevice $device): string
    {
        return $this->webhookUrl;
    }

    public function ensureWebhookSecret(GowaDevice $device): GowaDevice
    {
        return $device->with(webhookSecret: $this->webhookSecret);
    }
}
