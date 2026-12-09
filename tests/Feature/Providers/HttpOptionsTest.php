<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Embeddings;

test('configured http options are sent with provider requests', function (): void {
    config(['ai.providers.voyageai' => [
        ...config('ai.providers.voyageai'),
        'key' => 'test-key',
        'http_options' => ['connect_timeout' => 5],
    ]]);

    $sentOptions = [];

    Http::fake(function (Request $request, array $options) use (&$sentOptions) {
        $sentOptions = $options;

        return Http::response([
            'object' => 'list',
            'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3]]],
            'model' => 'voyage-4',
            'usage' => ['total_tokens' => 5],
        ]);
    });

    Embeddings::for(['Hello'])->generate(provider: 'voyageai', model: 'voyage-4');

    expect($sentOptions['connect_timeout'] ?? null)->toBe(5);
});
