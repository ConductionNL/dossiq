#!/usr/bin/env bash
#
# SPDX-FileCopyrightText: 2026 Dossiq Contributors
# SPDX-License-Identifier: EUPL-1.2
#
# Provision Dossiq's OpenRegister register + schemas on a freshly installed
# Nextcloud, for the shared `E2E Tests (Playwright)` CI job.
#
# Wired up as the workflow's `playwright-seed-command`. That step runs AFTER
# `php -S` is up and with cwd set to the Nextcloud server root, so this is
# invoked as:
#
#     playwright-seed-command: 'bash apps/dossiq/tests/e2e/ci-seed.sh'
#
# WHY THIS IS NEEDED — AND WHY IT REPLACED `php occ maintenance:repair`
# --------------------------------------------------------------------
# The caller previously passed `php occ maintenance:repair` here. That is the
# IRepairStep path, and it CANNOT provision this register:
#
#   1. An IRepairStep runs with NO user session. OpenRegister's RBAC evaluates
#      the acting user, so the import is denied outright with
#      "User 'Anonymous' does not have permission to 'create' objects in
#      schema '…'". `Repair\InitializeSettings::run()` catches `\Throwable` and
#      downgrades it to `$output->warning(...)`, so both `occ app:enable
#      dossiq` and `occ maintenance:repair` still exit 0.
#   2. The repair step calls `loadConfiguration(force: false)`. The non-forced
#      path is version-guarded: it can advance the recorded configuration
#      version WITHOUT applying the register, so a second run then sees
#      "already current" and does nothing either.
#
# Either way the app enables cleanly, the SPA boots, and the register simply is
# not there. The e2e suite's failure mode in that state is every
# `helpers/fixtures.ts` call failing its `expect(res.ok())` on a 404 from
# `/apps/openregister/api/objects/dossiq/<schema>`, plus every UI spec timing
# out on an empty case list — messages that accuse the fixtures and the
# selectors, not the missing import.
#
# So this script does the import EXPLICITLY over the admin HTTP API (which has
# a real session and passes RBAC), forced, and then VERIFIES the register and
# schemas actually exist. A failed provision becomes ONE loud step failure here
# instead of a hundred misleading spec failures later.
#
# It is idempotent: the import is idempotent server-side and re-running only
# re-verifies.

set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"

# ── Target resolution ────────────────────────────────────────────────────────
# The shared workflow's "Seed test data" step exports BASE_URL / NEXTCLOUD_URL /
# NC_BASE_URL / ADMIN_USER / ADMIN_PASSWORD / NC_ADMIN_USER / NC_ADMIN_PASS.
# Accept all of them, and fall back to the CI runner's own
# `php -S 0.0.0.0:8080` only when actually running on CI.
#
# On a developer box `localhost:8080` is the SHARED dev container, and this
# script performs ADMIN WRITES — it must never silently import a register into
# somebody else's environment. Off CI, an unset target is a hard error. Same
# contract as tests/e2e/base-url.ts.
BASE="${PLAYWRIGHT_BASE_URL:-${BASE_URL:-${NEXTCLOUD_URL:-${NC_BASE_URL:-}}}}"
if [ -z "$BASE" ]; then
	if [ "${GITHUB_ACTIONS:-}" = "true" ] || [ "${CI:-}" = "true" ]; then
		BASE="http://localhost:8080"
	else
		echo "ERROR: no base URL set. Export PLAYWRIGHT_BASE_URL or BASE_URL." >&2
		echo "       Refusing to default to http://localhost:8080 outside CI —" >&2
		echo "       that is the SHARED dev container and this script writes to it." >&2
		exit 1
	fi
fi
BASE="${BASE%/}"

USER_NAME="${ADMIN_USER:-${NC_ADMIN_USER:-admin}}"
USER_PASS="${ADMIN_PASSWORD:-${NC_ADMIN_PASS:-admin}}"

echo "[ci-seed] target:  ${BASE}"
echo "[ci-seed] app dir: ${APP_DIR}"

# ── 1. Import the Dossiq configuration ──────────────────────────────────────
# Dossiq has no bespoke import route, but it does not need one: its
# `appinfo/routes.php` returns `\OCA\OpenRegister\AppHost\Routes::standard(...)`,
# whose canonical table ships `settings#load` at POST /api/settings/load. On
# dossiq that name resolves to
# OCA\Dossiq\Controller\SettingsController::load(), which calls
# `loadConfiguration(force: true)` — precisely the forced import the repair step
# cannot perform.
#
# ⚠️ Prefer this over OpenRegister's generic importer, and not only for
# convenience: `SettingsService::loadConfiguration()` deep-merges every
# `lib/Settings/register.d/*.json` fragment on top of the
# `dossiq_register.json` monolith (ADR-037) before importing, and folds the
# fragment-set hash into the version. Posting the monolith alone to the generic
# importer would provision 64 schemas but MISS the ~67 schema keys the 20
# fragments contribute (brp-kvk, kcc-werkplek, deelzaak, termijnbewaking,
# document-zaakdossier, dmn-decision-tables, …) — which is exactly the set the
# `spec-coverage/` specs exercise.
#
# It is admin-only (`#[AuthorizedAdminSetting(AdminSettings::class)]`), so HTTP
# Basic as admin is required. `OCS-APIRequest: true` is load-bearing, not
# decoration: the method carries no `#[NoCSRFRequired]`, and Nextcloud's
# `Request::passesCSRFCheck()` short-circuits to true on that header (the
# strict-cookie precondition is satisfied because a Basic-auth request carries
# no session cookie at all). Without the header this POST is rejected as a CSRF
# failure.
IMPORT_URL="${BASE}/index.php/apps/dossiq/api/settings/load"
echo "[ci-seed] POST ${IMPORT_URL} (forced import, fragments merged)"

IMPORT_BODY="$(mktemp)"
IMPORT_CODE="$(
	curl -sS -o "$IMPORT_BODY" -w '%{http_code}' \
		-u "${USER_NAME}:${USER_PASS}" \
		-X POST \
		-H 'Content-Type: application/json' \
		-H 'OCS-APIRequest: true' \
		--data '{}' \
		--max-time 900 \
		"$IMPORT_URL" || echo 000
)"

echo "[ci-seed] settings#load HTTP ${IMPORT_CODE}"
head -c 2000 "$IMPORT_BODY"; echo

# HTTP 200 is necessary but NOT sufficient: SettingsController::load() returns
# `{"success": false, "message": "..."}` with a 200 when the import itself
# failed (OpenRegister missing, unreadable JSON, ConfigurationService throwing).
# Treat anything that is not an explicit success as a reason to try the generic
# importer below, and let the verification step decide the outcome.
IMPORT_OK=0
if [ "$IMPORT_CODE" = "200" ] && grep -q '"success":[[:space:]]*true' "$IMPORT_BODY"; then
	IMPORT_OK=1
	echo "[ci-seed] dossiq settings#load reported success."
else
	echo "::warning::dossiq settings#load did not report success. Falling back to"
	echo "::warning::the OpenRegister importer, which posts lib/Settings/dossiq_register.json"
	echo "::warning::ALONE. It cannot merge lib/Settings/register.d/, so 88 schemas this app"
	echo "::warning::declares will be absent and every spec that seeds one answers 404."
	echo "::warning::The verification below is what decides; read settings#load's body above"
	echo "::warning::for why the app's own loader refused."
fi

# ── 1b. Fallback: OpenRegister's generic configuration importer ──────────────
# Independent of dossiq's own controller wiring, so it still provisions the
# core register if `settings#load` is unavailable (e.g. an OpenRegister build
# whose AppHost route table predates `settings#load`). Admin-only. It reads the
# upload under the literal form key `file`; a raw JSON request body is NOT one
# of its accepted shapes. `force` is compared `=== 'true' || === true` there, so
# the form-encoded string is fine.
#
# NOTE this fallback posts the MONOLITH ONLY — it cannot merge register.d
# fragments (that merge lives in dossiq's SettingsService). It is a degraded
# path that gets the core case/caseType/statusType/task/workflowTemplate schemas
# in place; the verification below is what decides whether that was enough.
if [ "$IMPORT_OK" != "1" ]; then
	REGISTER_JSON="${APP_DIR}/lib/Settings/dossiq_register.json"
	if [ ! -f "$REGISTER_JSON" ]; then
		echo "::error::dossiq_register.json not found at ${REGISTER_JSON}."
		exit 1
	fi

	OR_URL="${BASE}/index.php/apps/openregister/api/configurations/import"
	echo "[ci-seed] POST ${OR_URL} (file=dossiq_register.json, force=true)"
	OR_BODY="$(mktemp)"
	OR_CODE="$(
		curl -sS -o "$OR_BODY" -w '%{http_code}' \
			-u "${USER_NAME}:${USER_PASS}" \
			-X POST \
			-H 'OCS-APIRequest: true' \
			-F "file=@${REGISTER_JSON}" \
			-F 'force=true' \
			-F 'appId=dossiq' \
			--max-time 900 \
			"$OR_URL" || echo 000
	)"
	echo "[ci-seed] configurations/import HTTP ${OR_CODE}"
	head -c 2000 "$OR_BODY"; echo
fi

# ── 2. Verify the register and schemas are actually there ────────────────────
# An import reporting success is not the same as the register existing. Verify
# against OpenRegister directly, using the same slugs the e2e fixtures resolve
# by (helpers/fixtures.ts builds every object URL as
# /apps/openregister/api/objects/dossiq/<schema>).
#
# ⚠️ The required slugs below are READ OUT of lib/Settings/dossiq_register.json
# (`components.registers.dossiq.slug` and `components.schemas.<k>.slug`), NOT
# derived by kebab-casing a display name. OpenRegister resolves a schema segment
# with `LOWER(slug)`, so `caseType` is correct and `case-type` is not — the
# mismatch would be structural, not a casing difference.
#
# The HTTP status is captured and checked SEPARATELY from the payload on
# purpose: an endpoint that 404s or redirects to the login form yields an empty
# slug set, which is indistinguishable from "the import produced nothing" if you
# only look at the parsed list. A wrong lookup manufactures an absence for free,
# so the two are reported as different errors.
verify() {
	python3 - "$1" "$2" "$3" <<'PY'
import json, sys
path, kind, code = sys.argv[1], sys.argv[2], sys.argv[3]
required = {
    # components.registers.dossiq.slug
    'registers': ['dossiq'],
    # components.schemas.<key>.slug — every one of these is exercised by
    # tests/e2e/helpers/fixtures.ts (createObject / seedCase / seedStateMachine
    # / ensureCaseType / cleanupRunObjects).
    #
    # `caseTask` IS NOT HERE AND MUST NOT COME BACK. remove-casetask deleted the
    # schema: the register no longer declares it, so a name in this list would
    # never resolve. This list is a hard gate, and a name it cannot find exits 1
    # BEFORE Playwright starts, which reports every spec as NOT RUN. That is the
    # loudest possible signal attached to the least informative message: "the
    # suite did not run" says nothing about which surface broke.
    #
    # Nothing seeds a task object any more either. `demo-caseload` was the last
    # spec that did, for two scenarios over OpenRegister CALCULATIONS
    # (isTerminalStatus, daysUntilDue) that only an object materialises; both
    # now ask the ENGINE the same two questions, through /api/flow-tasks, which
    # needs no schema at all.
    #
    # 🔴 THE LAST FOUR LIVE ONLY IN `lib/Settings/register.d/`, AND THAT IS WHY
    # THEY ARE HERE. The fallback importer below posts the monolith alone, so a
    # register seeded that way carries the first nine names and none of the 88
    # a fragment declares. The suite then dies one spec at a time on
    # `Schema not found: 'brpPerson'` / `'informatieobject'`, which reads like
    # dossiq not shipping them. It ships all four. A gate that only names
    # monolith schemas cannot tell a full import from a degraded one, so it
    # names fragment schemas too and the degraded seed fails HERE, once, with
    # the reason.
    'schemas': ['case', 'caseType', 'statusType', 'resultType', 'workflowTemplate',
                'complaint', 'propertyDefinition', 'role', 'roleType',
                'organisatieRol', 'brpPerson', 'informatieobject',
                'mailIntakeEntry', 'contactmoment'],
}[kind]
with open(path) as fh:
    raw = fh.read()
if code != '200':
    print(f'::error::OpenRegister {kind} endpoint returned HTTP {code}, so the '
          f'slug list below proves nothing about the import. First 500 bytes:')
    print(raw[:500])
    sys.exit(1)
try:
    body = json.loads(raw)
except json.JSONDecodeError:
    print(f'::error::{kind} endpoint did not return JSON (HTTP 200). First 500 bytes:')
    print(raw[:500])
    sys.exit(1)
items = body if isinstance(body, list) else body.get('results', [])
slugs = {i.get('slug') for i in items if isinstance(i, dict)}

# A PAGE IS NOT THE POPULATION. `total` is what the instance holds; `items` is
# what this request returned. On a shared instance carrying several apps those
# differ wildly, and a slug that simply fell off the page reads exactly like a
# slug the import never created — with an error message that blames the import.
# Refuse to judge rather than report a false absence.
total = None
if isinstance(body, dict):
    for _k in ('total', 'count'):
        if isinstance(body.get(_k), int):
            total = body[_k]
            break
if total is not None and total > len(items):
    print(f'::error::{kind} listing is TRUNCATED: {len(items)} of {total} returned.')
    print('::error::Raise the _limit on this request. A missing slug cannot be '
          'distinguished from one that fell off the page, so this check is '
          'refusing to report either.')
    sys.exit(1)
missing = [s for s in required if s not in slugs]
print(f'[ci-seed] {kind} present ({len(slugs)}): {sorted(s for s in slugs if s)}')
if missing:
    print(f'::error::Dossiq {kind} missing after import: {missing}')
    print('::error::tests/e2e/helpers/fixtures.ts cannot seed a case, caseType, '
          'statusType, workflowTemplate, task, complaint, role, roleType or '
          'organisatieRol without them, and every UI spec then asserts against '
          'an empty list.')
    sys.exit(1)
print(f'[ci-seed] {kind} OK ({len(required)} required slugs present)')
PY
}

REG_BODY="$(mktemp)"
REG_CODE="$(curl -sS -u "${USER_NAME}:${USER_PASS}" -H 'OCS-APIRequest: true' \
	-o "$REG_BODY" -w '%{http_code}' \
	"${BASE}/index.php/apps/openregister/api/registers?_limit=2000" || echo 000)"
verify "$REG_BODY" registers "$REG_CODE"

SCH_BODY="$(mktemp)"
SCH_CODE="$(curl -sS -u "${USER_NAME}:${USER_PASS}" -H 'OCS-APIRequest: true' \
	-o "$SCH_BODY" -w '%{http_code}' \
	"${BASE}/index.php/apps/openregister/api/schemas?_limit=10000" || echo 000)"
verify "$SCH_BODY" schemas "$SCH_CODE"

# The register existing is still not the same as it being READABLE by the admin
# session the fixtures use. `helpers/fixtures.ts#listObjects` asserts
# `expect(res.ok())` on exactly this URL, so a 4xx here turns into an assertion
# failure inside whichever spec happened to run first. Probe it here so that
# failure mode has a name.
for schema in case caseType statusType; do
	OBJ_CODE="$(curl -sS -o /dev/null -w '%{http_code}' \
		-u "${USER_NAME}:${USER_PASS}" -H 'OCS-APIRequest: true' \
		"${BASE}/index.php/apps/openregister/api/objects/dossiq/${schema}?_limit=1" || echo 000)"
	echo "[ci-seed] objects/dossiq/${schema} probe -> ${OBJ_CODE}"
	if [ "$OBJ_CODE" -ge 400 ] 2>/dev/null; then
		echo "::error::The dossiq ${schema} collection is not readable (HTTP ${OBJ_CODE})."
		echo "::error::tests/e2e/helpers/fixtures.ts asserts res.ok() on this URL; every seeding spec would fail here."
		exit 1
	fi
done

echo "[ci-seed] Dossiq register + schemas provisioned."

# ── 2b. Project the workflow definitions onto flows ─────────────────────
# `changed-surfaces.spec.ts` asserts the PROJECTION: that every workflow
# definition has a flow, and that every one of them arrived DISABLED. Nothing
# in the import creates those flows, so without this the spec fails with
# "no projected flow found" — which reads as a broken projection when in fact
# the migration simply never ran.
#
# It has to come AFTER section 2: the migration reads the workflow definitions
# the register import just created, so on an empty register it would succeed
# having projected nothing, and the spec would still fail.
#
# The command is idempotent by design, and it deliberately creates the flows
# DISABLED — the definitions still drive cases, and an enabled projection would
# move every case a second time on each status change. That invariant is what
# the spec checks, so seeding must not enable them.
if ! php occ dossiq:workflows:migrate-to-flows --user="${USER_NAME}"; then
	echo "::error::dossiq:workflows:migrate-to-flows failed. changed-surfaces.spec.ts asserts the projected flows exist, so it will fail naming the missing projection rather than this step."
	exit 1
fi
echo "[ci-seed] workflow definitions projected onto flows (disabled)."

# ── 2b-bis. The suite runs against the FULL structure ───────────────────────
# dossiq ships two structures from one manifest (simple-structure-profile).
# `simple` is the default: nine menu entries. Most specs here were written
# against the full menu and reach pages through it (the My work group, the
# footer, the settings entries), so the CI instance is put on `full`, the same
# switch an administrator has. `simple-structure-menu.spec.ts` turns the
# setting to `simple` for its own run and puts back what it found.
#
# Only here, never in global-setup: this script runs on a throwaway CI
# instance, and global-setup also runs against a shared instance people use.
if ! php occ config:app:set dossiq menu_structure --value=full; then
	echo "::error::could not set dossiq menu_structure=full. The suite would run against the simple menu and every spec that walks the full navigation would fail naming a missing entry rather than this step."
	exit 1
fi
echo "[ci-seed] menu_structure=full (the suite's baseline; the simple menu has its own spec)."

# ── 2b'. A sender address for mail that leaves through Nextcloud ────────────
#
# A request for information, a term notice and every other letter dossiq sends
# through Nextcloud's mailer is refused before it leaves when no sender address
# is set ("No sender address is set for mail that leaves through Nextcloud's
# mailer"), and the action answers 503 aanvullingsverzoek-not-sent. A fresh CI
# instance has none, so every spec that sends a letter would fail on the
# instance's mail settings rather than on dossiq. An address an administrator
# set is kept. A missing key reads as the empty default instead of an error, so
# nothing here has to discard occ's output.
if [ -z "$(php occ config:app:get dossiq email_from_address --default-value='')" ]; then
	if ! php occ config:app:set dossiq email_from_address --value="${DOSSIQ_E2E_SENDER:-noreply@example.org}"; then
		echo "::error::could not set dossiq email_from_address. Every spec that sends a letter (handler-asks-for-missing-information, the Woo pause specs) would answer 503 aanvullingsverzoek-not-sent."
		exit 1
	fi
fi
echo "[ci-seed] email_from_address=$(php occ config:app:get dossiq email_from_address)"

# ── 2c. A user who is NOT an admin ───────────────────────────────────────────
# `integrations-page.spec.ts` asserts that the Integrations entry and its rows
# are invisible to an ordinary user. Asserted from the admin session that is
# not a test at all: the admin sees everything, so the spec would pass on an
# app with no permission checks whatsoever. The suite therefore needs a second,
# unprivileged account, and it has to exist before the spec runs rather than be
# created by it — a spec that provisions its own user cannot tell "the guard
# works" from "the user was never created".
#
# Idempotent: `user:add` on an existing uid exits non-zero, and that is not a
# seeding failure, so the exit status is read and reported rather than trusted.
if OC_PASS="${E2E_USER_PASS:-e2e-user-pass}" php occ user:add \
	--password-from-env \
	--display-name="E2E Ordinary User" \
	"${E2E_USER_NAME:-e2euser}" >/dev/null 2>&1; then
	echo "[ci-seed] created the non-admin user ${E2E_USER_NAME:-e2euser}."
else
	echo "[ci-seed] non-admin user ${E2E_USER_NAME:-e2euser} already exists (or could not be created); continuing."
fi

# The account has to be ordinary, and "already exists" above does not say so.
# On a reused instance the uid may have been left in the admin group by an
# earlier run or by hand, and then the whole point of the account is gone: the
# permission spec would assert that an admin cannot see an admin page and fail
# for a reason that has nothing to do with the guard it is testing. Reported
# rather than repaired, because a test account that quietly acquired admin is
# something to look at, not something to paper over.
#
# Two failure modes, kept apart on purpose. `occ` not answering at all and the
# account turning out to be an admin want different fixes, and `set -o pipefail`
# would otherwise report the first as the second. Nothing here is sent to
# /dev/null: an occ error that reaches CI as silence is the failure mode
# CiSeedScriptTest::testNoOccInvocationDiscardsItsOutput exists to prevent.
if ! e2e_user_json=$(php occ user:info "${E2E_USER_NAME:-e2euser}" --output=json); then
	echo "::error::occ user:info could not read ${E2E_USER_NAME:-e2euser}, so the account integrations-page.spec.ts needs cannot be confirmed ordinary. The occ error is above."
	exit 1
fi
if ! printf '%s' "$e2e_user_json" \
	| php -r 'exit(in_array("admin", json_decode(stream_get_contents(STDIN), true)["groups"] ?? [], true) ? 1 : 0);'; then
	echo "::error::${E2E_USER_NAME:-e2euser} is in the admin group. integrations-page.spec.ts asserts that an ORDINARY account cannot reach the Integrations page, and against an admin that assertion cannot pass. Remove it: occ group:removeuser admin ${E2E_USER_NAME:-e2euser}"
	exit 1
fi
echo "[ci-seed] ${E2E_USER_NAME:-e2euser} holds no admin group membership."

# Queued dossiq jobs (the acknowledgement of receipt among them) run as the
# background service account and requeue themselves, writing nothing, while
# none is set. woo-requester-notices.spec.ts waits on such a job.
# The group comes with the register import; a missing group fails the adduser
# below, loudly.
BG_USER="${DOSSIQ_BG_USER:-dossiq-bg}"
if ! php occ user:info "${BG_USER}"; then
	OC_PASS="${DOSSIQ_BG_PASS:-dossiq-bg-pass-e2e}" php occ user:add --password-from-env \
		--display-name="Dossiq background" "${BG_USER}"
fi
if ! php occ group:adduser dossiq-background-service "${BG_USER}" \
	|| ! php occ config:app:set dossiq background_service_account --value="${BG_USER}"; then
	echo "::error::could not set ${BG_USER} as dossiq's background service account. Every queued dossiq job would requeue without running."
	exit 1
fi
echo "[ci-seed] ${BG_USER} is dossiq's background service account."

# ── 2e. A reader: an organisation member with no admin rights ───────────────
# `e2euser` above has no organisation, so multitenancy hides every case type
# from it: a spec asserting "a reader may read but not edit a case type" would
# see an empty list and pass for the wrong reason (cov-pw-d2, 12 Dec). This
# account joins the admin's active organisation, so it sees the case types and
# still holds no admin group. helpers/principals.ts#readerContext signs in as it.
#
# Tolerant on purpose: only the reader specs need it, so a failure here is a
# ::warning naming the step, never a seed abort for the whole suite.
READER_NAME="${E2E_READER_NAME:-e2ereader}"
READER_PASS="${E2E_READER_PASS:-e2e-reader-pass}"
if OC_PASS="${READER_PASS}" php occ user:add --password-from-env \
	--display-name="E2E Reader" "${READER_NAME}"; then
	echo "[ci-seed] created the reader ${READER_NAME}."
else
	echo "[ci-seed] reader ${READER_NAME} already exists (or could not be created); continuing."
fi
READER_ORG="$(curl -sS -u "${USER_NAME}:${USER_PASS}" -H 'OCS-APIRequest: true' \
	"${BASE}/index.php/apps/openregister/api/organisations/active" \
	| php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["activeOrganisation"]["uuid"] ?? "";' || true)"
if [ -z "${READER_ORG}" ]; then
	echo "::warning::the admin has no active organisation, so ${READER_NAME} joins none and the reader specs will see no case types."
else
	JOIN_CODE="$(curl -sS -o /dev/null -w '%{http_code}' -u "${USER_NAME}:${USER_PASS}" \
		-H 'OCS-APIRequest: true' -H 'Content-Type: application/json' -X POST \
		--data "{\"userId\":\"${READER_NAME}\"}" \
		"${BASE}/index.php/apps/openregister/api/organisations/${READER_ORG}/join" || echo 000)"
	ACTIVE_CODE="$(curl -sS -o /dev/null -w '%{http_code}' -u "${READER_NAME}:${READER_PASS}" \
		-H 'OCS-APIRequest: true' -X POST \
		"${BASE}/index.php/apps/openregister/api/organisations/${READER_ORG}/set-active" || echo 000)"
	echo "[ci-seed] ${READER_NAME} joins organisation ${READER_ORG} -> HTTP ${JOIN_CODE}, set-active -> HTTP ${ACTIVE_CODE}"
	if [ "${ACTIVE_CODE}" != "200" ]; then
		echo "::warning::${READER_NAME} could not make ${READER_ORG} its active organisation; the reader specs will see no case types."
	fi
fi

# ── 3. Warm the SPA so the first spec doesn't pay the cold start ─────────────
# The shared workflow serves Nextcloud with `php -S 0.0.0.0:8080`. It sets
# PHP_CLI_SERVER_WORKERS=8, but the first hit still pays a cold opcache and the
# first parse of a multi-megabyte webpack bundle, and that cost lands entirely
# on whichever spec happens to run first. Warming it here puts that cost in the
# environment-preparation step where it belongs, rather than inside an assertion
# timeout that would then have to keep drifting upward.
#
# Failures are ignored on purpose: this is a warm-up, not a gate. The real
# checks are above and below.
for path in \
	"/index.php/apps/dossiq/" \
	"/index.php/apps/dossiq/api/settings" \
	"/index.php/apps/dossiq/api/manifest" \
	"/index.php/settings/admin/dossiq" \
	"/index.php/apps/openregister/api/registers?_limit=2000"
do
	code="$(curl -sS -o /dev/null -w '%{http_code}' -u "${USER_NAME}:${USER_PASS}" \
		-H 'OCS-APIRequest: true' "${BASE}${path}" || echo 000)"
	echo "[ci-seed] warm ${path} -> ${code}"
done

# Pull the main webpack bundle once so it is in the page cache.
#
# Do NOT hardcode the URL. Nextcloud serves an app's assets from whichever apps
# directory it was installed into — `/apps/dossiq/js/…` on the CI runner,
# `/custom_apps/dossiq/js/…` in the docker dev images — and asking for the
# wrong one does not 404. It returns **HTTP 200 with `text/html`**: the NC error
# page, served through index.php. A status-code check therefore reports success
# while fetching a 40 KB HTML page instead of a multi-MB bundle, so the warm-up
# silently warms nothing.
#
# Read the real src out of the rendered app page instead, and verify the
# response is actually JavaScript.
APP_HTML="$(mktemp)"
curl -sS -u "${USER_NAME}:${USER_PASS}" -H 'OCS-APIRequest: true' \
	"${BASE}/index.php/apps/dossiq/" -o "$APP_HTML" || true

# `|| true` is load-bearing: grep exits 1 when it matches nothing, and under
# `set -euo pipefail` that aborts the script right here — so the case the gate
# below exists to explain (no bundle) would die with a bare non-zero exit and
# none of the diagnosis. Let it fall through to the gate instead.
BUNDLE_SRC="$(grep -oE 'src="[^"]*dossiq-main[^"]*"' "$APP_HTML" \
	| head -1 | sed 's/^src="//; s/"$//' || true)"

if [ -n "$BUNDLE_SRC" ]; then
	BUNDLE_INFO="$(curl -sS -o /dev/null \
		-w '%{http_code} %{content_type} %{size_download}' \
		-u "${USER_NAME}:${USER_PASS}" "${BASE}${BUNDLE_SRC}" || echo '000 - 0')"
	echo "[ci-seed] warm bundle ${BUNDLE_SRC} -> ${BUNDLE_INFO}"
else
	echo "[ci-seed] could not locate the bundle src in the rendered app page."
	BUNDLE_INFO=""
fi

# On CI this is a GATE, not a warm-up.
#
# The single most likely way this job "succeeds" dishonestly is by passing
# without ever loading the app — and the environment hides it well: when the
# bundle is absent, Nextcloud does not 404. It serves its HTML error page with
# **HTTP 200 and Content-Type text/html**, so `npm run build` producing nothing
# looks, to every status-code check in the pipeline, exactly like success.
#
# Note that this gate reads the SERVED response, not the file on disk, and it is
# placed at the very end so that a run which reaches the specs has provably been
# able to fetch real JavaScript for the SPA. `global-setup.ts#ensureBundleBuilt`
# only does an `fs.existsSync()` and would happily accept a zero-byte file, so
# this is the check that actually has teeth.
if [ "${GITHUB_ACTIONS:-}" = "true" ] || [ "${CI:-}" = "true" ]; then
	BUNDLE_BYTES="$(printf '%s\n' "$BUNDLE_INFO" | awk '{print $3}')"
	case "$BUNDLE_INFO" in
		*javascript*)
			if [ "${BUNDLE_BYTES:-0}" -lt 10000 ] 2>/dev/null; then
				echo "::error::The Dossiq frontend bundle served as JavaScript but is only ${BUNDLE_BYTES} bytes."
				echo "::error::A truncated or empty bundle mounts no Vue app; every UI spec would fail on a selector timeout."
				exit 1
			fi
			echo "[ci-seed] bundle verified as JavaScript (${BUNDLE_BYTES} bytes)."
			;;
		*)
			echo "::error::The Dossiq frontend bundle did not serve as JavaScript (got: ${BUNDLE_INFO:-<not found>})."
			echo "::error::The SPA cannot mount, so every UI spec would fail on a selector timeout with a misleading cause."
			echo "::error::Check the 'Build app frontend' step — a missing bundle returns HTTP 200 text/html, not 404."
			exit 1
			;;
	esac
fi

# ── Settle the demo-data decision ────────────────────────────────────────────
# 🔴 OR THE SETUP WIZARD MASKS EVERY CLICK. ADR-111 added an OPTIONAL
# `demo-data` step, and CnAppRoot opens the non-gating wizard as a full modal
# mask while ANY optional step that is not info/summary is reported not-done —
# in every fresh browser context, so once per spec.
#
# Measured on shillinq's development at 38931fc65: 58 specs failed, every one a
# 60s timeout whose call log reads "locator resolved to <button ...> -
# attempting click action". The element was found; the click never landed.
#
# SKIPPED, not installed: recording the decision is what closes the wizard.
# Installing would push the app's whole demo dataset into every list the suite
# asserts on. `demo-data-setup-step.spec.ts` exercises the install deliberately.
#
# Tolerant on purpose: an app whose wizard has no demo-data step answers 400
# here, and that is not a seeding failure.
DEMO_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 300 \
	-u "${USER_NAME}:${USER_PASS}" -X POST \
	-H 'Content-Type: application/json' -H 'OCS-APIRequest: true' --data '{}' \
	"${BASE}/index.php/apps/dossiq/api/setup/action/skip-demo-data" || echo 000)"
echo "[ci-seed] POST setup/action/skip-demo-data -> HTTP ${DEMO_CODE}"
if [ "$DEMO_CODE" != "200" ]; then
	echo "::warning::skip-demo-data returned HTTP ${DEMO_CODE}; if this app declares a demo-data step, the setup wizard will cover the SPA in every spec."
fi

# NOTHING RUNS HERE, AND THAT IS THE FIX (dossiq#1556 vs #1557).
#
# Two PRs landed the same projection step within minutes of each other. #1557
# put it in section 2b above, where it belongs: it names `--user`, which the
# command REQUIRES ("--user is required: a flow needs an owner and an
# organisation"), and it `exit 1`s on failure. #1556 appended a second copy
# here that named no --user and sent both streams to /dev/null, so the command
# returned INVALID on every single run and the script reported it as a
# `::warning` nobody reads. It projected nothing, ever.
#
# CI stayed green because the flows arrived incidentally from whatever else had
# touched the instance first -- the block's own comment admitted as much. Proven
# on a rig: with `--user admin` the command creates 4 correctly-disabled
# projected flows and `changed-surfaces.spec.ts` passes 7/7.
#
# So the duplicate is gone rather than repaired. One invocation, in the section
# whose ordering comment explains why it must follow the register import, and it
# fails the seed loudly instead of quietly degrading the suite's preconditions.

echo "[ci-seed] done."
