<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * One raw person contact read from a GOWA device's contact store.
 *
 * The reader keeps only phone JIDs (`@s.whatsapp.net`); groups, broadcast
 * lists, newsletters, and LIDs are not phone-keyed contacts. Phone
 * normalization and matching belong to the host application's sync store.
 */
final readonly class GowaContact
{
    /**
     * @param  list<string>  $aliases
     */
    public function __construct(
        public string $jid,
        public ?string $name,
        public array $aliases = [],
    ) {}
}
