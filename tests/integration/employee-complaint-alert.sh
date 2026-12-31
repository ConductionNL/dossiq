#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# employee-complaint-threshold-alert task 6, replayed on a live stack:
# three complaint cases about one employee within six months raise one alert
# to an HR coordinator, by pseudonym, and none to a complaint handler; a second
# cron run with no new complaint sends nothing.
#
# The script seeds two users (an hr-coordinators member and a complaint
# handler), three klacht-behandeling cases with the same betrokkenMedewerker,
# force-executes EmployeeComplaintAlertJob twice and reads both users'
# notifications through the OCS notifications API. It removes what it seeded
# and puts the job's alerted-counts memory back as it was.
#
# Needs a live Nextcloud with OpenRegister, dossiq (register imported, so the
# klacht-behandeling case type exists) and the notifications app.
#
#   BASE_URL=http://localhost:8080 ADMIN_USER=admin ADMIN_PASS=admin \
#   OCC='docker exec -u www-data nextcloud php occ' \
#       tests/integration/employee-complaint-alert.sh
#
# @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert

set -euo pipefail

BASE_URL="${BASE_URL:-http://localhost:8080}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin}"
OCC="${OCC:-php occ}"
JOB_CLASS='OCA\Dossiq\BackgroundJob\EmployeeComplaintAlertJob'
USER_PASS='Complaint-alert-replay-1'
COORDINATOR='ecalert-coordinator'
HANDLER='ecalert-handler'
HANDLER_GROUP='ecalert-complaint-handlers'
EMPLOYEE='ecalert.employee'
SUBJECT_TEXT='reached the complaint threshold'

occ() {
	# shellcheck disable=SC2086 # OCC is a command line, split on purpose.
	${OCC} "$@"
}

json() {
	php -r '$d = json_decode(stream_get_contents(STDIN), true); '"$1"
}

api() {
	curl -sf -u "${ADMIN_USER}:${ADMIN_PASS}" -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' "$@"
}

notifications_of() {
	curl -sf -u "$1:${USER_PASS}" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
		"${BASE_URL}/ocs/v2.php/apps/notifications/api/v2/notifications" \
		| json 'foreach ($d["ocs"]["data"] as $n) { if ($n["app"] === "dossiq" && $n["object_type"] === "employee_complaints") { echo json_encode([$n["subject"], $n["message"]]), "\n"; } }'
}

FAILURES=0
check() {
	if [ "$2" = "$3" ]; then
		echo "PASS: $1"
	else
		echo "FAIL: $1 (expected $3, got $2)" >&2
		FAILURES=$((FAILURES + 1))
	fi
}

REGISTER="$(occ config:app:get dossiq register)"
CASE_SCHEMA="$(occ config:app:get dossiq case_schema)"
CASE_TYPE_SCHEMA="$(occ config:app:get dossiq case_type_schema)"
OBJECTS="${BASE_URL}/index.php/apps/openregister/api/objects/${REGISTER}"
CASE_TYPE="$(api "${OBJECTS}/${CASE_TYPE_SCHEMA}?identifier=klacht-behandeling&_limit=1" | json 'echo $d["results"][0]["id"] ?? "";')"
if [ -z "${CASE_TYPE}" ]; then
	echo "ERROR: no klacht-behandeling case type; is dossiq's register imported?" >&2
	exit 1
fi

JOB_ID="$(occ background-job:list --class="${JOB_CLASS}" --output=json | json 'foreach ($d ?: [] as $j) { echo $j["id"], "\n"; }' | head -n 1)"
if [ -z "${JOB_ID}" ]; then
	echo "ERROR: EmployeeComplaintAlertJob is not registered; is dossiq enabled?" >&2
	exit 1
fi

ALERTED_BEFORE="$(occ config:app:get dossiq complaint_employee_alerted || true)"
CASES=()
cleanup() {
	for CASE in "${CASES[@]}"; do
		api -X DELETE "${OBJECTS}/${CASE_SCHEMA}/${CASE}" >/dev/null || true
	done
	occ user:delete "${COORDINATOR}" >/dev/null 2>&1 || true
	occ user:delete "${HANDLER}" >/dev/null 2>&1 || true
	occ group:delete "${HANDLER_GROUP}" >/dev/null 2>&1 || true
	if [ -n "${ALERTED_BEFORE}" ]; then
		occ config:app:set dossiq complaint_employee_alerted --value="${ALERTED_BEFORE}" >/dev/null
	else
		occ config:app:delete dossiq complaint_employee_alerted >/dev/null 2>&1 || true
	fi
}
trap cleanup EXIT

export OC_PASS="${USER_PASS}"
occ user:add --password-from-env "${COORDINATOR}" >/dev/null
occ user:add --password-from-env "${HANDLER}" >/dev/null
occ group:add hr-coordinators >/dev/null 2>&1 || true
occ group:add "${HANDLER_GROUP}" >/dev/null 2>&1 || true
occ group:adduser hr-coordinators "${COORDINATOR}"
occ group:adduser "${HANDLER_GROUP}" "${HANDLER}"

# Three complaints in the trailing six months, two categories.
for DAYS in 20 40 60; do
	CATEGORY='bejegening'
	[ "${DAYS}" = 40 ] && CATEGORY='communicatie'
	START="$(date -u -d "-${DAYS} days" +%F)"
	BODY="{\"title\":\"Complaint replay ${DAYS}\",\"caseType\":\"${CASE_TYPE}\",\"startDate\":\"${START}\",\"properties\":[{\"name\":\"betrokkenMedewerker\",\"value\":\"${EMPLOYEE}\"},{\"name\":\"klachtCategorie\",\"value\":\"${CATEGORY}\"}]}"
	CASES+=("$(api -X POST "${OBJECTS}/${CASE_SCHEMA}" -d "${BODY}" | json 'echo $d["id"] ?? $d["@self"]["id"];')")
done

occ background-job:execute --force-execute "${JOB_ID}" >/dev/null

# Scenario: the coordinator is told, by pseudonym, with categories and period.
COORDINATOR_ALERTS="$(notifications_of "${COORDINATOR}")"
echo "${COORDINATOR_ALERTS}"
check 'the coordinator gets one alert' "$(grep -c "${SUBJECT_TEXT}" <<< "${COORDINATOR_ALERTS}" || true)" 1
check 'the alert counts three complaints' "$(grep -c '3 complaints' <<< "${COORDINATOR_ALERTS}" || true)" 1
check 'the alert names both categories' "$(grep -c 'bejegening, communicatie' <<< "${COORDINATOR_ALERTS}" || true)" 1
check 'the alert does not name the employee' "$(grep -c "${EMPLOYEE}" <<< "${COORDINATOR_ALERTS}" || true)" 0

# Scenario: the handler is not told.
check 'the complaint handler gets no alert' "$(notifications_of "${HANDLER}" | grep -c "${SUBJECT_TEXT}" || true)" 0

# Scenario: no repeat without a rise.
occ background-job:execute --force-execute "${JOB_ID}" >/dev/null
check 'a second run without a new complaint sends nothing' "$(notifications_of "${COORDINATOR}" | grep -c "${SUBJECT_TEXT}" || true)" 1

if [ "${FAILURES}" -gt 0 ]; then
	echo "${FAILURES} check(s) failed" >&2
	exit 1
fi
echo 'All checks passed.'
