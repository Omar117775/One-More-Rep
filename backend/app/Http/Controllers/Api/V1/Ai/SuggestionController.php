<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Services\AI\AiProviderFactory;
use Illuminate\Http\JsonResponse;

/** Static suggested prompts (no model call). `available` tells the app whether to show the "not connected" state. */
class SuggestionController extends Controller
{
    public function __construct(private readonly AiProviderFactory $providers) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                ['id' => 'workout_3day', 'intent' => 'workout_plan', 'text' => ['en' => 'Build me a 3-day full body workout plan.', 'ar' => 'ابنِ لي خطة تمارين لكامل الجسم لمدة 3 أيام.']],
                ['id' => 'workout_split', 'intent' => 'workout_plan', 'text' => ['en' => 'Create a 4-day upper/lower split for muscle gain.', 'ar' => 'اصنع لي تقسيم علوي/سفلي لمدة 4 أيام لزيادة العضلات.']],
                ['id' => 'nutrition_cut', 'intent' => 'nutrition_plan', 'text' => ['en' => 'Plan a daily meal plan for fat loss.', 'ar' => 'ضع لي خطة وجبات يومية لخسارة الدهون.']],
                ['id' => 'nutrition_bulk', 'intent' => 'nutrition_plan', 'text' => ['en' => 'Plan a high-protein meal plan for muscle gain.', 'ar' => 'ضع لي خطة وجبات عالية البروتين لزيادة العضلات.']],
                ['id' => 'sets_reps', 'intent' => 'chat', 'text' => ['en' => 'How many sets and reps should I do for muscle growth?', 'ar' => 'كم عدد المجموعات والتكرارات المناسبة لبناء العضلات؟']],
                ['id' => 'progression', 'intent' => 'chat', 'text' => ['en' => 'How do I apply progressive overload?', 'ar' => 'كيف أطبق مبدأ الحمل التدريجي؟']],
                ['id' => 'macros', 'intent' => 'chat', 'text' => ['en' => 'How do I estimate my daily calories and macros?', 'ar' => 'كيف أقدّر سعراتي وماكروز اليومية؟']],
            ],
            'meta' => ['available' => $this->providers->available()],
        ]);
    }
}
