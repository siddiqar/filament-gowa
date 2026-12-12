<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Services;

use Gowa\Sdk\Config;
use Gowa\Sdk\GowaClient;
use Illuminate\Support\Facades\Http;
use Siddiqar\FilamentGowa\Dto\GowaConnection;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Exceptions\GowaDeviceException;

/**
 * Builds fresh GOWA SDK clients per connection so global and BYO servers never
 * share credentials or connection state across Octane requests.
 */
final readonly class GowaClientFactory
{
    public function __construct(private ?GowaClient $override = null) {}

    public function forConnection(?GowaConnection $connection = null): GowaClient
    {
        if ($this->override instanceof GowaClient) {
            return $this->override;
        }

        $resolved = $connection ?? GowaConnection::fromConfig();

        if (! $resolved->isConfigured()) {
            throw GowaDeviceException::notConfigured();
        }

        $baseUrl = trim($resolved->baseUrl);

        return new GowaClient(
            new Config(
                baseUrl: $baseUrl,
                username: $resolved->username,
                password: $resolved->password,
                timeout: max(1, $resolved->timeout),
            ),
            handler: Http::baseUrl($baseUrl)->buildHandlerStack(),
        );
    }

    public function forDevice(GowaDevice $device): GowaClient
    {
        return $this->forConnection($device->connection);
    }
}
