---
kind: code
depends_on: []
---

# Proposal: portal-fee-pay-action

The dossiq half of portaliq's `intake-pay-on-submit` and buildiq's
`forms-fee-on-submit` (T07, T08). Decision of 28 Nov 2026 (FINISH-ORDER
DECISIONS, "Who creates the payment behind a portal fee"): option (a),
dossiq offers the pay action, raises the fee as a shillinq payment request on
the case and returns shillinq's checkout; the case's `paymentState` is
projected from shillinq as `CasePaymentState` already does.

## Why

A form can carry a fee (buildiq `forms-fee-on-submit`), and portaliq shows it
and sends "Pay {amount} now" to the case type's `portalFee.payAction`
(portaliq `intake-pay-on-submit` T04). No case app offers that action today,
so paying answers 403 `forbidden` and the resident cannot pay. Money stays in
finance (REQ-DQM-001, REQ-DQM-004): dossiq computes nothing and only asks
shillinq to raise the request on the case the resident filed.

## What changes

- The resident manifest (`client` and `citizen`) declares the endpoint
  action `payFee`, at `substantial` trust.
- `POST /api/portal/fee/pay` takes portaliq's server-built body
  `{reference, amount, currency, description, returnUrl}` under a signed
  `X-Portal-Subject` assertion, finds the resident's own case by its
  reference, raises a `leges` payment request on it through shillinq's
  payment leaf (`createAsApp`) and answers `{checkoutUrl, paymentIntentId}`.
- A paid case, someone else's case, a missing finance app and a request
  without a checkout link each get their own refusal; nothing is written for
  them.

## Out of scope

- Following portaliq's `returnUrl`: shillinq sends the resident back to its
  own `portal_payment_redirect_url`; its payment link takes no per-request
  return address today.
- Reusing the checkout of a request that already stands: shillinq refuses a
  second pending `leges` request on the same case, which this answers as
  `409 payment_pending`.
