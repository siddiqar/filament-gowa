<?php

declare(strict_types=1);

use Gowa\Sdk\Config;
use Gowa\Sdk\Dto\MediaType;
use Gowa\Sdk\GowaClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Psr\Http\Message\RequestInterface;
use Siddiqar\FilamentGowa\Services\GowaClientFactory;
use Siddiqar\FilamentGowa\Services\GowaMessenger;

/**
 * @param  array<int, mixed>  $responses
 * @param  array<int, array{request: RequestInterface}>  $history
 */
function messengerWith(array $responses, array &$history): GowaMessenger
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $client = new GowaClient(
        new Config('https://gowa.test', 'reken', 'secret', 15),
        handler: $stack,
    );

    return new GowaMessenger(new GowaClientFactory($client));
}

it('sends text and location messages through the sdk', function (): void {
    $history = [];
    $messenger = messengerWith([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'code' => 'SUCCESS',
            'results' => ['message_id' => 'wamid.text'],
        ], JSON_THROW_ON_ERROR)),
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'code' => 'SUCCESS',
            'results' => ['message_id' => 'wamid.loc'],
        ], JSON_THROW_ON_ERROR)),
    ], $history);

    $text = $messenger->sendText('dev-1', '081234567890', 'Halo');
    $loc = $messenger->sendLocation('dev-1', '081234567890', -6.2, 106.8);

    expect($text->providerMessageId)->toBe('wamid.text')
        ->and($loc->providerMessageId)->toBe('wamid.loc')
        ->and((string) $history[0]['request']->getUri())->toBe('https://gowa.test/send/message')
        ->and((string) $history[1]['request']->getUri())->toBe('https://gowa.test/send/location');
});

it('closes media streams after sending even on failure', function (): void {
    $history = [];
    $messenger = messengerWith([
        new Response(500, ['Content-Type' => 'application/json'], json_encode([
            'code' => 'ERR',
            'message' => 'failed',
        ], JSON_THROW_ON_ERROR)),
    ], $history);

    $stream = fopen('php://temp', 'r+b');
    expect($stream)->not->toBeFalse();
    fwrite($stream, 'pdf-bytes');
    rewind($stream);

    try {
        $messenger->sendMediaFromStream(
            deviceId: 'dev-1',
            recipient: '6281234567890',
            type: MediaType::Document,
            stream: $stream,
            mimeType: 'application/pdf',
            filename: 'invoice.pdf',
        );
    } catch (Throwable) {
        // Expected failure from 500 response.
    }

    expect(is_resource($stream))->toBeFalse();
});

it('downloads inbound media into a temporary UploadedFile and cleans it up', function (): void {
    $history = [];
    $messenger = messengerWith([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'code' => 'SUCCESS',
            'results' => [
                'file_path' => 'https://gowa.test/media/note.txt',
                'filename' => 'note.txt',
            ],
        ], JSON_THROW_ON_ERROR)),
        new Response(200, ['Content-Type' => 'text/plain'], 'hello-media-bytes'),
    ], $history);

    $capturedPath = null;
    $result = $messenger->downloadMedia(
        deviceId: 'dev-1',
        recipient: '081234567890',
        externalMessageId: 'wamid.in',
        consume: function (UploadedFile $file, string $filename, string $mime) use (&$capturedPath): string {
            $capturedPath = $file->getRealPath();

            return $filename.'|'.$mime.'|'.file_get_contents((string) $capturedPath);
        },
    );

    expect($result)->toBe('note.txt|text/plain|hello-media-bytes')
        ->and($capturedPath)->not->toBeFalse()
        ->and(is_file((string) $capturedPath))->toBeFalse();
});
