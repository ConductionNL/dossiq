# The employee pseudonym in a complaint threshold alert is keyed with the instance secret

## Why

The employee complaint threshold alert names the employee by a pseudonym, `M-` and six hex characters of a hash of the lowercased reference. That hash was a plain SHA-256, so anyone with the list of user ids could recompute every pseudonym and see which employee an alert is about, while the scenario says the reference is anonymised in the notification. Found in review of ConductionNL/dossiq#10335; story ConductionNL/dossiq#10387.

## What changes

- The pseudonym and the key the alerted counts are kept under are an HMAC-SHA256 of the lowercased reference, keyed with the instance secret: Nextcloud's system value `secret`, so no new setting is needed. The daily job reads the secret and passes it to the alert.
- The same employee keeps the same pseudonym from one daily run to the next, as long as the instance secret does not change.
- Counts stored in `complaint_employee_alerted` under the old plain hash are read once as the employee's and written back under the keyed hash, so nobody is alerted twice for the same count.

## Impact

- Changed: `Service/Complaint/EmployeeComplaintCounts` (`keyOf`, `legacyKeyOf`, `pseudonymOf` and `signals` take the secret), `Service/Complaint/EmployeeComplaintAlert` (`run` takes the secret, reads old keys once), `BackgroundJob/EmployeeComplaintAlertJob` (reads the system value `secret`).
- No schema, route or setting changes.
