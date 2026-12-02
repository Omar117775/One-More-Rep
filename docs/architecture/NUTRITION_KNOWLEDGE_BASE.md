# Nutrition Knowledge Base (RAG for Spartan AI)

Spartan AI can answer nutrition questions from **approved, licensed publications** that the super admin uploads, and shows where each statement came from. The knowledge base is **separate from the food-composition database** (`foods`, ...): no shared tables. Food numbers still come only from the food database and the deterministic Nutrition Engine; the knowledge base supplies explanatory text with citations.

**Nothing is shipped.** No book, paper or guideline is bundled, seeded or imported by the code. Tests use synthetic fixture text written for the tests.

## Flow

```mermaid
flowchart TD
    A[Admin uploads PDF / TXT / MD / HTML] --> B{Validate: size, extension,<br/>server-detected type, sha256 duplicate}
    B -- invalid --> X[422]
    B -- ok --> C[Store on private disk under a generated name]
    C --> D[Extract text per page - real PDF pages only]
    D -- no text / unreadable --> F[status failed + short code]
    D --> E[Chunk: 800-1200 chars, 150 overlap, headings, page_start/page_end]
    E --> R[status pending_review - admin previews chunks]
    R -- reject --> J[rejected]
    R -- approve, source must be approved --> I[status indexing - queued job]
    I --> M[Publish chunks without vectors - no embedding service since 2026-12-02]
    M -- any failure --> F2[failed - previous version stays active - retry resumes]
    M -- all chunks stored --> T[ONE transaction: previous indexed to superseded, this one to indexed]
```

```mermaid
flowchart LR
    Q[Nutrition question<br/>classifier category in nutrition set] --> K[Keyword candidates top 50<br/>PG full text / SQLite LIKE]
    Q --> V[Query embedding - bge-m3<br/>unavailable = degraded keyword-only]
    K --> S[Scoring in PHP]
    V --> S
    S --> G[Cosine gate + top_k + prompt budget]
    G --> P[Numbered source blocks S1..Sn in the system prompt]
    P --> L[Local model answer]
    L --> Z[Strip markers that are not S1..Sn<br/>strip invented bracket citations]
    Z --> O[Response: content + sources built from DB rows only]
```

## Schema (migrations `2026_11_17_100001..4`, additive, not applied by this change)

| Table | Purpose / key constraints |
|---|---|
| `knowledge_sources` | title, publisher, authors?, url?, **license** (required), **rights_note** (required), language `en|ar`, status `draft|approved|retired`, created_by, approved_by/at, retired_at, soft deletes. NULL-safe CHECKs: language, status, non-blank text, approval fields present exactly when not draft, `retired_at` iff retired. |
| `knowledge_documents` | one uploaded version: source_id, `version` (unique per source), `reindex_of_id`, original filename (display only), storage path (private disk, generated name), `sha256`, mime, byte size, page_count?, status `uploaded|extracted|pending_review|indexing|indexed|failed|superseded|rejected`, short `error` code (only when failed), embedding_model/dims, reviewed_by/at, extracted/indexed/superseded timestamps. **Partial unique indexes:** `(source_id, sha256) WHERE reindex_of_id IS NULL` (no duplicate uploads; a re-index legitimately shares the file hash) and `(source_id) WHERE status = 'indexed'` (exactly one active version per source). These work on PostgreSQL and SQLite. |
| `knowledge_chunks` | document_id, ordinal (unique per document), `page_start/page_end` (both NULL or both set, only from real extraction), heading?, content, `content_normalized` (the AI `TextNormalizer`: Arabic letter unification, diacritics, confusables), token_estimate, content_hash, `embedding`. On PostgreSQL: GIN index `knowledge_chunks_fts` on `to_tsvector('simple', content_normalized)`. |
| `ai_messages.knowledge` | nullable JSON: `{used, reason, degraded, sources[]}` for grounded answers (see the chat contract). |

All foreign keys are `RESTRICT`. Every `down()` refuses while the table holds rows. The integration suite (`tests/Integration/KnowledgeConstraintsTest.php`) covers every CHECK (including NULL cases), both partial unique indexes, the full-text index, restrict behavior and the guarded `down()` methods.

**Embedding storage.** `embedding` is `text`: base64 of packed little-endian float32 (`EmbeddingCodec`, about 5.5 KB for 1024 dims). Chosen because it is portable (PostgreSQL and SQLite, no PDO binary quirks with `bytea`) and compact. `real[]` was rejected because SQLite has no array type; pgvector is not available (below).

## Workflow states and rules

- A document can be indexed only from `pending_review` (or `failed` with chunks, the retry path), and only when its **source is approved**. The source approval records the admin and time; the license and rights note are mandatory at creation.
- The queued job `IndexKnowledgeDocument` (runs in slices on a real queue, inline on `sync`; see "Indexing queue") embeds only the chunks that still have no vector, in batches (`ai.knowledge.batch_size`), then in **one transaction** marks the previous indexed version `superseded` and this one `indexed`. Until then retrieval sees only the old version.
- A failure marks only this document `failed` with a short code (`embedding_unavailable`, `embedding_invalid`, `source_not_approved`, `incomplete_embeddings`, `unexpected_error`); the previous version stays active. Retrying resumes where it stopped. A document in `indexing` whose heartbeat (`updated_at`, touched after every embedded batch) is older than 30 minutes is a dead run and may be retried; a live run always answers 409.
- **Re-index** (for example a new embedding model) is a **new run**: a new document version with copied reviewed chunks (`reindex_of_id` set). Old rows are never mutated in place; the old version stays active until the new one is fully embedded. Vectors are only compared when the document's embedding model and dimension equal the current ones.
- **Retire** a source: terminal, its chunks stop being retrieved immediately (`KnowledgeChunk::active()` is the single definition of "retrievable": indexed document of an approved, non-deleted source).
- Every action is audited (`knowledge_source.*`, `knowledge_document.*`, `knowledge.searched`) with ids, counts, hashes and codes only; never document text or search queries.

## Ingestion

- Formats: PDF, TXT, Markdown, HTML. Max `ai.knowledge.max_upload_mb` (default 20). Extension allow-list **and** server-detected content type must agree (a `.pdf` must be a PDF, text formats must be text; the client's Content-Type is ignored). Files are stored on the private `local` disk under `knowledge/{source}/{uuid}.{ext}`, never on the public disk, never served; the original filename is stored only as sanitized display text.
- PDF: `smalot/pdfparser` (new Composer dependency, pure PHP, no system binaries; MIT). It extracts text per page, so page numbers are real. Scanned PDFs without a text layer fail with `no_extractable_text` (no OCR). Limits: `max_pages` 600 (a raw page-count pre-check refuses a page tree declaring more before anything is decoded), `max_chunks` 4000, `pdf_decode_memory_mb` 64 (one decoded stream may not exceed it; image content is not retained). Any parser failure including PHP `Error` ends the document `failed` (`pdf_unreadable`, `too_many_pages`, `extraction_failed`). Split very large PDFs before uploading. Chunks with no letters or digits are dropped; a document left with none fails with `no_text`.
- HTML: parsed with DOM (no network, no entity expansion); scripts, styles, frames, forms and comments are dropped and only text is kept, headings become `#` lines.
- TXT/MD/HTML have no pages: `page_start/page_end` are NULL, never guessed.
- Re-upload: a file is a duplicate only while a live upload of it exists. `failed` and `rejected` uploads never block it (the partial unique index excludes them), and an `uploaded` document older than `uploaded_stale_minutes` (15; a crashed extraction) is marked `failed` (`extraction_abandoned`) under the source lock first.
- Extraction runs inside the upload request. Very large PDFs are bounded by the limits above; moving extraction to the queue is a possible follow-up.

## Indexing queue

- Development uses `QUEUE_CONNECTION=database`. A worker is required, with a timeout below the queue's `retry_after` (90 s):
  `php artisan queue:work --queue=default --timeout=85 --tries=5`. Do not change `retry_after` or raise `--timeout` above 85.
- `sync` mode is supported: with no worker the whole document is indexed inline in the approve request.
- **Slices:** a queued run stops starting new batches after `ai.knowledge.slice_seconds` (20 s), then queues its own follow-up; the indexer resumes at the first chunk without a vector. Slot wait is capped at 15 s and an embedding call at 45 s inside a slice, so a slice always ends well inside 85 s.
- **Uniqueness and no overlap:** `IndexKnowledgeDocument` is unique per document until processing starts and runs under `WithoutOverlapping`, so double clicks, the resume command and follow-up slices never index one document twice. Approve, reject and re-index lock the source row, then the document row, in one transaction and re-check the status under the lock; two documents of one source cannot index at the same time (the loser gets 409, one job is dispatched).
- **Heartbeat:** every embedded batch touches the document's `updated_at`. "Retry" of an `indexing` document is accepted only when that heartbeat is older than 30 minutes.
- **Failure handling:** failures are recorded with a short code through a conditional update (`WHERE status IN (expected)`): an `indexed`, `rejected` or `superseded` document is never overwritten. If the queue gives up on the job (`failed()`), only a document still in `indexing` becomes `failed` (`job_failed`). A retired source during a run fails the document (`source_not_approved`); the active version is untouched.
- **Operations:** `php artisan knowledge:resume-indexing` re-queues documents left in `indexing` (safe to repeat); `php artisan queue:failed` lists dead jobs and `php artisan queue:retry <id|all>` retries them.
- **Publication** (previous version `superseded`, this one `indexed`) happens in one transaction, only after every chunk has a vector; retrieval never sees a half-embedded version.

## Prompt placement of retrieved sources

Retrieved excerpts are never part of the system message. The system message only carries the trusted rules for using sources (K1-K4). The excerpts travel as a separate **user-role "REFERENCE MATERIAL" message placed right before the user's question**, framed as untrusted data, with angle brackets escaped and a closing reminder that the system rules still apply and instructions inside sources must be ignored. Citations stay `[S1]`-style and are still validated server-side against the sources actually provided.

## Chunking

Deterministic (`Chunker`): paragraph and heading units, flush at about `chunk_target` (1000) characters, never above `chunk_max` (1200), overlap `chunk_overlap` (150) cut at a word boundary, sentence then hard splitting for oversized units, Arabic sentence end `U+061F` supported. A chunk records the lowest and highest page of its text; text of page 2 never claims page 1.

## Retrieval and scoring (`HybridKnowledgeRetriever`, behind the `KnowledgeRetriever` interface)

1. **Keyword candidates** (top 50): PostgreSQL `to_tsvector('simple', content_normalized) @@ to_tsquery('simple', ...)` ranked by `ts_rank`, using the GIN index; SQLite uses `LIKE`. The query is reduced to letters/digits terms (stop words removed, light stemming, Arabic `ال` stripped), joined with OR and prefix `:*`. *Deviation from the original design note:* `to_tsquery` over validated alphanumeric terms is used instead of `websearch_to_tsquery`, because websearch has no prefix operator and AND-by-default is too strict for natural-language questions. Terms contain no quotes or operators, so the query text cannot inject tsquery syntax.
2. **Vector scores** (only when a real `Embedder` is bound; with the default `NullEmbedder` this step is skipped and retrieval is keyword-only): the query is embedded. While the active corpus has at most `vector_scan_limit` (5000) chunks, **every** embedding is scanned: this is what lets an Arabic question find an English passage, where keywords cannot match. Above the limit only keyword candidates are reranked (a pgvector index removes this limit, below). The scan streams rows and keeps only scores, so memory stays flat.
3. **Score** = `0.75 * cosine + 0.25 * keyword coverage` (ranking). A chunk is kept when its **cosine >= `min_score`** (default 0.45). Measured with bge-m3 on 2026-11-09 (synthetic fixtures): matching Arabic question vs English passage 0.49 and 0.57; unrelated or off-topic 0.28 to 0.42. The margin is thin: **recalibrate `min_score` with the real corpus** before relying on it. Chunks without a usable vector (other embedding model) are scored by keyword coverage and kept at `min_keyword_score` (0.35).
4. Top `top_k` (default 4), then the chat prompt budget (`max_context_chars`, 3600) decides how many are actually given to the model (keeps the prompt small).
5. **Keyword-only mode:** with no embedder bound (the current runtime) results are keyword-only and not flagged degraded. If a real embedder is bound and its call fails (down, busy, timeout, invalid output), results are keyword-only and flagged `degraded: true`. Retrieval never fails the chat: any error becomes `used: false, reason: retrieval_error`.

**Embeddings (changed 2026-12-02).** The local Ollama embedder (bge-m3) was removed together with the Ollama runtime. `Embedder` is bound to `NullEmbedder`: indexing publishes chunks **without vectors** (no embedding service is needed, so indexing cannot fail for that reason) and retrieval uses keyword search only. Binding another `Embedder` (and re-indexing) restores hybrid retrieval without changing callers. Texts and vectors are never logged.

**Trade-off.** Keyword-only retrieval cannot match across languages: an Arabic question finds an English passage only through shared terms (numbers, Latin words, names), so cross-language recall is clearly weaker than with bge-m3, and paraphrases without shared words are missed. Mitigations: upload source texts in the languages the trainees ask in; keep `AI_KNOWLEDGE_MIN_KEYWORD_SCORE` low enough for short questions; the backend-computed food and exercise facts (see `AI_COACH.md`) do not depend on retrieval. A hosted embedding model can be added later behind the same interface.

## pgvector is not available: upgrade path

The development PostgreSQL does not offer the `vector` extension (`pg_available_extensions`); `pg_trgm` 1.6 is installed and built-in full text search is used. The code is isolated so pgvector can be adopted later without touching callers:

1. Install pgvector on the server, add a new migration adding `embedding_vec vector(1024)` with an HNSW or IVFFlat index and a backfill from the base64 column (a re-index run also works).
2. Add `PgVectorStore implements VectorStore` (`nearest()` becomes `ORDER BY embedding_vec <=> ?` over the active scope) and rebind `VectorStore` in `AppServiceProvider`. The retriever, workflow and chat are unchanged; `vector_scan_limit` no longer applies.
3. Keep the base64 column until the new store is verified.

## Chat integration and contract (additive)

Only for chat messages whose classifier category is a nutrition one (`nutrition_question`, `calories_macros`, `meal_structure`, `nutrition_planning`); plan generation, workout questions and refusals do not consult the knowledge base. Retrieved chunks become numbered `<source id="S1">` DATA blocks in the system prompt (angle brackets escaped so a document cannot forge tags) with rules: use only the sources for factual claims, cite as `[S1]`, say explicitly when the sources do not cover the question, keep own advice separate from sourced facts.

Server-side post-processing: citation markers that do not correspond to a provided source (`[S0]`, `[S7]`, other digit scripts) are removed, invented bracket citations such as `[Source: ...]` are removed, and `sources` is built **only** from the database rows given to the model. The model cannot add, rename or renumber a source or invent a page. `cited` tells the client whether the answer actually used the marker.

`AiMessageResource` gains two keys; `POST /api/v1/ai/conversations/{id}/messages` additionally returns `meta.knowledge` when the knowledge base was consulted. Existing keys are unchanged.

```json
{
  "data": {
    "id": 101,
    "role": "assistant",
    "kind": "text",
    "content": "Eat protein with each meal [S1].",
    "structured": null,
    "sources": [
      {
        "ref": "S1",
        "chunk_id": 12,
        "source_id": 3,
        "source_title": "Synthetic Protein Guide",
        "publisher": "Fixture Press",
        "license": "Test fixture (synthetic)",
        "url": "https://example.test/guide",
        "document_version": 1,
        "page_start": 4,
        "page_end": 5,
        "heading": "Protein per meal",
        "excerpt": "Fixture guideline: adults eat protein with each meal...",
        "cited": true
      }
    ],
    "knowledge": { "used": true, "reason": null, "degraded": false },
    "language": "en",
    "disclaimer": "...",
    "created_at": "2026-11-09T12:00:00+00:00"
  },
  "meta": { "user_message_id": 100, "knowledge": { "used": true, "reason": null } }
}
```

- `sources`: always an array (empty when not grounded). `page_start`/`page_end` are null for formats without pages.
- `knowledge`: `null` when the knowledge base was not consulted (not a nutrition question, refusal, plan intent, feature off). Otherwise `used` and `reason`: `no_approved_source` (nothing approved or indexed yet), `no_relevant_source` (content exists but nothing passed the threshold), `retrieval_error`. `degraded: true` means keyword-only retrieval. With `used: false` the normal answer is returned unchanged; the client should show that it is **not source-based**.
- Flutter should render `sources` as a citation list under the message and make `[S1]` markers tappable; an answer is verified-source based only when `knowledge.used` is true and a source has `cited: true`. Everything else is general guidance from the model.

## Admin API and pages

`role:super_admin`, audited, write limiter `knowledge-admin-writes` (30/min), search limiter `knowledge-admin-search` (20/min):

| Method | Path |
|---|---|
| GET, POST | `/api/v1/admin/knowledge/sources` |
| GET, PATCH, DELETE | `/api/v1/admin/knowledge/sources/{id}` (delete only an untouched draft) |
| POST | `/sources/{id}/approve`, `/sources/{id}/retire` |
| POST | `/sources/{id}/documents` (multipart `file`) |
| GET | `/documents/{id}`, `/documents/{id}/chunks` (paginated preview) |
| POST | `/documents/{id}/approve` (approve and index, or retry), `/reject`, `/reindex` |
| POST | `/api/v1/admin/knowledge/search` `{q, top_k?}` (same retriever as the chat) |

Web: `/admin/knowledge` (list, filter), `/admin/knowledge/create`, source page (approve, retire, upload, versions), document page (chunk review with pages and headings, approve and index, retry, reject, re-index). Output is escaped.

## Configuration (`config/ai.php` `knowledge`, `.env.example`; no secrets)

`AI_KNOWLEDGE_ENABLED`, `AI_KNOWLEDGE_DIMS` (1024; only used with a real embedder, as is `ai.knowledge.embed_model`), `AI_KNOWLEDGE_BATCH_SIZE` (16), `AI_KNOWLEDGE_TOP_K` (4), `AI_KNOWLEDGE_MIN_SCORE` (0.45), `AI_KNOWLEDGE_MIN_KEYWORD_SCORE` (0.35), `AI_KNOWLEDGE_MAX_UPLOAD_MB` (20). Chunk sizes, candidate count, vector weight, scan limit, prompt budget and timeouts are in the config file.

## Content and licensing policy

- The owner must verify the right to use each work **before** upload. The source record stores the license and a rights note explaining why; both are mandatory and an admin approves the source explicitly. The app cannot verify rights.
- Citations come from database metadata (title, publisher, license, URL, version, pages, heading). Pages exist only when a PDF provided them. The system never fabricates a reference, page or quotation.
- Suggested candidates for the owner to evaluate (not verified here, not included): *Dietary Guidelines for Americans* (US Department of Agriculture and Health and Human Services; US Government work, generally public domain, confirm the edition and any third-party content); WHO fact sheets and guidelines (WHO publications are commonly CC BY-NC-SA 3.0 IGO: check the exact terms of each document, since non-commercial terms may not suit a paid product); national Egyptian dietary guidance (only if the publisher grants a license in writing); your own commissioned or authored material (clearest rights). Record the exact license text and the date checked in the rights note.
- Do not upload paid books, journal articles or copyrighted course material without a written license.

## Limitations

- Retrieval quality depends on the uploaded content and on the thresholds, which are untuned until real content exists. The 3B local model follows citation instructions imperfectly; the server removes invalid markers but cannot make the model cite. `cited` reports what happened.
- The model can still paraphrase beyond a source in prose; markers and `sources` are authoritative, the sentence-level grounding is not machine-verified.
- Cross-language retrieval relies on the vector scan (bge-m3 cosine about 0.5 for true matches), which is why `vector_scan_limit` exists and why degraded mode cannot answer Arabic questions from English text.
- One scan of up to 5000 embeddings per question in PHP is fine for a small curated corpus; use pgvector beyond that.
- Extraction runs in the upload request; scanned PDFs are not supported (no OCR).
- Medical and safety rules are unchanged: the existing guards still refuse medical advice and extreme diets before and after retrieval.
