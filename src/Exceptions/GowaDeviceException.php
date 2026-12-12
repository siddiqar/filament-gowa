<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Exceptions;

use RuntimeException;
use Siddiqar\FilamentGowa\Support\UserFacingError;

final class GowaDeviceException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self('Layanan WhatsApp belum dikonfigurasi. Hubungi '.UserFacingError::supportContact().'.');
    }

    public static function missingDeviceId(): self
    {
        return new self('Perangkat WhatsApp platform belum dikonfigurasi. Hubungi '.UserFacingError::supportContact().'.');
    }

    public static function missingWebhookSecret(): self
    {
        return new self('Konfigurasi webhook WhatsApp platform belum lengkap. Hubungi '.UserFacingError::supportContact().'.');
    }

    public static function qrUnavailable(): self
    {
        return new self('Kode QR WhatsApp tidak tersedia. Coba lagi atau hubungi '.UserFacingError::supportContact().'.');
    }

    public static function pairingCodeUnavailable(): self
    {
        return new self('Kode tautan WhatsApp tidak tersedia. Coba lagi atau hubungi '.UserFacingError::supportContact().'.');
    }

    public static function logoutFailed(): self
    {
        return new self('Perangkat belum dapat diputus. Coba lagi atau hubungi '.UserFacingError::supportContact().'.');
    }

    public static function removeFailed(): self
    {
        return new self('Nomor WhatsApp belum dapat dihapus dari layanan. Tidak ada data yang dihapus; coba lagi atau hubungi '.UserFacingError::supportContact().'.');
    }

    public static function testMessageFailed(): self
    {
        return new self('Pesan uji tidak dapat dikirim. Pastikan nomor tujuan valid dan perangkat WhatsApp terhubung.');
    }
}
