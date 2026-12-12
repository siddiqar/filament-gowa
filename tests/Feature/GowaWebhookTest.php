<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Gowa\Sdk\Webhook\Dto\IncomingAck;
use Gowa\Sdk\Webhook\Dto\IncomingMessage;
use Siddiqar\FilamentGowa\Support\GowaWebhook;

it('verifies hmac signatures and rejects empty secrets', function (): void {
    $body = '{"event":"message"}';
    $secret = 'webhook-secret';
    $sig = 'sha256='.hash_hmac('sha256', $body, $secret);

    expect(GowaWebhook::verifySignature($body, $sig, $secret))->toBeTrue()
        ->and(GowaWebhook::verifySignature($body, 'sha256=wrong', $secret))->toBeFalse()
        ->and(GowaWebhook::verifySignature($body, $sig, ''))->toBeFalse();
});

it('matches expected device ids against event device or session ids', function (): void {
    $event = GowaWebhook::parse(json_encode([
        'event' => 'message',
        'device_id' => 'device-a',
        'payload' => ['id' => 'm1', 'chat_id' => '6281@s.whatsapp.net'],
    ], JSON_THROW_ON_ERROR));

    expect(GowaWebhook::matchesDevice($event, 'device-a'))->toBeTrue()
        ->and(GowaWebhook::matchesDevice($event, 'device-b'))->toBeFalse()
        ->and(GowaWebhook::matchesDevice($event, null))->toBeTrue();

    $gowaV97 = GowaWebhook::parse(json_encode([
        'event' => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'session_id' => 'registered-device',
        'payload' => ['id' => 'm1', 'chat_id' => '6281@s.whatsapp.net'],
    ], JSON_THROW_ON_ERROR));

    expect(GowaWebhook::matchesDevice($gowaV97, 'registered-device'))->toBeTrue()
        ->and(GowaWebhook::matchesDevice($gowaV97, '628123456789'))->toBeTrue()
        ->and(GowaWebhook::matchesDevice($gowaV97, 'other-device'))->toBeFalse();
});

it('filters non-personal messages and maps message types', function (): void {
    $personal = new IncomingMessage(id: 'm1', chatId: '6281@s.whatsapp.net', phone: '6281', senderName: null, isEcho: false, type: 'image', body: null, isGroup: false);
    $group = new IncomingMessage(id: 'm2', chatId: '1203@g.us', phone: '6281', senderName: null, isEcho: false, type: 'text', body: null, isGroup: true);
    $broadcast = new IncomingMessage(id: 'm3', chatId: 'status@broadcast', phone: '6281', senderName: null, isEcho: false, type: 'text', body: null);

    expect(GowaWebhook::isPersonalMessage($personal))->toBeTrue()
        ->and(GowaWebhook::isPersonalMessage($group))->toBeFalse()
        ->and(GowaWebhook::isPersonalMessage($broadcast))->toBeFalse()
        ->and(GowaWebhook::normalizeMessageType($personal))->toBe('image');
});

it('normalizes gowa v9 ack receipts and timestamps', function (): void {
    expect(GowaWebhook::normalizeAckStatus(new IncomingAck(messageIds: ['1'], receiptType: '3')))->toBe('delivered')
        ->and(GowaWebhook::normalizeAckStatus(new IncomingAck(messageIds: ['1'], receiptType: '5')))->toBe('read')
        ->and(GowaWebhook::normalizeAckStatus(new IncomingAck(messageIds: ['1'], receiptType: '1')))->toBe('sent')
        ->and(GowaWebhook::normalizeAckStatus(new IncomingAck(messageIds: ['1'], receiptType: '-1')))->toBe('failed')
        ->and(GowaWebhook::parseTimestamp('1700000000000')?->getTimestamp())->toBe(1700000000)
        ->and(GowaWebhook::parseTimestamp('2026-01-01T00:00:00Z'))->toBeInstanceOf(CarbonImmutable::class);
});
