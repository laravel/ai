<?php

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\TranscriptionResponse;
use Laravel\Ai\Transcription;

beforeEach(function (): void {
    config(['ai.providers.openai' => [
        ...config('ai.providers.openai'),
        'key' => 'test-key',
    ]]);
});

test('transcription sends prompt from provider options', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->withProviderOptions(['prompt' => 'Laravel Forge and Vapor'])
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/audio/transcriptions'
        && str_contains($request->body(), 'prompt')
        && str_contains($request->body(), 'Laravel Forge and Vapor'));
});

test('transcription throws when prompt provider option is used with diarized models', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->withProviderOptions(['prompt' => 'Laravel Forge and Vapor'])
        ->diarize()
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe-diarize');
})->throws(LogicException::class, 'OpenAI does not support the `prompt` option for diarized transcriptions.');

test('transcription request posts to correct endpoint', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/audio/transcriptions'
        && str_contains($request->header('Content-Type')[0] ?? '', 'multipart/form-data'));
});

test('transcription keeps the original filename of an uploaded file', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromUpload(UploadedFile::fake()->createWithContent('meeting.webm', 'fake-audio')->mimeType('video/webm'))
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'filename="meeting.webm"'));
});

test('transcription derives the filename from the mime type when the uploaded name has no extension', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromUpload(new UploadedFile(__DIR__.'/../../../Fixtures/audio.mp3', 'blob', 'audio/webm'))
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'filename="audio.webm"'));
});

test('transcription uses gpt-transcribe by default', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), "\r\n\r\ngpt-transcribe\r\n"));
});

test('transcription strips diarize suffix from model when diarize is off', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe-diarize');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'gpt-4o-transcribe')
        && ! str_contains($request->body(), 'gpt-4o-transcribe-diarize'));
});

test('transcription response text is correctly parsed', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse('Hello, world!')]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    expect($response->text)->toBe('Hello, world!')
        ->and($response->meta->provider)->toBe('openai');
});

test('transcription usage is correctly parsed', function (): void {
    Http::fake(['*' => Http::response([
        'text' => 'Hello',
        'usage' => [
            'input_tokens' => 100,
            'output_tokens' => 50,
            'total_tokens' => 150,
        ],
    ])]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    expect($response->usage->inputTokens)->toBe(100)
        ->and($response->usage->outputTokens)->toBe(50);
});

test('the raw http response is exposed on the transcription response', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    expect($response->raw)->toBeInstanceOf(Response::class)
        ->and($response->raw->json('text'))->toBe('Hello, world!');
});

test('transcription sends languages instead of language for the current model', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->language('en')
        ->withProviderOptions(['language' => 'de', 'languages' => ['fr']])
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'name="languages[]"')
        && str_contains($request->body(), "\r\n\r\nen\r\n")
        && ! str_contains($request->body(), 'name="language"')
        && ! str_contains($request->body(), "\r\n\r\nfr\r\n")
        && ! str_contains($request->body(), "\r\n\r\nde\r\n"));
});

test('transcription sends languages as a multipart array', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->withProviderOptions(['languages' => ['en', 'fr'], 'language' => 'de'])
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => substr_count($request->body(), 'name="languages[]"') === 2
        && str_contains($request->body(), "\r\n\r\nen\r\n")
        && str_contains($request->body(), "\r\n\r\nfr\r\n")
        && ! str_contains($request->body(), 'name="language"'));
});

test('transcription wraps a single languages provider option', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->withProviderOptions(['languages' => 'en'])
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => substr_count($request->body(), 'name="languages[]"') === 1
        && str_contains($request->body(), "\r\n\r\nen\r\n"));
});

test('transcription sends no language fields when none are given', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->body(), 'name="languages[]"')
        && ! str_contains($request->body(), 'name="language"'));
});

test('transcription retains singular language for explicitly selected legacy models', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->language('fr')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'name="language"')
        && ! str_contains($request->body(), 'name="languages[]"'));
});

test('default transcription rejects diarization before sending audio', function (): void {
    Http::fake();

    expect(fn (): TranscriptionResponse => Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->diarize()->generate(provider: 'openai'))
        ->toThrow(LogicException::class, 'OpenAI model [gpt-transcribe] does not support diarization.');

    Http::assertNothingSent();
});

test('transcription request sends bearer token', function (): void {
    Http::fake(['*' => fakeOpenAiTranscriptionResponse()]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai');

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key'));
});

test('transcription rate limit response throws rate limited exception', function (): void {
    Http::fake([
        'api.openai.com/*' => Http::response([
            'error' => [
                'type' => 'rate_limit_error',
                'message' => 'Rate limit exceeded',
            ],
        ], 429),
    ]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');
})->throws(RateLimitedException::class);

test('transcription overloaded response throws provider overloaded exception', function (): void {
    Http::fake([
        'api.openai.com/*' => Http::response([
            'error' => [
                'type' => 'server_error',
                'message' => 'The server is currently overloaded.',
            ],
        ], 503),
    ]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');
})->throws(ProviderOverloadedException::class);

test('transcription http error response throws request exception', function (): void {
    Http::fake([
        'api.openai.com/*' => Http::response([
            'error' => [
                'type' => 'invalid_request_error',
                'message' => 'Invalid file format',
            ],
        ], 400),
    ]);

    Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');
})->throws(RequestException::class);

function fakeOpenAiTranscriptionResponse(string $text = 'Hello, world!')
{
    return Http::response([
        'text' => $text,
        'usage' => [
            'input_tokens' => 10,
            'total_tokens' => 15,
        ],
    ]);
}

test('transcription reports the billed audio seconds for duration based models', function (): void {
    Http::fake(['*' => Http::response([
        'text' => 'Hello, world!',
        'usage' => ['type' => 'duration', 'seconds' => 12.5],
    ])]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'whisper-1');

    expect($response->usage->audioSeconds)->toBe(12.5)
        ->and($response->usage->inputTokens)->toBe(0);
});

test('transcription leaves the audio seconds null for token based models', function (): void {
    Http::fake(['*' => Http::response([
        'text' => 'Hello, world!',
        'usage' => [
            'type' => 'tokens',
            'input_tokens' => 14,
            'output_tokens' => 4,
            'input_token_details' => ['text_tokens' => 0, 'audio_tokens' => 14],
        ],
    ])]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe');

    expect($response->usage->audioSeconds)->toBeNull()
        ->and($response->usage->inputTokens)->toBe(14);
});

test('diarized transcription reports the audio duration when usage is token based', function (): void {
    Http::fake(['*' => Http::response([
        'task' => 'transcribe',
        'duration' => 42.7,
        'text' => 'Hello, world!',
        'segments' => [],
        'usage' => ['type' => 'tokens', 'input_tokens' => 14, 'output_tokens' => 4, 'total_tokens' => 18],
    ])]);

    $response = Transcription::fromBase64(base64_encode('fake-audio'), 'audio/mp3')
        ->diarize()
        ->generate(provider: 'openai', model: 'gpt-4o-transcribe-diarize');

    expect($response->usage->audioSeconds)->toBe(42.7)
        ->and($response->usage->inputTokens)->toBe(14);
});
