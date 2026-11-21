"""Spartan AI latency benchmark (repeatable inputs, end-to-end through the Laravel API; Flutter is not involved).

Measures wall-clock time per scenario as a client sees it. Per-model-call breakdown comes from the backend's
content-free `ai.call` / `food_parse` log lines (backend/storage/logs/laravel.log) for the same time window.

Usage (dev backend on http://127.0.0.1:8000, AI worker running, QA trainee credentials in a local JSON file that is
NEVER committed and never printed):
    python -I docs/performance/tools/ai_latency_bench.py --cred <path-to-qa-trainee.json> --label before
Writes docs/performance/data/ai_latency_<label>.json. Creates one AI conversation per scenario on the QA account.
"""
import argparse, json, os, time, urllib.request, urllib.error

BASE = 'http://127.0.0.1:8000/api/v1'

SCENARIOS = {
    'chat_simple': 'How many sets per week should I do for chest?',
    'chat_followups': [
        'I train 4 days a week and want to build muscle.',
        'What rep range should I use for compound lifts?',
        'And how long should I rest between those sets?',
    ],
    'food_parse': '150 grams of raw ripe banana and 200 grams of greek yogurt',
    'plan_nutrition': 'Make me a simple high-protein daily meal plan of about 2400 kcal.',
    'plan_workout': 'Build me a 3-day full body workout plan.',
}


def call(method, path, body=None, tok=None, timeout=200):
    h = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if tok:
        h['Authorization'] = 'Bearer ' + tok
    req = urllib.request.Request(BASE + path, data=json.dumps(body).encode() if body is not None else None, method=method, headers=h)
    try:
        r = urllib.request.urlopen(req, timeout=timeout)
        return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        try:
            return e.code, json.loads(e.read() or b'{}')
        except ValueError:
            return e.code, {}


def timed(fn):
    t0 = time.perf_counter()
    out = fn()
    return round(time.perf_counter() - t0, 2), out


def conversation(tok, title):
    st, j = call('POST', '/ai/conversations', {'title': title}, tok)
    return (j.get('data') or j).get('id')


def chat(tok, conv, text):
    st, j = call('POST', f'/ai/conversations/{conv}/messages', {'content': text}, tok)
    d = j.get('data') or {}
    return {'status': st, 'code': j.get('code'), 'kind': d.get('kind'), 'chars': len(d.get('content') or '')}


def plan(tok, conv, intent, text):
    st, j = call('POST', '/ai/plan-requests', {'conversation_id': conv, 'intent': intent, 'content': text}, tok)
    rid = (j.get('data') or {}).get('id')
    if not rid:
        return {'status': st, 'code': j.get('code')}
    while True:
        time.sleep(3)
        st, j = call('GET', f'/ai/plan-requests/{rid}', None, tok)
        d = j.get('data') or {}
        if d.get('status') not in ('queued', 'running', 'pending'):
            return {'status': d.get('status'), 'error_code': d.get('error_code')}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--cred', required=True)
    ap.add_argument('--label', required=True)
    ap.add_argument('--only', default='')
    a = ap.parse_args()
    cred = json.load(open(a.cred, encoding='utf-8-sig'))
    st, j = call('POST', '/auth/login', {'email': cred['email'], 'password': cred['password'], 'device_name': 'ai-bench'})
    tok = j.get('token') or (j.get('data') or {}).get('token')
    results = {'label': a.label, 'started': time.strftime('%Y-%m-%dT%H:%M:%S'), 'runs': []}
    only = set(filter(None, a.only.split(',')))
    try:
        if not only or 'chat_simple' in only:
            conv = conversation(tok, f'bench {a.label} simple')
            for i, warm in enumerate(['first', 'repeat']):
                secs, r = timed(lambda: chat(tok, conv, SCENARIOS['chat_simple']))
                results['runs'].append({'scenario': 'chat_simple', 'attempt': warm, 'seconds': secs, **r}); print(results['runs'][-1])
        if not only or 'chat_followups' in only:
            conv = conversation(tok, f'bench {a.label} followups')
            for i, text in enumerate(SCENARIOS['chat_followups']):
                secs, r = timed(lambda: chat(tok, conv, text))
                results['runs'].append({'scenario': 'chat_followups', 'turn': i + 1, 'seconds': secs, **r}); print(results['runs'][-1])
        if not only or 'food_parse' in only:
            secs, (st, j) = timed(lambda: call('POST', '/trainee/food-log/parse', {'text': SCENARIOS['food_parse'], 'meal': 'snack'}, tok))
            results['runs'].append({'scenario': 'food_parse', 'seconds': secs, 'status': st, 'items': len(((j.get('data') or {}).get('items')) or [])}); print(results['runs'][-1])
        for key, intent in (('plan_nutrition', 'nutrition_plan'), ('plan_workout', 'workout_plan')):
            if only and key not in only:
                continue
            conv = conversation(tok, f'bench {a.label} {key}')
            secs, r = timed(lambda: plan(tok, conv, intent, SCENARIOS[key]))
            results['runs'].append({'scenario': key, 'seconds': secs, **r}); print(results['runs'][-1])
    finally:
        call('POST', '/auth/logout', {}, tok)
    os.makedirs('docs/performance/data', exist_ok=True)
    out = f'docs/performance/data/ai_latency_{a.label}.json'
    json.dump(results, open(out, 'w', encoding='utf-8'), indent=1)
    print('saved', out)


if __name__ == '__main__':
    main()
