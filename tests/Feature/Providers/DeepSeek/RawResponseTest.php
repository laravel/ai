<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Agents\AssistantAgent;

test('deepseek text responses expose the raw http response', function (): void {
    Http::fake([
        'api.deepseek.com/*' => fakeDeepSeekResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'deepseek',
    );

    expect($response->raw)->toBeInstanceOf(Response::class)
        ->and($response->raw->json('id'))->toBe('chatcmpl-deepseek-123');
});

test('deepseek text responses expose the raw usage payload', function (): void {
    Http::fake([
        '*' => fakeDeepSeekResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'deepseek',
    );

    expect($response->steps->first()->usage->raw)->toBe(['prompt_tokens' => 1, 'completion_tokens' => 1])
        ->and($response->usage->raw)->toBeNull();
});
