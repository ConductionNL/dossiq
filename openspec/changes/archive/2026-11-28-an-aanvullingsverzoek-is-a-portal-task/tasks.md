# Tasks: an aanvullingsverzoek is a portal task

Filed and built 10 Oct 2026 by lane L2 (decision 169, Q-dossiq-L2-1).

## 1. Schema

- [x] 1.1 `portalTask` on `aanvullingsverzoek` (`lib/Settings/register.d/63-aanvullingsverzoek.json`, schema 1.3.0). Test: `ResidentQuestionTaskTest::testTheRequestSchemaTakesThePortalTask` (real merged register).

## 2. Raise and close

- [x] 2.1 `lib/Portal/ResidentQuestionTask.php`, a generic capability (decision 182): any question to a resident becomes an external task (assignee `party:<portalSubject>`, the case as subject, due at the end of the due day in Europe/Amsterdam, the asked items in its description), closed as moot with a reason when the question is settled. Neither verb throws. The aanvullingsverzoek is its first caller and supplies the title, items, due date and source. Test: `tests/Unit/Portal/ResidentQuestionTaskTest.php`.
- [x] 2.2 `AanvullingsverzoekService::ask()` raises the task after the request is written and remembers it on the request. Test: `AanvullingsverzoekServiceTest::testAskingRaisesThePortalTaskAndRemembersIt`.
- [x] 2.3 `AanvullingsverzoekService::write()` closes the task when a change moves the request out of `open`. Test: `AanvullingsverzoekServiceTest::testAWriteThatLeavesOpenClosesThePortalTask`.

## 3. Live

- [x] 3.1 Live: a handler asks on a case of Sanne de Vries; her portal task list shows "Vul uw aanvraag aan" due on the hersteltermijn; recording the answer removes it. (live pass, decision 139)
  - 28 Nov (own NC 34 + MariaDB, OpenRegister main, portaliq development, a resident dev session): case
    2026-4846 (Woo-verzoek v2, the resident's) asked, sent, term suspended, hersteltermijn 2026-12-12. The
    portal task list showed "Vul uw aanvraag aan" with `dueAt` at the end of 12-12-2026 (UTC: the sandbox
    has no administrator time zone). Recording the answer removed it. Before this PR the request never
    remembered its task, because `portalTask` was readOnly and OpenRegister refuses that update, so the
    task stayed open. Tasks raised before the fix stay open on existing instances; close them by hand.

## 4. A partner organisation gets a task from the case

- [x] 4.1 Place portaliq's `ask-partner` action (REQ-PTP-002) on `#CaseDetail`, so a handler asks a partner organisation for a contribution with a due date, and the answer lands on the case (REQ-PTP-003). It goes through the same external-task path as `ResidentQuestionTask`, with the partner's portal subject as assignee. Capability row 3.19. Test: a handler asks an advisory body from a case and the partner's portal lists the task. Built: the `ask-partner` header action on `CaseDetail` (`src/manifest.json`) opens `PartnerAskDialog` (`src/registry.js`), which posts to portaliq's `/api/partner-tasks/ask`; tests `tests/vitest/partnerAskDialog.spec.js` (incomplete ask sends nothing, complete ask sent, refusal keeps the dialog open, the action is on the case page) and `tests/vitest/caseActionsMenu.spec.js`. The partner's portal listing the task is part of the live pass (3.1).
