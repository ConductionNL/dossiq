# Tasks: issue-case-publish-fields

- [x] 1.1 Add the four fields to `lib/Settings/packages/conduction-issues/case-type.json` and name them in `package.json`. Verify: `ConductionIssuesPackageTest::testDeclaresPublishFields`.
- [x] 1.2 The "Publish to GitHub" bulk action on the Cases index (`src/utils/casePublish.js`, handler `publishSelectionToGitHub`), calling integriq's `POST /api/issue-tracker/publish` (integriq `case-publish-to-github` task 2.2). Verify: `tests/vitest/casePublish.spec.js`, `caseListLenses.spec.js`.
- [ ] 1.3 A filter view "klaar / review-nodig". Open question: the publish fields live in the case's `properties` list, which a saved-view filter cannot reach; either integriq mirrors publicatieStatus onto a filterable case field (a tag such as `publicatie:klaar`), or OpenRegister filters on a property entry. Then a Playwright test for 1.2 and 1.3 against an instance with integriq.
- [ ] 1.4 Archive the change.
