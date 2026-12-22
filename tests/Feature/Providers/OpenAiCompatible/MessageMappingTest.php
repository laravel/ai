<?php

use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Audio;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Responses\AgentResponse;

use function Laravel\Ai\agent;

beforeEach(function (): void {
    configureOpenAiCompatible();
});

function openAiCompatibleAudioPart(): ?array
{
    $request = Http::recorded(fn (Request $r): bool => str_starts_with($r->url(), 'http://localhost:1234'))->first()[0];
    $body = json_decode((string) $request->body(), true);
    $userMsg = collect($body['messages'])->firstWhere('role', 'user');

    return collect($userMsg['content'])->firstWhere('type', 'input_audio');
}

function wavBytes(): string
{
    return 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 0);
}

test('base64 audio attachment maps to input_audio with format from mime type', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromBase64(base64_encode('fake-audio'), 'audio/mpeg')],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart())->toBe([
        'type' => 'input_audio',
        'input_audio' => ['data' => base64_encode('fake-audio'), 'format' => 'mp3'],
    ]);
});

test('stored audio attachment is read from the disk and sent as base64', function (): void {
    Storage::fake('recordings');
    Storage::disk('recordings')->put('call.wav', 'wav-bytes');

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    agent()->prompt(
        'Transcribe this call.',
        attachments: [Audio::fromStorage('call.wav', 'recordings')],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio'])->toBe(['data' => base64_encode('wav-bytes'), 'format' => 'wav']);
});

test('remote audio attachment is downloaded and sent as base64', function (): void {
    Http::fake([
        'https://example.com/note.wav' => Http::response('wav-bytes', 200, ['Content-Type' => 'audio/wav']),
        'http://localhost:1234/*' => fakeOpenAiCompatibleResponse('Heard it'),
    ]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromUrl('https://example.com/note.wav')],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio'])->toBe(['data' => base64_encode('wav-bytes'), 'format' => 'wav']);
});

test('uploaded audio file maps to input_audio', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [UploadedFile::fake()->createWithContent('note.mp3', 'mp3-bytes')],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio'])->toBe(['data' => base64_encode('mp3-bytes'), 'format' => 'mp3']);
});

test('audio format is derived from the mime type', function (string $mimeType, string $format): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromBase64(base64_encode('fake-audio'), $mimeType)],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio']['format'])->toBe($format);
})->with([
    ['audio/x-wav', 'wav'],
    ['audio/mp4', 'm4a'],
    ['audio/x-flac', 'flac'],
    ['audio/ogg; codecs=opus', 'ogg'],
    ['audio/webm', 'webm'],
]);

test('audio format is detected from the content when the mime type is missing', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromBase64(base64_encode(wavBytes()))],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio'])->toBe(['data' => base64_encode(wavBytes()), 'format' => 'wav']);
});

test('audio format is detected from the content when the remote mime type is not audio', function (): void {
    Http::fake([
        'https://example.com/note' => Http::response(wavBytes(), 200, ['Content-Type' => 'application/octet-stream']),
        'http://localhost:1234/*' => fakeOpenAiCompatibleResponse('Heard it'),
    ]);

    agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromUrl('https://example.com/note')],
        provider: 'openai-compatible',
    );

    expect(openAiCompatibleAudioPart()['input_audio']['format'])->toBe('wav');
});

test('audio attachments whose content is not audio throw', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Heard it')]);

    expect(fn (): AgentResponse => agent()->prompt(
        'Transcribe this.',
        attachments: [Audio::fromBase64(base64_encode('not audio'))],
        provider: 'openai-compatible',
    ))->toThrow(InvalidArgumentException::class, 'Unable to determine the audio format of [text/plain] content.');

    Http::assertNothingSent();
});

test('document attachments throw', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    expect(fn (): AgentResponse => agent()->prompt(
        'What is in this document?',
        attachments: [Document::fromString('contents', 'text/plain')],
        provider: 'openai-compatible',
    ))->toThrow(
        InvalidArgumentException::class,
        'OpenAiCompatible does not support document attachments. Only image and audio attachments are supported.',
    );

    Http::assertNothingSent();
});
