<?php

use Illuminate\Support\Facades\Artisan;

test('can create an agent class', function (): void {
    $response = $this->artisan('make:agent', [
        'name' => 'TestAgent',
    ]);

    $response->assertExitCode(0)->run();

    expect(app_path('Ai/Agents/TestAgent.php'))->toBeFile();
});

test('can create a structured agent class', function (): void {
    $response = $this->artisan('make:agent', [
        'name' => 'StructuredAgent',
        '--structured' => true,
    ]);

    $response->assertExitCode(0)->run();

    expect(app_path('Ai/Agents/StructuredAgent.php'))->toBeFile();
});

test('may publish custom stubs', function (): void {
    $this->artisan('vendor:publish', [
        '--tag' => 'ai-stubs',
        '--force' => true,
    ])->assertExitCode(0)->run();

    expect(base_path('stubs/agent.stub'))->toBeFile()
        ->and(base_path('stubs/structured-agent.stub'))->toBeFile()
        ->and(base_path('stubs/tool.stub'))->toBeFile()
        ->and(base_path('stubs/agent-middleware.stub'))->toBeFile();
});

test('has a description', function (): void {
    expect(Artisan::all()['make:agent']->getDescription())->toBe('Create a new agent');
});
