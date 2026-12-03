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

### Requirement: The portal reads the live payment state of the resident's own case (REQ-PFP-002)

Dossiq MUST declare the endpoint action `feeStatus` for the `citizen` and `client` audiences at `substantial` trust. The action MUST take `{reference}` under a verified `X-Portal-Subject` assertion, find the case by its case number, earlier reference or uuid only when its `portalSubject` is the asserted subject, and answer `{reference, paymentState, paymentStateCheckedAt}` read live from shillinq through `CasePaymentReader::stateOf()` (coordinator decision 29 Nov 2026, option c). The stored, hourly projected `paymentState` stays for lists only. Dossiq MUST NOT store anything for this read, and MUST answer `stale`, never a settled state, when shillinq cannot be read.

#### Scenario: the payer comes back and sees "paid" at once

- GIVEN case 2026-0042 of `subject-ref-anna` whose stored projection still says `outstanding`
- AND shillinq has captured the payment
- WHEN portaliq asks `feeStatus` for `subject-ref-anna` with reference `2026-0042`
- THEN the answer is 200 with `paymentState` `paid`

#### Scenario: an unreadable ledger is not "nothing owed"

- GIVEN shillinq is not installed or its leaf fails
- WHEN portaliq asks `feeStatus`
- THEN the answer is 200 with `paymentState` `stale`

#### Scenario: someone else's case is not found

- GIVEN case 2026-0042 belongs to another subject
- WHEN `subject-ref-anna` asks `feeStatus` for reference `2026-0042`
- THEN the answer is 404 and shillinq is not asked

#### Scenario: a session below substantial is refused

- GIVEN a portal session at trust `low`
- WHEN it asks `feeStatus`
- THEN the answer is 403 and nothing is read
