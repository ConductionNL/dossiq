# Tasks: a-report-without-an-account-is-a-case-type

- [ ] **T01**: Register: `caseType.portalReportDeclaration` (`custodianGroup`, `handlerGroup`, `acknowledgementDays`, `feedbackDays`, `shownFields`) in a `register.d` fragment; bump the register and the caseType schema version
- [ ] **T02**: Contribution: offer the report case types to portaliq's report intake, and open a case without requester, portal subject or party when a report is received; PHPUnit for the case written and for a case type without the declaration being refused
- [ ] **T03**: Listen for `PortalReportRevealedEvent` and write an internal timeline entry visible to the custodian group only; PHPUnit that the entry is written once and holds no revealed value
- [ ] **T04**: Example set: one case type declaring the report, terms 7 and 91 days, as configuration
- [ ] **T05**: Spec delta in `openspec/specs/portal-contribution/spec.md` with scenarios and `@e2e` lines; Dutch and English strings
- [ ] **T06**: Live check with portaliq: file a report with no account, answer it from dossiq, have a custodian grant a reveal and see it on the timeline
