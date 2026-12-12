<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Contracts;

use Siddiqar\FilamentGowa\Dto\InboxConversationDetail;

/**
 * Optional inbox capability: the application can expose contact and order
 * context for the active conversation, plus a customer conversion action.
 */
interface ProvidesInboxConversationDetails
{
    public function conversationDetail(string $conversationId): ?InboxConversationDetail;

    public function convertConversationToCustomer(string $conversationId): bool;
}
