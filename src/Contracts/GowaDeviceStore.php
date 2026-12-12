<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Contracts;

use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceConflictException;

/**
 * The local half of a device scope. The Platform implementation reads global
 * configuration; the Tenant implementation persists a ChannelAccount.
 */
interface GowaDeviceStore
{
    /**
     * The current device, or null when the scope has none yet.
     */
    public function device(): ?GowaDevice;

    /**
     * Create a disconnected local record and return it.
     */
    public function provision(): GowaDevice;

    /**
     * Persist status, phone number, device id, and webhook secret changes.
     */
    public function save(GowaDevice $device): void;

    /**
     * Make this device the single active number for the scope.
     *
     * @throws GowaDeviceConflictException
     */
    public function activate(GowaDevice $device): void;

    /**
     * Detach the device after its remote slot was cleaned up.
     */
    public function archive(GowaDevice $device): void;

    /**
     * Permanently remove the device record and everything stored under it,
     * after its remote slot was cleaned up.
     */
    public function delete(GowaDevice $device): void;

    /**
     * The public URL GOWA should call for this device.
     */
    public function webhookUrl(GowaDevice $device): string;

    /**
     * Ensure a webhook secret exists locally and return the updated device.
     */
    public function ensureWebhookSecret(GowaDevice $device): GowaDevice;
}
