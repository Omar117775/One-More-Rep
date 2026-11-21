"""Benchmark small local Ollama models for One More Rep food-description extraction.

Measures: JSON schema validity, food detection, quantity/unit extraction, latency.
The model is asked ONLY to extract foods/quantities/preparation - never nutrition values.
Usage: python -I ollama_bench.py model1 model2 ...   (writes results JSON next to this file)
"""
import json, sys, time, urllib.request, os

OLLAMA = "http://127.0.0.1:11434/api/chat"

SCHEMA = {
    "type": "object",
    "properties": {
        "items": {"type": "array", "items": {"type": "object", "properties": {
            "food": {"type": "string"},
            "quantity": {"type": ["number", "null"]},
            "unit": {"type": ["string", "null"]},
            "preparation": {"type": ["string", "null"]},
            "size": {"type": ["string", "null"]},
        }, "required": ["food", "quantity", "unit", "preparation", "size"]}},
        "needs_clarification": {"type": "boolean"},
        "clarification_question": {"type": ["string", "null"]},
    },
    "required": ["items", "needs_clarification", "clarification_question"],
}

SYSTEM = (
    "You extract foods a user ate from their message (Arabic, Egyptian Arabic or English). "
    "Return ONLY JSON matching the schema. For each food give: food (short name in English), quantity (number or null), "
    "unit (e.g. piece, loaf, gram, plate, sandwich, cup, or null), preparation (e.g. grilled, fried, or null), "
    "size (small/medium/large or null). Do NOT give calories or nutrients. If quantity or size is missing and matters, "
    "set needs_clarification true and ask one short question."
)

# expected: list of (keywords any-match for food, quantity or None, unit keywords or None)
CASES = [
    ("أكلت 3 أرغفة عيش بلدي", [(["bread", "baladi", "aish", "eish", "pita"], 3, ["loaf", "loaves", "piece", "bread"])]),
    ("طبق كشري كبير", [(["koshari", "kushari", "koshary"], 1, ["plate", "dish", "bowl", "serving"])]),
    ("سندوتشين كبدة إسكندراني", [(["liver", "kebda", "kibda"], 2, ["sandwich"])]),
    ("200 جرام فراخ مشوية", [(["chicken"], 200, ["g", "gram"])]),
    ("فطرت 2 بيض مسلوق ورغيف عيش", [(["egg"], 2, ["egg", "piece", "pcs", "unit"]), (["bread", "aish", "eish", "baladi", "pita"], 1, ["loaf", "piece", "bread"])]),
    ("I had a large Big Mac and medium fries", [(["big mac", "burger"], 1, None), (["fries", "french"], 1, None)]),
    ("طبق فول بالزيت", [(["fava", "foul", "ful", "beans"], 1, ["plate", "dish", "bowl", "serving"])]),
    ("كوباية لبن", [(["milk"], 1, ["cup", "glass"])]),
    ("أكلت فراخ", [(["chicken"], None, None)]),  # missing quantity -> expect clarification
    ("150g oats with 1 banana", [(["oat"], 150, ["g", "gram"]), (["banana"], 1, None)]),
]


def call(model, text):
    body = json.dumps({
        "model": model, "stream": False, "format": SCHEMA,
        "options": {"temperature": 0, "num_ctx": 2048},
        "messages": [{"role": "system", "content": SYSTEM}, {"role": "user", "content": text}],
        "think": False,
    }).encode()
    req = urllib.request.Request(OLLAMA, data=body, headers={"Content-Type": "application/json"})
    t = time.time()
    with urllib.request.urlopen(req, timeout=300) as r:
        data = json.loads(r.read())
    return time.time() - t, data


def score(expected, parsed):
    items = parsed.get("items") or []
    found = qty_ok = unit_ok = 0
    for kws, q, units in expected:
        match = next((it for it in items if any(k in str(it.get("food", "")).lower() for k in kws)), None)
        if match:
            found += 1
            if q is None or (isinstance(match.get("quantity"), (int, float)) and abs(match["quantity"] - q) < 1e-6):
                qty_ok += 1
            u = str(match.get("unit") or "").lower()
            if units is None or any(k in u for k in units):
                unit_ok += 1
    return found, qty_ok, unit_ok, len(expected)


def main(models):
    results = {}
    for model in models:
        rows, lat, valid = [], [], 0
        try:
            call(model, "warm up: 1 apple")  # load model, excluded from timing
        except Exception as e:
            results[model] = {"error": str(e)}
            continue
        for text, expected in CASES:
            try:
                secs, data = call(model, text)
                content = data["message"]["content"]
                parsed = json.loads(content)
                ok = isinstance(parsed.get("items"), list) and "needs_clarification" in parsed
                valid += 1 if ok else 0
                f, q, u, n = score(expected, parsed)
                clar = bool(parsed.get("needs_clarification"))
                rows.append({"input": text, "secs": round(secs, 1), "found": f, "qty": q, "unit": u, "n": n,
                             "clarify": clar, "eval_tokens": data.get("eval_count"), "out": parsed})
                lat.append(secs)
            except Exception as e:
                rows.append({"input": text, "error": str(e)})
        tot = sum(r.get("n", 0) for r in rows if "n" in r) or 1
        results[model] = {
            "json_valid": f"{valid}/{len(CASES)}",
            "food_found": round(sum(r.get("found", 0) for r in rows) / tot, 2),
            "qty_correct": round(sum(r.get("qty", 0) for r in rows) / tot, 2),
            "unit_ok": round(sum(r.get("unit", 0) for r in rows) / tot, 2),
            "clarifies_missing_qty": next((r.get("clarify") for r in rows if r.get("input") == "أكلت فراخ"), None),
            "latency_avg_s": round(sum(lat) / len(lat), 1) if lat else None,
            "latency_max_s": round(max(lat), 1) if lat else None,
            "rows": rows,
        }
        print(model, {k: v for k, v in results[model].items() if k != "rows"}, flush=True)
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ollama_bench_results.json")
    json.dump(results, open(out, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print("written", out)


if __name__ == "__main__":
    main(sys.argv[1:])
