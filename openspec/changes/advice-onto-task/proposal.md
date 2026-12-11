# Advice onto OpenRegister's Task

## Why

`dossiq-duplication-to-abstractions` task 3.1 names six advice schemas
(`adviceRequest`, `adviceResponse`, `adviesAanvraag`, `bacAdviceRequest`,
`advisoryBody`, `advisoryReport`) and grades the cluster `mechanics only`:
nobody had compared it field by field. The umbrella said the advice cluster
was "a change still to write". This is that change.

It follows the five steps of `tenancy-onto-openregister-organisation` and
`inspection-checklists-onto-task`: pin, map, decide, move, remove. The map is
done here (design.md). The decisions are taken conservatively and recorded
(design.md, "Decisions"). Nothing moves and nothing is deleted until the pin
step has tests that fail when behaviour changes.

## What the map found

### Seven schemas, three request stacks, one of them a ghost

The cluster is seven schemas, not six: `adviceResponse` points at
`consultation`, and `consultation` is the third way dossiq asks for advice.

| Stack | Schemas | Written by | Read by |
|---|---|---|---|
| A, advice on the case | `adviesAanvraag` | `AdviceService::requestAdvice` through `AdviceRequestFiling` (`advies_aanvraag_schema`), `AdviceTransitionWriter`, `AdviceTimer` | `AdviceRepository`, `AdviceController`, the case's advice card, the personal queue |
| B, multidisciplinary consultation | `consultation`, `advisoryBody` | `ConsultationService` (`consultation_schema`), `AdvisoryBodyService`, `ExternalConsultationLinkService` | `ConsultationRepository`, `ConsultationReports`, the consultations page, the department inbox |
| C, objection committee advice | `bacAdviceRequest`, `advisoryReport` | `AdvisoryCommitteeService`, the seeded `Bezwaar advies` flow, `ObjectionLifecycleListener` | the bezwaar detail page, `DecisionService` |

Two schemas have no writer at all:

- **`adviceRequest`** is written nowhere. Its only reader is
  `CaseAttentionConditionService::adviceRequestsOf`, which asks for
  `schema: 'adviceRequest'` while every advice request lives in
  `adviesAanvraag`. So the `advice-request-overdue` attention marker can
  never fire on a real case. The schema and its reader are a ghost of an
  earlier name. Fixing the reader is part of the pin step (tasks 1.2), since
  pinning a reader that reads nothing pins nothing.
- **`adviceResponse`** is written nowhere and read nowhere outside
  `SchemaSlugMap` and `ConfigKeys`. `ConsultationService::submitResponse`
  writes the conclusion, notes and terms onto the `consultation` object
  itself, as properties the `consultation` schema does not declare.

### The request mechanics are a task

Stacks A and B, and the request half of C, all carry the same five things:
who asked, who must answer, by when, the question, and the answer with its
documents. That is OpenRegister's `Task` with a form: `requester`,
`assignee` or `candidateGroups`, `dueAt`, `description`, and `responses`
plus `evidence` on completion. The deadline timers (`AdviceTimer`,
`AdviceDeadlineJob`, the consultation warning offset) are the task's
`dueAt`, `expiresAt` and `onTimeout`, which `task-expiry-and-outcomes`
already runs.

### The Awb half is not a task and stays

`bacAdviceRequest` and `advisoryReport` encode Awb 7:13: the panel and its
independence check, the hearing report, the chair's signature evidence, the
committee's conclusion and dissenting opinions. Under umbrella decision D-7
those stay on dossiq schemas. Only the request mechanics of
`bacAdviceRequest` (assigned, deadline, advice text, advice documents,
issued) move to a task the bezwaar links to.

### Reconciled with the two decidiq changes

- `dossiq-decisions-to-decidiq` C-8 keeps the advice RECORDS in dossiq and
  delegates the RAISE to decidiq (`AdviceDelegationService`, type
  `advice`). This change does not touch the raise; it moves the record from
  a dossiq schema to an OpenRegister task, which is still not decidiq.
- `migrate-committees-to-decidiq` moves the COMMITTEE
  (`bezwaaradviescommissie`) to decidiq's `GovernanceBody` and states that
  `bacAdviceRequest` stays in dossiq. This change keeps that: the
  `committee` reference is left exactly as that change resolves it.
- decidesk/decidiq carries its own `adviceRequest`, `adviesAanvraag` and
  `advisoryBody` (umbrella 0.3). Out of scope here; once dossiq's requests are
  tasks, decidiq can read the same tasks instead of keeping its own copy.

## What changes

1. **Pin** (tasks 1): tests on every reader and writer of the seven schemas,
   mutation-checked, and the ghost reader pointed at the store the writers
   use.
2. **Map** (tasks 2): design.md, field by field. Done in this change.
3. **Decide** (tasks 3): the seven decisions in design.md, taken
   conservatively by lane dossiq-3 on 5 Dec 2026 and recorded in
   COORDINATOR-QUEUE.md as a DECISION, so a person can overturn one before
   any data moves.
4. **Move** (tasks 4): advice requests and consultations are created as
   tasks of kind `advice`, dual-run behind `advice_store` (`schema` or
   `task`), reads from the task store, the old store one setting away.
5. **Remove** (tasks 5): `adviceRequest`, `adviceResponse`, `adviesAanvraag`
   and `consultation` leave the register once no install reads them.
   `advisoryBody`, `bacAdviceRequest` and `advisoryReport` stay (design.md
   D3, D5, D6).

## What is NOT in scope

- The decision raise to decidiq (owned by `dossiq-decisions-to-decidiq`).
- The committee record (owned by `migrate-committees-to-decidiq`).
- decidiq's own advice schemas.
- Any change to OpenRegister: every field the move needs already exists on
  `Task` (design.md D2). If the dual-run finds one missing, that is a new
  OpenRegister change, not a widening of this one.

## Impact

- Pipelinq: none. No request-to-case path creates advice.
- Portal: an external advisory body answering through the secure link
  (`ExternalConsultationLinkService`) moves to the portal task path
  (`flow-portal-task`), decided in D7.
- Feature tier: V1, unchanged.
