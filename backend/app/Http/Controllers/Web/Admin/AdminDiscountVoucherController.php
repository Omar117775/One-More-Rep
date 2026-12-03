<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreDiscountVoucherRequest;
use App\Http\Requests\Admin\UpdateDiscountVoucherRequest;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\DiscountVoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Super admin voucher pages: list, create, edit, activate / deactivate, redemptions and audit trail. */
class AdminDiscountVoucherController extends Controller
{
    public function __construct(private readonly DiscountVoucherService $vouchers) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DiscountVoucher::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive', 'expired', 'exhausted'])],
            'code' => ['nullable', 'string', 'max:32'],
        ]);

        return view('admin.vouchers.index', [
            'vouchers' => $this->vouchers->adminQuery(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', DiscountVoucher::class);

        return view('admin.vouchers.create', $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DiscountVoucher::class);

        $request->merge($this->percentToBasisPoints($request));
        $voucher = $this->onPercentField(function () use ($request) {
            $data = $request->validate((new StoreDiscountVoucherRequest)->rules());

            return $this->vouchers->create($request->user(), $data);
        });

        return redirect()->route('admin.vouchers.show', $voucher->id)->with('success', __('Voucher :code created.', ['code' => $voucher->code]));
    }

    public function show(int $id): View
    {
        $voucher = DiscountVoucher::query()->with(['trainee:id,name,email', 'plan:id,name', 'creator:id,name', 'updater:id,name', 'deactivator:id,name'])->findOrFail($id);
        $this->authorize('view', $voucher);

        return view('admin.vouchers.show', $this->formData() + [
            'voucher' => $voucher,
            'redemptions' => $this->vouchers->redemptionsQuery($voucher)->limit(100)->get(),
            'audit' => AuditLog::query()
                ->with('actor:id,name')
                ->where('entity_type', $voucher->getMorphClass())
                ->where('entity_id', $voucher->id)
                ->orderByDesc('id')
                ->limit(20)
                ->get(),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $voucher = DiscountVoucher::query()->findOrFail($id);
        $this->authorize('update', $voucher);

        $request->merge($this->percentToBasisPoints($request));
        $this->onPercentField(function () use ($request, $voucher) {
            $data = $request->validate((new UpdateDiscountVoucherRequest)->rules());

            // Blank optional fields clear the value (assignee, plan, window).
            foreach (['trainee_id', 'plan_id', 'valid_from', 'valid_until'] as $nullable) {
                if (array_key_exists($nullable, $data) && $data[$nullable] === null) {
                    $data[$nullable] = null;
                }
            }

            $this->vouchers->update($request->user(), $voucher, $data);
        });

        return redirect()->route('admin.vouchers.show', $voucher->id)->with('success', __('Voucher updated.'));
    }

    public function activate(Request $request, int $id): RedirectResponse
    {
        $voucher = DiscountVoucher::query()->findOrFail($id);
        $this->authorize('toggle', $voucher);

        $this->vouchers->setActive($request->user(), $voucher, true);

        return redirect()->route('admin.vouchers.show', $voucher->id)->with('success', __('Voucher activated.'));
    }

    public function deactivate(ReasonRequest $request, int $id): RedirectResponse
    {
        $voucher = DiscountVoucher::query()->findOrFail($id);
        $this->authorize('toggle', $voucher);

        $this->vouchers->setActive($request->user(), $voucher, false, $request->validated()['reason']);

        return redirect()->route('admin.vouchers.show', $voucher->id)->with('success', __('Voucher deactivated.'));
    }

    /** @return array<string, mixed> */
    /**
     * The form field is "percent" while validation and the service speak basis points ("percent_bp"). Re-key those
     * errors to the field the admin typed in, with one human message (EN/AR), so they show under the input.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function onPercentField(callable $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            if (! array_key_exists('percent_bp', $errors)) {
                throw $exception;
            }
            unset($errors['percent_bp']);
            $errors = ['percent' => [__('Enter a discount percentage from 15 to 100 (up to two decimals).')]] + $errors;

            throw ValidationException::withMessages($errors);
        }
    }

    private function formData(): array
    {
        return [
            'trainees' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'trainee'))->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'plans' => SubscriptionPlan::query()->where('account_type', 'trainee')->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * The dashboard asks for a percentage ("20" or "12.5"); the API and database use basis points. Anything that is
     * not a plain decimal is left for validation to reject.
     *
     * @return array<string, mixed>
     */
    private function percentToBasisPoints(Request $request): array
    {
        $percent = trim((string) $request->input('percent', ''));

        if ($percent === '' || ! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $percent, $m)) {
            return $percent === '' ? [] : ['percent_bp' => -1];
        }

        return ['percent_bp' => ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0')];
    }
}
