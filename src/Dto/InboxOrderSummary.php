<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * One order shown in the inbox conversation detail: the active order or a
 * historical entry with a link back to the tenant order page.
 */
final readonly class InboxOrderSummary
{
    public function __construct(
        public string $id,
        public string $code,
        public string $status,
        public string $statusLabel,
        public ?string $startsAt = null,
        public ?string $endsAt = null,
        public ?string $url = null,
        public int $totalAmount = 0,
        public int $outstandingAmount = 0,
        public bool $isActive = false,
        public bool $isLinked = false,
    ) {}
}
