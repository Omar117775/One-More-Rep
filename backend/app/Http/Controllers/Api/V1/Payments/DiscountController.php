<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Resources\DiscountResource;
use App\Services\Payments\DiscountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A trainee's own discounts that can be used right now. */
class DiscountController extends Controller
{
    public function __construct(private readonly DiscountService $discounts) {}

    public function index(Request $request): JsonResponse
    {
        return DiscountResource::collection($this->discounts->availableFor($request->user())->get())->response();
    }
}
