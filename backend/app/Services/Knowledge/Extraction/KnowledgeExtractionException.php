<?php

namespace App\Services\Knowledge\Extraction;

use RuntimeException;

/** Extraction failed. The message is a short machine code (stored as the document error); it never contains file content. */
class KnowledgeExtractionException extends RuntimeException {}
