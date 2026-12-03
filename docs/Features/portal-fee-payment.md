# Paying a portal fee

A form on the portal can carry a fee. When a resident sends it, portaliq shows
"Pay `{amount}` now" and asks the case app for the payment. Dossiq answers that
request with the pay action `payFee`: it raises the fee as a `leges` payment
request in shillinq on the case the resident just filed and returns
shillinq's checkout. Dossiq computes and stores no money; the case's payment
state is read from shillinq as for every other payment request.

## Setting it up

1. On the portal case type in portaliq, set `portalFee.payAction` to `payFee`.
   The amount, currency and description come from the form's fee (or the
   case type's `portalFee` when the form has none).
2. In shillinq, grant dossiq the `payment.request` action: add `dossiq` to
   `payment.request` in the `paymentActionApps` setting. Without it every pay
   attempt answers "payment unavailable".
3. Set up a live payment provider in shillinq. Without one the payment
   request is raised (a handler sees it on the case) but the resident gets no
   checkout.
4. Add the provider's checkout host to the portal's **Payment hosts** in
   portaliq.

After paying, the resident returns to the address shillinq is configured with
(`portal_payment_redirect_url`), not the portal page they paid from.

## What the resident can and cannot do

- Only a resident signed in at `substantial` or higher can pay.
- They can pay only for a case that is theirs: the case number, the earlier
  reference or the case's id must name a case that carries their portal
  subject.
- A case that is paid or waived has nothing to pay.
- While a payment request already stands on the case, a second one is
  refused (`payment_pending`).

## Technical

`POST /index.php/apps/dossiq/api/portal/fee/pay`, called by portaliq with a
signed `X-Portal-Subject` assertion and the body
`{reference, amount, currency, description, returnUrl}`. Answers
`201 {checkoutUrl, paymentIntentId, paymentRequestId}`, or 400 `invalid`,
401, 403, 404 `not_found`, 409 `nothing_to_pay` or `payment_pending`, 503
`payment_unavailable`. Spec: `openspec/specs/portal-contribution` (archived change `openspec/changes/archive/2026-11-29-portal-fee-pay-action`).

The page the resident returns to after paying reads the state live through
the action `feeStatus`: `POST /index.php/apps/dossiq/api/portal/fee/status`
with `{reference}` and the same assertion (`substantial`). Dossiq asks
shillinq at that moment, so "paid" shows at once rather than after the
hourly projection. Answers `200 {reference, paymentState,
paymentStateCheckedAt}` (`stale` when shillinq cannot be read), or 400, 401,
403, 404 `not_found`, 503 `payment_unavailable`.
