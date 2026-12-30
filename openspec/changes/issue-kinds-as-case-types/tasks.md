# Tasks: issue-kinds-as-case-types

- [x] 1.1 Add case types Taak, Bug, Wens and Vraag with the statuses, roles, results, flow and fields of Issue, ids per the package scheme. Verify: `ConductionIssuesPackageTest::testEachIssueKindRunsLikeIssue`, `testTheIssueKindsHaveFixedIds`.
- [x] 1.2 Make `component` an enum of the app ids and `component`, `prioriteit` and `trackerStatus` filters. Verify: `testComponentIsAChoiceAndTheTriageFieldsAreFilters`.
- [x] 1.3 Add `definitionOfDone`, `specificatie`, `branch` and `taken`; mark sprint, mijlpaal, schatting, tshirt and labels deprecated; keep `type` on Issue only. Verify: `testStoryFieldsTypeAndDeprecatedPlanningFields`.
- [x] 1.4 Add `x-index` columns for the issue case types. Verify: `testTheIssueListColumnsAreColumnsOfTheCasesPage`.
- [x] 1.5 Package 1.3.0 imports cleanly. Verify: `ShippedPackagesAreValidTest`.
- [ ] 1.6 Archive the change after integriq maps Jira and GitHub issue types onto the new case types.
