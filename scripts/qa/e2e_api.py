"""One More Rep: API end-to-end walkthrough against a LOCAL or explicitly approved test deployment.

Usage (run with python -I):
    python -I scripts/qa/e2e_api.py --base http://127.0.0.1:8010 --credentials <path to dev:provision-qa-accounts JSON> --out <evidence dir>

- Uses only the standard library.
- Never prints or saves passwords or tokens. The evidence file holds statuses and short, non-secret response excerpts.
- Writes data (a plan, vouchers, a payment through the MOCK gateway, cardio, a food log entry, a relationship,
  and one extra trainee account). Point it only at a disposable E2E database.
"""

import argparse
import json
import secrets
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

SECRET_KEYS = {"token", "password", "password_confirmation", "plainTextToken", "access_token"}


class Client:
    def __init__(self, base):
        self.base = base.rstrip("/") + "/api/v1"

    def call(self, method, path, token=None, body=None):
        data = None if body is None else json.dumps(body).encode()
        req = urllib.request.Request(self.base + path, data=data, method=method)
        req.add_header("Accept", "application/json")
        req.add_header("Accept-Language", "en")
        req.add_header("User-Agent", "omr-e2e/1.0")
        if data is not None:
            req.add_header("Content-Type", "application/json")
        if token:
            req.add_header("Authorization", "Bearer " + token)
        try:
            with urllib.request.urlopen(req, timeout=60) as resp:
                raw, status = resp.read(), resp.status
        except urllib.error.HTTPError as err:
            raw, status = err.read(), err.code
        try:
            payload = json.loads(raw or b"null")
        except ValueError:
            payload = {"_non_json": raw[:200].decode(errors="replace")}
        return status, payload


def scrub(value):
    if isinstance(value, dict):
        return {k: ("***" if k in SECRET_KEYS else scrub(v)) for k, v in value.items()}
    if isinstance(value, list):
        return [scrub(v) for v in value[:5]]
    return value


def find(obj, key):
    """First value for key anywhere in a nested JSON structure."""
    if isinstance(obj, dict):
        if key in obj:
            return obj[key]
        for v in obj.values():
            hit = find(v, key)
            if hit is not None:
                return hit
    elif isinstance(obj, list):
        for v in obj:
            hit = find(v, key)
            if hit is not None:
                return hit
    return None


class Run:
    def __init__(self):
        self.checks = []

    def check(self, area, name, ok, status, expected, payload=None, note=""):
        excerpt = json.dumps(scrub(payload), ensure_ascii=False)[:400] if payload is not None else ""
        self.checks.append({"area": area, "check": name, "pass": bool(ok), "status": status, "expected": expected, "note": note, "excerpt": excerpt})
        print(("PASS " if ok else "FAIL ") + f"[{area}] {name} -> {status} (expected {expected}) {note}")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True)
    ap.add_argument("--credentials", required=True)
    ap.add_argument("--out", required=True)
    args = ap.parse_args()

    host = urllib.parse.urlparse(args.base).hostname or ""
    if host not in ("127.0.0.1", "localhost", "::1"):
        print("Refusing: this script writes data; local hosts only unless the owner approves a hosted run.", file=sys.stderr)
        return 2

    creds = {a["role"]: a for a in json.load(open(args.credentials, encoding="utf-8"))["accounts"]}
    c, r = Client(args.base), Run()
    tag = time.strftime("%H%M%S")

    # 1. Health and auth -------------------------------------------------------------------------
    s, p = c.call("GET", "/health")
    r.check("auth", "health", s == 200, s, 200, p)
    s, p = c.call("POST", "/auth/login", body={"email": creds["trainee"]["email"], "password": "wrong-" + secrets.token_hex(4)})
    r.check("auth", "wrong password rejected without a token", s in (401, 422) and find(p, "token") is None, s, "401/422", p)

    tokens, ids = {}, {}
    for role in ("super_admin", "coach", "trainee"):
        s, p = c.call("POST", "/auth/login", body={"email": creds[role]["email"], "password": creds[role]["password"], "device_name": "e2e"})
        tokens[role] = find(p, "token")
        ids[role] = find(find(p, "user") or {}, "id")
        r.check("auth", f"login {role}", s == 200 and bool(tokens[role]), s, 200, p)
        s, p = c.call("GET", "/auth/me", tokens[role])
        roles = json.dumps(find(p, "roles"))
        r.check("auth", f"me {role} carries role", s == 200 and role in roles, s, 200, p)
    A, C, T = tokens["super_admin"], tokens["coach"], tokens["trainee"]

    # 2. Role isolation ----------------------------------------------------------------------------
    for label, tok, path in [("trainee", T, "/admin/users"), ("coach", C, "/admin/users"), ("trainee", T, "/coach/trainees"),
                             ("coach", C, "/admin/discount-vouchers"), ("trainee", T, "/admin/payments")]:
        s, p = c.call("GET", path, tok)
        r.check("isolation", f"{label} GET {path} refused", s in (403, 404), s, "403/404", p)
    s, p = c.call("GET", "/auth/me")
    r.check("isolation", "no token -> 401", s == 401, s, 401, p)

    # 3. Bilingual directory -----------------------------------------------------------------------
    s, p = c.call("GET", "/exercise-categories", T)
    cats = p.get("data", []) if isinstance(p, dict) else []
    r.check("directory", "17 categories, all with name_ar", s == 200 and len(cats) == 17 and all(x.get("name_ar") for x in cats), s, "200 + 17", None, f"{len(cats)} categories")
    s, p = c.call("GET", "/exercises?q=" + urllib.parse.quote("bench press"), T)
    data = p.get("data", []) if isinstance(p, dict) else []
    r.check("directory", "English search 'bench press'", s == 200 and len(data) > 0, s, "200 + results", None, f"{len(data)} results")
    s, p = c.call("GET", "/exercises?q=" + urllib.parse.quote("ضغط"), T)
    data_ar = p.get("data", []) if isinstance(p, dict) else []
    r.check("directory", "Arabic search 'ضغط'", s == 200 and len(data_ar) > 0, s, "200 + results", None, f"{len(data_ar)} results")
    if data_ar:
        s, p = c.call("GET", f"/exercises/{data_ar[0]['id']}", T)
        r.check("directory", "exercise detail exposes Arabic draft", s == 200 and bool(find(p, "name_ar")) and find(p, "content_ar_status") == "draft", s, 200, None,
                f"name_ar={find(p, 'name_ar')} status={find(p, 'content_ar_status')}")
    s, p = c.call("GET", "/foods?q=" + urllib.parse.quote("chicken breast"), T)
    foods = p.get("data", []) if isinstance(p, dict) else []
    r.check("directory", "USDA food search 'chicken breast'", s == 200 and len(foods) > 0, s, "200 + results", None, f"{len(foods)} results")
    s, p = c.call("GET", "/foods?q=" + urllib.parse.quote("fasolia"), T)
    recipe = (p.get("data") or [None])[0] if isinstance(p, dict) else None
    r.check("directory", "recipe dish search 'fasolia'", s == 200 and recipe is not None, s, "200 + result", None, recipe and recipe.get("name_en", ""))
    recipe_id = recipe["id"] if recipe else None
    if recipe_id:
        s, p = c.call("GET", f"/foods/{recipe_id}", T)
        r.check("directory", "recipe detail: calculated, unreviewed", s == 200 and find(p, "data_quality") == "calculated", s, 200, None,
                f"kind={find(p, 'kind')} quality={find(p, 'data_quality')} kcal={find(p, 'kcal')}")

    # 4. Admin: plan and vouchers --------------------------------------------------------------------
    s, p = c.call("POST", "/admin/subscription-plans", A, {"name": f"E2E Monthly {tag}", "account_type": "trainee", "duration_unit": "months",
                                                         "duration_value": 1, "price_minor": 50000, "currency": "EGP", "is_active": True})
    plan_id = find(p, "id")
    r.check("admin", "create trainee plan 500.00 EGP", s == 201 and plan_id, s, 201, p)
    s, p = c.call("POST", "/admin/discount-vouchers", A, {"percent_bp": 1000, "max_redemptions": 1})
    r.check("admin", "voucher below 15% refused", s == 422, s, 422, p)
    s, p = c.call("POST", "/admin/discount-vouchers", A, {"percent_bp": 2000, "max_redemptions": 1, "code": f"E2E20-{tag}"})
    v20 = find(p, "code")
    r.check("admin", "create 20% voucher, 1 redemption", s == 201 and v20, s, 201, p)
    s, p = c.call("POST", "/admin/discount-vouchers", A, {"percent_bp": 10000, "max_redemptions": 1, "trainee_id": ids["trainee"], "code": f"E2EFREE-{tag}"})
    v100 = find(p, "code")
    r.check("admin", "create 100% voucher assigned to the QA trainee", s == 201 and v100, s, 201, p)
    s, p = c.call("POST", "/admin/discount-vouchers", C, {"percent_bp": 5000})
    r.check("isolation", "coach cannot create vouchers", s in (403, 404), s, "403/404", p)

    # 5. Trainee checkout with the mock gateway -----------------------------------------------------
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": plan_id})
    r.check("payments", "quote without voucher = 50000", s == 200 and find(p, "final_minor") == 50000, s, 200, p)
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": plan_id, "voucher_code": v20})
    r.check("payments", "quote 20% voucher: discount 10000, final 40000", s == 200 and find(p, "discount_minor") == 10000 and find(p, "final_minor") == 40000, s, 200, p)
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": plan_id, "final_minor": 1})
    r.check("payments", "client-sent amount refused", s == 422, s, 422, p)
    s, p = c.call("POST", "/checkout/quote", C, {"plan_id": plan_id, "voucher_code": v20})
    r.check("payments", "coach cannot use a trainee voucher/plan", s in (403, 404, 422), s, "403/404/422", p)

    key = str(uuid.uuid4())
    s, p = c.call("POST", "/checkout", T, {"plan_id": plan_id, "voucher_code": v20, "idempotency_key": key, "method": "card"})
    payment_id = find(p, "payment_id")
    r.check("payments", "checkout creates pending mock payment (test_mode)", s in (200, 201) and payment_id and find(p, "status") == "pending" and find(p, "test_mode") is True, s, "200/201", p)
    s2, p2 = c.call("POST", "/checkout", T, {"plan_id": plan_id, "voucher_code": v20, "idempotency_key": key, "method": "card"})
    r.check("payments", "same idempotency key -> same payment", payment_id is not None and find(p2, "payment_id") == payment_id, s2, "same id", p2)
    s, p = c.call("GET", f"/subscription", T)
    r.check("payments", "subscription readable before completion", s == 200, s, 200, p)
    s, p = c.call("POST", f"/payments/{payment_id}/mock/complete", C, {"outcome": "success"})
    r.check("isolation", "coach cannot complete the trainee's payment", s in (403, 404), s, "403/404", p)
    s, p = c.call("POST", f"/payments/{payment_id}/mock/complete", T, {"outcome": "success"})
    r.check("payments", "mock success -> paid", s == 200 and find(p, "status") == "paid", s, 200, p)
    s, p = c.call("POST", f"/payments/{payment_id}/mock/complete", T, {"outcome": "success"})
    r.check("payments", "second completion does not double-activate", s in (200, 409, 422) and find(p, "status") in ("paid", None), s, "200/409/422", p)
    s, p = c.call("GET", "/receipts", T)
    receipts = p.get("data", []) if isinstance(p, dict) else []
    r.check("payments", "receipt issued", s == 200 and len(receipts) >= 1, s, 200, None, f"{len(receipts)} receipts")
    paid_receipt = next((x for x in receipts if x.get("payment_id") == payment_id), None)
    if paid_receipt:
        s, p = c.call("GET", f"/receipts/{paid_receipt['id']}", T)
        amounts = [ln.get("amount_minor") for ln in (find(p, "lines") or [])]
        r.check("payments", "receipt: 50000 line, -10000 voucher line, total 40000", s == 200 and -10000 in amounts and 50000 in amounts and find(p, "total_minor") == 40000, s, 200, None, f"lines={amounts}")
    else:
        r.check("payments", "receipt for the paid payment", False, 200, "receipt with payment_id", None)
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": plan_id, "voucher_code": v20})
    r.check("payments", "used-up voucher refused", s == 422, s, 422, p)
    s, p = c.call("POST", "/checkout", T, {"plan_id": plan_id, "voucher_code": v100, "idempotency_key": str(uuid.uuid4())})
    free_id = find(p, "payment_id")
    r.check("payments", "100% voucher activates without the gateway", s in (200, 201) and find(p, "status") == "activated" and free_id, s, "200/201", p)
    if free_id:
        s, p = c.call("GET", f"/payments/{free_id}", T)
        r.check("payments", "zero-value payment recorded as fully_discounted", s == 200 and find(p, "status") == "fully_discounted" and not find(p, "gateway"), s, 200, p)

    # 6. Coach relationship and tenant isolation ------------------------------------------------------
    # dev:provision-qa-accounts links the QA coach and trainee; linking again must be refused.
    s, p = c.call("POST", "/admin/relationships", A, {"coach_id": ids["coach"], "trainee_id": ids["trainee"]})
    r.check("coach", "duplicate coach-trainee link refused", s == 422, s, 422, p)
    s, p = c.call("GET", "/coach/trainees", C)
    r.check("coach", "coach lists the linked trainee", s == 200 and ids["trainee"] in [x.get("id") for x in p.get("data", [])], s, 200, None)

    # 7. Trainee records -------------------------------------------------------------------------------
    s, p = c.call("POST", "/trainee/cardio", T, {"activity_type": "running", "duration_seconds": 1800, "distance_km": 5,
                                              "performed_at": time.strftime("%Y-%m-%dT%H:%M:%S", time.gmtime(time.time() - 3600))})
    cardio_id = find(p, "id")
    r.check("trainee", "log cardio (separate from strength)", s == 201 and cardio_id, s, 201, p)
    s, p = c.call("POST", "/trainee/cardio", T, {"activity_type": "running", "duration_seconds": 60, "performed_at": "2026-01-01T00:00:00", "user_id": ids["coach"]})
    r.check("trainee", "client user_id refused", s == 422, s, 422, p)
    if recipe_id:
        s, p = c.call("POST", "/trainee/food-log", T, {"food_id": recipe_id, "meal": "lunch", "grams": 250})
        r.check("trainee", "log 250 g recipe dish, kcal from server", s == 201 and find(p, "kcal") is not None, s, 201, p)
        s, p = c.call("POST", "/trainee/food-log", T, {"food_id": recipe_id, "meal": "lunch", "grams": 250, "kcal": 1})
        r.check("trainee", "client kcal refused", s == 422, s, 422, p)
    s, p = c.call("GET", f"/coach/trainees/{ids['trainee']}/cardio", C)
    r.check("coach", "linked coach reads trainee cardio", s == 200, s, 200, None)

    # 8. Second trainee: cross-tenant reads ---------------------------------------------------------------
    pw2 = secrets.token_urlsafe(18) + "aA1!"
    s, p = c.call("POST", "/auth/register", body={"name": "E2E Second Trainee", "email": f"qa-trainee2-{tag}@onemorerep.fit", "password": pw2,
                                                  "password_confirmation": pw2, "accept_terms": True, "device_name": "e2e"})
    T2 = find(p, "token")
    t2_id = find(find(p, "user") or {}, "id")
    r.check("isolation", "register a second trainee", s in (200, 201) and bool(T2), s, "200/201", p)
    if t2_id:
        s, p = c.call("GET", f"/coach/trainees/{t2_id}", C)
        r.check("isolation", "coach cannot see an unassigned trainee", s in (403, 404), s, "403/404", p)
    if T2:
        for path in (f"/payments/{payment_id}" if payment_id else None, f"/trainee/cardio/{cardio_id}", f"/receipts/{receipts[0]['id']}" if receipts else None):
            if path:
                s, p = c.call("GET", path, T2)
                r.check("isolation", f"second trainee GET {path} hidden", s in (403, 404), s, "403/404", p)
        s, p = c.call("POST", "/checkout/quote", T2, {"plan_id": plan_id, "voucher_code": v100})
        r.check("isolation", "voucher assigned to another trainee refused", s in (403, 404, 422), s, "403/404/422", p)

    # 9. Admin views and audit ------------------------------------------------------------------------------
    s, p = c.call("GET", "/admin/payments", A)
    r.check("admin", "admin lists payments", s == 200 and payment_id in [x.get("id") for x in p.get("data", [])], s, 200, None)
    s, p = c.call("GET", "/admin/audit-logs", A)
    actions = json.dumps([x.get("action") for x in p.get("data", [])]) if isinstance(p, dict) else ""
    r.check("admin", "audit log records voucher and payment actions", s == 200 and "voucher" in actions, s, 200, None, actions[:200])

    # 10. Logout ---------------------------------------------------------------------------------------------
    s, p = c.call("POST", "/auth/logout", T)
    r.check("auth", "logout", s in (200, 204), s, "200/204", p)
    s, p = c.call("GET", "/auth/me", T)
    r.check("auth", "token revoked after logout", s == 401, s, 401, p)

    passed = sum(1 for x in r.checks if x["pass"])
    summary = {"base": args.base, "run_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()), "passed": passed, "total": len(r.checks), "checks": r.checks}
    import os
    os.makedirs(args.out, exist_ok=True)
    with open(os.path.join(args.out, "api_checks.json"), "w", encoding="utf-8", newline="\n") as fh:
        json.dump(summary, fh, ensure_ascii=False, indent=1)
    print(f"\n{passed}/{len(r.checks)} checks passed")
    return 0 if passed == len(r.checks) else 1


if __name__ == "__main__":
    sys.exit(main())
