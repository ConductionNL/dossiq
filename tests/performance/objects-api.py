#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Measure list, search, read and create of Dossiq's cases through OpenRegister's objects API.

Runs each operation at 1 and at 10 concurrent users, warm (two untimed calls first),
five rounds each, and prints the median of the round medians in milliseconds, with the
number of failed calls. This is the measurement behind ConductionNL/dossiq#10349.

Usage (against the sandbox stack that ConductionNL/.github scripts/cloud-env/stack.sh sets up):

    PHP_CLI_SERVER_WORKERS=10 /opt/stack/serve.sh
    python3 tests/performance/objects-api.py [--base http://127.0.0.1:8080] \
        [--user admin] [--password-file /opt/stack/admin-pass] [--users 1,10] [--json out.json] [--check]

The budget is measured on Nextcloud with PostgreSQL, APCu and PHP-FPM, without Xdebug, signed in
with an app password; tests/performance/README.md has the set-up and the latest figures.

The stack should have a memory cache configured (`occ config:system:set memcache.local
--value '\\OC\\Memcache\\APCu'`), or the rights-rows cache is cold on every request.
On a SQLite stack, concurrent creates fail with "database is locked": that is the
database, not the app, so measure the 10-user create on MySQL or PostgreSQL.

To see what the app itself adds, run it once with the app enabled and once after
`occ app:disable dossiq` (the register and its objects stay): the difference is Dossiq's.
"""

import argparse
import base64
import concurrent.futures
import json
import statistics
import sys
import time
import urllib.error
import urllib.request

ROUNDS = 5
WARMUP = 2

# The request budget of the objects API (ConductionNL/openregister#17840): list, search
# and read at most 300 ms, create at most 500 ms, warm, median of five rounds.
BUDGET_MS = {"list": 300, "search": 300, "read": 300, "create": 500}


class Client:
    """A minimal client for the objects API with basic auth."""

    def __init__(self, base, user, password, register):
        self.root = f"{base.rstrip('/')}/index.php/apps/openregister/api/objects/{register}"
        token = base64.b64encode(f"{user}:{password}".encode()).decode()
        self.headers = {
            "Authorization": f"Basic {token}",
            "Content-Type": "application/json",
            "OCS-APIRequest": "true",
        }

    def call(self, method, path, body=None):
        """Return (milliseconds, status, parsed body or None)."""
        data = json.dumps(body).encode() if body is not None else None
        request = urllib.request.Request(self.root + path, method=method, data=data, headers=self.headers)
        start = time.perf_counter()
        try:
            with urllib.request.urlopen(request, timeout=120) as response:
                raw, status = response.read(), response.status
        except urllib.error.HTTPError as error:
            raw, status = error.read(), error.code
        elapsed = (time.perf_counter() - start) * 1000
        try:
            parsed = json.loads(raw)
        except ValueError:
            parsed = None
        return elapsed, status, parsed


def object_id(payload):
    """The id of a created or read object, wherever the API put it."""
    if not isinstance(payload, dict):
        return None
    return payload.get("id") or (payload.get("@self") or {}).get("id")


def fixture(client, seed_count=20):
    """Create a case type and a few cases to read and search; return (case type id, case id)."""
    _, status, case_type = client.call("POST", "/caseType", {"title": f"Speed check {int(time.time())}"})
    case_type_id = object_id(case_type)
    if status >= 400 or case_type_id is None:
        sys.exit(f"could not create the case type fixture (HTTP {status})")
    case_id = None
    for number in range(seed_count):
        _, status, case = client.call("POST", "/case", {"title": f"Speed seed {number}", "caseType": case_type_id})
        if status >= 400:
            sys.exit(f"could not create a case fixture (HTTP {status})")
        case_id = case_id or object_id(case)
    return case_type_id, case_id


def measure(operation, users):
    """Median over ROUNDS rounds of the median latency of `users` concurrent calls."""
    for _ in range(WARMUP):
        operation()
    round_medians, failures = [], 0
    with concurrent.futures.ThreadPoolExecutor(users) as pool:
        for _ in range(ROUNDS):
            results = list(pool.map(lambda _: operation(), range(users)))
            round_medians.append(statistics.median(result[0] for result in results))
            failures += sum(1 for result in results if result[1] >= 400)
    return round(statistics.median(round_medians), 1), failures


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--base", default="http://127.0.0.1:8080")
    parser.add_argument("--user", default="admin")
    parser.add_argument("--password-file", default="/opt/stack/admin-pass")
    parser.add_argument("--register", default="dossiq")
    parser.add_argument("--users", default="1,10")
    parser.add_argument("--json", help="also write the results to this file")
    parser.add_argument(
        "--check",
        action="store_true",
        help="exit 1 when an operation is over its budget or a call failed",
    )
    args = parser.parse_args()

    with open(args.password_file, encoding="utf-8") as handle:
        password = handle.read().strip()
    client = Client(args.base, args.user, password, args.register)
    case_type_id, case_id = fixture(client)

    operations = {
        "list": lambda: client.call("GET", "/case?_limit=20"),
        "search": lambda: client.call("GET", "/case?_search=Speed&_limit=20"),
        "read": lambda: client.call("GET", f"/case/{case_id}"),
        "create": lambda: client.call("POST", "/case", {"title": "Speed check", "caseType": case_type_id}),
    }

    results = {}
    over = []
    for name, operation in operations.items():
        for users in (int(value) for value in args.users.split(",")):
            median, failures = measure(operation, users)
            budget = BUDGET_MS[name]
            results[f"{name}@{users}"] = {"medianMs": median, "failures": failures, "budgetMs": budget}
            verdict = "ok" if median <= budget and failures == 0 else "OVER"
            if verdict == "OVER":
                over.append(f"{name}@{users}")
            print(
                f"{name:7} {users:3} users  median {median:8.1f} ms  budget {budget} ms  failures {failures}  {verdict}",
                flush=True,
            )

    if args.json:
        with open(args.json, "w", encoding="utf-8") as handle:
            json.dump(results, handle, indent=2)

    if args.check and over:
        print("over budget or failing: " + ", ".join(over), file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
