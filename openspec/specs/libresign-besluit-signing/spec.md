# libresign-besluit-signing Specification

## Purpose

Provide a concrete, LibreSign-backed implementation of the beschikking pipeline's
`SigningAdapterInterface` so beschikkingen (decisions/rulings) can be digitally signed inside the
platform, with signer identity resolved from mandaat-authorised actors, LibreSign's status
vocabulary mapped onto dossiq's own pending/signed/declined outcomes, signed files persisted
through the existing zaakdossier storage path, and a clean, non-breaking fallback when LibreSign
is not installed.

## Requirements

### Requirement: A document is signed through filinq

Asking for a decision's signature SHALL raise filinq's `DocumentSigningRequestedEvent` with source
app `dossiq`, the decision as subject, its file as document, the signer's Nextcloud user id and
the signature level configured in `signing.level` (SES, AdES or QES; SES otherwise). It SHALL
answer HTTP 202 and leave the decision's status unchanged, with `signing.state = requested` and
filinq's request id. While a request is open a second one SHALL be refused (409). When filinq is
not installed or does not take the request, the answer SHALL be 503 and nothing SHALL be written.

#### Scenario: Filinq takes the request
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleServiceTest.php::testAskingForTheSignatureLeavesTheDecisionWaiting (phpunit)

- **GIVEN** an approved decision and filinq installed
- **WHEN** its signature is asked for
- **THEN** filinq's request event SHALL carry the decision id, the signer and the configured level
- **AND** the decision SHALL keep its status and carry `signing.state = requested`

#### Scenario: Filinq is absent
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleServiceTest.php::testWithoutFilinqTheSignatureIsRefused + tests/Unit/Controller/BeschikkingControllerTest.php::testOndertekenAnswersAcceptedOrUnavailable (phpunit)

- **GIVEN** filinq does not take the request
- **WHEN** the signature is asked for
- **THEN** the answer SHALL be `signing_unavailable` (503) and the decision SHALL be unchanged

### Requirement: A signing request that ends unsigned is shown as not concluded

When filinq concludes a request dossiq raised, a `signed` conclusion SHALL move the decision to
signed, with the signature level, filinq's request id and the signed document. A `declined`,
`cancelled` or `expired` conclusion SHALL set `signing.state = not-concluded` with filinq's status
as `signing.outcome`, leave the decision's status unchanged and allow a new request. A conclusion
for a request the decision is not waiting on SHALL change nothing. A conclusion SHALL be written as
the background service account, never as the signed-in user. With no usable service account it SHALL
NOT be written by any other identity: the decision keeps `signing.state = requested` and an error
naming the decision and the signing request SHALL be logged.

#### Scenario: Filinq's request expires
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleServiceTest.php::testARequestThatEndsUnsignedIsShownAsNotConcluded (phpunit)

- **GIVEN** a decision waiting on a signing request
- **WHEN** filinq concludes it `expired` after `signing_request_expiry_days`
- **THEN** the decision SHALL show `signing.state = not-concluded` and `signing.outcome = expired`
- **AND** its signature MAY be asked for again

#### Scenario: No usable service account
@e2e exclude covered by tests/Unit/Listener/SigningConcludedListenerTest.php::testWithoutAServiceAccountNothingIsWrittenAndTheDecisionIsNamed (phpunit)

- **GIVEN** a decision waiting on a signing request and no usable background service account
- **WHEN** filinq concludes the request
- **THEN** nothing SHALL be written, and the decision SHALL still read `signing.state = requested`
- **AND** an error naming the decision and the signing request SHALL be logged

#### Scenario: Filinq's request is signed
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleServiceTest.php::testFilinqsSignedRequestSignsTheDecisionWithItsDocument (phpunit); filinq's conclusion arrives as an event, which a unit run delivers to the recorder directly

- **GIVEN** a decision waiting on a signing request
- **WHEN** filinq concludes it `signed`
- **THEN** the decision SHALL be signed and its file SHALL be filinq's signed document

### Requirement: The audit packet says when no validation report is available

The audit packet of a signed decision SHALL contain a `validatierapport.json` that says no
validation report is available and names filinq's signing request, rather than a report nobody
produced.

#### Scenario: A decision signed through filinq is exported
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleServiceTest.php::testTheAuditPacketSaysNoValidationReportIsAvailable (phpunit)

- **GIVEN** a decision signed through filinq
- **WHEN** its audit packet is exported
- **THEN** `validatierapport.json` SHALL hold `available: false` and the signing request id

### Requirement: The signed document comes back onto the case (REQ-CRS-31)

When a signature request completes, the signed PDF SHALL be filed on the case as a new document version, and the decision SHALL point at the signed version.

Rows: `4.12` (dossiq matrix).

#### Scenario: A signed decision
@e2e exclude needs LibreSign and a signer; the signed outcome is recorded by lib/Service/Signing/SigningConclusionRecorder.php
- **GIVEN** a decision sent for signing
- **WHEN** the signer signs it
- **THEN** the case documents hold the signed PDF and the decision refers to it
