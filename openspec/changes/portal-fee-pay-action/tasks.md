# Tasks: portal-fee-pay-action

Tier: V1. Kind: code. Half: portaliq `intake-pay-on-submit`, buildiq `forms-fee-on-submit` T07.

## 1. The route

- [x] 1.1 (built: `lib/Service/Money/PortalFeePayment.php`, `PortalFeeCases.php`, `lib/Controller/PortalFeeController.php`, route `portalFee#pay`) `PortalFeePayment` (`lib/Service/Money/PortalFeePayment.php`) with `PortalFeeCases` (finds the subject's own case by reference), `PortalFeeController::pay()` and route `POST /api/portal/fee/pay` (design D2-D4).
  - unit: `PortalFeePaymentTest` (raises a leges request and returns the checkout; someone else's case 404; paid 409; no leaf 503; shillinq refusal 409; no link 503; bad amount 400), `PortalFeeCasesTest`, `PortalFeeControllerTest` (401, supplier 403, low trust 403, the asserted subject is used)

- [x] 1.2 (found live 29 Nov 2026 in the T07 walk: the payer landed on `/`) The portal's `returnUrl` is passed on to shillinq's leaf as the request's `returnUrl`, so the payer comes back to the portal request page. Shillinq uses it only on the instance's own origin (shillinq `payer-returns-to-the-raising-app`, REQ-RPL-008). A value that is not a string, is longer than 2048 characters, or holds control characters is dropped.
  - files: `lib/Controller/PortalFeeController.php` (read `returnUrl`), `lib/Service/Money/PortalFeePayment.php` (pass it on)
  - unit: `PortalFeePaymentTest::testThePortalsReturnAddressIsPassedOn`, `PortalFeeControllerTest::testTheAssertedSubjectPaysWithTheForwardedFee`

## 2. The action

- [x] 2.1 (built: `CitizenManifest::payFeeAction()`, goldens `citizen-manifest.json` and `portal-contribution-manifests.json` regenerated, additions only) `payFee` in the resident manifest (design D1), golden manifests updated.
  - unit: `CitizenManifestPayFeeTest`

## 3. Docs

- [x] 3.1 (`docs/Features/portal-fee-payment.md`, listed in `docs/Features/README.md`) A section in `docs/` for administrators: name `payFee` as the case type's `portalFee.payAction`, grant dossiq `payment.request` in shillinq's `paymentActionApps`.

## 5. Live payment state for the return page (coordinator 29 Nov 2026, b-buildiq question, option c)

- [x] 5.1 (built: `PortalFeePayment::status()` (`lib/Service/Money/PortalFeePayment.php`), `PortalFeeController::status()`, route `portalFee#status` `POST /api/portal/fee/status`, `CitizenManifest::feeStatusAction()`, goldens regenerated, additions only) `feeStatus` answers the live `paymentState` of the subject's own case through `CasePaymentReader::stateOf()` (REQ-PFP-002). Portaliq's status reads it (portaliq lane).
  - unit: `PortalFeePaymentStatusTest` (live state over the stored projection, stale stays stale, someone else's case 404 unread, low trust 403, bad reference 400, failing case read 503), `PortalFeeControllerTest` (status for the asserted subject, 401, supplier 403), `CitizenManifestPayFeeTest::testAResidentsPortalCanReadTheFeeStateLive`

- [x] 5.2 (found live 29 Nov 2026 in the T07 walk: `feeStatus` answered `notRequired` for a paid case) `CasePaymentReader` reads the case's requests as dossiq itself through shillinq's `listAsApp` (shillinq `payer-returns-to-the-raising-app` task 4, REQ-SOPR-012). The fee `createAsApp` raises is written as the system, so `list()` under the portal's anonymous request, or under the projection job's service account outside the request's organisation, saw no request at all. A 403 (dossiq not granted `payment.request`) or an older shillinq falls back to `list()`. Any other failure is stale.
  - files: `lib/Service/Money/CasePaymentReader.php`
  - unit: `CasePaymentReaderTest::testTheCaseIsReadAsDossiqWhereShillinqOffersIt`, `testWithoutTheGrantTheReadFallsBackToTheCallersRights`, `testAFailingAppReadIsStale`

## 4. Live check

- [x] 4.1 (live pass, decision 139; walked 29 Nov 2026 18:43Z on NC 34.0.6, MariaDB behind https, OpenRegister main, portaliq#3030, shillinq `cloud/b-buildiq-dep-list-as-app` and this branch: buildiq `tests/e2e/forms-fee-on-submit.spec.ts` 3 passed with `BUILDIQ_E2E_PAY_WALK=1`, and the return page shows "Betaald" from `feeStatus`) buildiq `forms-fee-on-submit` T07: a form with a fee of 25 EUR on the dev portal, signed in at `substantial`, submits, shows "Pay €25.00 now", and returns as paid with integriq's `log` provider.
