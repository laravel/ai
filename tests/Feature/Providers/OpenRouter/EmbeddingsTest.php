<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Ai;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;

beforeEach(function (): void {
    config(['ai.providers.openrouter' => [
        ...config('ai.providers.openrouter'),
        'key' => 'test-key',
    ]]);
});

test('embeddings request is correctly formatted', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [
            ['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3]],
        ],
        'usage' => ['prompt_tokens' => 5],
    ])]);

    Ai::instance('openrouter')->embeddings(['Hello world']);

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true);

        return $body['model'] === 'google/gemini-embedding-001'
            && $body['input'] === ['Hello world']
            && $body['dimensions'] === 1536
            && str_contains($request->url(), 'embeddings');
    });
});

test('embeddings response is correctly parsed', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [
            ['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3]],
            ['object' => 'embedding', 'index' => 1, 'embedding' => [0.4, 0.5, 0.6]],
        ],
        'usage' => ['prompt_tokens' => 10],
    ])]);

    $response = Ai::instance('openrouter')->embeddings(['Hello', 'World']);

    expect($response->embeddings)->toHaveCount(2)
        ->and($response->embeddings[0])->toBe([0.1, 0.2, 0.3])
        ->and($response->embeddings[1])->toBe([0.4, 0.5, 0.6])
        ->and($response->usage->inputTokens)->toBe(10);
});

test('embeddings are returned in input order even when the response is shuffled', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [
            ['object' => 'embedding', 'index' => 2, 'embedding' => [0.7, 0.8, 0.9]],
            ['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3]],
            ['object' => 'embedding', 'index' => 1, 'embedding' => [0.4, 0.5, 0.6]],
        ],
        'usage' => ['prompt_tokens' => 30],
    ])]);

    $response = Ai::instance('openrouter')->embeddings(['Hello', 'World', 'Again']);

    expect($response->embeddings)->toBe([
        [0.1, 0.2, 0.3],
        [0.4, 0.5, 0.6],
        [0.7, 0.8, 0.9],
    ]);
});

test('embeddings expose provider specific usage from the raw response', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1]]],
        'usage' => ['prompt_tokens' => 1, 'cost' => 0.000013],
    ])]);

    $response = Ai::instance('openrouter')->embeddings(['Hello']);

    expect($response->raw->json('usage.cost'))->toBe(0.000013);
});

test('embeddings request sends bearer token', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1]]],
        'usage' => ['prompt_tokens' => 1],
    ])]);

    Ai::instance('openrouter')->embeddings(['test']);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key'));
});

test('embeddings request uses openrouter base url', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1]]],
        'usage' => ['prompt_tokens' => 1],
    ])]);

    Ai::instance('openrouter')->embeddings(['test']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/embeddings');
});

test('embeddings request includes provider options in the request body', function (): void {
    Http::fake(['*' => Http::response([
        'object' => 'list',
        'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1]]],
        'usage' => ['prompt_tokens' => 1],
    ])]);

    Ai::instance('openrouter')->embeddings(
        inputs: ['Hello'],
        providerOptions: ['encoding_format' => 'base64'],
    );

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true);

        return $body['encoding_format'] === 'base64'
            && $body['input'] === ['Hello'];
    });
});

test('embeddings rate limit response throws rate limited exception', function (): void {
    Http::fake([
        'openrouter.ai/*' => Http::response(['error' => ['message' => 'Rate limited']], 429),
    ]);

    expect(fn () => Ai::instance('openrouter')->embeddings(['Hello']))
        ->toThrow(RateLimitedException::class);
});

test('embeddings overloaded response throws provider overloaded exception', function (): void {
    Http::fake([
        'openrouter.ai/*' => Http::response(['error' => ['message' => 'Server overloaded']], 503),
    ]);

    expect(fn () => Ai::instance('openrouter')->embeddings(['Hello']))
        ->toThrow(ProviderOverloadedException::class);
});

test('embeddings error in 200 response throws ai exception', function (): void {
    Http::fake([
        'openrouter.ai/*' => Http::response([
            'error' => [
                'type' => 'invalid_request_error',
                'message' => 'The model does not exist.',
            ],
        ]),
    ]);

    expect(fn () => Ai::instance('openrouter')->embeddings(['Hello']))
        ->toThrow(AiException::class, 'OpenRouter Error');
});
