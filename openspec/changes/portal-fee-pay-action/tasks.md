# Tasks: portal-fee-pay-action

Tier: V1. Kind: code. Half: portaliq `intake-pay-on-submit`, buildiq `forms-fee-on-submit` T07.

## 1. The route

- [x] 1.1 (built: `lib/Service/Money/PortalFeePayment.php`, `PortalFeeCases.php`, `lib/Controller/PortalFeeController.php`, route `portalFee#pay`) `PortalFeePayment` (`lib/Service/Money/PortalFeePayment.php`) with `PortalFeeCases` (finds the subject's own case by reference), `PortalFeeController::pay()` and route `POST /api/portal/fee/pay` (design D2-D4).
  - unit: `PortalFeePaymentTest` (raises a leges request and returns the checkout; someone else's case 404; paid 409; no leaf 503; shillinq refusal 409; no link 503; bad amount 400), `PortalFeeCasesTest`, `PortalFeeControllerTest` (401, supplier 403, low trust 403, the asserted subject is used)

## 2. The action

- [x] 2.1 (built: `CitizenManifest::payFeeAction()`, goldens `citizen-manifest.json` and `portal-contribution-manifests.json` regenerated, additions only) `payFee` in the resident manifest (design D1), golden manifests updated.
  - unit: `CitizenManifestPayFeeTest`

## 3. Docs

- [x] 3.1 (`docs/Features/portal-fee-payment.md`, listed in `docs/Features/README.md`) A section in `docs/` for administrators: name `payFee` as the case type's `portalFee.payAction`, grant dossiq `payment.request` in shillinq's `paymentActionApps`.

## 4. Live check

- [ ] 4.1 (live pass, decision 139) buildiq `forms-fee-on-submit` T07: a form with a fee of 25 EUR on the dev portal, signed in at `substantial`, submits, shows "Pay €25.00 now", and returns as paid with integriq's `log` provider.
