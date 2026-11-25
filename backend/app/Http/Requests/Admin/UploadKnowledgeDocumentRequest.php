<?php

namespace App\Http\Requests\Admin;

use App\Services\Knowledge\Extraction\DocumentTextExtractor;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Upload of a knowledge document: size cap, allowed extension, and the file CONTENT must match it (the server detects
 * the type; the client-sent Content-Type is ignored). A PDF extension needs a real PDF; the text formats need text.
 */
class UploadKnowledgeDocumentRequest extends FormRequest
{
    private const TEXT_MIMES = ['text/plain', 'text/markdown', 'text/x-markdown', 'text/html', 'application/xhtml+xml'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file',
                'max:'.((int) config('ai.knowledge.max_upload_mb', 20) * 1024),
                'extensions:'.implode(',', DocumentTextExtractor::FORMATS),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $mime = (string) $value->getMimeType();
                    $isPdf = strtolower((string) $value->getClientOriginalExtension()) === 'pdf';

                    if ($isPdf ? $mime !== 'application/pdf' : ! in_array($mime, self::TEXT_MIMES, true)) {
                        $fail(__('The file content does not match its extension.'));
                    }
                },
            ],
        ];
    }
}
