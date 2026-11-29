# portal-contribution delta: portal-fee-pay-action

## ADDED Requirements

### Requirement: A resident pays the fee of the case they filed through dossiq's pay action (REQ-PFP-001)

Dossiq MUST declare the endpoint action `payFee` for the `citizen` and `client` audiences at `substantial` trust. The action MUST take portaliq's server-built body `{reference, amount, currency, description, returnUrl}` under a verified `X-Portal-Subject` assertion, find the case by its case number, earlier reference or uuid only when its `portalSubject` is the asserted subject, raise a `leges` payment request on that case through shillinq's payment leaf as `app:dossiq`, and answer `{checkoutUrl, paymentIntentId}`. Dossiq MUST NOT compute or store the amount itself.

#### Scenario: the resident's own case gets a checkout

- GIVEN case 2026-0042 with `portalSubject` `subject-ref-anna` and payment state `outstanding`
- WHEN portaliq forwards `payFee` for `subject-ref-anna` with reference `2026-0042` and amount `25.00` EUR
- THEN shillinq is asked to raise a `leges` request of 25.00 EUR on that case
- AND the answer carries shillinq's checkout address and payment intent id

#### Scenario: the resident comes back to the portal page after paying

- GIVEN portaliq forwards `payFee` with the `returnUrl` of the portal request page on this instance
- WHEN shillinq is asked to raise the request
- THEN the request carries that `returnUrl`, so the payment provider sends the resident back to that page (shillinq REQ-RPL-008)

#### Scenario: someone else's case is not found

- GIVEN case 2026-0042 belongs to another subject
- WHEN `subject-ref-anna` asks to pay reference `2026-0042`
- THEN the answer is 404 and nothing is raised

#### Scenario: a paid case has nothing to pay

- GIVEN the case's payment state is `paid`
- WHEN the resident asks to pay
- THEN the answer is 409 `nothing_to_pay` and nothing is raised

#### Scenario: without the finance app nobody is sent to pay

- GIVEN shillinq is not installed, refuses dossiq the `payment.request` action, or returns no checkout link
- WHEN the resident asks to pay
- THEN the answer is 503 `payment_unavailable`

#### Scenario: a session below substantial is refused

- GIVEN a portal session at trust `low`
- WHEN it forwards `payFee`
- THEN the answer is 403 and nothing is read or raised
