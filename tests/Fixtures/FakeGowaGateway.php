<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Tests\Fixtures;

use Siddiqar\FilamentGowa\Contracts\GowaDeviceStore;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Services\GowaDeviceService;
use Throwable;

final class FakeGowaGateway extends GowaDeviceService
{
    /** @var list<string> */
    public array $calls = [];

    public ?Throwable $failure = null;

    /** @var array{already_connected: bool, qr: string|null, expires_in: int, phone: string|null} */
    public array $qrResult = [
        'already_connected' => false,
        'qr' => 'data:image/png;base64,cXItaW1hZ2U=',
        'expires_in' => 30,
        'phone' => null,
    ];

    /** @var array{already_connected: bool, pair_code: string|null, phone: string|null} */
    public array $codeResult = [
        'already_connected' => false,
        'pair_code' => '12345678',
        'phone' => null,
    ];

    public ?GowaDevice $refreshResult = null;

    public ?GowaDevice $logoutResult = null;

    public ?GowaDevice $webhookResult = null;

    public string $messageId = 'wamid.test-message';

    public function refresh(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        $this->calls[] = 'refresh';
        $this->failIfConfigured();

        return $this->refreshResult ?? $device;
    }

    public function startQr(GowaDeviceStore $store, GowaDevice $device): array
    {
        $this->calls[] = 'startQr';
        $this->failIfConfigured();

        return $this->qrResult;
    }

    public function startCode(GowaDeviceStore $store, GowaDevice $device, string $phone): array
    {
        $this->calls[] = 'startCode';
        $this->failIfConfigured();

        return $this->codeResult;
    }

    public function updateWebhook(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        $this->calls[] = 'updateWebhook';

        return $this->webhookResult ?? $device;
    }

    public function logout(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        $this->calls[] = 'logout';

        return $this->logoutResult ?? $device->with(status: GowaDeviceStatus::Disconnected, clearPhone: true);
    }

    public function remove(GowaDeviceStore $store, GowaDevice $device): void
    {
        $this->calls[] = 'remove';
        $this->failIfConfigured();

        $store->delete($device);
    }

    public function sendTest(GowaDevice $device, string $phone, ?string $message = null): string
    {
        $this->calls[] = 'sendTest';
        $this->failIfConfigured();

        return $this->messageId;
    }

    private function failIfConfigured(): void
    {
        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }
    }
}
