<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Support;

use Carbon\CarbonImmutable;
use Gowa\Sdk\Security\WebhookSignature;
use Gowa\Sdk\Webhook\Dto\IncomingAck;
use Gowa\Sdk\Webhook\Dto\IncomingMessage;
use Gowa\Sdk\Webhook\WebhookEvent;
use Gowa\Sdk\Webhook\WebhookParser;

/**
 * Pure GOWA v9 webhook signature verification and payload normalization.
 */
final class GowaWebhook
{
    public static function verifySignature(string $rawBody, string $signature, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        return WebhookSignature::verify($rawBody, $signature, $secret);
    }

    public static function parse(string $rawBody): WebhookEvent
    {
        return WebhookParser::parse($rawBody);
    }

    public static function matchesDevice(WebhookEvent $event, ?string $expectedDeviceId): bool
    {
        $expected = trim((string) $expectedDeviceId);

        if ($expected === '') {
            return true;
        }

        // GOWA v9.7 sends the operator-facing session id (the id registered via
        // POST /devices) in `session_id`, while `device_id` carries the WhatsApp
        // JID. Older payloads only sent `device_id`, so both are accepted.
        foreach ([$event->sessionId, $event->deviceId] as $candidate) {
            $candidate = trim((string) $candidate);

            if ($candidate === '') {
                continue;
            }

            if (hash_equals($expected, $candidate)) {
                return true;
            }

            $atPosition = strpos($candidate, '@');
            $candidateUser = $atPosition === false ? $candidate : substr($candidate, 0, $atPosition);

            if ($candidateUser !== '' && hash_equals($expected, $candidateUser)) {
                return true;
            }
        }

        return false;
    }

    public static function isPersonalMessage(?IncomingMessage $message): bool
    {
        if ($message === null || $message->isGroup) {
            return false;
        }

        $chatId = strtolower($message->chatId);

        if (
            str_ends_with($chatId, '@broadcast')
            || str_ends_with($chatId, '@newsletter')
            || str_starts_with($chatId, 'status@')
        ) {
            return false;
        }

        return trim($message->phone) !== '';
    }

    public static function normalizeMessageType(IncomingMessage $message): string
    {
        return match ($message->type) {
            'location', 'live_location' => 'location',
            'image', 'sticker' => 'image',
            'video', 'video_note' => 'video',
            'audio' => 'audio',
            'document' => 'document',
            default => 'text',
        };
    }

    public static function normalizeAckStatus(IncomingAck $ack): ?string
    {
        if ($ack->isDelivered()) {
            return 'delivered';
        }

        if ($ack->isRead()) {
            return 'read';
        }

        $receipt = $ack->receiptType;
        $numeric = is_numeric($receipt) ? (int) $receipt : null;

        return match (true) {
            in_array($receipt, ['failed', 'error'], true), $numeric === -1 => 'failed',
            in_array($receipt, ['sent', 'server-ack', 'ack'], true), $numeric === 1, $numeric === 2 => 'sent',
            $numeric === 3 => 'delivered',
            $numeric === 4, $numeric === 5 => 'read',
            default => null,
        };
    }

    /**
     * @return array{lat: float, lng: float, maps_url: string}|null
     */
    public static function normalizeLocation(IncomingMessage $message): ?array
    {
        $location = $message->location();

        if ($location === null) {
            return null;
        }

        return [
            'lat' => $location->latitude,
            'lng' => $location->longitude,
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query='
                .$location->latitude.','.$location->longitude,
        ];
    }

    public static function parseTimestamp(?string $timestamp): ?CarbonImmutable
    {
        if ($timestamp === null || trim($timestamp) === '') {
            return null;
        }

        $value = trim($timestamp);

        if (is_numeric($value)) {
            $seconds = (int) $value;

            if (strlen($value) > 12) {
                $seconds = (int) floor($seconds / 1000);
            }

            return CarbonImmutable::createFromTimestamp($seconds);
        }

        return rescue(static fn (): CarbonImmutable => CarbonImmutable::parse($value), null, false);
    }
}
