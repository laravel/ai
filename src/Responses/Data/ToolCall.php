<?php

namespace Laravel\Ai\Responses\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

class ToolCall implements Arrayable, JsonSerializable
{
    public array $arguments;

    /**
     * The arguments as the model wrote them, when they are not a JSON object.
     */
    public ?string $malformedArguments = null;

    /**
     * @param  array<string, mixed>|string  $arguments
     */
    public function __construct(
        public string $id,
        public string $name,
        array|string $arguments,
        public ?string $resultId = null,
        public ?string $reasoningId = null,
        public ?array $reasoningSummary = null,
        public ?string $reasoningEncryptedContent = null,
        public ?string $thoughtSignature = null,
    ) {
        $decoded = is_string($arguments) ? json_decode(blank($arguments) ? '{}' : $arguments, true) : $arguments;

        $this->arguments = is_array($decoded) ? $decoded : [];

        if (is_string($arguments) && ! is_array($decoded) && trim($arguments) !== 'null') {
            $this->malformedArguments = $arguments;
        }
    }

    /**
     * Reconstruct an instance from a previously serialized toArray() payload.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            name: $data['name'],
            arguments: $data['arguments'],
            resultId: $data['result_id'] ?? null,
            reasoningId: $data['reasoning_id'] ?? null,
            reasoningSummary: $data['reasoning_summary'] ?? null,
            reasoningEncryptedContent: $data['reasoning_encrypted_content'] ?? null,
            thoughtSignature: $data['thought_signature'] ?? null,
        );
    }

    /**
     * Get the instance as an array.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'arguments' => $this->arguments,
            'result_id' => $this->resultId,
            'reasoning_id' => $this->reasoningId,
            'reasoning_summary' => $this->reasoningSummary,
            'reasoning_encrypted_content' => $this->reasoningEncryptedContent,
            'thought_signature' => $this->thoughtSignature,
        ];
    }

    /**
     * Get the JSON serializable representation of the instance.
     */
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }
}
