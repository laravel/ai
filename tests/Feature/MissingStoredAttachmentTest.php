<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;

use function Laravel\Ai\agent;

test('a stored image missing from its disk fails before the request is sent', function (string $provider): void {
    Storage::fake('local');
    Http::fake();

    config([
        "ai.providers.{$provider}.key" => 'test-key',
        'ai.providers.compatible' => ['driver' => 'openai-compatible', 'key' => 'test-key', 'url' => 'http://localhost/v1'],
    ]);

    expect(fn () => agent()->prompt('Describe this.', attachments: [new StoredImage('missing.png', 'local')], provider: $provider, model: 'test-model'))
        ->toThrow(RuntimeException::class, 'File [missing.png] does not exist on disk [local].');

    Http::assertNothingSent();
})->with([
    'anthropic', 'compatible', 'deepseek', 'gemini', 'groq', 'mistral', 'ollama', 'openai', 'openrouter', 'xai',
]);

test('a stored document missing from its disk fails before the request is sent', function (string $provider): void {
    Storage::fake('local');
    Http::fake();

    config(["ai.providers.{$provider}.key" => 'test-key']);

    expect(fn () => agent()->prompt('Summarize this.', attachments: [new StoredDocument('missing.pdf', 'local')], provider: $provider))
        ->toThrow(RuntimeException::class, 'File [missing.pdf] does not exist on disk [local].');

    Http::assertNothingSent();
})->with(['anthropic', 'gemini', 'openai', 'openrouter', 'xai']);
