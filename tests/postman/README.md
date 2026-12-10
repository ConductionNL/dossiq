# tests/postman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/postman`) against a clean
Nextcloud 34 with openregister main. A collection here seeds what it needs itself
and passes on such an instance; nothing here may depend on demo data.

Other collections stay where they are, each with its `@newman exclude` reason:
the ZGW compliance suites in `data/`, the local live-pass suites in `tests/newman/`
and `tests/integration/`.

## dossiq-api-read.postman_collection.json

Every GET route in `appinfo/routes.php` that no other CI-run collection calls,
one folder per controller. Each route gets:

- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404, 400 or 403 "you may not read
  this case").
- an anonymous call that must be refused (401/403) and must not return data.
  The public routes (`/api/health`, `/api/openapi.json`, `/api/zgw/openapi`,
  `/api/subsidies/register/export`, `/api/public/...`) assert their anonymous
  answer instead.
- a non-admin call that must answer 403, where the route is admin-only.

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Basic auth with the login password costs a slow
password hash per request, an app password does not, which keeps the requests
inside the request budget (`tests/performance/budget.json`).

Every API route is called. `GET /api/appointments/timeslots` answered 500 without a JCC/Qmatic backend until 7 Dec 2026; it now answers a JSON 503, which the collection asserts.

The folder `downloads and Woo set items` covers the routes that do not answer
JSON: the AI audit CSV export and the Prometheus metrics (admin 200 with the
expected columns or gauge, non-admin 403, anonymous refused), the ZGW OpenAPI YAML
(public: the ZRC document anonymously, 404 for an unknown api), and a delivered
Woo set's item and item file (403 for a made-up case, as admin and non-admin;
anonymous refused).

POST, PUT, PATCH and DELETE routes: see the next section.

## dossiq-api-write-guards.postman_collection.json

Every POST, PUT, PATCH and DELETE route in `appinfo/routes.php` that no other
CI-run collection calls. It never calls a write that could succeed:

- an anonymous call with an empty JSON body that must be refused (401/403) and
  return no data; the public routes (`/api/public/...`) assert their 400/404 for
  an unknown token or an empty message;
- where the route takes an id: the admin call with a made-up id, asserting the
  error path (400, 403, 404, 409 or 422), and a non-admin call that must answer
  403 where the route is admin-only.

A write without an id is only called anonymously: an admin call with an empty
body could create something for real. Admin calls whose answer differed between
two runs on the same instance (a write that upserts the made-up id) are left out.

Answer 500 (or 503) to an admin call with a made-up id, measured on a clean
NC34 + PG16, 7 Dec 2026; each should be a 404 or 400. Their anonymous refusal is
covered; add the admin error path once fixed. Still open (10 Dec 2026):
`POST /api/email/{caseId}/send` (500 on a clean NC34 + PG16 with integriq and
decidiq). Re-measured on 10 Dec 2026 with decidiq installed, as CI does: a made-up
id answers 404 on `DELETE /api/consultations/{id}` and
`POST /api/consultations/{id}/extension`, and 403 (the case access guard) on
`POST /api/cases/{id}/advice-requests`, `/api/vth/...` and
`POST /api/cases/{id}/woo/decision`; the consultation routes are covered on a
seeded request in dossiq-api-flows part 36.

Fixed since, by code (a made-up id now answers 404; not yet re-measured live):
`DELETE /api/kcc/routing-rules/{id}` and `POST /api/cases/{id}/reroute` (#9279), `PUT /api/kcc/belplannen/{id}` (#9264), `PATCH /api/mandate/mandaten|rollen|toewijzingen/{id}`
(#9267), `PATCH /api/deadlines/definitions/{id}` (#9275), `DELETE /api/federation/shares/{shareId}` (#9292), `PATCH /api/beschikkingen/{id}` (#9291: OpenRegister's null for an unknown id was read as an empty beschikking and saved); `DELETE /api/mandate/rollen/{id}`,
`PUT /api/email-templates/{templateId}`, `POST /api/dso/samenwerking/{samenwerkId}/respond`
and `POST /api/substitutions/{id}/revoke` look the id up first and answer 404.

## dossiq-api-flows.postman_collection.json

Seeded success paths, where the two collections above only reach each route with
a made-up id. It seeds a case type and two cases through the OpenRegister objects
API, then on those real cases:

- goals: an empty list, a goal without a title (422), add a goal, list it, close
  it with an unknown state (422) or an unknown goal (422), close it as met and read
  the observation and closing date back;
- access purpose: a plain case type asks none, an unknown purpose is refused (422),
  a valid one is not recorded;
- relations: an unknown type and a self-relation (400), relate as a follow-up,
  the same relation twice (409), both sides listed (outgoing and incoming), remove
  it and both sides are empty again;
- findings: a case type with two verdicts, approval by the handler and a letter
  template is seeded with a case assigned to the admin. A plain case type offers
  no verdicts and refuses one (400); an unknown verdict or an empty motivation is
  refused (400); a founded verdict is recorded and listed; the letter waits for the
  approval (400); the handler approves once (a second approval is 400); the letter
  then answers 400 because the document generator (Filinq) is not installed;
- sessions: a case type with a hearing (applicant invitees, 7 days inspection
  floor, waivable, minutes required). An undeclared session, a date inside the
  floor, no invitees, a role it does not invite and invitees that are not a list
  are refused (400); the hearing is planned 30 days ahead, attendance is recorded
  (an empty or non-list entry set is 400, a session of another case 404), the
  hearing is closed with minutes (a missing summary is 400), and a second hearing
  is waived with a reason (an empty reason is 400); both are listed;
- checklist runs: an active checklist template with one required yes/no item is
  seeded. A new case has no runs; a run without `checklistId` is 400, an unknown
  template and a required item left open are 422; a conforming run (result
  `conform`, 0 failed items) and a failing one (`non_conform`, 1 failed item) are
  submitted and both listed;
- relation roles (links): a case type declaring a required `parent-case` role
  (relation type `bijdrage`) and two cases of it are seeded. The role is listed as
  missing; a link without a target, an undeclared role and a target that does not
  exist are refused (400); the parent is linked (twice answers the same parent),
  the role is then linked with nothing missing and shows as one outgoing `bijdrage`
  relation; unlinking makes the role missing again;
- intake judgements: a case type that ends intake with an admissibility judgement
  and a case of it assigned to the admin are seeded. A type without the judgement
  answers 409; an unknown verdict and a missing reason are 422; an admissible
  verdict is recorded with who and why on the case (which stays open); an
  inadmissible close without the result the type names is 422. A refusal without a
  reason, or on a type that names no destination, is 422;
- refusals that succeed: an organisation role (`organisatieRol` with a Nextcloud
  group) and a case type whose `refusalDestination` names it, plus a type whose
  destination no role answers to, each with a case assigned to the admin. The
  intake requirements say the first type can refuse and where to (a plain type
  cannot); the non-admin refusal is 403 and leaves nothing on the case; the
  handler's refusal is recorded with who, why, when and the destination, and the
  case goes to the role's group (`assignedGroup`); the unmatched destination is
  refused too and handed to no group. An inadmissible close that succeeds is not
  covered yet: on a type with the result and a lifecycle it still answers 500;
- scoring: a price-quality formula (`quality * 0.6 + (lowestPrice / price) * 40`),
  a tender case naming it in its `properties`, a supplier and three bids. A case
  without admissible bids names the formula and its input and says why it is
  empty; a bid cannot be created admissible (422); two bids are admitted, the
  third stays received and cannot be scored (422); a score without the input is
  422; the bid of 1000 scores 62, rescoring updates the same evaluation to 74, the
  bid of 800 scores 76; the sheet shows both totals and the matrix ranks the bid
  of 800 first, with three received and one unassessed. Non-admin reads and scores
  are 403, anonymous 401;
- handling: on an unassigned case the attention flag is raised (an empty reason is
  400, twice is 409 `already_raised`) and cleared (twice is 409 `not_raised`) with
  both acts in its history; the case is claimed (twice is 409 `already_yours`,
  stored as the assignee) and released (an unassigned release is 409
  `not_assigned`); an incident is recorded (no date is 400), assigned
  (`in-behandeling`), settled with an outcome (none is 400) and listed. Non-admin
  calls are 403 or 404 `case_not_found`, anonymous 401;
- lifecycle: a case type allowing suspension and one 28-day extension, with a case
  due 2027-01-26. A plain type refuses suspension (409); no reason is 400; resume
  of a running case is 409 `not_suspended`; suspend (twice is 409
  `already_suspended`), read back, resume; extend once (the answer's deadline is
  2027-02-23, the stored case has `statutoryExtension` P28D and plannedEndDate
  2027-02-23), a second extension is 409 `extension_limit_reached`. Non-admin
  calls are refused, anonymous 401;
- acts: on a handled case the act menu lists finish and abort and refuses archive
  with its reason; a hold needs a reason (422 `reason_required`) and a readable
  future wake date (422 `wake_date_required`, `wake_date_not_ahead`,
  `wake_date_unreadable`); releasing a running case is 409 `case_not_held`; hold
  until 2099-01-10 (stored as heldUntil and holdReason, shown by the act menu),
  release; record the description as knowingly left empty (shown by the act
  menu); promoting a non-draft is 409 `case_not_a_draft`; draft, promote (started
  today), promote twice is 409. Non-admin calls are 403, anonymous 401;
- handover: a handover needs a team and a reason (400 `handover-incomplete`) and
  a team that exists (422 `handover_team_unresolvable`); hand the case to the
  admin team (pending, audit trail `initiated`), an unknown handover is 422
  `handover_not_found`, a refusal needs a reason (400), the team refuses it
  (rejected, reason stored, then accept is 409 `handover_already_settled`); hand it
  over again and accept it (accepted by the admin, then refuse is 409); the stored
  transfers read back, and neither is outstanding for the team. Non-admin calls
  are 403 (`case-access-denied`, `not-in-the-team`), anonymous 401;
- merge: two fresh cases; merging a case into itself is 400 `same-case`, into a
  made-up case 403; merge the duplicate into the other (the operation names both
  cases, the reason and a pre-merge snapshot; the merged case's `mergedInto` is the
  survivor), merging it again is 409 `already-merged`, merging into the merged-away
  case is 409 `survivor-already-merged`. Non-admin 403, anonymous 401.
- KCC routing rules: three agents seeded through the objects API (a skilled one,
  one who spoke the customer last, one in the escalation team), teams and keyword
  carry a per-run suffix. Refusals: no name, an unknown condition type,
  conditions that are not a list (400); create, update and delete are admin-only
  (403) and refused anonymously (401). Rule A (keyword) and rule B (keyword at
  the counter, lower priority number) route a phone call to team A with the
  skilled agent ranked first and the known agent marked for continuity, and the
  counter question to team B, escalated to the escalation team because nobody in
  B is available. Moving B behind A, switching A off and deleting both rules each
  change the evaluation, read back.
- KCC contact moments and callbacks, as the admin agent on the seeded case:
  unknown channel, direction or outcome is 400; an inbound call (duration from
  its start and end) and an outbound mail to the same customer; read back, 404
  for a made-up moment, filtered on outcome and channel, the call's related
  moments are exactly the mail; resolved with a new end (duration recomputed).
  A callback without a phone number or with an unreadable time is 400; one is
  planned for the mail, listed as scheduled, cancelled (404 for a made-up one)
  and then listed as cancelled. Another agent neither sees, reads, updates nor
  cancels the admin's moments and callbacks (404 or 400 "not found"); anonymous
  401 everywhere.
- Call plans (belplannen): three specialists with a per-run skill seeded through
  the objects API (two available with queues of three and one, one in a call);
  the skill's availability lists exactly them, another skill none. A plan
  without a name is 400, creating or changing one is admin-only (403) and
  refused anonymously (401). A call on the plan's number for a passport goes to
  the specialist with the shortest queue (expected wait = queue x handling
  time); when that queue grows the other specialist takes it; when every queue
  is past the overflow threshold the call escalates to the plan's fallback role
  with the average wait. A number no plan answers, and the plan once switched
  off, are 400.
- First-response report (`/api/deadlines/reports/first-response`): five cases
  of a fresh case type carry a stored outcome (met; missed by 3 and by 6 days;
  pending; none), two of them for a per-run organisation. Per case type: one
  met, two missed, 4.5 days on average; per organisation and with both filters:
  one met, one missed, 3 days; a made-up type or an unknown organisation has no
  figures. Reporting audience only: non-admin 403, anonymous 401. The outcome is
  stored through the objects API because the act that writes it is a mail to the
  requester, which needs a mail backend.
- Open workload age (`/api/deadlines/reports/open-workload-age`): a fresh case
  type with a per-run open and final status (the open one is its initialStatus)
  and four cases started 10 and 4 days ago, in two days, and without a start
  date (the schema starts it today); a second type whose cases start final, with
  a case from 2020. The report counts four more open cases, one row for the open
  status (4 cases, 4 days on average, median 2, oldest 10), no row for a final
  status, rows oldest first. The non-admin reads only cases it may read (the
  seeded status is not in its figures); anonymous 401.

- Notices of default and the accruing amount (`/api/notices-of-default`,
  `/api/cases/{id}/notices-of-default`, `/api/accruing-amounts/{id}` with
  objection, reconsider, settle and payout): four cases of a fresh type, two
  with an exceeded statutory term, one with a term running into 2027, one with
  none. A notice without a channel, case or readable date is 400, on a case
  without a term 404, while the term runs 409 `term-running`. A valid notice
  starts an amount from two weeks after receipt (ceiling EUR 1442); a second
  notice on the term starts none. The notice reads back, the case lists both
  (newest first). The amount reads back, an objection freezes it, a
  reconsideration without or below zero is 400, reconsidered to EUR 300 it is
  definitive; a payout to an invalid IBAN is 400, the payout of EUR 300 is
  prepared under Awb 4:17. The second amount is settled by the decision and has
  nothing to pay (400). Non-admin 403/404, anonymous 401/403 throughout.
  Not asserted (open findings): reconsider without a lodged objection succeeds,
  settle overwrites a reconsidered definitive amount with 0, an objection on a
  settled amount reopens it.
- A request for information (`/api/cases/{id}/information-request`, its
  `/received`, `/api/cases/{id}/aanvullingsverzoeken`, `/api/cases/{id}/terms`
  and `/terms/citizen`): a case of a fresh type that allows a suspension, with a
  56-day statutory term and a requester who is a person with a BSN, and a case
  without a term. The terms and the citizen view show one running term; a
  request that names nothing, or on a case without a running term, is 422; an
  answer while nothing is asked is 409. The ask sends the letter, suspends the
  term and records the request in one act; a second ask while it is open is
  409. The list shows one open request, the term is paused and ends 14 days
  later. A partial answer keeps the request open; the full answer closes it,
  resumes the term to its old end and a second answer is 409. The term history
  reads start, pause, information-requested, hervat, information-received.
  Non-admin 403 (its request list is empty), anonymous 401.
  The letter needs a channel that succeeds on a clean instance: the part sets
  dossiq's `berichtenbox_adapter` to `mock` through the provisioning API (with
  the account password, which that API asks to confirm) so the letter goes as
  simulated digital post, and removes the setting again in cleanup. Without it
  the ask answers 503 `aanvullingsverzoek-not-sent` (no adapter, and no mail
  sender address in CI).
- Sub-cases (`/api/deelzaken`: validate, create, `{id}/children`, `{id}/parent`,
  counts, `{id}/unlink`): a parent type whose `subCaseTypes` holds one child
  type, and a type it does not allow. A check without a child type is 400, a
  type the parent does not allow 409 `case_type_not_allowed`, a parent that does
  not exist 403. The sub-case is made, listed, counted (a made-up id counts 0)
  and reads its parent; a sub-case cannot take a sub-case of its own (409
  `grandparenting_forbidden`). Unlinking detaches it (1 of 1, complete), after
  which the parent lists none and the child has no parent; a second unlink does
  nothing. Non-admin 403 (its counts are 0), anonymous 401. Not asserted: a
  create without `object` answers 409 `create_failed`, not 400.
- Advice requests (`/api/consultations`: create, `case/{caseId}`, `{id}`,
  `{id}/status`, `{id}/extension`, `{id}/extension/approve`, `{id}/external-link`,
  `{id}/advice`, `{id}/response`, delete, `due-soon`, `overdue`, `bottlenecks`,
  `board`, `inbox`): three requests to a per-run advisory body on a fresh case,
  one due in two days, one ten days late and one without a deadline (it gets the
  default term). A request without a body, a question or a case is 400; an
  unknown status, a skipped step (`open -> in_handling`), a deadline that is not
  `Y-m-d` and an unknown kind of advice are 400 with their message. The first
  request is received, asks for more time, is granted a new deadline, gets an
  external link for the body (a live case share, revoked in cleanup), has nothing
  to collect yet, is answered positive with terms (stored with the advice date),
  cannot be withdrawn once answered, is closed and then takes no answer. The
  request without a deadline is withdrawn, does not move again, and is deleted
  (gone afterwards, a second delete 404). Due soon and overdue each hold the right
  request; the bottleneck report counts the body as three requests, one late,
  flagged above the 20% threshold; the coordinator's board shows it with one
  answer on time. Non-admin: 403 on create (it was a 500 page until this part:
  OpenRegister's refusal of the schema now answers 403), 404 on every request,
  none listed on the case, in the reports or the inbox, 403 on the bottleneck
  report; anonymous 401. Needs decidiq: each request raises an advice Decision
  there. Not asserted: every request is numbered `ADV-<year>-0001`, and an
  assignee named on a request cannot read it (404).
- Beschikkingen (`/api/beschikkingen`: compose, `{id}`, change, `akkoord`,
  `onderteken`, `verzend`, `audit-pakket`, `successor`): a case type whose
  beschikking needs no mandate act (`decisionDocuments.beschikking.authorityRequired`
  false) and a case of a person with a BSN. Compose without a case is 400; a
  numbered draft is composed, read back and changed (the number and the status
  in the body are ignored, the draft version goes up). A draft cannot be sent or
  signed (409), signing needs a provider (400), a correction must be an
  amendment or a withdrawal (422) and a draft takes none (409); a beschikking on
  the plain flows type cannot be approved (409 `decision-authority-undeclared`).
  The draft is approved (once), signing answers filinq's 503 (CI does not install
  filinq), and the collection writes the signed state through the OpenRegister
  objects API in filinq's place. Signed, it cannot be changed (409) or deleted
  (409); its audit packet is a zip; it is sent as digital post through the
  simulating Berichtenbox adapter (set for the part, removed in cleanup) with an
  objection term of six weeks, and not sent twice. A wijzigingsbeschikking gets
  its own number and supersedes it; the original points at it and takes no
  second correction (409 `already-superseded`). Non-admin: 403 on compose (it
  was a 500 until this part: OpenRegister's refusal now answers as such), 404 on
  every beschikking; anonymous 401. The signed beschikking stays; the drafts
  are deleted.
- Advice asked from a case (`/api/cases/{id}/advice-requests` and the old
  `/api/vth/cases/{id}/advice-requests`, `/api/advice/{id}/transition` and
  `/remind`): a request without an advisor is 400 `advisor is required` (it was
  a 500 that left a half-made request on the case until this part: it is now
  refused before anything is stored, and the case still lists none), a deadline
  that is not a date 400. An internal and an external advisor are asked (the
  status and requester in the body are ignored), a third through the old
  address; both addresses list the three. A transition needs a known target
  (400), a made-up request is "not accessible" (400 on a move, 403 on a
  reminder); the external advisor is reminded; the internal advice is received
  with its text and does not go back to requested. Non-admin 403 (or "not
  accessible"), anonymous 401. The requests are deleted in cleanup. Each request
  raises an advice Decision in decidiq.
- Next status (`/api/cases/{id}/next-status`): a type with three status types
  created out of order, the last named per language, and cases started at the
  first, the second and the last through the type's `initialStatus`: the next
  is the second (number 2), then the last in the reader's language (number 3),
  then nothing; a type without statuses has no next. A made-up case and a
  non-admin outsider get 404, anonymous 401.
- Collecting the documents of a Woo request (`/api/cases/{id}/woo/plan` GET and
  PUT, `/collection`, `/documents/{documentRef}/exclude`, `/sources`,
  `/sources/search`, `/sources/add`, `/collection/queries` GET and POST,
  `/collection/queries/{queryId}/rerun`): a fresh case with two documents linked
  through `zaakinformatieobject` rows. Before a plan, a source search is 409
  `no_search_plan`. The plan is refused for each missing part (custodians, a
  known system, a period that runs forwards, terms) and for a template that does
  not exist, then recorded (an unknown system is dropped) and read back. The
  collection counts both documents; one is set aside as a duplicate with a note
  (an unknown reason 400, a document not on the case 404, a second time 409)
  and the collection counts it. A platform source is searched through the
  Nextcloud search (400), a search needs terms (400), SharePoint through integriq
  answers `not-linked` on a clean instance; adding needs a pick (400). A query on
  an unknown source is refused, a files query stored, listed with the SharePoint
  one and rerun (no rows); a query not on the case is 404. Non-admin 403,
  anonymous 401. The rows are deleted in cleanup.
- Assessing and deciding a Woo request (`/api/cases/{id}/woo/assessment`,
  `/extend-deadline`, `/decision`, `/publish`, `/withdraw`): a per-run type that
  allows one extension, a statutory term of 28 days (Woo 4.4) and a fresh case
  with two documents. An empty assessment counts both outstanding and a
  decision is refused while they are; an assessment without a classification,
  an unknown one, partly public without a refusal ground and a ground not on the
  settled list are refused per document (422). The first document is assessed
  public, the second partly public on 5.1.2.e. The term needs a reason to be
  extended (422), is extended once from 28 to 42 days, and takes no second
  extension (409); a case without a running term is 409. A letter that is not a
  document of the case is refused; the decision is assembled with the summary
  per classification and the ground cited. Publishing needs OpenCatalogi, which
  CI does not install (503, with the `Deprecation` and `X-Dossiq-Successor`
  headers); a non-handler is refused (403 `not-the-handler`); withdrawing a
  publication that never happened is 422 `not-at-this-step`. Non-admin 403,
  anonymous 401. Assessments, the term, its definition and the document links
  are deleted in cleanup.
- Reviewing the documents of a Woo request (`/api/cases/{id}/review/...`:
  `summary`, `verdicts`, `documents/{documentRef}/relevance`, `pages-seen`,
  `batches` GET and POST, `triage/rules` GET, POST, PUT, DELETE, `triage/apply`,
  `stopping-rule`, `recall`, `recall/samples`, `recall/samples/{sampleId}/judgements`):
  a fresh case with two documents. The stopping rule is refused out of range
  and declared before review; once a document is marked it is locked (409) and
  cannot be removed (422, so it stays with the case). A mark needs a known
  relevance (422); the first document is set out of scope with its pages seen,
  the second goes into a named batch (a batch needs a name, a document in an
  open batch cannot go into another: 409 naming the batch). A triage rule is
  refused without a name, with an unknown condition, without conditions and
  without an effect, made, refused under the same name (409), renamed and
  switched off, applied (nothing marked), deleted (404 afterwards). With the
  second document in scope, a recall sample of size 1 draws the one document
  set aside (size 0 is 422); a document outside the sample (422) and a judgement
  without a verdict (422; it was recorded as out of scope until this part) are
  refused; the judgement estimates the recall and closes the sample (409).
  Non-admin 403 `no-case-access`, anonymous 401. Rows other than the stopping
  rule are deleted in cleanup.
- The admin settings (part 45: `/api/settings/background-service-account` PUT,
  `/api/settings/widget-audience` PUT, `/api/settings/notice-texts/{key}` PUT,
  `/preview` and `/restore`, `/api/settings/email` PUT,
  `/api/settings/email-case-matching` and `/instance` PUT). A fresh account is
  made and assigned to the background jobs (an empty or unknown user id is 400;
  assigning twice changes nothing; it joins `dossiq-background-service`); it is
  deleted in cleanup and then reads back as not usable. Two widget audiences are
  limited (a text list and a list, trimmed, an unknown widget ignored) and given
  back as remembered. A resident notice is refused for an unknown key, an empty
  subject or text and a placeholder it does not fill; the receipt is changed,
  read back, previewed (with a case number and with the example number), and
  restored to its standard text. The mail intake settings and the instance
  email-to-case matching are saved, read back (the blocklist without spaces; a
  pattern that does not compile or has no capture group is 400) and given back
  as remembered; a user cannot switch matching on without a Mail account (400)
  or with someone else's (403). Non-admin 403 on every admin setting (a
  non-admin keeps their own matching off: 200), anonymous 401.
- Ending a case (part 46: `/api/case/{caseId}/finish`, `/abort`, `/reopen`,
  `/delete`). A case type with an open status and two final ones, whose cases
  start open. Before the type has a status lifecycle (a `workflowTemplate`),
  finishing is refused (409 `lifecycle_off_edge_refused`) and the case is left
  open with no end date or ending (until this part it answered 500 and left
  both behind). With the lifecycle: the act menu offers finish and abort; a
  finish needs a reason (422); a case that is not closed cannot be reopened
  (409 `case_not_closed`); finish (the final status, today's end date, the
  journalled reason, the `X-Dossiq-Successor` header), reopen (a reason is
  needed, back on the open status without end date; twice is 409), abort (no
  besluit in the journal). A case is never deleted by hand (403
  `cases_are_archival`). Non-admin 403 or 404, anonymous 401. The lifecycle is
  deleted in cleanup.
- Status moves (part 47: `/api/case/{caseId}/available-transitions`,
  `/transition`, `/transition-freeform`, `/transition-history`). A type with
  three statuses, a result type and a two-edge lifecycle: the open case offers
  only the start; a move needs a transition (400), an unknown one is 404, one
  from another status 409 `transition-from-status-mismatch`; start (the record
  carries label, comment and actor), the closing move offered with the type's
  result; closing without a result 422 `result-type-required`, with another
  type's result 422 `result-type-unknown`, both leaving the case open; close
  with the result (end date today, the result of the chosen type), no moves
  left; the history replays both. By hand: no status 400, a status of no type
  400, non-admin 403, anonymous 401; set back out of the final status (end
  date and ending withdrawn), closed again by hand without a result 422 and
  with one (end date and result); the history holds four moves, each once.
  Non-admin 403/404 on every read and move, anonymous 401. The lifecycle is
  deleted in cleanup.
- Case actions (part 48: `/api/case/{caseId}/copy`, `/startable-flows`,
  `/plan`, `/planned`, `/planned/{flowId}/stop`). A type without startable
  flows offers none; a copy under a new title is a new open case of the type
  related to the source, without a title it is "Copy of" the source; a
  follow-up needs a case type (400 `invalid_case_type`), a date
  (`invalid_date`), a known recurrence (`invalid_recurrence`) and an end not
  before it starts and not both a date and a count (`invalid_end`); planned
  once (an end asked for is dropped) and yearly three times, both listed;
  the series stopped (twice is the same answer) and no longer listed.
  Non-admin 403, anonymous 401, a made-up case 403/404. The single follow-up
  is stopped in cleanup.
- The acknowledgement of receipt (part 49: `/api/case/{caseId}/acknowledgement`,
  `/acknowledgement/met`). A case with none recorded reads an empty duty;
  confirming needs to say how (422 `acknowledgement-needs-a-reason`); a
  handler records it was confirmed by post (met, by whom, today, how; one
  `recorded-by-hand` message on the case); a second confirmation is refused
  (409 `acknowledgement-already-met`) and the first record stays. Non-admin
  403, anonymous 401, a made-up case 403/404.

Every write is also refused for the non-admin `newman-reach-user` (403, or 404
"case-not-readable") and for an anonymous caller (401). The goal, the finding, the hearings, the checklist template, the organisation role, the scoring formula,
the supplier, the bids, the evaluations, the incident, the handovers, the KCC agents, contact moments, callback, call plan and specialists, the advice requests and their external link, the draft beschikkingen and the advice requests asked from a case are deleted at the
end; the cases stay, because the case schema is archival (a hand delete answers
403 `SCHEMA_ARCHIVAL_IMMUTABLE`, which the collection asserts), and each run seeds
fresh ones, so it reruns. Generated by `cov/tools/newman-flows/gen_dq.py` on the
pipeline state branch.
