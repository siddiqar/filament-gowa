<?php

declare(strict_types=1);

use Gowa\Sdk\Config;
use Gowa\Sdk\GowaClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Siddiqar\FilamentGowa\Services\GowaContactReader;

function gowaContactReader(): GowaContactReader
{
    return new GowaContactReader(new GowaClient(new Config(
        baseUrl: 'https://gowa.test',
        username: 'reken',
        password: 'secret',
    )));
}

it('reads detailed person contacts with the device header', function (): void {
    Http::fake([
        'https://gowa.test/user/my/contacts/detailed' => Http::response([
            'code' => 'SUCCESS',
            'message' => 'Success get detailed contacts',
            'results' => [
                'data' => [
                    [
                        'jid' => '6281111111111@s.whatsapp.net',
                        'full_name' => 'Sari Pelanggan',
                        'push_name' => 'Sari',
                    ],
                    [
                        'jid' => '6281111111111:12@s.whatsapp.net',
                        'first_name' => 'Sari',
                    ],
                    ['jid' => '120363000000000000@g.us', 'name' => 'Grup Internal'],
                    ['jid' => '987654321@lid', 'name' => 'Kontak LID'],
                ],
            ],
        ]),
    ]);

    $contacts = gowaContactReader()->read('device-1');

    expect($contacts)->toHaveCount(2)
        ->and($contacts[0]->jid)->toBe('6281111111111@s.whatsapp.net')
        ->and($contacts[0]->name)->toBe('Sari Pelanggan')
        ->and($contacts[0]->aliases)->toBe(['Sari Pelanggan', 'Sari'])
        ->and($contacts[1]->jid)->toBe('6281111111111:12@s.whatsapp.net');

    Http::assertSent(static fn (Request $request): bool => $request->hasHeader('X-Device-Id', 'device-1')
        && $request->url() === 'https://gowa.test/user/my/contacts/detailed');
});

it('falls back to the compact contacts endpoint on older servers', function (): void {
    Http::fake([
        'https://gowa.test/user/my/contacts/detailed' => Http::response([
            'code' => 'NOT_FOUND',
            'message' => 'not found',
        ], 404),
        'https://gowa.test/user/my/contacts' => Http::response([
            'code' => 'SUCCESS',
            'message' => 'Success get list contacts',
            'results' => [
                'data' => [
                    ['jid' => '6282222222222@s.whatsapp.net', 'name' => 'Budi Lama'],
                ],
            ],
        ]),
    ]);

    $contacts = gowaContactReader()->read('device-1');

    expect($contacts)->toHaveCount(1)
        ->and($contacts[0]->name)->toBe('Budi Lama');
});

it('rejects an empty device id before making a request', function (): void {
    Http::fake();

    expect(fn (): array => gowaContactReader()->read(' '))
        ->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});
