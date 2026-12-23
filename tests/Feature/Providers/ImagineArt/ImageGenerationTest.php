<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Files\Image as ImageFile;
use Laravel\Ai\Image;

beforeEach(function (): void {
    config(['ai.providers.imagineart' => [
        ...config('ai.providers.imagineart'),
        'key' => 'test-key',
        'poll_interval' => 0,
    ]]);
});

function fakeImagineArtGeneration(): void
{
    Http::fake([
        'api.imagine.art/v1/image/generate' => Http::response([
            'status' => 'success',
            'data' => ['id' => 'gen_1', 'status' => 'pending'],
        ]),
        'api.imagine.art/v1/generations/gen_1/status' => Http::response([
            'status' => 'success',
            'data' => [
                'id' => 'gen_1',
                'status' => 'completed',
                'images' => [['url' => 'https://cdn.example.test/gen_1.png']],
            ],
        ]),
        'cdn.example.test/*' => Http::response('fake-image', 200, ['Content-Type' => 'image/png']),
    ]);
}

test('image generation submits, polls, and downloads the completed image', function (): void {
    fakeImagineArtGeneration();

    $response = Image::of('A lighthouse at dawn')->landscape()->generate(provider: 'imagineart');

    expect($response->images)->toHaveCount(1)
        ->and($response->images->first()->image)->toBe(base64_encode('fake-image'))
        ->and($response->images->first()->mime)->toBe('image/png')
        ->and($response->meta->provider)->toBe('imagineart')
        ->and($response->meta->model)->toBe('imagineart-2.0');

    Http::assertSent(function (Request $request): bool {
        if (! str_ends_with($request->url(), '/image/generate')) {
            return false;
        }

        $body = json_decode($request->body(), true);

        return $body['model'] === 'imagineart-2.0'
            && $body['input']['prompt'] === 'A lighthouse at dawn'
            && $body['input']['aspect_ratio'] === '3:2'
            && $request->hasHeader('Authorization', 'Bearer test-key');
    });

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/generations/gen_1/status'));
});

test('provider options are merged into the generation input', function (): void {
    fakeImagineArtGeneration();

    Image::of('A lighthouse at dawn')
        ->withProviderOptions(['style' => 'vivid'])
        ->generate(provider: 'imagineart', model: 'imagineart-1.5-pro');

    Http::assertSent(function (Request $request): bool {
        if (! str_ends_with($request->url(), '/image/generate')) {
            return false;
        }

        $body = json_decode($request->body(), true);

        return $body['model'] === 'imagineart-1.5-pro'
            && $body['input']['style'] === 'vivid';
    });
});

test('remote attachments are sent as image urls for edit models', function (): void {
    fakeImagineArtGeneration();

    Image::of('Make it night')
        ->attachments([ImageFile::fromUrl('https://example.test/source.png')])
        ->generate(provider: 'imagineart', model: 'gpt-image-2.0-edit');

    Http::assertSent(function (Request $request): bool {
        if (! str_ends_with($request->url(), '/image/generate')) {
            return false;
        }

        $body = json_decode($request->body(), true);

        return $body['input']['image_urls'] === ['https://example.test/source.png'];
    });
});

test('non-remote attachments are rejected before any request', function (): void {
    Http::fake();

    Image::of('Make it night')
        ->attachments([ImageFile::fromBase64(base64_encode('fake'))])
        ->generate(provider: 'imagineart', model: 'gpt-image-2.0-edit');
})->throws(InvalidArgumentException::class, 'ImagineArt edit models take image URLs.');

test('a failed generation throws with the provider error detail', function (): void {
    Http::fake([
        'api.imagine.art/v1/image/generate' => Http::response([
            'status' => 'success',
            'data' => ['id' => 'gen_2', 'status' => 'pending'],
        ]),
        'api.imagine.art/v1/generations/gen_2/status' => Http::response([
            'status' => 'success',
            'data' => ['id' => 'gen_2', 'status' => 'failed', 'error' => 'prompt rejected'],
        ]),
    ]);

    Image::of('A lighthouse at dawn')->generate(provider: 'imagineart');
})->throws(RuntimeException::class, 'ImagineArt generation [gen_2] failed: prompt rejected');

test('a rate limited submission throws a rate limited exception', function (): void {
    Http::fake([
        'api.imagine.art/*' => Http::response(['error' => ['message' => 'Rate limit exceeded']], 429),
    ]);

    Image::of('A lighthouse at dawn')->generate(provider: 'imagineart');
})->throws(RateLimitedException::class);
