<?php

use Illuminate\Http\Client\PendingRequest;
use Laravel\Ai\Gateway\Concerns\CreatesClient;

function httpClient(array $headers = [], array $configuredHeaders = [], array $options = []): PendingRequest
{
    return (new class
    {
        use CreatesClient;

        public function client(array $headers, array $configuredHeaders, array $options): PendingRequest
        {
            return $this->createClient('https://example.com', $headers, $configuredHeaders, options: $options);
        }
    })->client($headers, $configuredHeaders, $options);
}

test('configured headers override defaults case insensitively', function (): void {
    $headers = httpClient(
        ['Authorization' => 'Bearer provider-key', 'Content-Type' => 'application/json'],
        [
            'authorization' => 'Bearer proxy-token',
            'X-Session-Affinity' => 'discarded',
            'x-session-affinity' => 'abc-123',
        ],
    )->getOptions()['headers'];

    expect($headers)->toBe([
        'Authorization' => 'Bearer proxy-token',
        'Content-Type' => 'application/json',
        'X-Session-Affinity' => 'abc-123',
    ]);
});

test('configured options are applied without overriding the timeout', function (): void {
    $options = httpClient(options: ['connect_timeout' => 5, 'timeout' => 1])->getOptions();

    expect($options['connect_timeout'])->toBe(5)
        ->and($options['timeout'])->toBe(60);
});
