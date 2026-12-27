# The employee complaint threshold alert is sent

## Why

complaint-management's scenario "Employee complaint threshold alert" says that three complaints about one employee in six months alert the hr coordinator and the department head, by pseudonym, and never the complaint handlers. Only the audience existed (`EmployeeAlertAudience`, groups in `complaint_employee_alert_groups`); nothing counted or sent, so no alert ever reached anyone.

## What changes

- A complaint case names the employee it concerns in its case property `betrokkenMedewerker` (the field the portal's klacht form names).
- A daily background job (`EmployeeComplaintAlertJob`) reads the complaint cases (case type `klacht-behandeling`) received in the last six months and counts them per employee (case-insensitive).
- Every employee with three or more gets one notification per audience member: a pseudonym (`M-` and six hex characters of a hash of the reference), the count, the categories and the first and last receipt day. The employee's own reference is in no notification.
- An employee is alerted again only when their count rises above the count of the last alert (app config `complaint_employee_alerted`, keyed by a hash), so the daily run does not repeat itself.
- The notification text is a Notifier subject (`employee_complaint_threshold`) an administrator can reword like every other subject.

## Impact

- New: `Service/Complaint/EmployeeComplaintCounts` (pure), `Service/Complaint/EmployeeComplaintAlert`, `BackgroundJob/EmployeeComplaintAlertJob`.
- Changed: `Notifier` (one subject), `ConfigKeys::NOTIFICATION_TEXT_KEYS`, the admin notification texts list, `appinfo/info.xml` (the job).
- Not in this change: carrying the legacy complaint's `involvedEmployee` into the case on upgrade (the complaint-to-case mapping in the register); a case written before this change carries no `betrokkenMedewerker` and is not counted.
