# Design: portal-fee-pay-action

Read at dossiq development `061611fa`, portaliq development `342628a`,
shillinq development.

## D1. The action

`CitizenManifest::payFeeAction()` declares `payFee` for the `citizen` and
`client` audiences: `endpoint` `/index.php/apps/dossiq/api/portal/fee/pay`,
`method` POST, `minTrust` `substantial`. An administrator names `payFee` as
`portalFee.payAction` on the portal case type. Portaliq builds the body
itself (`PortalIntakePayments::forward()`): the browser cannot set the amount.

## D2. Whose case

The reference is what the resident was shown: the case number
(`identifier`, the property marked `reference`), the earlier reference
(`externalReference`) or the case uuid, the same three portaliq's
`DestinationLookup` tries. The case must carry the asserted subject in
`portalSubject`; any other case answers 404, so the route is no oracle for
case numbers. The read is unscoped (a portal subject is no Nextcloud user);
the subject check is the boundary (ADR-005).

## D3. The money

`CasePaymentReader::paymentLeaf()` gives shillinq's leaf; `createAsApp`
raises the request as `app:dossiq`, `requestType` `leges`, `subjectType`
`case`, with the amount, currency and description portaliq sent. shillinq
creates the checkout link with its payment provider and stores
`paymentIntentId` and `paymentLink` on the request; dossiq returns them and
keeps nothing. shillinq must grant dossiq `payment.request` in
`paymentActionApps`; without it the leaf refuses and the route answers 503.

## D4. Refusals

| Case | Answer |
|---|---|
| No or bad assertion | 401 `unauthorized` |
| Audience not citizen/client, or trust below substantial | 403 `forbidden` |
| Reference, amount or currency unusable | 400 `invalid` |
| No case of this subject by that reference | 404 `not_found` |
| `paymentState` is `paid` or `waived` | 409 `nothing_to_pay` |
| shillinq refuses the request (e.g. one already stands) | 409 `payment_pending` |
| No finance app, no grant, or no checkout link | 503 `payment_unavailable` |
