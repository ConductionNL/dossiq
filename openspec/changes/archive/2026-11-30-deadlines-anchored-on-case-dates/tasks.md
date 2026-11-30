# Tasks: deadlines-anchored-on-case-dates

- [x] Case type property `deadlineRule`; case properties `deadlineOpensAt` and `deadlineBasis` (register.d fragment).
- [x] `AnchoredDeadline`: compute the deadline, the window start and the basis from a rule and a case.
- [x] `CaseAnchoredDeadlineListener` on create and update at priority -105.
- [x] `deadlineRule` inherited by a child case type.
- [x] `/api/cases/{id}/terms` answers `rule`; the Terms tab shows the window and the rule rows.
- [x] Unit tests: window, earliest-of, missing anchor, recompute on update, inherited rule, no rule unchanged.
- [x] Follow-up PR: the KvK packages declare the rule (registration window, annual-accounts chain); `DeadlineRulePackagesTest` checks every shipped anchor and the example deadlines.
- [x] Route an anchored term end through `TermijnTimerService::rollTermEndFor()` when the case type asks for the Algemene termijnenwet roll (allowlisted in `every-term-on-the-calendar.allowlist.json` until then).
  - Built: `deadlineRule.rollToWorkingDay` (caseType 1.56.0, off by default) sends each term end through `TermijnTimerServiceInterface::rollTermEndFor()`; a moved row keeps `countedDate`, the window start never rolls. The allowlist entry is gone and the audit row says `rollTermEndFor`. Tests: `AnchoredDeadlineTest` (roll, no flag, no calendar), `CaseAnchoredDeadlineListenerTest` (listener passes the calendar).
