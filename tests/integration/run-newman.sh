#!/usr/bin/env bash
#
# Dossiq API-contract test runner (Newman / Postman).
#
# Runs tests/integration/dossiq.postman_collection.json against a live
# Nextcloud instance serving the dossiq app. The collection is self-contained
# and idempotent: it seeds the OpenRegister objects it needs and deletes them
# again in teardown.
#
# Usage:
#   ./run-newman.sh                                  # defaults to localhost:8080, admin:admin
#   BASE_URL=http://localhost:8080 ./run-newman.sh
#   ADMIN_USER=admin ADMIN_PASS=admin ./run-newman.sh
#
# Uses a globally-installed `newman` if present, otherwise falls back to
# `npx newman`. Runs are serialised via flock (when available) so concurrent
# CI agents do not trip the Nextcloud brute-force protection.
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

set -euo pipefail

# Re-exec under an exclusive flock so parallel agents serialise.
LOCK_FILE="/tmp/uiaudit-dossiq.lock"
if [ "${DOSSIQ_NEWMAN_LOCKED:-}" != "1" ] && command -v flock >/dev/null 2>&1; then
  export DOSSIQ_NEWMAN_LOCKED=1
  exec flock "${LOCK_FILE}" "$0" "$@"
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
COLLECTION="${SCRIPT_DIR}/dossiq.postman_collection.json"

BASE_URL="${BASE_URL:-http://localhost:8080}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin}"

# Authenticated requests use baseUrl; the authorization (no-auth / invalid-auth)
# tests use a DIFFERENT host alias so the session cookie that authenticated
# requests establish (host-scoped) is never sent to them — keeping them
# genuinely unauthenticated. Defaults to the 127.0.0.1 form of baseUrl.
if [ -n "${NO_AUTH_BASE:-}" ]; then
  NOAUTH_BASE="${NO_AUTH_BASE}"
elif [[ "${BASE_URL}" == *"localhost"* ]]; then
  NOAUTH_BASE="${BASE_URL/localhost/127.0.0.1}"
else
  NOAUTH_BASE="${BASE_URL/127.0.0.1/localhost}"
fi

if command -v newman >/dev/null 2>&1; then
  NEWMAN=(newman)
else
  NEWMAN=(npx --yes newman)
fi

# --ignore-redirects: assert NC's 303-to-login on unauthenticated requests
# directly instead of following it to a 200 HTML page (so authz tests are honest).
# Folders 6 and 7 (a decision through a document vendor) need filinq and
# integriq and a status sweep between them: vendor-decision.sh runs those two.
# This run selects every other folder of the collection.
FOLDERS=()
while IFS= read -r folder; do
  FOLDERS+=(--folder "${folder}")
done < <(php -r '$c = json_decode(file_get_contents($argv[1]), true); foreach ($c["item"] as $i) { if (preg_match("/^[67]\\. Decision through a document vendor/", $i["name"]) !== 1) { echo $i["name"], "\n"; } }' "${COLLECTION}")

"${NEWMAN[@]}" run "${COLLECTION}" "${FOLDERS[@]}" \
  --env-var "baseUrl=${BASE_URL}" \
  --env-var "noAuthBase=${NOAUTH_BASE}" \
  --env-var "adminUser=${ADMIN_USER}" \
  --env-var "adminPass=${ADMIN_PASS}" \
  --ignore-redirects \
  --reporters cli \
  --color on \
  "$@"
