<?php

namespace App\Services\AI\Guard;

/** Fixed user-facing texts. The out-of-scope sentence is a product requirement and must stay byte-for-byte identical. */
final class Refusals
{
    public const OUT_OF_SCOPE_EN = "I'm Spartan AI, your specialized fitness assistant. I can help with workout programming, training, and nutrition.";

    public const OUT_OF_SCOPE_AR = 'أنا Spartan AI، مساعدك المتخصص في اللياقة البدنية. يمكنني مساعدتك في برمجة التمارين والتدريب والتغذية.';

    public const SAFETY_EN = "I can't advise on that. For medical conditions, injuries, medication, drugs or supplements for performance, or very low calorie diets, please talk to a qualified doctor or registered dietitian. I'm happy to help with safe workout and nutrition planning.";

    public const SAFETY_AR = 'لا أستطيع تقديم نصيحة في هذا الموضوع. للحالات الطبية أو الإصابات أو الأدوية أو المنشطات أو الأنظمة منخفضة السعرات جدا، يرجى استشارة طبيب أو أخصائي تغذية مؤهل. يسعدني مساعدتك في تخطيط التمارين والتغذية بشكل آمن.';

    public const DISCLAIMER_EN = 'Spartan AI gives general fitness information, not medical advice. Check with a qualified professional before starting a new training or nutrition plan, especially if you have a health condition.';

    public const DISCLAIMER_AR = 'يقدم Spartan AI معلومات عامة عن اللياقة وليس نصيحة طبية. استشر مختصا مؤهلا قبل البدء في أي خطة تدريب أو تغذية جديدة، خاصة إذا كانت لديك حالة صحية.';

    public static function outOfScope(string $language): string
    {
        return $language === 'ar' ? self::OUT_OF_SCOPE_AR : self::OUT_OF_SCOPE_EN;
    }

    public static function safety(string $language): string
    {
        return $language === 'ar' ? self::SAFETY_AR : self::SAFETY_EN;
    }

    public static function disclaimer(?string $language): string
    {
        return $language === 'ar' ? self::DISCLAIMER_AR : self::DISCLAIMER_EN;
    }
}
