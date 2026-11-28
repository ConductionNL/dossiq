# Tasks: case-money-is-configuration

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 8. -->

- [x] 1. Case detail places `shillinq-financial-documents-panel`; the linked card lists it (REQ-DQM-001). Verify: `npm run check:manifest`, vitest on the placement.
- [x] 2. `PayoutRequester` sends the case in `linkedObjects` (REQ-DQM-002). Verify: PayoutRequesterTest red first.
- [x] 3. `AccruingAmountController` and `Money\AmountObjectionService`; new routes, old URLs as aliases (REQ-DQM-003). Verify: RenamedRouteAliasesTest, DwangsomControllerAuthzTest moved, route gates.
- [x] 4. Config keys renamed, carried by `CarryRenamedSettingKeys`, legacy key read while the new one is missing (REQ-DQM-003). Verify: CarryRenamedSettingKeysTest, SettingsServiceTest, PayoutCallbackControllerTest, MoneyCodeNamesNoProcedureTest.
- [x] 5. Schema titles and descriptions without the procedure name; digests regenerated (REQ-DQM-003). Verify: schema digest test.
- [x] 6. Playwright: the penalty payout shows on its case (REQ-DQM-002). Verify: passes locally.
  - Done 28 Nov 2026 on a sandbox instance (NC 34.0.6, MariaDB, OpenRegister main, dossiq and shillinq development): `tests/e2e/case-money-is-configuration.spec.ts` 3/3, twice. The leges request and the penalty payout (raised through dossiq's payout route, kept by shillinq as a payable) show as two rows of the Financial documents panel on the case (REQ-DQM-001, REQ-DQM-002); an act marked `verbeurd` on a case type with `forfeitRaisesInvoice` raises one invoice of EUR 2.500,00 with its payment request (REQ-DQM-005). The suite grants dossiq shillinq's `payment.request` action for the run, as an administrator does in shillinq, and restores it after; without the grant shillinq refuses (403) and the act stays forfeited.
- [x] 7. Payouts read from shillinq; repair migrates `dwangsomUitbetaling` rows; the audit reads shillinq; no row is written for a payout finance holds; the callback and the objection reach a payout only finance holds (REQ-DQM-004). Verify: MigratePayoutRowsToFinanceTest, PayoutRequesterTest, PenaltyPaymentRowsTest, DeadlineReportingServiceTest, AmountObjectionServiceTest, PayoutCallbackControllerTest.
- [x] 8. `forfeitRaisesInvoice`, `forfeitPayerRoleType`, `forfeitAdministration`, `forfeitRequestType` on the case type (1.40.0); ForfeitInvoiceListener raises once through shillinq's leaf `createAsApp` with an invoice (REQ-DQM-005). Verify: ForfeitInvoiceRaiserTest, ForfeitInvoiceListenerTest.
