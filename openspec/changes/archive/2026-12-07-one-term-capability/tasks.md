# Tasks: one-term-capability

Parent: `procedures-are-configuration-dossiq` T09 (hydra lane R6). One PR per numbered group unless a task says
otherwise; `--base development`, `[skip ci]`, merge development in, never rebase.

## 1. A definition chosen by a case condition (D1)

- [x] 1.1 `deadlineDefinition` gains `whenCase` (object, string values), schema version bumped; `TermResolution`
      prefers a matching definition and drops a non-matching one. Unit: two definitions on one case type, the case's
      `procedureType` picks.
- [x] 1.2 The case page's term card names the condition that chose the definition (REQ-TERM-ANCHOR-02 already shows
      the rule; add the condition to it).
      Done: `TermCaseCondition` reads `whenCase`, `TermResolution` records it in `resolutionSnapshot.whenCase`
      (`resolvedFrom` `caseCondition`), `/api/cases/{id}/terms` answers it as `chosenBy`, the Terms tab names it.

## 2. The DSO term on the core (D2, D6)

- [x] 2.1 `vth` package: statutory definitions for the DSO case types, regular 8 weeks and extended 6 months
      (`whenCase.procedureType`), `tellHandlerAt [20, 7, 0]`, changelog line.
      Done: `packages/vth/seed/term-definitions.json`, eight rows (four omgevingsvergunning case types x reguliere /
      uitgebreide, the regular one conditioned too so it wins over the core seed's unconditioned row and carries the
      rungs); 6 months shipped as 182 calendar days. vth 1.5.0, the line is in its description.
- [x] 2.2 `DsoIntakeCasePayload` writes no `deadlineDate`; the DSO case binds its term through `TermStarts`, anchored
      on the submission date. `DsoCaseService::computeDeadline()` and `isWorkingDay()` go.
      Done: the payload already carries `receivedAt` from the submission moment, which the intake term start reads;
      `DsoCaseService` no longer writes `deadlineDate` and drops its `WorkingDayCalculator` argument.
- [x] 2.3 Repair step: bind a term instance to every open DSO case that has none, cancel its `<case>:dso` timer,
      convert non-default lead settings into definition overrides, delete the two settings, report moved dates as
      `rebound` events.
      Done: `Repair/MoveOwnDeadlineClocksOntoTerms` + `Repair/Support/CaseClockRebind` (info.xml); `rebound` added to
      `termijnGebeurtenis.type` (1.3.0). Deviation, conservative: an administrator's non-default lead is converted
      (working days x 7 / 5, rounded up) and REPORTED as the rungs to set, not written into definition rows; the keys
      are deleted either way. DECISION in COORDINATOR-QUEUE.
- [x] 2.4 Remove `DsoDeadlineTimer`, `DsoTermSpan`, `DsoDeadlineTimerListener`, `DsoDeadlineTimerFiredListener`,
      `DsoDeadlineActs`, `ArmDsoDeadlineTimers`, their interfaces, bindings and tests; shrink
      `.procedure-code-baseline.json`.
      Done: all eight files and their six tests gone, the listeners off `DeadlineTimerRegistrar`, the repair step off
      info.xml; baseline 60 -> 52. A `<case>:dso` timer still armed on an instance fires into no listener; 2.3 cancels them.
- [x] 2.5 Remove `DisclosureDeadlineService::checkAndWarn()` and its interface method.
      Done: the interface never declared it; with it went its private helpers, the then-unused `SettingsService` and
      notification manager constructor arguments, and `DeadlineWarningNotice` (its only sender). The Notifier keeps
      rendering the two subjects for notifications already sent.
- [x] 2.6 Live (NC 34 + PostgreSQL 16, OpenRegister main): a DSO intake creates a case whose term card shows 8 weeks
      (regular) and 6 months (extended); an existing open DSO case is re-bound by the repair step with one timer left.
      Done 5 Dec on NC 34 + PG 16, OpenRegister main 20cf70f8: DsoCaseService intake submitted 2 March 2027 10:00 ->
      regular case, no `deadlineDate`, statutory term to 28 April (56 days from the day after receipt), `chosenBy`
      procedureType reguliere; extended -> 31 August (182 days), chosenBy uitgebreide; GET /api/cases/{id}/terms answers
      it; one `Beslistermijn` timer per case. An old-style case (term removed, `deadlineDate` 30 April) was re-bound by
      the repair: one term, one armed timer, a `rebound` event (-2 days), the second run binds nothing. A `<case>:dso`
      timer cannot exist on OpenRegister main: its `subject_uuid` column is varchar(36) and the subject is 40 long.

## 3. Refuse after a term ran out (D4)

- [x] 3.1 `TermNotExceededGuard` in `Lifecycle/`, registered as `dossiq.termNotExceeded` with a `kind` argument;
      unit: running, exceeded, exceeded-then-extended.
      Done: OpenRegister resolves another app's guard by class name only (its registry asks the server container;
      a tag registered in dossiq's app container is "not registered", seen live 5 Dec), so `requires` names
      `OCA\Dossiq\Lifecycle\TermNotExceededGuard`, autowired with the statutory kind. Another kind gets a subclass
      when a transition needs one.
- [x] 3.2 `bezwaar-beroep` package declares it on `beslissen`; `BezwaarDeadlineGuard` and its registration go.
      Done: the `beslissen` transition lives on the base register's `objectionProceeding` schema (1.0.2), not in the
      package's case flow, so the tag is declared there; baseline 61 -> 60.
- [x] 3.3 Live: a bezwaar past its term cannot be decided; after a recorded verdaging it can.
      Done 5 Dec on NC 34 + PG 16, OpenRegister main 20cf70f8: the guard resolved through OpenRegister's
      LifecycleGuardRegistry by class name on a real statutory instance: exceeded -> denied with the guard's sentence;
      status verlengd with a later end (a recorded verdaging) -> allowed; running -> allowed.

## 4. The bezwaartermijn on the remedy term (D3)

- [x] 4.1 A remedy declaration may carry `onExpiry` (closed list, first act `archiveDecision`); the breach rung of a
      remedy instance runs the declared acts through OpenRegister's lifecycle; `RemedyLodging` completes the remedy
      instance when an objection is lodged in time.
      Done: `remedy.onExpiry` + `deadlineInstance.decision` (fragment 67-remedy-on-expiry.json), closed list in
      `Service/Term/RemedyExpiryActs` (archive via BeschikkingService::archive, its lifecycle path), run on the breach rung
      by a new `TermExpiryActsListener` beside the term listener; a timely objection completes the remedy term through
      `CaseRemedy::completeTerm()` / `RunningTermCompletion`.
- [x] 4.2 The case types that ship a remedy declare `onExpiry: ["archiveDecision"]` where `bezwaarTrigger` was used.
      Done: every decision sent created a trigger, so all 21 shipped remedies declare it (woo-verzoek v1/v2, woo-bezwaar,
      the three handelsregister packages, bumped to 1.2.0). Until 4.4 the old trigger may also fire: the second
      archive is refused as an invalid transition and logged, so the decision is archived once.
- [x] 4.3 Repair step: every active `bezwaarTrigger` without a remedy instance gets one; its old timer is cancelled in
      the same step; rows that cannot be bound are reported.
      Done: `Repair/MoveObjectionTriggersOntoRemedyTerms` + `Repair/Support/ObjectionTriggerRebind`, after
      ArmObjectionPeriodArchiveTimers in info.xml. A handed-over trigger is also switched off
      (`archiveTriggerActive` false), so no later upgrade re-arms it; an unbound one keeps its timer and is listed.
      Live 5 Dec: an active trigger (announced 1 Dec) became a remedy term ending 12 Jan 2027 with an armed
      `Rechtsmiddeltermijn` timer; the trigger was switched off and its `Bezwaartermijn` timer cancelled; a second run
      found nothing.
- [x] 4.4 When 4.3 reports zero unbound rows on the live instances: remove `bezwaarTrigger`, `ObjectionPeriodArchiveTimer`,
      `ObjectionPeriodArchiveTrigger`, `ObjectionTermScheduler`, both listeners, `ArmObjectionPeriodArchiveTimers`, their
      interfaces, bindings, slug map entries and tests (drain; its own PR).
      Waits: the sandbox instance reports zero; the demo hosts have not run the 4.3 step yet (needs a release there).
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): the 4.3 repair step reports 0 bound, 0 already bound, 0 triggers left on their own timer (0 unbound rows; bezwaarTrigger holds 0 rows). The removal is handed back to a cloud lane.
  - Built 7 Dec 2026 (helper-filinq-1, overflow): removed `bezwaarTrigger` (30-beschikking.json, the background-service grant, the mock register with its 3 demo rows, slug map, config key, digests), `ObjectionPeriodArchiveTimer`, `ObjectionPeriodArchiveTrigger` and their interfaces and bindings, both listeners, `ArmObjectionPeriodArchiveTimers` (info.xml step), the timer's parameter object `ArchiveTimerStart`, and their tests. `ObjectionTermScheduler` went too: sending a decision still wrote an active `bezwaarTrigger`, so `DecisionObjectionTerm::start()` now only binds the remedy term; the date half (`computeTermijn`, the end date and reminder stored on the decision, rolled on the working calendar) is `ObjectionTermDates`. `MoveObjectionTriggersOntoRemedyTerms` (4.3) stays: it reads its setting by name, finds nothing where the schema is gone, and still hands over a trigger on an instance that skipped releases. Deltas on beschikking-generatie (REQ-BES-006, REQ-BES-011) and termijnbewaking-schemas (REQ-TERM-018). Full unit suite: the 31 failures development has, no new ones.
- [x] 4.5 Live: a decision sent without objection is archived the day after its remedy term; one lodged in time is not.
      Done 5 Dec on NC 34 + PG 16 (OpenRegister main 20cf70f8). Found first: a remedy term bound through
      `bindLeadTime` got no engine timer, so it never ran out; `CaseRemedy::bindTerm` now arms one
      (`RemedyTermTimer`, `TermTimerService::armRemedy`, a silent one-rung `Rechtsmiddeltermijn` timer) and the breach
      rung of a `remedy` timer marks the term exceeded (Awb 6:7) without the Awb 4:13 escalation. Then, on a woo-verzoek
      case: the breach of a decision's remedy timer archived the decision (term exceeded); a decision with a timely
      objection had its remedy term completed and its timer cancelled, and stayed `sent`.

## 5. Term notices as templates (D5)

- [x] 5.1 Golden test first: render all eight `TermLetters` messages in every shipped language into fixtures.
      Done: `tests/Unit/Service/Term/TermLettersGoldenTest.php` -> `tests/fixtures/golden/term-letters.json`, 8 types x nl/en x
      5 context variants (80 letters), stable across time zones; `GOLDEN_RECORD=1` rewrites it.
- [x] 5.2 `noticeTemplate` schema in the register; rows for the eight messages in the base register and the packages
      that send them.
      Done: `lib/Settings/register.d/67-term-notices.json`, schema `noticeTemplate` (key, language, subject, body,
      placeholders; slug-map key `notice_template_schema`) and 31 rows. Every letter is case-type independent (the term
      core sends it), so all rows are in the base register and no package ships one. A dotted key is a part a letter
      includes when it applies (`ontvangstbevestiging.term`, `extension.reason`), so no row needs conditional syntax.
      Dutch-only wording (extension, ingebrekestelling receipt, dwangsom payment, the default doorzending
      destination) ships as an nl row only, and every language falls back to it, as before.
- [x] 5.3 `TermLetters` renders from the rows; the golden test is byte-identical; the PHP wording goes.
      Done: `Service/Term/NoticeTemplates` reads the shipped rows with the register's rows on top (unscoped: notices
      are written by background jobs; an unreadable register leaves the shipped wording), by language with an nl
      fallback. `TermLetters` keeps only which rows a letter is made of and the computed values, filled in one pass.
      `TermLettersGoldenTest` byte-identical (80 letters); `NoticeTemplatesTest` covers fallback, a register row
      winning, an unreadable register and a value never filled twice.
- [x] 5.4 An administrator's edited template row survives a package re-install (adopt, do not overwrite).
      Done 5 Dec on NC 34 + PG 16 (OpenRegister main 6c1faff9). The rows ship in the base register, not a package
      (see 5.2). Found first: the schema's `body` carried `format: textarea`, which OpenRegister refuses, so the fresh
      import rejected the schema and skipped all 31 rows; the format is dropped. Then: 31 rows imported; the `doorzending`
      nl subject edited as admin in the register; the container-built `TermLetters` wrote the edited subject; a forced
      re-import (schema description changed, so the import ran and updated the schema) left the edited row as edited.
      OpenRegister keeps a stored seed's values while its shipped content is unchanged (`ShippedSeedContent`); a
      release that changes a row's wording writes that row.

## 6. Close

- [x] 6.1 `composer check:strict` on changed files, unit tests of touched classes, `npm run test:l10n`.
      Done 5 Dec on the 34 lib files and 33 test files the change's PRs touched (#8344 to #8388): php -l, phpcs,
      phpstan, phpmd clean; psalm clean on them apart from the sandbox's MissingOverrideAttribute and two InvalidOperand
      lines in CaseTermsService from #8224 (not this change); the NoticeTemplates finding fixed here. 33/33 test files
      green. `npm run test:l10n` green after #8389 sorted the catalogues (other PRs' keys, no key changed).
- [x] 6.2 Sync the delta into `openspec/specs/termijn-binding/spec.md`; tick T09 in the parent change; archive.
      Waits on 4.4 (the drain after the demo hosts run the 4.3 repair step).
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
  - 7 Dec 2026 (helper-filinq-1): deltas synced by archive; T09 ticked in procedures-are-configuration-dossiq.
