# Design: one term capability

## Context

The term core (archived `one-term-engine`, `termijnbewaking-op-engine-timers`) is generic: a case type declares
`deadlineDefinition` rows, `TermStarts` binds a `deadlineInstance` when the case reaches the declared start, and
`TermTimerService` arms one OpenRegister FlowTimer per instance. Two procedures kept their own clock from before that
existed; this change folds them in and moves the procedure-specific parts into package configuration.

## Decisions

### D1. A definition may be chosen by a case condition

The regular and the extended omgevingsvergunning procedure are one case type with two statutory terms (8 weeks,
Omgevingswet art. 16.64; 6 months, Awb 3:18 via art. 16.65). `TermResolution` already prefers a definition by
organisation, service and priority. `deadlineDefinition` gains one optional property:

```json
"whenCase": { "procedureType": "uitgebreide" }
```

Every key is a case property, every value the value it must equal. A definition with `whenCase` is preferred over one
without when all its keys match; one whose keys do not match is not a candidate. No expression language: equality on
named fields is what the two known cases need (DSO procedure type; a future priority by field), and anything more
belongs in an OpenRegister calculation the case already carries.

Rejected: two case types (regular / extended). The procedure type is decided after intake from the activities, so the
case would have to change type, which re-arms through `TermRearm` and loses the case type's history on the type field.

### D2. The DSO case starts its term like every case

`DsoIntakeCasePayload` stops writing `deadlineDate`; the case reaches its type's start status and `TermStarts` binds
the instance with `startDate` = submission date (`AnchoredDeadline`, the case-date anchor from
`deadlines-anchored-on-case-dates`). `CaseDeadlineMirror` writes the case's deadline from the instance, as for every
case. The `vth` package declares the two definitions with `tellHandlerAt` taken from the old defaults (14 and 5 days)
and `countingMode` `calendarDays`.

The old leads counted WORKING days; a definition's rungs count days before the end in the definition's counting mode.
14 working days is about 20 calendar days. The package ships `[20, 7, 0]` and says so in its changelog: the handler is
told about as early as before, and once more on the day itself, which the DSO path never did.

The two settings `dso_deadline_warning_weeks_warning` / `_critical` are read once by the repair step: an
administrator's non-default value is converted (working days × 7 / 5, rounded up) into the instance's own
`tellHandlerAt` override on the definition row of that instance's organisation, and reported. Then the keys are
deleted. No reader remains.

`dsoStatus` stays: it is the DSO-LV status the integration reports back, not a clock. The term pauses through
`runsInStatuses` like any other.

### D3. The bezwaartermijn is the remedy term, with a declared breach action

`CaseRemedy` already binds a `remedy` instance when a decision is sent, from the same declaration that prints the
clause. What `bezwaarTrigger` adds is the action on expiry: archive the decision unless an objection arrived. That
becomes declarable on the remedy:

```json
"remedy": { "...": "...", "onExpiry": ["archiveDecision"] }
```

`onExpiry` names generic acts the term core runs on the breach rung of a remedy instance: `archiveDecision` (the
decision the instance was bound for moves to `archived`, through OpenRegister's lifecycle, not by a direct write).
An objection lodged in time completes the remedy instance, so no breach fires. `RemedyLodging` opens the remedy
case today but leaves the instance running; it gains that one call (task 4.1). The act list is closed and lives in `Service/Term/`; a package names acts, it does not ship code.

Drain: `bezwaarTrigger` rows that are active and have no remedy instance get one from their `announcementDate` and the
case type's remedy, once, by repair step; the step reports every row it could not bind (case type declares no remedy).
Until the report is empty on the live instances the old timer stays registered for those rows only. Then the schema,
its two listeners, `ObjectionPeriodArchiveTimer`, `ObjectionPeriodArchiveTrigger`, `ObjectionTermScheduler` and
`ArmObjectionPeriodArchiveTimers` go (task 4.4, its own PR, like the other drains in this repo).

### D4. A transition may refuse after a term ran out

`BezwaarDeadlineGuard` reads `decisionDeadline` off the bezwaar and refuses `beslissen` after it. The generic form
reads the running instance instead:

```json
"requires": [{ "guard": "dossiq.termNotExceeded", "kind": "statutory" }]
```

`TermNotExceededGuard` (new, `Lifecycle/`) answers false when the case's running instance of that kind has status
`exceeded` and no extension is recorded after the breach. The `bezwaar-beroep` package declares it on `beslissen`.
The refusal message is the guard's own, translated; the old guard's wording moves with it.

### D5. Term notices are templates, the wording is unchanged

`TermLetters` holds eight messages × languages as PHP strings. They move into `noticeTemplate` rows (new schema in the
dossiq register: `key`, `language`, `subject`, `body`, placeholders `{caseTitle}`, `{endDate}`, ...), shipped by the
package that sends them and by a `term-notices` part of the base register for the case-type-independent ones.
`TermLetters` becomes a renderer: pick the row by key and the context's declared language, fall back to `nl`, fill the
placeholders. A golden test renders every letter in every language before and after and must be byte-identical.
`DsoDeadlineActs`' handler notification is a Nextcloud notification (IL10N, signed-in reader) and is replaced by the
term core's `tellHandlerAt` notification, not templated.

Rendering into a document (filinq) and sending through integriq stay where they are; this change does not move the
transport.

### D6. Dead code

`DisclosureDeadlineService::checkAndWarn()` has no caller (`grep` on `lib/`, `src/`, `appinfo/`, `tests/`, 5 Dec). The
Woo definition's `tellHandlerAt: [7, 0]` is the T-7 warning. Method and interface method go.

## Risks

- **Moved DSO deadlines.** An open DSO case's date can move by days. The repair step writes a `termijnGebeurtenis` of
  type `rebound` with the old and new date on every moved case and lists them; no notice to the applicant is sent by
  the repair.
- **Double fire during the drain.** A trigger bound to a remedy instance has its old timer cancelled in the same step,
  inside one transaction per row, so a breach cannot fire from both.

## Order

Phase 1 (D1, D2, D6) and phase 3 (D4) do not depend on each other. Phase 2 (D3) needs the drain report. Phase 4 (D5)
is independent and the largest; it can be one PR per package.
