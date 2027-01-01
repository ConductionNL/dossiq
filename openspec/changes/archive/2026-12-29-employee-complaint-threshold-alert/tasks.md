# Tasks

- [x] 1 `EmployeeComplaintCounts`: per-employee counts over the trailing six months, threshold 3, pseudonym, categories and period. Verify: `EmployeeComplaintCountsTest`.
- [x] 2 `EmployeeComplaintAlert`: read the complaint cases past the read rules, tell every audience member once per signal, alert again only on a rising count. Verify: `EmployeeComplaintAlertTest`.
- [x] 3 `EmployeeComplaintAlertJob`, daily, registered in `appinfo/info.xml`.
- [x] 4 Notifier subject `employee_complaint_threshold`, its text key and its admin label (en, nl).
- [x] 5 Carry the legacy complaint's `involvedEmployee` into the case's `betrokkenMedewerker` in the complaint-to-case mapping (register change, version bump).
- [x] 6 Live: three complaint cases about one employee, run cron, the hr coordinator sees the alert by pseudonym and a complaint handler sees none. Verify: `tests/integration/employee-complaint-alert.sh` (run on Nextcloud 35 with OpenRegister and dossiq, 29 Dec 2026: 6 of 6 checks pass).
