<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Read-only audit viewer.
 */
class AdminAuditLogController extends Controller
{
    private const MAX_RANGE_DAYS = 366;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $validator = Validator::make($request->query(), [
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'entity_type' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $validator->after(function ($validator) {
            $data = $validator->getData();
            if ($validator->errors()->isEmpty() && ! empty($data['from']) && ! empty($data['to'])
                && Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('to', __('The date range may not exceed :days days.', ['days' => self::MAX_RANGE_DAYS]));
            }
        });
        $filters = $validator->validate();

        $entityType = trim((string) ($filters['entity_type'] ?? ''));
        if ($entityType !== '' && ! str_contains($entityType, '\\')) {
            $entityType = 'App\\Models\\'.$entityType;
        }

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when(! empty($filters['action']), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['actor_id']), fn ($q) => $q->where('actor_user_id', (int) $filters['actor_id']))
            ->when($entityType !== '', fn ($q) => $q->where('entity_type', $entityType))
            ->when(! empty($filters['from']), fn ($q) => $q->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay()))
            ->when(! empty($filters['to']), fn ($q) => $q->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay()))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => AuditAction::cases(),
        ]);
    }
}
