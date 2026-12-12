<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * Contact and order context for one inbox conversation, rendered inside the
 * detail slide-over without leaving the conversation.
 */
final readonly class InboxConversationDetail
{
    /**
     * @param  list<InboxOrderSummary>  $orders
     */
    public function __construct(
        public string $contactName,
        public ?string $contactPhone = null,
        public ?string $contactEmail = null,
        public ?string $contactAddress = null,
        public ?string $partyId = null,
        public ?string $partyName = null,
        public ?string $partyUrl = null,
        public bool $partyIsBlacklisted = false,
        public bool $canConvertToCustomer = false,
        public ?InboxOrderSummary $activeOrder = null,
        public array $orders = [],
    ) {}
}
