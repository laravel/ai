<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Files;
use Laravel\Ai\Files\Document;

beforeEach(function () {
    config(['ai.providers.mistral' => [
        ...config('ai.providers.mistral'),
        'key' => 'test-key',
    ]]);
});

test('put file uploads via multipart with ocr purpose', function () {
    Http::fake([
        'api.mistral.ai/*' => Http::response(['id' => 'file-123', 'object' => 'file']),
    ]);

    $response = Files::put(
        Document::fromString('Hello, world!', 'text/plain')->as('hello.txt'),
        provider: 'mistral',
    );

    expect($response->id)->toBe('file-123');

    $request = sentRequest();
    $file = collect($request->data())->firstWhere('name', 'file');

    expect($request->method())->toBe('POST')
        ->and($request->url())->toBe('https://api.mistral.ai/v1/files')
        ->and($request->hasHeader('Authorization', 'Bearer test-key'))->toBeTrue()
        ->and($request->isMultipart())->toBeTrue()
        ->and(multipartField($request, 'purpose'))->toBe('ocr')
        ->and($file['filename'])->toBe('hello.txt')
        ->and($file['contents'])->toBe('Hello, world!')
        ->and($file['headers']['Content-Type'])->toBe('text/plain');
});

test('put file allows overriding the purpose via provider options', function () {
    Http::fake([
        'api.mistral.ai/*' => Http::response(['id' => 'file-123', 'object' => 'file']),
    ]);

    Document::fromString('{"messages": []}', 'application/jsonl')->as('batch.jsonl')
        ->withProviderOptions(['purpose' => 'batch'])
        ->put(provider: 'mistral');

    expect(multipartField(sentRequest(), 'purpose'))->toBe('batch');
});

test('put file resolves provider options from a closure scoped to the provider', function () {
    Http::fake([
        'api.mistral.ai/*' => Http::response(['id' => 'file-123', 'object' => 'file']),
    ]);

    Document::fromString('Hello, world!', 'text/plain')->as('hello.txt')
        ->withHeaders(['X-Request-Id' => 'upload-1'])
        ->withProviderOptions(fn (Lab $provider): array => match ($provider) {
            Lab::Mistral => ['visibility' => 'user'],
            default => [],
        })
        ->put(provider: 'mistral');

    $request = sentRequest();

    expect($request->hasHeader('X-Request-Id', 'upload-1'))->toBeTrue()
        ->and(multipartField($request, 'visibility'))->toBe('user');
});

test('get file returns id and mime type', function () {
    Http::fake([
        'api.mistral.ai/*' => Http::response([
            'id' => 'file-123',
            'object' => 'file',
            'filename' => 'hello.txt',
            'mimetype' => 'text/plain',
        ]),
    ]);

    $response = Files::get('file-123', provider: 'mistral');

    expect($response->id)->toBe('file-123')
        ->and($response->mimeType())->toBe('text/plain');

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://api.mistral.ai/v1/files/file-123');
});

test('delete file sends delete request', function () {
    Http::fake([
        'api.mistral.ai/*' => Http::response(['id' => 'file-123', 'deleted' => true]),
    ]);

    Files::delete('file/123', provider: 'mistral');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api.mistral.ai/v1/files/file%2F123');
});
