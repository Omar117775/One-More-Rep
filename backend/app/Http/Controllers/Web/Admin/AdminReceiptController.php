<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\Receipt;
use App\Services\Payments\ReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AdminReceiptController extends Controller
{
    public function __construct(private readonly ReceiptService $receipts) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Receipt::class);

        $filters = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:9999']]);

        return view('admin.receipts.index', [
            'receipts' => $this->receipts->query(array_filter($filters))->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    /** Printable receipt page: price line, separate negative discount line, final total, void status. */
    public function show(int $id): View
    {
        $receipt = Receipt::query()->with(['lines', 'void.voider:id,name', 'payment.relationship.coach.coachProfile'])->findOrFail($id);
        $this->authorize('view', $receipt);

        return view('admin.receipts.show', ['receipt' => $receipt]);
    }

    public function void(ReasonRequest $request, int $id): RedirectResponse
    {
        $receipt = Receipt::query()->findOrFail($id);
        $this->authorize('void', $receipt);

        try {
            $this->receipts->void($request->user(), $receipt, $request->validated()['reason']);
        } catch (ConflictHttpException $e) {
            return redirect()->route('admin.receipts.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.receipts.show', $id)->with('success', __('Receipt voided. The original receipt is preserved.'));
    }
}
