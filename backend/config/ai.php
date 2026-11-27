<?php

/*
| Spartan AI (P7-P9). Provider decision: docs/architecture/AI_PROVIDER_EVALUATION.md.
| No provider configured (or an unsafe configuration) means AI is DISABLED: the API answers 503 `ai_unavailable`.
| Keys come only from the environment and are never logged or returned.
*/

return [
    // groq | gemini | ollama | (empty = disabled)
    'provider' => env('AI_PROVIDER'),

    // Seconds. `timeout`: one answer call. `classifier_timeout`: the short domain-classifier call.
    // `turn_deadline`: the whole turn (classifier + answer); exceeding it is a 504 `ai_provider_error` and saves nothing.
    'timeout' => (int) env('AI_TIMEOUT', 30),

    // Content-free per-call telemetry (`ai.call` log lines: duration, token counts, schema name). Never logs text.
    'telemetry' => (bool) env('AI_TELEMETRY', true),
    'classifier_timeout' => (int) env('AI_CLASSIFIER_TIMEOUT', 10),
    'turn_deadline' => (int) env('AI_TURN_DEADLINE', 40),
    'max_tokens' => (int) env('AI_MAX_TOKENS', 2500),

    // Transient provider errors: at most ONE retry, only on 429/5xx, after a short backoff (ms, capped at 2000). Never on 4xx auth/validation errors.
    'retry' => [
        'max' => (int) env('AI_RETRY_MAX', 1),
        'backoff_ms' => (int) env('AI_RETRY_BACKOFF_MS', 400),
    ],

    // Library-grounded chat (exercise library + food database facts retrieved by the backend before the model answers).
    'grounding' => [
        'enabled' => filter_var(env('AI_LIBRARY_GROUNDING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'exercise_alternatives' => (int) env('AI_GROUNDING_ALTERNATIVES', 3),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-20b'),
        'base_url' => 'https://api.groq.com/openai/v1',
    ],

    // Paid tier only: the unpaid tier lets the provider use and human-review content (see the evaluation doc).
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'paid_tier' => filter_var(env('GEMINI_PAID_TIER', false), FILTER_VALIDATE_BOOLEAN),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
    ],

    // Selected runtime (owner decision, 2026-11-09). Ollama is NEVER exposed publicly: only Laravel calls it, and in
    // production the base URL must be a loopback/private address or a host listed in `allowed_hosts`, otherwise AI is
    // disabled. Model choice is measured, not assumed: docs/architecture/OLLAMA_RUNTIME.md (qwen2.5:3b = provisional).
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen2.5:3b'),
        // Comma-separated private hostnames (e.g. a Docker service name or internal DNS) accepted in production.
        'allowed_hosts' => array_values(array_filter(array_map(fn ($h) => rtrim(strtolower(trim($h)), '.'), explode(',', (string) env('OLLAMA_ALLOWED_HOSTS', ''))))),
        // Seconds for one local-model call (CPU inference is slow). Used by the food parser and Spartan chat on Ollama.
        'timeout' => (int) env('OLLAMA_TIMEOUT', 45),
        // Concurrent model calls (cache-lock semaphore). A caller that cannot get a slot within `queue_wait_ms` gets 429 `ai_busy`.
        'max_concurrent' => max(1, (int) env('OLLAMA_MAX_CONCURRENT', 1)),
        'queue_wait_ms' => (int) env('OLLAMA_QUEUE_WAIT_MS', 2000),
        'keep_alive' => env('OLLAMA_KEEP_ALIVE', '30m'),
        'num_ctx' => (int) env('OLLAMA_NUM_CTX', 2048),
        // Circuit breaker: `threshold` consecutive connection failures within `window` s open it for `cooldown` s (503 fast).
        'breaker' => [
            'threshold' => (int) env('OLLAMA_BREAKER_THRESHOLD', 3),
            'window' => (int) env('OLLAMA_BREAKER_WINDOW', 60),
            'cooldown' => (int) env('OLLAMA_BREAKER_COOLDOWN', 30),
        ],
    ],

    // Scheduled `ai:warm-model` (every 4 minutes) keeps the Ollama chat model loaded. Off by default; only meaningful
    // with AI_PROVIDER=ollama and OLLAMA_KEEP_ALIVE of at least a few minutes (L6 / G24).
    'warmup' => [
        'enabled' => filter_var(env('AI_WARMUP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    // AI food description parsing (docs/architecture/AI_FOOD_PARSING.md). The model only extracts foods and amounts.
    'food_parse' => [
        'per_minute' => (int) env('AI_FOOD_PARSE_PER_MINUTE', 6),
        'per_day' => (int) env('AI_FOOD_PARSE_PER_DAY', 60),
        // Shared across all users (one local model): beyond these every caller gets 429 too_many_requests.
        'global_per_minute' => (int) env('AI_FOOD_PARSE_GLOBAL_PER_MINUTE', 20),
        'global_per_day' => (int) env('AI_FOOD_PARSE_GLOBAL_PER_DAY', 1000),
        'ttl_minutes' => 30,
        'max_items' => 20,
    ],

    // Nutrition Knowledge Base / RAG (docs/architecture/NUTRITION_KNOWLEDGE_BASE.md). Embeddings are local (Ollama bge-m3).
    'knowledge' => [
        'enabled' => filter_var(env('AI_KNOWLEDGE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'embed_model' => env('OLLAMA_EMBED_MODEL', 'bge-m3'),
        'dims' => (int) env('AI_KNOWLEDGE_DIMS', 1024),
        'batch_size' => (int) env('AI_KNOWLEDGE_BATCH_SIZE', 16),
        // Queued indexing works in slices: a job stops starting new batches after this many seconds and queues the next
        // slice (keeps each job inside the database queue's 90 s retry_after). Ignored on the sync queue.
        'slice_seconds' => (int) env('AI_KNOWLEDGE_SLICE_SECONDS', 20),
        // Chunking (characters): flush at `chunk_target` on a paragraph boundary, never above `chunk_max`; `chunk_overlap` repeated.
        'chunk_target' => 1000,
        'chunk_max' => 1200,
        'chunk_overlap' => 150,
        // Retrieval.
        'top_k' => (int) env('AI_KNOWLEDGE_TOP_K', 4),
        'candidates' => 50,
        'vector_weight' => 0.75,
        // Thresholds are first guesses to be re-calibrated with real content: `min_score` is the minimum cosine similarity
        // (bge-m3 measured: matching English/Arabic pairs 0.49-0.57, unrelated 0.28-0.42), `min_keyword_score` the minimum
        // keyword coverage when no vector is available (degraded mode).
        'min_score' => (float) env('AI_KNOWLEDGE_MIN_SCORE', 0.45),
        'min_keyword_score' => (float) env('AI_KNOWLEDGE_MIN_KEYWORD_SCORE', 0.35),
        // Up to this many active chunks every embedding is scanned (needed for cross-language matches); above it only keyword candidates are reranked.
        'vector_scan_limit' => 5000,
        // Chat prompt budget for source text (characters) and per-call timeouts (seconds).
        'max_context_chars' => 3600,
        'query_timeout' => 8,
        'embed_timeout' => 60,
        'index_wait_ms' => 60000,
        // Upload limits. Files are stored on the private disk and never served.
        'max_upload_mb' => (int) env('AI_KNOWLEDGE_MAX_UPLOAD_MB', 20),
        'max_pages' => 600,
        // PDF parsing is bounded: one decoded stream may use at most this many MB (a compression bomb fails the document
        // with a short code). Split very large PDFs instead of raising it.
        'pdf_decode_memory_mb' => (int) env('AI_KNOWLEDGE_PDF_DECODE_MB', 64),
        // A document stuck in `uploaded` (crashed extraction) older than this no longer blocks re-uploading the same file.
        'uploaded_stale_minutes' => 15,
        'max_chunks' => 4000,
        'disk' => 'local',
    ],

    // Per user and global ceilings (protects the free tier). Exceeding any gives 429 `too_many_requests`.
    // `token_budget_per_day` (0 = off) is counted from the stored `tokens` of today's (UTC) messages; once spent the API
    // answers 503 `ai_quota_exhausted` until the next UTC day.
    'limits' => [
        'per_minute' => (int) env('AI_LIMIT_PER_MINUTE', 5),
        'per_day' => (int) env('AI_LIMIT_PER_DAY', 100),
        'global_per_minute' => (int) env('AI_LIMIT_GLOBAL_PER_MINUTE', 25),
        'global_per_day' => (int) env('AI_LIMIT_GLOBAL_PER_DAY', 800),
        'token_budget_per_day' => (int) env('AI_TOKEN_BUDGET_PER_DAY', 150000),
    ],

    // History sent to the model: newest messages first until either cap is reached.
    'history' => [
        'max_messages' => 10,
        'max_chars' => 6000,
        'max_chars_per_message' => 1500,
    ],

    // Asynchronous plan generation (docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md). Seconds. `timeout` is the job timeout
    // (the worker runs with --timeout=this and the queue connection's retry_after must be larger); `call_timeout` caps
    // ONE model call inside the job. `daily_limit` = plan requests per user per UTC day (0 = off).
    'plan_jobs' => [
        'connection' => env('AI_PLAN_QUEUE_CONNECTION', 'database-ai'),
        'timeout' => (int) env('AI_PLAN_JOB_TIMEOUT', 600),
        'call_timeout' => (int) env('AI_PLAN_CALL_TIMEOUT', 540),
        'daily_limit' => (int) env('AI_PLAN_DAILY_LIMIT', 10),
    ],

    'max_conversations_per_user' => 100,
    'max_messages_per_conversation' => 200,
];
