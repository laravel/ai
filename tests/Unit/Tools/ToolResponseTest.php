<?php

use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Tools\ToolResponse;

test('a tool response is its text as a string and keeps its files in order', function (): void {
    $chart = Image::fromStorage('charts/q3.png');
    $report = Document::fromStorage('reports/q3.pdf');

    $response = ToolResponse::make('Here is the chart.', collect([$chart]))->attach($report);

    expect((string) $response)->toBe('Here is the chart.')
        ->and($response->attachments)->toBe([$chart, $report]);
});
