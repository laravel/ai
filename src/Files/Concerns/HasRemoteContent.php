<?php

namespace Laravel\Ai\Files\Concerns;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Stringable;
use Laravel\Ai\Files\UntrustedUrl;

trait HasRemoteContent
{
    protected ?Response $response = null;

    /**
     * Get the raw representation of the file.
     */
    public function content(): string
    {
        return $this->response()->body();
    }

    /**
     * Get the displayable name of the file.
     */
    public function name(): ?string
    {
        $path = parse_url($this->url, PHP_URL_PATH);

        return $this->name ?? basename(is_string($path) ? $path : '');
    }

    /**
     * Get the file's MIME type.
     */
    public function mimeType(): ?string
    {
        return $this->mime ?? ((new Stringable($this->response()->header('Content-Type')))->before(';')->trim()->toString() ?: null);
    }

    /**
     * Get the declared MIME type without fetching the remote resource.
     */
    public function declaredMimeType(): ?string
    {
        return $this->mime;
    }

    /**
     * Get the HTTP response for the remote file.
     */
    protected function response(): Response
    {
        return $this->response ??= UntrustedUrl::fetch($this->url)->throw();
    }

    /**
     * Prepare the instance for serialization, discarding the unserializable fetched response.
     */
    public function __serialize(): array
    {
        $vars = get_mangled_object_vars($this);

        unset($vars["\0*\0response"]);

        return $vars;
    }

    public function __toString(): string
    {
        return $this->content();
    }
}
