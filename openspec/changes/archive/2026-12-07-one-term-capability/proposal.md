# One term capability

## Why

`procedures-are-configuration-dossiq` T09 (hydra lane R6) says dossiq runs one term capability. It runs three. Measured on
`development` 20fef421 (5 Dec 2026):

- **The term core**: `deadlineDefinition` rows on a case type, one `deadlineInstance` per running clock, one
  OpenRegister FlowTimer per instance (`TermTimerService`, `TermTimerFiredListener`). Kinds statutory, planned,
  internal, phase, firstResponse and remedy (`TermKind`), escalation from `escalationLadder` / `tellHandlerAt`, pauses
  from `runsInStatuses`.
- **A DSO clock beside it**: `DsoCaseService::computeDeadline()` writes `deadlineDate` on a DSO case as 40 or 130
  working days from submission, and `DsoDeadlineTimer` arms its own FlowTimer on subject `<case>:dso` with leads from
  two settings (`dso_deadline_warning_weeks_warning` / `_critical`, read as working days). `DsoDeadlineTimerListener`,
  `DsoDeadlineTimerFiredListener`, `DsoDeadlineActs` and `ArmDsoDeadlineTimers` serve it. The same case types carry an
  8-week statutory definition in `termijnbewaking_seed_data.json`, so an open omgevingsvergunning can run two clocks
  that disagree.
- **A bezwaartermijn clock beside it**: a `bezwaarTrigger` row per beschikking with its own FlowTimer
  (`ObjectionPeriodArchiveTimer`, two listeners, `ArmObjectionPeriodArchiveTimers`, `ObjectionTermScheduler`) that
  archives the decision when the objection term runs out. The term core already has the `remedy` kind for exactly this
  clock, bound by `CaseRemedy` when a decision is sent.

Three more pieces are procedure code over the same clock: `BezwaarDeadlineGuard` (refuses `beslissen` on a bezwaar once
its own `decisionDeadline` passed), `DisclosureDeadlineService::checkAndWarn()` (the Woo T-7 warning, no caller left;
the `woo-verzoek` definition already declares `tellHandlerAt: [7, 0]`), and `TermLetters` (the wording of eight term
notices, 637 lines of PHP).

## What changes

1. **The DSO decision term is a term definition.** A DSO case starts the statutory term of its case type like every
   other case; the regular and the extended procedure are two definitions of that case type, chosen by a declared case
   condition. The DSO timer, its listeners, its acts, its repair step and `computeDeadline()` go. The two lead settings
   become the definition's `tellHandlerAt`. The overdue marker comes from the term's breach, as for every case.
2. **The bezwaartermijn is the remedy term.** What happens when it runs out (archive the decision, switch the trigger
   off) is declared on the case type's remedy as a breach action and run by the term core. `bezwaarTrigger`'s timer,
   its listeners, its repair step and `ObjectionTermScheduler` go; the schema retires after a drain.
3. **A transition may refuse after a term ran out.** A generic lifecycle guard reads the case's running term of a
   declared kind; `BezwaarDeadlineGuard` becomes that guard's configuration in the `bezwaar-beroep` package.
4. **Term notices are configuration.** The eight letters become notice templates shipped by the packages, per
   language, rendered by the existing sender. `TermLetters` keeps only the renderer. The wording does not change.
5. **Dead code goes.** `DisclosureDeadlineService::checkAndWarn()` and its interface method.

## What does not change

- The term core's own behaviour: kinds, calendar, pauses, extensions, dwangsom, notices' dedup ledger.
- The ZGW provider surface and the published `/api/termijnen` paths.
- The wording of any notice a resident or handler receives (golden test).

## Impact

- About 14 classes and 2 settings go (inventory `termijn` rows for DSO and bezwaartermijn), `.procedure-code-baseline.json`
  shrinks by the procedure-named ones.
- Behaviour change, deliberate: an open DSO case's deadline is the statutory term (8 weeks regular, 6 months extended,
  calendar days rolled by the Algemene termijnenwet) instead of 40 / 130 working days. The repair step reports every
  case whose date moves.
- Packages touched: `vth`, `dso-intake`, `bezwaar-beroep`, `woo-verzoek`, plus every package that ships a term notice.
- Spec: `termijn-binding` gains three requirements.
