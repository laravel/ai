<?php

namespace Laravel\Ai\Contracts;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

interface RequiresInput
{
    /**
     * Get the schema for the values the caller must supply; the tool pauses only while a required value is missing or invalid.
     *
     * @return array<string, mixed>
     */
    public function input(JsonSchema $schema, Request $request): array;
}
