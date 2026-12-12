<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Contracts;

/**
 * Optional inbox capability: draft a reply suggestion for a conversation.
 */
interface SuggestsInboxReplies
{
    public function suggestReply(string $conversationId): ?string;
}
