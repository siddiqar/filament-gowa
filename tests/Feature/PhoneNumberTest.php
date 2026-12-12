<?php

declare(strict_types=1);

use Siddiqar\FilamentGowa\Support\PhoneNumber;

it('normalizes local numbers to configured country code digits', function (): void {
    config(['filament-gowa.default_country_code' => '62']);

    expect(PhoneNumber::digits('0812-3456-7890'))->toBe('6281234567890')
        ->and(PhoneNumber::digits('+62 812 3456 7890'))->toBe('6281234567890')
        ->and(PhoneNumber::digits('6281234567890:12@s.whatsapp.net'))->toBe('6281234567890')
        ->and(PhoneNumber::digits('   '))->toBeNull();
});

it('preserves explicit jids when building recipients', function (): void {
    expect(PhoneNumber::recipient('6281234567890@s.whatsapp.net'))->toBe('6281234567890@s.whatsapp.net')
        ->and(PhoneNumber::recipient('0812-3456-7890'))->toBe('6281234567890');
});

it('extracts raw digits from jids without rewriting leading zeroes', function (): void {
    expect(PhoneNumber::fromJid('6281234567890:4@s.whatsapp.net'))->toBe('6281234567890')
        ->and(PhoneNumber::fromJid(null))->toBeNull();
});
