<?php

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Tests\Fixtures\Agents\AssistantAgent;

beforeEach(function (): void {
    config(['ai.providers.openrouter' => [
        ...config('ai.providers.openrouter'),
        'key' => 'test-key',
    ]]);
});

test('http error response throws request exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'Bad request']], 400)]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(RequestException::class);

test('rate limit response throws rate limited exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'Rate limited']], 429)]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(RateLimitedException::class);

test('overloaded response throws provider overloaded exception', function (): void {
    Http::fake([
        'openrouter.ai/*' => Http::response([
            'error' => [
                'type' => 'server_error',
                'message' => 'The server is currently overloaded. Please try again later.',
            ],
        ], 503),
    ]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(ProviderOverloadedException::class);

test('402 response throws insufficient credits exception', function (): void {
    Http::fake([
        'openrouter.ai/*' => Http::response([
            'error' => [
                'code' => 402,
                'message' => 'Insufficient credits. Add more credits at https://openrouter.ai/credits',
            ],
        ], 402),
    ]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(InsufficientCreditsException::class);

test('error in 200 response throws ai exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response([
        'error' => [
            'type' => 'invalid_request_error',
            'message' => 'The model does not exist.',
        ],
    ])]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(AiException::class, 'OpenRouter Error');

test('rate limit error in 200 response throws rate limited exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response([
        'error' => [
            'code' => 429,
            'message' => 'openai/gpt-5-mini is temporarily rate-limited upstream. Please retry shortly.',
        ],
    ])]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(RateLimitedException::class, 'OpenRouter Error: [429]');

test('overloaded error in 200 response throws provider overloaded exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response([
        'error' => [
            'code' => 502,
            'message' => 'Provider returned error',
        ],
    ])]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(ProviderOverloadedException::class, 'OpenRouter Error: [502]');

test('overloaded error on the choice of a 200 response throws provider overloaded exception', function (): void {
    Http::fake(['openrouter.ai/*' => Http::response([
        'id' => 'gen-abc123',
        'object' => 'chat.completion',
        'model' => 'anthropic/claude-sonnet-4.6',
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => 'Partial'],
            'finish_reason' => 'error',
            'error' => [
                'code' => 502,
                'message' => 'Provider disconnected mid-stream',
            ],
        ]],
    ])]);

    (new AssistantAgent)->prompt('Hello', provider: 'openrouter');
})->throws(ProviderOverloadedException::class, 'OpenRouter Error: [502] Provider disconnected mid-stream');
