<?php

dataset('text-providers', ['anthropic', 'gemini', 'groq', 'openai']);

dataset('tts-providers', [
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
]);

dataset('providers-with-urls', [
    'anthropic' => ['anthropic', 'api.anthropic.com'],
    'gemini' => ['gemini', 'generativelanguage.googleapis.com'],
    'groq' => ['groq', 'api.groq.com'],
    'openai' => ['openai', 'api.openai.com'],
]);

dataset('embedding-providers', [
    'laravel-cloud' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 1024],
    'openai' => ['openai', 'OPENAI_API_KEY', 1536],
    'voyageai' => ['voyageai', 'VOYAGEAI_API_KEY', 1024],
]);

dataset('transcription-providers', [
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
]);

dataset('diarization-providers', [
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
]);

dataset('image-providers', [
    'openai-gpt-image-2' => ['openai', 'OPENAI_API_KEY', 'gpt-image-2'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-imagine-image'],
    'gemini-2.5-flash-image' => ['gemini', 'GEMINI_API_KEY', 'gemini-2.5-flash-image'],
    'openrouter-gemini' => ['openrouter', 'OPENROUTER_API_KEY', 'google/gemini-3.1-flash-image'],
    'openrouter-gpt-image' => ['openrouter', 'OPENROUTER_API_KEY', 'openai/gpt-image-1-mini'],
    'openrouter-flux' => ['openrouter', 'OPENROUTER_API_KEY', 'black-forest-labs/flux-3-image'],
    'openrouter-seedream' => ['openrouter', 'OPENROUTER_API_KEY', 'bytedance-seed/seedream-4.5'],
    'openrouter-grok' => ['openrouter', 'OPENROUTER_API_KEY', 'x-ai/grok-imagine-image-2.0'],
]);

dataset('file-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY'],
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
]);

dataset('store-providers', [
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY'],
]);

dataset('file-search-providers', [
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY'],
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
]);

dataset('reranking-providers', [
    'cohere' => ['cohere', 'COHERE_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
    'voyageai' => ['voyageai', 'VOYAGEAI_API_KEY'],
]);

dataset('classification-providers', [
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'laravel-cloud' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY'],
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
    'typesafe' => ['typesafe', 'TYPESAFE_API_KEY'],
]);

dataset('classification-image-providers', [
    'gemini' => ['gemini', 'GEMINI_API_KEY'],
    'laravel-cloud' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY'],
    'openai' => ['openai', 'OPENAI_API_KEY'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY'],
    'typesafe' => ['typesafe', 'TYPESAFE_API_KEY'],
]);

dataset('agent-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY', 'gpt-5.4-mini'],
    'cohere' => ['cohere', 'COHERE_API_KEY', 'command-a-03-2025'],
    'deepseek' => ['deepseek', 'DEEPSEEK_API_KEY', 'deepseek-v4-pro'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.5-flash-lite'],
    'groq' => ['groq', 'GROQ_API_KEY', 'openai/gpt-oss-20b'],
    'laravel-cloud-messages' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'anthropic/claude-haiku-4-5'],
    'laravel-cloud-responses' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'moonshotai/kimi-k3'],
    'mistral' => ['mistral', 'MISTRAL_API_KEY', 'mistral-small-latest'],
    'ollama' => ['ollama', 'OLLAMA_API_KEY', 'gpt-oss:20b'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna'],
    'open-responses' => ['open-responses', 'OPEN_RESPONSES_API_KEY', 'moonshotai/kimi-k3'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY', 'anthropic/claude-haiku-4.5'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.20-non-reasoning'],
]);

dataset('tool-search-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-sol'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY', 'gpt-5.4-mini'],
]);

dataset('agent-document-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna'],
    'laravel-cloud-messages' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'claude-haiku-4-5'],
    'laravel-cloud-responses' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'moonshotai/kimi-k3'],
    'open-responses' => ['open-responses', 'OPEN_RESPONSES_API_KEY', 'moonshotai/kimi-k3'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.1-flash-lite'],
    'mistral' => ['mistral', 'MISTRAL_API_KEY', 'mistral-small-latest'],
]);

dataset('agent-image-providers', [
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna'],
    'laravel-cloud-messages' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'claude-haiku-4-5'],
    'laravel-cloud-responses' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'qwen/qwen3-vl-235b-a22b'],
    'open-responses' => ['open-responses', 'OPEN_RESPONSES_API_KEY', 'qwen/qwen3-vl-235b-a22b'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.1-flash-lite'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.20-non-reasoning'],
    'cohere' => ['cohere', 'COHERE_API_KEY', 'command-a-vision-07-2025'],
]);

dataset('tool-replay-providers', [
    // Reasoning model
    'openai-gpt-6-luna' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna', true],
    // Non-reasoning model (backward compatibility)
    'openai-gpt-4-1' => ['openai', 'OPENAI_API_KEY', 'gpt-4.1', false],
]);

dataset('code-execution-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-sol'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.1-flash-lite'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.6'],
    'groq' => ['groq', 'GROQ_API_KEY', 'openai/gpt-oss-120b'],
]);

dataset('reasoning-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001', ['thinking' => ['type' => 'enabled', 'budget_tokens' => 2000], 'max_tokens' => 4000]],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna', ['reasoning' => ['effort' => 'high', 'summary' => 'auto']]],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.5-flash', ['thinking_level' => 'high', 'thinking_summaries' => 'auto']],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.6', ['reasoning' => ['summary' => 'auto']]],
    'cohere' => ['cohere', 'COHERE_API_KEY', 'command-a-reasoning-08-2025', ['thinking' => ['type' => 'enabled']]],
    'deepseek' => ['deepseek', 'DEEPSEEK_API_KEY', 'deepseek-reasoner', []],
    'groq' => ['groq', 'GROQ_API_KEY', 'openai/gpt-oss-20b', []],
    'mistral' => ['mistral', 'MISTRAL_API_KEY', 'magistral-medium-latest', []],
    'ollama' => ['ollama', 'OLLAMA_API_KEY', 'gpt-oss:20b', ['think' => true]],
    'laravel-cloud-messages' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'anthropic/claude-haiku-4-5', ['thinking' => ['type' => 'enabled', 'budget_tokens' => 2000], 'max_tokens' => 4000]],
    'laravel-cloud-responses' => ['laravel-cloud', 'LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY', 'moonshotai/kimi-k3', []],
    'open-responses' => ['open-responses', 'OPEN_RESPONSES_API_KEY', 'moonshotai/kimi-k3', []],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY', 'anthropic/claude-haiku-4.5', ['reasoning' => ['max_tokens' => 2000]]],
]);

dataset('tool-result-file-providers', [
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'azure' => ['azure', 'AZURE_OPENAI_API_KEY', 'gpt-5.4-mini'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.1-flash-lite'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.20-non-reasoning'],
]);

dataset('tool-result-file-noting-providers', [
    'gemini-2.5' => ['gemini', 'GEMINI_API_KEY', 'gemini-2.5-flash'],
    'groq' => ['groq', 'GROQ_API_KEY', 'openai/gpt-oss-20b'],
    'mistral' => ['mistral', 'MISTRAL_API_KEY', 'mistral-small-latest'],
]);
