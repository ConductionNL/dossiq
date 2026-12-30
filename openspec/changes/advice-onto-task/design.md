# Design: advice onto OpenRegister's Task

The map (step 2) and the decisions (step 3) for `advice-onto-task`. Field names
on the right are OpenRegister `Task` properties as `lib/Db/Task.php` declares
them on main (5 Dec 2026).

## D1. One task kind for three request schemas

`adviesAanvraag`, `consultation` and the request half of `bacAdviceRequest`
each become one task on the case with `kind: advice`. An inbox, the case's
advice card and the attention marker ask for `kind: advice` instead of three
schemas. The route a request took is kept in `metadata.route`
(`case`, `consultation`, `objection`), so a list can still tell them apart.

The ghost `adviceRequest` has no rows to move. Its one reader is repointed in
the pin step and the schema is removed with the others.

## D2. The field map

### `adviesAanvraag` (stack A)

| Field | Task | Note |
|---|---|---|
| `case` | `objectUuid`, `registerId`, `schemaId` | the case object |
| `advisor` (internal UID) | `assignee` | |
| `advisor` (external organisation) | `performerType: external`, `metadata.externalParty` | an organisation is never notified as a user (spec: an advice request keeps its kind) |
| `type` intern, extern | `performerType` user, external | |
| `subject` | `title` | |
| `questions` | `description` | |
| `deadline` | `dueAt` | |
| `status` requested | `state` open | |
| `status` received | `state` completed, `outcome: received` | |
| `status` expired | `state` expired | `task-expiry-and-outcomes` runs it from `expiresAt` |
| `adviceDocument` | `evidence` | the file stays on the case |
| `requestedAt` | `created` | |
| `receivedAt` | `completedAt` | |
| (conclusion, text, terms) | `responses.conclusion`, `resultText`, `responses.terms` | today written by `AdviceTransitionWriter` as undeclared properties |

### `consultation` (stack B)

| Field | Task | Note |
|---|---|---|
| `consultationNumber` | `taskKey` | `ADV-{year}-{sequence}` kept as the key |
| `parentCase` | `objectUuid`, `registerId`, `schemaId` | |
| `adviceAuthority`, `advisoryBodyId` | `candidateGroups` (from `advisoryBody.defaultGroup`), `metadata.advisoryBody` | external body: `performerType: external` |
| `subject` | `title` | |
| `questionFormulation` | `description` | |
| `latestResponseDate` | `dueAt` | |
| `priority` normal, spoed | `priority` normal, high | |
| `status` open | `state` open | |
| `status` received, in_handling | `state` claimed | received and in_handling were never distinguished by a reader (D4) |
| `status` advice_uitgebracht | `state` completed | |
| `status` closed | `state` completed, `metadata.processedAt` | (D4) |
| `status` withdrawn | `state` cancelled | |
| `assignee` | `assignee` | |
| `mandatory` | a blocker on the case's next transition, `metadata.mandatory` | (D4) |
| `dependsOn` | `TaskBlocker` rows (task blocks task) | `ConsultationDependencyGraph`'s cycle check runs before the rows are written |
| `secureToken` | the portal task link | (D7) |
| `attachments` | `evidence` | |
| `createdAt`, `applicant` | `created`, `requester` | |
| `closedAt` | `completedAt` | |
| `extensionRequestedAt`, `extensionJustification`, `extensionApproved` | `metadata.extension`, the new `dueAt` on approval, the audit row in `TaskAudit` | (D4) |
| (advies, notes, terms on response) | `responses.conclusion`, `comment`, `responses.terms` | today undeclared on `consultation` |

### `adviceResponse`

No rows, no writer. Its fields are the completion form of an advice task:

| Field | Task |
|---|---|
| `consultation` | the task itself |
| `advies` | `outcome` and `responses.conclusion` |
| `notes` | `comment` |
| `terms` | `responses.terms` |
| `date`, `submittedAt` | `completedAt` |
| `attachments` | `evidence` |
| `respondentUid` | `completedBy` |

### `bacAdviceRequest` (stack C, split per D-7)

| Field | Where it goes |
|---|---|
| `bezwaar`, `committee`, `panel` | stay on `bacAdviceRequest` |
| `status` assigned, in-deliberation, advice-issued | the linked task's `state` open, claimed, completed; `bacAdviceRequest.task` holds the task uuid |
| `status` inadmissible | task completed with `outcome: inadmissible` |
| `assignedAt` | task `created` |
| `deadline` | task `dueAt` (12 weeks from assignment, Awb 7:24(1), stays computed by dossiq) |
| `advice` | task `resultText` |
| `adviceDocuments` | task `evidence` |
| `adviceIssuedAt` | task `completedAt` |
| `signatureEvidence`, `hearingReportRef`, `conclusion`, `recommendation`, `dissentingOpinions` | stay on `bacAdviceRequest` (Awb 7:13) |
| `auditTrail` | stays read-only; new entries already go to OpenRegister's audit trail |

### `advisoryReport` and `advisoryBody`

`advisoryReport` stays whole (D6). `advisoryBody` stays whole (D3).

## D3. `advisoryBody` stays a dossiq registry

It is not a request; it is the list of who can be asked, with a group to
route to and specialisations to search on. Task has no registry of
performers. `defaultGroup` feeds `candidateGroups` when a task is created.
A later move to decidiq's `GovernanceBody` (`bodyType: advisory-body`) is
for `migrate-committees-to-decidiq` to propose, not this change.

## D4. Consultation states fold into the task lifecycle, nothing new on Task

`received` and `in_handling` both become `claimed`: no reader branches on the
difference (`ConsultationStatusRules` only orders them). `closed` after
`advice_uitgebracht` becomes `metadata.processedAt` on the completed task, so
"processed by the case worker" is kept without a state Task does not have.
`mandatory` becomes a blocker on the case transition that
`ConsultationStatusRules::blocks` guards today. The extension request is
`metadata.extension` with the approval writing the new `dueAt`; the audit row
comes from `TaskAudit`. No OpenRegister change.

## D5. `bacAdviceRequest` keeps its schema and gains `task`

Per umbrella D-7 and `migrate-committees-to-decidiq`. It loses the eight
request fields once the dual-run is over, and gains one reference, `task`.

## D6. `advisoryReport` stays whole

It overlaps `bacAdviceRequest` on `conclusion`/`adviceType` and
`recommendation`. Folding the two is an Awb record question, not a platform
one, and is left to the bezwaar specs. This change only records the overlap.

## D7. The external advisor answers through the portal task

`ExternalConsultationLinkService` issues a 256-bit token per consultation.
The portal task path (`flow-portal-task`) already lets an external party
complete a task through the portal. The token moves there; the old link
answers for one release, then the service retires with the schema.

6 Dec 2026 (coordinator DECISION, option B now, A when eHerkenning lands):
an external advisory body cannot identify at the portal yet, so the case link
stays the external path and an answer given outside completes its task as
`dossiq` through the engine's trusted transition path (task 4.5,
REQ-ADV-TASK-07). The portal path is task 4.5b, gated on integriq's
eHerkenning IdP adapter.

25 Dec 2026 (jc-8, option A made concrete, REQ-ADV-TASK-08): the eHerkenning
gate is lifted on integriq `main`, but an eHerkenning login does not give a
KvK subject. Portaliq's `BrokerLogin` uses the KvK-based `sub` only to find
the account; the session and `X-Portal-Subject` carry the account's random
`subjectRef`. So a task cannot be addressed to `party:<kvk>`. Two portaliq
seams were compared:

- `ask-partner` (REQ-PTP-002) raises portaliq's own task and stores the
  answer on the case itself. That task carries no `kind: advice`, no
  `legacyRef` and no dossiq `completeVia`, so the advice card and the overdue
  marker would not see it. Rejected: a second task beside dossiq's.
- `POST /api/accounts/for-object` (REQ-PIS-OBJ-001) finds or creates the
  portal account for any register object plus an e-mail, and answers its
  `subjectRef`. Chosen. `advisoryBody` is a dossiq register object (D3), so
  it gains `portalSubject`, filled by an admin through that endpoint once per
  advisory body. A handler needs no `portal.provision` right.

The advice task then has the shape the external inspection run already uses
(`ExternalInspectionRunService`): `assignee: party:<portalSubject>`,
`metadata.completeVia` dossiq's portal action, completion checked against
`PortalSubject::partyReference()`. Dossiq makes no backend call to portaliq.
An advisory body without `portalSubject` keeps the case link.

## Decisions

Taken by lane dossiq-3 on 5 Dec 2026, the most conservative option each time,
and written to COORDINATOR-QUEUE.md as a DECISION:

1. One `kind: advice` for all three request routes (D1).
2. `advisoryBody` stays (D3).
3. Consultation states fold, no new Task state (D4).
4. `bacAdviceRequest` stays with a `task` reference (D5).
5. `advisoryReport` stays whole (D6).
6. External answers go through the portal task (D7).
7. Dual-run behind `advice_store` = `schema` or `task`; the default
   flips only after the pin tests are green against both stores. They were
   (task 4.7, 6 Dec 2026), so task 4.8 made an unset setting read as `task`.
   On 30 Dec 2026 the default went back to `schema`: a consultation written as
   its task only (#10906) loses its question, extension and response until
   #10899's remaining slices land, so only an explicit `task` selects tasks.

## Risks

- Live rows: `adviesAanvraag` and `consultation` hold data on running
  instances. The remove step runs only after a release with `advice_store =
  task` as default and a repair step that moved every row, idempotent on
  `metadata.legacyRef` = `<slug>/<uuid>`.
- The attention marker starts firing once its reader is fixed (task 1.2).
  Cases with overdue advice will show the marker for the first time; that is
  the intended behaviour, not a regression.
