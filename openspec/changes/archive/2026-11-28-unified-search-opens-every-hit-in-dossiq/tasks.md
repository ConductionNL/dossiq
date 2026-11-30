# Tasks: unified-search-opens-every-hit-in-dossiq

Tier: V1. Kind: config. Rows: 9.1, 9.12. Delivered half: openregister
`unified-search-index` (openregister#3899). Board: `DqHeader`.

## 1. Detail pages

- [x] 1.1 `src/manifest.json` `deepLinks`: one entry per schema in design D1's list of 11, `urlTemplate` the page route with `{uuid}` for `:id`, `displayName` the page title (English source; Dutch in `l10n/`).

## 2. Case-owned records

- [x] 2.1 (34 of 47 decided from the code on 2026-10-10; 3 more linked from a live read on 2026-10-22; portaalBericht holds a non-uuid in 2 of 31 rows; 9 wait on a seeded object, as :8080 holds none, live pass, decision 139) For every schema with a `case`, `caseId`, `caseRef` or `parentCase` property and no detail page, read one seeded or live object and record whether the field holds a bare case uuid (design D2). Write the result as a table in this file under "Findings". Closed 2026-11-28 (help-launchpad-3): the 9 pending and portaalBericht decided from a live read on a sandbox instance with the demo set plus their writers; 6 linked, 4 opted out (register 0.20.105, digests for the four bumped schemas). `permit` (added later) has `format: uuid` and is linked too ("Permit on a case"); the guard's pending list is empty.
- [x] 2.2 `src/manifest.json` `deepLinks`: `/apps/dossiq/cases/{<field>}` for the 31 schemas that passed 2.1, `displayName` naming the record kind ("Document on a case", "Term on a case"), English source with Dutch in `l10n/nl.json`. Needs openregister#4555 (the search formatter hands the registry the object's own properties); before it lands, these hits open with a literal `{case}`. Guard: `tests/vitest/searchableSchemas.spec.js` (every `{field}` a property of its schema, every template a manifest route).
- [x] 2.3 `searchable: false` on each schema that failed 2.1, and on the logs in design D3. 2026-10-10: `gezinsplan` (1.2.1), `indicatiestelling` (1.2.1) and `reIntegratieTraject` (1.1.1) in `lib/Settings/register.d/50-sociaal-domein.json`; register 0.20.24, digests recorded.

## 3. Everything else

- [x] 3.1 `searchable: false` on every remaining schema in `lib/Settings/dossiq_register.json` and `lib/Settings/register.d/*.json` (types, configuration, queues, tenant and supplier records, logs). Do not touch `lib/Settings/dossiq_mock_register.json` beyond keeping it in step with `dossiq_register.json`.
- [x] 3.2 Bump `info.version` in each touched fragment and in `dossiq_register.json`, the version in `appinfo/info.xml`, and run `php tools/schema-version-digests.php` (design D4).

## 4. Guard

- [x] 4.1 `tests/vitest/searchableSchemas.spec.js`: replace the three-slug pin with the rule of design D5 (linked or opted out; every `{field}` a property of its schema; every template a manifest route). Keep the assertion that `/tasks/:id` exists.
- [x] 4.2 `tests/vitest/searchableSchemas.spec.js`: a fixture schema with neither fails with its slug in the message.

## 5. Check

- [x] 5.1 `openspec validate unified-search-opens-every-hit-in-dossiq --strict`; `npx vitest run tests/vitest/searchableSchemas.spec.js`.
- [x] 5.2 (not run: needs a live instance) Live: after `occ upgrade` (appstore off, see the dev-environment notes), search a seeded `caseDocument` title, a `contactmoment` summary and a `decisionType` title in the Nextcloud header. The first two open the case; the third is not a hit.
  - Done 25 Nov 2026 on a sandbox instance (NC 34.0.6, MariaDB, openregister main 55f2aa3e + the change of openregister#11164, dossiq development): through `/ocs/v2.php/search/providers/openregister_objects/search`, the caseDocument "Livepass bijlage lantaarnpalen" is one hit whose link is `/apps/dossiq/cases/<its case>`; the contactmoment summary "kapotte bank en zwerfafval" hits the contact moment with the link to its case (and the case itself); the decisionType title "Gunningsbeslissing" is not a hit (the one result is a workflow definition that contains the word). Two findings: without openregister#11164 every unified search fails on NC 34 ("Filter name is already used": ObjectsProvider redefines the built-in `provider` filter), and the contact moment's hit title is its uuid rather than its summary.

## Findings

Updated 2026-10-10. The blocker is built: openregister#4555 makes
`ObjectSearchResultFormatter` hand the deep-link registry the object's own
scalar properties (URL-encoded, under `@self` and the ids), and falls back to
OpenRegister's page when a placeholder stays unfilled. Decided from the
property definitions and from the code that writes the field; no instance was
used (decision 139).

| schema | field | evidence | verdict |
| --- | --- | --- | --- |
| adviceRequest, advisoryReport, appealDecision, case-location, caseDocument, caseIncident, caseObject, caseProperty, contactmoment, customerContact, decision, handhavingsactie, hearingSession, inspectieRapport, inspectionResult, objection, obligation, plannedAction, result, role, subsidieAanvraag, inspectionChecklistRun | case | `format: uuid` (most with `$ref: case`); OpenRegister refuses a value that is not a uuid | linked |
| consultation | parentCase | `format: uuid`, `$ref: case` | linked |
| samenwerkverzoek | caseId | `format: uuid`, `$ref: case` | linked |
| supplierContract, supplierTender, wooDocumentAssessment | caseRef | `format: uuid` | linked |
| aanvullingsverzoek | case | `AanvullingsverzoekService` writes its `$caseId`, documented "The case UUID" | linked |
| beschikking | caseId | `BeschikkingGenerationService::generateBeschikking()` writes `$caseId`, "The UUID of the zaak" | linked |
| deadlineInstance | case | `TermijnService::createTermijnInstance()` writes the case id it is armed for | linked |
| zaakinformatieobject | case | `LoadDefaultZgwMappings`: `{{ zaak \| zgw_extract_uuid }}` | linked |
| gezinsplan, indicatiestelling, reIntegratieTraject | caseId | "A reference to the youth act / social support act / participation act case": a social-domain case schema (opted out itself), not a dossiq `case` | `searchable: false` |
| caseCustody, toestemming | caseId | live read 2026-10-22 on :8080 (`GET .../objects/dossiq/<schema>?_limit=3`): caseCustody 308 rows, toestemming 1 row; each value a uuid that `GET .../objects/dossiq/case/<uuid>` answers 200 | linked |
| fieldInspection | caseRef | live read 2026-10-22: 4 rows, each a case uuid (200 on the case) | linked |
| portaalBericht | caseId | live read 2026-10-22: 29 of 31 rows a case uuid, 2 hold `zaak-2026-vth-09128` (an identifier, not a uuid); 2026-11-28 sandbox: 1 of 4 a case uuid (200), 3 seeded placeholders | not a reliable link: `searchable: false` (2026-11-28) |
| caseBerichtenboxMessage | caseId | live read 2026-11-28 (sandbox NC 34 + MariaDB, demo set): 3 rows, each the uuid of a case that `GET .../objects/dossiq/case/<uuid>` answers 200 | linked ("Letter on a case") |
| caseTakeover | caseId | live read 2026-11-28: 3 rows, each a uuid (the seed's cases are absent, 404); the writer `CaseTransferDialog` posts `caseId: this.caseId`, the case's uuid | linked ("Takeover request on a case") |
| caseShare | caseId | live read 2026-11-28: 3 seeded placeholders (`Voorbeeld Caseid 1`, generic seed text, no evidence); the writer `CreateShareDialog` posts `caseId: this.caseId`, the case's uuid; description "UUID of the shared case" | linked ("Share of a case") |
| caseFederatedShare | caseId | live read 2026-11-28: seeded placeholders only; the writer `shapeFederatedSharePayload(form, caseId)` takes "the case UUID" | linked ("Federated share of a case") |
| milestoneRecord | case | live read 2026-11-28: seeded placeholders only; the writer `MilestoneService::milestoneRecord()` writes `'case' => $caseId`, "The case UUID" | linked ("Milestone on a case") |
| dispatch | case | live read 2026-11-28: 3 rows without a case; the writer `CorrespondentWriter` takes the case from the document's `zaakinformatieobject.case` (itself linked, a uuid) | linked ("Dispatch on a case") |
| permit | case | `format: uuid` (85-permits.json, "The case the permit was issued from") | linked ("Permit on a case") |
| caseFederatedActivity | caseId | append-only collaboration stream of one federated share, a log in the sense of design D3; seeded placeholders only | `searchable: false` |
| mailIntakeEntry | case | the intake log (`Email\IntakeLog`), empty when the message became no case: a log (design D3) | `searchable: false` |
| mandateEscalation | caseId | no writer in dossiq; live read 2026-11-28: seeded placeholders only, so nothing shows the field holds a uuid | `searchable: false` |
| supplierMessage, caseSupplierInvoice | caseRef | "the case OR CONTRACT" | `searchable: false` (earlier) |
| aiAuditEntry, sociaalDomeinAuditLog, mandateUsage, zaaksysteemMapping, stateMachineLog | caseId | logs (design D3) | `searchable: false` (earlier) |

Live recipe for the 13 pending (task 2.1) and 5.2: on an instance with
openregister#4555, for each pending schema read one object
(`GET /index.php/apps/openregister/api/objects/dossiq/<schema>?_limit=1`) and
check the field against a case uuid; then search a seeded `caseDocument` title,
a `contactmoment` summary and a `decisionType` title in the Nextcloud header.
The first two open `/apps/dossiq/cases/<uuid>`; the third is not a hit.

**Opted out under task 3.1 (99 schemas, the review point of design Risks).**
Types and configuration, queues, tenant and supplier records, logs, and every
record with no detail page and no case field. Among them, for review:
`informatieobject`, `document`, `documentLink`, `besluitinformatieobject`,
`decisionDocument` (documents reach a case through `zaakinformatieobject`, not
a field of their own), `complaint`, `hearing`, `portaalVerzoek`, and the social
domain records `wmoZaak`, `jeugdwetZaak`, `participatiewetZaak`. A hit on one of
these opened OpenRegister's raw object page; now it is not a hit. One that a
handler must find moves to group 1 or 2 by a deep link.
