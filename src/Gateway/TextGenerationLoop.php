<?php

namespace Laravel\Ai\Gateway;

use Closure;
use Generator;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Approvals\Decision;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Concerns\JoinsReasoning;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\Providers\SupportsCodeExecution;
use Laravel\Ai\Contracts\Providers\SupportsFileSearch;
use Laravel\Ai\Contracts\Providers\SupportsToolSearch;
use Laravel\Ai\Contracts\Providers\SupportsWebFetch;
use Laravel\Ai\Contracts\Providers\SupportsWebSearch;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\RequiresInput;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Exceptions\ApprovalMismatchException;
use Laravel\Ai\Exceptions\InvalidToolInputException;
use Laravel\Ai\Exceptions\NoSuchToolException;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Exceptions\ToolExecutionException;
use Laravel\Ai\Gateway\Concerns\DecodesStructuredOutput;
use Laravel\Ai\Gateway\Concerns\HandlesToolApprovals;
use Laravel\Ai\Gateway\Concerns\InvokesTools;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Providers\Tools\CodeExecution;
use Laravel\Ai\Providers\Tools\FileSearch;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\Responses\TextResponse;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputError;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Laravel\Ai\Tools\AgentTool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\Response;
use Laravel\Ai\Tools\ToolNameResolver;
use LogicException;
use Throwable;

class TextGenerationLoop
{
    use DecodesStructuredOutput;
    use HandlesToolApprovals;
    use InvokesTools;
    use JoinsReasoning;

    /**
     * The characters a tool must add before its unfinished output is reported again.
     */
    private const PRELIMINARY_OUTPUT_BYTES = 240;

    private bool $repairsToolCalls = false;

    /**
     * The default ceiling for the derived step budget when it is not set explicitly.
     */
    protected const DEFAULT_MAX_STEPS = 25;

    /**
     * Create a new text generation loop instance.
     */
    public function __construct(protected StepTextGateway $gateway) {}

    /**
     * @param  array<Tool|ProviderTool>  $tools
     * @param  array<string, mixed>|null  $schema
     * @param  array<string, Decision>|null  $approval
     */
    public function generate(
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages = [],
        array $tools = [],
        ?array $schema = null,
        ?TextGenerationOptions $options = null,
        ?int $timeout = null,
        ?array $approval = null,
        ?Closure $recordApprovalResults = null,
        ?RunContext $context = null,
    ): TextResponse {
        $this->ensureSingleToolSearch($tools);

        $tools = $this->toolsSupportedBy($provider, $tools);

        $middleware = $this->middlewareFor($options);
        $steps = new Collection;
        $maxSteps = $this->resolveMaxSteps($options, $tools);
        $continuationToken = null;
        $previous = null;
        $accumulatedUsage = new TextUsage;
        $lastResult = null;

        if ($approval !== null) {
            $resumption = $this->resumeFromApproval($approval, $messages, $tools, context: $context);

            $allMessages = $resumption->messages;
            $newMessages = $resumption->newMessages;

            if ($recordApprovalResults instanceof Closure) {
                $recordApprovalResults($resumption->results);
            }

            if (! $resumption->shouldContinue) {
                return $this->emptyResponse($provider, $model, $newMessages);
            }
        } else {
            $allMessages = $this->settleAbandonedToolCalls($messages);
            $newMessages = [];
        }

        for ($step = 0; $step < $maxSteps; $step++) {
            $pending = new PendingStep(
                number: $step,
                isFinalStep: $step + 1 >= $maxSteps,
                provider: $provider->name(),
                model: $model,
                instructions: $instructions,
                messages: $allMessages,
                tools: $tools,
                schema: $schema,
                options: $options?->forStep($step),
                steps: $steps->all(),
                usage: $accumulatedUsage,
                timeout: $timeout,
                invocationId: $context?->invocationId,
            );

            // Held by reference because a short-circuiting middleware returns a result that is not the attempt...
            $attempt = null;

            try {
                $stepResult = $this->runStep($pending, $middleware, function (PendingStep $step) use ($provider, $previous, $context, $allMessages, $continuationToken, &$attempt): StepResult {
                    return $attempt = $this->attempt($step, $previous, $allMessages, $continuationToken, $context, fn (StepContext $stepContext): StepResponse => $this->gateway->generateTextStep(
                        $provider,
                        $step->model,
                        $step->instructions,
                        $step->messages,
                        $step->tools,
                        $step->schema,
                        $step->options,
                        $step->timeout,
                        $stepContext,
                    ));
                });

                if ($stepResult->stopped()) {
                    break;
                }

                $lastResult = $stepResult->response();
            } catch (Throwable $exception) {
                $this->stepFailed($context, $attempt, $exception);

                throw $exception;
            }

            $prepared = $attempt?->step ?? $pending;

            // Recorded before the tools run so a step that dies partway is still kept as far as it got...
            $steps->push($completedStep = $this->buildStep($lastResult));

            $context?->recordStep($completedStep);

            $this->stepCompleted($context, $attempt, $lastResult);

            $accumulatedUsage = $accumulatedUsage->add($lastResult->usage);

            [$toolResults, $pendingApprovals] = $this->stepToolResultsWithOptions($lastResult, $prepared->isFinalStep, $prepared->tools, $prepared->options, $context);

            $completedStep->toolResults = $toolResults;

            $assistantMessage = $this->buildAssistantMessage($lastResult);
            $allMessages[] = $assistantMessage;
            $newMessages[] = $assistantMessage;

            if (filled($toolResults)) {
                $toolResultMessage = new ToolResultMessage(collect($toolResults));
                $allMessages[] = $toolResultMessage;
                $newMessages[] = $toolResultMessage;
            }

            if ($pendingApprovals->isNotEmpty()) {
                return $this->buildFinalResponse($steps, $newMessages, $lastResult)
                    ->withPendingApprovals($pendingApprovals);
            }

            if (blank($toolResults) && $lastResult->finishReason !== FinishReason::Continue) {
                break;
            }

            $continuationToken = $lastResult->continuationToken;
            $previous = $prepared;
        }

        return $lastResult instanceof StepResponse
            ? $this->buildFinalResponse($steps, $newMessages, $lastResult)
            : $this->emptyResponse($provider, $model, $newMessages);
    }

    /**
     * @param  array<Tool|ProviderTool>  $tools
     * @param  array<string, mixed>|null  $schema
     * @param  array<string, Decision>|null  $approval
     * @param  array{Collection<int, ToolCall>, Collection<string, ?Tool>, Collection<string, array<string, mixed>>}|null  $validatedApproval  the caller's own eager validateApproval() result, reused instead of re-validating
     */
    public function stream(
        string $invocationId,
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages = [],
        array $tools = [],
        ?array $schema = null,
        ?TextGenerationOptions $options = null,
        ?int $timeout = null,
        ?array $approval = null,
        ?Closure $recordApprovalResults = null,
        ?array $validatedApproval = null,
        ?RunContext $context = null,
    ): Generator {
        $this->ensureSingleToolSearch($tools);

        $tools = $this->toolsSupportedBy($provider, $tools);

        $middleware = $this->middlewareFor($options);
        $steps = new Collection;
        $maxSteps = $this->resolveMaxSteps($options, $tools);
        $continuationToken = null;
        $previous = null;
        $accumulatedUsage = new TextUsage;
        $finalReason = null;
        $result = null;

        if ($approval !== null) {
            $resumption = $this->resumeFromApproval($approval, $messages, $tools, $validatedApproval, $context);

            $allMessages = $resumption->messages;

            if ($recordApprovalResults instanceof Closure) {
                $recordApprovalResults($resumption->results);
            }

            foreach ($resumption->results as $toolResult) {
                yield (new ToolResultEvent(
                    $this->generateEventId(),
                    $toolResult,
                    $toolResult->successful(),
                    $toolResult->error(),
                    time(),
                    denied: $toolResult->denied,
                ))->withInvocationId($invocationId);
            }

            if (! $resumption->shouldContinue) {
                yield (new StreamEnd(
                    $this->generateEventId(),
                    FinishReason::Stop->value,
                    $accumulatedUsage,
                    time(),
                    structured: filled($schema) ? [] : null,
                ))->withInvocationId($invocationId);

                return;
            }
        } else {
            $allMessages = $this->settleAbandonedToolCalls($messages);
        }

        for ($step = 0; $step < $maxSteps; $step++) {
            $pending = new PendingStep(
                number: $step,
                isFinalStep: $step + 1 >= $maxSteps,
                provider: $provider->name(),
                model: $model,
                instructions: $instructions,
                messages: $allMessages,
                tools: $tools,
                schema: $schema,
                options: $options?->forStep($step),
                steps: $steps->all(),
                usage: $accumulatedUsage,
                timeout: $timeout,
                invocationId: $context?->invocationId,
            );

            // Held by reference because a short-circuiting middleware returns a result that is not the attempt...
            $attempt = null;
            $lastError = null;

            try {
                $stepResult = $this->runStep($pending, $middleware, function (PendingStep $step) use ($invocationId, $provider, $previous, $context, $allMessages, $continuationToken, &$attempt): StepResult {
                    return $attempt = $this->attempt($step, $previous, $allMessages, $continuationToken, $context, fn (StepContext $stepContext): Generator => $this->withStructuredOutput($step->schema, $this->gateway->generateStreamStep(
                        $invocationId,
                        $provider,
                        $step->model,
                        $step->instructions,
                        $step->messages,
                        $step->tools,
                        $step->schema,
                        $step->options,
                        $step->timeout,
                        $stepContext,
                    )));
                });

                if ($stepResult->stopped()) {
                    $finalReason = FinishReason::Cancelled;

                    break;
                }

                $reasoningDeltas = [];
                $unfinishedToolInputs = [];

                foreach ($stepResult as $event) {
                    yield $event;

                    if ($event instanceof Error) {
                        $lastError = $event;
                    }

                    if ($event instanceof ReasoningDelta) {
                        $reasoningDeltas[] = $event;
                    }

                    $unfinishedToolInputs = $this->unfinishedToolInputs($unfinishedToolInputs, $event);
                }

                $prepared = $attempt?->step ?? $pending;
                $result = $stepResult->response();

                if ($result instanceof StepResponse) {
                    foreach ($this->unfinishedToolInputErrors($unfinishedToolInputs, $invocationId) as $error) {
                        yield $error;
                    }
                }

                if (! $stepResult->streamed() && $result instanceof StepResponse) {
                    yield from $this->eventsFor($invocationId, $provider, $prepared->model, $result);
                }

                if ($result instanceof StepResponse && $result->reasoning === '') {
                    $result->reasoning = ReasoningDelta::combine($reasoningDeltas);
                }
            } catch (Throwable $exception) {
                $this->stepFailed($context, $attempt, $exception);

                throw $exception;
            }

            // A provider may report an error in the stream itself rather than throwing, which still ends the step. The error event travels on the exception so its type and metadata are not lost...
            if (! $result instanceof StepResponse) {
                $exception = new StreamErrorException($lastError);

                $this->stepFailed($context, $attempt, $exception);

                throw $exception;
            }

            // Recorded before the tools run so a step that dies partway is still kept as far as it got...
            $steps->push($completedStep = $this->buildStep($result));

            $context?->recordStep($completedStep);

            $this->stepCompleted($context, $attempt, $result);

            $accumulatedUsage = $accumulatedUsage->add($result->usage);
            $finalReason = $result->finishReason;

            $toolStream = $this->streamedStepToolResults(
                $result, $prepared->isFinalStep, $prepared->tools, $invocationId, $prepared->options, $context,
            );

            // Re-yielded rather than delegated so every event keeps a distinct key and iterator_to_array() drops none of them...
            foreach ($toolStream as $event) {
                yield $event;
            }

            [$toolResults, $pendingApprovals] = $toolStream->getReturn();

            $completedStep->toolResults = $toolResults;

            foreach ($toolResults as $toolResult) {
                yield (new ToolResultEvent(
                    $this->generateEventId(),
                    $toolResult,
                    $toolResult->successful(),
                    $toolResult->error(),
                    time(),
                ))->withInvocationId($invocationId);
            }

            $allMessages[] = $this->buildAssistantMessage($result);

            if (filled($toolResults)) {
                $allMessages[] = new ToolResultMessage(collect($toolResults));
            }

            if ($pendingApprovals->isNotEmpty()) {
                yield (new ToolApprovalRequest(
                    $this->generateEventId(),
                    $pendingApprovals,
                    time(),
                    $steps,
                ))->withInvocationId($invocationId);

                break;
            }

            if (blank($toolResults) && $result->finishReason !== FinishReason::Continue) {
                break;
            }

            $continuationToken = $result->continuationToken;
            $previous = $prepared;
        }

        // A step that never produced a response has already thrown, so the loop only reaches here having set a reason...
        yield (new StreamEnd(
            $this->generateEventId(),
            ($finalReason ?? FinishReason::Stop)->value,
            $accumulatedUsage,
            time(),
            $steps,
            filled($schema) ? $result->structured ?? [] : null,
        ))->withInvocationId($invocationId);
    }

    /**
     * The middleware wrapping each step, as declared by the agent being run.
     *
     * @return array<int, mixed>
     */
    protected function middlewareFor(?TextGenerationOptions $options): array
    {
        return $options?->agent instanceof HasMiddleware ? $options->agent->middleware() : [];
    }

    /**
     * Each middleware receives a StepResult from $next, whether the inner layer streamed, short-circuited or replaced the step.
     *
     * @param  array<int, mixed>  $middleware
     * @param  Closure(PendingStep): StepResult  $run
     */
    protected function runStep(PendingStep $step, array $middleware, Closure $run): StepResult
    {
        $next = $run;

        foreach (array_reverse($middleware) as $pipe) {
            $next = fn (PendingStep $step): StepResult => $this->toStepResult(
                $pipe instanceof Closure ? $pipe($step, $next) : (is_string($pipe) ? resolve($pipe) : $pipe)->handle($step, $next),
            );
        }

        return $next($step);
    }

    /**
     * Normalize a middleware result to a step result.
     */
    protected function toStepResult(mixed $result): StepResult
    {
        return match (true) {
            $result instanceof StepResult => $result,
            $result instanceof StepResponse => new StepResult($result),
            default => throw new LogicException('Agent middleware must return the next step result or a StepResponse.'),
        };
    }

    /**
     * Send the prepared step to the model, reporting its start and any synchronous failure.
     *
     * @param  Message[]  $history
     * @param  Closure(StepContext): (Generator<int, StreamEvent, mixed, StepResponse|null>|StepResponse)  $call
     */
    protected function attempt(PendingStep $step, ?PendingStep $previous, array $history, ?string $continuationToken, ?RunContext $context, Closure $call): StepResult
    {
        $stepContext = $this->stepContextFor($step, $previous, $history, $continuationToken);

        $context?->startingStep($stepContext, $step->messages, $step->options, $step->model);

        $startedAt = hrtime(true);

        try {
            $source = $call($stepContext);
        } catch (Throwable $throwable) {
            $context?->stepFailed($stepContext, $throwable, $this->elapsedMilliseconds($startedAt), $step->model);

            throw $throwable;
        }

        return new StepResult($source, $step, $stepContext, $startedAt);
    }

    /**
     * Decode the last message of a streamed step that has a schema, since a provider may send commentary before the answer.
     *
     * @param  array<string, mixed>|null  $schema
     * @param  Generator<int, StreamEvent, mixed, StepResponse|null>  $stream
     * @return Generator<int, StreamEvent, mixed, StepResponse|null>
     */
    protected function withStructuredOutput(?array $schema, Generator $stream): Generator
    {
        $answer = '';

        foreach ($stream as $event) {
            if ($event instanceof TextStart) {
                $answer = '';
            } elseif ($event instanceof TextDelta) {
                $answer .= $event->delta;
            }

            yield $event;
        }

        $response = $stream->getReturn();

        if ($response instanceof StepResponse && $response->structured === null && filled($schema)) {
            $response->text = $answer ?: $response->text;
            $response->structured = $this->decodeStructuredOutput($response->text);
        }

        return $response;
    }

    /**
     * A step that middleware answered itself was never attempted and reports nothing.
     */
    protected function stepCompleted(?RunContext $context, ?StepResult $attempt, StepResponse $response): void
    {
        if ($attempt instanceof StepResult) {
            $context?->stepCompleted($attempt->context, $response, $this->elapsedMilliseconds($attempt->startedAt), $attempt->step->model);
        }
    }

    /**
     * Report a failed generation attempt when one was made.
     */
    protected function stepFailed(?RunContext $context, ?StepResult $attempt, Throwable $exception): void
    {
        if ($attempt instanceof StepResult) {
            $context?->stepFailed($attempt->context, $exception, $this->elapsedMilliseconds($attempt->startedAt), $attempt->step->model);
        }
    }

    /**
     * A continuation replays only unchanged history, model and instructions.
     *
     * @param  Message[]  $history
     */
    protected function stepContextFor(PendingStep $step, ?PendingStep $previous, array $history, ?string $continuationToken): StepContext
    {
        $unchanged = $step->messages === $history && $step->model === $previous?->model && $step->instructions === $previous?->instructions;

        return new StepContext(
            stepNumber: $step->number,
            isFinalStep: $step->isFinalStep,
            continuationToken: $unchanged ? $continuationToken : null,
        );
    }

    /**
     * The stream events describing a step response that was produced without streaming.
     *
     * @return Generator<int, StreamEvent>
     */
    protected function eventsFor(string $invocationId, TextProvider $provider, string $model, StepResponse $response): Generator
    {
        yield (new StreamStart($this->generateEventId(), $provider->name(), $model, time()))->withInvocationId($invocationId);

        if (filled($response->text)) {
            $messageId = $this->generateEventId();

            yield (new TextStart($this->generateEventId(), $messageId, time()))->withInvocationId($invocationId);
            yield (new TextDelta($this->generateEventId(), $messageId, $response->text, time()))->withInvocationId($invocationId);
            yield (new TextEnd($this->generateEventId(), $messageId, time()))->withInvocationId($invocationId);
        }

        foreach ($response->toolCalls as $toolCall) {
            yield (new ToolCallEvent($this->generateEventId(), $toolCall, time()))->withInvocationId($invocationId);
        }
    }

    /**
     * Resolve the step budget: explicit `maxSteps`, else 1.5x tools capped at the ceiling, else 5.
     *
     * @param  array<Tool|ProviderTool>  $tools
     */
    protected function resolveMaxSteps(?TextGenerationOptions $options, array $tools): int
    {
        if ($options?->maxSteps !== null) {
            return max(1, $options->maxSteps);
        }

        $count = ToolSearch::budget($tools);
        $maxSteps = $count > 0 ? min((int) round($count * 1.5), self::DEFAULT_MAX_STEPS) : 5;

        return $maxSteps + (int) RepairToolCalls::isAppliedTo($options?->agent);
    }

    /**
     * Resolve tool results using the generation options for the current step.
     *
     * @param  array<Tool|ProviderTool>  $tools
     * @return array{array<int, ToolResult>, Collection<int, PendingApproval>}
     */
    private function stepToolResultsWithOptions(StepResponse $result, bool $isFinalStep, array $tools, ?TextGenerationOptions $options, ?RunContext $context = null): array
    {
        return $this->withRepairSetting(
            $options, fn (): array => $this->stepToolResults($result, $isFinalStep, $tools, $context),
        );
    }

    /**
     * Run the given callback with the tool call repair setting the step's agent asks for.
     */
    private function withRepairSetting(?TextGenerationOptions $options, Closure $callback): mixed
    {
        $repairsToolCalls = $this->repairsToolCalls;

        $this->repairsToolCalls = RepairToolCalls::isAppliedTo($options?->agent);

        try {
            return $callback();
        } finally {
            $this->repairsToolCalls = $repairsToolCalls;
        }
    }

    /**
     * Tool results to continue the loop with, plus any pending approvals that pause it.
     *
     * @param  array<Tool|ProviderTool>  $tools
     * @return array{array<int, ToolResult>, Collection<int, PendingApproval>}
     */
    protected function stepToolResults(StepResponse $result, bool $isFinalStep, array $tools, ?RunContext $context = null): array
    {
        return $this->earlyStepToolResults($result)
            ?? $this->approvalAwareToolResults($result->toolCalls, $tools, $isFinalStep, $context);
    }

    /**
     * The early outcome for steps that pause or execute nothing, or null when tools should run.
     *
     * @return array{array<int, ToolResult>, Collection<int, PendingApproval>}|null
     */
    protected function earlyStepToolResults(StepResponse $result): ?array
    {
        if (filled($result->pendingApprovals)) {
            return [[], collect($result->pendingApprovals)];
        }

        if ($result->finishReason !== FinishReason::ToolCalls || blank($result->toolCalls)) {
            return [[], collect()];
        }

        return null;
    }

    /**
     * Get tool results while streaming sub-agent activity.
     *
     * @param  array<Tool|ProviderTool>  $tools
     * @return Generator<int, ToolResultEvent, mixed, array{array<int, ToolResult>, Collection<int, PendingApproval>}>
     */
    protected function streamedStepToolResults(StepResponse $result, bool $isFinalStep, array $tools, string $invocationId, ?TextGenerationOptions $options = null, ?RunContext $context = null): Generator
    {
        if (($earlyOutcome = $this->earlyStepToolResults($result)) !== null) {
            return $earlyOutcome;
        }

        [$resolved, $pendingApprovals] = $this->withRepairSetting(
            $options, fn (): array => $this->resolveToolCalls($result->toolCalls, $tools, $isFinalStep),
        );

        $toolResults = [];

        foreach ($resolved as [$toolCall, $tool]) {
            if (! $tool instanceof AgentTool || $isFinalStep) {
                $toolResults[] = $this->withRepairSetting(
                    $options, fn (): ToolResult => $this->resolvedToolResult($toolCall, $tool, $isFinalStep, $tools, $context),
                );

                continue;
            }

            $events = $this->executeAgentToolStreaming($tool, $toolCall->arguments, $toolCall->id, $context);

            try {
                yield from $this->preliminaryToolResults($events, $toolCall, $invocationId);

                $toolResults[] = $this->recordedToolResult($this->toolResult($toolCall, $events->getReturn()), $context);
            } catch (ToolExecutionException $exception) {
                $toolResults[] = $this->recordedToolResult($this->failedToolResult($toolCall, $exception), $context);
            }
        }

        return [$toolResults, $pendingApprovals];
    }

    /**
     * Get the input of each tool call the step has started streaming but not yet called, updated with the given event.
     *
     * @param  array<string, array{name: string, input: string}>  $toolInputs
     * @return array<string, array{name: string, input: string}>
     */
    protected function unfinishedToolInputs(array $toolInputs, StreamEvent $event): array
    {
        if ($event instanceof ToolInputStart) {
            $toolInputs[$event->toolId] = ['name' => $event->toolName, 'input' => ''];
        } elseif ($event instanceof ToolInputDelta && isset($toolInputs[$event->toolId])) {
            $toolInputs[$event->toolId]['input'] .= $event->delta;
        } elseif ($event instanceof ToolCallEvent) {
            unset($toolInputs[$event->toolCall->id]);
        }

        return $toolInputs;
    }

    /**
     * Get the errors for the tool calls whose input started streaming but that the step never called, such as one cut off by the token limit.
     *
     * @param  array<string, array{name: string, input: string}>  $toolInputs
     * @return Generator<int, ToolInputError>
     */
    protected function unfinishedToolInputErrors(array $toolInputs, string $invocationId): Generator
    {
        foreach ($toolInputs as $id => $toolInput) {
            yield (new ToolInputError(
                $this->generateEventId(),
                $id,
                $toolInput['name'],
                $toolInput['input'],
                'This tool call was not executed because its input did not complete.',
                time(),
            ))->withInvocationId($invocationId);
        }
    }

    /**
     * Report the output a still running tool has produced so far.
     *
     * @param  Generator<int, StreamEvent, mixed, string>  $events
     * @return Generator<int, ToolResultEvent>
     */
    protected function preliminaryToolResults(Generator $events, ToolCall $toolCall, string $invocationId): Generator
    {
        $deltas = [];
        $written = 0;
        $reportedAt = 0;

        foreach ($events as $event) {
            // A sub-agent writing a tool's input has not changed its output, so there is nothing new to report...
            if ($event instanceof ToolInputStart || $event instanceof ToolInputDelta || $event instanceof ToolInputError) {
                continue;
            }

            if ($event instanceof TextDelta) {
                $deltas[] = $event;
                $written += strlen($event->delta);

                // Each report restates the whole output, so one per delta would grow the stream quadratically...
                if ($written - $reportedAt < self::PRELIMINARY_OUTPUT_BYTES) {
                    continue;
                }
            }

            $reportedAt = $written;

            $result = $this->toolResult($toolCall, TextDelta::combine($deltas));

            yield (new ToolResultEvent(
                $this->generateEventId(),
                $result,
                $result->successful(),
                $result->error(),
                time(),
                preliminary: true,
            ))->withInvocationId($invocationId);
        }
    }

    /**
     * Execute a sub-agent tool, streaming its activity while reporting through the run context.
     *
     * @return Generator<int, StreamEvent, mixed, string>
     */
    protected function executeAgentToolStreaming(AgentTool $tool, array $arguments, ?string $toolCallId = null, ?RunContext $context = null): Generator
    {
        $toolInvocationId = (string) Str::uuid7();
        $parentInvocationId = $context?->invocationId;

        $context?->invokingTool($tool, $arguments, $toolInvocationId);

        $startedAt = hrtime(true);

        // Only the sub-agent itself may fail the tool call, so a listener that throws is never reported as a tool failure...
        try {
            $events = $tool->stream(new Request($arguments, $toolCallId, $toolInvocationId));

            // Advanced by hand so every resumption of the child run, not only the first, sees this tool call as its parent...
            while (ParentInvocation::within($parentInvocationId, $toolInvocationId, fn (): bool => $events->valid())) {
                yield $events->current();

                ParentInvocation::within($parentInvocationId, $toolInvocationId, fn () => $events->next());
            }

            $result = (string) $events->getReturn();
        } catch (Throwable $throwable) {
            $context?->toolFailed($tool, $arguments, $throwable, $toolInvocationId, $this->elapsedMilliseconds($startedAt));

            throw new ToolExecutionException($throwable);
        }

        $context?->toolInvoked($tool, $arguments, $result, $toolInvocationId, $this->elapsedMilliseconds($startedAt));

        return $result;
    }

    /**
     * @param  ToolCall[]  $toolCalls
     * @param  array<Tool|ProviderTool>  $tools
     * @return array{array<int, ToolResult>, Collection<int, PendingApproval>}
     */
    protected function approvalAwareToolResults(array $toolCalls, array $tools, bool $isFinalStep = false, ?RunContext $context = null): array
    {
        [$resolved, $pendingApprovals] = $this->resolveToolCalls($toolCalls, $tools, $isFinalStep);

        $toolResults = array_map(
            fn (array $pair): ToolResult => $this->resolvedToolResult($pair[0], $pair[1], $isFinalStep, $tools, $context),
            $resolved,
        );

        return [$toolResults, $pendingApprovals];
    }

    /**
     * Execute the resolved tool call, or mark it as repaired or exhausted when it can no longer run.
     *
     * @param  array<Tool|ProviderTool>  $tools
     */
    protected function resolvedToolResult(ToolCall $toolCall, ?Tool $tool, bool $isFinalStep, array $tools = [], ?RunContext $context = null): ToolResult
    {
        return $this->recordedToolResult(match (true) {
            ! $tool instanceof Tool && $this->repairsToolCalls => $this->toolResult($toolCall, "Tool '{$toolCall->name}' does not exist. Available tools: {$this->availableToolNames($tools)}.", failed: true),
            $isFinalStep => $this->toolResult($toolCall, 'The agent reached its maximum number of steps without running this tool call.', failed: true),
            default => $this->executedToolResult($toolCall, $tool, $context),
        }, $context);
    }

    /**
     * Execute the tool for the given call, returning a failure to the model instead of ending the run.
     */
    protected function executedToolResult(ToolCall $toolCall, Tool $tool, ?RunContext $context = null): ToolResult
    {
        try {
            $response = $this->invokeTool($tool, $toolCall->arguments, $toolCall->id, $context);
        } catch (ToolExecutionException $toolExecutionException) {
            return $this->failedToolResult($toolCall, $toolExecutionException);
        }

        return $this->toolResult($toolCall, (string) $response, data: $response->data);
    }

    /**
     * Report the given tool failure and turn it into a result the model can react to.
     */
    protected function failedToolResult(ToolCall $toolCall, ToolExecutionException $exception): ToolResult
    {
        report($exception->exception);

        return $this->toolResult($toolCall, 'The tool call failed: '.$exception->exception->getMessage(), failed: true);
    }

    /**
     * Answer the recorded step with the result its tool just produced.
     */
    protected function recordedToolResult(ToolResult $result, ?RunContext $context): ToolResult
    {
        $context?->recordToolResult($result);

        return $result;
    }

    /**
     * Create a tool result for the given tool call.
     *
     * @param  array<string, mixed>|null  $data
     */
    protected function toolResult(ToolCall $toolCall, mixed $result, bool $failed = false, ?array $data = null): ToolResult
    {
        return new ToolResult(
            $toolCall->id,
            $toolCall->name,
            $toolCall->arguments,
            $result,
            $toolCall->resultId,
            failed: $failed,
            data: $data,
        );
    }

    /**
     * Split the step's tool calls into executable [ToolCall, Tool] pairs and pending approvals.
     *
     * @param  ToolCall[]  $toolCalls
     * @param  Tool[]  $tools
     * @return array{array<int, array{ToolCall, ?Tool}>, Collection<int, PendingApproval>}
     */
    protected function resolveToolCalls(array $toolCalls, array $tools, bool $isFinalStep): array
    {
        $pendingApprovals = collect();
        $resolved = [];

        foreach ($toolCalls as $toolCall) {
            $tool = $this->findTool($toolCall->name, $tools);
            $toolCall = $this->withModelArguments($toolCall, $tool);

            $approval = $tool instanceof Tool ? $this->approvalForTool($tool, $toolCall) : null;

            if ($approval instanceof Approval) {
                $pendingApprovals->push($this->pendingApproval($toolCall, $approval));

                continue;
            }

            if (! $tool instanceof Tool && ! $isFinalStep && ! $this->repairsToolCalls) {
                throw new NoSuchToolException($toolCall->name);
            }

            $resolved[] = [$toolCall, $tool];
        }

        return [$resolved, $pendingApprovals];
    }

    /**
     * The names of the locally executable tools, as advertised back to a model that called an unknown one.
     *
     * @param  array<Tool|ProviderTool>  $tools
     */
    protected function availableToolNames(array $tools): string
    {
        return implode(', ', array_map(
            ToolNameResolver::resolve(...),
            array_filter($tools, fn (mixed $tool): bool => $tool instanceof Tool),
        )) ?: 'none';
    }

    /**
     * Apply the approval's decisions to the pending pause, returning the updated history and resume state.
     *
     * @param  array<string, Decision>  $approval
     * @param  Message[]  $messages
     * @param  array<Tool|ProviderTool>  $tools
     * @param  array{Collection<int, ToolCall>, Collection<string, ?Tool>, Collection<string, array<string, mixed>>}|null  $validatedApproval  a caller's own eager validateApproval() result, reused instead of re-validating
     */
    protected function resumeFromApproval(array $approval, array $messages, array $tools, ?array $validatedApproval = null, ?RunContext $context = null): ApprovalResumption
    {
        $messages = $this->settleAbandonedToolCalls($messages, exceptLatestAssistantTurn: true);

        [$approvalResults, $shouldContinue] = $this->resolveApprovalResults($approval, $messages, $tools, $validatedApproval, $context);

        $newMessages = [];

        if (filled($approvalResults)) {
            [$messages, $newMessages] = $this->appendApprovalResults($messages, $approvalResults);
        }

        return new ApprovalResumption(
            messages: $messages,
            newMessages: $newMessages,
            results: $approvalResults,
            shouldContinue: $shouldContinue,
        );
    }

    /**
     * @param  array<string, Decision>  $approval
     * @param  Message[]  $messages
     * @param  array<Tool|ProviderTool>  $tools
     * @param  array{Collection<int, ToolCall>, Collection<string, ?Tool>, Collection<string, array<string, mixed>>}|null  $validatedApproval  a caller's own eager validateApproval() result, reused instead of re-validating
     * @return array{array<int, ToolResult>, bool}
     */
    protected function resolveApprovalResults(array $approval, array $messages, array $tools, ?array $validatedApproval = null, ?RunContext $context = null): array
    {
        [$pendingToolCalls, $resolvedTools, $validatedArguments] = $validatedApproval ?? $this->validateApproval($approval, $messages, $tools);

        $toolResults = [];
        $hasBareRejection = false;

        foreach ($pendingToolCalls as $toolCall) {
            $tool = $resolvedTools[$toolCall->id];

            $decision = $tool instanceof Tool && ! $tool instanceof Approvable && ! $tool instanceof RequiresInput
                ? Decision::reject('This tool call was not executed because it was not pending approval.')
                : $approval[$toolCall->id] ?? $approval['*'] ?? Decision::reject('The user rejected this tool call.');

            if ($decision->isRejected()) {
                $hasBareRejection = $hasBareRejection || $decision->result === null;

                $toolResults[] = new ToolResult(
                    $toolCall->id,
                    $toolCall->name,
                    $toolCall->arguments,
                    $decision->result ?? 'The user rejected this tool call.',
                    $toolCall->resultId,
                    denied: true,
                );

                continue;
            }

            if (! $tool instanceof Tool) {
                throw new NoSuchToolException($toolCall->name);
            }

            $arguments = $validatedArguments[$toolCall->id] ?? $this->argumentsForDecision($decision, $toolCall, $tool);
            $failed = false;

            try {
                $result = $this->invokeTool($tool, $arguments, $toolCall->id, $context);
            } catch (Throwable $exception) {
                $failed = true;
                $result = new Response('The tool call failed: '.$exception->getMessage());
            }

            $toolResults[] = new ToolResult(
                $toolCall->id,
                $toolCall->name,
                $arguments,
                (string) $result,
                $toolCall->resultId,
                failed: $failed,
                data: $result->data,
            );
        }

        return [$toolResults, ! $hasBareRejection];
    }

    /**
     * Resolve the arguments a decision executes the tool with.
     *
     * @return array<string, mixed>
     */
    protected function argumentsForDecision(Decision $decision, ToolCall $toolCall, Tool $tool, ?Approval $approval = null): array
    {
        if (! $decision->isSubmitted()) {
            return $decision->arguments ?? $toolCall->arguments;
        }

        $properties = $approval?->inputSchema['properties'] ?? [];

        return [...$toolCall->arguments, ...array_intersect_key($decision->arguments ?? [], $properties)];
    }

    /**
     * Get the tool call without any value the model set for a key only the caller may supply.
     */
    protected function withModelArguments(ToolCall $toolCall, ?Tool $tool): ToolCall
    {
        if (! $tool instanceof RequiresInput) {
            return $toolCall;
        }

        $callerOnly = array_diff_key(
            $tool->input(new JsonSchemaTypeFactory, new Request($toolCall->arguments, $toolCall->id)),
            $tool->schema(new JsonSchemaTypeFactory),
        );

        $modelCall = clone $toolCall;
        $modelCall->arguments = array_diff_key($toolCall->arguments, $callerOnly);

        return $modelCall;
    }

    /**
     * Determine whether the history ends in a pause a real run could have left: every pending call is for a tool the agent still has, and at least one of them asks for approval.
     *
     * @param  Message[]  $messages
     * @param  array<Tool|ProviderTool>  $tools
     */
    public function pausedForApproval(array $messages, array $tools): bool
    {
        [$pendingToolCalls] = $this->pendingToolCalls($messages);

        $pendingTools = $this->toolsForPendingCalls($pendingToolCalls, $tools);

        return ! $pendingTools->containsStrict(null)
            && $pendingToolCalls->contains(fn (ToolCall $toolCall): bool => $this->approvalForTool(
                $pendingTools[$toolCall->id], $this->withModelArguments($toolCall, $pendingTools[$toolCall->id]),
            ) instanceof Approval);
    }

    /**
     * Read a submission carrying a boolean "approved" to a pause that waits only on approval as that approval, the way AG-UI clients resolve an approval interrupt.
     *
     * @param  array<string, Decision>  $approval
     * @param  Message[]  $messages
     * @param  array<Tool|ProviderTool>  $tools
     * @return array<string, Decision>
     */
    public function approvalDecisionsFor(array $approval, array $messages, array $tools): array
    {
        [$pendingToolCalls] = $this->pendingToolCalls($messages);

        $pendingTools = $this->toolsForPendingCalls($pendingToolCalls, $tools);

        foreach ($pendingToolCalls as $toolCall) {
            $decision = $approval[$toolCall->id] ?? null;

            if (! $decision?->isSubmitted() || ! is_bool($approved = $decision->arguments['approved'] ?? null)) {
                continue;
            }

            $tool = $pendingTools[$toolCall->id];

            if ($this->approvalForTool($tool, $this->withModelArguments($toolCall, $tool))?->inputSchema === null) {
                $approval[$toolCall->id] = $approved ? Decision::approve() : Decision::reject();
            }
        }

        return $approval;
    }

    /**
     * Find the tool each pending call is for, keyed by the call's id.
     *
     * @param  Collection<int, ToolCall>  $pendingToolCalls
     * @param  array<Tool|ProviderTool>  $tools
     * @return Collection<string, ?Tool>
     */
    protected function toolsForPendingCalls(Collection $pendingToolCalls, array $tools): Collection
    {
        return $pendingToolCalls->mapWithKeys(fn (ToolCall $toolCall): array => [
            $toolCall->id => $this->findTool($toolCall->name, $tools),
        ]);
    }

    /**
     * Validate the approval's decisions against the pending tool calls, throwing on any mismatch.
     *
     * @param  array<string, Decision>  $approval
     * @param  Message[]  $messages
     * @param  array<Tool|ProviderTool>  $tools
     * @return array{Collection<int, ToolCall>, Collection<string, ?Tool>, Collection<string, array<string, mixed>>}
     */
    public function validateApproval(array $approval, array $messages, array $tools): array
    {
        [$pendingToolCalls, $resolvedToolCallIds] = $this->pendingToolCalls($messages);

        $pendingIds = $pendingToolCalls->pluck('id');

        $decisionIds = collect(array_keys($approval))->reject(
            fn ($id): bool => $id === '*',
        );

        $resolvedTools = $this->toolsForPendingCalls($pendingToolCalls, $tools);

        $pendingToolCalls = $pendingToolCalls->map(
            fn (ToolCall $toolCall): ToolCall => $this->withModelArguments($toolCall, $resolvedTools[$toolCall->id]),
        );

        $approvals = $pendingToolCalls->mapWithKeys(fn (ToolCall $toolCall): array => [
            $toolCall->id => $this->approvalForTool($resolvedTools[$toolCall->id], $toolCall),
        ]);

        $gated = $pendingToolCalls->filter(
            fn (ToolCall $toolCall): bool => $approvals[$toolCall->id] instanceof Approval
        );

        $unknown = $decisionIds->diff($pendingIds);

        $missing = array_key_exists('*', $approval)
            ? collect()
            : $gated->pluck('id')->diff($decisionIds);

        if ($unknown->isNotEmpty() || $missing->isNotEmpty()) {
            $message = $unknown->intersect($resolvedToolCallIds)->isNotEmpty()
                ? 'Approval decisions include already-resolved tool call ids.'
                : 'Approval decisions do not match the pending tool calls.';

            throw new ApprovalMismatchException($message, $this->pendingApprovalsFor($gated, $approvals));
        }

        if ($pendingToolCalls->isEmpty()) {
            throw new ApprovalMismatchException('There are no tool calls pending approval.', collect());
        }

        $submittedWithoutInput = $gated->filter(
            fn (ToolCall $toolCall): bool => ($approval[$toolCall->id] ?? null)?->isSubmitted() && $approvals[$toolCall->id]->inputSchema === null
        );

        if ($submittedWithoutInput->isNotEmpty()) {
            throw new ApprovalMismatchException('Values may only be submitted to a pause waiting on input.', $this->pendingApprovalsFor($submittedWithoutInput, $approvals));
        }

        return [$pendingToolCalls, $resolvedTools, $this->validatedArguments($gated, $approval, $approvals, $resolvedTools)];
    }

    /**
     * Resolve the arguments each approved decision runs its tool with, validating them against the input schema the tool declared.
     *
     * @param  Collection<int, ToolCall>  $gated
     * @param  array<string, Decision>  $approval
     * @param  Collection<string, ?Approval>  $approvals
     * @param  Collection<string, ?Tool>  $tools
     * @return Collection<string, array<string, mixed>>
     *
     * @throws InvalidToolInputException
     */
    protected function validatedArguments(Collection $gated, array $approval, Collection $approvals, Collection $tools): Collection
    {
        $arguments = $gated
            ->reject(fn (ToolCall $toolCall) => ($approval[$toolCall->id] ?? $approval['*'])->isRejected())
            ->mapWithKeys(fn (ToolCall $toolCall): array => [$toolCall->id => $this->argumentsForDecision(
                $approval[$toolCall->id] ?? $approval['*'], $toolCall, $tools[$toolCall->id], $approvals[$toolCall->id],
            )]);

        $errors = $gated->flatMap(function (ToolCall $toolCall) use ($arguments, $approvals, $tools) {
            if (! $arguments->has($toolCall->id) || $approvals[$toolCall->id]->inputSchema === null) {
                return [];
            }

            $tool = $tools[$toolCall->id];

            $inputSchema = $tool instanceof RequiresInput
                ? $this->inputSchemaFor($tool, new Request($arguments[$toolCall->id], $toolCall->id))
                : $approvals[$toolCall->id]->inputSchema;

            return collect($this->inputValidator($inputSchema, $arguments[$toolCall->id])->errors()->messages())
                ->mapWithKeys(fn (array $messages, string $key): array => ["{$toolCall->id}.{$key}" => $messages]);
        });

        // A retry must answer every pause again, so the error carries all of them rather than only the invalid ones...
        if ($errors->isNotEmpty()) {
            throw InvalidToolInputException::withPendingApprovals($errors->all(), $this->pendingApprovalsFor($gated, $approvals));
        }

        return $arguments;
    }

    /**
     * Build a validator for the input values a tool declared, ignoring every other argument.
     *
     * @param  array<string, mixed>  $inputSchema
     * @param  array<string, mixed>  $arguments
     */
    protected function inputValidator(array $inputSchema, array $arguments): ValidatorContract
    {
        return Validator::make(array_intersect_key($arguments, $inputSchema['properties'] ?? []), JsonSchema::rules($inputSchema));
    }

    /**
     * Resolve the approval requirement for a tool call already stripped of caller-only values, or null when it is not gated.
     */
    protected function approvalForTool(?Tool $tool, ToolCall $toolCall): ?Approval
    {
        if (! $tool instanceof Tool) {
            return null;
        }

        $request = new Request($toolCall->arguments, $toolCall->id);

        $approval = $tool instanceof Approvable ? $tool->shouldRequestApproval($request) : null;

        if ($tool instanceof RequiresInput && ($inputSchema = $this->outstandingInput($tool, $request)) !== null) {
            return new Approval($approval?->reason, $inputSchema, $approval?->data);
        }

        return $approval;
    }

    /**
     * Get the input schema of a tool whose call is missing values or carries invalid ones, or null once it carries them all.
     *
     * @return array<string, mixed>|null
     */
    protected function outstandingInput(RequiresInput $tool, Request $request): ?array
    {
        $inputSchema = $this->inputSchemaFor($tool, $request);

        return $this->inputValidator($inputSchema, $request->all())->fails() ? $inputSchema : null;
    }

    /**
     * Get the input schema a tool declares for the given request.
     *
     * @return array<string, mixed>
     */
    protected function inputSchemaFor(RequiresInput $tool, Request $request): array
    {
        return (new ObjectSchema($tool->input(new JsonSchemaTypeFactory, $request)))->toSchema();
    }

    /**
     * Generate a unique stream event ID.
     */
    protected function generateEventId(): string
    {
        return strtolower((string) Str::uuid7());
    }

    /**
     * Build an assistant message from the given step response.
     */
    protected function buildAssistantMessage(StepResponse $result): AssistantMessage
    {
        return new AssistantMessage(
            $result->text,
            collect($result->toolCalls),
            $result->replayBlocks,
        );
    }

    protected function buildStep(StepResponse $result): Step
    {
        return (new Step(
            $result->text,
            $result->toolCalls,
            [],
            $result->finishReason,
            $result->usage,
            $result->meta,
            $result->reasoning,
            $result->replayBlocks,
            $result->providerToolCalls,
        ))->withRawResponse($result->raw);
    }

    /**
     * Build the response for a run that ended before any step completed.
     */
    protected function emptyResponse(TextProvider $provider, string $model, array $newMessages): TextResponse
    {
        return (new TextResponse('', new TextUsage, new Meta($provider->name(), $model)))
            ->withMessages(collect($newMessages));
    }

    /**
     * Build the final text response from all generated steps.
     */
    protected function buildFinalResponse(
        Collection $steps,
        array $newMessages,
        ?StepResponse $lastResult,
    ): TextResponse {
        $finalStep = $steps->last();

        $reasoningText = static::joinReasoning($steps->pluck('reasoning'));

        $totalUsage = $steps->reduce(
            fn (TextUsage $carry, Step $step): TextUsage => $carry->add($step->usage),
            new TextUsage,
        );

        $newMessages = collect($newMessages)->values();

        if ($lastResult?->structured !== null) {
            return (new StructuredTextResponse(
                $lastResult->structured,
                $finalStep->text,
                $totalUsage,
                $finalStep->meta,
            ))->withMessages($newMessages)->withToolCallsAndResults(
                toolCalls: $steps->flatMap(fn (Step $s): array => $s->toolCalls),
                toolResults: $newMessages
                    ->whereInstanceOf(ToolResultMessage::class)
                    ->flatMap(fn (ToolResultMessage $message): Collection => $message->toolResults),
            )->withSteps($steps)->withReasoning($reasoningText)->withRawResponse($lastResult->raw);
        }

        return (new TextResponse(
            $finalStep->text,
            $totalUsage,
            $finalStep->meta,
        ))->withMessages($newMessages)->withSteps($steps)->withReasoning($reasoningText)->withRawResponse($lastResult?->raw);
    }

    /**
     * Ensure at most one tool search wrapper is registered per request.
     *
     * @param  Tool[]  $tools
     */
    protected function ensureSingleToolSearch(array $tools): void
    {
        if (count(array_filter($tools, fn ($tool): bool => $tool instanceof ToolSearch)) > 1) {
            throw new LogicException('Only a single tool search wrapper may be registered per request.');
        }
    }

    /**
     * Drop and log provider tools the provider cannot run, unwrapping tool search into its deferred tools.
     *
     * @param  array<Tool|ProviderTool>  $tools
     * @return array<Tool|ProviderTool>
     */
    protected function toolsSupportedBy(TextProvider $provider, array $tools): array
    {
        $supported = (new Collection($tools))->flatMap(fn ($tool): array => match (true) {
            $tool instanceof CodeExecution => $provider instanceof SupportsCodeExecution ? [$tool] : [],
            $tool instanceof FileSearch => $provider instanceof SupportsFileSearch ? [$tool] : [],
            $tool instanceof ToolSearch => $provider instanceof SupportsToolSearch ? [$tool] : $tool->tools,
            $tool instanceof WebFetch => $provider instanceof SupportsWebFetch ? [$tool] : [],
            $tool instanceof WebSearch => $provider instanceof SupportsWebSearch ? [$tool] : [],
            $tool instanceof ProviderTool => [],
            default => [$tool],
        });

        $skipped = (new Collection($tools))
            ->filter(fn ($tool): bool => $tool instanceof ProviderTool && ! $tool instanceof ToolSearch && ! in_array($tool, $supported->all(), true))
            ->map(fn (ProviderTool $tool): string => class_basename($tool));

        if ($skipped->isNotEmpty()) {
            Log::warning('AI provider ['.$provider->name().'] skipped provider tools it does not support: ['.$skipped->implode(', ').'].');
        }

        return $supported->all();
    }
}
