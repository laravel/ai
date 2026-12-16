<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Agents\AssistantAgent;

test('groq text responses expose the raw http response', function (): void {
    Http::fake([
        '*' => fakeGroqResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'groq',
    );

    expect($response->raw)->toBeInstanceOf(Response::class)
        ->and($response->raw->json('id'))->toBe('chatcmpl-123');
});

test('groq text responses expose the raw usage payload', function (): void {
    Http::fake([
        '*' => fakeGroqResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'groq',
    );

    expect($response->steps->first()->usage->raw)->toBe(['prompt_tokens' => 1, 'completion_tokens' => 1])
        ->and($response->usage->raw)->toBeNull();
});
