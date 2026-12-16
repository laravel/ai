<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Agents\AssistantAgent;

test('mistral text responses expose the raw http response', function (): void {
    Http::fake([
        '*' => $this->fakeTextResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'mistral',
    );

    expect($response->raw)->toBeInstanceOf(Response::class)
        ->and($response->raw->json('id'))->toBe('chatcmpl-123');
});

test('mistral text responses expose the raw usage payload', function (): void {
    Http::fake([
        '*' => $this->fakeTextResponse('Hello there'),
    ]);

    $response = (new AssistantAgent)->prompt(
        'Hi',
        provider: 'mistral',
    );

    expect($response->steps->first()->usage->raw)->toBe(['prompt_tokens' => 10, 'completion_tokens' => 5])
        ->and($response->usage->raw)->toBeNull();
});
