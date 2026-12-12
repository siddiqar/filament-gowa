<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * One page of inbox conversations.
 */
final readonly class InboxConversationPage
{
    /**
     * @param  list<InboxConversation>  $conversations
     */
    public function __construct(
        public array $conversations = [],
        public bool $hasMore = false,
    ) {}
}
