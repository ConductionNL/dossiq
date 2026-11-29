# Tasks: the handler asks the applicant for missing information from the case

Filed 10 Oct 2026 by lane L2 (decision 170, Q-dossiq-L2-2). Replaces `site-resident-portal-design` task 1.2.

## 1. Board

- [ ] 1.1 Draw `DqAanvullingVragen` (design backlog row in `dossiq/design-backlog.md`): the case page's "Aanvulling vragen" action and its form, with the sentence that tells the handler what the applicant receives. (UI waits for board DqAanvullingVragen, decision 162)

## 2. The form

- [x] 2.1 `src/modals/AanvullingVragenModal.vue`: missing items (one per line, at least one), recipient, term in days bounded by the case type's declared suspension limit, pause reason (the administered list), rationale. Posts through `requestInformation()` in `src/services/caseTermsApi.js`. (UI waits for board DqAanvullingVragen, decision 162)
- [x] 2.2 The form says, before sending, that the summary and the missing items go to the applicant and that the term is suspended once the letter has gone out. (UI waits for board DqAanvullingVragen, decision 162)
- [x] 2.3 A refusal shows the server's sentence (`aanvullingsverzoek-already-open`, `aanvullingsverzoek-not-sent`, no running term). (UI waits for board DqAanvullingVragen, decision 162)
- [x] 2.4 The case page header offers the action while the case has a running term and no open request. (UI waits for board DqAanvullingVragen, decision 162)

## 3. Tests

- [x] 3.1 Unit test of the modal: the payload it posts, the sentence, a refusal shown verbatim. (UI waits for board DqAanvullingVragen, decision 162)
- [x] 3.2 e2e spec for the ask from the case page. (live pass, decision 139)
  - Written 27 Nov 2026, not run: `tests/e2e/handler-asks-for-missing-information.spec.ts`, both scenarios of REQ-AVR-05 (the form's notice before anything is sent; a request opened meanwhile refused with the server's sentence, the case keeping its one request). Stays open until it has run green against a live instance.
  - Live 29 Nov 2026 (NC 34.0.6, MariaDB, OpenRegister main, integriq development, dossiq development): 2/2, `--repeat-each 2` 4/4. Fixed to run: the throwaway case type now gets a `deadlineDefinition` (without one no statutory term is bound and every ask is refused `no-running-term-to-suspend`), `requestsOn` sends the request token (412 CSRF before), the fields are filled through the test ids on the textarea/input themselves. Needs the `/api/v1` tracker fix (dossiq#7130) for the "no dossiq error" check. Environment the ask needs: integriq enabled (the messaging check) and `email_from_address` set
