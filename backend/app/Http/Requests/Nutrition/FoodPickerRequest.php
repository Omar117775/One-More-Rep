<?php

namespace App\Http\Requests\Nutrition;

use App\Enums\Enums\FoodKind;
use App\Http\Resources\FoodResource;
use App\Models\Food;
use App\Services\Nutrition\Food\FoodPickerSearch;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Query of the nutrition plan food picker (API and coach dashboard share it). Authorization: the catalog policy. */
class FoodPickerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::allows('viewAny', Food::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'locale' => ['sometimes', 'nullable', Rule::in(['en', 'ar', 'ar-EG'])],
            'kind' => ['sometimes', 'nullable', Rule::enum(FoodKind::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** One page of foods (with portions and per-100 g macros), personal order applied. */
    public function results(FoodPickerSearch $search): AnonymousResourceCollection
    {
        $filters = $this->validated();
        $filters['locale'] ??= app()->getLocale();

        return FoodResource::collection(
            $search->paginate($this->user(), $filters, PaginationConfig::perPage($filters['per_page'] ?? null)),
        );
    }
}
