<?php

namespace Laravel\Ai\Tools;

use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Stringable;

class ToolResponse implements Stringable
{
    /**
     * The files the model should see along with the text.
     *
     * @var array<int, Image|Document>
     */
    public array $attachments = [];

    /**
     * Create a new tool response instance.
     *
     * @param  iterable<Image|Document>  $attachments
     */
    public function __construct(public string $text = '', iterable $attachments = [])
    {
        foreach ($attachments as $attachment) {
            $this->attach($attachment);
        }
    }

    /**
     * Create a new tool response instance.
     *
     * @param  iterable<Image|Document>  $attachments
     */
    public static function make(Stringable|string $text = '', iterable $attachments = []): self
    {
        return new self((string) $text, $attachments);
    }

    /**
     * Attach files for the model to see along with the text.
     */
    public function attach(Image|Document ...$files): static
    {
        array_push($this->attachments, ...array_values($files));

        return $this;
    }

    /**
     * Get the text of the response.
     */
    public function __toString(): string
    {
        return $this->text;
    }
}
