<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Agents\AssistantAgent;

test('openrouter text responses expose the raw http response', function (): void {
    Http::fake([
        'openrouter.ai/*' => fakeOpenRouterResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'openrouter',
    );

    expect($response->raw)->toBeInstanceOf(Response::class)
        ->and($response->raw->json('id'))->toBe('chatcmpl-123');
});

test('openrouter text responses expose the raw usage payload', function (): void {
    Http::fake([
        'openrouter.ai/*' => fakeOpenRouterResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'openrouter',
    );

    expect($response->steps->first()->usage->raw)->toBe(['prompt_tokens' => 1, 'completion_tokens' => 1])
        ->and($response->usage->raw)->toBeNull();
});
