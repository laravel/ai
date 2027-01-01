<?php

namespace Laravel\Ai\Gateway\DeepSeek\Concerns;

use Illuminate\Http\Client\PendingRequest;
use Laravel\Ai\Gateway\Concerns\CreatesClient;
use Laravel\Ai\Providers\Provider;

trait CreatesDeepSeekClient
{
    use CreatesClient;

    /**
     * Get an HTTP client for the DeepSeek API.
     */
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        return $this->createClient(
            $this->baseUrl($provider),
            ['Authorization' => 'Bearer '.$provider->providerCredentials()['key']],
            $provider->additionalConfiguration()['headers'] ?? [],
            $timeout ?? 60,
            options: $provider->additionalConfiguration()['http_options'] ?? [],
        );
    }

    /**
     * Get the base URL for the DeepSeek API.
     */
    protected function baseUrl(Provider $provider): string
    {
        return rtrim($provider->additionalConfiguration()['url'] ?? 'https://api.deepseek.com/v1', '/');
    }
}
