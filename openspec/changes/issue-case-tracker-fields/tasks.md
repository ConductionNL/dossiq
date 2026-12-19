# Tasks: issue-case-tracker-fields

- [x] 1.1 Add the seven fields to `lib/Settings/packages/conduction-issues/case-type.json` and name them in `package.json`. Verify: `ConductionIssuesPackageTest::testDeclaresIssueTrackerFields`.
- [ ] 1.2 After integriq's `issue-tracker-sync` builds its inbound handler, check that a synced case shows the fields on the case page. Verify: the Playwright run in integriq's sync PR.
- [ ] 1.3 Archive the change.
