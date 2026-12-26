# stuf-zkn-outbound Specification

## Purpose
Send case data to another zaaksysteem over StUF-ZKN: build the envelopes, keep payloads within their limit and handle credentials securely.

@e2e exclude The StUF-ZKN/BG outbound gateway is a SOAP integration engine: envelope construction (Lk01/Lk02/Lv01/Du01), Bv01/La01/Fo02 response parsing, WSSE-from-vault, HTTPS-only + mTLS transport, circuit-breaker thresholds, retry scheduling and contact-betrokkene mapping are all backend behaviours proven by the Vitest-free PHPUnit unit suite (`StufMessageBuilderOutboundTest`, `StufMessageParserTest`, `CircuitBreakerServiceTest`, `ContactBetrokkeneMapperTest`) and, where a live peer is required, by the env-gated live-e2e + Newman jobs that talk to a seeded zaaksysteem. There is no dossiq-only browser surface that drives a real StUF round-trip without an external zaaksysteem endpoint installed; the two admin read-only views (StufEndpoints, StufAuditLog) only render what the backend persists. Mirrors the `zgw-autorisaties-api` (Newman/PHPUnit, no Playwright UI) precedent.

**Who performs each requirement (decision 193).**

Dossiq keeps this spec: it states what dossiq needs of a StUF-ZKN zaaksysteem. Since decision 193
(change `stuf-onto-integriq`) dossiq sends no StUF itself; integriq's StUF-ZDS case client does,
asked with `StufZdsCaseRequestedEvent` (integriq spec `stuf-zds-case-client`). Each requirement
below therefore names its performer. Where integriq performs it, integriq's spec carries the
behaviour and this requirement is what dossiq relies on; it does not restate it.

| Requirement | Performed by | Where |
| --- | --- | --- |
| Outbound envelope construction | integriq | `stuf-zds-case-client` "Case message construction" (`StufZdsMessageBuilder`, writes `<stuf:functie>`) |
| Document payload limit | integriq | "Case message construction"; dossiq may pass `payloadLimitBytes` on the request |
| Secure credential handling | integriq | "Credentials stay encrypted": the integriq source's broker credential, not a dossiq vault |
| Secure transport | integriq | "Secure transport" |
| Response parsing | integriq | "Response reading" |
| Synchronous zaak query | integriq | "Case operations" (`geefZaakdetails`, answered at once) |
| Zaak identificatie allocation | integriq | "Case operations" (`genereerZaakIdentificatie`) |
| Free message templates | integriq | "Case message construction" (template-named Du01) |
| Outbound audit log | integriq | "Every case message is audited": integriq's message row; dossiq keeps no `stufMessage` rows for outbound |
| Bidirectional mapping | dossiq | `zaaksysteemMapping` stays case data in dossiq (`register.d/80-stuf-zkn-outbound.json`) |
| Circuit breaker and retry | integriq | "Circuit breaker and retry" |
| Needs-input escalation | dossiq | `StufZdsCaseConcludedListener` + `NeedsInputDispatcher` on integriq's failed conclusion |
| Outbound orchestration | integriq | "Case operations" and "Case messages are a cross-app command" |
| Outbound REST surface | dossiq | `StufController` (admin views, `POST /api/stuf/outbound` through `StufIntegriqBridge`) |
| Async confirmation | integriq | "Asynchronous confirmations conclude the message" |
| Outbound StUF goes through integriq | dossiq | `StufIntegriqBridge` |
| Confirmations go to integriq only | integriq | dossiq exposes no confirmation route (`StufWireBelongsToIntegriqTest`) |
| A failed message still reaches the administrators | dossiq | `StufZdsCaseConcludedListener` |

## Requirements
### Requirement: Outbound envelope construction

The system SHALL construct StUF 0310 SOAP 1.1 envelopes for the outbound
message set (Lk01 creeerZaak, Lk02 actualiseerZaak, Lv01 geefZaakDetails, Du01
genereerZaakIdentificatie and Du01 vrijBericht) from a dossiq `case` and the
target endpoint, with a `zkn:`-namespaced stuurgegevens block carrying a fresh
26-character ULID-like referentienummer and a millisecond-precise
Europe/Amsterdam tijdstipBericht. The outbound methods SHALL live on the same
`StufMessageBuilder` as the existing inbound builders, without regressing the
inbound builder behaviour.

#### Scenario: Lk01 carries stuurgegevens, zaaktype and WSSE
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **GIVEN** an endpoint with a `zaaktypeMappings` entry for the case type
- **WHEN** `buildLk01CreeerZaak` is called for that case
- **THEN** the envelope MUST contain `<stuf:berichtcode>Lk01</stuf:berichtcode>`, `<stuf:functie>creeerZaak</stuf:functie>`, the mapped `<zkn:omschrijving>` zaaktype, the `zkn`/`stuf`/`bg`/`wsse` namespace declarations, and a `<wsse:Security>` UsernameToken header

#### Scenario: Unmapped zaaktype is rejected before send
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** `buildLk01CreeerZaak` is called for a case type absent from the endpoint's `zaaktypeMappings`
- **THEN** the builder MUST throw `ZaaktypeNotMappedException` before any envelope is produced

### Requirement: Document payload limit

The system SHALL reject an Lk01 build whose attached documents exceed the
configured pre-base64 payload ceiling, and SHALL base64-encode included
documents without line wrapping.

#### Scenario: Oversized payload is rejected
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** included documents exceed the configured pre-base64 limit
- **THEN** the builder MUST throw `PayloadTooLargeException`

### Requirement: Secure credential handling

The system SHALL never persist WSSE passwords or mTLS certificate blobs in the
schema; only a vault reference is stored, resolved at send time. Vault-backed
app-config keys MUST stay within Nextcloud's 64-character app-config key limit.

#### Scenario: WSSE password resolved from the vault at send time
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **GIVEN** an endpoint whose `authenticatie.wachtwoordKluisRef` resolves to a stored secret
- **WHEN** an outbound envelope is wrapped
- **THEN** the `<wsse:Password>` MUST contain the resolved secret and the app-config key used to resolve it MUST be at most 64 characters

### Requirement: Secure transport

The system SHALL transport envelopes over HTTPS only, with server certificate
verification always enabled, loading the mTLS client certificate from the vault
reference; if the reference is set but the certificate cannot be loaded the
call MUST fail rather than fall back to anonymous transport.

#### Scenario: Non-HTTPS endpoint is refused
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** an endpoint URL does not start with `https://`
- **THEN** the HTTP client MUST refuse to send and return a permanent `TRANSPORT_NON_HTTPS` fout

### Requirement: Response parsing

The system SHALL parse Bv01 bevestigingen (crossRefnummer + optional
server-allocated zaakIdentificatie), La01 antwoorden (geefZaakDetails) and Fo02
foutberichten (code, omschrijving, details, transient/permanent classification)
without resolving external XML entities.

#### Scenario: Bv01 yields crossRefnummer and zaakIdentificatie
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** a Bv01 envelope is parsed
- **THEN** the parser MUST return the `crossRefnummer` and the server-allocated `zaakIdentificatie` when present

### Requirement: Synchronous zaak query

The system SHALL support a synchronous Lv01 geefZaakDetails round-trip that
returns the hydrated zaak (identificatie, omschrijving, dates, statussen,
betrokkenen) and raises a timeout when no answer arrives within the deadline.

#### Scenario: geefZaakDetails returns a hydrated zaak
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** the zaaksysteem answers an Lv01 with a La01
- **THEN** the adapter MUST return the parsed zaak object

### Requirement: Zaak identificatie allocation

The system SHALL pre-allocate a zaak identificatie via a Du01
genereerZaakIdentificatie round-trip when the endpoint's strategy is `vooraf`,
and persist an anticipatory case→zaak mapping.

#### Scenario: vooraf strategy pre-allocates an id
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **GIVEN** an endpoint whose `zaakIdentificatieStrategie` is `vooraf`
- **WHEN** `creeerZaak` runs
- **THEN** a Du01 genereerZaakIdentificatie MUST be sent before the Lk01

### Requirement: Free message templates

The system SHALL support endpoint-registered free-message (vrijBericht) Du01
templates, validating that the named template exists and that all its mandatory
fields are present before sending.

#### Scenario: Unknown template is rejected
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** `vrijBericht` is called with a name not registered on the endpoint
- **THEN** the builder MUST throw `VrijBerichtNotRegisteredException`

### Requirement: Outbound audit log

The system SHALL persist one append-only `stufMessage` row per outbound
envelope (and per inbound reception), recording the full envelope XML, HTTP
status, duration, retry history, lifecycle status, and a generic source-ref
(`sourceEntity`/`sourceId`/`relatedCaseId`) back to the dossiq entity that
triggered it.

#### Scenario: Outbound send is logged
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** an outbound envelope is sent
- **THEN** a `stufMessage` row MUST be persisted with `direction=outbound`, the `referenceNumber`, and the source-ref of the originating case

### Requirement: Bidirectional mapping

The system SHALL maintain a `zaaksysteemMapping` linking a dossiq entity
(`sourceEntity` ∈ {case, contact} + `sourceId`, plus `caseId` for case mappings)
to its external zaaksysteem identifier, reused idempotently across retries and
updates.

#### Scenario: Contact mapping is reused on retry
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **GIVEN** a contact already mapped to an external betrokkene for an endpoint
- **WHEN** the mapper resolves the same contact again
- **THEN** it MUST reuse the existing mapping rather than create a duplicate

> **The case half is implemented; the contact half is not.**
> `StufCaseMappingStore` writes and reuses `sourceEntity: 'case'` rows and runs on
> the live outbound path. The contact half was `ContactBetrokkeneMapper`, which
> nothing ever constructed, and it was retired on 2026-09-18 rather than left
> dark. Two things have to be settled before it comes back:
>
> 1. **There is no outbound `npsLv01`.** `findOrCreateBetrokkene()` took a lookup
>    callable performing a geefBetrokkene query, and the only Lv01 this app builds
>    is `zakLv01` (geefZaakDetails). `StufController` *handles* an inbound
>    `npsLv01`; nothing *sends* one. Without it, the mapper's own question — does
>    this zaaksysteem already know this person — cannot be asked.
> 2. **The betrokkene entries on the outbound path carry no dossiq contact id.**
>    `StufMessageBuilder` embeds `<bg:inp.bsn>` inline per betrokkene, and the
>    entries it iterates are built by `StufMessageParser` with `role` and `bsn`
>    only. A mapping row keyed on an empty `sourceId` is worse than no row.
>
> When both are settled, generalise `StufCaseMappingStore`'s identity to take the
> entity rather than reintroducing a second near-identical store: the retired
> mapper duplicated `find()` and `persist()` line for line and differed in two
> string literals.

### Requirement: Circuit breaker and retry

The system SHALL isolate a failing endpoint behind a per-endpoint circuit
breaker that opens after a failure threshold and resets after a cooldown, and
SHALL retry transient failures on an exponential-backoff schedule via an
on-demand background job that reuses the same referentienummer. Circuit-breaker
app-config keys MUST stay within the 64-character limit.

#### Scenario: Threshold failures open the circuit
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** an endpoint accrues the failure threshold of consecutive failures
- **THEN** the breaker MUST open, `checkEndpoint` MUST return false, and a needs-input event MUST be raised

#### Scenario: Transient send schedules a retry
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** an outbound send fails transiently
- **THEN** a `StufRetryJob` MUST be queued carrying the same `stufMessageId`

### Requirement: Needs-input escalation

The system SHALL escalate non-recoverable conditions (circuit open, permanent
error, timeout) as a structured log line plus a best-effort Nextcloud admin
notification, never throwing from the dispatcher.

#### Scenario: Permanent error notifies admins
@e2e exclude covered by tests/Unit/Listener/StufZdsCaseConcludedListenerTest.php::testAFailureNotifiesWithItsSubject and tests/Unit/Service/Stuf/NeedsInputDispatcherTest.php::testEveryAdminIsNotified (phpunit)

- **WHEN** an outbound send fails permanently
- **THEN** a needs-input event MUST be logged and an admin notification attempted

### Requirement: Outbound orchestration

The system SHALL orchestrate each operation end-to-end (circuit check → build →
audit-log → send → parse → status transition → mapping persist → retry/escalate)
behind a single adapter service.

#### Scenario: creeerZaak orchestrates the full round-trip
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** `creeerZaak` is called for a reachable endpoint that confirms with a Bv01
- **THEN** the adapter MUST return success, the audit row MUST transition to `bevestigd`, and a case→zaak mapping MUST be persisted

### Requirement: Outbound REST surface

The system SHALL expose admin-gated REST endpoints to list configured endpoints
(with circuit-breaker health), query the audit log, and send a vrijBericht. The
inbound SOAP reception is integriq's (see "Confirmations go to integriq only").

#### Scenario: Endpoint listing is admin-gated
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **WHEN** an unauthenticated client calls `GET /api/stuf/endpoints`
- **THEN** the request MUST be rejected (not 404), and an authenticated admin MUST receive the endpoint list with a `health` block per endpoint

### Requirement: Async confirmation

The system SHALL accept an asynchronous inbound confirmation at a WSSE-verified
public webhook, persist it as an inbound `stufMessage`, and when it is a Bv01
transition the matching outbound row (by crossRefnummer) to `bevestigd`.

#### Scenario: Bv01 confirms the matching outbound row
@e2e exclude retired in dossiq: performed by integriq (stuf-zds-case-client), proven by integriq's own tests; dossiq sends no StUF since decision 193

- **GIVEN** an outbound row awaiting confirmation
- **WHEN** a WSSE-valid Bv01 arrives whose crossRefnummer matches its referentienummer
- **THEN** the outbound row MUST transition to `bevestigd`

### Requirement: Outbound StUF goes through integriq

Dossiq SHALL NOT send StUF itself. An outbound message SHALL be asked of integriq with
`StufZdsCaseRequestedEvent` on the integriq source the endpoint names in `integriqSource`. An
endpoint without one SHALL be refused (400) with nothing sent; integriq not answering SHALL be
reported as unavailable (503), never as sent.

#### Scenario: A vrij bericht is sent by integriq
@e2e exclude covered by tests/Unit/Service/Stuf/StufIntegriqBridgeTest.php::testAVrijBerichtIsAskedOfIntegriq (phpunit)

- GIVEN an endpoint with `integriqSource` src-9
- WHEN an administrator sends vrijBericht meldBesluit
- THEN integriq receives a vrijBericht request for src-9 and its result is the answer

#### Scenario: Integriq disabled
@e2e exclude covered by tests/Unit/Controller/StufControllerCoverageTest.php::testOutboundWithIntegriqAwayIsA503 and tests/Unit/Service/Stuf/StufIntegriqBridgeTest.php::testWithoutIntegriqNothingIsSent (phpunit)

- GIVEN integriq is not installed or does not answer
- WHEN an administrator sends a vrij bericht
- THEN the answer is 503 INTEGRIQ_UNAVAILABLE

### Requirement: Confirmations go to integriq only

Integriq SHALL receive the zaaksysteem's asynchronous confirmations on its own
`/api/stuf-zkn/confirmations`. Dossiq kept `/api/stuf/inbound` and `/api/stuf/inkomend` as
forwarders for one release; from the release after that one dossiq SHALL serve neither URL and
SHALL hold no confirmation forwarder.

#### Scenario: The old confirmation URL is not dossiq's
@e2e exclude covered by tests/Unit/Architecture/RetiredSurfacesStayGoneTest.php::testTheRetiredStufUrlsAreNotRoutedAndTheAdminRoutesRemain (phpunit)

- GIVEN the release after the forwarding release is installed
- WHEN the route table is read
- THEN neither /api/stuf/inbound nor /api/stuf/inkomend is routed, and the admin REST routes
  /api/stuf/endpoints, /api/stuf/messages and /api/stuf/outbound remain

### Requirement: A failed message still reaches the administrators

When integriq concludes a message dossiq asked for as failed, dossiq SHALL notify its
administrators with the Notifier subject it used before: CIRCUIT_OPEN as stuf_circuit_open,
TIMEOUT as stuf_timeout, anything else as stuf_permanent_error.

#### Scenario: A permanent failure
@e2e exclude covered by tests/Unit/Listener/StufZdsCaseConcludedListenerTest.php::testAFailureNotifiesWithItsSubject (phpunit)

- GIVEN integriq concludes a dossiq vrijBericht with fout StUF064
- WHEN the conclusion is dispatched
- THEN the administrators get a stuf_permanent_error notification naming the endpoint
