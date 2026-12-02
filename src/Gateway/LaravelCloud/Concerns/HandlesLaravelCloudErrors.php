<?php

namespace Laravel\Ai\Gateway\LaravelCloud\Concerns;

use Illuminate\Http\Client\RequestException;

trait HandlesLaravelCloudErrors
{
    /**
     * Determine if the key was rejected: a 401, a 403, or a 429 "rate_limited" lockout without a Retry-After header.
     */
    protected function isInvalidApiKey(RequestException $exception): bool
    {
        $status = $exception->response?->status();

        return $status === 401
            || $status === 403
            || ($status === 429
                && $exception->response->json('error.code') === 'rate_limited'
                && $exception->response->header('Retry-After') === '');
    }

    /**
     * The status codes that indicate the gateway or its upstream is transiently unavailable.
     *
     * @return list<int>
     */
    protected function overloadedStatusCodes(): array
    {
        return [500, 502, 503, 504, 520, 522, 524, 529];
    }
}
