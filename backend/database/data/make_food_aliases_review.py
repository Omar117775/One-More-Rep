import csv, sys

src = 'D:/FitnessApp/backend/database/data/food_aliases_ar.csv'
out = 'D:/FitnessApp/backend/database/data/food_aliases_ar_review.csv'

OK = 'V1: standard word for the USDA food; single food sense; all mapped foods are the same food (state handled by matcher)'
# alias -> reason to keep PENDING (anything not listed here is approved under rule V1)
PENDING = {
    'ستيك': 'loanword used for beef, chicken and fish steaks; mapped only to beef cuts',
    'كابوريا': 'maps blue swimming crab and snow crab legs; different species and products',
    'سلطعون': 'maps blue swimming crab and snow crab legs; different species and products',
    'سبيط': 'Egyptian سبيط is used for both cuttlefish and squid; only squid exists',
    'عيش أبيض': 'Egyptian white bread (fino/shami) is not US commercial sandwich bread',
    'خبز أبيض': 'Arabic white bread usually means flatbread, not US commercial sandwich bread',
    'خبز قمح كامل': 'may mean whole-wheat flatbread, mapped to US sandwich loaf',
    'عيش قمح كامل': 'may mean whole-wheat flatbread, mapped to US sandwich loaf',
    'حمص': 'same word for chickpeas and the hummus dip',
    'جبنة كريمي': 'Egyptian جبنة كريمي usually means processed spreadable cheese, not US block cream cheese',
    'جبن كريمي': 'often means processed spreadable cheese, not US block cream cheese',
    'جوز': 'ambiguous: walnut, coconut (جوز هند) or nuts in general',
    'طحينة': 'USDA "Sesame butter, creamy": equivalence to Egyptian tahini (roasted/raw sesame, no additives) not verified',
    'طحينة سمسم': 'USDA "Sesame butter, creamy": equivalence to Egyptian tahini not verified',
    'توت أحمر': 'may mean mulberry or raspberry; raspberry is توت العليق',
    'خوخ': 'peach in Egypt but plum in the Levant',
    'تين': 'only dried figs exist; a plain تين means fresh figs for most users',
    'برقوق': 'plum in Egypt, apricot or plum elsewhere',
    'زيتون أخضر': 'mapped to one specific product (stuffed with pimiento)',
    'صلصة': 'tomato paste in Egypt but any sauce elsewhere',
    'بطاطا': 'sweet potato in Egypt but potato in other dialects',
    'ذرة': 'sweet corn kernels vs field corn/grain is ambiguous',
    'مشروم': 'generic mushroom mapped only to white button mushrooms',
    'فطر': 'generic mushroom mapped only to white button mushrooms',
    'قرع عسلي': 'used for pumpkin and butternut squash; mapped to butternut only',
    'لبن': 'milk in Egypt but yogurt in the Levant (cross-dialect conflict)',
    'لبن كامل الدسم': 'milk in Egypt but yogurt in the Levant (cross-dialect conflict)',
    'لبن خالي الدسم': 'milk in Egypt but yogurt in the Levant (cross-dialect conflict)',
    'لوبيا': 'black-eyed peas in Egypt but green beans in the Levant (cross-dialect conflict)',
}

rows = [r for r in csv.reader(l for l in open(src, encoding='utf-8') if not l.startswith('#') and l.strip())][1:]
seen = []
for fdc, alias, locale, note in rows:
    if (alias, locale) not in seen:
        seen.append((alias, locale))

unknown = [a for a in PENDING if a not in {x[0] for x in seen}]
if unknown:
    sys.exit('PENDING entries not in the alias file: %s' % unknown)

with open(out, 'w', encoding='utf-8', newline='') as f:
    f.write('# Review decisions for food_aliases_ar.csv v1 (2026-11-10), applied with: php artisan foods:review-aliases <this file> --reviewer=<super admin id> --apply\n')
    f.write('# Rule V1 (approve): the alias is the standard Arabic/Egyptian word for the food named by the USDA description, it has a\n')
    f.write('# single food sense (no conflicting common meaning across dialects), and every food it maps to is the same food type.\n')
    f.write('# Anything that fails a criterion stays PENDING with the reason; a Super Admin can still approve or reject it in /admin/food-aliases.\n')
    w = csv.writer(f, lineterminator='\n')
    w.writerow(['alias', 'locale', 'decision', 'reason'])
    for alias, locale in seen:
        if alias in PENDING:
            w.writerow([alias, locale, 'pending', PENDING[alias]])
        else:
            w.writerow([alias, locale, 'approve', OK])

approve = sum(1 for a, l in seen if a not in PENDING)
print('distinct aliases', len(seen), 'approve', approve, 'pending', len(seen) - approve)
print('alias rows covered by approved names', sum(1 for r in rows if r[1] not in PENDING), 'of', len(rows))
