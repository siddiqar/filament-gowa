<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Services;

use Gowa\Sdk\GowaClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Siddiqar\FilamentGowa\Dto\GowaContact;
use Siddiqar\FilamentGowa\Exceptions\GowaContactSyncException;

/**
 * Reads the person contacts of one GOWA device.
 *
 * GOWA exposes `GET /user/my/contacts/detailed` (names split into fields) and
 * the older `GET /user/my/contacts` (one preferred name). The SDK installed
 * here does not wrap either endpoint, so the request is built from the same
 * per-account client configuration the device page already uses.
 *
 * The device id is always supplied by the host's device store and sent as
 * `X-Device-Id`, so GOWA resolves the contact store of that device.
 */
final readonly class GowaContactReader
{
    public function __construct(private GowaClient $client) {}

    /**
     * @return list<GowaContact>
     */
    public function read(string $deviceId): array
    {
        $deviceId = trim($deviceId);

        if ($deviceId === '' || preg_match('/[\x00-\x1F\x7F]/', $deviceId) === 1) {
            throw new InvalidArgumentException('A valid GOWA device id is required.');
        }

        $response = $this->get($deviceId, 'user/my/contacts/detailed');

        // Older GOWA servers only have the compact endpoint. Both are scoped
        // by the same X-Device-Id header.
        if (in_array($response->status(), [404, 405], true)) {
            $response = $this->get($deviceId, 'user/my/contacts');
        }

        if ($response->failed()) {
            $this->throwForResponse($response);
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw GowaContactSyncException::fetchFailed();
        }

        $code = $payload['code'] ?? null;

        if (is_string($code) && strtoupper($code) !== 'SUCCESS') {
            $this->throwForMessage(is_string($payload['message'] ?? null) ? $payload['message'] : '');
        }

        $results = $payload['results'] ?? [];
        $rows = [];

        if (is_array($results)) {
            if (is_array($results['data'] ?? null)) {
                $rows = $results['data'];
            } elseif (array_is_list($results)) {
                $rows = $results;
            }
        }

        $contacts = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $contact = $this->contact($row);

            if ($contact instanceof GowaContact) {
                $contacts[] = $contact;
            }
        }

        return $contacts;
    }

    private function get(string $deviceId, string $path): Response
    {
        return Http::baseUrl($this->client->config->getNormalizedBaseUrl())
            ->withBasicAuth($this->client->config->username, $this->client->config->password)
            ->timeout($this->client->config->timeout)
            ->acceptJson()
            ->withHeaders(['X-Device-Id' => $deviceId])
            ->get($path);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function contact(array $row): ?GowaContact
    {
        $jid = is_string($row['jid'] ?? null) ? trim($row['jid']) : '';

        if ($jid === '' || ! str_contains($jid, '@')) {
            return null;
        }

        $server = strtolower((string) substr($jid, strrpos($jid, '@') + 1));

        // Groups, broadcast lists, newsletters, and LIDs are not phone-keyed
        // contacts and must never become directory profiles through this sync.
        if ($server !== 's.whatsapp.net') {
            return null;
        }

        $names = [];

        foreach (['full_name', 'first_name', 'business_name', 'push_name', 'name'] as $field) {
            $value = $row[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $names[] = trim($value);
            }
        }

        $names = array_values(array_unique($names));

        return new GowaContact(
            jid: $jid,
            name: $names[0] ?? null,
            aliases: $names,
        );
    }

    private function throwForResponse(Response $response): never
    {
        $message = '';

        try {
            $payload = $response->json();
            $message = is_array($payload) && is_string($payload['message'] ?? null)
                ? $payload['message']
                : '';
        } catch (\Throwable) {
            // Keep the generic user-facing error when the body is not JSON.
        }

        Log::warning('gowa.contact_sync.fetch_failed', [
            'status' => $response->status(),
            'message' => $message,
        ]);

        $this->throwForMessage($message);
    }

    private function throwForMessage(string $message): never
    {
        $haystack = mb_strtolower($message);

        if (
            str_contains($haystack, 'not log')
            || str_contains($haystack, 'not connect')
            || str_contains($haystack, 'not found')
        ) {
            throw GowaContactSyncException::notConnected();
        }

        throw GowaContactSyncException::fetchFailed();
    }
}
