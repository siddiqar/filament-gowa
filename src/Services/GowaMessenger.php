<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Services;

use Closure;
use Gowa\Sdk\Dto\LocationPayload;
use Gowa\Sdk\Dto\MediaPayload;
use Gowa\Sdk\Dto\MediaType;
use Gowa\Sdk\Dto\MediaUpload;
use Gowa\Sdk\Dto\SentMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Siddiqar\FilamentGowa\Dto\GowaConnection;
use Siddiqar\FilamentGowa\Support\PhoneNumber;
use Symfony\Component\Mime\MimeTypes;

/**
 * Sends outbound messages and downloads inbound media via GOWA SDK.
 */
final readonly class GowaMessenger
{
    public function __construct(private GowaClientFactory $clients = new GowaClientFactory) {}

    public function sendText(
        string $deviceId,
        string $recipient,
        string $body,
        ?GowaConnection $connection = null,
    ): SentMessage {
        $text = trim($body);

        if ($text === '') {
            throw new InvalidArgumentException('Isi pesan tidak boleh kosong.');
        }

        return $this->clients
            ->forConnection($connection)
            ->sendText($deviceId, PhoneNumber::recipient($recipient), $text);
    }

    public function sendLocation(
        string $deviceId,
        string $recipient,
        float $latitude,
        float $longitude,
        ?GowaConnection $connection = null,
    ): SentMessage {
        return $this->clients
            ->forConnection($connection)
            ->sendLocation(
                $deviceId,
                PhoneNumber::recipient($recipient),
                new LocationPayload($latitude, $longitude),
            );
    }

    /**
     * @param  resource  $stream
     */
    public function sendMediaFromStream(
        string $deviceId,
        string $recipient,
        MediaType $type,
        mixed $stream,
        string $mimeType,
        string $filename,
        ?string $caption = null,
        ?GowaConnection $connection = null,
    ): SentMessage {
        try {
            return $this->clients
                ->forConnection($connection)
                ->sendMedia(
                    $deviceId,
                    PhoneNumber::recipient($recipient),
                    new MediaPayload(
                        $type,
                        MediaUpload::fromStream($stream, $mimeType, $filename),
                        $caption,
                    ),
                );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function sendMediaFromUrl(
        string $deviceId,
        string $recipient,
        MediaType $type,
        string $url,
        ?string $mimeType = null,
        ?string $filename = null,
        ?string $caption = null,
        ?GowaConnection $connection = null,
    ): SentMessage {
        return $this->clients
            ->forConnection($connection)
            ->sendMedia(
                $deviceId,
                PhoneNumber::recipient($recipient),
                new MediaPayload(
                    $type,
                    MediaUpload::fromUrl($url, $mimeType, $filename),
                    $caption,
                ),
            );
    }

    /**
     * Download an inbound media attachment into a temporary file, pass it as an
     * UploadedFile to `$consume`, and always clean up the temporary file.
     *
     * @template TResult
     *
     * @param  Closure(UploadedFile, string, string): TResult  $consume
     * @return TResult|null
     */
    public function downloadMedia(
        string $deviceId,
        string $recipient,
        string $externalMessageId,
        Closure $consume,
        ?GowaConnection $connection = null,
        string $fallbackName = 'whatsapp-media',
    ): mixed {
        $resolved = $connection ?? GowaConnection::fromConfig();
        $client = $this->clients->forConnection($resolved);

        $remote = $client->describeMedia(
            $deviceId,
            PhoneNumber::recipient($recipient),
            $externalMessageId,
        );

        if ($remote === null) {
            return null;
        }

        $filename = $this->fileName($remote->filename, $fallbackName, $remote->mimeType);
        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .'fg-media-'.Str::uuid7()->toString().'-'.$filename;

        try {
            $client->downloadMedia(
                $remote->url,
                $path,
                max(1, $resolved->mediaTimeout),
            );

            if (! is_file($path) || filesize($path) === 0) {
                return null;
            }

            $mime = $this->mimeType($remote->mimeType, $path);
            $file = new UploadedFile($path, $filename, $mime, null, true);

            return $consume($file, $filename, $mime);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function fileName(?string $name, string $fallback, ?string $mime): string
    {
        $value = trim((string) $name);

        if ($value === '') {
            $value = $fallback;
        }

        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?: 'whatsapp-media';

        if (! str_contains($value, '.')) {
            $value .= '.'.$this->extension($mime);
        }

        return Str::limit($value, 120, '');
    }

    private function extension(?string $mime): string
    {
        $normalized = strtolower(trim(Str::before((string) $mime, ';')));

        if ($normalized === '') {
            return 'bin';
        }

        return MimeTypes::getDefault()->getExtensions($normalized)[0] ?? 'bin';
    }

    private function mimeType(?string $mime, string $path): string
    {
        $mime = trim((string) $mime);

        if ($mime !== '' && str_contains($mime, '/')) {
            return $mime;
        }

        $detected = @mime_content_type($path);

        return is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
    }
}
