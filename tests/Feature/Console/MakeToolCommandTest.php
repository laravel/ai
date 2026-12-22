<?php

use Illuminate\Support\Facades\Artisan;

test('can create a tool class', function (): void {
    $response = $this->artisan('make:tool', [
        'name' => 'TestTool',
    ]);

    $response->assertExitCode(0)->run();

    expect(app_path('Ai/Tools/TestTool.php'))->toBeFile();
});

test('has a description', function (): void {
    expect(Artisan::all()['make:tool']->getDescription())->toBe('Create a new agent tool');
});
