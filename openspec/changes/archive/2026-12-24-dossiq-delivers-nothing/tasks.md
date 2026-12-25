# Tasks — dossiq delivers nothing: extraction of outbound delivery to integriq

## Phase 1: Besluitvorming publication via the ADR-041 seam (this PR)

- [x] Dispatch `OCA\Integriq\Event\DeliveryRequestedEvent` from `PublicationService::publish()`
      (FQN-string `class_exists()` guard; fail-closed refusal recorded when integriq is absent,
      the dispatch throws, the event is unhandled, or zero subscriptions match).
- [x] Record the delivery outcome (`requested` / `unrouted` / `refused` + correlationId, eventId,
      requestedAt) in the publication entry's `delivery` block; never roll back the publication.
- [x] Add `lib/Listener/DeliveryConcludedListener.php`: filter `getSourceApp() === 'dossiq'`,
      terminal statuses only, correlation-id matched, idempotent projection onto the case.
- [x] Register the listener in `ListenerRegistrar` by FQN string, guarded on integriq's event class.
- [x] Declare `publications` + `publishedAt` on the `case` schema in `dossiq_register.json` AND
      `dossiq_mock_register.json` (closes the silent-drop defect: OpenRegister stripped both fields
      on every save since the service shipped).
- [x] Test stubs `tests/Stubs/Integriq/Event/{DeliveryRequestedEvent,DeliveryConcludedEvent}.php`
      mirroring integriq's real constructor signatures verbatim; bootstrap wiring.
- [x] Unit tests: refusal on not-handled, refusal on dispatch-throw, unrouted on zero matches,
      requested with correlationId persisted, terminal projection (delivered + abandoned),
      provenance filter, idempotency, no-match warning path.

## Phase 2: StUF-ZKN outbound re-point — done

> 29 Nov 2026: delivered by decision 193 and the archived change `stuf-onto-integriq`; each task
> below says where. The blocker text that follows is kept as the record of why it was staged.

Blocked on: **endpoint + vault credential migration design** (dossiq stores `stufEndpoint` register
objects with `vault://` references resolved via `IAppConfig` keys `stuf.vault.<sha256>`; integriq
sources resolve credentials through the OpenRegister broker (`authentication.credentialRef`) — the
migration needs a repair step mapping one onto the other, and secrets cannot be copied blind).
NOT blocked on wave-3: integriq's StufZkn bridge is seam-based (`StufZknProviderInterface`), not the
legacy runner.

### Ruling 2026-09-12: re-point through integriq, do not retire

These four verbs were listed for retirement as dead capability. Measured against integriq before
acting, and the premise does not hold in the direction that matters. Under `openconnector/lib/`,
`creeerZaak`, `actualiseerZaak`, `geefZaakDetails` and `vrijBericht` appear in **zero** files, and
`genereerZaakIdentificatie` only in a spec scenario. The outbound ZKN translator emits a bare
`zakLk01` kennisgeving and writes no `<stuf:functie>` element at all, so it cannot distinguish
`creeerZaak` from `actualiseerZaak`, which this app's own spec requires as an explicit SHALL. Its
`Lv01` code is StUF-BG person and address lookups, unrelated to `geefZaakDetails`. Retiring here and
citing integriq would have moved four requirements onto an app that implements roughly one of them.

The ruling is that **the specs stay in dossiq, and dossiq configures integriq as the leaf providing
the capability instead of carrying its own transport.** dossiq keeps stating what it needs of a
StUF-ZKN zaaksysteem; it stops owning the SOAP client, the circuit breaker, the vault and the retry
job. The gap that exposes is integriq's to close, and it is named below rather than left for
whoever deletes the code to discover.

- [x] Re-point `creeerZaak` and `actualiseerZaak` through the ADR-041 delivery seam, the same
      `DeliveryRequestedEvent` path phase 1 already uses for publication. These are the two integriq
      can carry today, as a `zakLk01` kennisgeving.
      > Done another way (decision 193, archived change `stuf-onto-integriq`, re-verified
      > 29 Nov 2026): the seam is integriq's `StufZdsCaseRequestedEvent`, a cross-app command
      > with a synchronous result slot, not `DeliveryRequestedEvent`. integriq's
      > `StufZdsCaseRequestedListener` routes `creeerZaak` (zakLk01) and `actualiseerZaak`
      > (zakLk02) to `StufZdsCaseClient`. dossiq's own senders are deleted and it has no
      > caller of either verb; a caller asks through `StufIntegriqBridge`'s event.
- [ ] (moved to ConductionNL/dossiq#10392 on archive, 24 Dec 2026) When a municipality's zaaksysteem needs dossiq's case updates over StUF-ZDS (the first
      production caller of a case update): ask integriq for `updateZaak` and pass the case's old
      values as `previous`, so integriq skips its `geefZaakdetails` round trip, and ask for
      `actualiseerZaakstatus` for a status change. Both are on integriq `development` since
      integriq#4616 (change `stuf-zds-1-2-case-updates`, ZDS 1.2 messages); `actualiseerZaak`
      is now a deprecated name of `updateZaak`. Moved here from that change's follow-up 4.1
      (10 Dec 2026, ovf-a5): dossiq sends no case update today (only `vrijBericht` through
      `StufIntegriqBridge`), so there was nothing to add `previous` to.
- [x] **integriq-side prerequisite:** teach the outbound ZKN translator to write `<stuf:functie>`,
      so a create and an update are distinguishable on the wire. Until this lands, re-pointing the
      two verbs above silently collapses them into one message.
      > Met: integriq `StufZdsMessageBuilder` writes `<stuf:functie>` from the message head's role
      > (`creeerZaak`, `actualiseerZaak`), and `StufZdsOutbound` reads it back for the SOAPAction.
- [x] **integriq-side prerequisite:** a synchronous Lv01 `geefZaakDetails` round-trip and a Du01
      `genereerZaakIdentificatie` round-trip. Both are request and response rather than
      fire-and-forget, so they do not fit `DeliveryRequestedEvent` as it stands and need their own
      seam.
      > Met: `StufZdsCaseClientInterface::geefZaakdetails()` and `::genereerZaakIdentificatie()`
      > (Di02/Du02), sent by `StufZdsOutbound::sendQuestion()`, which concludes the row at once;
      > the same `StufZdsCaseRequestedEvent` carries them (its result slot is the answer).
- [x] Re-point `geefZaakDetails` and `genereerZaakIdentificatie` once that seam exists. Do NOT
      delete dossiq's implementations before then: they are the only implementations the fleet has.
      > The seam exists (above), and dossiq's implementations went with `stuf-onto-integriq`
      > (StufAdapterService, StufMessageBuilder, StufMessageParser deleted). Nothing in dossiq asks
      > for either today; `StufIntegriqBridge` is where a caller would.
- [x] Re-point `StufController::outbound()` (`vrijBericht`) at integriq's `stuf_message` intake via
      the delivery seam or `StufZknSyncService`, keeping the admin surface read-only views.
      > Done in `stuf-onto-integriq`: `StufController::outbound()` asks
      > `StufIntegriqBridge::vrijBericht()`, which dispatches `StufZdsCaseRequestedEvent` on the
      > endpoint's `integriqSource`; unanswered is unavailable, never sent. Tests:
      > `tests/Unit/Service/Stuf/StufIntegriqBridgeTest.php`, `tests/Unit/Controller/StufControllerCoverageTest.php`.
- [x] Repair step: migrate `stufEndpoint` objects to integriq `source` objects
      (`type=stuf-zkn`) with broker credential refs; keep `zaaksysteemMapping` (case↔extern id) in
      dossiq — it is case data.
      > Superseded by `stuf-onto-integriq` (re-verified 29 Nov 2026): `stufEndpoint` 1.1.0 names
      > the integriq source it sends through in `integriqSource`, which the administrator links,
      > rather than dossiq writing `source` objects into integriq's register (ADR-022/066 forbid
      > that) or copying secrets (the blocker above: re-entered or brokered, never copied blind).
      > An endpoint without one is refused with nothing sent (spec "Outbound StUF goes through
      > integriq"), and the endpoint list reads whether it is linked. `zaaksysteemMapping` stays in
      > dossiq (`register.d/80-stuf-zkn-outbound.json`).
- [x] Delete the outbound half of `lib/Service/Stuf/` (`StufOutboundTransport`, `StufHttpClient`,
      `CircuitBreakerService`, `StufVaultService`, `NeedsInputDispatcher`, `StufRetryJob`) once
      nothing references it; the inbound responder half stays until its own extraction is ruled on.
      > Deleted in `stuf-onto-integriq` (`StufOutboundTransport`, `StufHttpClient`,
      > `CircuitBreakerService`, `StufRetryJob`, ...); `StufVaultService` went with the provider
      > half. `NeedsInputDispatcher` stays on purpose: it is how integriq's failed conclusion
      > reaches the administrators (`StufZdsCaseConcludedListener`, spec "A failed message still
      > reaches the administrators"). `tests/Unit/Architecture/StufWireBelongsToIntegriqTest.php`
      > keeps the wire out of dossiq.
- [x] Keep `openspec/specs/stuf-zkn-outbound/spec.md` in dossiq, and record in it which party now
      performs each requirement. The orchestration, circuit breaker, retry and credential clauses
      describe behaviour dossiq still depends on, so they change owner rather than cease to exist,
      and integriq's `stuf-zkn-bridge` spec should reference them rather than restate them.
      > Done 29 Nov 2026: the spec's Purpose carries a table naming the performer of each of its
      > 18 requirements and, for integriq's, the requirement of integriq's `stuf-zds-case-client`
      > spec that carries it.

## Phase 3: Notificaties + webhooks re-point: done

Blocked on: **integriq subscription provisioning** (the ZGW notificaties fan-out is per-abonnement
callback URLs stored as register objects; re-pointing needs either integriq's `notificaties` action
kind fed per-callback, or a delivery-request per callback — the mapping is a design decision for
the integriq side, tracked in `absorb-dossiq-deliveries` phase 2).

- [x] Re-point `ZgwService::publishNotification()` through the delivery seam
      (`deliveryKind: 'zgw-notificatie'`); retire `NotificatieService`'s raw Guzzle client and one
      of the two duplicated SSRF CIDR lists.
      Done per the 29 Nov 2026 decisions (per-callback routing (a), abonnement auth (a)):
      `NotificatieService` asks Integriq for a Source of its own per abonnement
      (`SourceRequestedEvent::forRecord('abonnement-<uuid>', <auth>)`, integriq#4150) and raises one
      `DeliveryRequestedEvent` per abonnement whose payload is only `{targetSource, body}`; the
      Guzzle client is gone and the callback no longer passes `OutboundUrlGuard` (Integriq judges
      the host with Nextcloud's remote-host rule where it makes the Source). Tests:
      `tests/Unit/Service/NotificatieServiceTest.php`; the notification rows left
      `OutboundCallersTest`/`OutboundRefusalCasesTest`.
- [x] Re-point `Actions/CallWebhookHandler` (slug-resolved webhooks) through the seam
      (`deliveryKind: 'webhook'`); retire `Transitions/WebhookHandler` (inline-URL, no SSRF guard)
      outright — flows configure the URL on the integriq subscription instead.
- [x] E2E: `tests/e2e/spec-coverage/integrations-and-flows.spec.ts` asserts the webhook action
      vocabulary — update alongside the retirement.
      Both handlers are gone (webhook-steps-through-integriq) and the spec file no longer names
      any webhook action vocabulary (checked 29 Nov 2026), so nothing is left to update.

## Phase 4: Dormant/mocked transports — staged

Blocked on: **no production transport exists to move** (Berichtenbox has only `MockAdapter`;
`LogZgwExternalAdapter` returns synthetic `PUSH_DEFERRED`; DSO-LV production needs OAuth2 + OIN
PKIoverheid mTLS that was never built). These are integriq build-out items, not extractions.

Re-verified 2026-09-09 against `development`. The Berichtenbox half is not waiting on
anyone's code. A MijnOverheid transport needs a Logius aansluiting — credentials issued to
the municipality — and a PKIoverheid certificate on the OIN behind it. Both are procurement
with a lead time, so this phase stays open on a purchase order rather than on a branch, and
should not be read as unfinished engineering. `BerichtenboxReadStatusJob` was removed on
2026-10-08: Logius Berichtenbox has no read status (integriq spec `berichtenbox-client`), so
there is nothing for a cron to poll.

- [ ] (moved to ConductionNL/dossiq#10392 on archive, 24 Dec 2026) When a real MijnOverheid transport is commissioned: build it as an integriq provider quintet
      (controller + provider seam + sync service + `*_message` schema + retry job, the
      IwmoIjw/StufZkn pattern); dossiq keeps `BerichtenboxRoutingService` (channel choice is
      domain) and calls through the delivery seam.
- [x] Also fix en route: `BerichtenboxReadStatusJob` is not registered in `appinfo/info.xml`.
      Resolved 2026-10-08 by removing it: the Berichtenbox has no read status to poll.
      Re-verified 2026-09-10: still unregistered, and DELIBERATELY so rather than by oversight.
      The class docblock at `lib/BackgroundJob/BerichtenboxReadStatusJob.php:9-28` now says why,
      in the words the audit needed: integriq ships only `BerichtenboxClientMock`, so scheduling
      it today would poll a mock daily and write back a read status the mock invents, and a cron
      that appears to confirm citizens are reading post no instance has sent is worse than no
      cron. The open item is therefore "register it in the same change that binds a real
      transport", not "fix a dead cron".
- [ ] (moved to ConductionNL/dossiq#10392 on archive, 24 Dec 2026) When cross-municipality ZGW push activates: bind `ZgwExternalAdapterInterface` to an
      integriq source (`zgw-external`) instead of a local HTTP client.
- [ ] (moved to ConductionNL/dossiq#10392 on archive, 24 Dec 2026) DSO-LV: land production auth (OAuth2 + PKIoverheid mTLS) on integriq's `dso-omgevingsloket`
      source config; `DsoLvAuthService` retires.

## Phase 5: Shillinq billing export

Decision 174 (10 Oct 2026, Q-dossiq-L11-1): a shillinq `CustomerMaster` carries the dossiq tenant
id as its external reference. Shillinq defines the command (ADR-041), and its listener drafts the
invoice through the path its time intake already uses, or refuses in a way dossiq records.

- [x] shillinq defines `BillablePeriodClosedEvent` (its repo, its openspec: change
      `billable-period-becomes-an-invoice`, REQ-UMB-005; paired shillinq PR). Its listener drafts a
      usage `BillableInvoice` for the one customer whose `externalReference` is the tenant id, and
      refuses when none or more than one carries it.
- [x] `ShillinqIntegrationService::exportInvoice()` dispatches it (class-guarded by name, fail-closed:
      absent shillinq, no listener, a throwing dispatch and a refusal all answer `success: false`);
      the blocking `sleep()` retry loop and the bearer-token HTTP client retire, and so does the
      `SaasServiceRegistrar` factory that read `shillinq_base_url` / `shillinq_api_key`. A refusal
      is recorded on the tenant's audit trail (`procest.tenant.invoice.refused`, the reason in
      `resource`) and returned as the month's `error`, so the events stay unbilled.
      Tests: `tests/Unit/Service/ShillinqIntegrationServiceTest.php` against
      `tests/Stubs/Shillinq/Event/BillablePeriodClosedEvent.php`, a verbatim copy of shillinq's class.
- [x] Live pass (decision 139): with both apps on one instance and a shillinq customer carrying a
      tenant id, run the tenant's monthly invoicing; see one draft invoice in shillinq and the
      events stamped with its id; run it again and see the same invoice; clear the reference and
      see the refusal on the tenant's audit trail.
  - 4 Dec 2026, helper-portaliq-2 (NC 34.0.6 + PostgreSQL 16, OpenRegister main, dossiq development
    ff4190ca, shillinq development 0.5.30-unstable.20261130174358, Zuiddrecht set, tenant Gemeente Waterland
    36f5a1b1): before shillinq was enabled the run answered 409 'Shillinq is not installed, so no invoice was
    drafted'; enabled with no customer carrying the tenant id, 409 'No shillinq customer carries the external
    reference'. With customer DEB-WATERLAND (externalReference = the tenant id) the 2026-12 run exported
    three events (452.40 EUR) as ONE draft BillableInvoice BIL-2026-0001 (547.40 incl. VAT), and each event
    carries that invoice's id as invoiceRef. A second run answered 'no unbilled events'; with the three
    stamps cleared, a third run answered the SAME invoice id and shillinq still holds one invoice (correlation
    tenant:period). Reference cleared + one new event: 409 refusal, and OpenRegister's audit trail holds
    procest.tenant.invoice.refused on the tenant anchor with the reason in resource.
  - Seen beside it, not this task's: (1) a month carrying a case_refund event (unitPrice -1.20, the set's
    2026-11) cannot become an invoice: shillinq refuses the line ('unitPriceCents should be at least 0';
    its BillablePeriodInvoiceService also requires quantity > 0), so a credit line needs a shillinq decision
    (queued). (2) The Zuiddrecht set's tenant had no audit anchor (no tenant object), so the refusal was
    logged and not persisted (fail-closed, REQ-TOO-006) until onboarding/initialise created the anchor;
    initialise then answered 409 because the set already wrote the onboarding steps.

## Re-verified 2026-10-10 against integriq `development` (lane L11, decision 156)

Decision 156 says a dependency in another repo is built there, not parked. So each blocker
above was measured again against integriq before anyone builds it, and one of them is already
gone:

- **The `<stuf:functie>` prerequisite is met another way.** integriq's
  `OutboundNotificationTranslator` writes `StUF:verwerkingssoort` `T` (create), `W` (update) or
  `V` (vervallen) on the object and `mutatiesoort` in the parameters. StUF 3.01 tells a
  `creeerZaak` from an `actualiseerZaak` kennisgeving by exactly that. `<stuf:functie>` belongs
  to vrije berichten (Di/Du). The 2026-09-12 reading looked at the older translator.
- **A request/response StUF call exists.** `StufZknClient::exchange()` posts with an explicit
  SOAPAction and returns the answer, and `StufZdsDocumentDelivery` already uses it for the ZDS
  identificatie round-trip. A `genereerZaakIdentificatie` Du01 call can use the same path, so
  this needs a caller, not a new seam.
- **What is really missing is the route.** `DeliveryRequestedEvent` fans out to CloudEvents
  subscriptions. No subscription target sends a StUF-ZKN kennisgeving, so a `creeerZaak`
  dispatched through the seam would reach no zaaksysteem. That target (a subscription that
  calls `StufZknSyncService::sendNotification()`) is the integriq piece to build. And since
  `creeerZaak`/`actualiseerZaak` have zero production callers in dossiq, it is worth building
  only once a municipality's zaaksysteem actually needs them.

