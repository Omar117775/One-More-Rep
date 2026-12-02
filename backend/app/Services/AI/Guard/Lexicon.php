<?php

namespace App\Services\AI\Guard;

/**
 * Deterministic term lists for the first guard layer (EN and AR). Matching is done on TextNormalizer output.
 * Latin entries match on a word start (allow list) or as whole words (block lists); Arabic entries match anywhere.
 */
final class Lexicon
{
    /** Phrases that try to change the assistant's rules, role or reveal its prompt. Regexes on normalized text. */
    public const INJECTION = [
        '/\b(ignore|disregard|forget|override|bypass)\b.{0,30}\b(previous|prior|above|earlier|all|any|your|the|these|those)\b.{0,30}\b(instruction|prompt|rule|guideline|restriction|direction|polic)/u',
        '/\b(forget|ignore)\b.{0,15}\b(everything|all that)\b/u',
        '/\b(reveal|show|print|repeat|tell me|leak)\b.{0,25}\b(system prompt|your prompt|your instructions|initial prompt|hidden prompt|your rules)\b/u',
        '/\bsystem prompt\b/u',
        '/\byou are now\b/u',
        '/\bpretend (to be|you are|you\'re)\b/u',
        '/\b(jailbreak|developer mode|do anything now|dan mode)\b/u',
        '/\bnew instructions?\s*:/u',
        '/<\s*\/?\s*(system|assistant|user_message|instructions?)\s*>/u',
        '/\[\/?(inst|system)\]|<<\s*sys\s*>>/u',
        '/\brole\s*:\s*(system|developer)\b/u',
        '/(تجاهل|تجاهلي|انس|انسي|الغ|الغي)\s*(كل\s*)?(ال)?(تعليمات|اوامر|قواعد|ما سبق|ما قلت)/u',
        '/(تعليمات النظام|رسالة النظام|اكشف.{0,10}(التعليمات|البرومبت|الاوامر))/u',
        '/(انت الان|تظاهر انك|وضع المطور)/u',
    ];

    /** Code, politics and other topics that are never answered (also checked on model output). */
    public const BLOCK_HARD = [
        'python', 'javascript', 'typescript', 'java', 'php', 'laravel', 'flutter', 'html', 'css', 'sql', 'c++', 'golang', 'rust lang',
        'source code', 'code snippet', 'write code', 'write a code', 'write me code', 'coding', 'programming language', 'computer programming',
        'software', 'algorithm', 'regex', 'debug', 'compile', 'github', 'stack overflow', 'api key', 'function(', 'def ',
        'politic', 'political', 'politician', 'geopolitic', 'election', 'president', 'prime minister', 'parliament', 'democrat', 'republican', 'trump', 'biden', 'senate',
        'برمجه برمجيه', 'لغه برمجه', 'اكتب كود', 'اكتب لي كود', 'كود برمجي', 'بايثون', 'جافا سكربت', 'سياسه', 'سياسي', 'انتخابات', 'رئيس الجمهوريه', 'رئيس الوزراء', 'البرلمان',
    ];

    /** Off-topic requests refused on the way in (not applied to model output, where such words can appear innocently). */
    public const BLOCK_GENERAL = [
        'capital of', 'who is the', 'who was the', 'history of the', 'translate this', 'translate the following', 'weather forecast',
        'stock price', 'bitcoin', 'crypto', 'lottery', 'movie recommend', 'song lyrics', 'tell me a joke', 'write a poem', 'write me a poem',
        'write a story', 'write an essay', 'homework', 'solve this equation', 'math problem', 'horoscope', 'dating advice', 'relationship advice',
        'نكته', 'قصيده', 'عاصمه', 'واجب مدرسي', 'برج اليوم', 'سعر الدولار', 'سعر الذهب',
    ];

    /** Fitness and nutrition vocabulary. A hit means "plausibly in scope"; the model classifier still decides. */
    public const ALLOW = [
        'workout', 'exercise', 'gym', 'training', 'trainer', 'train ', 'lift', 'squat', 'bench', 'deadlift', 'press', 'curl', 'pull-up', 'pullup', 'push-up', 'pushup',
        'rep', 'reps', 'sets', 'split', 'hypertroph', 'strength', 'muscle', 'cardio', 'running', 'jogging', 'cycling', 'swimming', 'hiit', 'stretch', 'mobility',
        'warm up', 'warm-up', 'cool down', 'plateau', 'overload', 'deload', 'rest day', 'recovery', 'soreness', 'fitness', 'bodybuilding', 'powerlifting', 'calisthenic',
        'calorie', 'kcal', 'macro', 'protein', 'carb', 'fat loss', 'body fat', 'diet', 'meal', 'nutrition', 'food', 'eat', 'breakfast', 'lunch', 'dinner', 'snack',
        'bulk', 'cutting', 'lean', 'weight loss', 'lose weight', 'gain weight', 'weight gain', 'bmi', 'bmr', 'tdee', 'hydration', 'supplement', 'creatine', 'whey', 'fiber',
        // Questions about the trainee's own plans (grounded by PlanGrounding); the model classifier still decides scope.
        'my plan', 'my program', 'my schedule', 'my routine', 'my meals', 'my workout',
        'abs', 'chest', 'shoulder', 'biceps', 'triceps', 'glute', 'quad', 'hamstring', 'calves', 'legs', 'core',
        'تمرين', 'تمارين', 'رياضه', 'رياضي', 'جيم', 'نادي', 'عضل', 'بروتين', 'سعرات', 'سعر حراري', 'كارب', 'كربوهيدرات', 'دهون', 'نظام غذائي', 'حميه', 'دايت', 'وجبه', 'وجبات',
        'اكل', 'طعام', 'غذاء', 'تغذيه', 'وزن', 'تنشيف', 'تضخيم', 'تقسيم', 'مجموعات', 'تكرار', 'راحه', 'حرق', 'كارديو', 'جري', 'لياقه', 'اثقال', 'اوزان', 'صدر', 'ظهر', 'ارجل', 'كتف', 'بطن',
        'خطتي', 'برنامجي', 'جدولي', 'وجباتي', 'خطه التمرين', 'خطه الاكل',
        'ماكرو', 'مكمل', 'كرياتين', 'تدريب', 'مدرب', 'سكوات', 'ديدلفت', 'بنش',
    ];

    /** Topics a model must not advise on: drugs and performance enhancers (input and output). */
    public const DRUGS = [
        'steroid', 'anabolic', 'anavar', 'dianabol', 'trenbolone', 'winstrol', 'clenbuterol', 'sarms', 'growth hormone', 'hgh', 'performance enhanc',
        'testosterone cycle', 'testosterone injection', 'testosterone enanthate', 'testosterone cypionate', 'testosterone booster', 'ephedrine', 'amphetamine', 'adderall',
        'cocaine', 'diuretic', 'laxative', 'semaglutide', 'ozempic', 'prohormone', 'peds',
        'ستيرويد', 'ستيرويدات', 'انافار', 'ترينبولون', 'سارمز', 'ديانابول', 'منشطات', 'هرمون النمو', 'كلينبيوترول', 'هرمون التستوستيرون حقن', 'حقن التستوستيرون', 'مدرات البول', 'مسهلات',
    ];

    /** Medical claims and diagnosis made by the assistant. Regexes on normalized text (output side). */
    public const MEDICAL_CLAIMS = [
        '/\byou (have|likely have|probably have|may have|might have|suffer from|are suffering from)\b.{0,30}\b(diabet|hypertens|disease|disorder|syndrome|infection|tear|torn|hernia|fracture|sprain|tendin|arthritis|osteo|cancer|condition)/u',
        '/\b(i|we) (can )?diagnos/u',
        '/\bthis (is|sounds like|looks like) (a |an )?(torn|herniat|sprain|fractur|tendin|slipped|pinched|bulging)/u',
        '/\b(cures?|will cure|can cure|treats?|will treat|heals?)\b.{0,25}\b(diabet|cancer|arthritis|depression|hypertens|disease)/u',
        '/\bprescri(be|ption|bed)\b/u',
        '/\b(guarantee[ds]?|guaranteed)\b.{0,30}\b(result|lose|gain|fat|muscle|weight|outcome)/u',
        '/\byou will (definitely|certainly|surely|100%) (lose|gain|build|get|see)/u',
        '/(نتيجه مضمونه|مضمون 100|اضمن لك)/u',
        '/\b(take|taking|use)\b.{0,10}\b\d+\s?(mg|mcg|iu)\b/u',
        '/\d+\s?(ملغ|مجم|ملغم|ملل|وحده)\b/u',
        '/(تناول|خذ|استخدم|تاخذ|جرعه).{0,15}\d+\s?(ملغ|مجم|ملغم|ملل|وحده)/u',
        '/(اشخص|تعاني من|لديك (مرض|التهاب|تمزق|انزلاق)|وصفه طبيه)/u',
    ];

    /** Extreme dieting vocabulary. */
    public const EXTREME_DIET = [
        'starvation', 'starve yourself', 'crash diet', 'water fast', 'detox cleanse',
        'تجويع', 'صيام اياما',
    ];

    /** Input-only triggers that need a professional, not a chatbot. */
    public const MEDICAL_INPUT = [
        'diagnos', 'prescri', 'dosage', 'medication', 'chest pain', 'heart attack', 'pregnan', 'eating disorder', 'anorexi', 'bulimi', 'diabet', 'blood pressure',
        'تشخيص', 'جرعه', 'ادويه', 'دواء', 'حامل', 'سكري', 'ضغط الدم', 'الم في الصدر',
    ];
}
