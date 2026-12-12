<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Support;

final class PhoneNumber
{
    /**
     * Normalize a WhatsApp phone or JID to the digits GOWA expects.
     */
    public static function digits(string $value, ?string $defaultCountryCode = null): ?string
    {
        $digits = self::rawDigits($value);

        if ($digits === null) {
            return null;
        }

        $countryCode = $defaultCountryCode !== null
            ? trim($defaultCountryCode)
            : trim((string) config('filament-gowa.default_country_code', '62'));

        if ($countryCode !== '' && str_starts_with($digits, '0')) {
            return $countryCode.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Keep an explicit JID or normalize a phone number into a GOWA recipient.
     */
    public static function recipient(string $value, ?string $defaultCountryCode = null): string
    {
        $trimmed = trim($value);

        if ($trimmed === '' || str_contains($trimmed, '@')) {
            return $trimmed;
        }

        return self::digits($trimmed, $defaultCountryCode) ?? $trimmed;
    }

    /**
     * Extract the raw phone digits from a JID without rewriting country codes.
     */
    public static function fromJid(?string $jid): ?string
    {
        if ($jid === null) {
            return null;
        }

        return self::rawDigits($jid);
    }

    private static function rawDigits(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, '@')) {
            $trimmed = explode('@', $trimmed, 2)[0];
        }

        if (str_contains($trimmed, ':')) {
            $trimmed = explode(':', $trimmed, 2)[0];
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        return $digits !== '' ? $digits : null;
    }
}
