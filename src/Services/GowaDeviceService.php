<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Services;

use Gowa\Sdk\Dto\Device;
use Gowa\Sdk\Dto\Pairing;
use Gowa\Sdk\Exceptions\GowaRequestException;
use Gowa\Sdk\GowaClient;
use Siddiqar\FilamentGowa\Contracts\GowaDeviceStore;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceException;
use Siddiqar\FilamentGowa\Support\PhoneNumber;
use Throwable;

/**
 * GOWA v9 device operations shared by the Platform and Tenant scopes.
 *
 * Everything that made the previous app-level manager work with GOWA v9 is
 * kept here: `connected` without a JID is not paired, an unprovisioned device
 * answers HTTP 500 `"not found"`, and QR image links may point at loopback
 * hosts that must be rewritten to the configured server.
 */
class GowaDeviceService
{
    private readonly GowaClientFactory $clients;

    public function __construct(?GowaClient $client = null, ?GowaClientFactory $clients = null)
    {
        $this->clients = $clients ?? new GowaClientFactory($client);
    }

    public static function defaultTestMessage(): string
    {
        $configured = config('filament-gowa.test_message');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $appName = trim((string) config('app.name', 'Laravel'));

        return 'Pesan uji dari '.($appName !== '' ? $appName : 'Laravel').'. Koneksi WhatsApp berhasil.';
    }

    /**
     * GOWA v9 reports `state: "connected"` as soon as the QR-login WebSocket
     * opens, before a phone scanned anything (`jid` and `phone` still null). A
     * device is only paired when logged in, or when `connected` carries a JID
     * or phone number.
     */
    public static function isDevicePaired(?Device $device): bool
    {
        if (! $device instanceof Device) {
            return false;
        }

        $status = strtolower(trim($device->status));

        if (in_array($status, ['logged_in', 'authenticated', 'paired', 'open'], true)) {
            return true;
        }

        if ($status === 'connected') {
            return ($device->jid !== null && trim($device->jid) !== '')
                || ($device->phone !== null && trim($device->phone) !== '');
        }

        return false;
    }

    /**
     * GOWA v9 answers HTTP 500 with `device <id> not found` instead of 404.
     */
    public static function isDeviceNotFound(GowaRequestException $exception): bool
    {
        if ($exception->statusCode === 404) {
            return true;
        }

        if ($exception->statusCode !== 500) {
            return false;
        }

        $haystack = mb_strtolower($exception->getMessage().' '.($exception->gowaMessage ?? ''));

        return str_contains($haystack, 'not found');
    }

    public function refresh(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        $remote = $this->remoteDevice($device);

        if (! self::isDevicePaired($remote)) {
            $updated = $device->with(status: GowaDeviceStatus::Disconnected, clearPhone: true);
            $store->save($updated);

            return $updated;
        }

        $updated = $device->with(status: GowaDeviceStatus::Connected, phone: self::remotePhone($remote));
        $store->save($updated);
        $store->activate($updated);

        return $updated;
    }

    /**
     * @return array{already_connected: bool, qr: string|null, expires_in: int, phone: string|null}
     */
    public function startQr(GowaDeviceStore $store, GowaDevice $device): array
    {
        $device = $this->ensureRemoteDevice($store, $device);

        if ($device->isConnected()) {
            return [
                'already_connected' => true,
                'qr' => null,
                'expires_in' => 0,
                'phone' => $device->phone,
            ];
        }

        $client = $this->clientFor($device);
        $pairing = $client->startQrPairing($device->deviceId);

        if ($pairing->qrLink === null || trim($pairing->qrLink) === '') {
            throw GowaDeviceException::qrUnavailable();
        }

        $image = $client->fetchQrImage($this->normalizeQrLink($pairing->qrLink, $client));

        return [
            'already_connected' => false,
            'qr' => 'data:'.$image['content_type'].';base64,'.base64_encode($image['body']),
            'expires_in' => $this->qrTtl($pairing),
            'phone' => null,
        ];
    }

    /**
     * @return array{already_connected: bool, pair_code: string|null, phone: string|null}
     */
    public function startCode(GowaDeviceStore $store, GowaDevice $device, string $phone): array
    {
        $device = $this->ensureRemoteDevice($store, $device);

        if ($device->isConnected()) {
            return [
                'already_connected' => true,
                'pair_code' => null,
                'phone' => $device->phone,
            ];
        }

        $pairing = $this->clientFor($device)->startCodePairing(
            $device->deviceId,
            PhoneNumber::digits($phone) ?? '',
        );

        if ($pairing->pairCode === null || trim($pairing->pairCode) === '') {
            throw GowaDeviceException::pairingCodeUnavailable();
        }

        return [
            'already_connected' => false,
            'pair_code' => trim($pairing->pairCode),
            'phone' => null,
        ];
    }

    public function updateWebhook(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        return $this->ensureRemoteDevice($store, $device);
    }

    public function logout(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        if ($device->deviceId !== '') {
            $client = $this->clientFor($device);

            try {
                $client->logout($device->deviceId);
            } catch (GowaRequestException $exception) {
                $code = $exception->statusCode;

                // Logout is idempotent: already logged-out and missing devices
                // answer 4xx, or 500 "not found" on GOWA v9.
                if (! (($code !== null && $code >= 400 && $code < 500) || self::isDeviceNotFound($exception))) {
                    throw GowaDeviceException::logoutFailed();
                }
            } catch (Throwable) {
                throw GowaDeviceException::logoutFailed();
            }
        }

        $updated = $device->with(status: GowaDeviceStatus::Disconnected, clearPhone: true);
        $store->save($updated);

        return $updated;
    }

    /**
     * Disconnect the number, delete its slot on GOWA, and permanently delete the
     * local record. When GOWA cannot complete the cleanup nothing local is
     * deleted, so the user can simply try again.
     */
    public function remove(GowaDeviceStore $store, GowaDevice $device): void
    {
        $this->logout($store, $device);

        $this->deleteRemoteDevice($device);

        $store->delete($device);
    }

    public function sendTest(GowaDevice $device, string $phone, ?string $message = null): string
    {
        $recipient = trim($phone);
        $body = trim((string) $message);

        if ($recipient === '') {
            throw GowaDeviceException::testMessageFailed();
        }

        if ($device->deviceId === '') {
            throw GowaDeviceException::missingDeviceId();
        }

        $sent = $this->clientFor($device)->sendText(
            $device->deviceId,
            PhoneNumber::recipient($recipient),
            $body !== '' ? $body : self::defaultTestMessage(),
        );

        return $sent->providerMessageId;
    }

    /**
     * Register the remote slot on first use and keep its webhook current.
     */
    private function ensureRemoteDevice(GowaDeviceStore $store, GowaDevice $device): GowaDevice
    {
        if ($device->deviceId === '') {
            throw GowaDeviceException::missingDeviceId();
        }

        if ($device->webhookSecret === null || $device->webhookSecret === '') {
            $device = $store->ensureWebhookSecret($device);
        }

        if ($device->webhookSecret === null || $device->webhookSecret === '') {
            throw GowaDeviceException::missingWebhookSecret();
        }

        $webhookUrl = $store->webhookUrl($device);
        $remote = $this->remoteDevice($device);
        $client = $this->clientFor($device);

        if ($remote === null) {
            $remote = $client->createDevice(
                deviceId: $device->deviceId,
                webhookUrl: $webhookUrl,
                webhookSecret: $device->webhookSecret,
                events: $this->webhookEvents(),
                insecureSkipVerify: $this->insecureSkipVerify(),
            );
        } else {
            $client->updateWebhook(
                deviceId: $device->deviceId,
                webhookUrl: $webhookUrl,
                webhookSecret: $device->webhookSecret,
                events: $this->webhookEvents(),
                insecureSkipVerify: $this->insecureSkipVerify(),
            );
        }

        if (! self::isDevicePaired($remote)) {
            $updated = $device->with(status: GowaDeviceStatus::Disconnected, clearPhone: true);
            $store->save($updated);

            return $updated;
        }

        $updated = $device->with(status: GowaDeviceStatus::Connected, phone: self::remotePhone($remote));
        $store->save($updated);
        $store->activate($updated);

        return $updated;
    }

    private static function remotePhone(?Device $remote): ?string
    {
        if (! $remote instanceof Device) {
            return null;
        }

        if ($remote->phone !== null && trim($remote->phone) !== '') {
            return trim($remote->phone);
        }

        if ($remote->jid === null || trim($remote->jid) === '') {
            return null;
        }

        return PhoneNumber::fromJid($remote->jid);
    }

    private function remoteDevice(GowaDevice $device): ?Device
    {
        if ($device->deviceId === '') {
            throw GowaDeviceException::missingDeviceId();
        }

        try {
            return $this->clientFor($device)->device($device->deviceId);
        } catch (GowaRequestException $exception) {
            if (self::isDeviceNotFound($exception)) {
                return null;
            }

            throw $exception;
        }
    }

    private function deleteRemoteDevice(GowaDevice $device): void
    {
        if ($device->deviceId === '') {
            return;
        }

        try {
            $this->clientFor($device)->deleteDevice($device->deviceId);
        } catch (GowaRequestException $exception) {
            if (! self::isDeviceNotFound($exception)) {
                throw GowaDeviceException::removeFailed();
            }
        } catch (Throwable) {
            throw GowaDeviceException::removeFailed();
        }
    }

    private function clientFor(GowaDevice $device): GowaClient
    {
        return $this->clients->forDevice($device);
    }

    private function normalizeQrLink(string $qrLink, GowaClient $client): string
    {
        $trimmed = trim($qrLink);

        if ($trimmed === '') {
            return $trimmed;
        }

        $baseUrl = $client->config->getNormalizedBaseUrl();

        if (str_starts_with($trimmed, '/')) {
            return $baseUrl.$trimmed;
        }

        $qrParts = parse_url($trimmed);
        $baseParts = parse_url($baseUrl);

        if (! is_array($qrParts) || ! is_array($baseParts)) {
            return $trimmed;
        }

        $qrHost = mb_strtolower((string) ($qrParts['host'] ?? ''));
        $baseHost = mb_strtolower((string) ($baseParts['host'] ?? ''));
        $qrPath = (string) ($qrParts['path'] ?? '');
        $loopbacks = ['localhost', '127.0.0.1', '0.0.0.0'];

        if (
            $qrHost !== ''
            && $qrHost !== $baseHost
            && str_starts_with($qrPath, '/statics/')
            && in_array($qrHost, $loopbacks, true)
        ) {
            $query = isset($qrParts['query']) && $qrParts['query'] !== '' ? '?'.$qrParts['query'] : '';

            return $baseUrl.$qrPath.$query;
        }

        return $trimmed;
    }

    private function qrTtl(Pairing $pairing): int
    {
        return max(5, $this->intValue(
            $pairing->raw['qr_duration'] ?? null,
            (int) config('filament-gowa.pairing.qr_ttl_seconds', 30),
        ));
    }

    /**
     * @return list<string>
     */
    private function webhookEvents(): array
    {
        $events = config('filament-gowa.webhook.events');

        if (! is_array($events)) {
            return [];
        }

        $filtered = [];

        foreach ($events as $event) {
            if (is_string($event) && $event !== '') {
                $filtered[] = $event;
            }
        }

        return $filtered;
    }

    private function insecureSkipVerify(): bool
    {
        return (bool) config('filament-gowa.webhook.insecure_skip_verify', false);
    }

    private function intValue(mixed $value, int $default): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : $default;
    }
}
