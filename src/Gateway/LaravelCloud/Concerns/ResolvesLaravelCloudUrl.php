<?php

namespace Laravel\Ai\Gateway\LaravelCloud\Concerns;

use Laravel\Ai\Providers\Provider;

trait ResolvesLaravelCloudUrl
{
    /**
     * Get the root URL of the gateway, without any API path the configured URL may include.
     */
    protected function gatewayUrl(Provider $provider): string
    {
        $url = rtrim((string) ($provider->additionalConfiguration()['url'] ?? ''), '/');

        if ($url === '') {
            return 'https://gateway.laravel.cloud';
        }

        foreach (['/v1/anthropic/v1', '/v1/anthropic', '/v1/openai/v1', '/v1/openai'] as $suffix) {
            if (str_ends_with($url, $suffix)) {
                return substr($url, 0, -strlen($suffix));
            }
        }

        return $url;
    }
}
