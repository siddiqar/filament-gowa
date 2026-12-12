<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * Connection settings for one GOWA server (global config or per-device BYO).
 */
final readonly class GowaConnection
{
    public function __construct(
        public string $baseUrl,
        public string $username = '',
        public string $password = '',
        public int $timeout = 15,
        public int $mediaTimeout = 30,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            baseUrl: trim((string) config('filament-gowa.connection.base_url', '')),
            username: (string) config('filament-gowa.connection.username', ''),
            password: (string) config('filament-gowa.connection.password', ''),
            timeout: max(1, (int) config('filament-gowa.connection.timeout', 15)),
            mediaTimeout: max(1, (int) config('filament-gowa.connection.media_timeout', 30)),
        );
    }

    public function isConfigured(): bool
    {
        return trim($this->baseUrl) !== '';
    }

    public function hasCredentials(): bool
    {
        return trim($this->baseUrl) !== ''
            && trim($this->username) !== ''
            && trim($this->password) !== '';
    }
}
