<?php

use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Tools\ToolResponse;
use Tests\Fixtures\Tools\FileReturningTool;

use function Laravel\Ai\agent;

test('a model sees an image a tool returns', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $response = agent('Always call FileReturningTool before answering.', [], [
        new FileReturningTool(ToolResponse::make('Here is the chart.', [Image::fromPath(__DIR__.'/../Fixtures/Images/red.png')])),
    ])->prompt(
        'Fetch the latest sales chart. What color is its background? Answer with just one word.',
        provider: $provider,
        model: $model,
    );

    expect($response->toolResults)->toHaveCount(1)
        ->and(strtolower($response->text))->toContain('red');
})->with('tool-result-file-providers');

test('a model reads a document a tool returns', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $response = agent('Always call FileReturningTool before answering.', [], [
        new FileReturningTool(ToolResponse::make('Here is the invoice.', [Document::fromPath(__DIR__.'/../Fixtures/Documents/invoice.pdf')])),
    ])->prompt(
        'Fetch the latest invoice. What is its invoice number? Answer with just the number.',
        provider: $provider,
        model: $model,
    );

    expect($response->toolResults)->toHaveCount(1)
        ->and($response->text)->toContain('7731');
})->with('tool-result-file-providers');

test('a provider that cannot receive a file a tool returned still answers', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $response = agent('Always call FileReturningTool before answering.', [], [
        new FileReturningTool(ToolResponse::make('', [Image::fromPath(__DIR__.'/../Fixtures/Images/red.png')->as('chart.png')])),
    ])->prompt(
        'Fetch the latest sales chart and tell me what the tool returned.',
        provider: $provider,
        model: $model,
    );

    expect($response->toolResults)->toHaveCount(1)
        ->and($response->text)->not->toBeEmpty();
})->with('tool-result-file-noting-providers');
