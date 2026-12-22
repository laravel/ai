<?php

use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Files\UntrustedUrl;

test('a remote file pointing at a blocked address is never fetched', function (string $url): void {
    Http::fake();

    expect(fn (): string => (new RemoteImage($url))->content())->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with([
    'metadata endpoint' => 'http://169.254.169.254/latest/meta-data/',
    'loopback' => 'http://127.0.0.1:8000/secret',
    'private range' => 'http://10.0.0.5/admin',
    'cgnat range' => 'http://100.64.1.1/',
    'localhost' => 'http://localhost/',
    'local suffix' => 'http://printer.local/',
    'trailing dot' => 'http://localhost./',
    'ipv6 loopback' => 'http://[::1]/',
    'ipv4 mapped ipv6' => 'http://[::ffff:10.0.0.1]/',
    'nat64 embedded ipv4' => 'http://[64:ff9b::a00:1]/',
    'local-use nat64' => 'http://[64:ff9b:1::a00:1]/',
    'unique local ipv6' => 'http://[fd00::1]/',
    'unsupported scheme' => 'ftp://example.com/file',
]);

test('a hostname resolving to a private address is blocked', function (): void {
    Http::fake();

    UntrustedUrl::resolveUsing(fn (): array => ['93.184.216.34', '169.254.169.254']);

    expect(fn (): string => (new RemoteImage('https://rebinding.example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});

test('the connection is pinned to the validated addresses', function (string $url, string $pin): void {
    $pinned = null;

    Http::fake(function (Request $request, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE];

        return Http::response('bytes');
    });

    (new RemoteImage($url))->content();

    expect($pinned)->toBe([$pin]);
})->with([
    'hostname' => ['https://example.com/photo.png', 'example.com:443:93.184.216.34'],
    'trailing dot' => ['https://example.com./photo.png', 'example.com.:443:93.184.216.34'],
]);

test('a public ip literal is fetched without pinning', function (string $url): void {
    $pinned = null;

    Http::fake(function (Request $request, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE];

        return Http::response('bytes');
    });

    expect((new RemoteImage($url))->content())->toBe('bytes')
        ->and($pinned)->toBe([]);
})->with([
    'ipv4' => 'http://93.184.216.34/photo.png',
    'nat64 embedded public ipv4' => 'http://[64:ff9b::808:808]/photo.png',
]);

test('an allowed host skips the private address check', function (): void {
    config(['ai.remote_files.allowed_hosts' => ['minio']]);

    UntrustedUrl::resolveUsing(fn (): array => ['172.18.0.2']);

    Http::fake(['minio:9000/*' => Http::response('bytes', 200)]);

    expect((new RemoteImage('http://minio:9000/bucket/photo.png'))->content())->toBe('bytes');
});

test('a redirect to a blocked address is not followed', function (): void {
    Http::fake([
        'example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
    ]);

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class);

    Http::assertSentCount(1);
});

test('a redirect to a public address is followed', function (): void {
    Http::fake([
        'example.com/photo.png' => Http::response('', 301, ['Location' => '/moved/photo.png']),
        'example.com/moved/*' => Http::response('bytes', 200),
    ]);

    expect((new RemoteImage('https://example.com/photo.png'))->content())->toBe('bytes');

    Http::assertSentCount(2);
});

test('too many redirects throws', function (): void {
    Http::fake(['example.com/*' => Http::response('', 302, ['Location' => 'https://example.com/again'])]);

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class, 'redirected too many times');

    Http::assertSentCount(6);
});

test('a body larger than the size limit is rejected', function (): void {
    config(['ai.remote_files.max_size' => 1]);

    Http::fake(function (Request $request, array $options) {
        if ($options['sink']->write(str_repeat('a', 1025)) === 0) {
            throw new ConnectionException('cURL error 23: Failure writing output to destination');
        }

        return Http::response('bytes');
    });

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class, 'exceeds the maximum size of 1 kilobytes');
});

test('a declared length larger than the size limit is rejected before the body is read', function (): void {
    config(['ai.remote_files.max_size' => 1]);

    $read = false;

    Http::fake(function (Request $request, array $options) use (&$read) {
        try {
            $options['on_headers'](new Psr7Response(200, ['Content-Length' => '1025']));
        } catch (RuntimeException $runtimeException) {
            throw new ConnectionException('An error was encountered during the on_headers event', 0, $runtimeException);
        }

        $read = true;

        return Http::response('bytes');
    });

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class, 'exceeds the maximum size of 1 kilobytes')
        ->and($read)->toBeFalse();
});

test('the size limit defaults to 100 megabytes', function (): void {
    Http::fake(function (Request $request, array $options) {
        try {
            $options['on_headers'](new Psr7Response(200, ['Content-Length' => (string) (100 * 1024 * 1024 + 1)]));
        } catch (RuntimeException $runtimeException) {
            throw new ConnectionException('An error was encountered during the on_headers event', 0, $runtimeException);
        }

        return Http::response('bytes');
    });

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(InvalidArgumentException::class, 'exceeds the maximum size of 102400 kilobytes');
});

test('a body within the size limit is fetched', function (): void {
    config(['ai.remote_files.max_size' => 1]);

    Http::fake(function (Request $request, array $options) {
        $options['on_headers'](new Psr7Response(200, ['Content-Length' => '1024']));

        if ($options['sink']->write(str_repeat('a', 1024)) === 0) {
            throw new ConnectionException('cURL error 23: Failure writing output to destination');
        }

        return Http::response('bytes');
    });

    expect((new RemoteImage('https://example.com/photo.png'))->content())->toBe('bytes');
});

test('a transport failure unrelated to the size limit is rethrown', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('cURL error 7: Failed to connect'));

    expect(fn (): string => (new RemoteImage('https://example.com/photo.png'))->content())
        ->toThrow(ConnectionException::class, 'Failed to connect');
});
