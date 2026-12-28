# Changelog

All notable changes to Dossiq are documented in this file.

## [Unreleased]

### Removed

- BREAKING, `drop-renamed-alias-routes`: the procedure-named API addresses that stayed routed after `ui-facing-names-are-generic` are gone. Call the generic address instead; the answer is the same. A removed GET address now falls through to the app page, and a removed POST, PUT, PATCH or DELETE address is no longer routed. The payment callback keeps its old address `POST /api/dossiq/openconnector/dwangsom-payment-callback` permanently, because payment providers are configured with it. The field-inspection screen already posts to `/api/cases/{id}/checklist-results`, but a device still holding an offline queue from an older build replays to `/api/vth/cases/{id}/inspection-result`: let such devices sync before upgrading. The removed addresses and their replacements:
  - `GET /api/vth/checklists` → `GET /api/checklists`
  - `POST /api/vth/checklists` → `POST /api/checklists`
  - `PUT /api/vth/checklists/{id}` → `PUT /api/checklists/{id}`
  - `DELETE /api/vth/checklists/{id}` → `DELETE /api/checklists/{id}`
  - `POST /api/vth/cases/{id}/inspection-result` → `POST /api/cases/{id}/checklist-results`
  - `GET /api/vth/cases/{id}/inspection-results` → `GET /api/cases/{id}/checklist-results`
  - `POST /api/vth/cases/{id}/advice-requests` → `POST /api/cases/{id}/advice-requests`
  - `GET /api/vth/cases/{id}/advice-requests` → `GET /api/cases/{id}/advice-requests`
  - `GET /api/woo/reports/throughput` → `GET /api/document-review/reports/throughput`
  - `POST /api/termijn/instances` → `POST /api/deadlines/instances`
  - `GET /api/termijn/instances/{id}` → `GET /api/deadlines/instances/{id}`
  - `POST /api/termijn/instances/{id}/pauze` → `POST /api/deadlines/instances/{id}/pause`
  - `POST /api/termijn/instances/{id}/hervat` → `POST /api/deadlines/instances/{id}/resume`
  - `POST /api/termijn/instances/{id}/verleng` → `POST /api/deadlines/instances/{id}/extend`
  - `POST /api/termijn/instances/{id}/voltooi` → `POST /api/deadlines/instances/{id}/complete`
  - `GET /api/termijn/reports/open-workload-age` → `GET /api/deadlines/reports/open-workload-age`
  - `GET /api/termijn/definities` → `GET /api/deadlines/definitions`
  - `GET /api/termijn/calendar` → `GET /api/deadlines/calendar`
  - `POST /api/termijn/definities` → `POST /api/deadlines/definitions`
  - `PATCH /api/termijn/definities/{id}` → `PATCH /api/deadlines/definitions/{id}`
  - `POST /api/termijn/ingebrekestellingen` → `POST /api/notices-of-default`
  - `GET /api/termijn/ingebrekestellingen/{id}` → `GET /api/notices-of-default/{id}`
  - `GET /api/termijn/dwangsom/{id}` → `GET /api/accruing-amounts/{id}`
  - `POST /api/termijn/dwangsom/{id}/beschikking` → `POST /api/accruing-amounts/{id}/settle`
  - `POST /api/termijn/dwangsom/{id}/uitbetaling` → `POST /api/accruing-amounts/{id}/payout`
  - `POST /api/termijn/dwangsom/{id}/bezwaar` → `POST /api/accruing-amounts/{id}/objection`
  - `POST /api/termijn/dwangsom/{id}/bezwaar/heroverweging` → `POST /api/accruing-amounts/{id}/objection/reconsider`
  - `GET /api/termijn/dashboard/kpi` → `GET /api/deadlines/dashboard/kpi`
  - `GET /api/termijn/reports/kwartaal` → `GET /api/deadlines/reports/quarterly`
  - `GET /api/termijn/reports/jaarrekening` → `GET /api/deadlines/reports/annual`
  - `GET /api/termijn/reports/eerste-reactie` → `GET /api/deadlines/reports/first-response`

### Deprecated

- `enforcement-intervention-from-the-case` 2.2: `POST /api/lhs/recommend` and `POST /api/lhs/override` are deprecated and are removed in the next release. Use `POST /api/decision-advice/recommend` and `POST /api/decision-advice/override` (with `GET /api/decision-advice/case/{caseId}/form` for the inputs a case type's decision table asks). The old routes keep answering exactly as before for this one release; they are not forwarded, because the generic routes take the table's declared inputs instead of `severity`/`behaviour`/`actorType`, answer a `decisionAdvice` object instead of an `lhsRecommendation` row, and have no manager check on an escalation. No dossiq screen calls the old routes any more.

### Changed

- UPGRADE NOTE, `advice-onto-task` 4.8: advice requests are now stored as OpenRegister tasks by default. An instance that never set `advice_store` switches to tasks on upgrade, and the repair step moves its open `adviesAanvraag` and `consultation` rows onto tasks once (keyed on the row, so a second run moves nothing). To keep the old advice schemas, set `advice_store` to `schema` before upgrading: `occ config:app:set dossiq advice_store --value=schema`.
- UPGRADE NOTE, `a-request-form-opens-the-case-at-once` (decision 236): a case that comes in through a Nextcloud Forms form now gets an acknowledgement of receipt by default. Before this release it got none. After the upgrade every case type bound to a form starts mailing the sender, unless the case type switches it off. To switch it off, open the case type, go to the acknowledgement of receipt and leave `forms` out of the intake channels that owe one. A case type that already keeps its own channel list is not changed: add `forms` there to send one. The mail goes to the address the form's mapping puts on the case. A form that asks for no e-mail address leaves an acknowledgement that cannot be sent, and the case shows it as not sent. A draft is acknowledged when it is sent, never when it is saved.
- `dossiq-mcp-adoption`: an assistant now reads dossiq through tools OpenRegister derives from the register. Twelve schemas declare a read-only `x-openregister-mcp` block, which gives 20 tools such as `dossiq.case.search` and `dossiq.statusRecord.search`. No tool writes, and none filters on a citizen's BSN or name.
- `hermiq-ai-tooling`: an assistant can now ask dossiq 6 curated questions (deadline dashboard, lead times, KPI overview, workload, available transitions, overdue complaints without the complainant) and run 9 curated writes (transition, reassign, complete a task, extend, pause or resume a term, book or cancel an appointment, draft a beschikking). Each declares its scope and reach, every write is denied until an operator grants it, and hermiq holds every write the agent was not granted for a person to approve. The derived tools are unchanged.
- BREAKING (MCP surface): the hand-written tools `dossiq.listProcesses` and `dossiq.getProcessDetails` are removed. Use `dossiq.case.search`, `dossiq.case.get` and `dossiq.statusRecord.search`. OpenRegister RBAC is now the only gate, the same one the dossiq screens use.

## [0.3.4] - 2026-07-25

### Changed

- `i18n(schema)`: re-authored 46 Dutch `title` values in `lib/Settings/dossiq_register.json` (register `0.13.0` → `0.13.1`) to English across the `complaint`/`complaintDisposition`/`hearing` (Awb chapter 9 klacht flow), `bezwaar`/`beroep`/`bacAdviceRequest` (objection/appeal flow), `voorstel`/`parafeerroute`/`parafeeractie`/`paraferingAuditEntry` (B&W sign-off flow), and `caseType`/`documentType`/`decisionType`/`case`/`location` schemas — property titles are now the canonical English source for manifest-driven UI labels, translated back to Dutch via l10n (`Category`/`Handler`/`Participants` already had l10n entries; 39 new EN/NL key pairs added to `l10n/en.json`, `l10n/nl.json`, `l10n/en.js`, `l10n/nl.js`). Property keys, enum values, and descriptions are unchanged — this is a labels-only change.

## [0.2.39] - 2026-07-06

### Added

- `semantic-case-intake`: dossiq is now a provider of OpenRegister's `ns#Case` semantic handoff kind — this BACKS the README "Pipelinq Bridge" claim (graduated from roadmap to shipped).
  - `case` schema declares `implements: ["https://openregister.app/ns#Case"]` + a COMPLETE `handoffContract` binding validated against the REAL OpenRegister `HandoffKindContracts` (mandatory title→title, summary→description, channel→intakeChannel, source→handoffSource; optional requester→requester, priority→priority).
  - New ADR-048 semantic-reference properties `requester` (canonical requester — the initiator display fields are its projection, one write path) and `handoffSource` (provenance back-link to the originating request).
  - Declarative `caseHandoffIntake` notification (`x-openregister-notifications`, created + notIn filter on handoffSource) — no imperative dispatch.
  - Handoff provenance surfaced in the Werkvoorraad intake (origin badge) and on the CaseDetail overview (origin, received-at, source-object link via OR's URN resolver). English + Dutch i18n.
  - No app-local creation endpoint — handoff creation flows through OpenRegister (ADR-022). Requires OpenRegister with the merged semantic-object-handoff engine.

## [0.2.38] - 2026-07-06

### Added

- `external-integrations-test-environments`: external-integration seams wired to real TEST environments behind a per-integration config tier, defaulting to `log` (no external call happens unknowingly).
  - `IntegrationMode` config-tier resolver (`integration.<name>.mode`, fail-closed to `log`); `Application.php` factory bindings replace the hardcoded Log/Mock aliases for BRP, KvK, DigiD, eHerkenning.
  - `HaalCentraalBrpAdapter` (Haal Centraal BRP Personen bevragen; `mock`=ghcr.io/brp-api/personen-mock offline, `test`=proefomgeving; X-API-KEY; BSN never logged) and `KvkApiAdapter` (KvK Zoeken; `test`=api.kvk.nl/test with the documented public test key). Both fail-soft.
  - `SimulatorDigidSamlAdapter` + `SimulatorEHerkenningSamlAdapter` (maykinmedia mock-login pattern, `simulator:true` assertions, no real SAML) via `integration.digid.mode=simulator`; permanently capped at beta.
  - DSO config-ready seam (`DsoLvAuthService::getBaseUrl()` reads `integration.dso.baseUrl`, warn-and-empty when unset).
  - Offline contract lane (`tests/Unit/Service/External/BrpKvkContractTest.php`) against REAL recorded mock/test-API responses (`tests/fixtures/contracts/`), aligned with the brp-kvk-register-sets seeds; `IntegrationTierTest` for the tier + adapter + simulator contracts.
  - Features-overlay promotion (brp/kvk/digid → beta with reasons; dso reason added); `docs/admin/integrations.md` (config tiers, key documentation, access-request register).

### Deviations / blocked (out of session scope)

- Formal aansluittrajecten — BRP proefomgeving key, DSO pre-prod (PKIoverheid cert), Logius DigiD preproductie (real SAML), NA e-Depot — are customer-side and were NOT started; config seams are ready to flip on grant. e-Depot MDTO validation + Preservica rehearsal are deferred to `migrate-archival-to-or` (OR archival pipeline).

## [0.2.37] - 2026-07-06

### Added

- `brp-kvk-register-sets`: BRP/KvK register sets + initiator (indiener) selection and display.
  - ADR-037 fragment `lib/Settings/register.d/25-brp-kvk.json`: `brpPerson` (Haal Centraal naming, `format: bsn` via OpenRegister's validator) and `kvkCompany` (KvK Zoeken naming) schemas, seeded with the OFFICIAL fictitious fixtures — 10 personen-mock personas (all 11-proef valid) and 10 KvK test companies incl. the pinned 69599084/68750110/69599068/55344526 (fetched from api.kvk.nl/test) — every row marked as fictitious test data. Seeds double as the contract fixtures for `external-integrations-test-environments`.
  - `case` schema: additive optional `initiatorType` (person|company|contact) / `initiatorSourceId` / `initiatorDisplayName` projection fields (canonical requester semantic reference is `semantic-case-intake`'s; one write path via `initiatorProjection()`).
  - Initiator UI: `InitiatorPicker` (Person/Company/Contact tabs, register-tier search via the object store, contacts via core contactsmenu with graceful empty state) in the StartCaseWidget create flow (optional, skippable via `InitiatorPickerModal`); `InitiatorSection` on the CaseDetail overview (name + type + source id deep-linking to the seeded register object; renders nothing when unset). English + Dutch i18n.

## [0.2.36] - 2026-07-06

### Added

- `avg-verwerkingenlogging` (thin consumer of OpenRegister's verwerkingenlogging, VNG Logging Verwerkingen / AVG art. 30): dossiq contributes domain content and a scoped FG window — no log engine of its own.
  - Processing-activity catalogue `lib/Settings/verwerkingsactiviteiten.json` (zaakafhandeling, omgevingsvergunning, bezwaarschrift, Woo-verzoek, klacht, klantcontact-registratie, zaak-archivering) seeded into OR's verwerkingsregister as drafts by the `SeedVerwerkingsactiviteiten` repair step (upsert-by-code; FG-published status survives upgrades).
  - `x-openregister-processing` read-logging opt-in (`logReads: true` + activity attribution + subjectIdFields) on the person-bearing schemas `case`, `role`, `customerContact` and `contactmoment`.
  - FG/admin view **Processing activities (AVG)** (`/verwerkingen`, settings section): catalogue review status, unclassified-processing counter (OR's flagged fallback), and the per-betrokkene inzageverzoek export entry point (`InzageExportModal`) delegating to OR's `/api/avg/verwerkingen/betrokkene`. English + Dutch i18n.
  - Docs `docs/admin/verwerkingenlogging.md`: VNG API consumption for external audit tooling (OR endpoints, dossiq register scope) + known limitations (per-case-type attribution, ZGW client identity — OR-side gaps).

## [0.2.35] - 2026-07-06

### Added

- `consume-or-mdm` (ADR-045 / ADR-022): dossiq now declares master-data-management rules for OpenRegister's MDM engine — no app-local MDM code or UI.
  - `x-openregister-quality` + `x-openregister-dedup` annotations on the `case` (identifier / vergunningaanvraagRef exact match — DSO double-intake guard; title normalized+levenshtein; blocking per caseType), `supplier` (kvkNumber/iban exact, legalName fuzzy, kvkNumber `^[0-9]{8}$` format rule) and `partnerOrganization` (oin exact, name fuzzy, contactEmail format rule) schemas in `lib/Settings/dossiq_register.json` (in-place, not register.d, to avoid the union-merge pitfall).
  - OR-materialised `qualityScore`/`qualityStatus` declared as facetable properties on all three schemas. Schema versions bumped.
  - Explicit non-adoption of `x-openregister-survivorship` (no trust-tiered source records in dossiq); steward workflow documented in `docs/admin/master-data-stewardship.md`.
  - Requires OpenRegister >= 0.2.16 (recorded in `appinfo/info.xml` dependencies comment).

### Fixed

- Removed a duplicate `x-schema-org` JSON key on the `supplier` schema (pre-existing).

## [0.2.34] - 2026-07-06

### Changed

- `align-claims-and-licence`: app metadata now tells the truth about the code as shipped.
  - `appinfo/info.xml` licence flipped `agpl` → `EUPL-1.2` (matches `LICENSE`; the SPDX token is accepted by Nextcloud's app-info.xsd enum since nextcloud/server PR #60212). EN/NL description licence sentences updated; version bumped to 0.2.34.
  - `appinfo/info.xml` element order fixed to pass app-info.xsd validation (php before nextcloud in `<dependencies>`; repair-steps/commands/settings/navigations reordered) — pre-existing schema violations.
  - README: licence badge → EUPL-1.2; Unified Search attributed to OpenRegister (provided centrally — dossiq ships no own search provider); Pipelinq Bridge marked roadmap (see `openspec/changes/semantic-case-intake/`); DMN removed from shipped process-standards claims (roadmap); three dead docs links fixed; platform matrix corrected to Nextcloud 28–34 / PHP 8.3+.
  - `openspec/features.overlay.json`: `archief-edepot-handover` and `multi-tenancy` downgraded `stable` → `beta` with reasons (mock/log e-Depot adapter; tenant stack not yet on the OpenRegister boundary).

## [Unreleased]

### Changed

- `migrate-parafering-to-or-audit` (ADR-022 / consume-or-audit-trail-fleet-wide): parafering transitions are now recorded through OpenRegister's native, hash-chained, append-only audit trail instead of a parallel `paraferingAuditEntry` object store. `ParaferingAuditListener` emits `procest.parafering.{action}` entries via `AuditTrailMapper::createAuditTrailEntry()`, carrying the transition context (`parafeerrouteId`, `paraffeerstapId`, `fromState`, `toState`, `actorUuid`, `comment`) in OR's `changed` JSON column. The in-app `ParaferingAuditAppendOnlyValidator` and its `ObjectCreating/Updating/Deleting` registrations were removed — OR's audit trail rejects PUT/DELETE natively.

### Deprecated

- The `paraferingAuditEntry` schema is deprecated as of this release. New parafering transitions are audited via OR's audit-trail API (`GET /api/audit-trails?objectUuid={voorstelId}`). Existing `paraferingAuditEntry` rows remain readable for one major release; the schema will be removed in the following major release.

### Documented

- `workflow-engine-enhancement`: backfilled the openspec change to reflect the shipped engine. The visual workflow editor (canvas, step/transition/guard/action panels, version management) is live under
  `src/views/settings/WorkflowEditor.vue` + `src/views/settings/tabs/WorkflowTab.vue`. The runtime engine is wired through `WorkflowEngineService` → `StatusTransitionService` (single deterministic write path) with strategy registries `GuardRegistry` (checklist / requiredField / requiredDocument / roleGuard) and `ActionHandlerRegistry` (sendEmail / createTask / createSubCase / webhook / setField / notify) under `lib/Service/Transitions/`. Lifecycle endpoints (`publish`/`deprecate`/`cloneDefinition`) live on `WorkflowDefinitionController`; CRUD is delegated to OpenRegister auto-routing per ADR-022. The visual-canvas component tests, the per-handler unit tests, and the live-env integration tests stay deferred to the gate-19 follow-up.
- `consultation-management`: backfilled the openspec change to reflect the shipped `ConsultationService` + `ConsultationController` + the three n8n workflows (`n8n/consultation-deadline-monitor.json`, `n8n/consultation-email-fanout.json`, `n8n/consultation-bottleneck-detection.json`).

## [0.2.5] - 2026-06-01

### Changed

- Documentation site conformance to the canonical `@conduction/docusaurus-preset` product-pages structure (`docs-product-pages-conformance`):
  - Renamed `docs/tutorials/` to `docs/user-guide/` (history preserved via `git mv`).
  - Swept all em-dash characters (`—`) from `docs/` so the fleet-wide prose gate passes (`git grep -E '—' docs/` returns no matches).
  - Re-enabled the `nl` locale in `docs/docusaurus.config.js`; the production build succeeds with the Dutch locale active.
  - Verified the Redocusaurus `/api/` route, the canonical `Features/`, `user-guide/`, `Technical/` routes, and the `UseCases/`/`Integrations/` stubs all build cleanly.
