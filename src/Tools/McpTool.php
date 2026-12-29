<?php

namespace Laravel\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchema as JsonSchemaFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Schema\SchemaNormalizer;
use Laravel\Ai\Tools\Concerns\NormalizesMcpResult;
use Throwable;

class McpTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use NormalizesMcpResult;

    /**
     * The MCP client tool primitive class name.
     */
    protected const MCP_CLIENT_TOOL = \Laravel\Mcp\Client\Primitives\Tool::class;

    /**
     * The prefix applied to MCP client tool names.
     */
    protected const NAME_PREFIX = 'mcp_tools_';

    /**
     * The longest tool name every provider accepts.
     */
    protected const MAX_NAME_LENGTH = 64;

    /**
     * Create a new MCP client tool wrapper instance.
     */
    public function __construct(protected object $tool) {}

    /**
     * Determine whether the given value is an MCP client tool primitive.
     */
    public static function supports(mixed $tool): bool
    {
        return $tool instanceof \Laravel\Mcp\Client\Primitives\Tool;
    }

    /**
     * Get the name of the tool.
     */
    public function name(): string
    {
        $name = self::NAME_PREFIX.preg_replace('/[^a-zA-Z0-9_-]/', '_', $this->tool->name);

        if ($name === self::NAME_PREFIX.$this->tool->name && strlen($name) <= self::MAX_NAME_LENGTH) {
            return $name;
        }

        // A hash of the original keeps replaced or shortened names unique, so one tool never runs another...
        return substr($name, 0, self::MAX_NAME_LENGTH - 9).'_'.substr(md5($this->tool->name), 0, 8);
    }

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return $this->tool->description ?? $this->tool->title ?? $this->tool->name;
    }

    /**
     * Get the MCP annotations describing the tool's behavior.
     *
     * @return array<string, mixed>
     */
    public function annotations(): array
    {
        return $this->tool->annotations;
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        return $this->convertResult($this->tool->call($request->all()));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $input = $this->tool->inputSchema ?? [];

        if (! is_array($input) || $input === []) {
            return [];
        }

        try {
            $type = JsonSchemaFactory::fromArray(SchemaNormalizer::normalize($input));
        } catch (Throwable) {
            return [];
        }

        return $type instanceof ObjectType
            ? (fn (): array => $this->properties)->call($type)
            : [];
    }

    /**
     * Convert an MCP tool result into tool output.
     */
    protected function convertResult(object $result): string
    {
        if (($result->isError ?? false) === true) {
            return $this->errorResult($result);
        }

        if (($result->structuredContent ?? null) !== null) {
            return $this->json($result->structuredContent);
        }

        return $this->text($result);
    }

    /**
     * Convert an MCP error result into tool output.
     */
    protected function errorResult(object $result): string
    {
        $text = $this->text($result);

        if ($text === '' && ($result->structuredContent ?? null) !== null) {
            $text = $this->json($result->structuredContent);
        }

        return $this->errorMessage($text);
    }

    /**
     * Extract the text content from an MCP tool result.
     */
    protected function text(object $result): string
    {
        return is_callable([$result, 'text'])
            ? $result->text()
            : (string) $result;
    }

    /**
     * Determine whether the tool needs approval for the given request.
     */
    protected function needsApproval(Request $request): Approval|bool
    {
        return false;
    }
}
