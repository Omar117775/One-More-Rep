"""Trainee API journey for the local visible E2E walkthrough (2026-12-03).

Runs after the coach part: it needs a program assignment for the workout log. Every result is then shown in the
admin dashboard by hand. Local hosts only; never prints secrets (the credentials file stays out of Git and chat).

    python scripts/qa/e2e_trainee_journey.py --base http://localhost:8010 --credentials <file> --out <dir>
        --plan-id 7 --voucher-50 QA-E2E-50OFF --voucher-100 QA-E2E-FREE100 --food-query "عيش تجريبي"
"""

import argparse
import json
import os
import secrets
import sys
import time
import urllib.parse
import uuid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_api import Client, Run, find  # noqa: E402


def rows(payload):
    return payload.get("data", []) if isinstance(payload, dict) and isinstance(payload.get("data"), list) else []


def main():
    ap = argparse.ArgumentParser()
    for name in ("--base", "--credentials", "--out", "--voucher-50", "--voucher-100", "--food-query"):
        ap.add_argument(name, required=True)
    ap.add_argument("--plan-id", required=True, type=int)
    args = ap.parse_args()

    if (urllib.parse.urlparse(args.base).hostname or "") not in ("127.0.0.1", "localhost", "::1"):
        print("Refusing: local hosts only.", file=sys.stderr)
        return 2

    creds = {a["role"]: a for a in json.load(open(args.credentials, encoding="utf-8"))["accounts"]}
    c, r = Client(args.base), Run()
    tag = time.strftime("%H%M%S")
    today = time.strftime("%Y-%m-%d")

    tokens = {}
    for role in ("super_admin", "trainee"):
        s, p = c.call("POST", "/auth/login", body={"email": creds[role]["email"], "password": creds[role]["password"], "device_name": "e2e-journey"})
        tokens[role] = find(p, "token")
        r.check("auth", f"login {role}", s == 200 and bool(tokens[role]), s, 200, p)
    A, T = tokens["super_admin"], tokens["trainee"]

    # 1. Registration ------------------------------------------------------------------------------------
    pw = secrets.token_urlsafe(18) + "aA1!"
    email = f"qa-e2e-reg-{tag}@onemorerep.fit"
    s, p = c.call("POST", "/auth/register", body={"name": f"QA-E2E Registered {tag}", "email": email, "password": pw,
                                                  "password_confirmation": pw, "accept_terms": True, "device_name": "e2e"})
    R = find(p, "token")
    reg_id = find(find(p, "user") or {}, "id")
    r.check("registration", "register a new trainee", s in (200, 201) and bool(R), s, "200/201", p, f"user #{reg_id} {email}")
    s, p = c.call("POST", "/auth/register", body={"name": "dup", "email": email, "password": pw, "password_confirmation": pw, "accept_terms": True})
    r.check("registration", "duplicate email refused", s == 422, s, 422, p)
    if R:
        s, p = c.call("GET", "/auth/me", R)
        r.check("registration", "new account is a trainee", s == 200 and "trainee" in json.dumps(find(p, "roles")), s, 200, p)

    # 2. Measurements (dated history, never overwritten) ------------------------------------------------------
    s, p = c.call("POST", "/trainee/progress", T, {"measured_on": time.strftime("%Y-%m-%d", time.gmtime(time.time() - 7 * 86400)), "weight_kg": 84.0, "waist_cm": 90})
    m1 = find(p, "id")
    r.check("measurements", "record last week's measurement", s == 201 and m1, s, 201, p)
    s, p = c.call("POST", "/trainee/progress", T, {"measured_on": today, "weight_kg": 82.5, "waist_cm": 88, "body_fat_percentage": 19.5})
    m2 = find(p, "id")
    r.check("measurements", "record today's measurement", s == 201 and m2 and m2 != m1, s, 201, p)
    s, p = c.call("GET", "/trainee/progress", T)
    ids = [x.get("id") for x in rows(p)]
    r.check("measurements", "both dated records kept", s == 200 and m1 in ids and m2 in ids, s, 200, None, f"{len(ids)} records")
    s, p = c.call("POST", "/trainee/progress", T, {"measured_on": today, "weight_kg": 80, "user_id": 1})
    r.check("measurements", "client user_id refused", s == 422, s, 422, p)
    s, p = c.call("POST", "/trainee/progress", T, {"measured_on": "2099-01-01", "weight_kg": 80})
    r.check("measurements", "future date refused", s == 422, s, 422, p)

    # 3. Workout log against the coach's assignment ------------------------------------------------------------
    s, p = c.call("GET", "/trainee/assignments", T)
    assignments = rows(p)
    r.check("workouts", "trainee sees the coach's assignment", s == 200 and len(assignments) > 0, s, 200, None, f"{len(assignments)} assignments")
    if assignments:
        aid = assignments[0]["id"]
        s, p = c.call("GET", f"/trainee/assignments/{aid}", T)
        exercise_id = find(p, "exercise_id")
        r.check("workouts", "assignment lists an exercise", s == 200 and exercise_id, s, 200, None, f"assignment #{aid} exercise #{exercise_id}")
        if exercise_id:
            started = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(time.time() - 3600))
            done = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(time.time() - 600))
            body = {"assignment_id": aid, "client_session_id": str(uuid.uuid4()), "started_at": started, "completed_at": done, "notes": "QA-E2E session",
                    "sets": [{"exercise_id": exercise_id, "set_number": n, "weight_kg": 40 + 2.5 * n, "reps": 10 - n} for n in (1, 2, 3)]}
            s, p = c.call("POST", "/trainee/sessions", T, body)
            session_id = find(p, "id")
            r.check("workouts", "log a 3-set session", s == 201 and session_id, s, 201, p)
            s2, p2 = c.call("POST", "/trainee/sessions", T, body)
            r.check("workouts", "same client_session_id is not duplicated", find(p2, "id") == session_id, s2, "same id", p2)
            s, p = c.call("POST", "/trainee/sessions", T, {**body, "client_session_id": str(uuid.uuid4()), "trainee_id": 1})
            r.check("workouts", "client trainee_id refused", s == 422, s, 422, p)

    # 4. Food log with the QA food found by its Arabic alias ----------------------------------------------------
    s, p = c.call("GET", "/foods?q=" + urllib.parse.quote(args.food_query), T)
    foods = rows(p)
    food = foods[0] if foods else None
    r.check("food", f"alias search '{args.food_query}'", s == 200 and food is not None, s, "200 + result", None, food and f"#{food.get('id')} {food.get('name_en')}")
    if food:
        s, p = c.call("POST", "/trainee/food-log", T, {"food_id": food["id"], "meal": "lunch", "grams": 150})
        r.check("food", "log 150 g, kcal computed by the server", s == 201 and find(p, "kcal") is not None, s, 201, p, f"kcal={find(p, 'kcal')}")
        s, p = c.call("POST", "/trainee/food-log", T, {"food_id": food["id"], "meal": "lunch", "grams": 150, "kcal": 1})
        r.check("food", "client kcal refused", s == 422, s, 422, p)

    # 5. Purchases with the dashboard-created vouchers ------------------------------------------------------------
    s, p = c.call("GET", "/admin/discount-vouchers", A)
    limits = {x.get("code"): x.get("max_redemptions") for x in rows(p)}
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": args.plan_id})
    price = find(p, "final_minor")
    r.check("payments", f"quote plan #{args.plan_id} without voucher", s == 200 and isinstance(price, int) and price > 0, s, 200, p, f"price={price}")
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": args.plan_id, "voucher_code": args.voucher_50})
    half = (price or 0) // 2
    r.check("payments", "50% voucher halves the price", s == 200 and find(p, "discount_minor") == half and find(p, "final_minor") == (price or 0) - half, s, 200, p)
    s, p = c.call("POST", "/checkout", T, {"plan_id": args.plan_id, "voucher_code": args.voucher_50, "idempotency_key": str(uuid.uuid4()), "method": "card"})
    pay50 = find(p, "payment_id")
    r.check("payments", "50% checkout -> pending mock payment (test_mode)", s in (200, 201) and pay50 and find(p, "test_mode") is True, s, "200/201", p, f"payment #{pay50}")
    if pay50:
        s, p = c.call("POST", f"/payments/{pay50}/mock/complete", T, {"outcome": "success"})
        r.check("payments", "mock success -> paid", s == 200 and find(p, "status") == "paid", s, 200, p)
    if limits.get(args.voucher_50) == 1:
        s, p = c.call("POST", "/checkout/quote", T, {"plan_id": args.plan_id, "voucher_code": args.voucher_50})
        r.check("payments", "50% voucher reuse refused (1 redemption)", s == 422, s, 422, p)
    else:
        r.check("payments", "50% voucher reuse", True, 0, "n/a", None, f"max_redemptions={limits.get(args.voucher_50)}: reuse allowed by its limit")

    s, p = c.call("POST", "/checkout", T, {"plan_id": args.plan_id, "voucher_code": args.voucher_100, "idempotency_key": str(uuid.uuid4())})
    free = find(p, "payment_id")
    r.check("payments", "100% voucher activates without the gateway", s in (200, 201) and find(p, "status") == "activated" and free, s, "200/201", p, f"payment #{free}")
    if free:
        s, p = c.call("GET", f"/payments/{free}", T)
        r.check("payments", "recorded as fully_discounted", s == 200 and find(p, "status") == "fully_discounted", s, 200, p)
    s, p = c.call("POST", "/checkout/quote", T, {"plan_id": args.plan_id, "voucher_code": args.voucher_100})
    r.check("payments", "100% voucher reuse refused", s == 422, s, 422, p)
    if R:
        s, p = c.call("POST", "/checkout/quote", R, {"plan_id": args.plan_id, "voucher_code": args.voucher_100})
        r.check("isolation", "100% voucher assigned to another trainee refused", s in (403, 404, 422), s, "403/404/422", p)

    for tok in (T, R, A):
        if tok:
            c.call("POST", "/auth/logout", tok)

    passed = sum(1 for x in r.checks if x["pass"])
    os.makedirs(args.out, exist_ok=True)
    with open(os.path.join(args.out, "journey_checks.json"), "w", encoding="utf-8", newline="\n") as fh:
        json.dump({"base": args.base, "run_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()), "passed": passed, "total": len(r.checks), "checks": r.checks},
                  fh, ensure_ascii=False, indent=1)
    print(f"\n{passed}/{len(r.checks)} checks passed")
    return 0 if passed == len(r.checks) else 1


if __name__ == "__main__":
    sys.exit(main())
