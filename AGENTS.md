This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

MOST IMPORTANT THING - no need of unnecessary comments. Write self-documenting code; comment only to state a non-obvious constraint the code can't show. Never multi-line — a single line at most. Docblocks carry type annotations (`@return`, `@param`, `@var`) only, plus at most one short prose line.

## Working Conventions

- Never post GitHub comments or reviews on the maintainer's behalf — PRs and commits only.
- Never write diff-defending comments (justifying why a line looks the way it does); comment only on constraints the code can't show.
- Omit `Co-Authored-By: Claude` from commit messages.
- Pushpak is the maintainer of laravel/ai — frame design advice as "what's right for the library," not "how to pass review."
- Never edit UPGRADE.md while working — note the upgrade step in the PR description instead; UPGRADE.md is raised separately. When it is written, scope the entry to the actual breaking change (e.g. the new column), not the whole feature.
- `code-review` works in subagents; `pr-review` is human-invocation only. Reviewing fork PRs needs `gh api .../approve`. Running Pest needs a clean-path worktree plus a real `composer install`.
- Tautological tests considered harmful — every test must be able to fail on a real behavior change. Skip assertions that restate the fixture, type-check a hard-coded return, or re-cover a path another test already pins with full equality.

## Peer SDKs

laravel/ai is the Laravel counterpart of these agent SDKs. When scoping or designing a feature (sandboxes, sessions, harnesses, memory, structured output, streaming protocols), research how each peer models it alongside the provider docs, and name the peer precedent in the plan or PR description. Prefer the design that fits Laravel conventions over a port of any one peer.

- Vercel AI SDK: https://ai-sdk.dev/docs (harnesses: https://ai-sdk.dev/docs/ai-sdk-harnesses/overview)
- Flue agent framework (Pi harness, sandboxes, durable sessions): https://flueframework.com/docs
- Pydantic AI: https://ai.pydantic.dev
- LangChain / LangGraph: https://docs.langchain.com
- LlamaIndex: https://docs.llamaindex.ai
- OpenAI Agents SDK: https://openai.github.io/openai-agents-python
- Claude Agent SDK: https://docs.anthropic.com/en/docs/agent-sdk

## Project Overview

This is **laravel/ai** — the official AI SDK for Laravel. It provides a unified API for interacting with multiple AI providers (OpenAI, Anthropic, Gemini, Bedrock, Mistral, Groq, DeepSeek, Ollama, xAI, OpenRouter, Azure OpenAI, ElevenLabs, Cohere, Voyage AI, Jina, and any OpenAI-compatible endpoint). Capabilities include text generation with agents/tools, conversations, human-in-the-loop tool approvals, image generation, audio synthesis/transcription, vector embeddings, reranking, and vector stores.

- **PHP 8.3+** required, **Laravel 12.x / 13.x** components
- All providers use native gateway implementations — there is no Prism dependency.
- PSR-4 namespace: `Laravel\Ai\` maps to `src/`
- Base branch: `1.x`

## Common Commands

```bash
# Run all tests EXCEPT integration tests (default — avoids live API calls)
vendor/bin/pest --exclude-group integration

# Run a single test file
vendor/bin/pest tests/Feature/Providers/Gemini/FileGatewayTest.php

# Run a specific test by name
vendor/bin/pest --filter "get file sends correct request"

# Run tests for a specific provider
vendor/bin/pest tests/Feature/Providers/Gemini/

# Run integration tests only (makes real API calls — use sparingly)
vendor/bin/pest --group integration

# Lint / format code (Laravel Pint)
vendor/bin/pint
```

> **Important:** Always use `--exclude-group integration` when running the full test suite. Integration tests make real API calls and cost money. Only run them explicitly with `--group integration` when testing live provider behaviour.

## Architecture

### Manager Pattern

`AiManager` extends Laravel's `MultipleInstanceManager` and is the central entry point. It creates provider instances via driver methods (e.g., `createOpenaiDriver`, `createAnthropicDriver`, `createBedrockDriver`, `createOpenaiCompatibleDriver`). The `Ai` facade wraps this manager. Each provider is resolved by name from `config/ai.php`. The `Enums\Lab` enum lists every provider key.

### Provider Layer

`Providers\Provider` is the abstract base class. Concrete providers (e.g., `OpenAiProvider`, `AnthropicProvider`) implement capability interfaces from `Contracts\Providers\` (e.g., `TextProvider`, `ImageProvider`, `AudioProvider`, `EmbeddingProvider`). Not all providers implement all interfaces — calling an unsupported capability throws a `LogicException`.

Provider capabilities are composed via traits in `Providers\Concerns\`. Provider-hosted tools live in `Providers\Tools\` (`WebSearch`, `WebFetch`, `FileSearch`, `ProviderTool`).

### Gateway Layer

Gateways (`Contracts\Gateway\`) abstract the actual HTTP calls to AI APIs. There are 9 gateway interfaces: `StepTextGateway`, `ImageGateway`, `AudioGateway`, `EmbeddingGateway`, `TranscriptionGateway`, `FileGateway`, `StoreGateway`, `RerankingGateway`, and the base `Gateway`.

Text generation is step-based: gateways implement `StepTextGateway` (one model round-trip per step) and `Gateway\TextGenerationLoop` orchestrates multi-step tool-calling loops, producing `StepResponse`s with a shared `StepContext`. `TextGenerationOptions` carries per-request options.

Every provider has a native gateway implementation in a `Gateway\` subdirectory (e.g., `Gateway\OpenAi\OpenAiGateway`, `Gateway\Anthropic\AnthropicGateway`, `Gateway\Gemini\GeminiGateway`, `Gateway\Bedrock\BedrockTextGateway`, `Gateway\AzureOpenAi\AzureOpenAiGateway`, `Gateway\OpenAiCompatible\OpenAiCompatibleGateway`). Bedrock uses the AWS SDK (`aws/aws-sdk-php`) and supports cross-account AssumeRole credentials.

### Transcription Context

Use official provider docs as the source of truth for transcription context fields:

- OpenAI `context()` maps to `prompt` for non-diarized transcription. Do not send `prompt` with `gpt-4o-transcribe-diarize`; OpenAI documents that diarized transcription does not support prompts: https://platform.openai.com/docs/guides/speech-to-text
- Mistral `context()` maps to `context_bias`, not `prompt`. Mistral documents context biasing as words or phrases for names, technical terms, and domain vocabulary: https://docs.mistral.ai/capabilities/audio_transcription/offline_transcription
- Gemini biases speech recognition with `generation_config.transcription_config.custom_vocabulary` on the `gemini-3.5-transcribe` models. Google documents it as incompatible with speaker diarization and word-level timestamps: https://ai.google.dev/gemini-api/docs/transcribe
- ElevenLabs documents STT biasing as `keyterms`, not free-form context. Do not map generic transcription `context()` to ElevenLabs unless a dedicated keyterms API is added: https://elevenlabs.io/docs/api-reference/speech-to-text/convert

### Reasoning

`$response->reasoning` is the reasoning of every step of a turn, blank-line separated. Gateways fill `StepResponse::$reasoning` from the field the provider documents; `Concerns\JoinsReasoning` owns the join rule for both the parsed and the streamed path.

- Providers that need their reasoning replayed put it in `StepResponse::$replayBlocks`, and `DatabaseConversationStore` persists those blocks as `replay_blocks` on a turn paused for tool approval so the resume replays them. Mistral documents that stripping `ThinkChunk` from a replayed assistant message degrades output quality: https://docs.mistral.ai/capabilities/reasoning/ OpenRouter documents that `reasoning_details` must be replayed unmodified and in order: https://openrouter.ai/docs/use-cases/reasoning-tokens
- Groq only sends `message.reasoning` on GPT-OSS models or when the caller sets `reasoning_format: 'parsed'`; the default for other reasoning models is `raw`, which leaves the reasoning in `<think>` tags inside the answer. Do not send `reasoning_format` by default — Groq returns a 400 for it on non-reasoning and GPT-OSS models: https://console.groq.com/docs/reasoning

### Agent System

Agents implement `Contracts\Agent` and use the `Promptable` trait, which provides `prompt()`, `stream()`, `queue()`, `broadcast()`, `broadcastNow()`, and `broadcastOnQueue()` methods. Agents define `instructions()` and optionally `tools()`, `middleware()`, and `schema()` (for structured output).

Key classes:
- `Prompts\AgentPrompt` — wraps agent + prompt + attachments for provider dispatch
- `Responses\AgentResponse` — synchronous response
- `Responses\StreamableAgentResponse` — streaming response (handles SSE events; can emit the Vercel AI SDK data-stream protocol via `Responses\Concerns\CanStreamUsingVercelProtocol`)
- `Responses\StructuredAgentResponse` — typed/structured output
- `Responses\QueuedAgentResponse` — queued dispatch

Streaming emits typed events from `Streaming\Events\` (`TextStart`/`TextDelta`/`TextEnd`, `ReasoningStart`/`ReasoningDelta`/`ReasoningEnd`, `ToolCall`, `ToolResult`, `ToolApprovalRequest`, `Citation`, `Error`, `StreamStart`/`StreamEnd`, `ProviderToolEvent`).

PHP 8 attributes (`Attributes\`) configure agents declaratively: `#[Provider]`, `#[Model]`, `#[Timeout]`, `#[MaxSteps]`, `#[MaxTokens]`, `#[Temperature]`, `#[TopP]`, `#[Strict]`, `#[WithoutBroadcasting]`, `#[UseCheapestModel]`, `#[UseSmartestModel]`.

### Conversations

Agents implementing `Contracts\Conversational` (via the `Concerns\RemembersConversations` trait) persist message history: `forUser()`, `forParticipant()`, `continue()`, `continueLastConversation()`, `messages()`. Storage goes through the `Contracts\ConversationStore` interface, backed by `Storage\DatabaseConversationStore` with the `Models\Conversation` / `Models\ConversationMessage` Eloquent models (participants are stored polymorphically). The package publishes a migration for the `agent_conversations` tables.

### Human-in-the-Loop Tool Approvals

Tools implementing `Contracts\Approvable` pause execution until the user decides. `Approvals\` contains `Approval`, `PendingApproval`, `Decision`, and `Decisions`. Prompt methods accept `Decisions|string`, so a paused run is resumed by passing decisions back to `prompt()`/`stream()`/`queue()`. `Events\ToolApprovalRequested` / `ToolApprovalResolved` fire around the pause, and streams emit a `ToolApprovalRequest` event.

### Tools

Tools implement `Contracts\Tool` with `description()`, `handle(Request)`, and `schema(JsonSchema)` methods. Built-ins in `Tools\`:

- `SimilaritySearch` — vector search against a store
- `AgentTool` — use another agent as a tool (agents implementing `Contracts\CanActAsTool`)
- `McpTool` / `McpServerTool` — Model Context Protocol tools
- `FileStorage` and the `Tools\Filesystem\` suite (`ReadFile`, `WriteFile`, `CopyFile`, `DeleteFile`, `ListFiles`, `FileExists`, `GetFileMetadata`, `GetFileUrl`) — filesystem access over Laravel disks

### Testing / Faking

The `AiManager` includes `InteractsWithFake*` traits for all operations (agents, audio, embeddings, images, files, stores, transcriptions, reranking). Each has a corresponding `Fake*Gateway` class in `Gateway\`. Tests use Orchestra Testbench with `AiServiceProvider` registered. The suite runs in parallel.

### Events

30+ event classes in `Events\` cover the full lifecycle: `AgentPrompted`, `AgentStreamed`, `AgentFailedOver`, `ProviderFailedOver`, `AudioGenerated`, `ImageGenerated`, `EmbeddingsGenerated`, `InvokingTool`, `ToolInvoked`, `ToolApprovalRequested`, etc. Streaming has its own event hierarchy in `Streaming\Events\`.

### Global Helpers

`functions.php` (autoloaded) provides `agent()` for creating anonymous agents, `pipeline()` for Laravel pipelines, and `ulid()` for ID generation.

### Artisan Commands

- `php artisan make:agent` — scaffold a new agent class
- `php artisan make:tool` — scaffold a new tool class
- `php artisan make:agent-middleware` — scaffold agent middleware
- `php artisan agent:chat` — interactive chat with an agent

## Supported Providers

This is the source of truth for which capabilities each provider exposes. Each capability maps to a `Contracts\Providers\` interface (e.g., `TextProvider`, `ImageProvider`).

---

### OpenAI

- Before fixing OpenAI behaviour, check which models produce it against https://developers.openai.com/api/docs/deprecations. Fix what current models do, and close a report whose behaviour only deprecated models show.


**API docs:** https://platform.openai.com/docs/api-reference

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://platform.openai.com/docs/api-reference/responses |
| Image generation | `ImageProvider` | https://platform.openai.com/docs/api-reference/images |
| Audio synthesis (TTS) | `AudioProvider` | https://platform.openai.com/docs/api-reference/audio/createSpeech |
| Audio transcription (STT) | `TranscriptionProvider` | https://platform.openai.com/docs/api-reference/audio/createTranscription |
| Embeddings | `EmbeddingProvider` | https://platform.openai.com/docs/api-reference/embeddings |
| Classification | `ClassificationProvider` | https://developers.openai.com/api/docs/guides/decisions |
| File management | `FileProvider` | https://platform.openai.com/docs/api-reference/files |
| Vector store | `StoreProvider` | https://platform.openai.com/docs/api-reference/vector-stores |
| Code execution (tool) | `SupportsCodeExecution` | https://platform.openai.com/docs/guides/tools-code-interpreter |
| Web search (tool) | `SupportsWebSearch` | https://platform.openai.com/docs/guides/tools/web-search |
| File search (tool) | `SupportsFileSearch` | https://platform.openai.com/docs/guides/tools/file-search |

---

### Anthropic

**API docs:** https://docs.anthropic.com/en/api/getting-started

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.anthropic.com/en/api/messages |
| File management | `FileProvider` | https://docs.anthropic.com/en/api/files |
| Code execution (tool) | `SupportsCodeExecution` | https://platform.claude.com/docs/en/agents-and-tools/tool-use/code-execution-tool |
| Web fetch (tool) | `SupportsWebFetch` | https://docs.anthropic.com/en/docs/agents-and-tools/tool-use |
| Web search (tool) | `SupportsWebSearch` | https://docs.anthropic.com/en/docs/agents-and-tools/web-search |

---

### Gemini (Google)

**API docs:** https://ai.google.dev/api/interactions-api
**Migration guide:** https://ai.google.dev/gemini-api/docs/migrate-to-interactions

> Text, images, speech, and transcription go through the Interactions API (`POST /v1beta/interactions`). Embeddings, files, and vector stores keep their own endpoints.

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://ai.google.dev/gemini-api/docs/interactions/text-generation |
| Image generation | `ImageProvider` | https://ai.google.dev/gemini-api/docs/interactions/image-generation |
| Audio synthesis (TTS) | `AudioProvider` | https://ai.google.dev/gemini-api/docs/interactions/speech-generation |
| Audio transcription (STT) | `TranscriptionProvider` | https://ai.google.dev/gemini-api/docs/transcribe |
| Embeddings | `EmbeddingProvider` | https://ai.google.dev/api/embeddings |
| File management | `FileProvider` | https://ai.google.dev/api/files |
| Vector store | `StoreProvider` | https://ai.google.dev/api/semantic-retrieval/corpora |
| Code execution (tool) | `SupportsCodeExecution` | https://ai.google.dev/gemini-api/docs/code-execution |
| File search (tool) | `SupportsFileSearch` | https://ai.google.dev/gemini-api/docs/grounding |
| Web fetch (tool) | `SupportsWebFetch` | https://ai.google.dev/gemini-api/docs/grounding |
| Web search (tool) | `SupportsWebSearch` | https://ai.google.dev/gemini-api/docs/grounding |

---

### Amazon Bedrock

**API docs:** https://docs.aws.amazon.com/bedrock/latest/APIReference/

> Uses the AWS SDK (Converse / ConverseStream APIs) rather than HTTP gateways. Supports static credentials and cross-account AssumeRole.

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.aws.amazon.com/bedrock/latest/APIReference/API_runtime_Converse.html |
| Image generation | `ImageProvider` | https://docs.aws.amazon.com/bedrock/latest/APIReference/API_runtime_InvokeModel.html |
| Embeddings | `EmbeddingProvider` | https://docs.aws.amazon.com/bedrock/latest/APIReference/API_runtime_InvokeModel.html |

---

### Mistral

**API docs:** https://docs.mistral.ai/api

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.mistral.ai/api#tag/chat/operation/chat_v1_chat_completions_post |
| Embeddings | `EmbeddingProvider` | https://docs.mistral.ai/api/endpoint/embeddings |
| Audio transcription (STT) | `TranscriptionProvider` | https://docs.mistral.ai/api/endpoint/audio/transcriptions |

---

### Groq

**API docs:** https://console.groq.com/docs/api-reference

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://console.groq.com/docs/api-reference#chat-create |
| Audio transcription (STT) | `TranscriptionProvider` | https://console.groq.com/docs/speech-to-text |
| Code execution (tool) | `SupportsCodeExecution` | https://console.groq.com/docs/code-execution |
| Web search (tool) | `SupportsWebSearch` | https://console.groq.com/docs/browser-search |

---

### Azure OpenAI

**API docs:** https://learn.microsoft.com/en-us/azure/ai-services/openai/reference

> Uses `Gateway\AzureOpenAi\AzureOpenAiGateway` backed by the OpenAI-compatible `/openai/v1/` endpoint. Tool call follow-ups send the full conversation in `input` rather than using `previous_response_id`, which may not be available on all Azure deployments depending on response storage settings.

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://learn.microsoft.com/en-us/azure/ai-services/openai/how-to/responses |
| Image generation | `ImageProvider` | https://learn.microsoft.com/en-us/azure/ai-services/openai/dall-e-quickstart |
| Embeddings | `EmbeddingProvider` | https://learn.microsoft.com/en-us/azure/ai-services/openai/reference#embeddings |
| File management | `FileProvider` | https://learn.microsoft.com/en-us/azure/ai-services/openai/how-to/responses |
| Vector store | `StoreProvider` | https://learn.microsoft.com/en-us/azure/ai-services/openai/how-to/file-search |
| Code execution (tool) | `SupportsCodeExecution` | https://learn.microsoft.com/en-us/azure/foundry/openai/how-to/responses |
| Web search (tool) | `SupportsWebSearch` | https://learn.microsoft.com/en-us/azure/ai-services/openai/how-to/responses |
| File search (tool) | `SupportsFileSearch` | https://learn.microsoft.com/en-us/azure/ai-services/openai/how-to/file-search |
| Tool search (tool) | `SupportsToolSearch` | https://learn.microsoft.com/en-us/azure/foundry/openai/how-to/tool-search |

---

### Laravel Cloud

**API docs:** https://laravel.com/cloud/docs/model-gateway

> Uses `Gateway\LaravelCloud\LaravelCloudGateway`, which sends Claude models to the gateway's Anthropic Messages endpoint and every other model statelessly to its Responses endpoint. The gateway accepts files only inline, and embeds Nova inputs as documents unless the caller passes `input_type: search_query` as a provider option.

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://laravel.com/cloud/docs/model-gateway#api-formats |
| Embeddings | `EmbeddingProvider` | https://laravel.com/cloud/docs/model-gateway#embedding-models |
| Classification | `ClassificationProvider` | https://developers.cloudflare.com/workers-ai/models/clef-2/ |

---

### OpenAI-Compatible

> Generic provider for any endpoint speaking the OpenAI Chat Completions protocol (LM Studio, vLLM, LiteLLM, etc.). Configured with a `url` (`OPENAI_COMPATIBLE_URL`); uses `Gateway\OpenAiCompatible\OpenAiCompatibleGateway`.

| Capability | Interface |
|---|---|
| Text generation & streaming | `TextProvider` |
| Embeddings | `EmbeddingProvider` |
| Audio transcription (STT) | `TranscriptionProvider` |
| Classification | `ClassificationProvider` |

---

### OpenRouter

**API docs:** https://openrouter.ai/docs/api/reference/overview

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://openrouter.ai/docs/api/reference/overview |
| Image generation | `ImageProvider` | https://openrouter.ai/docs/api/reference/overview |
| Audio synthesis (TTS) | `AudioProvider` | https://openrouter.ai/docs/api/reference/overview |
| Audio transcription (STT) | `TranscriptionProvider` | https://openrouter.ai/docs/api/reference/overview |
| Embeddings | `EmbeddingProvider` | https://openrouter.ai/docs/api/reference/overview |
| Reranking | `RerankingProvider` | https://openrouter.ai/docs/api/api-reference/rerank/submit-a-rerank-request |
| Classification | `ClassificationProvider` | https://openrouter.ai/docs/api/api-reference/alphadecisions/submit-a-decisions-questions-and-answers-request |
| Web search (tool) | `SupportsWebSearch` | https://openrouter.ai/docs/features/web-search |

---

### xAI (Grok)

**API docs:** https://docs.x.ai/overview

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.x.ai/api#tag/chat |
| Image generation | `ImageProvider` | https://docs.x.ai/api#tag/image-generation |
| Code execution (tool) | `SupportsCodeExecution` | https://docs.x.ai/developers/tools/code-execution |
| File search (tool) | `SupportsFileSearch` | https://docs.x.ai/developers/tools/collections-search |

---

### DeepSeek

**API docs:** https://api-docs.deepseek.com

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://api-docs.deepseek.com/api/deepseek-api |

---

### Ollama

**API docs:** https://docs.ollama.com/api

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.ollama.com/api#generate-a-chat-completion |
| Embeddings | `EmbeddingProvider` | https://docs.ollama.com/api#generate-embeddings |

---

### ElevenLabs

**API docs:** https://elevenlabs.io/docs/api-reference/introduction

| Capability | Interface | API reference |
|---|---|---|
| Audio synthesis (TTS) | `AudioProvider` | https://elevenlabs.io/docs/api-reference/text-to-speech |
| Audio transcription (STT) | `TranscriptionProvider` | https://elevenlabs.io/docs/api-reference/speech-to-text |

---

### Cohere

**API docs:** https://docs.cohere.com/reference/about

| Capability | Interface | API reference |
|---|---|---|
| Text generation & streaming | `TextProvider` | https://docs.cohere.com/reference/chat |
| Embeddings | `EmbeddingProvider` | https://docs.cohere.com/reference/embed |
| Reranking | `RerankingProvider` | https://docs.cohere.com/reference/rerank |

---

### Voyage AI

**API docs:** https://docs.voyageai.com/docs/introduction

| Capability | Interface | API reference |
|---|---|---|
| Embeddings (incl. multimodal) | `EmbeddingProvider` | https://docs.voyageai.com/reference/embeddings |
| Reranking | `RerankingProvider` | https://docs.voyageai.com/reference/reranker |

---

### Jina AI

**API docs:** https://jina.ai/embeddings

| Capability | Interface | API reference |
|---|---|---|
| Embeddings | `EmbeddingProvider` | https://jina.ai/embeddings |
| Reranking | `RerankingProvider` | https://jina.ai/reranker |
