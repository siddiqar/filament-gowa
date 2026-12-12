<?php

declare(strict_types=1);

use Gowa\Sdk\Config;
use Gowa\Sdk\Dto\Device;
use Gowa\Sdk\GowaClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceException;
use Siddiqar\FilamentGowa\Services\GowaDeviceService;
use Siddiqar\FilamentGowa\Tests\Fixtures\FakeGowaDeviceStore;

/**
 * @param  array<int, mixed>  $responses
 * @param  array<int, array{request: RequestInterface}>  $history
 */
function gowaClientWith(array $responses, array &$history): GowaClient
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return new GowaClient(
        new Config('https://gowa.test', 'reken', 'secret', 15),
        handler: $stack,
    );
}

/**
 * @param  array<string, mixed>  $body
 */
function gowaJsonResponse(int $status, array $body): Response
{
    return new Response(
        $status,
        ['Content-Type' => 'application/json'],
        json_encode($body, JSON_THROW_ON_ERROR),
    );
}

function gowaTenantDevice(): GowaDevice
{
    return new GowaDevice(
        id: 'channel-1',
        deviceId: 'tenant-device',
        label: 'WhatsApp Tenant',
        webhookSecret: 'tenant-webhook-secret',
    );
}

it('treats connected without a jid or phone as unpaired', function (): void {
    expect(GowaDeviceService::isDevicePaired(new Device('tenant-device', 'Tenant', 'connected')))->toBeFalse()
        ->and(GowaDeviceService::isDevicePaired(new Device('tenant-device', 'Tenant', 'connected', jid: '6281@s.whatsapp.net')))->toBeTrue()
        ->and(GowaDeviceService::isDevicePaired(new Device('tenant-device', 'Tenant', 'logged_in')))->toBeTrue();
});

it('persists a live connected status', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => [
                'device' => [
                    'id' => 'tenant-device',
                    'state' => 'connected',
                    'jid' => '6281234567890@s.whatsapp.net',
                    'phone' => '6281234567890',
                ],
            ],
        ]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $device = $service->refresh($store, gowaTenantDevice());

    expect($device->status)->toBe(GowaDeviceStatus::Connected)
        ->and($device->phone)->toBe('6281234567890')
        ->and($store->activated)->toBeTrue()
        ->and($store->current?->status)->toBe(GowaDeviceStatus::Connected)
        ->and((string) $history[0]['request']->getUri())->toBe('https://gowa.test/devices/tenant-device');
});

it('treats gowa 500 not found as a disconnected device', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(500, [
            'code' => 'DEVICE_NOT_FOUND',
            'message' => 'device tenant-device not found',
        ]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $device = $service->refresh($store, gowaTenantDevice());

    expect($device->status)->toBe(GowaDeviceStatus::Disconnected)
        ->and($store->saveCalls)->toBe(1);
});

it('registers the device, rewrites a loopback qr url, and returns the qr image', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(404, []),
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => ['id' => 'tenant-device', 'state' => 'disconnected'],
        ]),
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => [
                'qr_link' => 'http://localhost:3000/statics/qr.png',
                'qr_duration' => 45,
            ],
        ]),
        new Response(200, ['Content-Type' => 'image/png'], 'qr-bytes'),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $pairing = $service->startQr($store, gowaTenantDevice());

    expect($pairing['already_connected'])->toBeFalse()
        ->and($pairing['qr'])->toBe('data:image/png;base64,'.base64_encode('qr-bytes'))
        ->and($pairing['expires_in'])->toBe(45)
        ->and((string) $history[1]['request']->getUri())->toBe('https://gowa.test/devices')
        ->and((string) $history[3]['request']->getUri())->toBe('https://gowa.test/statics/qr.png');

    $createBody = json_decode((string) $history[1]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($createBody['device_id'])->toBe('tenant-device')
        ->and($createBody['webhook_secret'])->toBe('tenant-webhook-secret')
        ->and($createBody['webhook_url'])->toBe($store->webhookUrl);
});

it('normalizes the pairing phone number to 62 digits', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(404, []),
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => ['id' => 'tenant-device', 'state' => 'disconnected'],
        ]),
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => ['pair_code' => '87654321'],
        ]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $pairing = $service->startCode($store, gowaTenantDevice(), '0812-3456-7890');

    expect($pairing['pair_code'])->toBe('87654321')
        ->and($history[2]['request']->getUri()->getPath())->toBe('/devices/tenant-device/login/code');

    parse_str($history[2]['request']->getUri()->getQuery(), $query);

    expect($query['phone'])->toBe('6281234567890');
});

it('treats an already logged out device as a successful logout', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(500, [
            'code' => 'DEVICE_NOT_FOUND',
            'message' => 'device tenant-device not found',
        ]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $device = $service->logout($store, gowaTenantDevice());

    expect($device->status)->toBe(GowaDeviceStatus::Disconnected)
        ->and($store->current?->status)->toBe(GowaDeviceStatus::Disconnected);
});

it('surfaces a hard logout failure', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(500, [
            'code' => 'INTERNAL',
            'message' => 'boom',
        ]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    expect(fn () => $service->logout($store, gowaTenantDevice()))
        ->toThrow(GowaDeviceException::class);
});

it('sends a test message to a normalized whatsapp jid', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => ['message_id' => 'wamid.test'],
        ]),
    ], $history);

    $service = new GowaDeviceService($client);

    $messageId = $service->sendTest(gowaTenantDevice(), '0812-3456-7890');

    expect($messageId)->toBe('wamid.test');

    $body = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($body['phone'])->toBe('6281234567890@s.whatsapp.net')
        ->and($body['message'])->toBe('Pesan uji dari Laravel. Koneksi WhatsApp berhasil.');
});

it('re-pairs a device whose stored status is stale connected', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => [
                'device' => [
                    'id' => 'tenant-device',
                    'state' => 'connected',
                ],
            ],
        ]),
        gowaJsonResponse(200, ['code' => 'SUCCESS', 'results' => []]),
        gowaJsonResponse(200, [
            'code' => 'SUCCESS',
            'results' => [
                'qr_link' => 'https://gowa.test/statics/qr.png',
                'qr_duration' => 30,
            ],
        ]),
        new Response(200, ['Content-Type' => 'image/png'], 'qr-bytes'),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(
        gowaTenantDevice()->with(status: GowaDeviceStatus::Connected, phone: '6281234567890'),
    );

    $service = new GowaDeviceService($client);

    $pairing = $service->startQr($store, $store->device());

    expect($pairing['already_connected'])->toBeFalse()
        ->and($pairing['qr'])->not->toBeNull()
        ->and($store->current?->status)->toBe(GowaDeviceStatus::Disconnected);
});

it('removes a device by logging out, deleting the remote slot, and deleting the local record', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(200, ['code' => 'SUCCESS', 'results' => []]),
        gowaJsonResponse(200, ['code' => 'SUCCESS', 'results' => []]),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());
    $service = new GowaDeviceService($client);

    $service->remove($store, gowaTenantDevice());

    expect($store->deleted)->toBeTrue()
        ->and($store->provisionCalls)->toBe(0)
        ->and($store->device())->toBeNull()
        ->and((string) $history[0]['request']->getUri())->toBe('https://gowa.test/devices/tenant-device/logout')
        ->and((string) $history[1]['request']->getUri())->toBe('https://gowa.test/devices/tenant-device');
});

it('keeps the local record when the remote slot cannot be deleted', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(200, ['code' => 'SUCCESS', 'results' => []]),
        gowaJsonResponse(503, ['code' => 'UNAVAILABLE', 'message' => 'gateway down']),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());

    expect(fn () => (new GowaDeviceService($client))->remove($store, gowaTenantDevice()))
        ->toThrow(GowaDeviceException::class);

    expect($store->deleted)->toBeFalse();
});

it('treats an already deleted remote slot as removed', function (): void {
    $history = [];
    $client = gowaClientWith([
        gowaJsonResponse(500, ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'device tenant-device not found']),
        gowaJsonResponse(500, ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'device tenant-device not found']),
    ], $history);

    $store = (new FakeGowaDeviceStore)->withDevice(gowaTenantDevice());

    (new GowaDeviceService($client))->remove($store, gowaTenantDevice());

    expect($store->deleted)->toBeTrue();
});
