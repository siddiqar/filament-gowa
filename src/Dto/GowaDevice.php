<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;

/**
 * One GOWA device slot in either scope.
 */
final readonly class GowaDevice
{
    public function __construct(
        public string $id,
        public string $deviceId,
        public string $label,
        public GowaDeviceStatus $status = GowaDeviceStatus::Disconnected,
        public ?string $phone = null,
        public ?string $webhookSecret = null,
        public bool $isActive = false,
        public ?GowaConnection $connection = null,
    ) {}

    public function with(
        ?string $deviceId = null,
        ?string $label = null,
        ?GowaDeviceStatus $status = null,
        ?string $phone = null,
        bool $clearPhone = false,
        ?string $webhookSecret = null,
        ?bool $isActive = null,
        ?GowaConnection $connection = null,
    ): self {
        return new self(
            id: $this->id,
            deviceId: $deviceId ?? $this->deviceId,
            label: $label ?? $this->label,
            status: $status ?? $this->status,
            phone: $clearPhone ? null : ($phone ?? $this->phone),
            webhookSecret: $webhookSecret ?? $this->webhookSecret,
            isActive: $isActive ?? $this->isActive,
            connection: $connection ?? $this->connection,
        );
    }

    public function isConnected(): bool
    {
        return $this->status === GowaDeviceStatus::Connected;
    }
}
