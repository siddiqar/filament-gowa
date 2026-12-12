<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Dto;

/**
 * What the signed-in staff member may do in the inbox right now.
 */
final readonly class InboxPermissions
{
    public function __construct(
        public bool $send = false,
        public bool $manage = false,
        public bool $attach = false,
        public bool $location = false,
    ) {}
}
