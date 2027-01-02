---
status: done
retrofit_extensions:
  - REQ-CT-17
  - REQ-CT-18
---

# Case Type System Specification

## Purpose

Case types are configurable definitions that control the behavior of cases. A case type determines which statuses are allowed, what roles can be assigned, which custom fields are required, processing deadlines, confidentiality defaults, and archival rules. This is the international equivalent of ZGW's `ZaakType`, modeled after CMMN 1.1 `CaseDefinition` concepts.

Case types form a hierarchy where the CaseType is the central configuration entity:

```
CaseType
├── StatusType[]         — Allowed lifecycle phases (ordered)
├── ResultType[]         — Allowed outcomes (with archival rules)
├── RoleType[]           — Allowed participant roles
├── PropertyDefinition[] — Required custom data fields
├── DocumentType[]       — Required document types
├── DecisionType[]       — Allowed decision types
└── subCaseTypes[]       — Allowed sub-case types
```

**Standards**: CMMN 1.1 (CaseDefinition), ZGW Catalogi API (ZaakType), Schema.org (`PropertyValueSpecification`), OIO Sag og Dokument (Denmark)
**Feature tier**: MVP (core type CRUD, statuses, deadlines, draft/published, validity), V1 (result types, role types, property definitions, document types, decision types, confidentiality, suspension/extension)

## Data Model

### Case Type Entity

| Property | Type | CMMN / Schema.org | ZGW Mapping | Required |
|----------|------|-------------------|-------------|----------|
| `title` | string | `schema:name` | `zaaktype_omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `identifier` | string | `schema:identifier` | `identificatie` | Auto |
| `purpose` | string | -- | `doel` | Yes |
| `trigger` | string | -- | `aanleiding` | Yes |
| `subject` | string | -- | `onderwerp` | Yes |
| `initiatorAction` | string | -- | `handeling_initiator` | Yes |
| `handlerAction` | string | -- | `handeling_behandelaar` | Yes |
| `origin` | enum: internal, external | -- | `indicatie_intern_of_extern` | Yes |
| `processingDeadline` | duration (ISO 8601) | CMMN TimerEventListener | `doorlooptijd_behandeling` | Yes |
| `serviceTarget` | duration (ISO 8601) | -- | `servicenorm_behandeling` | No |
| `suspensionAllowed` | boolean | -- | `opschorting_en_aanhouding_mogelijk` | Yes |
| `extensionAllowed` | boolean | -- | `verlenging_mogelijk` | Yes |
| `extensionPeriod` | duration (ISO 8601) | -- | `verlengingstermijn` | Conditional (required if extensionAllowed) |
| `confidentiality` | enum | -- | `vertrouwelijkheidaanduiding` | Yes |
| `publicationRequired` | boolean | -- | `publicatie_indicatie` | Yes |
| `publicationText` | string | -- | `publicatietekst` | No |
| `responsibleUnit` | string | -- | `verantwoordelijke` | Yes |
| `referenceProcess` | string | -- | `referentieproces_naam` | No |
| `isDraft` | boolean | -- | `concept` | No (default: true) |
| `validFrom` | date | -- | `datum_begin_geldigheid` | Yes |
| `validUntil` | date | -- | `datum_einde_geldigheid` | No |
| `keywords` | string[] | -- | `trefwoorden` | No |
| `subCaseTypes` | reference[] | CMMN CaseTask | `deelzaaktypen` | No |

### Status Type Entity

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `statustype_omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `caseType` | reference | Parent case type | `zaaktype` | Yes |
| `order` | integer (1-9999) | CMMN Milestone sequence | `statustypevolgnummer` | Yes |
| `isFinal` | boolean | CMMN terminal state | (last in order) | No (default: false) |
| `targetDuration` | duration | -- | `doorlooptijd` | No |
| `notifyInitiator` | boolean | -- | `informeren` | No (default: false) |
| `notificationText` | string | -- | `statustekst` | No |

### Result Type Entity (V1)

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `caseType` | reference | Parent case type | `zaaktype` | Yes |
| `archiveAction` | enum: retain, destroy | -- | `archiefnominatie` | No |
| `retentionPeriod` | duration (ISO 8601) | -- | `archiefactietermijn` | No |
| `retentionDateSource` | enum | -- | `afleidingswijze` | No |

### Role Type Entity (V1)

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:roleName` | `omschrijving` | Yes |
| `caseType` | reference | Parent case type | `zaaktype` | Yes |
| `genericRole` | enum | -- | `omschrijvingGeneriek` | Yes |

### Property Definition Entity (V1)

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `eigenschapnaam` | Yes |
| `definition` | string | `schema:description` | `definitie` | Yes |
| `caseType` | reference | Parent case type | `zaaktype` | Yes |
| `format` | enum: text, number, date, datetime | -- | `formaat` | Yes |
| `maxLength` | integer | -- | `lengte` | No |
| `allowedValues` | string[] | -- | `waardenverzameling` | No |
| `requiredAtStatus` | reference | Status at which this must be filled | `statustype` | No |

### Document Type Entity (V1)

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Yes |
| `category` | string | -- | `informatieobjectcategorie` | Yes |
| `caseType` | reference | Parent case type | `zaaktype` | Yes |
| `confidentiality` | enum | -- | `vertrouwelijkheidaanduiding` | No |
| `isRequired` | boolean | Whether a case needs a document of this type | -- | No |
| `allowedMimeTypes` | string[] | -- | -- | No |
| `description` | string | -- | `omschrijvingGeneriek` | No |
| `validFrom` / `validUntil` | date | -- | `beginGeldigheid` / `eindeGeldigheid` | No |
| `requiredAtStatus` | reference | Status requiring this document (CT-10c; not in the documentType schema yet) | `statustype` | No |

Only `name` is required by the documentType schema (`lib/Settings/dossiq_register.json`). The schema carries no
`direction` (`richting`) or `order` (`volgnummer`): a ZGW export leaves them to the catalogue it maps into.

### Decision Type Entity (V1)

| Property | Type | Source | ZGW Mapping | Required |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `category` | string | -- | `besluitcategorie` | No |
| `objectionPeriod` | duration (ISO 8601) | -- | `reactietermijn` | No |
| `publicationRequired` | boolean | -- | `publicatie_indicatie` | Yes |
| `publicationPeriod` | duration (ISO 8601) | -- | `publicatietermijn` | No |

## Requirements

---

### REQ-CT-01: Case Type CRUD

The system MUST support creating, reading, updating, and deleting case types. Case types are managed by admins via the Nextcloud admin settings page. See wireframe 3.6 (Admin Settings -- Case Type Management) in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CT-01a: Create a case type
<!-- @e2e tests/e2e/case-type-create-as-draft.spec.ts 'the New case type form stores a draft with an identifier made from the title, and the list marks it Draft' -->

- GIVEN an admin on the Dossiq settings page
- WHEN they click "Add Case Type" and fill in:
  - Title: "Omgevingsvergunning"
  - Purpose: "Beoordelen bouwplannen"
  - Trigger: "Aanvraag van burger/bedrijf"
  - Subject: "Bouw- en verbouwactiviteiten"
  - Processing deadline: "P56D" (56 days)
  - Origin: "external"
  - Confidentiality: "internal"
  - Responsible unit: "Afdeling Vergunningen, Gemeente Amsterdam"
  - Valid from: "2026-01-01"
- AND submits the form
- THEN the system MUST create an OpenRegister object in the `dossiq` register with the `caseType` schema
- AND `isDraft` MUST default to `true`
- AND a unique `identifier` MUST be auto-generated

#### Scenario CT-01b: Update a case type
<!-- @e2e tests/e2e/case-type-edit-deadline.spec.ts 'P56D reads as 56 days; changing it to 42 stores P42D and a running case keeps its deadline' -->

- GIVEN an existing case type "Omgevingsvergunning"
- WHEN the admin changes the `processingDeadline` from "P56D" to "P42D"
- THEN the system MUST update the OpenRegister object
- AND the change MUST NOT affect existing cases (only new cases use the updated deadline)

#### Scenario CT-01c: Delete a case type with no active cases
<!-- @e2e tests/e2e/case-type-delete-from-the-list.spec.ts 'an unused draft is deleted after a confirmation, and its two status types go with it' -->

- GIVEN a case type "Testtype" that has no cases associated with it
- WHEN the admin deletes the case type
- THEN the system MUST remove the case type and all linked sub-types (status types, result types, role types, property definitions, document types, decision types)
- AND a confirmation dialog MUST be shown before deletion

#### Scenario CT-01d: Delete a case type with active cases -- blocked
<!-- @e2e tests/e2e/case-type-delete-from-the-list.spec.ts 'a draft that a case uses is not deleted: the page says cases use it, and the type stays' -->

- GIVEN a case type "Omgevingsvergunning" with 10 active cases
- WHEN the admin attempts to delete the case type
- THEN the system MUST reject the deletion
- AND display: "Cannot delete case type 'Omgevingsvergunning': 10 active cases are using this type. Close or reassign all cases first."

#### Scenario CT-01e: Case type list display
<!-- @e2e tests/e2e/case-type-list-display.spec.ts 'each row reads title, status, deadline, steps and validity; the default has a star and the draft a Draft pill' -->

- GIVEN case types: "Omgevingsvergunning" (published, default), "Subsidieaanvraag" (published), "Klacht behandeling" (published), "Bezwaarschrift" (draft)
- WHEN the admin views the case type list
- THEN each case type MUST display, as board DqCaseTypes draws the row: its title (under "Case type"), its status as a pill in words (Published or Draft), its processing deadline (under "Lead time", in weeks), its steps (the status types in order, so their number reads off the row) and its version (the board carries no result-type count and no validity window per row)
- AND the default case type MUST be visually indicated (e.g., star icon)
- AND draft types MUST be visually distinct (the Draft pill is the warning colour, the Published pill is not)

---

### REQ-CT-02: Case Type Draft/Published Lifecycle

The system MUST support a draft/published lifecycle for case types. Draft case types MUST NOT be usable for creating cases.

**Feature tier**: MVP

#### Scenario CT-02a: New case type defaults to draft
<!-- @e2e tests/e2e/case-type-create-as-draft.spec.ts 'the New case type form stores a draft with an identifier made from the title, and the list marks it Draft' -->

- GIVEN an admin creating a new case type
- WHEN the case type is created
- THEN `isDraft` MUST be `true` by default
- AND the case type MUST show a "DRAFT" badge in the admin list

#### Scenario CT-02b: Publish a case type -- success
@e2e exclude covered in part by tests/Unit/Service/CaseTypePublishServiceTest.php::testAReadyDraftHasNoFindings and ::testPublishingClearsTheDraftFlag (phpunit): a draft with its required fields and statuses has no finding, and publishing clears `isDraft`. Not tested: the "Published" badge or the case type appearing for new cases

- GIVEN a draft case type "Subsidieaanvraag" with:
  - All required fields filled (title, purpose, trigger, subject, processingDeadline, origin, confidentiality, responsibleUnit, validFrom)
  - At least one status type defined: "Ontvangen" (order 1), "In behandeling" (order 2), "Afgerond" (order 3, isFinal = true)
- WHEN the admin sets `isDraft = false`
- THEN the case type MUST become "Published"
- AND the case type MUST become available for creating new cases

#### Scenario CT-02c: Publish a case type -- blocked, no status types
@e2e exclude covered in part by tests/Unit/Service/CaseTypePublishServiceTest.php::testATypeWithNoStatusesIsRefused and ::testFindingsPreventEveryWrite (phpunit): a case type without statuses is refused and nothing is written. Spec drift in the wording: the finding reads "Give the case type at least one status.", not "Cannot publish case type '<name>': at least one status type must be defined"

- GIVEN a draft case type "Bezwaarschrift" with no status types defined
- WHEN the admin attempts to publish (set `isDraft = false`)
- THEN the system MUST reject the publication
- AND display: "Cannot publish case type 'Bezwaarschrift': at least one status type must be defined"

#### Scenario CT-02d: Publish a case type -- blocked, no final status
@e2e exclude covered in part by tests/Unit/Service/CaseTypePublishServiceTest.php::testALifecycleWithNoFinalStatusIsRefused (phpunit): a lifecycle with no final status is refused and the finding names the final status. The exact sentence of the spec is not asserted

- GIVEN a draft case type with 2 status types, neither marked `isFinal = true`
- WHEN the admin attempts to publish
- THEN the system MUST reject the publication
- AND display: "Cannot publish case type: at least one status type must be marked as final"

#### Scenario CT-02e: Publish a case type -- blocked, validFrom not set
@e2e exclude covered by tests/Unit/Service/Zgw/ZtcPublishAndDeleteChecksTest.php::testWhatIsMissingIsNamed (phpunit)

The refusal belongs to the ZGW Catalogi publish (`/zaaktypen/{uuid}/publish`),
which mirrors the catalogue as declared. Publishing from the Dossiq case type
page does not refuse: a version without a `validFrom` takes effect today, and a
date the author typed is kept (zaaktype-versioning, `CaseTypeVersionWindow::open`).
Amended 22 Dec 2026 to the shipped product.

- GIVEN a draft case type with `validFrom` not set
- WHEN a ZGW client publishes it through the Catalogi API
- THEN the system MUST reject the publication
- AND name the reason: "'Valid from' date must be set before publishing"

#### Scenario CT-02f: Withdraw a published case type
@e2e exclude covered in part by tests/Unit/Service/CaseTypeRetirementServiceTest.php::testRetiringStopsNewCasesAndLeavesTheRunningOnes, ::testRetirementIsRecordedWithWhoAndWhen and ::testARetiredCaseTypeComesBack (phpunit): retiring stops new cases and leaves the running ones untouched, records who and when, and restoring brings the type back into use. Not tested: the sentence shown to the admin, or the New case list

A published case type does not go back to draft: its cases point at a version
that is in force. It is withdrawn instead (dossiq#5834, amended 12 Dec 2026 to
the shipped product).

- GIVEN a published case type "Klacht behandeling" with 3 active cases
- WHEN the admin chooses Withdraw on the case type
- THEN the case type MUST no longer appear under New case
- AND the system MUST say: "Klacht behandeling is withdrawn. It no longer appears under New case; its running cases stay readable and can be finished."
- AND existing cases MUST NOT be affected
- AND Restore on the withdrawn case type MUST bring it back under New case

---

### REQ-CT-03: Case Type Validity Periods

The system MUST support validity windows on case types. Cases can only be created with case types that are within their validity window.

**Feature tier**: MVP

#### Scenario CT-03a: Case type within validity window
@e2e exclude covered in part by tests/Unit/Service/CaseTypeLifecycleStateTest.php::testAPublishedTypeWithNoDatesIsInUse and ::testTheLastValidDayStillTakesCases (phpunit): a published type with no dates, or on the last day of its `validUntil`, takes new cases. Not tested: a type with both dates and today inside them, or the creation dropdown

- GIVEN a case type "Omgevingsvergunning" with `validFrom = "2026-01-01"` and `validUntil = "2027-12-31"`
- AND today is "2026-06-15"
- WHEN a user views the case type in the creation dropdown
- THEN the case type MUST be available for selection

#### Scenario CT-03b: Case type expired
@e2e exclude covered in part by tests/Unit/Service/CaseTypeLifecycleStateTest.php::testARegelingThatEndedIsRetired (phpunit): a type whose `validUntil` has passed is retired and takes no new cases. Not tested: the dropdown, or the API refusal "Case type '<name>' expired on <date>"

- GIVEN a case type "Bouwvergunning 2024" with `validUntil = "2025-12-31"`
- AND today is "2026-02-25"
- WHEN a user views the case creation form
- THEN this case type MUST NOT appear in the dropdown (or MUST appear greyed out with "Expired" label)
- AND if selected via API, the system MUST reject with: "Case type 'Bouwvergunning 2024' expired on 2025-12-31"

#### Scenario CT-03c: Case type not yet valid
@e2e exclude covered in part by tests/Unit/Service/CaseTypeLifecycleStateTest.php::testATypeWhoseWindowHasNotOpenedIsRetired (phpunit): a type whose `validFrom` lies ahead takes no new cases (it reads as retired). Not tested: the dropdown, or a "Not yet valid" label

- GIVEN a case type "Nieuwe Subsidie 2027" with `validFrom = "2027-01-01"`
- AND today is "2026-02-25"
- WHEN a user views the case creation form
- THEN this case type MUST NOT appear in the dropdown (or MUST appear greyed out with "Not yet valid" label)

#### Scenario CT-03d: Case type with no end date
@e2e exclude covered in part by tests/Unit/Service/CaseTypeLifecycleStateTest.php::testAPublishedTypeWithNoDatesIsInUse and ::testAnEmptyDateDoesNotRetireTheType (phpunit): a published type with no end date, or an empty one, stays in use and takes new cases. Not tested: a type that also has a start date years back

- GIVEN a case type "Klacht behandeling" with `validFrom = "2026-01-01"` and `validUntil` not set
- AND today is "2030-12-31"
- WHEN a user views the case creation form
- THEN the case type MUST be available (no expiry)

#### Scenario CT-03e: Validity displayed in admin list
<!-- @e2e tests/e2e/case-type-list-validity.spec.ts 'each row shows its validity window: a closed one with both dates, an open one with no end' -->

- GIVEN case types with varying validity periods
- WHEN the admin views the case type list
- THEN each type MUST display its validity range: "Valid: Jan 2026 -- Dec 2027" or "Valid: Jan 2026 -- (no end)"

---

### REQ-CT-04: Status Type Management

The system MUST support defining ordered status types for each case type. Status types control the lifecycle phases a case can go through. See wireframe 3.7 (Admin Settings -- Case Type Detail) in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CT-04a: Add status types to a case type
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'statuses added through Add status are stored on the case type and listed in order' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds the following status types:
  1. "Ontvangen" (order: 1)
  2. "In behandeling" (order: 2, notifyInitiator: true, notificationText: "Uw zaak is in behandeling genomen")
  3. "Besluitvorming" (order: 3)
  4. "Afgehandeld" (order: 4, isFinal: true, notifyInitiator: true, notificationText: "Uw zaak is afgehandeld")
- THEN each status type MUST be created as an OpenRegister object linked to the case type
- AND they MUST be ordered by the `order` field
- AND the admin MUST see the ordered list with drag handles for reordering

#### Scenario CT-04b: Reorder status types via drag
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'dragging a status before another renumbers the statuses and keeps the new order' -->

- GIVEN a case type with status types in order: [Ontvangen(1), In behandeling(2), Besluitvorming(3), Afgehandeld(4)]
- WHEN the admin drags "Besluitvorming" before "In behandeling"
- THEN the `order` values MUST be recalculated: [Ontvangen(1), Besluitvorming(2), In behandeling(3), Afgehandeld(4)]
- AND the change MUST be persisted

#### Scenario CT-04c: Edit a status type
<!-- @e2e tests/e2e/case-type-status-edit-dialog.spec.ts 'the public label is edited in the dialog and the stored status reads it after a reload' -->

A status type carries no notification switch of its own (amended 12 Dec 2026 to
the shipped product): what the applicant reads about a status is its public
label and description.

- GIVEN a status type "In behandeling" (order 2) on case type "Omgevingsvergunning"
- WHEN the admin sets its `publicLabel` to "Uw zaak is in behandeling genomen"
- THEN the status type MUST be updated
- AND the change MUST apply to future status transitions (not retroactive)

#### Scenario CT-04d: Delete a status type
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'deleting a status nobody stands on removes it and keeps the others in their order' -->

- GIVEN a case type "Omgevingsvergunning" with 4 status types
- AND no active cases are currently at the status "Besluitvorming"
- WHEN the admin deletes the "Besluitvorming" status type
- THEN the status type MUST be removed
- AND the remaining status types MUST retain their relative order

#### Scenario CT-04e: Cannot delete status type in use
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'deleting a status three open cases stand on is refused with the count' -->

- GIVEN a case type "Omgevingsvergunning"
- AND 3 active cases are currently at status "In behandeling"
- WHEN the admin attempts to delete "In behandeling"
- THEN the system MUST reject the deletion
- AND display: "Cannot delete status type 'In behandeling': 3 active cases are currently at this status"

#### Scenario CT-04f: At least one final status required
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'unmarking the only final status is refused' -->

- GIVEN a case type with 3 status types, one marked `isFinal = true`
- WHEN the admin attempts to unmark the final status (set `isFinal = false`)
- AND no other status is marked as final
- THEN the system MUST reject the change
- AND display: "At least one status type must be marked as final"

#### Scenario CT-04g: Status type order is required
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'a status without an order is not saved; the form offers the next place' -->

- GIVEN an admin adding a new status type
- WHEN they submit without setting the `order` field
- THEN the system MUST reject the submission
- AND display: "Order is required for status types"

#### Scenario CT-04h: Status type name is required
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'a status without a name is not saved' -->

- GIVEN an admin adding a new status type
- WHEN they submit with an empty `name`
- THEN the system MUST reject the submission
- AND display: "Status type name is required"

#### Scenario CT-04i: Status type fields for the applicant
<!-- @e2e tests/e2e/case-type-status-edit-dialog.spec.ts 'the dialog has a For the applicant section whose empty public label shows the status name' -->

Amended 12 Dec 2026 to the shipped product: the status type has no
`notifyInitiator` or `notificationText`; the words the applicant sees are
`publicLabel` and `publicDescription`.

- GIVEN a status type with a `publicLabel`
- WHEN it is opened in the admin edit view
- THEN the edit view MUST show a section "For the applicant" with the public label and the public description
- AND both MUST be editable
- AND an empty public label MUST show the status name as its placeholder

---

### REQ-CT-05: Processing Deadline Configuration

The system MUST support configuring a processing deadline on each case type. The deadline is an ISO 8601 duration that controls automatic deadline calculation on cases.

**Feature tier**: MVP

#### Scenario CT-05a: Set processing deadline
<!-- @e2e tests/e2e/case-type-edit-deadline.spec.ts 'P56D reads as 56 days; changing it to 42 stores P42D and a running case keeps its deadline' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin sets `processingDeadline = "P56D"` (56 days)
- THEN the system MUST store the duration in ISO 8601 format
- AND the admin UI MUST display this as "56 days"

#### Scenario CT-05b: Invalid processing deadline format
<!-- @e2e tests/e2e/case-type-form-validation.spec.ts '8 weeks, 2 months and 1 year are stored as P8W, P2M and P1Y and read back the same; free text cannot be typed' -->

- GIVEN a case type in edit mode
- WHEN the admin enters "56 days" (not ISO 8601) as the processing deadline
- THEN the system MUST reject the input
- AND display: "Processing deadline must be a valid ISO 8601 duration (e.g., P56D for 56 days, P8W for 8 weeks)"

#### Scenario CT-05c: Service target (optional)
<!-- @e2e tests/e2e/case-type-edit-deadline.spec.ts 'a service target is stored apart from the processing deadline' -->

- GIVEN a case type "Omgevingsvergunning" with `processingDeadline = "P56D"`
- WHEN the admin also sets `serviceTarget = "P42D"` (42 days)
- THEN the service target MUST be stored separately
- AND cases SHOULD display both the service target and the hard deadline

#### Scenario CT-05d: Deadline calculation on case creation
<!-- @e2e tests/e2e/case-type-deadline-on-case-creation.spec.ts 'P56D from 2026-03-01 is 2026-04-26, stored on the case and shown on its page; another start date moves it' -->

- GIVEN a case type with `processingDeadline = "P56D"`
- WHEN a case is created with `startDate = "2026-03-01"`
- THEN the case `deadline` MUST be calculated as "2026-04-26" (March 1 + 56 days)

---

### REQ-CT-06: Extension and Suspension Configuration

The system MUST support configuring extension and suspension rules on case types.

**Feature tier**: MVP (extension), V1 (suspension)

#### Scenario CT-06a: Enable extension with period
<!-- @e2e tests/e2e/case-type-extension-and-suspension-switches.spec.ts 'switching extension on with a 28-day period lets a case be extended by 28 days, once' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin sets `extensionAllowed = true` and `extensionPeriod = "P28D"`
- THEN cases of this type MUST allow one deadline extension of 28 days

#### Scenario CT-06b: Extension allowed without a period
@e2e exclude covered by tests/Unit/Settings/ExtensionAllowedWithoutAPeriodTest.php::testTheCaseTypeSchemaAcceptsExtensionWithoutAPeriod and ::testExtendingWithoutANamedDateIsRefused (phpunit)

Amended 12 Dec 2026 to the shipped product: refusing the save would refuse
CT-06a's own flow, where the admin switches extension on and then types the
period, each saved inline. The period is required where it is used instead.

- GIVEN a case type with `extensionAllowed = true`
- WHEN the admin leaves `extensionPeriod` empty
- THEN the save MUST be accepted
- AND extending a case of this type without a named new end date MUST be refused with `extension_period_not_configured`
- AND extending it with a named new end date after the current one MUST still be accepted

#### Scenario CT-06c: Disable extension
<!-- @e2e tests/e2e/case-type-extension-and-suspension-switches.spec.ts 'switching extension off greys out Extend on a case of that type and leaves its end date' -->

- GIVEN a case type "Klacht behandeling" in edit mode
- WHEN the admin sets `extensionAllowed = false`
- THEN the `extensionPeriod` field MUST be hidden or disabled
- AND cases of this type MUST NOT allow deadline extensions

#### Scenario CT-06d: Enable suspension (V1)
<!-- @e2e tests/e2e/case-type-extension-and-suspension-switches.spec.ts 'switching suspension on lets a handler suspend a case of that type' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin sets `suspensionAllowed = true`
- THEN cases of this type MUST allow suspension (pausing the deadline countdown)

#### Scenario CT-06e: Disable suspension (V1)
<!-- @e2e tests/e2e/case-type-extension-and-suspension-switches.spec.ts 'switching suspension off greys out Suspend on a case of that type' -->

- GIVEN a case type "Melding" with `suspensionAllowed = false`
- WHEN a handler attempts to suspend a case of this type
- THEN the system MUST reject the suspension

---

### REQ-CT-07: Result Type Management

The system SHALL support defining result types with archival rules for each case type. See wireframe 3.7 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CT-07a: Add result types to a case type
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'three results added with their archival rules are listed, and one deleted from its row is gone' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds result types:
  - "Vergunning verleend" (archiveAction: retain, retentionPeriod: P20Y, retentionDateSource: case_completed)
  - "Vergunning geweigerd" (archiveAction: destroy, retentionPeriod: P10Y, retentionDateSource: case_completed)
  - "Ingetrokken" (archiveAction: destroy, retentionPeriod: P5Y, retentionDateSource: case_completed)
- THEN each result type MUST be created as an OpenRegister object linked to the case type
- AND the admin list MUST display: name, archive action, retention period

#### Scenario CT-07b: Edit a result type
<!-- @e2e tests/e2e/case-type-parts-edit.spec.ts 'a result type kept for P20Y is changed to P25Y in its Edit dialog' -->

- GIVEN a result type "Vergunning verleend" with `retentionPeriod = "P20Y"`
- WHEN the admin changes `retentionPeriod` to "P25Y"
- THEN the result type MUST be updated
- AND the change MUST apply to future case closures only

#### Scenario CT-07c: Delete a result type
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'three results added with their archival rules are listed, and one deleted from its row is gone' -->

- GIVEN a result type "Ingetrokken" not referenced by any closed cases
- WHEN the admin deletes it
- THEN the result type MUST be removed from the case type

#### Scenario CT-07d: Delete result type in use -- blocked
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'deleting a result five closed cases carry is refused with the count, and the result stays' -->

- GIVEN a result type "Vergunning verleend" referenced by 5 closed cases
- WHEN the admin attempts to delete it
- THEN the system MUST reject the deletion
- AND display: "Cannot delete result type 'Vergunning verleend': referenced by 5 closed cases"

#### Scenario CT-07e: Retention date source options

- GIVEN the result type edit form
- WHEN the admin selects the `retentionDateSource` dropdown
- THEN the options MUST include: case_completed, decision_effective, decision_expiry, fixed_period, related_case, parent_case, custom_property, custom_date

---

### REQ-CT-08: Role Type Management

The system SHALL support defining allowed role types for each case type. See wireframe 3.7 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CT-08a: Add role types to a case type
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'four role types added with their generic roles are listed, and an unused one deleted from its row is gone' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds role types:
  - "Aanvrager" (genericRole: initiator)
  - "Behandelaar" (genericRole: handler)
  - "Technisch adviseur" (genericRole: advisor)
  - "Beslisser" (genericRole: decision_maker)
- THEN each role type MUST be created as an OpenRegister object linked to the case type
- AND the admin list MUST display: name, generic role

#### Scenario CT-08b: Generic role options
<!-- @e2e tests/e2e/case-type-confidentiality-and-generic-roles.spec.ts 'a role type offers the generic roles and stores the one picked' -->

- GIVEN the role type creation form
- WHEN the admin selects the `genericRole` dropdown
- THEN the options MUST include: initiator, handler, advisor, decision_maker, stakeholder, coordinator, contact, co_initiator

#### Scenario CT-08c: Role types restrict case role assignment

- GIVEN a case of type "Omgevingsvergunning" with role types ["Aanvrager", "Behandelaar", "Technisch adviseur", "Beslisser"]
- WHEN a user adds a participant to the case
- THEN the role selection MUST only show roles from the case type's role type list
- AND the user MUST NOT be able to assign "Zaakcoordinator" if it is not defined

#### Scenario CT-08d: Edit a role type
<!-- @e2e tests/e2e/case-type-parts-edit.spec.ts 'the role type "Technisch adviseur" is renamed to "Externe adviseur" and keeps its generic role' -->

- GIVEN a role type "Technisch adviseur" with genericRole "advisor"
- WHEN the admin renames it to "Externe adviseur"
- THEN the name MUST be updated
- AND existing role assignments on cases MUST reflect the new name

#### Scenario CT-08e: Delete a role type not in use
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'four role types added with their generic roles are listed, and an unused one deleted from its row is gone' -->

- GIVEN a role type "Beslisser" not assigned on any active cases
- WHEN the admin deletes it
- THEN the role type MUST be removed from the case type

---

### REQ-CT-09: Property Definition Management

The system SHALL support defining custom field requirements for each case type. See wireframe 3.7 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CT-09a: Add property definitions
<!-- @e2e tests/e2e/case-type-property-definitions.spec.ts '"Kadastraal nummer" and "Bouwkosten" are added and stored on the case type' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds property definitions:
  - "Kadastraal nummer" (format: text, maxLength: 20, requiredAtStatus: "In behandeling")
  - "Bouwkosten" (format: number, requiredAtStatus: "Besluitvorming")
  - "Oppervlakte" (format: number, no requiredAtStatus)
  - "Bouwlagen" (format: number, no requiredAtStatus)
- THEN each property definition MUST be created as an OpenRegister object linked to the case type
- AND the admin list MUST display: name, format, max length (if set), required at status (if set)

#### Scenario CT-09b: Property format options
<!-- @e2e tests/e2e/case-type-property-definitions.spec.ts 'the Kind picker offers string and number; a string offers the text, date and date-time formats' -->

- GIVEN the property definition creation form
- WHEN the admin selects the `format` dropdown
- THEN the options MUST include: text, number, date, datetime

#### Scenario CT-09c: Property with allowed values (enum)
<!-- @e2e tests/e2e/case-type-choice-list-in-new-case.spec.ts 'a case of the type offers only the four choices for Bouwtype' -->

- GIVEN the admin creating a property definition "Bouwtype"
- WHEN they set `allowedValues = ["Nieuwbouw", "Verbouw", "Uitbreiding", "Renovatie"]`
- THEN cases of this type MUST only accept values from this list for the "Bouwtype" field

#### Scenario CT-09d: Property required at status blocks status change
<!-- @e2e tests/e2e/case-type-property-required-at-status.spec.ts 'the stage that requires an unfilled property is refused and names it; clicking it leaves the case where it is' -->

- GIVEN a property "Kadastraal nummer" with `requiredAtStatus` referencing "In behandeling"
- AND a case that has not filled this property
- WHEN the user attempts to advance the case to "In behandeling"
- THEN the system MUST reject the status change
- AND display: "Cannot advance to 'In behandeling': required property 'Kadastraal nummer' is missing"

#### Scenario CT-09e: Property with maxLength validation
<!-- @e2e tests/e2e/case-type-property-max-length.spec.ts 'a 25-character value for a field capped at 20 is refused and the dialog stays open' -->

- GIVEN a property "Kadastraal nummer" with `maxLength = 20`
- WHEN a user enters a value with 25 characters
- THEN the system MUST reject the input
- AND display: "Value exceeds maximum length of 20 characters"

#### Scenario CT-09f: Delete a property definition
<!-- @e2e tests/e2e/case-type-property-definitions.spec.ts '"Oppervlakte" is deleted from the list and the store, the others stay' -->

- GIVEN a property definition "Oppervlakte" on case type "Omgevingsvergunning"
- WHEN the admin deletes it
- THEN the property definition MUST be removed
- AND existing property values on cases SHOULD be preserved (not deleted) but the field SHOULD no longer appear for new cases

---

### REQ-CT-10: Document Type Management

The system SHALL support defining required document types for each case type. See wireframe 3.7 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CT-10a: Add document types
<!-- @e2e tests/e2e/case-type-document-and-decision-types-add.spec.ts 'five document types added from the card are stored on the case type and listed with category and Required' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds document types:
  - "Bouwtekening" (category: "Tekening", required)
  - "Constructieberekening" (category: "Tekening", required)
  - "Situatietekening" (category: "Tekening")
  - "Welstandsadvies" (category: "Advies")
  - "Vergunningsbesluit" (category: "Besluit", required)
- THEN each document type MUST be created as an OpenRegister object linked to the case type
- AND the admin list MUST display: name, category, and whether it is required

#### Scenario CT-10b: Required document type
<!-- @e2e tests/e2e/case-type-required-document-type.spec.ts 'a document type added with Required switched on is stored as required and listed as required' -->

- GIVEN the document type creation form
- WHEN the admin switches "Required" on and saves
- THEN the document type MUST be stored with `isRequired = true`
- AND the admin list MUST show it as required

#### Scenario CT-10c: Document type required at status blocks status change

- GIVEN a document type "Welstandsadvies" with `requiredAtStatus` referencing "Besluitvorming"
- AND a case that has no "Welstandsadvies" file uploaded
- WHEN the user attempts to advance the case to "Besluitvorming"
- THEN the system MUST reject the status change
- AND display: "Cannot advance to 'Besluitvorming': required document 'Welstandsadvies' is missing"

#### Scenario CT-10d: Document type with confidentiality

- GIVEN a document type "Vergunningsbesluit" with `confidentiality = "case_sensitive"`
- WHEN a file of this type is uploaded to a case
- THEN the file SHOULD inherit the confidentiality level "case_sensitive"

#### Scenario CT-10e: Delete a document type
<!-- @e2e tests/e2e/case-type-document-types-card.spec.ts 'a document type deleted from its row is gone, and the document filed under it stays' -->

- GIVEN a document type "Situatietekening" on case type "Omgevingsvergunning"
- WHEN the admin deletes it
- THEN the document type MUST be removed from the case type
- AND existing uploaded files MUST NOT be deleted (files remain, only the requirement is removed)

---

### REQ-CT-11: Decision Type Management

The system SHALL support defining decision types for each case type.

**Feature tier**: V1

#### Scenario CT-11a: Add decision types
<!-- @e2e tests/e2e/case-type-document-and-decision-types-add.spec.ts '"Vergunningsbesluit" added from the Decision types card is stored on the case type with publication required' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin adds a decision type:
  - Name: "Vergunningsbesluit"
  - Category: "Vergunning"
  - Objection period: "P42D" (42 days)
  - Publication required: true
  - Publication period: "P14D" (14 days)
- THEN the decision type MUST be created as an OpenRegister object linked to the case type

#### Scenario CT-11b: Decision type restricts case decisions

- GIVEN a case of type "Omgevingsvergunning" with decision type "Vergunningsbesluit"
- WHEN a user creates a decision on the case
- THEN the decision type selection MUST only show types defined by the case type

#### Scenario CT-11c: Decision type with objection period
@e2e exclude covered by tests/Unit/Service/DecisionDocument/ObjectionTermDatesTest.php::testACaseTypesOwnTermLengthReplacesTheSixWeeks (phpunit)

The term length is read from the case type's remedy declaration (its
`termDays`, through `RemedyClauseDeclaration::termDaysFor`); a decision type's
own `objectionPeriod` is not read for it. Without a declared length the term is
the Awb 6:7 six weeks. Amended 22 Dec 2026 to the shipped product.

- GIVEN a case type that declares an objection term of 28 days
- WHEN a decision on such a case is made known on 2026-03-16
- THEN the system SHOULD calculate the objection deadline 2026-04-13
- AND the reminder date one week earlier, 2026-04-06

---

### REQ-CT-12: Confidentiality Default

The system SHALL support confidentiality defaults on case types. Cases inherit the case type's confidentiality level.

**Feature tier**: V1

#### Scenario CT-12a: Set confidentiality default
<!-- @e2e tests/e2e/case-type-confidentiality-and-generic-roles.spec.ts 'a case type set to Internal opens its new cases as intern' -->

- GIVEN a case type "Omgevingsvergunning" in edit mode
- WHEN the admin sets `confidentiality = "internal"`
- THEN new cases of this type MUST default to confidentiality "internal"

#### Scenario CT-12b: Confidentiality level options
<!-- @e2e tests/e2e/case-type-confidentiality-and-generic-roles.spec.ts 'the case type offers the eight confidentiality levels, least restrictive first' -->

- GIVEN the case type confidentiality dropdown
- WHEN the admin opens the dropdown
- THEN the options MUST include: public, restricted, internal, case_sensitive, confidential, highly_confidential, secret, top_secret
- AND the options MUST be ordered from least to most restrictive

#### Scenario CT-12c: Overriding confidentiality on a case
<!-- @e2e tests/e2e/case-type-confidentiality-and-generic-roles.spec.ts 'the handler raises that case to vertrouwelijk and the audit trail records it' -->

- GIVEN a case type with `confidentiality = "internal"`
- AND a case created with this type (default "internal")
- WHEN the handler changes the case confidentiality to "confidential"
- THEN the case MUST update to "confidential"
- AND the audit trail MUST record the change

---

### REQ-CT-13: Default Case Type Selection

The system MUST support selecting a default case type in admin settings. The default case type is pre-selected when creating new cases.

**Feature tier**: MVP

#### Scenario CT-13a: Set default case type
<!-- @e2e tests/e2e/case-type-default-mark.spec.ts 'marking a case type the default stars it in the list and New case pre-selects it' -->

- GIVEN case types "Omgevingsvergunning" (published), "Subsidieaanvraag" (published), "Klacht" (published)
- WHEN the admin marks "Omgevingsvergunning" as the default
- THEN "Omgevingsvergunning" MUST appear with a visual indicator (e.g., star) in the admin list
- AND the "New Case" form MUST pre-select "Omgevingsvergunning"

#### Scenario CT-13b: Only published case types can be default
<!-- @e2e tests/e2e/case-type-default-mark.spec.ts 'a draft case type cannot be marked the default' -->

- GIVEN a draft case type "Bezwaarschrift"
- WHEN the admin attempts to mark it as default
- THEN the system MUST reject the action
- AND display: "Only published case types can be set as default"

#### Scenario CT-13c: Change default case type
<!-- @e2e tests/e2e/case-type-default-mark.spec.ts 'marking another case type moves the star: one default at a time' -->

- GIVEN "Omgevingsvergunning" is the current default
- WHEN the admin sets "Subsidieaanvraag" as the new default
- THEN "Subsidieaanvraag" MUST become the default
- AND "Omgevingsvergunning" MUST lose its default status (only one default at a time)

---

### REQ-CT-14: Case Type Validation Rules

The system MUST enforce validation rules when creating or modifying case types.

**Feature tier**: MVP

#### Scenario CT-14a: Title is required
<!-- @e2e tests/e2e/case-type-form-validation.spec.ts 'without a title or a processing deadline the form names both and creates nothing' -->

- GIVEN a case type creation form
- WHEN the admin submits with an empty title
- THEN the system MUST reject with error: "Title is required"

#### Scenario CT-14b: Processing deadline is required
<!-- @e2e tests/e2e/case-type-form-validation.spec.ts 'without a title or a processing deadline the form names both and creates nothing' -->

- GIVEN a case type creation form
- WHEN the admin submits without a processing deadline
- THEN the system MUST reject with error: "Processing deadline is required"

#### Scenario CT-14c: Processing deadline must be valid ISO 8601 duration
<!-- @e2e tests/e2e/case-type-form-validation.spec.ts '8 weeks, 2 months and 1 year are stored as P8W, P2M and P1Y and read back the same; free text cannot be typed' -->

- GIVEN a case type in edit mode
- WHEN the admin enters "two months" as the processing deadline
- THEN the system MUST reject with error: "Processing deadline must be a valid ISO 8601 duration (e.g., P56D, P8W, P2M)"

#### Scenario CT-14d: Valid ISO 8601 durations accepted
<!-- @e2e tests/e2e/case-type-form-validation.spec.ts '8 weeks, 2 months and 1 year are stored as P8W, P2M and P1Y and read back the same; free text cannot be typed' -->

- GIVEN a case type in edit mode
- WHEN the admin enters any of: "P56D" (56 days), "P8W" (8 weeks), "P2M" (2 months), "P1Y" (1 year)
- THEN the system MUST accept the input
- AND display the human-readable equivalent

#### Scenario CT-14e: Required fields for case type
<!-- @e2e tests/e2e/case-type-create-as-draft.spec.ts 'without a title the form refuses to create and names the title; filling the title in lets it create' -->

- GIVEN a case type creation form
- WHEN the admin leaves the title empty
- THEN the system MUST reject the submission and name the missing title
- AND a draft MAY be saved with purpose, trigger, subject, origin, confidentiality and responsibleUnit still empty:
  the caseType schema requires only `title`, and those fields are checked when the case type is published
  (case-type-publish-validation, "A case type MUST NOT be published while ... is empty")

#### Scenario CT-14f: ValidUntil must be after validFrom
<!-- @e2e tests/e2e/case-type-validity-window.spec.ts 'an end before the start is refused with the sentence and nothing is stored; a later end is saved' -->

- GIVEN a case type with `validFrom = "2026-01-01"`
- WHEN the admin sets `validUntil = "2025-12-31"` (before validFrom)
- THEN the system MUST reject with error: "'Valid until' must be after 'Valid from'"

#### Scenario CT-14g: Extension period checked where it is used
<!-- @e2e tests/e2e/case-type-extension-and-suspension-switches.spec.ts 'extension switched on without a period saves, and extending a case of it is refused where it is used' -->

Amended 12 Dec 2026 to the shipped product, as CT-06b.

- GIVEN a case type with `extensionAllowed = true` and no `extensionPeriod`
- WHEN a handler extends a case of this type without naming a new end date
- THEN the extension MUST be refused with `extension_period_not_configured`

---

### REQ-CT-15: Case Type Admin UI Tabs

The case type page MUST be organised into the tabs board DqCaseType draws
(dossiq#2591; the board replaced wireframe 3.7, whose General, Statuses,
Results, Roles, Properties and Docs tabs the page no longer has):
Overview, Fields, Statuses, Phases and tasks, Rules, Rights, Privacy,
Translations, Versions and History. Tabs that do not fit the page width move
into a More menu at the end of the tab row, and stay reachable there. Editing
starts from the header's Edit button; a published version does not change in
place (REQ-CT-10).

**Feature tier**: MVP

#### Scenario CT-15a: Tab layout
@e2e tests/e2e/case-type-page-tabs.spec.ts

- GIVEN the admin opening a case type
- WHEN the page loads
- THEN the tab row MUST offer Overview, Fields, Statuses, Phases and tasks, Rules, Rights, Privacy, Translations, Versions and History, each as a tab or in the More menu
- AND Overview MUST be the active tab
- AND the header MUST offer Edit and Download

#### Scenario CT-15b: The Statuses tab lists the case type's statuses
@e2e tests/e2e/case-type-page-tabs.spec.ts

- GIVEN a case type with statuses
- WHEN the admin opens its Statuses tab
- THEN every status of the case type MUST be listed by name
- AND the tab MUST carry the number of statuses

---

### REQ-CT-16: Case Type Error Scenarios

The system MUST handle error scenarios gracefully for case type operations.

**Feature tier**: MVP

#### Scenario CT-16a: Publish incomplete case type
<!-- @e2e tests/e2e/case-type-publish-dialog.spec.ts 'a draft with a title and a deadline but no purpose, trigger or subject is refused: the dialog lists each missing field, and the type stays a draft' -->

- GIVEN a case type with title and processing deadline filled but no purpose, trigger, or subject
- WHEN the admin attempts to publish
- THEN the system MUST reject with validation errors listing all missing required fields

#### Scenario CT-16b: Add status type without order
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'a status without an order is not saved; the form offers the next place' -->

- GIVEN an admin adding a status type to a case type
- WHEN they submit without setting the `order` field
- THEN the system MUST either reject with "Order is required" or auto-assign the next sequential order number

#### Scenario CT-16c: Duplicate status type order
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'a second status at a place another status holds is refused' -->

- GIVEN a case type with status type "Ontvangen" at order 1
- WHEN the admin adds a new status type "Intake" also at order 1
- THEN the system MUST reject with error: "A status type with order 1 already exists. Each status type must have a unique order."

#### Scenario CT-16e: Duplicate status name on one case type
<!-- @e2e tests/e2e/case-type-statuses-editor.spec.ts 'a second status of the same name is refused on the name field, and accepted on another case type' -->

- GIVEN a case type with a status "Ontvangen"
- WHEN the admin adds a status "ontvangen", or renames another status of the same case type to "Ontvangen", through the form, the API or an import
- THEN the save MUST be refused with a message on the name field that the case type already has a status with that name
- AND the same name on a different case type MUST still be accepted
- AND an update that keeps a status's stored name (a reorder or a recolour) MUST NOT be refused

#### Scenario CT-16d: Delete case type with closed cases
<!-- @e2e tests/e2e/case-type-delete-from-the-list.spec.ts 'a draft whose only case is closed is not deleted: closed cases count as use, and the type and its statuses stay' -->

Amended 12 Dec 2026 to REQ-CT-DEL-1 and the shipped CaseTypeDeleteGuard: a
closed case still needs its case type (its terms, retention and archive
decision are read from it), so closed cases count as use.

- GIVEN a draft case type "Subsidieaanvraag" with 5 closed cases and 0 active cases
- WHEN the admin attempts to delete the case type
- THEN the delete MUST be refused with "Cases use this case type, so it cannot be deleted."
- AND the case type and its status types MUST remain

### Requirement: Case Type Pre-Seeded Data

@e2e exclude Bezwaar/Beroep case types ship as the `bezwaar-beroep` package, installed on request; covered by PHPUnit.

The system SHALL ship Bezwaar and Beroep case types, with their associated status types, role types, and workflow templates, as the `bezwaar-beroep` package. The package declares `install: on-request`: no repair step installs it by itself, and an administrator installs it from the setup wizard (or `occ dossiq:package:install bezwaar-beroep`).

**Feature tier**: V1

Installing the package SHALL create the following case types alongside existing ones:

| Case Type | Processing Deadline | Extension | Suspension | Origin |
|-----------|-------------------|-----------|------------|--------|
| Bezwaar | P6W | P6W | Yes | external |
| Beroep | P26W | No | Yes | external |

Each case type SHALL include its associated:
- Status types (see bezwaar-lifecycle and beroep-escalation specs)
- Role types (see bezwaar-lifecycle spec)
- Workflow template (see workflow-definition-model spec)

#### Scenario: The objection package installs on request

@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testTheShippedBezwaarPackageInstallsWithItsExampleCase and testOnlyAutomaticPackagesInstallAutomatically (phpunit): the installer writes the shipped package on request and installs nothing on request-only packages by itself

- **GIVEN** the shipped `bezwaar-beroep` package, which declares `install: on-request`
- **WHEN** an administrator installs it from the setup wizard
- **THEN** case types "Bezwaar" and "Beroep" SHALL exist in the dossiq register
- **AND** each SHALL have its complete set of status types, role types, and an active workflow template
- **AND** existing case types SHALL NOT be affected by the addition
- **AND** an installation that never asked for the package SHALL NOT have these case types

#### Scenario: Pre-seeded case types are not duplicated on re-run
@e2e exclude repair-time package install with no UI surface; covered by PackageInstallerTest::testASecondInstallOfTheSameVersionWritesNothing (no duplicate rows) and ::testANewerVersionKeepsARowEditedHereAndNamesIt (a local edit survives)

- **WHEN** the package is installed again on an installation that already has Bezwaar and Beroep case types
- **THEN** the system SHALL NOT create duplicate case types
- **AND** existing customizations to the case types SHALL be preserved

<!-- BEGIN retrofit-2026-05-24-case-types -->

### REQ-CT-17: Dossiq SHALL expose case-definition export endpoints + ZIP package format

@e2e exclude Backend PHP export controller spec; ZIP download and import covered by PHPUnit.

`OCA\Dossiq\Controller\CaseDefinitionController` SHALL provide `POST /api/case-definitions/export` (the case type in the `caseTypeId` parameter, the components to include in `components`) that returns a ZIP package (via `DataDownloadResponse`) containing the case type and all linked dependencies (workflow templates, role/group mappings, document templates) needed for round-trip portability to another dossiq instance. The ZIP SHALL be produced by `CaseDefinitionExportService::exportCaseDefinition()` and SHALL embed a `manifest.json` describing the package schema version, source instance, and contained object refs.

#### Scenario: Export a published case type
@e2e exclude covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php::testEveryComponentCarriesRealRows and testTheManifestNamesWhatThePackageCarries (phpunit): the ZIP is built by the export service with no rendered surface; the tests read each file of the package and its manifest
- **GIVEN** a published case type with workflow templates + roles
- **WHEN** a handler calls `POST /api/case-definitions/export` with the case type's id
- **THEN** the response SHALL be a ZIP download containing `schema.json`, `statuses.json`, `permissions.json`, `documents.json`, `metadata.json`, all linked `workflows/<name>.json` files, and a top-level `manifest.json`

### REQ-CT-18: Dossiq SHALL validate + import case-definition packages with explicit conflict reporting

@e2e exclude Backend PHP import service spec; package validation and import covered by PHPUnit.

`CaseDefinitionImportService::validatePackage()` SHALL inspect a ZIP package, parse `manifest.json`, and return a structured report of: (a) missing required files, (b) schema-version compatibility, (c) name/slug collisions against existing case types and templates, and (d) cross-reference integrity. Validation SHALL be a pure read — no side effects on the dossiq instance.

`CaseDefinitionImportService::importCaseDefinition()` SHALL run validation first, then create the case type and all linked objects atomically. On collision, the importer SHALL accept a caller-provided `conflictResolution` mode (`reject`, `rename`, `replace`) and SHALL surface its decisions in the response so the admin can audit what was created versus replaced.

`CaseDefinitionController::validate()` SHALL expose validation-only HTTP access (`POST /api/case-definitions/import?dryRun=true`) so admins can review a package before committing.

#### Scenario: Dry-run validates without persisting
- **WHEN** an admin calls `POST /api/case-definitions/import?dryRun=true` with a ZIP body
- **THEN** the response SHALL include the structured validation report and no objects SHALL be created

<!-- END retrofit-2026-05-24-case-types -->

---

### Requirement: You give each status a colour and a list visibility (REQ-CT-19)

You give each status a colour and choose whether it shows in lists. The
`statusType` schema SHALL carry `colour`, one of the NL Design System hue
names, and `hiddenInLists`, a boolean. The status badge on the case and the
Workflow board column SHALL render in that colour. The Cases index SHALL
leave cases in a hidden status out unless you ask for closed cases.

**Feature tier**: MVP

#### Scenario: A coloured status shows on the board
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** the status In behandeling of a type has the colour orange
- **WHEN** you open the Workflow board for that type
- **THEN** the In behandeling column header SHALL render in the orange token

#### Scenario: A coloured status shows on the case
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** the status In behandeling of a type has the colour orange
- **WHEN** you open a case currently in that status
- **THEN** the case's status badge SHALL render in the orange token

> **Added 2026-09-12.** REQ-CT-19 has always said "the status badge on the case
> AND the Workflow board column", and only the board half had a scenario. The
> case half had a test and nothing for it to cite, so it was anchorless and
> credited nothing. The badge is where a handler actually reads the status, so
> the half without a scenario was the half that matters most.

#### Scenario: A hidden status keeps its cases out of the list
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** the status Afgehandeld is marked hidden in lists
- **AND** three cases sit in Afgehandeld
- **WHEN** you open the Cases index
- **THEN** none of the three SHALL be listed
- **AND** the Closed chip SHALL list them

### Requirement: You derive a case type from a parent (REQ-CT-20)

You derive a case type from a parent and change only what differs. The
`caseType` schema SHALL carry `parentCaseType`, a reference to another case
type. A child SHALL inherit the parent's statuses, results, properties and
deadlines, and a row the child declares with the same name SHALL replace the
parent's. A chain that returns to itself SHALL be refused on save.

**Feature tier**: MVP

#### Scenario: A child shows its parent's statuses
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** the type Bezwaar has four statuses
- **AND** the type Bezwaar (verkort) names Bezwaar as its parent and declares none
- **WHEN** you open Bezwaar (verkort)
- **THEN** its Statuses tab SHALL list the four statuses marked Inherited

#### Scenario: A child overrides one deadline
@e2e tests/e2e/case-type-status-authoring.spec.ts

- **GIVEN** Bezwaar has a processing deadline of 12 weeks
- **AND** Bezwaar (verkort) sets its own deadline to 6 weeks
- **WHEN** you file a case of Bezwaar (verkort)
- **THEN** the case's deadline SHALL be 6 weeks after its start date

#### Scenario: A child inherits a deadline it does not declare
@e2e tests/e2e/case-type-parent-chain.spec.ts

- **GIVEN** Bezwaar has a processing deadline of 12 weeks
- **AND** Bezwaar (standaard) names Bezwaar as its parent and sets no deadline of its own
- **WHEN** you file a case of Bezwaar (standaard)
- **THEN** the case's deadline SHALL be 12 weeks after its start date

#### Scenario: A cycle is refused
@e2e tests/e2e/case-type-parent-chain.spec.ts

- **GIVEN** Bezwaar (verkort) names Bezwaar as its parent
- **WHEN** you set Bezwaar's parent to Bezwaar (verkort) and save
- **THEN** the save SHALL fail with a message naming the cycle

### Requirement: You configure everything a status is, on the page (REQ-CT-10)

You configure a status without editing register JSON. The Statuses tab of a
case type SHALL edit every property the `statusType` schema declares: name,
order, description, colour, role, whether it is final, whether cases in it stay
out of the Cases index, and its checklist. The add form and the edit form SHALL
be the same form. A status saved before a property existed SHALL open with that
property unset rather than with a guessed value, and saving it SHALL NOT write
back any property the schema does not declare.

**Feature tier**: MVP

#### Scenario: A functional administrator gives a status a colour and a role
@e2e tests/e2e/case-type-status-authoring.spec.ts

- **GIVEN** a case type with a status called In behandeling
- **WHEN** the administrator edits it, picks the colour orange and the role in progress, and saves
- **THEN** the status row SHALL show that colour
- **AND** a flow addressing the in-progress role SHALL resolve to this status

#### Scenario: A status asks for a checklist
@e2e tests/e2e/case-type-status-authoring.spec.ts

- **GIVEN** a status being edited
- **WHEN** the administrator adds the checklist item Check identity and marks it required
- **AND** saves
- **THEN** the status row SHALL report one checklist item
- **AND** a case entering that status SHALL get a task called Check identity

#### Scenario: A blank checklist row is not saved
<!-- @e2e tests/e2e/case-type-status-authoring.spec.ts 'a status saved with one filled checklist item and one blank row keeps only the filled item' -->

- **GIVEN** a status with one filled checklist item and one empty row
- **WHEN** the administrator saves
- **THEN** only the filled item SHALL be stored, because a task with no title is unactionable

#### Scenario: An older status opens without inventing values
<!-- @e2e tests/e2e/case-type-status-edit-dialog.spec.ts 'an older status opens with no colour and saves without the retired keys' -->

- **GIVEN** a status saved before colour, role, hiddenInLists and checklist existed
- **WHEN** the administrator opens it
- **THEN** its colour SHALL be unset rather than grey, because a form that opens on grey saves grey
- **AND** saving it SHALL NOT carry back the notifyInitiator and notificationText properties it arrived with

### Requirement: A grant scheme is a case type (REQ-CT-21)

A grant scheme is the blueprint a category of cases is governed by, which is the
sentence that defines a case type. The system SHALL model a subsidieregeling as
a `caseType` plus its `propertyDefinition` records, and SHALL NOT carry a
parallel `subsidieRegeling` schema for the same concept.

Four of the retired schema's properties map onto fields the case type already
has: `schemeName` onto `title`, `termStart` and `termEnd` onto `validFrom` and
`validUntil`, `requestTermWeeks` onto `processingDeadline`, and `legalBasis`
onto `purpose`. The remaining grant-specific properties become
`propertyDefinition` records scoped to that case type.

`requestTermWeeks` was a bare integer and `processingDeadline` is an ISO-8601
duration. The migration SHALL convert it, because an integer stores happily and
is understood by neither the renderer nor the Awb 4:13 deadline calculation.

`subsidieAanvraag.subsidyScheme` SHALL `$ref` `caseType`. It was already a uuid
reference, so the shape of the property does not change.

#### Scenario: A migrated scheme carries its fields, not just its name
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **GIVEN** an instance holding subsidieRegeling objects
- **WHEN** the migration has run
- **THEN** each scheme SHALL exist as a `caseType`
- **AND** its `validFrom`, `validUntil` and `purpose` SHALL be non-empty, not merely present

#### Scenario: The decision term becomes a duration, not an integer
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **GIVEN** a scheme whose `requestTermWeeks` was 13
- **WHEN** the migration has run
- **THEN** the case type's `processingDeadline` SHALL read as an ISO-8601 duration such as `P13W`

#### Scenario: The grant-specific properties survive as property definitions
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **GIVEN** a scheme carrying `plafond`, `targetGroup` and `auditorsStatementThreshold`
- **WHEN** the migration has run
- **THEN** each SHALL exist as a `propertyDefinition` on the migrated case type

### Requirement: A property definition can carry an enum or a JSON document (REQ-CT-22)

`propertyDefinition.propertyType` SHALL offer `enum` and `json` alongside the
scalar types. An `enum` carries its allowed values in `enumValues`. A `json`
carries a JSON Schema and is validated as a document rather than as a scalar.

Both exist because of what the alternative does. Flattening a four-value enum to
a bare string keeps the value and loses the constraint, and flattening a JSON
Schema keeps the text and loses the shape. Neither loss raises anything, so a
migration that flattened would report the same success as one that did not.

#### Scenario: An enum property keeps its allowed values
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **GIVEN** a scheme carrying `interimReportFrequency` with four allowed values
- **WHEN** the migration has run
- **THEN** its `propertyDefinition` SHALL have `propertyType` `enum`
- **AND** its `enumValues` SHALL still list those values, because an enum with no `enumValues` is indistinguishable from a string

### Requirement: Schemes are administered on the Case types index (REQ-CT-23)

The `/subsidieregelingen` page and its Subsidy schemes menu entry SHALL be
retired. A grant scheme is administered where every other case type is
administered, on the Case types index, so there is one index over blueprints
rather than two.

Retiring the route SHALL NOT break it. The route SHALL fall through rather than
error, so a bookmark or an old link lands somewhere rather than on a server
error.

The `subsidieRegeling` schema SHALL be retained for one release, marked
deprecated, and removed only once the migration has run everywhere. A schema the
register no longer carries returns zero rows, and a migration that reads nothing
reports the same success as one that had nothing to do. For the same reason the
repair step SHALL report the counts it converted rather than reporting success.

#### Scenario: The menu offers Case types and not Subsidy schemes
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **WHEN** a handler opens the app navigation
- **THEN** it SHALL NOT carry a Subsidy schemes entry
- **AND** it SHALL carry a Case types entry, because the absence check alone would pass on a build where the capability vanished

#### Scenario: The retired route falls through rather than erroring
@e2e tests/e2e/spec-coverage/subsidieregeling-is-a-casetype.spec.ts

- **WHEN** a handler opens `/subsidieregelingen`
- **THEN** no scheme index SHALL render, tested on the page's own create control rather than a heading
- **AND** the page SHALL NOT show a server error

### Requirement: Creating a case type asks the twelve authoring fields, in two columns (REQ-CT-24)

The Add control on the Case types index SHALL open a form scoped to the fields
an author fills when naming a new blueprint, laid out in two columns at large
dialog width.

The form SHALL ask for `title`, `identifier`, `category`, `handlingModel`,
`confidentiality`, `processingDeadline`, `validFrom`, `isDraft`,
`parentCaseType`, `description`, `purpose` and `trigger`, and SHALL NOT ask for
the versioning, relation, privacy and specialist coding properties the
`caseType` schema declares. Later requirements add to the same form, each in
its declared order slot: `shortName` (case-type-short-name), `serviceTarget`
and `notificationDomain` (REQ-CT-SVC-1), the fields publication requires
(`subject`, `origin`, `responsibleUnit`, `handling.teams`) and `colour` and
`icon`. Every field it omits SHALL remain editable on the case type's own
detail page, so narrowing the create form takes nothing away.

The form SHALL open on `title`. Not one of the schema's properties carries an
`order`, so the field sort falls through to alphabetical and an unordered form
opens on `category` with `title` in tenth place.

`description`, `purpose` and `trigger` SHALL render as multi-line fields and
SHALL span both columns. The schema declares all three as plain strings with no
`maxLength`, which resolves to a single-line input for what is a paragraph.

The form SHALL NOT ask for `initialStatus`. It is a reference to a `statusType`
filtered by `caseType`, and at create time the case type has no id and therefore
no statuses, so the picker would fetch unfiltered and offer every other type's
statuses. A type's statuses are authored on its detail page, once it exists.

#### Scenario: The create form asks the twelve authoring fields and not the rest
@e2e tests/e2e/case-type-create-form.spec.ts

- **WHEN** an author opens the Add control on the Case types index
- **THEN** the form SHALL ask for each of the twelve authoring fields
- **AND** it SHALL NOT ask for the versioning, relation, privacy or specialist coding fields

#### Scenario: The form opens on the title rather than alphabetically
@e2e tests/e2e/case-type-create-form.spec.ts

- **WHEN** an author opens the create form
- **THEN** the first field SHALL be the title
- **AND** the fields SHALL follow the declared authoring order rather than an alphabetical one

#### Scenario: The fields are laid out in two columns
@e2e tests/e2e/case-type-create-form.spec.ts

- **WHEN** an author opens the create form
- **THEN** the single-line fields SHALL occupy exactly two columns, measured from their rendered positions rather than from a class name
- **AND** the three prose fields SHALL each span the full width of the form

#### Scenario: The starting status is not asked for at create time
@e2e tests/e2e/case-type-create-form.spec.ts

- **WHEN** an author opens the create form
- **THEN** it SHALL NOT offer a starting status field

### Requirement: An exported case type carries its own configuration (REQ-CT-40)

You move a case type between instances and it arrives whole.
`CaseDefinitionExportService::exportComponent()` SHALL read each requested
component from OpenRegister and SHALL NOT return a fixed empty shape. The
`schema` component carries the case type object and its property definitions,
`statuses` its status types and the transitions its workflow templates
declare, `permissions` its role types and their group bindings, `documents`
its document types, `metadata` its result types and the decision types the
case type references, and `workflows` the workflow templates bound to it.

The transitions SHALL come from the workflow templates and not from the
status types, because `statusType` declares none: a `transitions` list read
off the status types would be empty beside a populated `statusTypes`, which
reads as a case type whose statuses connect to nothing. The decision types
SHALL come from the case type's own reference list for the same reason: they
carry no `caseType` back-reference, so read as rows they answer the empty set
on every instance.

#### Scenario: A seeded case type exports its statuses
@e2e exclude Backend export service, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, test testASeededCaseTypeExportsItsStatuses.

- **GIVEN** a case type with two status types and one transition between them
- **WHEN** the export runs with the `statuses` component
- **THEN** `statuses.json` SHALL list both status types by id and title
- **AND** it SHALL list the transition with its source and target status

#### Scenario: An unknown case type is refused
@e2e exclude Backend export service, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, test testAnUnknownCaseTypeIsRefusedBeforeAnythingIsWritten.

- **GIVEN** a case type id that no object answers to
- **WHEN** the export runs
- **THEN** the service SHALL throw
- **AND** no ZIP SHALL be written

### Requirement: The manifest names what the package contains (REQ-CT-41)

`buildManifest()` SHALL take `caseType.slug` and `caseType.title` from the
case type object rather than echoing the requested id, and SHALL fill
`dependencies` with every object ref the exported components point at, so an
importer can refuse a package whose references it cannot resolve.

#### Scenario: The manifest lists the workflow templates
@e2e exclude Backend export service, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, test testTheManifestNamesWhatThePackageCarries.

- **GIVEN** a case type bound to one workflow template
- **WHEN** the export runs with every component
- **THEN** `manifest.json` `dependencies` SHALL contain that template's ref
- **AND** `manifest.json` `caseType.slug` SHALL be the object's slug

### Requirement: An import writes the objects or says it did not (REQ-CT-42)

`CaseDefinitionImportService::importComponent()` SHALL create or update the
OpenRegister objects of its component under the caller's `conflictResolution`
mode, and SHALL return the ids it created and the ids it replaced. A
component that writes nothing SHALL NOT report `status: 'success'`.

The import SHALL keep the ids the package carries. Every child row carries a
`caseType` back-reference by id, so minting a new id for the case type would
leave every status type, role type and document type pointing at nothing. A
CONFLICT SHALL be this instance already holding that id, which is a different
question from the package carrying one. A component whose rows were all
skipped under `skip` SHALL report `skipped` rather than `success`: leaving
what is already here alone is not a write.
`importWorkflows()` SHALL deploy each workflow entry through the existing
workflow path, or SHALL return `status: 'error'` naming the entry it could
not deploy. Counting files SHALL NOT be reported as an import.

#### Scenario: An imported case type exists afterwards
@e2e exclude Backend import service, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, tests testEveryComponentCarriesRealRows and testAComponentThatWritesNothingIsNotASuccess.

- **GIVEN** an empty register and a package holding one case type with two
  statuses
- **WHEN** the import runs
- **THEN** the case type and both status types SHALL exist in the register
- **AND** the response SHALL name the three created ids

#### Scenario: A failed write is reported as an error
@e2e exclude Backend import service, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, test testAHalfWrittenComponentIsRolledBack.

- **GIVEN** a package whose `statuses.json` references a case type that is not
  in the package
- **WHEN** the import runs
- **THEN** the `statuses` component SHALL report `status: 'error'`
- **AND** no status type SHALL have been created

### Requirement: A case type survives a round trip (REQ-CT-43)

Export then import SHALL reproduce the case type. A case type exported from
one register and imported into an empty register SHALL match the original on
every exported property, status type, transition, role binding, document type
and result type.

#### Scenario: Export and import reproduce the case type
@e2e exclude Backend round trip, covered by tests/Unit/Service/CaseDefinitionPortabilityTest.php, test testACaseTypeSurvivesARoundTrip.

- **GIVEN** a case type with two statuses, one role, one document type and one
  workflow template
- **WHEN** it is exported and imported into an empty register
- **THEN** the imported case type SHALL match the original field by field
- **AND** its statuses, role, document type and workflow template SHALL match

### Requirement: A status has a label the applicant reads (REQ-CT-25)

`statusType` SHALL carry optional `publicLabel` and `publicDescription`.
Every citizen-facing surface SHALL show `publicLabel`, or `name` when it is
empty, and `publicDescription` when set and nothing at all when it is not:
`#PublicStatus`, the portal contribution, and an OpenRegister access link
minted on the case. The case SHALL carry the resolved words as
`statusPublicLabel` and `statusPublicDescription`, because those surfaces are
handed the case and cannot follow its status reference. The ZGW mapping SHALL
write `publicLabel` to `statustype.statustekst`. The status editor on the case
type page SHALL offer both fields.

#### Scenario: The applicant reads the public label
@e2e tests/e2e/citizen-status-labels.spec.ts

- **GIVEN** a status "Toets register B" with public label "We check your application"
- **WHEN** somebody with no account opens a link to a case in that status
- **THEN** they SHALL read "We check your application", and neither the status
  name nor its internal description

#### Scenario: No label, no change
@e2e tests/e2e/citizen-status-labels.spec.ts

- **GIVEN** a status without a public label
- **WHEN** a case in that status is read through a link
- **THEN** it SHALL show the status name, and no description at all

#### Scenario: The author sets it on the status row
@e2e tests/e2e/case-type-status-authoring.spec.ts

- **GIVEN** the status editor of a case type
- **WHEN** you open a status
- **THEN** Public label and Public description SHALL be offered

### Requirement: A case type sets when its cases turn critical and almost due in the queue

The case type MUST offer two optional integer fields, `queueCriticalDays`
(0 to 60) and `queueWarningDays` (0 to 120), on the General tab of the case
type editor, labelled "Critical from, working days left" and "Almost due from,
working days left", with a hint that an empty field uses the instance default
from the admin settings. They steer only the deadline tier of the work queue
(see `werkvoorraad-intelligent-queue`); they are separate from
`statutoryWarningDays` and `plannedWarningDays`, which name a warning on one
specific term.

#### Scenario: The editor offers both fields, empty by default
<!-- @e2e tests/e2e/case-type-queue-thresholds.spec.ts 'both thresholds are offered as number fields and are empty on a case type that sets neither' -->

- GIVEN an administrator opens a case type's General tab
- THEN two number fields for the queue thresholds MUST be shown
- AND both MUST be empty when the case type sets neither

#### Scenario: A value saves on the case type
<!-- @e2e tests/e2e/case-type-queue-thresholds.spec.ts '10 typed into Critical from is stored as queueCriticalDays 10 and reads back on the card' -->

- GIVEN an administrator enters 10 in "Critical from, working days left"
- WHEN the case type is saved
- THEN the case type MUST carry `queueCriticalDays` 10

### Requirement: A case type names the teams that handle it (REQ-CT-44)

A case type SHALL name the teams that handle its cases as Nextcloud group ids:
its default group (`handling.defaultGroup`, REQ-SEED-01) and the groups in
`handling.teams`. The default group SHALL always count as a handling team.
`CaseTypeHandling::teams()` SHALL be the one reader and SHALL return the
default group first, then `handling.teams` in order, without duplicates and
without empty ids. An administrator SHALL set `handling.teams` on the case type
form as "Handling teams", a choice of Nextcloud groups, and saving SHALL keep
the other switches of the handling block. A user is in a team when Nextcloud
says they are a member of that group; dossiq SHALL keep no member list of its
own for this.

#### Scenario: The default group and the extra teams together
@e2e exclude A pure reader over a case type row, asserted in CaseTypeHandlingSwitchesTest.
- **GIVEN** a case type whose default group is `vergunningen` and whose `handling.teams` is `["handhaving", "vergunningen", ""]`
- **WHEN** its handling teams are read
- **THEN** they SHALL be `["vergunningen", "handhaving"]`

#### Scenario: A case type that names only a default group is linked
@e2e exclude A pure reader, asserted in CaseTypeHandlingSwitchesTest.
- **GIVEN** a case type with a default group `woo` and no `handling.teams`
- **WHEN** its handling teams are read
- **THEN** they SHALL be `["woo"]`

#### Scenario: An administrator adds a handling team
<!-- @e2e tests/e2e/case-type-handling-teams-in-the-form.spec.ts 'picking Toezicht en handhaving under Handling teams stores ["handhaving"] and keeps the rest of the handling block' -->
- **GIVEN** an administrator on a case type's General tab
- **WHEN** they choose "Toezicht en handhaving" under Handling teams
- **THEN** the form SHALL hold `handling.teams` `["handhaving"]`
- **AND** the default group, handler, messages and intake screen of the block SHALL be unchanged

### Requirement: A shipped case type is published unless it says otherwise (REQ-CT-45)

Every case type the app ships SHALL declare `isDraft`. A shipped case type meant for
handlers SHALL declare `isDraft: false`, so the new case form offers it on a fresh
install. On an existing install the app SHALL publish, once, the shipped case types
that were stored as drafts only because their seed left `isDraft` unset, and SHALL
NOT change them again after that run.

#### Scenario: A fresh install offers every shipped case type
@e2e exclude a fresh install is not something an e2e run can make; proven by tests/Unit/Repair/PublishSeededCaseTypesTest.php::testEveryShippedCaseTypeDeclaresIsDraft

- **GIVEN** the shipped case type seeds
- **WHEN** they are read
- **THEN** every case type SHALL declare `isDraft`, and the 13 named in this change SHALL declare `false`

#### Scenario: An existing install publishes the seeded drafts once
@e2e exclude a repair step has no screen; proven by tests/Unit/Repair/PublishSeededCaseTypesTest.php::testTheSeededDraftsArePublishedAndNothingElse

- **GIVEN** an install where "Sloopmelding" is stored with `isDraft: true` and an administrator's own case type is a draft
- **WHEN** the repair step runs
- **THEN** "Sloopmelding" SHALL be stored with `isDraft: false`
- **AND** the administrator's own draft SHALL be left a draft

#### Scenario: A later draft is left alone
@e2e exclude a repair step has no screen; proven by tests/Unit/Repair/PublishSeededCaseTypesTest.php::testARecordedRunDoesNotRunAgain

- **GIVEN** the step has run once on this instance
- **WHEN** an administrator makes "Sloopmelding" a draft and repair runs again
- **THEN** "Sloopmelding" SHALL stay a draft

### Requirement: A case type save is judged by the flow it names @e2e exclude backend save listener, no UI change: covered by PHPUnit

A check made while a case type is saved SHALL read the moves of the flow the
incoming case type names in `workflowDefinition`. Only when that name is empty
or does not resolve to a stored flow SHALL it fall back to the case type's
active flow.

#### Scenario: An upgraded instance holds an older active flow

- **GIVEN** an instance whose active flow for the Woo case type has no move from Ontvangst to Afgehandeld
- **AND** the shipped case type names flow `cb967581-…`, which has that move
- **WHEN** the shipped case type is saved
- **THEN** the portal withdrawal check passes and the case type is written

#### Scenario: The named flow is not stored

- **WHEN** the saved case type names a flow the instance does not hold
- **THEN** the check judges the active flow, as before

### Requirement: Packages installed on upgrade are followed by the register import @e2e exclude repair step run by occ upgrade, no UI: covered by PHPUnit

The shipped package step SHALL run on install and on every upgrade, and a
package at the version already installed SHALL write nothing. When the step
installed a package, it SHALL import the register configuration again, unforced,
and name every shipped object that import still could not write.

#### Scenario: The Woo flow arrives with the upgrade

- **GIVEN** an upgraded instance holding the Woo case type at version 1, without a handling team and without flow `cb967581-…`
- **WHEN** the upgrade runs the package step
- **THEN** the `woo-verzoek` package writes the flow
- **AND** the register is imported again, so the case type is updated to 1.4.7 with `handling.defaultGroup: behandelaars` and the flow

#### Scenario: Nothing new to install
@e2e exclude covered by tests/Unit/Repair/InstallShippedPackagesTest.php::testCurrentPackagesImportNothing (phpunit)

- **WHEN** every automatic package is already current
- **THEN** the register is not imported again

### Requirement: An open case without a team takes its case type's handling team @e2e exclude repair step run by occ upgrade, no UI: covered by PHPUnit

On install and on every upgrade, every open case whose `assignedGroup` is empty
SHALL be given its case type's current handling group
(`handling.defaultGroup`). A case that has a team, a closed case, and a case of
a case type without a handling group SHALL be left as they are. Only
`assignedGroup` SHALL be written, and a second run SHALL write nothing.

#### Scenario: A case filed while its case type had no handling block
@e2e exclude covered by tests/Unit/Repair/AssignOpenCasesTheirCaseTypeTeamTest.php::testOnlyOpenCasesWithoutATeamGetTheHandlingTeam (phpunit)

- **GIVEN** an open case of the Woo case type with no `assignedGroup`
- **AND** the case type now has `handling.defaultGroup: behandelaars`
- **WHEN** the upgrade runs the repair step
- **THEN** the case's `assignedGroup` is `behandelaars` and its other fields are unchanged

#### Scenario: A case that already has a team

- **WHEN** an open case's `assignedGroup` names another team
- **THEN** the repair step leaves it

#### Scenario: A closed case

- **WHEN** a case without a team is in a final status
- **THEN** the repair step leaves it

### Requirement: A case type answers its phases with their tasks (REQ-CTP-1)

`GET /api/case-types/{id}/phases` SHALL answer the case type's statuses as
phases in their order, each with the tasks of the active workflow definition
whose step names that status, in step order, with title, role, lead time and
whether the step is required, and the acts available in every phase. A step
whose task is switched off SHALL be left out; a step naming an unknown status
SHALL be listed under `unplaced`. An unreadable case type SHALL answer 404.

#### Scenario: Tasks sit under their phase
@e2e exclude a read endpoint covered by tests/Unit/Service/CaseType/CaseTypePhasesTest.php

- **GIVEN** a case type with statuses Ontvangst and Beoordeling and steps on both
- **WHEN** its phases are requested
- **THEN** each step SHALL be listed under its status, in order

### Requirement: Example rows are written in the shape their schemas declare

Before the writer gets them, a package's example rows SHALL have every
property that JsonEncodedStringProperties lists for their schema encoded as a
JSON string, and each row SHALL match its schema's types, enums and required
properties.

#### Scenario: A shipped package installs with its example case
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testTheShippedBezwaarPackageInstallsWithItsExampleCase (phpunit)
- GIVEN an instance that loaded example data
- WHEN bezwaar-beroep is installed
- THEN its example case is written, with `statusHistory` as a JSON string

#### Scenario: Every shipped example row matches its schema
@e2e exclude covered by tests/Unit/Settings/PackageExampleRowsMatchTheirSchemasTest.php::testEveryExampleRowMatchesItsSchemaAsWritten (phpunit)
- GIVEN every `examples/*.json` file of every shipped package
- WHEN its rows are prepared as the installer writes them
- THEN no row has a property of another type than its schema declares

### Requirement: A case type's statuses and fields are edited from its page (REQ-CT-PARTS-1)

The CaseTypeDetail page MUST let the admin edit a status or a field of the
case type from its list, and MUST offer deleting a row from the list. Amended
12 Dec 2026 to the shipped product: a status is edited in a dialog from its
row on the Statuses card; there is no StatusTypeDetail page.

#### Scenario: open a status
<!-- @e2e tests/e2e/case-type-status-edit-dialog.spec.ts 'Edit on a status row opens its dialog with its fields filled in' -->
- GIVEN a case type with statuses
- WHEN the admin chooses Edit on a status's row in the Statuses card
- THEN the status's edit dialog opens with its fields filled in

#### Scenario: delete a field
- GIVEN a case type with a field
- WHEN the admin chooses Delete on the field's row
- THEN the field is deleted through the object API, with an Undo

### Requirement: A case type is deleted only while it is an unused draft (REQ-CT-DEL-1)

Deleting a case type through any path MUST be refused when it is published or
when a case uses it, and an allowed delete MUST remove the case type's status
types.

#### Scenario: delete a published case type
<!-- @e2e tests/e2e/case-type-delete-from-the-list.spec.ts 'a published case type is not deleted: the page says why, and the type and its statuses stay' -->
- GIVEN a published case type
- WHEN it is deleted through the object API
- THEN the delete is refused with "A published case type cannot be deleted"

#### Scenario: delete an unused draft
<!-- @e2e tests/e2e/case-type-delete-from-the-list.spec.ts 'an unused draft is deleted after a confirmation, and its two status types go with it' -->
- GIVEN a draft case type no case uses, with two status types
- WHEN it is deleted
- THEN the delete goes ahead and both status types are removed

### Requirement: An email template keeps its earlier wording on every write path (REQ-CT-TPL-1)

A change to an email template's name, subject or body MUST keep the earlier
wording as an inactive copy and raise the template's version, whichever API
made the change.

#### Scenario: edit a message from the case type page
@e2e exclude covered by tests/Unit/Listener/EmailTemplateVersionListenerTest.php::testAChangedWordingKeepsTheEarlierOneAsAnInactiveCopy (phpunit)

- GIVEN an active template at version 2
- WHEN its body is changed through the object API
- THEN an inactive copy at version 2 holds the earlier body
- AND the template is at version 3 with previousVersion pointing at the copy

### Requirement: The Case types pages are the only case type editor (REQ-CT-EDIT-1)

Case types MUST be created and edited on the Case types and CaseTypeDetail
pages; the Nextcloud admin settings MUST link there instead of carrying an
editor of their own.

#### Scenario: an administrator looks for the case type editor in admin settings
<!-- @e2e tests/e2e/case-type-editor-link-in-admin-settings.spec.ts 'the Case type management section links to the Case types page, and the link opens it' -->
- GIVEN the dossiq admin settings page
- WHEN the administrator reads the Case type management section
- THEN it links to the Case types page

#### Scenario: edit a status's checklist
- GIVEN a case type with a status
- WHEN the administrator opens the case type's Statuses tab
- THEN the statuses editor offers the status's checklist and field rules

#### Scenario: edit or reorder a status that has a capacity
<!-- @e2e tests/e2e/case-type-status-planning-keys.spec.ts 'renaming a status with capacity 12 keeps its capacity and phase term' -->
- GIVEN a status with capacity 12 and a phase term
- WHEN the administrator renames it, or drags it to another position
- THEN the saved status still has capacity 12 and its phase term


### Requirement: A case type's statuses and fields are edited on its page

The case type page SHALL edit its statuses and its own fields through object lists declared in the manifest. A status reorder SHALL write only `order`. A status or field edit SHALL write only the keys it changed. A status's order SHALL be unique among the type's statuses. Every form field SHALL be bound to a property its schema declares, or be a field that is not stored.

#### Scenario: Renaming a status keeps its planning keys
<!-- @e2e tests/e2e/case-type-status-planning-keys.spec.ts 'renaming a status with capacity 12 keeps its capacity and phase term' -->

- **GIVEN** a status with capacity 5 and phaseTermDays 10
- **WHEN** the reader renames it on the case type page and saves
- **THEN** the status keeps capacity 5 and phaseTermDays 10

#### Scenario: A choice list needs choices or a scheme
<!-- @e2e tests/e2e/case-type-fields-delete-undo-and-choices.spec.ts 'a field with Choice list on and no choices or scheme is not saved: the form asks for the choices' -->

- **GIVEN** a field with "Choice list" on, no choices and no concept scheme
- **WHEN** the reader saves
- **THEN** the form asks for the choices

### Requirement: A case type states its service target and notification domain (REQ-CT-SVC-1)

A case type MUST be able to carry a service target, an ISO 8601 duration the
organisation aims to finish a case within. The case type page MUST show the
service target with the terms and the notification domain with the case type,
and the create form MUST ask both.

#### Scenario: set a service target at creation
<!-- @e2e tests/e2e/case-type-service-target-at-creation.spec.ts 'a case type created with service target P42D and domain Zaken shows P42D under Terms and Zaken under Case type' -->
- GIVEN the Case types page
- WHEN an administrator creates a case type with service target P42D and notification domain Zaken
- THEN the case type page shows P42D under Terms and Zaken under Case type

### Requirement: Stored legacy archival actions are mapped onto the enum (REQ-CT-ARCH-1)

On upgrade, a result type whose `archivalAction` holds `retain` MUST be
rewritten to `bewaren`, and one holding `destroy` to `vernietigen`. The step
MUST read and write as the system user, MUST leave every other value alone,
and running it again MUST change nothing.

#### Scenario: a result type saved by the retired editor
@e2e exclude covered by tests/Unit/Repair/MapLegacyArchivalActionsTest.php::testLegacyValuesAreMappedAndTheRestIsLeftAlone (phpunit)
- GIVEN a result type with archivalAction `destroy`
- WHEN dossiq is upgraded
- THEN its archivalAction reads `vernietigen`

#### Scenario: a second upgrade
@e2e exclude covered by tests/Unit/Repair/MapLegacyArchivalActionsTest.php::testASecondPassOverMappedRowsWritesNothing (phpunit)
- GIVEN every legacy value has been mapped
- WHEN the step runs again
- THEN nothing is written

### Requirement: A case type carries a colour and an icon

A case type SHALL have an optional `colour` from the hue list `statusType.colour` uses (which includes `teal`) and an
optional `icon` naming a registered icon. Every shipped case type SHALL name both. The case type form and card SHALL
offer the colour as a select with a swatch per hue and the icon as a select that shows each icon. The type pill on a
case, the case type tag in the case lists and a pinned case type's menu entry SHALL show the case type's colour and
icon.

#### Scenario: a Woo request
<!-- @e2e tests/e2e/case-type-colour-icon-and-status-pills.spec.ts 'a Woo request case has a red type pill, and the Woo request menu entry shows the document icon' -->

- **GIVEN** a case of the shipped Woo-verzoek case type
- **THEN** its type pill is red with the document icon
- **AND** the Woo-verzoek entry in the menu shows the document icon

#### Scenario: a case type without them
<!-- @e2e tests/e2e/case-type-colour-icon-and-status-pills.spec.ts 'a case type with no colour and no icon draws a neutral type pill and a filter icon in the menu' -->

- **GIVEN** a case type with no colour and no icon
- **THEN** its pill and tags draw as before and its menu entry shows the filter icon

### Requirement: A shipped status takes the colour its boards draw

Every status dossiq ships SHALL name the colour the palette gives its name. An upgrade SHALL give a status dossiq seeded
that colour while the status holds no colour, grey, or the colour dossiq shipped it with, and SHALL leave any other
colour, and every status an administrator created, as it is.

#### Scenario: a case in progress
<!-- @e2e tests/e2e/case-type-colour-icon-and-status-pills.spec.ts 'a case in the shipped status In behandeling has a purple status pill, in both structures' -->

- **GIVEN** a case in the shipped status "In behandeling"
- **THEN** its status pill is purple

#### Scenario: a colour an administrator chose
<!-- @e2e tests/e2e/case-type-admin-status-colour-survives-upgrade.spec.ts 'a shipped status set to red on the Statuses tab is still red after the upgrade step' -->

- **GIVEN** a shipped status whose colour an administrator set to red
- **WHEN** dossiq upgrades
- **THEN** the status stays red

### Requirement: A status badge sets the theme's pill text

A status badge SHALL set its text to the theme's pill text for its hue (`--nl-color-<hue>-text`) when the theme names
one, and to the hue mixed 65% into the main text (the main text for a `-light` colour) otherwise.

#### Scenario: under the Zuiddrecht set

- **GIVEN** a case in a status coloured blue
- **THEN** its status pill text is the set's #234A78 on #EAF0F7

### Requirement: The case type tabs follow the board (REQ-CTB-1)

In the simple structure profile, the case type page SHALL show these tabs in
this order: Overview, Fields, Statuses, Phases and tasks, Rules, Rights,
Privacy, Translations, Versions and History. The Portal tab SHALL sit under the
tab strip's Actions menu. The Rules tab SHALL hold the case rules widget.

#### Scenario: The strip reads as the board

- **WHEN** the simple profile builds the case type page
- **THEN** the tabs in the strip SHALL be Overview, Fields, Statuses, Phases and tasks, Rules, Rights, Privacy, Translations, Versions and History
- **AND** Portal SHALL be an overflow tab

### Requirement: Phases and tasks shows the board's four cards (REQ-CTB-2)

The Phases and tasks tab SHALL hold the phase board, Variants, Terms and the
messages to the applicant, in that order.

- The phase board's header link SHALL open the workflow canvas page.
- Every phase SHALL carry an "Add a task" action that opens that page too.
- The workflow canvas SHALL NOT render inline on the tab.
- The document types, decision types and blueprint SHALL move to the Statuses
  tab.

#### Scenario: The canvas is one click away

- **GIVEN** a case type page
- **WHEN** the reader follows "View as flow"
- **THEN** `/settings/case-types/{id}/flow` SHALL show the workflow canvas for that case type

### Requirement: A case type declares its variants (REQ-CTB-3)

`caseType.variants` SHALL be a list of `{ name, description, isDefault }`. The
Variants card SHALL list them and mark the default one.

#### Scenario: A variant is listed
<!-- @e2e tests/e2e/case-type-variants-add-in-title-row.spec.ts 'the Variants card lists Regulier and Met welstand, with Regulier marked as the default' -->

- **GIVEN** a case type with the variants Regulier (default) and Met welstand
- **WHEN** its Phases and tasks tab opens
- **THEN** the Variants card SHALL list both, with Regulier marked as the default

### Requirement: The terms read as words (REQ-CTB-4)

`GET /api/case-types/{id}/terms` SHALL answer `decisionTerm`, `suspension` and
`serviceTarget` as sentences in the reader's language. A term of whole weeks
SHALL read in weeks. An unreadable case type SHALL answer 404.

#### Scenario: A term with an extension
@e2e exclude a read endpoint covered by tests/Unit/Service/CaseType/CaseTypeTermsTest.php

- **GIVEN** a case type with processing deadline P56D, an allowed extension of P42D and at most one extension
- **WHEN** its terms are requested
- **THEN** `decisionTerm` SHALL read "8 weeks, extendable once by 6 weeks"

### Requirement: The side facts read as labels (REQ-CTB-5)

The side column's data card SHALL show these rows:

- the domain;
- the origin, "Shipped" for a case type dossiq delivered and "Own case type"
  otherwise;
- the intake form, when one is bound;
- the handling teams.

It SHALL NOT show raw codes such as the handling model or the confidentiality
key.

#### Scenario: A shipped case type
@e2e exclude a card declaration read; covered by tests/vitest/caseTypeBoards.spec.js ('name a shipped case type as shipped') (vitest)

- **GIVEN** a case type owned by `__system__`
- **WHEN** its page opens
- **THEN** the data card SHALL read Origin: Shipped

### Requirement: The Overview tab summarises the translations

The case type Overview tab SHALL show one row per language the register declares, with the number of its labels that are
translated and not out of date, and a pill that says the language is complete or how many labels it misses. Edit SHALL
open the Translations tab, which keeps the editor.

#### Scenario: Overview counts the English labels still missing
<!-- @e2e tests/e2e/case-type-overview-translation-counts.spec.ts 'Dutch holds two labels and English one: each row counts its labels and names what is missing' -->

- **GIVEN** a case type with two translatable labels, Dutch the source and one current English label
- **THEN** the Overview tab reads "Nederlands … Compleet" and "Engels 1 van 2 labels … 1 ontbreken"

### Requirement: An administrator reloads the shipped templates

dossiq SHALL offer `POST /api/packages/reload`, which installs every shipped
package that is installed on this instance or marked `install: auto`, one at a
time through the same install as a single package (REQ-CT-49), and answers one
outcome per package. A package at the shipped version SHALL write nothing and
answer `current`. The endpoint SHALL refuse anyone who is not an administrator
before any package is read or written, and SHALL answer 500 when a package failed,
else 200. The case type list SHALL offer it in its Actions menu as "Reload
templates", after a confirmation.

#### Scenario: Only installed and automatic packages are reloaded
@e2e exclude no user interface beyond a menu entry; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAReloadInstallsWhatIsInstalledOrAutomaticAndNothingElse

- **GIVEN** an on-request package that was never installed
- **WHEN** an administrator reloads the templates
- **THEN** nothing SHALL be written
- **AND** after the package is installed once, a reload SHALL answer `current` for it and write nothing

#### Scenario: A non-administrator changes nothing
@e2e exclude the admin check is the AuthorizedAdminSetting middleware; proven by tests/Unit/Controller/PackageControllerTest.php::testReloadIsAdminOnlyAndRefusesWithoutAUser

- **GIVEN** a request without a user, or from a user who is not an administrator
- **WHEN** it posts to `/api/packages/reload`
- **THEN** the installer SHALL not be called

### Requirement: The case type list exports its selection

The case type list SHALL allow its export and the `caseType` schema SHALL be
flagged exportable (`configuration.exportable`), so the Actions menu offers
"Export selection as JSON" for the selected case types.

#### Scenario: Two selected case types
@e2e exclude configuration only; proven by tests/Unit/Settings/CaseTypeListExportTest.php
- **GIVEN** two case types selected in the list
- **WHEN** an administrator chooses Export selection as JSON
- **THEN** one JSON file SHALL hold those two case types

### Requirement: The blueprint counts inherited and overridden fields

The case type blueprint SHALL count its fields: all of them, those a parent type gave, and those the type overrides by
declaring a row with the same name as a parent's. The parent type card SHALL show those counts for a type with a parent.

#### Scenario: Fields tab counts inherited and overridden fields
<!-- @e2e tests/e2e/case-type-fields-tab-cards.spec.ts 'a child with 14 fields of which 6 come from its parent reads Inherits from, 6 of 14, and none overridden' -->

- **GIVEN** Omgevingsvergunning regulier, a child of Omgevingsvergunning, with 14 fields of which 6 come from the parent and none replace a parent's
- **THEN** the card reads "Erft van Omgevingsvergunning", "Geërfde velden 6 van 14", "Overschreven 0"

### Requirement: A case type says whether a late decision costs a penalty

A case type SHALL be able to say whether a late decision costs the applicant a penalty, and the most it can come to.
The terms endpoint SHALL answer it as a sentence that names the notice of default the penalty waits on, and the
Termijnen card SHALL show it.

#### Scenario: Terms card says a late decision costs a penalty
<!-- @e2e tests/e2e/case-type-terms-card-edit.spec.ts 'a case type whose late decision costs a penalty says so on its Terms card' -->

- **GIVEN** a case type with `penaltyOnLateDecision: true`
- **THEN** its Termijnen card reads "Dwangsom bij niet tijdig beslissen: Ja, na een ingebrekestelling"

### Requirement: The Fields tab draws the board's cards

The case type page's Fields tab SHALL hold the fields editor and the field rights only. The raw terms SHALL be
edited from the Termijnen card on Fasen en taken, as board DqCaseType draws it; there is no Properties tab.

#### Scenario: Opening the Fields tab
<!-- @e2e tests/e2e/case-type-fields-tab-cards.spec.ts 'the Fields tab draws Fields and who sees what, with the pick list and the parent type beside them' -->

- **GIVEN** an administrator on a case type page
- **WHEN** they open the Fields tab
- **THEN** they see the Fields card and the "who sees and fills what" card, with the choice list and the parent type beside them

#### Scenario: Editing the raw terms
<!-- @e2e tests/e2e/case-type-terms-card-edit.spec.ts 'Edit on the Terms card opens the terms for editing over Phases and tasks, and no Properties tab opens' -->

- **GIVEN** the Terms card on Phases and tasks
- **WHEN** the administrator presses Edit
- **THEN** the terms open for editing on that card, and no Properties tab opens

### Requirement: The Overview draws a case type's statuses as coloured tiles

The Statuses card on a case type's Overview SHALL list the statuses in their order as tiles, each with the status's
colour, its name, and "Start", "Term suspended" or "End" when the status is the intake, waits on the applicant or is
final, followed by a line saying where colour and order apply.

#### Scenario: Overview status tiles mark start and end
<!-- @e2e tests/e2e/case-type-overview-status-tiles.spec.ts 'the intake tile ends in Start, the last two in End, each in its status colour' -->

- **GIVEN** a case type whose first status has role intake and whose last two are final
- **WHEN** an administrator opens its Overview
- **THEN** the first tile ends in "Start", the last two in "End", and each tile shows its status colour

### Requirement: Variant toevoegen sits in the Varianten title row

The Varianten card on a case type's Phases and tasks tab SHALL draw its add button in the card's title row.

#### Scenario: Adding a variant
<!-- @e2e tests/e2e/case-type-variants-add-in-title-row.spec.ts 'the button stands beside the title, and opens the name and description above the variants' -->

- **WHEN** an administrator presses "Variant toevoegen" beside the Varianten title
- **THEN** the name and description fields open above the variants

### Requirement: The case type flow page loads its workflow when opened directly

The page `/settings/case-types/:id/flow` MUST wait until the app's object stores are registered before it reads the case
type's workflow versions, so that a direct load shows the same workflow as a visit through "View as flow".

#### Scenario: Opening the flow page directly
<!-- @e2e tests/e2e/case-type-flow-page-opened-directly.spec.ts 'a direct load draws the published workflow, never "No workflow defined"' -->
- GIVEN a case type with a published workflow
- WHEN a user opens `/settings/case-types/{id}/flow` directly
- THEN the page shows a loading state until the stores are up
- AND then draws the workflow editor for that case type, not "No workflow defined"

### Requirement: The case type pill names its version

A case type page's status pill SHALL read "Versie {version} gepubliceerd" for a published version and "Versie
{version} concept" for a draft.

#### Scenario: A draft fifth version
<!-- @e2e tests/e2e/case-type-version-pill-and-running-cases.spec.ts 'a draft fifth version reads "Version 5 draft" in amber' -->

- **GIVEN** case type version 5, a draft
- **THEN** the pill beside the domain reads "Versie 5 concept" in amber

### Requirement: The Gegevens card says how many cases run on the type

The case type's Gegevens card SHALL end with "Lopende zaken": the number of cases of this case type that have not
reached a final status.

#### Scenario: A permit case type with 43 open cases
<!-- @e2e tests/e2e/case-type-version-pill-and-running-cases.spec.ts 'the Data card counts the running cases and leaves the closed one out' -->

- **THEN** the Gegevens card reads "Lopende zaken 43"

### Requirement: The Historie card names the case type's reference

The Historie card beside a case type's Phases and tasks SHALL end in "Kenmerk {identifier}".

#### Scenario: The permit case type
<!-- @e2e tests/e2e/case-type-side-versions-and-history.spec.ts 'the History card beside Phases and tasks ends in the reference' -->

- **THEN** the Historie card ends in "Kenmerk ZT-OMV-REG"

### Requirement: The Velden table shows inherited fields and where each comes from

The Velden table SHALL list a case type's own fields (editable) followed by the fields it inherits (read only), with a
Herkomst column ("Eigen veld" or "Geërfd van {type}") and an In de lijst column saying whether the case list of this
case type shows the field.

#### Scenario: A regulier permit inheriting from Omgevingsvergunning

- **GIVEN** a case type with its own field Bouwkosten, shown in its case list, and the inherited field Locatie
- **THEN** Bouwkosten reads Eigen veld · Ja and Locatie reads Geërfd van Omgevingsvergunning, without row actions

#### Scenario: An admin ticks a field into the case list (dossiq#6402)

- **GIVEN** the Fields table of a case type whose case list has no columns of its own, read by an admin
- **WHEN** the admin ticks In de lijst on Welstandsgebied
- **THEN** the case type's list columns become the shared columns followed by welstandsgebied, the Properties tab shows the same
- **AND** the Cases list narrowed to that case type shows a Welstandsgebied column with each case's answer
- **AND** unticking takes it off again; a reader who cannot edit the case type sees the switch read only

#### Scenario: A name that is no field of the case type is not put in its list
@e2e exclude a write refusal on the API, asserted by tests/postman/dossiq-api-flows (cov-newman); no screen offers a name that is not a field.

- **GIVEN** a case type whose fields (own, shared and inherited) have no field "nonsense"
- **WHEN** an admin asks to show "nonsense" in its case list
- **THEN** the write is refused with 422 naming the name, and the case type's list columns stay as they were
- **AND** hiding a name is always allowed, so a stale column can be taken off

### Requirement: The Statuses tab reads as the board

The Statuses tab SHALL subtitle Statuses and Results with what each list is for, SHALL label each Add with what it adds,
SHALL list a status by name, list colour, whether it is final and its public label, and SHALL show a result's retention
period in words.

#### Scenario: Statuses tab line under the title and result retention
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Statussen: the line under the title, Status toevoegen, colours as words, a blue dot, 10 jaar and Vernietigen' -->

- **GIVEN** the Statuses tab of a case type
- **THEN** Statuses reads "Volgorde, kleur en wat de aanvrager ziet" under its title with "Status toevoegen", and a
  result kept ten years reads "10 jaar"

#### Scenario: Role types read as the board
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'the role types read as the board: bold name, plain generic role, use count and Nextcloud group' -->

- **GIVEN** the Statuses tab of a case type with a role type "Aanvrager" whose generic role is `initiator`
- **THEN** Roltypen draws "Aanvrager" in bold text (not a link) and its generic role as the plain word "Initiator"
  (not a pill), and clicking the row still opens the role type

#### Scenario: Role types say how often they are used
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'the role types read as the board: bold name, plain generic role, use count and Nextcloud group' -->

- **GIVEN** a role type "Aanvrager" named by the roles of three cases, and a role type no case uses
- **THEN** Roltypen's "In gebruik" column reads 3 for "Aanvrager" and "Geen" for the other

#### Scenario: Role types name the Nextcloud group that holds them
<!-- @e2e tests/e2e/case-type-results-and-role-types-lists.spec.ts 'the role types read as the board: bold name, plain generic role, use count and Nextcloud group' -->

- **GIVEN** a role type "Behandelaar" whose `ncGroupId` names the group "Vergunningen", and a role type without a group
- **THEN** Roltypen's "Nextcloud-groep" column reads "Vergunningen" for "Behandelaar" and "Niet gekoppeld" for the other
  (an empty group is open to everyone who is signed in)

### Requirement: The blueprint reads as a summary card

The case type blueprint SHALL render as a titled card that states the number of statuses with how many are final, the
number of results, and the number of attributes with how many are inherited and from which parent, and SHALL keep every
row reachable in the same card.

#### Scenario: Statuses tab blueprint card counts
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Statussen: the line under the title, Status toevoegen, colours as words, a blue dot, 10 jaar and Vernietigen' -->

- **GIVEN** a case type with 6 statuses of which 2 final, 3 results and 14 attributes of which 6 inherited
- **THEN** the card reads "6, waarvan 2 eindstatussen", "3" and "14 velden, 6 geërfd van Omgevingsvergunning"

### Requirement: The Rules tab lists rules as rows

The Rules tab SHALL draw "Rules on the case" as a titled card with one row per rule, titled by the field the rule writes
or by its kind, with one line saying what it does and a pill (Calculated, On, Off), and SHALL keep trying a rule
against a case behind a disclosure.

#### Scenario: Rules tab deadline calculation row
<!-- @e2e tests/e2e/case-type-rules-tab-deadline-row.spec.ts 'the deadline calculation reads its first sentence with Berekend, and nothing is wider than the card' -->

- **GIVEN** the Rules tab of a case type
- **THEN** the deadline calculation reads "Uiterste datum" with its first descriptive sentence and "Berekend", and no
  table wider than the card is drawn

### Requirement: The case type's tabs say how much each holds

The case type page's tab strip SHALL show a count after Fasen en taken (the tasks over all phases), Regels (the
rules of this case type) and Vertalingen (the languages the case type is kept in), as it does after Velden,
Statussen and Versies.

#### Scenario: A permit case type with six tasks, three rules and two languages
<!-- @e2e tests/e2e/case-type-page-tab-counts.spec.ts 'the tabs read Fasen en taken 6, Regels 3 and Vertalingen 2' -->

- **GIVEN** a case type whose phases run six tasks, with three rules, in a register kept in Dutch and English
- **THEN** the tabs read "Fasen en taken 6", "Regels 3" and "Vertalingen 2"

### Requirement: The Versies card says each version's state and offers the next step

The case type's side Versies card SHALL label a draft "Concept", a version closed for new cases "Vastgezet" and
any other version "Actief". On a published version it SHALL end with "Een gepubliceerde versie verandert niet
meer. Wijzigen maakt een nieuwe versie." above "Nieuwe versie maken" across the card, which opens the new version
dialog; on a draft it SHALL end with "Publiceren".

#### Scenario: Version 4 of Omgevingsvergunning regulier, published
<!-- @e2e tests/e2e/case-type-side-versions-and-history.spec.ts 'on version 4 in force the card reads Active, Frozen, Frozen and ends with the note and Make a new version' -->

- **GIVEN** versions 4 (in force), 3 and 2 (closed)
- **THEN** the card reads Actief, Vastgezet, Vastgezet and ends with the note and "Nieuwe versie maken"

#### Scenario: Version 5, a draft
<!-- @e2e tests/e2e/case-type-side-versions-and-history.spec.ts 'on version 5, a draft, the card reads Draft for it and ends with Publish' -->

- **THEN** the card reads Concept for version 5 and ends with "Publiceren"

### Requirement: The Termijnen card follows the board order

The Termijnen card SHALL list the decision term, then the penalty on a late decision, then the suspension.

#### Scenario: Termijnen card in board order
<!-- @e2e tests/e2e/case-type-terms-card-edit.spec.ts 'a case type whose late decision costs a penalty says so on its Terms card' -->

- **THEN** the card reads Beslistermijn, Dwangsom bij niet tijdig beslissen, Opschorten

### Requirement: The Overview's Regels card lists the case type's own rules

The Overview tab's Regels card SHALL list the case type's own rules as the Rules tab does ("Als … / dan …" with an
Aan or Uit pill), without row menus, an Add button, the schema inventory or the trial, and SHALL say "Nog geen regels
voor zaken" when there are none. "Regel toevoegen" in its header SHALL open the Rules tab.

#### Scenario: Omgevingsvergunning regulier with three rules
<!-- @e2e tests/e2e/case-type-overview-rules-card.spec.ts 'Overview Regels reads each of the three rules as Als / dan with its pill, and Regel toevoegen opens the Rules tab' -->

- **THEN** the card reads "Als Bouwkosten groter is dan € 100.000 / dan taak Toets door constructeur toevoegen" with
  Aan, and two more rows

### Requirement: The messages card is the board's data table

The Berichten aan de aanvrager card SHALL be drawn as the board's card table and SHALL end with the opt-out note in an
info box.

#### Scenario: Messages card header band and info box
<!-- @e2e tests/e2e/case-type-messages-to-the-applicant.spec.ts 'Moment, Kanaal, Bericht read as a header band over 40px rows, and the note sits in a blue box' -->

- **THEN** Moment, Kanaal, Bericht read as a header band over 40px rows, and the note sits in a blue box

### Requirement: The Vertalingen summary is a titled card

The Overview tab's translations summary SHALL be a card titled Vertalingen with a Bewerken button that opens the
Translations tab.

#### Scenario: Vertalingen card beside Privacy

- **THEN** Vertalingen sits beside Privacy as a card, its rows Nederlands and English inside it

### Requirement: A field rule can be limited to statuses

A case type's field rule SHALL take an optional list of statuses. A rule with statuses SHALL be enforced only while a
case is in one of them; a rule without statuses SHALL hold in every status.

#### Scenario: Bouwkosten read only for the intake once the case is in behandeling

- **GIVEN** a rule readOnly on bouwkosten for Intaker with statuses In behandeling and Afgehandeld
- **THEN** an Intaker may change bouwkosten while the case is Ontvangen, and not after

### Requirement: The Fields tab shows the field rights per role and status

The Fields tab SHALL show "Wie wat ziet en invult, per rol en status" as a matrix with a column per status and a row
per field a rule names or a status requires; a cell SHALL say Verplicht, the roles that lose the field or may only
read it, or Bewerken when nothing restricts it.

#### Scenario: Field rule limited to statuses

- **THEN** Bouwkosten reads "Verplicht" under Ontvangen and "Alleen lezen voor Intaker" under In behandeling

### Requirement: The Rules tab reads side by side

The Rules tab SHALL start the reads of the rule vocabulary, the case schema, the rule inventory, the case type, its
blueprint and its document type, message template and role lists before any of them answers.

#### Scenario: Rules tab reads side by side
<!-- @e2e tests/e2e/case-type-rules-tab-reads-side-by-side.spec.ts 'every read of the Rules tab is under way before any answers, and the rows wait for the slowest' -->

- **WHEN** an administrator opens the Rules tab of a case type
- **THEN** all reads are under way at once, and the rows show once the slowest has answered

### Requirement: The Statuses table writes the list colour as a word

The Statuses table on a case type SHALL show each status's list colour as its translated palette name in plain text.

#### Scenario: Statuses colour as a word
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Statussen: the line under the title, Status toevoegen, colours as words, a blue dot, 10 jaar and Vernietigen' -->

- **WHEN** an administrator opens the Statuses tab
- **THEN** the colour column reads Blauw, Oranje, Paars, Groenblauw, Groen, Rood as plain words

### Requirement: The blueprint facts are a two-column list on the card's inset

The blueprint summary card SHALL draw its facts as a label column as wide as the longest label, left aligned, beside the
values, 8px 16px apart, without an inset of its own inside the card.

#### Scenario: Statuses blueprint facts at the card inset
<!-- @e2e tests/e2e/case-type-statuses-blueprint-facts-inset.spec.ts 'Statussen, Resultaten and Kenmerken start at the card inset with their values beside them' -->

- **WHEN** an administrator opens the Statussen tab
- **THEN** "Statussen", "Resultaten" and "Kenmerken" start at the card's inset with their values beside them

### Requirement: Status and result names are strong text, a status with its colour dot

The Statussen and Resultaten tables SHALL draw their names as links without an underline (14px, the link colour), the
Statussen names with a dot in the status colour, and the archival action in sentence case.

#### Scenario: Status names strong with a colour dot
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Statussen: the line under the title, Status toevoegen, colours as words, a blue dot, 10 jaar and Vernietigen' -->

- **WHEN** an administrator opens the Statussen tab
- **THEN** "Ontvangen" has a blue dot and reads in the link colour without an underline, and a result's archival
  action reads "Vernietigen"

### Requirement: The Rules tab is headed and adds a rule from the start

The Rules tab SHALL be headed "Rules on the case" with its line, and SHALL offer "Add rule" at the start under the
heading, with a plus.

#### Scenario: Rules tab heading and Regel toevoegen
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Regels: Regels op de zaak with Regel toevoegen, and Dagen te laat with its Dutch line' -->

- **WHEN** an administrator opens the Rules tab
- **THEN** it reads "Regels op de zaak", the line under it, and "Regel toevoegen" with a plus under that

### Requirement: Every Rules tab row reads in Dutch

Every title and line the Rules tab shows for the case schema's rules SHALL have a Dutch translation.

#### Scenario: Rules tab rows in Dutch
<!-- @e2e tests/e2e/case-type-statuses-and-rules-tabs-in-dutch.spec.ts 'Regels: Regels op de zaak with Regel toevoegen, and Dagen te laat with its Dutch line' -->

- **WHEN** an administrator opens the Rules tab in Dutch
- **THEN** a row reads "Dagen te laat" with "Berekend uit de zaak, bij elk opslaan." under it, not "Days overdue"

### Requirement: A package install reaches the rows it shipped, whoever runs it

A package install SHALL read and write the rows it ships past the caller's access check, so a CLI run with no user refreshes a case it shipped earlier. A plain install SHALL still keep a row changed here, and only `--over-local-changes` SHALL let the package's keys replace it.

#### Scenario: jeugdwet 1.12.0 over local changes from occ
@e2e exclude covered by tests/Unit/Service/PackageRowRefreshAsSystemTest.php::testOverLocalChangesFillsTheKeysThePackageAdded (phpunit)

- **GIVEN** case e0b306d2 was shipped by jeugdwet 1.0.0 without `legalBasis`
- **WHEN** `occ dossiq:package:install jeugdwet --over-local-changes` runs
- **THEN** the case reads `legalBasis` "Jeugdwet artikel 2.3" and `initiatorDisplayName` "Huisarts, met toestemming van de ouders"

#### Scenario: a plain install keeps a local edit
@e2e exclude covered by tests/Unit/Service/PackageRowRefreshAsSystemTest.php::testAPlainInstallKeepsALocalEdit (phpunit)

- **GIVEN** the case's assignee was changed here
- **WHEN** the package is installed without `--over-local-changes`
- **THEN** the case is kept as it is

### Requirement: The Jeugdwet case type is drawn teal

The jeugdwet package SHALL give its case type the colour teal.

#### Scenario: Jeugdwet type pill is teal
<!-- @e2e tests/e2e/case-type-jeugdwet-type-pill.spec.ts 'a Melding Jeugdwet case has a teal type pill' -->

- **THEN** the "Melding Jeugdwet" type pill is teal

### Requirement: A package install reports what its refresh did

`occ dossiq:package:install` SHALL print how many rows already present were refreshed and which were kept.

#### Scenario: jeugdwet over local changes
@e2e exclude covered by tests/Unit/Command/InstallPackageCommandTest.php::testTheOutputNamesTheRefreshedAndKeptRows (phpunit)

- **THEN** the output reads "2 row(s) refreshed, 1 kept as this instance holds them: c-1"

### Requirement: A case type marks its side statuses

A status type SHALL be able to say it is off the main path (`offPath`), and the case's stages strip SHALL leave such a status out unless the case is in it.

#### Scenario: Melding Jeugdwet
@e2e exclude covered by tests/Unit/Settings/SocialDomainCaseTypesTest.php::testTheJeugdwetSideStatusesAreOffThePath (phpunit)

- **THEN** the strip draws Melding ontvangen to Afgehandeld, without Verlenging aangevraagd and Ingetrokken

### Requirement: A task card names its role and term, or says what the task is

The phases endpoint SHALL give each task `roleName`, the name of the role type its step routes to (`routingRule.roleType`
or `assigneeRole`), read in the reader's language from the case type's role types and those it inherits; empty when the
step routes to none. The Fasen en taken card of a task with a term SHALL read the role and the term; of a task without a
term, its description, or its role when it has none. The Nextcloud group SHALL show only for a task routed to no role.

#### Scenario: A task with a term
<!-- @e2e tests/e2e/case-type-task-card-role-and-term.spec.ts 'a task routed to a role with a term reads "Intaker · 5 working days"' -->

- **GIVEN** the step "Volledigheid toetsen" routed to role type Intaker with a term of 5 working days
- **WHEN** the Fasen en taken tab is drawn
- **THEN** its card reads "Intaker · 5 werkdagen"

#### Scenario: A task without a term
<!-- @e2e tests/e2e/case-type-task-card-role-and-term.spec.ts 'a task with no role and no term reads its description, not "0 working days"' -->

- **GIVEN** the step "Ontvangstbevestiging" with no role, no term and the description "Automatisch, bericht aan de aanvrager"
- **WHEN** the Fasen en taken tab is drawn
- **THEN** its card reads "Automatisch, bericht aan de aanvrager", not "0 werkdagen"

### Requirement: The field rights matrix draws its rows as the board does

The field rights matrix SHALL set its heads and cells at the normal line height, vertically centred, pad its body cells
11px 12px, and draw the field name in weight 400 on the card's own ground.

#### Scenario: Fields matrix head row height

- **GIVEN** the matrix with five columns whose heads wrap to five lines
- **WHEN** the Fields tab is drawn
- **THEN** the head row is about 105px high and "Bouwkosten" reads in the regular weight on white

### Requirement: The case type Historie card draws compact rows

The side card Historie of a case type SHALL draw its stacked rows compact, 10px above and below, as DqCaseType draws them.

#### Scenario: DqCaseType Historie

- **GIVEN** the case type page on Fasen en taken in the board look
- **WHEN** its Historie card lists "Versie 4 gepubliceerd" with "Lars de Koning · 2 okt"
- **THEN** that row is 56px high

### Requirement: The In the list column of the fields table filters as drawn

The case type fields table SHALL draw a sort control and a filter on its "In the list" column, as on its other columns.
Field names SHALL keep their words whole without giving up that filter (the reorder grip's width is held by nc-vue).

#### Scenario: Velden table sort, filter and one-line names

- **GIVEN** the Fields tab of a case type
- **WHEN** the Velden table is drawn
- **THEN** "In de lijst" has a sort control and a funnel, and "Welstandsgebied" reads on one line

### Requirement: Bezwaar and beroep install on request as one package (REQ-CT-50)

The app SHALL ship the bezwaar and beroep case types, their status types, role types, guarded fields and flows as the case definition package `bezwaar-beroep`, marked `install: on-request`. The setup action `seed` SHALL install that package through the package installer. When the package is installed or already current the action SHALL answer success and record `setup_seed_done`; when the installer refuses it or a write fails the action SHALL answer 422 with the installer's message and SHALL NOT record the step. Every transition in the package's flows SHALL run between two statuses of its case type, and every field a transition guards on SHALL be declared for that case type.

#### Scenario: An administrator installs bezwaar and beroep

- **GIVEN** an administrator on an instance without the bezwaar and beroep case types
- **WHEN** they run the setup action `seed`
- **THEN** the action SHALL answer success
- **AND** the Bezwaar and Beroep case types SHALL open on the case type page, each with its published flow
- **AND** running the action again SHALL answer success and write nothing

### Requirement: An administrator lists and installs packages through the API (REQ-CT-52)

The app SHALL answer `GET /api/packages` with every shipped package, its version, its install mode and the version installed here, and `POST /api/packages/{id}/install` by installing that package through the package installer. Both SHALL require an administrator. An install that is installed or already current SHALL answer 200; a package that is unknown, invalid or needs a capability this instance lacks SHALL answer 422 with the installer's reason; a write that failed and was taken back SHALL answer 500.

#### Scenario: An on-request package installs through the API
@e2e tests/e2e/packages/besluitvorming.spec.ts

- **GIVEN** an administrator and a shipped package marked `on-request`
- **WHEN** they post to `/api/packages/{id}/install`
- **THEN** the response SHALL be 200 with status `installed` or `current`

#### Scenario: A refused install says why
@e2e exclude no user interface; proven by tests/Unit/Controller/PackageControllerTest.php

- **GIVEN** a package id that is not shipped
- **WHEN** an administrator posts to `/api/packages/{id}/install`
- **THEN** the response SHALL be 422 with the installer's message

### Requirement: A case type's side history shows what people changed

The side History card of a case type SHALL leave out the entries System wrote (refreshes, upgrades, example-set upkeep). The case type's All history tab SHALL keep every entry.

#### Scenario: DqCaseType after a window refresh
- GIVEN Lars de Koning published version 4 and changed the variants, and the daily refresh saved the case type as System since
- WHEN the case type opens on Fasen en taken
- THEN its History card lists "Versie 4 gepubliceerd" and "Varianten gewijzigd" by Lars de Koning, and no System edit

### Requirement: An adopted case type gets the fields it lacks and keeps the ones it has (REQ-CT-ADOPT-01)

When a package adopts a case type the instance already holds, the installer SHALL add each case-type field the package ships that the stored row does not have (no such key, or null), with references pointed at this instance's ids. It SHALL NOT change a field the stored row has, an empty one included. The fields SHALL be written only after the install is recorded, so a failed install leaves the adopted row as it was. Other adopted rows (statuses, roles, results, flows) SHALL stay as they are.

#### Scenario: A seeded case type gets the record import the package adds

- **GIVEN** an instance holding the case type `wmo-melding` without `recordImports`, written by the register seed
- **WHEN** the Wmo-melding package is installed or upgraded
- **THEN** the stored case type SHALL carry the package's `recordImports`
- **AND** its title and every other field it already had SHALL be unchanged
- @e2e exclude installer behaviour, asserted in PHPUnit

#### Scenario: A field the administrator emptied stays empty

- **GIVEN** an adopted case type whose `description` is an empty string
- **WHEN** a package that ships a description is installed
- **THEN** the description SHALL stay empty
- @e2e exclude installer behaviour, asserted in PHPUnit

### Requirement: A package can ship example rows

A shipped package MAY declare an `examples` part. Its `examples/*.json` files
SHALL follow the seed file rules, and the installer SHALL write their rows
with the package, after the seed rows, recorded in the shipped-set ledger
like every other row.

#### Scenario: Example rows install with the package
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testExampleRowsInstallWhenTheInstanceOptedIntoExampleData (phpunit)
- GIVEN an instance that loaded example data
- AND a package that declares `examples` with one case row
- WHEN the package is installed
- THEN the case is written and recorded under the package

#### Scenario: Dates are relative to the install day
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testExampleRowsInstallWhenTheInstanceOptedIntoExampleData (phpunit)
- GIVEN an example row whose `startDate` is `{{date:-3}}`
- WHEN the package is installed
- THEN the case's `startDate` is the date three days before the install day

### Requirement: Example rows install only where example data is wanted

The installer SHALL write a package's example rows only when the setup
wizard's example data decision (`demo_data_decided`) is `installed`. On any
other instance, never asked or "None" chosen, it SHALL install the package
without them and log one line.

#### Scenario: A production install gets no example case
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testExampleRowsAreSkippedWithoutTheOptIn (phpunit)
- GIVEN an instance whose operator chose "None" for example data
- WHEN a package with an `examples` part is installed
- THEN the case type is written and the example case is not

#### Scenario: An instance with example data gets the example case
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testExampleRowsInstallWhenTheInstanceOptedIntoExampleData (phpunit)
- GIVEN an instance whose operator loaded example data
- WHEN a package with an `examples` part is installed
- THEN the example case is written with the package

### Requirement: The Zuiddrecht set does not depend on an on-request package

The Zuiddrecht example-set fragment SHALL NOT look up a case type or a role
type that only an on-request package ships. Example data of such a case type
SHALL ship with its package.

#### Scenario: The set installs without the on-request packages
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtSetNeedsNoOnRequestPackageTest.php::testNoLookupNeedsAnOnRequestPackage (phpunit)
- GIVEN an instance without bezwaar-beroep, jeugdwet and aanbesteding
- WHEN the Zuiddrecht set is checked
- THEN no lookup of dossiq's fragment refers to a key only those packages ship

### Requirement: A rights row grants to the caller's own team

A case type rights row SHALL accept department `$ownTeam`, granting its actions on the cases assigned to a team the caller is a member of, resolved when access is checked.

#### Scenario: an intaker sees only their own team's cases
@e2e exclude covered by tests/Unit/Service/Access/CaseTypeRightsEnforcedAccessTest.php::testAnIntakerReadsTheirOwnTeamOnBothPaths (phpunit)

- **GIVEN** case type Omgevingsvergunning regulier with a row Intaker, `$ownTeam`, read
- **AND** user A, an Intaker in team Vergunningen
- **WHEN** A lists cases
- **THEN** A sees the Vergunningen cases of that type and none of team Toezicht

### Requirement: A rights row can be limited to statuses

A rights row SHALL accept `statuses`. Its edit verbs SHALL apply only while the case is in one of them; its read verbs SHALL apply in every status.

#### Scenario: an intaker edits in the first phase only
@e2e exclude covered by tests/Unit/Service/Access/CaseTypeRightsEnforcedAccessTest.php::testAnIntakerEditsOnlyInTheRowsStatuses (phpunit)

- **GIVEN** a row Intaker, `$ownTeam`, read and update, statuses [Ontvangen]
- **WHEN** A edits a case in Ontvangen and one in In behandeling
- **THEN** the first edit succeeds and the second is refused
- **AND** A still reads the case in In behandeling

### Requirement: Documents have their own rights per role

A rights row SHALL accept `documentActions` (`read`, `add`, `delete`), enforced on the case's files.

#### Scenario: an inspector reads documents and adds none
@e2e exclude covered by tests/Unit/Service/Access/CaseTypeRightsEnforcedAccessTest.php::testAnInspectorReadsOnly (phpunit)

- **GIVEN** a row Toezichthouder, `*`, read, documents read
- **WHEN** an inspector lists a case's files and then uploads one
- **THEN** the files are listed and the upload is refused

### Requirement: The Overview reads decisions from the mandate register

The Overview's Rights card SHALL show per role the decision right from the active mandates for this case type: the highest ceiling as "Tot € <amount>", "Onbeperkt" without a ceiling, "Nee" without a mandate. The tenant setup checklist SHALL mark "Mandaten ingesteld" when the organisation has an active mandate.

#### Scenario: the permit case type's Rights card

- **GIVEN** the rows above and an active mandate for Vergunningverlener with ceiling 5,000,000 cents for this case type
- **THEN** the card reads Intaker · Eigen team · Fase 1 · Nee · Toevoegen; Vergunningverlener · Alle · Alle fasen · Tot € 50.000 · Alles; Toezichthouder · Alle · Nee · Nee · Lezen

### Requirement: The Overview shows a case type's rights per role

The case type Overview SHALL show the rights matrix as one row per role with what the role may see, whether it
handles and decides, and what it may do with documents. The full matrix SHALL stay on the Rights tab.

#### Scenario: Rights card row for the permit case type
<!-- @e2e tests/e2e/case-type-overview-rights-card-row.spec.ts 'the Vergunningverlener row reads Vergunningen, Toezicht · Alle fasen · Nee · Alles, and Bewerken opens the Rights tab' -->

- **GIVEN** a matrix granting Vergunningverlener read, update and delete in Vergunningen and list in Toezicht, and no mandate for Vergunningverlener
- **THEN** its row reads Vergunningen, Toezicht · Alle fasen · Nee · Alles
- **AND** Bewerken opens the Rights tab with the department x confidentiality matrix

### Requirement: A procedure ships as a package on disk (REQ-CT-46)

The app SHALL install case definition packages from `lib/Settings/packages/<id>/`. A package SHALL carry a `package.json` manifest with `id` (equal to its directory name), `title`, `version` (major.minor.patch), `requires` (a list of capability names), `parts` (a non-empty list of `case-type`, `flows`, `seed`, `settings`) and optionally `install` (`auto`, the default, or `on-request`). Every row a package carries SHALL have a fixed UUID `id`, used once in the package. The installer SHALL refuse a package that breaks any of these rules, naming each break, and SHALL write nothing for it.

#### Scenario: An invalid package is refused with its errors
@e2e exclude the installer has no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAnInvalidPackageIsRefusedWithItsErrors

- **GIVEN** a package whose manifest names another id, a version `1`, an unknown part, a row without an id and a seed file without rows
- **WHEN** the installer installs it
- **THEN** it SHALL answer `refused` and list each break
- **AND** it SHALL write no row

### Requirement: A package whose capability is missing is refused by name (REQ-CT-47)

The installer SHALL refuse a package when this instance lacks a capability the package requires, or one its parts imply, or an app it names as `app:<app id>`, before writing a row, and SHALL name every missing capability.

#### Scenario: A package needs a capability this instance does not have
@e2e exclude the installer has no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAMissingCapabilityIsRefusedByName

- **GIVEN** a package that requires `term` and `app:decidiq`, on an instance that provides neither
- **WHEN** the installer installs it
- **THEN** it SHALL answer `refused` naming `term` and `app:decidiq`
- **AND** it SHALL write no row

### Requirement: A package is written whole or not at all (REQ-CT-48)

The installer SHALL write every row of a package in one run. When any row fails, or a part's schema is not configured, or a row cannot be recorded in the shipped-set ledger, it SHALL take back every row that run created, across all parts. It SHALL NOT write a package when the shipped-set ledger is not configured.

#### Scenario: A refused row takes the whole package back
@e2e exclude a store refusal cannot be provoked from the browser; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testARefusedRowTakesTheWholePackageBack

- **GIVEN** a package with a case type, statuses, a role, a flow and a seed row
- **AND** the store refuses the flow
- **WHEN** the installer installs it
- **THEN** it SHALL answer `error` with the store's reason
- **AND** no case type, status, role, flow, seed or ledger row from it SHALL remain

### Requirement: Every installed row is recorded, and a reinstall changes nothing (REQ-CT-49)

The installer SHALL record every row it writes in the shipped-set ledger, with the package id as the set and the package version as the set version, and SHALL record the package itself with its version and a digest of its files. Installing a package at the version already recorded, with the digest already recorded, SHALL write nothing. Installing a newer version, or the same version whose files differ from the recorded digest, or a package whose record carries no digest, SHALL write the rows the instance does not hold. For every row it already holds in dossiq's register, after the write and the ledger record succeeded, it SHALL write the shipped version when the ledger records the row under this package and the row still hashes to its stamp, and SHALL stamp it with the version; it SHALL keep a row edited here, a row another set or nobody shipped, and a row it cannot read, and SHALL log each kept row by id. A row whose content already is what the package ships SHALL not be written. The outcome SHALL report how many rows were refreshed and the ids of the rows kept. The `InstallShippedPackages` repair step SHALL, on install and on upgrade, install every package whose `install` is `auto` and every package already installed here whatever its `install` mode; a package marked `on-request` that was never installed SHALL install only when an administrator asks (`occ dossiq:package:install <id>`).

#### Scenario: A package installs and is recorded
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAPackageWritesEveryRowAndRecordsEachInTheLedger and live by the packages workflow, which installs on a clean instance and reads the rows back

- **GIVEN** a clean instance and the fixture package
- **WHEN** the installer installs it
- **THEN** every row SHALL be readable from its schema
- **AND** every row SHALL have a ledger row naming the package and its version

#### Scenario: A newer version keeps a local edit
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testANewerVersionAddsNewRowsAndLeavesExistingOnesAlone and ::testANewerVersionKeepsARowEditedHereAndNamesIt

- **GIVEN** an installed package whose case type was edited here
- **WHEN** a newer version that adds a role and changes the case type installs
- **THEN** the role SHALL be written
- **AND** the edited case type SHALL keep the edit
- **AND** the outcome SHALL name the case type as kept

#### Scenario: An upgrade updates an installed on-request package
@e2e exclude no user interface; proven by tests/Unit/Repair/InstallShippedPackagesTest.php::testTheUpgradeUpdatesEveryInstalledPackage and tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAReloadUpdatesAnInstalledOnRequestPackageAndKeepsAnEdit

- **GIVEN** an on-request package installed at 1.0.0, with one row edited here
- **WHEN** the app upgrades and ships version 1.1.0 of it
- **THEN** the repair step SHALL install 1.1.0
- **AND** the rows nobody edited SHALL hold what 1.1.0 ships
- **AND** the edited row SHALL keep the edit

#### Scenario: An on-request package nobody installed
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAReloadInstallsWhatIsInstalledOrAutomaticAndNothingElse

- **GIVEN** an on-request package never installed here
- **WHEN** the repair step runs
- **THEN** nothing of it SHALL be written

#### Scenario: A newer version refreshes the rows nobody edited
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testANewerVersionRefreshesRowsNobodyEdited

- **GIVEN** an installed package nobody edited here
- **WHEN** a newer version that changes the case type description and renames a status installs
- **THEN** the case type and the status SHALL hold what the newer version ships
- **AND** their ledger rows SHALL name the newer version
- **AND** a row the newer version did not change SHALL not be written

#### Scenario: The same version with changed content
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testTheSameVersionWithChangedContentRefreshesUntouchedRows

- **GIVEN** an installed package nobody edited here
- **WHEN** the same version, with a changed case type description, installs
- **THEN** the outcome SHALL be `installed`, not `current`
- **AND** the case type SHALL hold the description the package now ships
- **AND** a third install SHALL be `current` and write nothing

#### Scenario: A record from before the digest
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testARecordWithoutADigestInstallsOnceMore

- **GIVEN** a package recorded at its version without a digest
- **WHEN** the same version installs
- **THEN** the outcome SHALL be `installed` and write no row
- **AND** the next install SHALL be `current`

### Requirement: An operator can take a package's keys over a local edit (REQ-CT-57)

`occ dossiq:package:install <id> --over-local-changes` SHALL install as above, and for a row the ledger records under this package that was changed here SHALL write every key the package ships and keep the value of every key it does not ship, and SHALL stamp the row with the version. A row another set or nobody shipped SHALL still be kept. Without the option an edited row SHALL be kept. The option SHALL apply even when the version and digest are current.

#### Scenario: An edited case type takes the package's keys
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testOverLocalChangesTakesThePackagesKeysAndKeepsTheRest

- **GIVEN** an installed package whose case type title was edited here and that holds a local key the package does not ship
- **WHEN** the same version installs with `--over-local-changes`
- **THEN** the case type SHALL hold the title the package ships
- **AND** the local key SHALL keep its value
- **AND** the outcome SHALL not name the case type as kept

### Requirement: A translatable case type title or status name is read as text (REQ-CT-58)

Wherever dossiq reads a case type's `title`, or the `name` of a status,
result or role type, as text, it SHALL read a language map in the reader's
language when one is known, then Dutch, then the first text in the map. It
SHALL NOT show, store or log the string "Array" for such a value. The
workflow backfill SHALL name a basis template "{case type title} (basis)",
and SHALL heal a basis template it stored with "Array" in its title, step
titles, step descriptions or move labels, keeping every step and move id and
leaving any template it did not write untouched.

#### Scenario: a refusal names the statuses, not Array
@e2e exclude a save refusal on the case type import path with no screen of its own; covered in tests/Unit/Listener/CaseTypePortalWithdrawalListenerTest.php::testStatusNamesStoredAsLanguageMapsAreNamedInTheRefusal

- **GIVEN** a case type whose status names are stored as language maps
- **WHEN** its withdrawal names a status no move reaches
- **THEN** the refusal SHALL read "A case in Ontvangen cannot move to Ingetrokken"
- **AND** it SHALL NOT contain "Array"

#### Scenario: a new basis template is named in text
@e2e exclude a repair step with no screen; covered in tests/Unit/Repair/MigrateWorkflowDefinitionsLabelsTest.php::testANewBasisTemplateIsNamedInText

- **GIVEN** a Woo case type whose title and status names are language maps
- **WHEN** the workflow backfill builds its basis template
- **THEN** the template SHALL be titled "Woo-verzoek (basis)"
- **AND** each move SHALL be labelled with its target status name

#### Scenario: a basis template stored with Array labels is healed
@e2e exclude a repair step with no screen; the lifecycle dialog's buttons read these labels, checked live on review-check; covered in tests/Unit/Repair/MigrateWorkflowDefinitionsLabelsTest.php::testABasisTemplateStoredWithArrayLabelsIsHealed and testATemplateTheBackfillDidNotWriteIsLeftAlone

- **GIVEN** a basis template stored as "Array — basis" with steps and moves labelled "Array"
- **WHEN** the workflow backfill runs again
- **THEN** the template SHALL be titled "Woo-verzoek (basis)"
- **AND** its steps and moves SHALL carry the status names, with their ids unchanged
- **AND** a template the backfill did not write SHALL NOT be changed

### Requirement: A case type a seeder already wrote is adopted, not duplicated (REQ-CT-51)

A seeder wrote its case types under random ids; the package that replaces it ships fixed ids. When the installer meets a case type row whose id this instance does not hold, it SHALL look for a case type with the same `identifier`, and, when none exists, for a case type with the same `title` that carries no identifier (a seeder that keyed its case types by slug, such as the VTH seeder, never set one). When one exists it SHALL adopt it: write nothing, record the existing row in the ledger under the package, and point every later row of the package that names the package's id (a plain field or inside a JSON string such as a flow's transitions) at the existing id. A row of an adopted case type SHALL be adopted when the case type holds a row of that schema with the same identifier, name, title or key, in that order; otherwise it SHALL be written, pointing at the adopted case type. A failed install SHALL never remove an adopted row. An adopted row SHALL be recorded once per package, so a newer version does not reset its fingerprint (decision 190).

#### Scenario: An existing case type is adopted and nothing is written
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAnExistingCaseTypeIsAdoptedByIdentifierAndNothingIsWritten

- **GIVEN** an instance where a seeder wrote the fixture case type, its statuses, role, flow and property under random ids
- **WHEN** the installer installs the fixture package
- **THEN** no row SHALL be written, changed or removed
- **AND** each existing row SHALL have a ledger row naming the package and its version

#### Scenario: An adopted case type gets only the rows it lacks
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAnAdoptedCaseTypeGetsOnlyTheRowsItLacksPointingAtItsOwnIds

- **GIVEN** an instance where a seeder wrote only the fixture case type and its statuses
- **WHEN** the installer installs the fixture package
- **THEN** the role, flow and property SHALL be written pointing at the existing case type
- **AND** the flow's transitions SHALL name the existing statuses

#### Scenario: Another identifier is not adopted
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testACaseTypeWithAnotherIdentifierIsNotAdopted

- **GIVEN** a case type with the same title but another identifier
- **WHEN** the installer installs the fixture package
- **THEN** the package's case type SHALL be written beside it

#### Scenario: A case type without an identifier is adopted by its title
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testACaseTypeWithoutAnIdentifierIsAdoptedByTitle

- **GIVEN** an instance where a seeder wrote the fixture case type without an identifier, with its statuses, role, flow and property
- **WHEN** the installer installs the fixture package
- **THEN** no row SHALL be written, changed or removed

#### Scenario: A case type without an identifier and another title is not adopted
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testACaseTypeWithoutAnIdentifierAndAnotherTitleIsNotAdopted

- **GIVEN** a case type with another title and no identifier
- **WHEN** the installer installs the fixture package
- **THEN** the package's case type SHALL be written beside it

### Requirement: A package setting may name another app's schema (REQ-CT-53)

A schema id differs per instance, so a package SHALL NOT ship one. A value in `settings.json` MAY instead name a schema as `{"schema": {"app": "<app id>", "register": "<slug>" or ["<slug>", "<older slug>"], "slug": "<schema slug>"}}`. The installer SHALL resolve it at install time to the id of that schema in the first named register that holds it, and store the id. When the app is not installed or no named register holds the schema, the installer SHALL refuse the package, name the app and the schema, write no row and no setting, and record nothing, so the next install tries again. A reference without an app, a register and a slug SHALL make the package invalid (decision 198).

#### Scenario: A reference is stored as the schema's id here
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASettingNamingAnotherAppsSchemaIsStoredAsItsIdHere

- **GIVEN** the neutral settings package, whose setting names `fixture-app`'s schema `fixture_source`
- **AND** `fixture-app` is installed and its register holds that schema with id 60
- **WHEN** the installer installs the package
- **THEN** the setting SHALL hold `60`

#### Scenario: A missing schema refuses the package and names the app
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAMissingReferencedSchemaRefusesThePackageAndNamesTheApp

- **GIVEN** `fixture-app`'s register does not hold `fixture_source`
- **WHEN** the installer installs the package
- **THEN** the outcome SHALL be refused, naming `fixture-app` and `fixture_source`
- **AND** no setting SHALL be written and nothing recorded

### Requirement: A package that writes no rows is recorded at its version (REQ-CT-54)

The installer SHALL record every installed package once in the shipped-set ledger, as a row whose target schema is `package` and whose target object is the package id, updated in place on a newer version. A package that writes no rows, such as a settings-only package, SHALL therefore report `current` on a second install of the same version and show its installed version in the catalogue.

#### Scenario: A settings-only package is current on the second install
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASettingsOnlyPackageIsCurrentOnTheSecondInstall

- **GIVEN** the neutral settings package was installed
- **WHEN** the installer installs it again
- **THEN** the outcome SHALL be current and no setting SHALL be applied again

### Requirement: A seed file may write into another app's register (REQ-CT-55)

A package seed file SHALL name the schema its rows go to either by a settings key of this app, or by the owning app, the register slug (or the slugs that register has had, newest first) and the schema slug. For the second form the installer SHALL find the register and schema on this instance and write the rows there, record each row in the shipped-set ledger, and on a failed install take each row back out of the register it went into. When the app is not installed, or no named register holds the schema, the installer SHALL refuse the package, name the app and the schema, and write nothing. A seed file MAY name one property (`match`) by which a row this instance already holds under another id is recognised; such a row SHALL be adopted, not written a second time, and every row of that file SHALL carry the property.

#### Scenario: Seed rows land in the other app's register
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedFileNamingAnotherAppsSchemaWritesItsRowsIntoThatRegister

- **GIVEN** the neutral shared-seed package, whose seed file names `fixture_source` of `fixture-app` in register `fixture-register`
- **AND** `fixture-app` is installed and the register holds the schema
- **WHEN** the installer installs the package
- **THEN** both rows SHALL be written into that register and schema
- **AND** the ledger SHALL hold one row for each, naming the package

#### Scenario: The other app is missing
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedForAnAppThatIsNotInstalledRefusesThePackage

- **GIVEN** `fixture-app` is not installed
- **WHEN** the installer installs the shared-seed package
- **THEN** the outcome SHALL be refused, naming `fixture-app:fixture_source`
- **AND** no row SHALL be written

#### Scenario: A row held under another id is adopted by the match property
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedRowIsAdoptedByThePropertyTheSeedFileMatchesOn

- **GIVEN** the other register already holds a row with key `fixture.first` under another id
- **WHEN** the installer installs the shared-seed package
- **THEN** that row SHALL be adopted and left as it is
- **AND** only the second row SHALL be written

#### Scenario: A failed install takes a row back from the other register
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAFailedInstallTakesARowBackFromTheOtherRegister

- **GIVEN** the store refuses the second row
- **WHEN** the installer installs the shared-seed package
- **THEN** the first row SHALL be deleted from the other app's register
- **AND** the ledger SHALL hold no row for the package

### Requirement: A seed file may recognise a row by a flag or by several properties (REQ-CT-56)

The `match` of a package seed file SHALL be one property name or a list of property names. A row this instance already holds SHALL be adopted when it is equal to the package row on every property named. A matched value SHALL be a text, a whole number or a flag; a flag and a number SHALL be compared by meaning, so a flag the store answers as `1` or `"true"` counts as set. A file that matches on a flag alone SHALL adopt the row that has the flag set whatever that row is called, so an instance that replaced a shipped default gets no second one. A `match` that names no property, or a row that lacks a named property, SHALL make the package invalid.

#### Scenario: An instance that replaced the default gets no second one
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedRowIsAdoptedByAFlagWhateverTheExistingRowIsCalled

- **GIVEN** a seed file that matches on `active` and ships one row with `active` true
- **AND** the register holds a row under another id and another name with `active` true
- **WHEN** the installer installs the package
- **THEN** the existing row SHALL be adopted and left as it is
- **AND** no row SHALL be written

#### Scenario: A row with the flag cleared is not adopted
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedRowIsNotAdoptedByARowWithTheFlagCleared

- **GIVEN** the register holds only a row with `active` false
- **WHEN** the installer installs the package
- **THEN** the package row SHALL be written beside it

#### Scenario: A row is adopted only when every matched property is equal
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedRowIsAdoptedOnlyWhenEveryMatchedPropertyIsEqual

- **GIVEN** a seed file that matches on `row` and `column`
- **AND** the register holds a row for A and 1, and a row for B and 2
- **WHEN** the installer installs a package that ships A and 1, and A and 2
- **THEN** the row for A and 1 SHALL be adopted
- **AND** the row for A and 2 SHALL be written

#### Scenario: A match that names no property is refused
@e2e exclude no user interface; proven by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testASeedMatchThatNamesNoPropertyIsInvalid

- **GIVEN** a seed file whose `match` is an empty list, a flag, or a list holding something that is not a property name
- **WHEN** the installer installs the package
- **THEN** the outcome SHALL be refused and the errors SHALL say what `match` must name

### Requirement: The Velden table describes each field in words

The Velden table on a case type's Fields tab SHALL read Veld, Soort and Invullen: the field's name, the kind of
answer in words and whether it is required, optional or read only.

#### Scenario: A choice list
<!-- @e2e tests/e2e/case-type-choice-list-needs-choices.spec.ts 'Choice list on without choices or a scheme: the form asks for the choices and will not create' -->

- **GIVEN** a field "Soort bouwwerk" with six options, required
- **THEN** its row reads Soort bouwwerk · Keuzelijst, 6 opties · Verplicht

### Requirement: A row the store filled in is still untouched

A package upgrade SHALL refresh a row whose keys the package ships are as the
package shipped them, whatever properties the store filled in on save, and
SHALL keep the values of keys the package does not ship. A row with a shipped
key edited here SHALL be kept.

#### Scenario: Properties filled in on save
- GIVEN a case type the store saved with properties the package never named
- WHEN a newer version of the package is installed
- THEN the case type takes the newer version

#### Scenario: A field filled in here
- GIVEN a case type with a field set here that the package does not ship
- WHEN a newer version of the package is installed
- THEN the case type takes the newer version and keeps that field's value

### Requirement: A case type carries conditional rules

A case type SHALL carry an ordered list of rules. Each rule SHALL have a moment (created, saved, status entered), a list
of conditions over the case's fields, status and documents, all of which must hold, and a list of actions: add a task,
set a field, choose a variant, require a document, send a message. A rule SHALL be on or off.

#### Scenario: Structural review on large building costs

- **GIVEN** a permit case type with the rule "when saved, if bouwkosten is greater than 100000, add task Toets door constructeur"
- **WHEN** a case of that type is saved with bouwkosten 150000
- **THEN** the case has the task Toets door constructeur, once, also after it is saved again

### Requirement: Rules are evaluated by the engines that own the actions

Publishing a case type SHALL project its rules onto OpenRegister's lifecycle, schema rules and notifications, and onto
the case type's flow where no engine action exists. The projection SHALL be scoped to the case type and SHALL leave
other case types' entries untouched. Dossiq SHALL NOT evaluate a rule itself.

#### Scenario: Two case types publish rules

- **GIVEN** two case types that each declare rules
- **WHEN** one of them is published again without one of its rules
- **THEN** that rule is gone from the case schema and every rule of the other case type is still there

### Requirement: The Rules tab reads and writes the case type's rules

The Rules tab SHALL list the case type's rules as "Als … / dan …" rows with an On or Off pill above the calculated
fields, and "Regel toevoegen" SHALL add one through a form that offers this case type's own fields, tasks, variants,
document types and message templates.

#### Scenario: Rules and calculated fields in one card

- **GIVEN** the Omgevingsvergunning case type with three rules
- **THEN** the Rules tab reads "Als Bouwkosten groter is dan € 100.000 / dan taak Toets door constructeur toevoegen" with "Aan"
- **AND** the rules and the calculated fields stand in one card, "Regels op de zaak", as the board draws it; no second
  list repeats the rules

### Requirement: A rule's effect happens once per rule, case and trigger version

Every effect of a rule SHALL be keyed on the rule id, the case id and the version of the trigger that fired it (the case
version for saved, the status for status entered, the creation for created), and a second firing with the same key SHALL
change nothing. A rule that adds a task SHALL add it once per case.

#### Scenario: Saved twice
@e2e exclude covered by tests/Unit/Service/Transitions/CreateTaskHandlerTest.php::testAOnceKeyedTaskIsNotAddedTwice (phpunit)

- **GIVEN** the rule "when saved, if bouwkosten is greater than 100000, add task Toets door constructeur"
- **WHEN** a case with bouwkosten 150000 is saved, and saved again with another change
- **THEN** the case has exactly one task Toets door constructeur

### Requirement: The rule inventory can be asked for one case type's rules

OpenRegister's rule inventory SHALL accept a scope filter and return the rules scoped to that value plus the rules
without a scope. The Rules tab SHALL ask for its own case type's rules.

#### Scenario: Two case types

- **GIVEN** rules projected by two case types
- **WHEN** the Rules tab of one of them opens
- **THEN** it lists that type's rules and the schema-wide calculations, and none of the other type's rules

**Open questions:**
1. Should editing a published case type require unpublishing first, or can it be edited in-place with a warning?
2. How should the system handle changes to a case type that affect existing cases (e.g., removing a status type that cases are currently at)?
3. Should the `subCaseTypes` field enforce a tree structure (no cycles) and how is this validated?

### Requirement: A case type names its handler

A case type MAY declare `handlerLabel`. The case's report card SHALL label its handler row with it, and with
"Behandelaar" when the case type declares none.

#### Scenario: Melding Jeugdwet names its handler Regisseur

- **GIVEN** the Melding Jeugdwet case type with `handlerLabel: "Regisseur"`
- **THEN** De melding reads "Regisseur: Fatma Kaya"

### Requirement: The shipped Woo request case type names a handling team (REQ-RSP-002)

The `woo-verzoek` case type dossiq seeds SHALL declare `handling.defaultGroup: behandelaars`, a
group `ProvisionAssignedGroups` creates. Through `CaseTypeHandling::teams()` and the handling team
rules (REQ-ACC-10 as amended by `case-access-by-handling-team`), members of `behandelaars` SHALL read
and update every Woo request case, assigned or not, and SHALL NOT delete one.

#### Scenario: An unassigned Woo request is read by its handling team
@e2e exclude An access rule OpenRegister evaluates from the schema; asserted on the merged register in tests/Unit/Settings/WooCaseTypeHandlingTeamTest.php. A live check needs a non-admin account in behandelaars on an upgraded instance.
- **GIVEN** a Woo request case with no assignee
- **WHEN** the handling team rules are computed from the shipped case types
- **THEN** the case schema's `read` and `update` SHALL hold `{group: behandelaars, match: {caseType: {$in: [<woo-verzoek id>]}}}`
- **AND** `delete` SHALL NOT hold it

### Requirement: A case type a package placed reads as shipped

A case type written by a case definition package SHALL carry `shipped: true` and `package` set to the package id, so the case types list (board DqCaseTypes) can offer the quick filter Shipped and each row can read Shipped or Own. A case type the organisation makes, and every copy of a shipped case type, SHALL carry `shipped: false` and an empty `package`. A package that adopts a case type the organisation already had SHALL NOT mark it shipped.

#### Scenario: A package places a case type
@e2e exclude a package install has no UI step to drive; proven by tests/Unit/Service/CaseDefinition/PackageWriterGoldenTest.php
- **GIVEN** the package `jeugdwet` ships the case type "Melding"
- **WHEN** the package is installed
- **THEN** "Melding" is stored with `shipped: true` and `package: "jeugdwet"`

#### Scenario: A copy is the organisation's own
@e2e exclude covered by tests/Unit/Service/CaseType/DerivedCaseTypePayloadTest.php
- **GIVEN** a shipped case type
- **WHEN** an administrator copies it
- **THEN** the copy has `shipped: false` and an empty `package`

### Requirement: The case types overview shows the case types per package

The `CaseTypes` page SHALL show the case types in sections by `package`, each headed by the package's title and summary and a line "{count} zaaktypen · versie {version}", in the order `/api/packages` lists them, with the case types without a package last under "Eigen zaaktypen". Each row SHALL show its steps (its status types' names in `order`) and its fee (the default of its property in group `Kosten`).

#### Scenario: Three KVK packages
- **GIVEN** handelsregister-inschrijving, -mutaties and -kwaliteit are installed
- **WHEN** an employee opens the case types overview
- **THEN** the page shows a section per package with 5, 9 and 7 case types
- **AND** the row of a registration case type reads its steps and a fee of € 85,15

### Requirement: Every user can read the names of the shipped packages

`GET /api/packages` SHALL answer every signed-in user. It SHALL decide whether the caller is an administrator before it reads the catalogue. An administrator SHALL get the full catalogue; any other user SHALL get only each package's `id`, `title`, `summary` and `version`. A request without a user SHALL get 401. Install and reload SHALL stay admin-only.

#### Scenario: A non-admin reads the names
@e2e exclude covered by tests/Unit/Controller/PackageControllerTest.php::testANonAdminReadsOnlyTheNames (phpunit)
- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they GET `/api/packages`
- **THEN** each result holds only id, title, summary and version

### Requirement: A message template says when and how it goes out

A message template SHALL carry an optional `moment` (a generic case event) and `channel`. A new version of a template
SHALL keep the moment, channel and message category its edit does not name, and SHALL clear one the edit names as null or empty.

#### Scenario: Editing the body of the decision message

- **GIVEN** the template "Besluit" with moment decision-made and channel mailbox
- **WHEN** an administrator saves a new body
- **THEN** the new version still goes out on decision-made, by mailbox
- @e2e exclude covered by `EmailTemplateMomentChannelTest`

#### Scenario: Clearing the moment
@e2e exclude covered by tests/Unit/Service/EmailTemplateMomentChannelTest.php::testUpdateClearsAFieldTheEditSetsToNothing (phpunit)

- **GIVEN** the template "Besluit" with moment decision-made
- **WHEN** an administrator saves it with the moment set to nothing (an explicit null)
- **THEN** the new version has no moment and is only sent by hand

### Requirement: The case type page lists its messages

The Phases and tasks tab SHALL list the case type's active message templates as a table of moment, channel and
message, with a note that an opted-out applicant only receives what the law requires and that a failed send still
creates the case, the duty standing on the case as not met until it is sent or recorded otherwise. The template editor
SHALL stay reachable on a Message templates tab under the tab strip's Actions menu, opened by "Add a message".

#### Scenario: Messages to the applicant on Phases and tasks
<!-- @e2e tests/e2e/case-type-messages-to-the-applicant.spec.ts 'Berichten aan de aanvrager reads moment, channel and message of the active templates only' -->

- **WHEN** an administrator opens Phases and tasks
- **THEN** "Berichten aan de aanvrager" reads Zaak ontvangen · Berichtenbox, anders e-mail · Ontvangstbevestiging, and so on

### Requirement: A message template goes out on its moment

When a case reaches the `moment` of an active message template of its case type, the system SHALL send that template
to the applicant through the template's `channel`, once per case, template, moment and occurrence, and SHALL file the
sent message on the case. A template without a moment SHALL only be sent by hand. The moments case-received,
information-requested and term-extended SHALL keep their own statutory letter (the acknowledgement of receipt, the
request for information, the extension notice) and SHALL NOT send a template beside it. The channels email and
mailbox-then-email, and a template without a channel, SHALL go by e-mail; mailbox, portal and post SHALL NOT be sent
automatically until they have a transport. A template of message category case-update SHALL NOT reach an applicant
who opted out; besluit and statutory templates SHALL.

#### Scenario: A status change

- **GIVEN** a case type whose template "Status gewijzigd" has moment status-changed and channel email
- **AND** a case of that type with an applicant address
- **WHEN** the case moves to another status
- **THEN** the applicant is sent the template once for that status entry
- **AND** the case lists it as an outgoing message

#### Scenario: The close and a decision

- **GIVEN** templates on case-closed and decision-made
- **WHEN** the case moves onto a final status, or a decision is added to the case
- **THEN** the case-closed template goes out once, and the decision-made template once per decision

#### Scenario: A moment with its own letter

- **GIVEN** a template on case-received
- **WHEN** a case of that type is created
- **THEN** only the acknowledgement of receipt goes out, not the template beside it

#### Scenario: The shipped templates say what kind of mail they are
@e2e exclude covered by tests/Unit/Settings/EmailTemplateFragmentTest.php::testSeedObjectsDeclareTheirMessageCategory, tests/Unit/Service/CaseEmailServiceTest.php::testATemplateMarkedBesluitIsSentToAnOptedOutRecipient and tests/Unit/Service/OptOutGateTest.php::testAnAbsentClassStillSendsABesluit (phpunit)

- **GIVEN** the shipped templates Ontvangstbevestiging, Informatieverzoek and Besluit
- **THEN** Ontvangstbevestiging and Informatieverzoek are of message category statutory and Besluit of besluit
- **AND** the Besluit template reaches an applicant who opted out, and goes out while the opt-out cannot be asked

## UI References

- **Case Type List**: See wireframe 3.6 in DESIGN-REFERENCES.md (admin settings, case type cards with status/deadline/validity)
- **Case Type Editor**: See wireframe 3.7 in DESIGN-REFERENCES.md (tabbed interface: General, Statuses, Results, Roles, Properties, Docs)

## Dependencies

- **Case Management spec** (`../case-management/spec.md`): Cases reference case types for behavioral controls (statuses, deadlines, confidentiality, document requirements, property requirements, result types, role types).
- **OpenRegister**: All case type data is stored as OpenRegister objects in the `dossiq` register under the respective schemas (caseType, statusType, resultType, roleType, propertyDefinition, documentType, decisionType).
- **Nextcloud Admin Settings**: Case type management is exposed via the Nextcloud admin settings panel (`OCA\Dossiq\Settings\AdminSettings`).

### Current Implementation Status

**Substantially implemented (MVP).** Core case type CRUD and status type management are functional.

**Implemented:**
- Case type CRUD via OpenRegister object store -- create, read, update, delete case types as OpenRegister objects in the `dossiq` register with the `caseType` schema.
- Case type list display (`src/views/settings/CaseTypeList.vue`) with title, isDraft badge (Draft/Published), processing deadline (formatted via `durationHelpers.js`), validity period, default star icon, delete action, set-as-default action (published only).
- Case type detail/edit with tabbed interface (`src/views/settings/CaseTypeDetail.vue`) -- General and Statuses tabs implemented. Publish/unpublish buttons with validation error display.
- General tab (`src/views/settings/tabs/GeneralTab.vue`) with all core fields: title, description, purpose, trigger, subject, processing deadline, service target, extension allowed/period, suspension allowed, origin, confidentiality, publication required/text, valid from, valid until.
- Statuses tab (`src/views/settings/tabs/StatusesTab.vue`) with ordered status type list, drag-and-drop reorder, inline editing, add/delete, isFinal checkbox, notifyInitiator toggle with notification text.
- Draft/published lifecycle with publish validation (publish errors displayed in UI).
- Case type validation utilities (`src/utils/caseTypeValidation.js`).
- All case type sub-entity schemas defined in `dossiq_register.json` and mapped in `SettingsService::SLUG_TO_CONFIG_KEY`: caseType, statusType, resultType, roleType, propertyDefinition, documentType, decisionType.
- ZGW Catalogi API compatibility via `ZtcController` (`lib/Controller/ZtcController.php`) and `ZgwZtcRulesService` (`lib/Service/ZgwZtcRulesService.php`).

**Not yet implemented (V1):**
- REQ-CT-07: Result type management tab (schema exists, no UI).
- REQ-CT-08: Role type management tab (schema exists, no UI).
- REQ-CT-09: Property definition management tab (schema exists, no UI).
- REQ-CT-10: Document type management tab (schema exists, no UI).
- REQ-CT-11: Decision type management (schema exists, no UI).
- REQ-CT-12: Confidentiality default enforcement on case creation (field exists, enforcement unclear).
- Backend validation for publish prerequisites (at least one status type, at least one final status, validFrom set).
- Delete case type blocking when active cases reference it.
- Status type name uniqueness validation within a case type.
- Duplicate order number detection and auto-renumbering.

### Standards & References

- **ZGW Catalogi API (VNG)**: Direct mapping to ZaakType, StatusType, ResultaatType, RolType, Eigenschap, InformatieObjectType, BesluitType. The `ZtcController` implements ZGW Catalogi API endpoints.
- **CMMN 1.1**: CaseDefinition concept for case type, Milestone sequence for status types, TimerEventListener for processing deadlines.
- **Schema.org**: `PropertyValueSpecification` for property definitions.
- **ISO 8601**: Duration format for all time-based fields (processingDeadline, extensionPeriod, retentionPeriod, objectionPeriod, publicationPeriod).
- **GEMMA**: ZaakType configuration follows GEMMA zaakgericht werken reference architecture.
- **Archiefwet / Selectielijst**: Result types with archiveAction (retain/destroy) and retentionPeriod follow Dutch archiving legislation.

### Specificity Assessment

This is a comprehensive, highly detailed spec that is implementation-ready for both MVP and V1. It includes complete data models with field-level ZGW mappings.

**Strengths:** Exhaustive data model tables with type/required/mapping columns. 16 requirements with detailed scenarios. Clear feature tier separation. Validation rules explicitly specified.

---

**Missing/Ambiguous:**
- No specification of how sub-entity schemas (statusType, resultType, etc.) relate to each other via OpenRegister references (reference resolution mechanics).
- No specification of bulk operations (e.g., import multiple status types at once).
- Case type versioning strategy not specified -- can a published type be edited in-place or must it be versioned?
- No specification of case type search/filter in the admin list.

<!-- Synced from openspec/changes/archive/2026-11-25-case-type-conditional-rules (25 Nov 2026) -->

### Requirement: The case type page shows how a case of the type is handled (REQ-CTPT-01)

The Phases and tasks tab of the case type page SHALL show the case type's handling switches: the group a new case goes to, who it falls to, the messages that go out by themselves and the intake screen. The values SHALL be read through the one reader of the handling block, so a case type that still keeps a legacy default handler shows that handler.

#### Scenario: a case type with a handling group and no handler
<!-- @e2e tests/e2e/case-type-handling-and-portal-reach-cards.spec.ts 'a type with a handling group and no handler: the group, and nobody it falls to' -->

- **GIVEN** case type Omgevingsvergunning regulier with handling group Toezicht and no default handler
- **WHEN** an administrator opens its Phases and tasks tab
- **THEN** the Handling card reads Handling group Toezicht
- **AND** Falls to reads "Nobody: the group picks it up from the queue"

#### Scenario: a legacy handler is shown
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php::testTheHandlingBlockKeepsTheLegacyHandler (phpunit)

- **GIVEN** a case type with `defaultAssignee` pieter and no `handling.defaultHandler`
- **WHEN** `GET /api/case-types/{id}/handling` is called
- **THEN** `defaultHandler` is pieter

### Requirement: The case type page says how the portal reaches its cases (REQ-CTPT-02)

The Phases and tasks tab SHALL say who reaches cases of the type in the portal: with DigiD the applicant with the BSN on the case, with eHerkenning the organisation with the KvK number on the case, and with a case number and an e-mail address only when the type's `portalIdentityKind` holds `reference`.

#### Scenario: a type without reference access
<!-- @e2e tests/e2e/case-type-handling-and-portal-reach-cards.spec.ts 'a type without reference access says when a case number and e-mail address will do' -->

- **GIVEN** a case type whose `portalIdentityKind` is empty
- **WHEN** an administrator opens its Phases and tasks tab
- **THEN** the row With a case number and an e-mail address reads "Available once the portal checks the address against the case."

### Requirement: The case type page lists its reusable steps with their users (REQ-CTPT-03)

The Phases and tasks tab SHALL list the reusable steps the case type references, each with its lead time and the case types that use it: one or two named, more counted, and the number of case types as a pill. `GET /api/case-types/{id}/reusable-steps` SHALL read the users of all listed steps in one pass over the case types, and SHALL answer 404 for a case type the caller may not read.

#### Scenario: a step used by two case types
<!-- @e2e tests/e2e/case-type-reusable-steps-card.spec.ts 'a step two case types use reads its lead time, both users and "2 case types"' -->

- **GIVEN** reusable step Welstandsadvies vragen with lead time 10, referenced by Omgevingsvergunning regulier and Omgevingsvergunning uitgebreid
- **WHEN** the reusable steps of Omgevingsvergunning regulier are read
- **THEN** the step's line reads "Reusable · lead time 10 working days · used by Omgevingsvergunning regulier and Omgevingsvergunning uitgebreid"
- **AND** its pill reads "2 case types"

#### Scenario: an unreadable case type
@e2e exclude covered by tests/Unit/Controller/CaseTypePhaseCardsControllerTest.php::testTheReadGuardRefusesBeforeReading (phpunit)

- **GIVEN** a case type the caller may not read
- **WHEN** its reusable steps are asked for
- **THEN** the answer is 404, the same as for a missing case type

<!-- Synced from openspec/changes/archive/2026-12-07-case-type-bound-forms (7 Dec 2026) -->

### Requirement: The case type page lists the forms that open it (REQ-CTBF-01)

The Fields tab of the case type page SHALL list every form of another app that opens a case of the type. Each form is listed with its owning app, and either how many fields it maps or its first finding. Its state is shown as "Mapping fits", or as the finding's code when the mapping no longer fits the case schema or the case type's intake requirements. The list SHALL be judged the way publishing judges it (`BoundFormsCheck`), fitting forms included. `GET /api/case-types/{id}/bound-forms` SHALL answer 404 for a case type the caller may not read.

#### Scenario: a fitting and a broken form
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php::testEachBoundFormSaysWhetherItsMappingFits (phpunit)

- **GIVEN** portaliq forms Aanvraag omgevingsvergunning (12 fields mapped, fits) and Melding sloop (required field soortBouwwerk unmapped), both bound to case type Omgevingsvergunning
- **WHEN** an administrator opens the Fields tab of Omgevingsvergunning
- **THEN** Aanvraag omgevingsvergunning reads "portaliq · 12 fields mapped" with "Mapping fits"
- **AND** Melding sloop reads its finding with `required-unmapped`

#### Scenario: no forms
<!-- @e2e tests/e2e/case-type-no-bound-forms.spec.ts 'the forms card reads "No form of another app opens this case type"' -->

- **GIVEN** a case type no form of another app opens
- **WHEN** its Fields tab is opened
- **THEN** the card reads "No form of another app opens this case type"
