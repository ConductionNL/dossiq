#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# decision-templates-render-through-a-vendor task 2.5: a decision on a
# vendor:smartdocuments template, against integriq's mock-mode SmartDocuments
# source, ends with the vendor's document on the beschikking.
#
# Folder "6. ... compose" seeds the source, template, case type and case and
# composes the beschikking, which is pending on integriq's job (a vendor renders
# asynchronously). Then integriq's DocumentGenerationStatusJob (a 300 s
# TimedJob) is force-executed so the mock job settles, filinq files the document
# and announces it; folder "7. ... settled" reads the beschikking and tears down.
#
# Needs a live Nextcloud with OpenRegister, dossiq, filinq and integriq, and
# dossiq's background service account set (occ config:app:set dossiq
# background_service_account; tests/e2e/ci-seed.sh does it).
#
#   BASE_URL=http://localhost:8080 ADMIN_USER=admin ADMIN_PASS=admin \
#   OCC='docker exec -u www-data nextcloud php occ' \
#       tests/integration/vendor-decision.sh

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
COLLECTION="${SCRIPT_DIR}/dossiq.postman_collection.json"
BASE_URL="${BASE_URL:-http://localhost:8080}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin}"
OCC="${OCC:-php occ}"
STATUS_JOB='OCA\Integriq\BackgroundJob\DocumentGenerationStatusJob'

if command -v newman >/dev/null 2>&1; then
	NEWMAN=(newman)
else
	NEWMAN=(npx --yes newman)
fi

ENV_FILE="$(mktemp)"
trap 'rm -f -- "${ENV_FILE}"' EXIT
printf '{"values": []}\n' > "${ENV_FILE}"

run_folder() {
	"${NEWMAN[@]}" run "${COLLECTION}" --folder "$1" \
		--environment "${ENV_FILE}" --export-environment "${ENV_FILE}" \
		--env-var "baseUrl=${BASE_URL}" --env-var "adminUser=${ADMIN_USER}" --env-var "adminPass=${ADMIN_PASS}" \
		--ignore-redirects
}

run_folder '6. Decision through a document vendor: compose'

# shellcheck disable=SC2086 # OCC is a command line, split on purpose.
JOB_IDS="$(${OCC} background-job:list --class="${STATUS_JOB}" --output=json | php -r 'foreach (json_decode(stream_get_contents(STDIN), true) ?: [] as $j) { echo $j["id"], "\n"; }')"
if [ -z "${JOB_IDS}" ]; then
	echo "ERROR: integriq's DocumentGenerationStatusJob is not registered; is integriq enabled?" >&2
	exit 1
fi

for JOB_ID in ${JOB_IDS}; do
	# shellcheck disable=SC2086
	${OCC} background-job:execute "${JOB_ID}" --force-execute
done

run_folder '7. Decision through a document vendor: settled'
