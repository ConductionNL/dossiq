---
status: done
retrofit_extensions:
  - REQ-ADMIN-016
  - REQ-ADMIN-017
---

# Admin Settings Specification

## Purpose

The admin settings page provides a Nextcloud admin panel for configuring Dossiq. Administrators manage case types and all their related type definitions: statuses, results, roles, properties, documents, and decisions. The case type system is the behavioral engine of Dossiq -- every aspect of how a case behaves (allowed statuses, deadlines, required fields, archival rules) is defined here. The admin settings UI follows a list-detail pattern: a case type list on the main page, and a tabbed detail/edit view per case type.

**Feature tiers**: MVP (admin page registration, access control, case type list, case type CRUD, status type CRUD with reorder, publish action, general tab); V1 (results tab, roles tab, properties tab, documents tab, decisions tab, case type versioning, import/export)

**Competitive context**: Dimpact ZAC provides per-zaaktype configuration with parameters, mail templates, reference tables, and an inrichtingscheck validation system. xxllnc Zaken supports case type versioning with draft/active states and template-based folder hierarchies. Flowable provides visual CMMN/BPMN modelers for case type design. Dossiq takes a simpler, form-based approach that is more accessible to non-technical administrators while maintaining ZGW-compliant data structures.

## Data Sources

All admin settings data is stored as OpenRegister objects in the `dossiq` register:
- **Case types**: schema `caseType`
- **Status types**: schema `statusType` (linked to caseType via `caseType` reference)
- **Result types**: schema `resultType` (linked to caseType via `caseType` reference)
- **Role types**: schema `roleType` (linked to caseType via `caseType` reference)
- **Property definitions**: schema `propertyDefinition` (linked to caseType via `caseType` reference)
- **Document types**: schema `documentType` (linked to caseType via `caseType` reference)
- **Decision types**: schema `decisionType` (linked to caseType via `caseType` reference)

## Requirements

### Requirement: Nextcloud Admin Panel Registration [MVP]

The system MUST register a settings page in the Nextcloud admin panel under the standard administration section, using the `AdminSettings` and `SettingsSection` classes to integrate with Nextcloud's settings framework.

#### Scenario: Admin settings page is accessible
- GIVEN a Nextcloud admin user
- WHEN they navigate to Administration settings
- THEN a "Dossiq" entry MUST appear in the admin settings navigation
- AND clicking "Dossiq" MUST display the Dossiq admin settings page
- AND the page MUST render the `AdminRoot.vue` component with case type management and ZGW API mapping sections

#### Scenario: Regular users cannot access admin settings
- GIVEN a regular (non-admin) Nextcloud user
- WHEN they attempt to navigate to Administration > Dossiq
- THEN the system MUST deny access
- AND the "Dossiq" entry MUST NOT appear in the regular user's settings navigation
- AND direct URL access to the admin settings endpoint MUST return HTTP 403

#### Scenario: Group admin access

@e2e exclude Requires creating a group-admin user and verifying settings section visibility; setup complexity exceeds headless Playwright test scope.

- GIVEN a Nextcloud group admin (not full admin)
- WHEN they attempt to access Dossiq admin settings
- THEN the system MUST deny access (only full Nextcloud admins may configure case types)

#### Scenario: Admin settings page loads with OpenRegister unavailable

@e2e exclude Requires disabling the OpenRegister app; cannot be safely tested in shared CI environment.

- GIVEN the OpenRegister app is not installed or disabled
- WHEN the admin navigates to Dossiq admin settings
- THEN the page MUST display a clear warning indicating OpenRegister is required
- AND the case type list MUST show an appropriate error state rather than an empty list
- AND all form controls MUST be disabled until OpenRegister is available

### Requirement: In-app Settings page render [MVP]

The in-app Settings page (`Settings.vue`, route `/settings`) SHALL mount and
render its configuration shell on navigation — the "Version Information" and
"Configuration" section headings, the register/schema configuration fields, the
"Case Type Management" section, and the Save / Re-import controls — so an admin
can configure the app from within the SPA. This is a browser-verifiable UI surface
distinct from the Nextcloud admin-settings panel (REQ-ADMIN-001).

#### Scenario: In-app settings page renders configuration sections

@e2e exclude Two of this scenario's clauses are false against the product and cannot be made true by a test. The in-app `/settings` page it names was retired by page-topology-cleanup (B1), because reaching an administration component through the in-app router bypasses the settings framework's server-side checks (ADR-004); administration lives at `/settings/admin/dossiq`. And the "Version Information" section was removed, so the string exists nowhere in `src/`. The surviving headings, Configuration, Case Type Management and ZGW API Mapping, plus the Save control, are asserted against the real surface by `tests/e2e/pages.spec.ts` "renders the configuration section and its save control", which cites REQ-ADMIN-001's accessible scenario instead, until this scenario is rewritten to describe the page that exists.

- **GIVEN** an authenticated admin user on the Dossiq app
- **WHEN** they navigate to the in-app Settings page
- **THEN** the page MUST render a "Version Information" section heading
- **AND** a "Configuration" section heading
- **AND** a "Case Type Management" section heading
- **AND** a "Save" control MUST be present

### Requirement: Case Type List View [MVP]

The admin settings MUST display a list of all case types with key metadata, following the `CaseTypeList.vue` component's `CnIndexPage` pattern.

#### Scenario: List all case types

@e2e exclude Requires pre-seeded case types to be visible in the list; data-dependent scenario tested via the empty state scenario instead.

- GIVEN the following case types exist:
  | title                | isDraft | processingDeadline | statusCount | resultTypeCount | validFrom  | validUntil | isDefault |
  |----------------------|---------|-------------------|-------------|-----------------|------------|------------|-----------|
  | Omgevingsvergunning  | false   | P56D              | 4           | 3               | 2026-01-01 | 2027-12-31 | true      |
  | Subsidieaanvraag     | false   | P42D              | 3           | 2               | 2026-01-01 | (none)     | false     |
  | Klacht behandeling   | false   | P28D              | 3           | 2               | 2026-01-01 | (none)     | false     |
  | Bezwaarschrift       | true    | P84D              | 2           | 0               | (not set)  | (none)     | false     |
- WHEN the admin views the case type list
- THEN all 4 case types MUST be displayed
- AND the list MUST show the columns of the board `DqCaseTypes`: Zaaktype, Domein, Doorlooptijd, Versie, Status and Acties
- AND the Zaaktype cell MUST name the origin ("Meegeleverd" or "Eigen") and the number of running cases (e.g., "19 lopende zaken")
- AND the Doorlooptijd cell MUST read the processing deadline with its extension (e.g., "8 weken, +6")
- AND the Status cell MUST read "Gepubliceerd" or "Concept"
- AND the list MUST offer the lenses "Alles", "Gepubliceerd", "Concept" and "Meegeleverd", each with its count

#### Scenario: Draft types visually distinguished

@e2e exclude Requires a draft case type to exist in the list; data-dependent visual distinction not testable without pre-seeded data.

- GIVEN case type "Bezwaarschrift" has `isDraft = true`
- WHEN the admin views the case type list
- THEN the draft type MUST show the status "Concept" where a published type shows "Gepubliceerd", as the board `DqCaseTypes` draws it
- AND the validity period MUST show "(not set)" when `validFrom` is not configured

#### Scenario: Click to edit case type

@e2e exclude Requires a published case type in the list to click; data-dependent navigation tested via create flow instead.

- GIVEN the case type list is displayed
- WHEN the admin clicks on "Omgevingsvergunning" or its "Edit" button
- THEN the system MUST navigate to the case type detail/edit view for "Omgevingsvergunning"

#### Scenario: Empty case type list
- GIVEN no case types have been created
- WHEN the admin views the case type list
- THEN the system MUST display the empty state of the board `DqCaseTypes`: "Maak het eerste zaaktype aan, of importeer er een uit een JSON-bestand. Een nieuw zaaktype begint als concept."
- AND the actions "Nieuw zaaktype" and "Importeren" MUST be offered

### Requirement: Create Case Type [MVP]

The admin MUST be able to create new case types that start in draft status, following the ZGW Catalogi `ZaakType` data model.

#### Scenario: Add a new case type
- GIVEN the admin is on the case type list
- WHEN they choose "Nieuw zaaktype" under Acties
- THEN the system MUST present a case type creation form or navigate to a new case type detail view
- AND the new case type MUST have `isDraft = true` by default
- AND the admin MUST be able to fill in at minimum: title, purpose, trigger, subject, processingDeadline, origin, confidentiality, and responsibleUnit (all required fields per ARCHITECTURE.md)

#### Scenario: Created case type appears in list

@e2e exclude Full create-and-verify flow requires form fill + save + re-load; covered by the add-a-new-case-type test verifying the form opens.

- GIVEN the admin fills in the required fields and saves a new case type "Bezwaarschrift"
- WHEN the save completes successfully
- THEN the new case type MUST appear in the case type list with a "DRAFT" badge
- AND the admin MUST be redirected to (or remain on) the detail view to add statuses and other type definitions

#### Scenario: Validation on required fields

@e2e exclude Form validation requires submitting with empty fields; submit-and-assert-error flow deferred; covered by unit tests on caseTypeValidation.js.

- GIVEN the admin tries to save a case type without filling in the title
- WHEN they click Save
- THEN the system MUST display a validation error indicating "Title is required"
- AND the case type MUST NOT be created
- AND all other required fields (purpose, trigger, subject, processingDeadline, origin, confidentiality, responsibleUnit) MUST also show validation errors if empty

#### Scenario: Duplicate case type title warning

@e2e exclude Duplicate title warning requires a case type "Omgevingsvergunning" to already exist; data-dependent scenario not testable without pre-seeded data.

- GIVEN a case type "Omgevingsvergunning" already exists
- WHEN the admin creates a new case type with the same title "Omgevingsvergunning"
- THEN the system SHOULD display a warning that a case type with this title already exists
- AND the system MAY allow the creation (titles are not required to be unique, but the warning helps prevent mistakes)

### Requirement: Case Type Detail/Edit View -- Tabbed Interface [MVP]

The case type detail view MUST use a tabbed interface for organizing the various type definitions, following the `CaseTypeDetail.vue` component pattern.

@e2e exclude Tabbed detail view requires navigating into an existing case type; a case type must be created first; covered by the create + list tests for now; deep-dive tab tests deferred.

#### Scenario: Tab layout
- GIVEN the admin opens the detail view for case type "Omgevingsvergunning"
- THEN the view MUST display the tabs of the board `DqCaseTypeOverview`: Overzicht, Velden, Statussen, Fasen en taken, Regels, Rechten, Privacy, Vertalingen, Versies and Historie
- AND the "Overzicht" tab MUST be selected by default

#### Scenario: Save button placement
- GIVEN the admin is editing a case type
- THEN a "Save" button MUST be visible at the top of the page (in the header area)
- AND the Save button MUST persist across tab switches (it is page-level, not tab-level)

#### Scenario: Tab switching preserves unsaved changes
- GIVEN the admin has made unsaved changes on the General tab
- WHEN they switch to the Statuses tab
- THEN the system MUST ask "U heeft niet-opgeslagen wijzigingen. Weggooien?" with the choices "Weggooien" and "Terug naar bewerken", as the board `DqCaseTypeOverview` draws it
- AND "Terug naar bewerken" MUST keep the admin on the General tab with the changes in the form

#### Scenario: Back navigation with unsaved changes
- GIVEN the admin is on the case type detail view with unsaved changes
- WHEN they click the breadcrumb link "Dossiq" to return to the case type list
- THEN the system SHOULD ask: "U heeft niet-opgeslagen wijzigingen. Weggooien?"
- AND "Weggooien" MUST navigate back without saving
- AND "Terug naar bewerken" MUST keep the admin on the detail view

### Requirement: General Tab [MVP]

The General tab MUST allow editing all core case type fields, as implemented in `GeneralTab.vue`.

@e2e exclude General tab field editing requires an existing case type to navigate into; data-dependent CRUD scenarios not testable without pre-seeded case types.

#### Scenario: Display and edit general fields
- GIVEN the admin is on the General tab for "Omgevingsvergunning"
- THEN the Overzicht tab MUST show the cards of the board `DqCaseTypeOverview`: Statussen, Regels, Rechten, Privacy, Vertalingen, Versies and Gegevens
- AND the Gegevens card MUST show Domein, Herkomst, Behandelende teams, Lopende zaken, Iv3-taakveld, Kleur en pictogram and Wachtrij
- AND "Bewerken" MUST open the core fields for editing, among them Behandeltermijn, Geldig vanaf, Geldig tot, Verlenging toegestaan and Verlengingstermijn

#### Scenario: Processing deadline format validation
- GIVEN the admin enters "abc" in the processing deadline field
- WHEN they try to save
- THEN the system MUST display a validation error indicating the deadline must be a valid duration
- AND the system MUST accept ISO 8601 duration format (e.g., "P56D" for 56 days, "P8W" for 8 weeks)
- OR the system MUST provide a simplified input (number + unit selector: days/weeks/months) that converts to ISO 8601

#### Scenario: Extension period required when extension allowed
- GIVEN the admin checks "Extension allowed"
- WHEN they leave the "Extension period" field empty and try to save
- THEN the system MUST display the validation error "Verlengingstermijn is verplicht als verlenging aan staat"

#### Scenario: Extension period hidden when extension not allowed
- GIVEN the admin unchecks "Extension allowed"
- THEN the "Extension period" field MUST be hidden or disabled
- AND any previously set extension period value SHOULD be cleared

#### Scenario: Responsible unit selection
- GIVEN the admin is editing the General tab
- THEN the "Responsible unit" field MUST allow the admin to specify which organizational unit is responsible for cases of this type
- AND this field SHOULD support free text or a dropdown populated from an organizational structure (if available)

### Requirement: Status Type Management [MVP]

The Statuses tab MUST allow managing the ordered list of status types for a case type, as implemented in `StatusesTab.vue`. Status types correspond to ZGW `StatusType` and CMMN Milestone concepts.

@e2e exclude Status type management requires an existing case type to navigate into; data-dependent CRUD and reorder scenarios not testable without pre-seeded case types.

#### Scenario: List status types
- GIVEN case type "Omgevingsvergunning" has the following status types:
  | order | name             | isFinal | notifyInitiator | notificationText                        |
  |-------|------------------|---------|------------------|-----------------------------------------|
  | 1     | Ontvangen        | false   | false            |                                         |
  | 2     | In behandeling   | false   | true             | Uw zaak is in behandeling genomen       |
  | 3     | Besluitvorming   | false   | false            |                                         |
  | 4     | Afgehandeld      | true    | true             | Uw zaak is afgehandeld                  |
- WHEN the admin views the Statuses tab
- THEN all 4 status types MUST be displayed in order
- AND each status type MUST show: order number, name, isFinal checkbox, notifyInitiator toggle
- AND status types with `notifyInitiator = true` MUST show the notification text field below them

#### Scenario: Add a new status type
- GIVEN the admin is on the Statuses tab
- WHEN they click "+ Add" and enter name "Bezwaar"
- THEN a new status type MUST be created with the next sequential order number (5)
- AND the new status type MUST have `isFinal = false` by default
- AND the status type MUST be linked to the current case type

#### Scenario: Reorder status types via drag-and-drop
- GIVEN 4 status types ordered: Ontvangen (1), In behandeling (2), Besluitvorming (3), Afgehandeld (4)
- WHEN the admin drags "Besluitvorming" above "In behandeling"
- THEN the order MUST be updated to: Ontvangen (1), Besluitvorming (2), In behandeling (3), Afgehandeld (4)
- AND all order fields MUST be recalculated as sequential integers starting from 1
- AND each status type row MUST display a drag handle icon (e.g., six dots / hamburger icon)

#### Scenario: Delete status type with active cases
- GIVEN status type "In behandeling" has 5 cases currently in that status
- WHEN the admin tries to delete it
- THEN the system MUST display a warning: "This status is in use by 5 cases. Reassign them before deleting."
- AND the deletion MUST be blocked until no cases reference this status

#### Scenario: Status type notification configuration
- GIVEN status type "In behandeling" on the Statuses tab
- WHEN the admin toggles "Notify initiator" to ON
- THEN a text field for "Notification text" MUST appear below the toggle
- AND the admin MUST be able to enter text such as "Uw zaak is in behandeling genomen"
- AND when the toggle is OFF, the notification text field MUST be hidden

### Requirement: A new case starts with no case type chosen [MVP]

The admin pages MUST NOT offer a default case type, as boards DqCaseTypes and DqNewCase draw it. A person creating a case MUST choose its case type.

@e2e exclude The list needs published case types to exist; data-dependent interaction not testable without pre-seeded case types.

#### Scenario: The case type list marks no default
- GIVEN published case types "Omgevingsvergunning", "Subsidieaanvraag" and "Klacht behandeling"
- WHEN the admin opens the case type list
- THEN no row MUST carry a default marker
- AND no row action MUST set a default

#### Scenario: New case asks for a case type
- GIVEN published case types exist
- WHEN a user creates a new case
- THEN the case creation form MUST require explicit case type selection (no pre-selection)

### Requirement: Case Type Publish Action [MVP]

The admin MUST be able to publish a draft case type after validating its completeness. This corresponds to the ZGW Catalogi concept of activating a `ZaakType`.

@e2e exclude Publish action requires a draft case type with/without statuses; data-dependent validation flow not testable without pre-seeded data.

#### Scenario: Publish a complete case type
- GIVEN draft case type "Bezwaarschrift" with:
  - All required general fields filled in
  - At least 1 status type defined
  - `validFrom` date set
- WHEN the admin changes the status from "Draft" to "Published" and saves
- THEN the case type `isDraft` MUST be set to false
- AND the case type MUST now be available for creating new cases
- AND the case type list MUST show "Published" instead of "DRAFT"

#### Scenario: Publish incomplete case type -- no statuses
- GIVEN draft case type "Bezwaarschrift" with no status types defined
- WHEN the admin tries to publish it
- THEN the system MUST refuse with the message of the board `DqCaseTypeStatuses`: "Publiceren geweigerd, versie 5 blijft concept. Minstens één status is nodig voor het publiceren."
- AND the case type MUST remain as draft

#### Scenario: Publish incomplete case type -- no validFrom
- GIVEN draft case type "Bezwaarschrift" with status types but no `validFrom` date
- WHEN the admin tries to publish it
- THEN the system MUST refuse with "Publiceren geweigerd" and the line "Geldig vanaf is nodig voor het publiceren.", each missing condition on its own line
- AND the case type MUST remain as draft

#### Scenario: Publish incomplete case type -- missing required general fields
- GIVEN draft case type "Bezwaarschrift" with `purpose` field empty
- WHEN the admin tries to publish it
- THEN the system MUST display validation errors for all missing required fields
- AND the case type MUST remain as draft

#### Scenario: Unpublish a published case type
- GIVEN published case type "Klacht behandeling" with no active cases
- WHEN the admin changes the status from "Published" to "Draft"
- THEN the case type `isDraft` MUST be set to true
- AND the case type MUST no longer appear as an option when creating new cases
- AND existing cases of this type MUST NOT be affected

### Requirement: Result Type Management [V1]

The Results tab SHALL allow managing result types with archival rules per case type. Result types correspond to ZGW `ResultaatType` and control case archival behavior per the Archiefwet.

@e2e exclude Results tab is V1; result type CRUD requires a published case type with data; not testable in the current Playwright-testable build.

#### Scenario: List result types
- GIVEN case type "Omgevingsvergunning" has the following result types:
  | name                   | archiveAction | retentionPeriod | retentionDateSource |
  |------------------------|---------------|-----------------|---------------------|
  | Vergunning verleend    | retain        | P20Y            | case_completed      |
  | Vergunning geweigerd   | destroy       | P10Y            | case_completed      |
  | Ingetrokken            | destroy       | P5Y             | case_completed      |
- WHEN the admin views the Results tab
- THEN all 3 result types MUST be displayed
- AND each result type MUST show: name, archive action (retain/destroy), retention period in human-readable form (e.g., "20 years"), and retention date source

#### Scenario: Add a result type
- GIVEN the admin is on the Results tab
- WHEN they click "+ Add" and fill in:
  - Name: "Vergunning verleend"
  - Archive action: "retain"
  - Retention period: "P20Y" (20 years)
  - Retention date source: "case_completed"
- AND click Save
- THEN the result type MUST be created and linked to the current case type
- AND it MUST appear in the result types list

#### Scenario: Edit a result type
- GIVEN result type "Vergunning geweigerd" with retention period P10Y
- WHEN the admin changes the retention period to P15Y
- AND clicks Save
- THEN the retention period MUST be updated to P15Y

#### Scenario: Delete result type in use
- GIVEN result type "Vergunning verleend" is referenced by 3 completed cases
- WHEN the admin tries to delete it
- THEN the system MUST display a warning: "This result type is in use by 3 cases and cannot be deleted"
- AND the deletion MUST be blocked

#### Scenario: Archive action semantics
- GIVEN result type "Vergunning verleend" with archiveAction "retain"
- THEN cases closed with this result MUST be marked for permanent retention in the archive
- AND result type "Ingetrokken" with archiveAction "destroy" MUST cause cases to be scheduled for destruction after the retention period expires
- AND retention date source "case_completed" MUST calculate the destruction date from the case's endDate

### Requirement: Role Type Management [V1]

The Roles tab SHALL allow managing role types with generic role mapping per case type. Role types correspond to ZGW `RolType` with `omschrijvingGeneriek`.

@e2e exclude Roles tab is V1; role type CRUD requires a published case type with data; not testable in the current Playwright-testable build.

#### Scenario: List role types
- GIVEN case type "Omgevingsvergunning" has the following role types:
  | name               | genericRole     |
  |--------------------|-----------------|
  | Aanvrager          | initiator       |
  | Behandelaar        | handler         |
  | Technisch adviseur | advisor         |
  | Beslisser          | decision_maker  |
- WHEN the admin views the Roles tab
- THEN all 4 role types MUST be displayed
- AND each role type MUST show the name and the generic role mapping

#### Scenario: Add a role type
- GIVEN the admin is on the Roles tab
- WHEN they click "+ Add" and enter:
  - Name: "Technisch adviseur"
  - Generic role: "advisor" (selected from dropdown)
- AND click Save
- THEN the role type MUST be created and linked to the current case type

#### Scenario: Generic role dropdown options
- GIVEN the admin is adding or editing a role type
- THEN the "Generic role" field MUST be a dropdown with the following options:
  - initiator, handler, advisor, decision_maker, stakeholder, coordinator, contact, co_initiator
- AND the admin MUST select exactly one generic role per role type

#### Scenario: Delete a role type with active assignments
- GIVEN role type "Technisch adviseur" has 2 active role assignments on cases
- WHEN the admin tries to delete it
- THEN the system MUST display the refusal "Verwijderen van Technisch adviseur: dit roltype is in gebruik bij 2 betrokkenen op zaken."
- AND the system SHOULD either block deletion or offer to remove the assignments first

#### Scenario: Multiple role types with the same generic role
- GIVEN the admin creates role type "Externe adviseur" with genericRole "advisor"
- AND role type "Interne adviseur" already exists with genericRole "advisor"
- THEN the system MUST allow both role types (multiple role types can share the same generic role)
- AND both MUST appear as options when assigning participants to cases of this type

### Requirement: Property Definition Management [V1]

The Properties tab SHALL allow managing custom field definitions per case type. Property definitions correspond to ZGW `Eigenschap`.

@e2e exclude Properties tab is V1; property definition CRUD requires a published case type with data; not testable in the current Playwright-testable build.

#### Scenario: List property definitions
- GIVEN case type "Omgevingsvergunning" has the following property definitions:
  | name              | format | maxLength | requiredAtStatus  |
  |-------------------|--------|-----------|-------------------|
  | Kadastraal nummer | text   | 20        | In behandeling    |
  | Bouwkosten        | number | (none)    | Besluitvorming    |
  | Oppervlakte       | number | (none)    | (optional)        |
  | Bouwlagen         | number | (none)    | (optional)        |
- WHEN the admin views the Properties tab
- THEN all 4 property definitions MUST be displayed
- AND each MUST show: name, format, max length (if set), and the status at which it is required (or "optional")

#### Scenario: Add a property definition
- GIVEN the admin is on the Properties tab
- WHEN they click "+ Add" and fill in:
  - Name: "Kadastraal nummer"
  - Definition: "Het kadastrale perceelnummer"
  - Format: "text" (selected from dropdown: text, number, date, datetime)
  - Max length: 20
  - Required at status: "In behandeling" (selected from the case type's status types)
- AND click Save
- THEN the property definition MUST be created and linked to the current case type

#### Scenario: Required at status dropdown
- GIVEN the admin is adding a property definition
- THEN the "Required at status" field MUST be a dropdown populated with the case type's status types
- AND the dropdown MUST include an "(optional)" or "(not required)" option for properties that are never required

#### Scenario: Delete a property definition
- GIVEN property "Oppervlakte" exists
- WHEN the admin clicks delete and confirms
- THEN the property definition MUST be deleted
- AND any existing case property values for "Oppervlakte" SHOULD be retained on existing cases (orphaned but not lost)

### Requirement: Document Type Management [V1]

The Documents tab SHALL allow managing document type requirements per case type. Document types correspond to ZGW `InformatieObjectType`.

@e2e exclude Documents tab is V1; document type CRUD requires a published case type with data; not testable in the current Playwright-testable build.

#### Scenario: List document types
- GIVEN case type "Omgevingsvergunning" has the following document types:
  | name                   | direction | requiredAtStatus   |
  |------------------------|-----------|---------------------|
  | Bouwtekening           | incoming  | In behandeling      |
  | Constructieberekening  | incoming  | In behandeling      |
  | Situatietekening       | incoming  | In behandeling      |
  | Welstandsadvies        | internal  | Besluitvorming      |
  | Vergunningsbesluit     | outgoing  | Afgehandeld         |
- WHEN the admin views the Documents tab
- THEN all 5 document types MUST be displayed
- AND each MUST show: name, direction (incoming/internal/outgoing), and required-at-status

#### Scenario: Add a document type
- GIVEN the admin is on the Documents tab
- WHEN they click "+ Add" and fill in:
  - Name: "Bouwtekening"
  - Category: "Tekeningen"
  - Direction: "incoming" (selected from dropdown: incoming, internal, outgoing)
  - Required at status: "In behandeling" (from case type's statuses)
- AND click Save
- THEN the document type MUST be created and linked to the current case type

#### Scenario: Direction dropdown options
- GIVEN the admin is adding or editing a document type
- THEN the "Direction" field MUST be a dropdown with options: incoming, internal, outgoing
- AND these MUST map to: documents received from initiator, internal working documents, and documents sent to initiator

#### Scenario: Completeness check for document types
- GIVEN case type "Omgevingsvergunning" has document types with requiredAtStatus "In behandeling"
- WHEN a case of this type reaches status "In behandeling"
- THEN the system SHOULD check whether all required document types have been uploaded
- AND if not, the system SHOULD display a warning on the case detail indicating missing documents

### Requirement: Decision Type Management [V1]

The Decisions tab SHALL allow managing decision type definitions per case type. Decision types correspond to ZGW `BesluitType` and control publication and objection period rules per the Wet open overheid (WOO).

@e2e exclude Decisions tab is V1; decision type CRUD requires a published case type with data; not testable in the current Playwright-testable build.

#### Scenario: List decision types
- GIVEN case type "Omgevingsvergunning" has the following decision types:
  | name                        | publicationRequired | objectionPeriod | category          |
  |-----------------------------|---------------------|-----------------|-------------------|
  | Omgevingsvergunning besluit | true                | P6W             | Vergunningen      |
  | Voorlopige voorziening      | false               | (none)          | Tussentijds       |
- WHEN the admin views the Decisions tab
- THEN all 2 decision types MUST be displayed
- AND each MUST show: name, publication requirement indicator, objection period (if set), and category

#### Scenario: Add a decision type with publication rules
- GIVEN the admin is on the Decisions tab
- WHEN they click "+ Add" and fill in:
  - Name: "Omgevingsvergunning besluit"
  - Category: "Vergunningen"
  - Publication required: checked
  - Publication period: "P6W" (6 weeks)
  - Objection period: "P6W" (6 weeks)
- AND click Save
- THEN the decision type MUST be created and linked to the current case type
- AND decisions of this type MUST enforce publication deadlines when created on cases

#### Scenario: Edit a decision type
- GIVEN decision type "Voorlopige voorziening" exists
- WHEN the admin changes the publicationRequired to true
- AND clicks Save
- THEN future decisions of this type MUST require publication
- AND existing decisions MUST NOT be retroactively affected

### Requirement: Validation Rules [MVP]

The admin settings MUST enforce validation rules on case type configuration, with validation logic implemented in `src/utils/caseTypeValidation.js`.

@e2e exclude Validation rules require editing an existing case type with specific data states; data-dependent flows not testable without pre-seeded case types.

#### Scenario: Processing deadline format validation
- GIVEN the admin enters a processing deadline
- THEN the system MUST validate it as a valid ISO 8601 duration (e.g., "P56D", "P8W", "P2M")
- AND if using a simplified input (number + unit), the system MUST convert to ISO 8601 on save
- AND invalid values (negative numbers, zero, non-numeric input) MUST be rejected with a clear error message

#### Scenario: Valid from must precede valid until
- GIVEN the admin sets validFrom = 2027-01-01 and validUntil = 2026-12-31
- WHEN they try to save
- THEN the system MUST display: "Valid from date must be before valid until date"
- AND the save MUST be blocked

#### Scenario: At least one non-final status required
- GIVEN a case type with only one status type marked as `isFinal = true`
- WHEN the admin tries to save
- THEN the system MUST display a warning: "At least one non-final status is recommended for proper case lifecycle"
- AND the save MAY proceed (warning, not blocking)

#### Scenario: Status type name uniqueness within case type
- GIVEN case type "Omgevingsvergunning" already has a status type "Ontvangen"
- WHEN the admin tries to add another status type named "Ontvangen"
- THEN the system MUST display: "A status type with this name already exists for this case type"
- AND the creation MUST be blocked

### Requirement: Error Scenarios [MVP]

The admin settings MUST handle error conditions gracefully, preserving user data and providing actionable feedback.

@e2e exclude Error scenarios require specific data conditions (active cases, concurrent edits, network failures); not reproducible in stable Playwright test environment.

#### Scenario: Delete published case type with active cases
- GIVEN published case type "Omgevingsvergunning" has 10 active (non-final) cases
- WHEN the admin tries to delete the case type
- THEN the system MUST display a blocking error: "This case type has 10 active cases and cannot be deleted. Close or reassign all cases first."
- AND the case type MUST NOT be deleted

#### Scenario: Delete published case type with only completed cases
- GIVEN published case type "Klacht behandeling" has 5 cases, all with final status
- WHEN the admin tries to delete the case type
- THEN the system MUST offer Intrekken in place of a delete, as board DqCaseTypes draws it: "Een ingetrokken zaaktype staat niet meer bij Nieuwe zaak"
- AND the 5 cases MUST stay readable, and Herstellen MUST put the case type back under Nieuwe zaak

#### Scenario: Save fails due to network error
- GIVEN the admin edits a case type and clicks Save
- AND the API request fails due to a network error
- WHEN the error occurs
- THEN the system MUST display an error message: "Failed to save changes. Please try again."
- AND the form data MUST be preserved (not lost)
- AND the admin MUST be able to retry saving without re-entering data

#### Scenario: Concurrent editing conflict
- GIVEN admin "A" and admin "B" both open case type "Omgevingsvergunning" for editing
- AND admin "A" saves changes to the processing deadline
- WHEN admin "B" tries to save their changes
- THEN the system SHOULD detect the conflict (e.g., via version/timestamp comparison)
- AND display a warning: "This case type was modified by another user. Reload to see the latest version."
- OR the system MAY use last-write-wins if conflict detection is not implemented in MVP

### Requirement: SettingsController SHALL expose `index`, `create`, and `load` JSON endpoints for the admin UI runtime

@e2e exclude Backend PHP controller spec; covered by PHPUnit controller tests.

`OCA\Dossiq\Controller\SettingsController` SHALL expose three action endpoints:
- `index()` — `#[NoAdminRequired]`. SHALL return `{success: true, openRegisters: <bool>, isAdmin: <bool>, config: <SettingsService::getSettings()>}` so the admin Vue app can render itself for both admins and non-admins (read-only view).
- `create()` — admin-only (no `#[NoAdminRequired]`). SHALL take the raw request params, delegate to `SettingsService::updateSettings($data)`, and return `{success: true, config: <updated>}`.
- `load()` — admin-only. SHALL force a fresh re-import of the dossiq register from `dossiq_register.json` via `SettingsService::loadConfiguration(force: true)` and return the raw result envelope from that service.

#### Scenario: index reports admin status correctly
- **GIVEN** a logged-in user `alice` who is a member of the `admin` group
- **WHEN** `GET /apps/dossiq/api/settings` (index) is invoked
- **THEN** the response SHALL contain `"isAdmin": true`
- **AND** SHALL contain `"openRegisters": true` if the `openregister` app is installed

#### Scenario: index works for non-admins
- **GIVEN** a logged-in user `bob` who is NOT in the `admin` group
- **WHEN** `index()` is invoked
- **THEN** the response SHALL contain `"isAdmin": false`
- **AND** SHALL still return the current `config` so the Vue app renders in read-only mode

#### Scenario: load forces a fresh register re-import
- **WHEN** an admin invokes `load()`
- **THEN** the controller SHALL call `SettingsService::loadConfiguration(force: true)`
- **AND** SHALL return the result envelope unchanged (no `success: true` wrapper)

### Requirement: SettingsService SHALL be the single resolver for OpenRegister wiring and SHALL persist all Dossiq config as IAppConfig key/value pairs

@e2e exclude Backend PHP service spec; covered by PHPUnit service tests.

`OCA\Dossiq\Service\SettingsService` SHALL provide the central OpenRegister resolver and IAppConfig persistence layer for Dossiq. The service SHALL expose:
- `isOpenRegisterAvailable(): bool` — returns true iff the `openregister` app is installed AND the `OCA\OpenRegister\Service\ObjectService` class can be resolved from the DI container.
- `getObjectService(): ?object` — returns the resolved `ObjectService`, or `null` (NOT throw) when OpenRegister is unavailable. Per ADR-022, every Dossiq data-access call SHALL obtain its `ObjectService` through this single resolver.
- `loadConfiguration(bool $force = false): array` — idempotent register import. SHALL read `dossiq_register.json`, import it via the OpenRegister `ConfigurationService`, auto-configure every schema and register ID returned, and persist them via `setConfigValue()`. When `$force` is true, SHALL re-import unconditionally; otherwise SHALL skip when the persisted version matches the manifest version.
- `getSettings(): array` / `updateSettings(array $data): array` — bulk read/write of the Dossiq config namespace.
- `getConfigValue(string $key, string $default = ''): string` / `setConfigValue(string $key, string $value): void` — single-key accessors backed by `IAppConfig` under the `dossiq` app namespace.

#### Scenario: getObjectService returns null when OpenRegister is uninstalled
- **GIVEN** the `openregister` app is not installed
- **WHEN** `getObjectService()` is called
- **THEN** the method SHALL return `null` (NOT throw)
- **AND** `isOpenRegisterAvailable()` SHALL return `false`

#### Scenario: loadConfiguration is idempotent without --force
- **GIVEN** the persisted `dossiq_register_version` equals the version in `dossiq_register.json`
- **WHEN** `loadConfiguration()` is called with default `$force = false`
- **THEN** the service SHALL skip the re-import and return the cached configuration envelope

#### Scenario: loadConfiguration(force: true) re-imports unconditionally
- **GIVEN** the persisted version equals the manifest version (no diff)
- **WHEN** `loadConfiguration(force: true)` is called
- **THEN** the service SHALL still call `ConfigurationService::importFromApp(...)`
- **AND** SHALL refresh every persisted schema/register ID from the import result

#### Scenario: config keys survive process restart
- **WHEN** `setConfigValue('register', 'dossiq')` is called
- **AND** a new request hits the process pool
- **THEN** `getConfigValue('register')` SHALL return `'dossiq'`

#### Notes
- Both `getObjectService()` and `getConfigurationService()` look up services from the DI container at call time (NOT injection-time) — this is deliberate so Dossiq can boot even when `openregister` is not yet installed.
- ADR-022 calls out that every register-aware service in Dossiq MUST go through `SettingsService::getObjectService()` rather than wiring its own ObjectService injection.

### Requirement: An Integrations page under the gear (REQ-ADMIN-018)

You see every external connection on one page. The app SHALL offer a page
Integrations of type `settings` under the gear foldout, admin only, that
lists one row per connection dossiq declares, read from integriq's
connection registry (REQ-ADMIN-025) in declared order, with the
connection's title, its status, its status message and when it was last
checked. The page SHALL carry no configuration fields of its own: each card
SHALL offer an Open settings action that opens the section of the Nextcloud
admin page that configures the connection. A user who is not an admin SHALL
NOT see the menu entry and SHALL NOT reach the route.

The rows SHALL be admin only as well as the page. A menu filter and a router
guard stop the page rendering; they cannot narrow a list the browser fetches
from OpenRegister. The registry's `app_connection` schema, which integriq
owns, SHALL therefore carry an `authorization` block restricting `read` to
admins (hydra connection-registry D3), because OpenRegister treats an absent
block as open. Dossiq ships no schema of its own for these rows.

**Feature tier**: MVP

#### Scenario: The page lists the declared connections
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** an admin on an instance where integriq has synced dossiq's declaration
- **WHEN** they open the gear and choose Integrations
- **THEN** the page SHALL show one row per connection in `lib/Settings/connections.json`, in declared order, ZGW first
- **AND** each row SHALL show a title and a status

#### Scenario: Open settings lands on the section
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the Integrations page
- **WHEN** the admin chooses Open settings on the StUF card
- **THEN** the browser SHALL be at `/settings/admin/dossiq?tab=advanced#section-stuf`
- **AND** the StUF-ZKN Endpoints section SHALL be in view

#### Scenario: A regular user does not reach the page
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** a user who is signed in and is not an admin
- **WHEN** they open the gear
- **THEN** Integrations SHALL NOT be listed
- **AND** opening `/settings/integrations` directly SHALL NOT render the cards
- **AND** the router SHALL send them to the dashboard rather than leave them on the route

#### Scenario: A regular user is not answered the rows either
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** a user who is signed in, is not an admin, and holds no group
- **AND** an admin who reads the same endpoint and is answered dossiq's rows
- **WHEN** they request `GET /apps/openregister/api/objects/integriq/app_connection?app=dossiq`
- **THEN** the response SHALL be `200` with an empty result set and a total of zero
- **AND** the admin's non-empty result SHALL be what proves the endpoint and the register are working

### Requirement: A card tells the truth about its connection (REQ-ADMIN-019)

A status is a claim the app can back. A card SHALL show one of five states:
Configured, Not configured, Not available, Simulated and Error. A connection
that no code path calls SHALL be declared Not available, and its message SHALL say
why in words the reader can act on. No card SHALL claim a connection is not
built when the adapter, its DI binding and its tests ship. A card SHALL NOT
offer Open settings for a section that does not exist. A declaration SHALL NOT
claim Configured: only a save or a probe may set it.

A connection that IS called, and that reaches nothing until a setting is made,
SHALL read Not configured and its message SHALL name the setting and where it
lives.

A connection served by a MOCK adapter SHALL read Simulated, and its message
SHALL say so in words a reader understands without opening the code. Simulated
is not a softer Not configured. The seam works: it accepts, it succeeds and it
returns an id, and nothing leaves the instance. Not configured understates
that, and Configured is exactly the claim this page exists to stop the app from
making.

**Feature tier**: MVP

#### Scenario: KvK reads Not available because nothing calls it
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the Integrations page after integriq synced dossiq's declaration
- **WHEN** the admin reads the KvK card
- **THEN** it SHALL show Not available
- **AND** its message SHALL say dossiq ships no KvK client and that integriq holds the KvK source
- **AND** its message SHALL NOT say the connection is not built
- **AND** it SHALL NOT offer Open settings

#### Scenario: BRP reads Not configured and names the key that wakes it
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the Integrations page after integriq synced dossiq's declaration
- **WHEN** the admin reads the BRP card
- **THEN** it SHALL show Not configured
- **AND** its message SHALL say the conflict-of-interest check reads family relations from Integriq's BRP source
- **AND** its message SHALL name `relationFields`, the setting on that source
- **AND** its message SHALL NOT name `integration.brp.mode`, which nothing reads any more
- **AND** its message SHALL NOT say the connection is not built
- **AND** it SHALL NOT offer Open settings, because no admin section in dossiq writes that setting

#### Scenario: A fresh instance claims nothing
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** a fresh instance with dossiq's declaration synced and no section saved
- **WHEN** the admin opens the Integrations page
- **THEN** no card SHALL read Configured
- **AND** every card that is neither Not available, Simulated nor BRP SHALL read Not configured with the message "Not checked yet"

#### Scenario: A mock adapter reads Simulated, and says the word
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** an instance with no `berichtenbox_adapter` and no `beschikking_template_adapter` configured, and Filinq not installed
- **WHEN** the admin opens the Integrations page
- **THEN** the Document templates card SHALL read Simulated
- **AND** its message SHALL name the mock, on the row itself, without the reader opening a settings page
- **AND** it SHALL NOT read Configured or Not available
- **AND** the Berichtenbox card SHALL read Not configured rather than Simulated: with no adapter named, integriq sends the letters and refuses until a source is set

#### Scenario: Naming a real adapter class flips the card
@e2e exclude Substituting an adapter means installing a class this repo does not ship, which no browser flow can do; AdapterHonestyTest asserts the resolution and IntegrationProbesRecordTest the save-to-card seam.

- **GIVEN** an integrator who has installed a real Berichtenbox adapter class
- **WHEN** they name it in the `berichtenbox_adapter` admin setting and save
- **THEN** the Berichtenbox card SHALL read Configured
- **AND** clearing the setting SHALL return the card to Simulated, never to Not configured

### Requirement: A probe or a save updates the card (REQ-ADMIN-020)

What the admin did last is what the card shows. When the StUF health check
or the read of the Nextcloud Mail accounts intake can use runs, dossiq
SHALL report the outcome to integriq's registry (REQ-ADMIN-027), and the
matching row SHALL read the outcome as its status (Configured on success,
Error on failure), the outcome text as its message and the time as its
checked-at. When a section without a probe is saved, dossiq SHALL ask
integriq to look again, and the row SHALL become Configured when the
section's required fields are filled and Not configured when they are
cleared. The page SHALL show the new state on
its next load.

**Feature tier**: MVP

#### Scenario: The mailbox card reads what the Mail accounts read found
@e2e tests/e2e/integrations-page.spec.ts

The IMAP Test connection is gone: it dialled whatever host was stored and
reported reachability, a port prober on an instance-wide setting. Nextcloud
Mail holds the account now, and the read of its accounts is what reports the
mailbox (live-dossiq-2, 30 Nov 2026).

- **GIVEN** the mailbox section of the admin settings
- **WHEN** the admin's page reads the Nextcloud Mail accounts intake can use, and then opens the Integrations page
- **THEN** the Mailbox card SHALL read Not configured when Mail is absent or holds no account, and Configured when it holds one
- **AND** its message SHALL say which of those it found
- **AND** its checked-at SHALL be within the last minute

#### Scenario: Saving the KCC section marks it Configured
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the KCC card reading Not configured
- **WHEN** the admin fills the KCC section's required fields, saves, and opens the Integrations page
- **THEN** the KCC card SHALL read Configured

#### Scenario: A StUF endpoint's health reaches the card
@e2e exclude The StUF health check needs a SOAP endpoint that answers; CI has none, so the write is covered by a unit test on IntegrationStatusService and the controller.

- **GIVEN** a StUF endpoint whose health check answers healthy
- **WHEN** the endpoint list is loaded
- **THEN** the StUF card SHALL read Configured with the endpoint's name in its message

### Requirement: The page shows which apps the connections need (REQ-ADMIN-021)

A connection that needs another app should say so where the admin looks.
The Integrations page SHALL show a Required apps section that lists the
app's declared dependencies with whether each is installed, rendered by the
shared dependency component, so a missing app is visible beside the
connections that need it.

**Feature tier**: MVP

#### Scenario: A missing dependency is listed
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** an instance where one declared dependency is not installed
- **WHEN** the admin opens the Integrations page
- **THEN** the Required apps section SHALL list that app as not installed
- **AND** SHALL NOT list the apps that are installed

### Requirement: A Data model entry opens the register's schemas (REQ-ADMIN-022)

The manifest SHALL declare a menu entry Data model in `section:
"integrations"` whose href is OpenRegister's schema page for the dossiq
register, visible to admins only.

#### Scenario: An admin reaches the data model
@e2e tests/e2e/data-model-link.spec.ts

- **GIVEN** you are an admin
- **WHEN** you open the Integrations section of the settings modal
- **THEN** Data model SHALL be listed
- **AND** it SHALL open OpenRegister's schema list for the dossiq register

#### Scenario: A handler does not see it
@e2e tests/e2e/data-model-link.spec.ts

- **GIVEN** you are not an admin
- **WHEN** you open the settings modal
- **THEN** Data model SHALL NOT be listed

### Requirement: Manage object types is one click from the objects (REQ-ADMIN-023)

The Objects section of `#CaseDetail` and the `#CaseObjects` index SHALL
carry a Manage object types link to the same page, visible to admins only.

#### Scenario: From the objects index
@e2e tests/e2e/data-model-link.spec.ts

- **GIVEN** you are an admin on the Objects index
- **WHEN** you press Manage object types
- **THEN** OpenRegister's schema list for the dossiq register SHALL open

### Requirement: The prerequisites are declared once and shown (REQ-ADMIN-024)

dossiq SHALL declare its PHP version, PHP extensions, Nextcloud range,
required app and optional apps in one place, and the admin settings section
SHALL show each with present or missing, read live. `composer.json`,
`appinfo/info.xml` and the README Requirements table SHALL agree with the
declaration, proven by a unit test.

#### Scenario: A missing extension is named
@e2e exclude the check reads `extension_loaded()`; covered by PrerequisitesTest over an injected checker with `zip` reported absent

- **GIVEN** `ext-zip` is absent
- **WHEN** the admin opens the dossiq settings section
- **THEN** the Prerequisites block SHALL list zip as missing

#### Scenario: Optional apps say what they unlock
@e2e tests/e2e/admin-prerequisites.spec.ts

- **GIVEN** humaniq is not installed
- **WHEN** the admin opens the section
- **THEN** humaniq SHALL be listed as optional, missing, with what it unlocks

#### Scenario: The four sources agree
@e2e exclude structural; PrerequisitesTest::testSourcesAgree

- **GIVEN** the declaration
- **WHEN** `composer.json`, `info.xml` and the README table are parsed
- **THEN** each SHALL match the declaration

### Requirement: The Credentials text follows the Conduction voice

The Credentials section of the settings dialog SHALL contain no em-dashes, in
English and in Dutch.

#### Scenario: Reading the Credentials section

- **GIVEN** a person opens the dossiq settings dialog
- **WHEN** they open the Credentials section
- **THEN** none of its text contains an em-dash

### Requirement: The Integrations page lists dossiq's rows from integriq's registry (REQ-ADMIN-025)

This requirement replaces the data source of REQ-ADMIN-018. The page, its
route, its columns and its admin gate stay as REQ-ADMIN-018 describes them.
The rows are not dossiq's own objects: the page SHALL be an
`index` page over integriq's `app_connection` schema, preset to `app` equal to
`dossiq` through its menu entry's `query`, and SHALL declare Integriq as the
app it requires (hydra REQ-CONN-006). The menu entry SHALL only render when
integriq is installed. The status column SHALL name all six statuses of hydra contract D3,
`limited` included, and SHALL never show a raw enum value for one of them.
The page SHALL NOT offer the generic Add button. Its
Add integration action SHALL open integriq's Connections overview with
`app=dossiq&link=1`, where a source is linked to a declared connection.

**Feature tier**: MVP

#### Scenario: The menu opens the page on dossiq's own rows
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** dossiq and integriq are installed and integriq has synced dossiq's declaration
- **WHEN** an admin opens the gear and chooses Integrations
- **THEN** the page SHALL list every connection dossiq declares in `lib/Settings/connections.json`, in declared order
- **AND** every listed row SHALL have `app` equal to `dossiq`

#### Scenario: A connection that works in part reads Limited
@e2e exclude No dossiq declaration or report produces limited, so no browser flow reaches it; tests/vitest/formatters.spec.js asserts the label and that it differs from Configured, Not available and Error.

- **GIVEN** a dossiq row whose status is `limited`
- **WHEN** the admin reads the Integrations page
- **THEN** the status column SHALL read Limited, or Beperkt on a Dutch instance

#### Scenario: Without integriq the page says what is missing
@e2e exclude The CI instance installs integriq, so no browser flow can reach a dossiq without it; the manifest declaration is asserted in tests/vitest/integrationsPage.spec.js and the screen is nextcloud-vue's CnPageRenderer.

- **GIVEN** integriq is not installed
- **WHEN** an admin opens `/settings/integrations` by URL
- **THEN** the missing-dependency screen SHALL name Integriq
- **AND** the menu SHALL NOT list Integrations

#### Scenario: Add integration goes to integriq, not to a form
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the Integrations page
- **WHEN** the admin looks for a way to add a connection
- **THEN** no generic Add button SHALL be offered
- **AND** the Add integration action SHALL open integriq's Connections overview with `app=dossiq` and `link=1`

### Requirement: Dossiq declares its connections in one static file (REQ-ADMIN-026)

This requirement replaces the seed of REQ-ADMIN-018 and REQ-ADMIN-019. Dossiq
SHALL declare its connections in `lib/Settings/connections.json` with the
twelve keys the page already used: zgw, stuf, kcc, dmn, mailbox, store,
financial, brp, kvk, pdok, berichtenbox and templates (hydra REQ-CONN-001 and
REQ-CONN-008). A `settingsUrl` SHALL only point at a section that exists on
the admin page. KvK SHALL be declared not available with a message saying
dossiq ships no KvK client and integriq holds the KvK source. Berichtenbox and Document
templates SHALL name their adapter config key and a message that says a mock
adapter answers. Their `simulatedValues` SHALL list the empty string and the
mock class the registrar falls back to, so naming the mock class still reads
Simulated (hydra#673, contract D4 rule 3). The connections dossiq probes itself, StUF, the mailbox and
the store, SHALL declare no config keys.

BRP SHALL be declared with an `unconfiguredMessage` that names
`relationFields`, the setting on Integriq's BRP source, so REQ-ADMIN-019's BRP
promise holds on the registry.

**Feature tier**: MVP

#### Scenario: The declaration keeps the page's keys and links
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the declaration integriq synced
- **WHEN** the admin reads the Integrations page
- **THEN** the declared rows SHALL carry the titles and order the seed carried
- **AND** the StUF row's settings link SHALL open `/settings/admin/dossiq?tab=advanced#section-stuf`
- **AND** BRP, KvK, PDOK, Berichtenbox and Document templates SHALL offer no settings link

#### Scenario: A mock adapter still reads Simulated
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** no `berichtenbox_adapter` and no `beschikking_template_adapter` configured, and Filinq not installed
- **WHEN** the admin opens the Integrations page
- **THEN** the Document templates row SHALL read Simulated
- **AND** its message SHALL say a mock adapter answers
- **AND** the Berichtenbox row SHALL NOT read Simulated, because its default adapter is integriq's

#### Scenario: Naming the mock class still reads Simulated
@e2e exclude Rule 3 runs in integriq, and the CI instance cannot set berichtenbox_adapter without occ; tests/Unit/Settings/ConnectionsDeclarationTest.php::testMockBackedSeamsNameTheirMockAsSimulated asserts both lists and that each class implements its seam.

- **GIVEN** `berichtenbox_adapter` set to `OCA\Dossiq\Service\BerichtenboxAdapter\MockAdapter`
- **WHEN** integriq resolves the Berichtenbox row
- **THEN** the row SHALL read Simulated, not Configured

#### Scenario: BRP reads Not configured and names the key that wakes it
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the declaration integriq synced
- **WHEN** the admin reads the BRP row
- **THEN** it SHALL read Not configured
- **AND** its message SHALL name `relationFields`
- **AND** it SHALL NOT offer Open settings

#### Scenario: KvK reads Not available and says why
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the declaration integriq synced
- **WHEN** the admin reads the KvK row
- **THEN** it SHALL read Not available
- **AND** its message SHALL say dossiq ships no KvK client
- **AND** its message SHALL NOT say the connection is not built

### Requirement: A probe reports and a save asks integriq to look again (REQ-ADMIN-027)

This requirement replaces the write path of REQ-ADMIN-020. Dossiq SHALL NOT
write `status`, `statusMessage` or `checkedAt` on any row. When the StUF
endpoint list, the Mail accounts read or the store save learns a
connection's state, dossiq SHALL send `ConnectionStatusReportedEvent` with
app `dossiq`, the connection key, the status and the message. When a settings
save carries a config key a connection declares, dossiq SHALL send
`ConnectionRefreshRequestedEvent` with app `dossiq` and that key, and integriq
SHALL decide the status (hydra REQ-CONN-004). Both events SHALL be named by
string and sent only when the class exists. Neither SHALL change the response
of the request that sent it, whether integriq is absent or its listener fails.

**Feature tier**: MVP

#### Scenario: The Mail accounts read reaches the row
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the mailbox section of the admin settings
- **WHEN** the admin's page reads the Nextcloud Mail accounts intake can use
- **THEN** dossiq SHALL send a report for `mailbox` with the status that read amounts to and its message
- **AND** the Mailbox row SHALL read that status on the next page load

#### Scenario: Saving the KCC section asks for a refresh
@e2e tests/e2e/integrations-page.spec.ts

- **GIVEN** the KCC row reading Not configured
- **WHEN** the admin fills the KCC section's required field and saves
- **THEN** dossiq SHALL send a refresh request for `kcc` and no status of its own
- **AND** the KCC row SHALL read Configured on the next page load

#### Scenario: Without integriq nothing is sent and nothing breaks
@e2e exclude The CI instance installs integriq; tests/Unit/Service/IntegrationStatusServiceTest.php asserts that nothing is dispatched or logged when the event class is absent.

- **GIVEN** integriq is not installed
- **WHEN** the admin's page reads the Nextcloud Mail accounts
- **THEN** no event SHALL be sent and no warning SHALL be logged
- **AND** the read's own response SHALL be unchanged

#### Scenario: A failing listener never reaches the probe
@e2e exclude A listener that throws cannot be installed from a browser; tests/Unit/Service/IntegrationStatusServiceTest.php asserts the exception is caught and logged.

- **GIVEN** integriq's report listener throws
- **WHEN** the StUF endpoint list loads
- **THEN** the endpoint list SHALL answer as it would without the report
- **AND** the failure SHALL be logged as a warning naming the connection

### Requirement: The old integration schema is gone, and its rows with it (REQ-ADMIN-028)

Dossiq SHALL NOT ship the connection-status schema the Integrations page read
before adopt-connection-registry, nor a config key that maps it. On upgrade, a
repair step SHALL delete the rows an older version left in that schema, found
through the config key the older register import stored, and SHALL then drop
that key. The rows hold no user data: integriq rebuilds a connection's state
from dossiq's declaration (hydra REQ-CONN-008, contract D10 step 4;
dossiq#2716). A row that cannot be deleted SHALL be logged by its id, and the
step SHALL run again on the next repair until none is left.

**Feature tier**: MVP

#### Scenario: A fresh install has no old schema
@e2e exclude Asserted on the shipped files: tests/vitest/integrationsPage.spec.js checks that neither the register nor the demo data carries the schema and that no config key maps it.

- **GIVEN** a fresh install of this version
- **WHEN** the register import runs
- **THEN** no connection-status schema of dossiq's own SHALL be imported
- **AND** no config key for one SHALL be set

#### Scenario: An upgrade deletes the leftover rows
@e2e exclude An instance that still holds the old rows cannot be built from a browser; tests/Unit/Repair/RemoveRetiredIntegrationRowsTest.php asserts the deletes, the dropped key and the retry.

- **GIVEN** an instance upgraded from a version that held the old connection-status rows
- **WHEN** the repair step runs
- **THEN** every row of that schema SHALL be deleted
- **AND** the config key that named the schema SHALL be dropped
- **AND** a row that could not be deleted SHALL be named in the log and keep the step open for the next repair

### Requirement: The admin settings carry the queue urgency section

The dossiq admin settings page MUST carry a section "Queue urgency" ("Urgentie
in de werkvoorraad") with four fields: "Critical from, working days left"
(default 3), "Almost due from, working days left" (default 7), "Weight of the
priority" (default 10) and "Weight of the time lying still" (default 0.5). The
section MUST say in one line that a case type can override the two
thresholds. It MUST save through the app's own admin-guarded settings write
(`POST /api/settings`) to the IAppConfig keys `queue_critical_days`,
`queue_warning_days`, `queue_priority_weight` and `queue_idle_weight`, and MUST
read its values from initial state. A value out of bounds MUST be refused in
the form with a message naming the bounds, before anything is sent. The
section is part of the Nextcloud admin settings page, not a route of the app.

#### Scenario: The section shows the defaults
- GIVEN no queue setting was ever saved
- WHEN an administrator opens the dossiq admin settings
- THEN the Queue urgency section MUST show 3, 7, 10 and 0.5

#### Scenario: A saved threshold comes back after a reload
- GIVEN an administrator sets "Critical from, working days left" to 5 and saves
- WHEN the page is reloaded
- THEN the field MUST show 5

#### Scenario: An out-of-bounds weight is refused in the form
@e2e exclude Asserted by tests/vitest/queueUrgencySettings.spec.js over the form validator; the browser path adds nothing the validator does not decide.

- GIVEN an administrator enters 80 as the priority weight
- WHEN they save
- THEN the form MUST say the weight runs from 0 to 50
- AND nothing MUST be sent

### Requirement: The search index panel shows when maintenance last ran, readably

The search index section SHALL show each figure with its label above its
value, and a label SHALL wrap rather than run under the value. "Last run"
SHALL show the time OpenRegister's last stored run finished (or started, when
it has no finish time) as a date and time, and "Never" when OpenRegister
reports no run.

#### Scenario: Maintenance never ran
<!-- @e2e exclude Read-model normalisation; proven by tests/vitest/searchIndexApi.spec.js (fails on the old String() of the report) and live on :8099. -->
- **GIVEN** OpenRegister answers `lastRun: []`
- **WHEN** the admin opens the search index section
- **THEN** "Last run" reads "Never"

#### Scenario: Maintenance ran
<!-- @e2e exclude Read-model normalisation; proven by tests/vitest/searchIndexApi.spec.js. -->
- **GIVEN** OpenRegister answers `lastRun: {startedAt: "2026-10-01T02:00:00+00:00", finishedAt: "2026-10-01T02:03:00+00:00", state: "done"}`
- **WHEN** the admin opens the search index section
- **THEN** "Last run" shows 1 October 2026 at the finish time, and never "[object Object]" or an empty value

### Requirement: Status badges are readable in light and dark

A status badge or mark on the admin settings page SHALL take its colours from
Nextcloud's status variables in matching pairs: `--color-success`,
`--color-error` or `--color-warning` as fill with `--color-success-text`,
`--color-error-text` or `--color-warning-text` as ink, or the `-text`
variable alone on the page background. A badge SHALL NOT use a status fill
variable as ink, and SHALL NOT put white or `--color-main-background` ink on a
status fill.

#### Scenario: A present mark
<!-- @e2e exclude Style contract; proven by tests/vitest/adminSettingsTruth.spec.js, which scans the settings styles, and the live contrast read on :8099. -->
- **GIVEN** PHP is present
- **WHEN** the prerequisites section draws its row
- **THEN** the word "present" is drawn in `--color-success-text`

### Requirement: The Nextcloud prerequisite says whether this instance is in range

`Prerequisites::check()` SHALL report, beside the supported range, the major
version this instance runs and `present: true` only when it lies within the
range. The prerequisites section SHALL draw that row with a present or missing
mark like every other row.

#### Scenario: An instance inside the range
<!-- @e2e exclude Server read; proven by tests/Unit/PrerequisitesTest.php::testTheNextcloudRowSaysWhetherThisInstanceIsInRange and tests/vitest/prerequisitesBlock.spec.js. -->
- **GIVEN** the range 32 to 35 and an instance on 34
- **WHEN** the admin opens the prerequisites section
- **THEN** the Nextcloud row reads "present", and names 34

### Requirement: An optional app shows its current product name and keeps its lookup id

Every app row SHALL carry a display `name` beside its `id`. The `id` SHALL
stay the key passed to `IAppManager::isInstalled()` until that app's own
`<id>` moves. The section SHALL show the `name`.

#### Scenario: A renamed app whose id has not moved
<!-- @e2e exclude Server read; proven by tests/Unit/PrerequisitesTest.php::testARenamedAppShowsItsNewNameAndKeepsItsLookupId. -->
- **GIVEN** the optional app with id `docudesk`
- **WHEN** the admin opens the prerequisites section
- **THEN** the row reads "filinq"
- **AND** the instance is asked whether `docudesk` is installed

### Requirement: Case type management shows a small set of columns, title first

The case type list in the admin settings SHALL show title, identifier,
published or draft, processing deadline and valid from, in that order.

#### Scenario: A schema with 96 properties
<!-- @e2e exclude Column derivation; proven by tests/vitest/caseTypeColumns.spec.js. -->
- **GIVEN** the case type schema declares 96 properties
- **WHEN** the admin opens case type management
- **THEN** the table has those five columns and the first is the title

### Requirement: A section does not repeat its own name

A tab rendered inside a settings section SHALL NOT start with a heading that
repeats the section's name. The admin settings page SHALL show one "Case
email: shared mailbox" section.

#### Scenario: The checklists section
<!-- @e2e exclude Template contract; proven by tests/vitest/adminSettingsTruth.spec.js and live on :8099. -->
- **GIVEN** the admin opens the VTH inspection checklists section
- **THEN** the section name appears once

#### Scenario: The delegated email form
<!-- @e2e exclude Template contract; proven by tests/Unit/Settings/EmailSettingsTest.php and live on :8099. -->
- **GIVEN** the `EmailSettings` registration stays for delegated administration
- **WHEN** the settings page renders its form
- **THEN** the form draws nothing, and the mailbox settings appear once, in the main page

### Requirement: Headings are in sentence case

Every section name and heading on the admin settings page SHALL be in
sentence case in English and in Dutch: only the first word, acronyms and
proper names start with a capital.

#### Scenario: A Title Case heading
<!-- @e2e exclude Copy contract; proven by tests/vitest/adminSettingsTruth.spec.js. -->
- **GIVEN** a section named "Case Type Management"
- **THEN** `tests/vitest/adminSettingsTruth.spec.js` fails

### Requirement: Empty states carry text

An empty state on the admin settings page SHALL say what is empty.

#### Scenario: Tenant onboarding without a tenant
<!-- @e2e exclude Template contract; proven by tests/vitest/adminSettingsTruth.spec.js and live on :8099. -->
- **GIVEN** no tenant is selected
- **THEN** tenant onboarding reads "Select a tenant to view onboarding progress."

### Requirement: What shipped reports objects that did not come from a starter set

When the shipped ledger holds no rows for the chosen kind, "What shipped with
dossiq" SHALL count the objects of that kind in the register. When there are
any, it SHALL say how many there are and that none came from a starter set.
It SHALL say nothing has been seeded only when there are none.

#### Scenario: 24 case types from the register import
<!-- @e2e exclude Copy and count; proven by tests/vitest/shippedConfiguration.spec.js and live on :8099. -->
- **GIVEN** the ledger is empty and the register holds 24 case types
- **WHEN** the admin opens "What shipped with dossiq"
- **THEN** it says 24 are here and none came from a starter set

### Requirement: The case type list heads itself under its section

The case type list on the admin settings page SHALL carry its heading as an
`<h3>` under the `<h2>` of the "Case type management" section, and SHALL NOT
render an `<h1>`. Its Add button SHALL read "Add case type".

#### Scenario: Reading the heading outline
<!-- @e2e exclude Heading level; proven by tests/vitest/caseTypeListHeading.spec.js (fails on the old h1) and live on :8099. -->
- **GIVEN** an admin opens the dossiq admin settings
- **WHEN** a screen reader lists the headings
- **THEN** "Case types" is a level 3 heading under "Case type management", and the page has no second level 1 heading

### Requirement: Sibling apps are named by product, looked up by id

Each row under "Apps dossiq needs" and "Apps dossiq works with" SHALL show the
app's product name (OpenRegister, Integriq, Filinq, Humaniq, Decidiq,
Portaliq, Pipelinq, Hermiq, Thematiq). The id the row is looked up by SHALL
stay the declared key, until that app's own `<id>` moves.

#### Scenario: Integriq installed under its old id
<!-- @e2e exclude Server-side declaration; proven by PrerequisitesTest::testEveryAppRowShowsAProductNameAndKeepsItsLookupId. -->
- **GIVEN** the instance has `openconnector` installed
- **WHEN** the admin opens the prerequisites block
- **THEN** the row reads "Integriq", is marked present, and was looked up as `openconnector`

### Requirement: The page-view preference key is accepted

The preferences endpoint SHALL read and write a key of the form
`cn_page_view:<pageId>`, where the page id uses letters, digits, `.`, `_` and
`-`, and the whole key is at most 59 characters. A colon anywhere else SHALL
still be refused with 400.

#### Scenario: Opening the landing page
<!-- @e2e exclude Controller validation; proven by PreferencesControllerTest::testThePageViewKeyIsAccepted (fails on the old charset) and live on :8099. -->
- **GIVEN** a signed-in user
- **WHEN** the landing page reads `GET /apps/dossiq/api/preferences/cn_page_view:MyWorkHome`
- **THEN** the answer is 200

#### Scenario: Any other colon
<!-- @e2e exclude Controller validation; proven by PreferencesControllerTest::testAColonOutsideThePageViewPrefixIsRefused. -->
- **WHEN** a caller reads `other:key` or `cn_page_view:a:b`
- **THEN** the answer is 400 and nothing is read

### Requirement: Every shipped schema uses only what OpenRegister's import accepts (REQ-ADMIN-041)

Every schema dossiq ships SHALL use only property keys, closed-list modifier
values and extending-form roles that OpenRegister's schema import accepts, as
published by OpenRegister's property vocabulary and extending-forms reads. A
build SHALL fail when a shipped schema uses anything else, because the import
rejects the whole schema and keeps the one the instance already had.

#### Scenario: a property uses an inputControl OpenRegister refuses

- **GIVEN** a shipped property declaring `inputControl: textarea`
- **WHEN** the unit suite runs
- **THEN** the shipped-declarations test fails naming the property and the value
- @e2e exclude {build-time guard on shipped JSON, covered by a unit test and the live register import}

#### Scenario: the case form maps a role OpenRegister accepts

- **GIVEN** the case form declaration mapping `hideOnCreate`
- **WHEN** the unit suite runs against the accepted-vocabulary snapshot
- **THEN** the role is accepted and the test pins that the declaration still maps it
- @e2e exclude {build-time guard on shipped JSON, covered by a unit test and the live register import}

### Requirement: The Systeem cards read as the board

The Systeem tab SHALL describe each card in one plain line and label its fields as board DqAdminSettings does. A
field the board does not draw SHALL stay available behind the card's Geavanceerd disclosure, never be removed.

#### Scenario: Zaak-e-mail

- **GIVEN** the Systeem tab
- **THEN** the card reads "Mail aan de gedeelde mailbox komt binnen als zaak of bij een bestaande zaak."
- **AND** its fields are Mailaccount voor intake, Map, Ophalen elke (seconden), Berichten per keer, Zaaktype voor mail die niemand oppakt and "Mail op zaaknummer aan zaken koppelen", the rest under Geavanceerd

### Requirement: A connection row opens its settings card

The integrations tab SHALL list Kadaster (BRK) en WOZ as a connection, switched off while its source is None, and each
connection row SHALL link to its settings card on the same page. The Kadaster card SHALL show only once its row was
followed, saying it was opened from that row.

#### Scenario: DqSettings

- **GIVEN** the integrations tab with the Kadaster source on None
- **THEN** the Kadaster row reads Uit
- **WHEN** the row is followed
- **THEN** "Kadaster (BRK) en WOZ instellen" shows with "Geopend vanuit de rij Kadaster (BRK) en WOZ"

### Requirement: The DSO activity table shows what each activity becomes and when it last arrived

The VTH tab's "Activities from the Omgevingsloket" table SHALL read integriq's DSO activity overview and SHALL show the columns DSO activity, Becomes case type, Variant and Last received. A row integriq marks `unmapped` SHALL read "Not linked yet: %n request(s) waiting" in its case type cell, drawn as an error. A row's note SHALL stay as the activity's second line, and a row that is not active SHALL carry an "Inactive" pill.

#### Scenario: A linked activity and an unlinked one
- GIVEN integriq maps "Kappen van een houtopstand" to Omgevingsvergunning regulier, variant Regulier, last received 5 October, and one request waits with an activity no row maps
- WHEN an administrator opens the VTH tab
- THEN the first row reads Kappen van een houtopstand / Omgevingsvergunning regulier / Regulier / 5 okt
- AND the last row's case type cell reads "Nog niet gekoppeld: 1 aanvraag wacht" in red

### Requirement: A connection row has a menu with what the row offers

Each row of the Integraties tab's connections table that has a settings card (`settingsUrl`) SHALL end with a row actions menu holding "Open settings", a same-tab link to that card. A row without `settingsUrl` SHALL have no menu.

#### Scenario: Kadaster
- GIVEN the Kadaster (BRK) en WOZ connection row with settingsUrl `/settings/admin/dossiq?tab=integrations#section-kadaster`
- WHEN the administrator opens the row's menu and chooses "Instellingen openen"
- THEN the Kadaster settings card opens on this page, in the same tab

### Requirement: An admin field label reads the same after the library translates it

An admin settings field label SHALL show its intended text after CnSettingsFieldsSection translates it. A label whose translation is itself a catalogue key with another translation SHALL be handed over as its key.

#### Scenario: The shared mailbox folder
- GIVEN the Dutch locale
- WHEN the Zaak-e-mail section renders the folder field
- THEN its label reads "Map", not "Kaart"

### Requirement: The fee table names each rule and its calculation

The VTH settings' fee table SHALL show each shillinq fee rule by its name (its type value when it has none), its
regulation and article, and its calculation in words.

#### Scenario: Building costs

- **GIVEN** a rule "Bouwen, per euro bouwkosten", percentage 2.35 of `bouwkosten`, minimum 125, Legesverordening 2026 2.3.1
- **THEN** the row reads "Bouwen, per euro bouwkosten", "Legesverordening 2026, 2.3.1", "2,35 % van de bouwkosten, minimaal € 125,00"

### Requirement: The specialist settings sit on their own tab

The admin page SHALL end its tab strip with "Geavanceerd" (`advanced`), holding the specialist sections listed in the proposal. The System tab SHALL hold Configuratie, Menustructuur, Serviceaccount, Zaak-e-mail, AI-ondersteunde verwerking, Adviseringsbeheer and Zoekindex; the Integrations tab Koppelingen and the Kadaster card. A connection row whose settings card moved SHALL link to that card on the Geavanceerd tab.

#### Scenario: StUF-ZKN from its connection row
- GIVEN the Integraties tab
- WHEN the administrator opens the StUF-ZKN row
- THEN the StUF-ZKN endpoints card opens on the Geavanceerd tab

### Requirement: The decision tables card reads its text as body

The "Decision tables (DMN)" card on the Geavanceerd tab SHALL carry its text as the card's body (15px at 1.5, main
ink, under the title), not as the card description.

#### Scenario: DqAdminAdvanced

- **GIVEN** the Geavanceerd tab in the board look
- **THEN** "Beslistabellen staan in het register decision-tables" reads 15px in the main ink under "Beslistabellen (DMN)"

### Requirement: A ZGW mapping row names its resource

Each row of the ZGW API mapping table SHALL show its resource's name in the reader's language, for every resource the default mappings store; a stored key without a name SHALL show as the key.

#### Scenario: Case type
- GIVEN the mapping stored under `caseType`
- THEN its row reads "Zaaktype"

### Requirement: The advanced tab's rows read as the board

Tenant onboarding SHALL draw its tenant field and Refresh stacked at the content edge; the shipped configuration picker SHALL be a labelled field at most 560px wide with no second intro; a present prerequisite SHALL keep its success badge.

#### Scenario: Tenant-onboarding
- THEN the Tenant label starts at the card's content edge

### Requirement: Integrations shows the newest term definitions

The Integrations tab SHALL show the three newest term definitions, latest validity first, with a link to the full table on the Advanced tab; Ruben, 6 Nov.

#### Scenario: More than three definitions

- **WHEN** an administrator opens Integrations on an instance with more than three term definitions
- **THEN** the card SHALL draw the three newest rows and a link "All term definitions"
- **AND** the link SHALL open the Advanced tab at the full table

### Requirement: The AWB term definitions are one table

The term definitions SHALL be listed as a table with the columns basis, duration, version, counting, closed day, validity and state, and a New version button per row; a case type column SHALL show when any definition names a case type.

#### Scenario: Two definitions
- THEN two table rows read Awb 4:13, 8 weken, v1, Kalenderdagen, Verschuift van een gesloten dag, 2026-01-01 → ∞, Actief

### Requirement: An administrator SHALL set the message and portal texts in the admin settings

The admin settings SHALL offer a texts block where an administrator sets the sender name of
dossiq's messages and the text shown above My cases in the portal. Saving SHALL store both as
app settings, and the next message and the next portal page SHALL use them. The block SHALL say
that the websites allowed to call the portal (CORS) are set in the portal app and in Nextcloud,
and SHALL offer no field for them.

Rows: `11.24` (dossiq matrix).

#### Scenario: An administrator changes the portal text
@e2e exclude The page that shows the text is drawn by portaliq, another app, which dossiq's e2e instance does not run. dossiq's part is that the saved setting reaches the portal contribution: `PortalContributionProviderTest::testTheSavedPortalTextIsShownAboveMyCases` reads `portal_intro_text` into My cases' `intro`, and `PortalCaseDeclarationsTest::testTheCaseListCarriesTheOrganisationsIntro` that an empty one adds nothing.

- **GIVEN** an administrator on the admin settings
- **WHEN** they set "Text above My cases in the portal" to "Hier ziet u uw lopende zaken" and save
- **THEN** a resident opening My cases in the portal reads "Hier ziet u uw lopende zaken" above the list

#### Scenario: An administrator changes the sender of messages
@e2e exclude Sending a message has no screen in dossiq, and the e2e instance has no mailbox to read the sender from. Covered by `TermNoticeDeliveryTest::testADueReminderIsMailedOnceWithTheUnsubscribeLink`, which asserts the sent mail carries the `email_from_name` setting as its sender name.

- **WHEN** an administrator sets "Sender of messages" to "Gemeente Zuiddrecht" and saves
- **THEN** the next message dossiq sends carries "Gemeente Zuiddrecht" as its sender name

#### Scenario: CORS is pointed elsewhere
@e2e tests/e2e/admin-message-and-portal-texts.spec.ts

- **WHEN** an administrator looks for the allowed websites
- **THEN** the block says they are set in the portal app and in Nextcloud, and offers no field

### Requirement: Integrations MUST list the apps dossiq needs and works with

The Integrations tab SHALL list Openregister and Integriq as needed and Filinq, Pipelinq, Portaliq and Humaniq as working alongside, each by its product name, with the app id it was found under (its canonical id when it is not installed) and a Present or Not installed pill.

#### Scenario: An app installed under its former id
@e2e exclude The pill is read from the page's initial state; tests/Unit/Settings/DependencyAppsTest.php covers the lookup.

- **GIVEN** an instance that has integriq installed as `openconnector`
- **WHEN** an administrator opens Integrations
- **THEN** Integriq reads "looked up as openconnector" and Present

### Requirement: Integrations MUST carry the terms, the queue urgency, the search index run and the Woo refusal grounds

After the Kadaster card the tab SHALL show one table of every statutory term (basis, duration, version, counts in, on a closed day, valid, status) with Add definition, Urgency in the queue beside the Search index, and the Woo refusal grounds with Add ground. Saving the urgency SHALL send only the values that changed.

#### Scenario: A search index that never ran
@e2e exclude tests/vitest/settingsBoardBlocks.spec.js asserts the values.

- **GIVEN** OpenRegister reports no maintenance run
- **WHEN** an administrator opens Integrations
- **THEN** Latest run reads Never, Duration "no run yet" and Indexed "nothing yet", never an empty value

#### Scenario: Indexed counts by the schema slugs OpenRegister answers
@e2e exclude tests/vitest/settingsBoardBlocks.spec.js asserts the values.

- **GIVEN** OpenRegister answers a run and `indexed` with `case` 118 and `document` 7, keyed by schema slug
- **WHEN** an administrator opens Integrations
- **THEN** Indexed reads "118 cases, 7 documents", and a slug other than `case` or `document` is not named

#### Scenario: Update now
@e2e exclude Needs OpenRegister's run endpoint.

- **WHEN** an administrator presses Update now
- **THEN** dossiq asks OpenRegister to queue a maintenance run as a background job and says so, or shows OpenRegister's refusal

### Requirement: Advanced MUST show the search index rows and the command that rebuilds

The Advanced tab SHALL show, after the KCC settings, the rows in the tables and in the index when OpenRegister reports them, the last run with its duration, and `occ openregister:tables:search-index rebuild`. When OpenRegister does not answer the card SHALL say what went wrong instead of drawing a table of zeros.

#### Scenario: OpenRegister does not answer
@e2e exclude tests/vitest/settingsBoardBlocks.spec.js covers the rows; the notice is the component's error branch.

- **GIVEN** the search index status request fails
- **THEN** the card reads "OpenRegister does not answer" with the error, and no figures

### Requirement: The admin page keeps the open tab in the address fragment

The admin settings page SHALL keep the open tab in the address fragment (`#<tab id>`), follow the fragment when it changes, and fall back to the last tab opened in this browser when the fragment names no tab. An address that names the tab in the query (`?tab=<id>`, optionally followed by `#section-<x>`) SHALL still open that tab and bring the named section into view.

#### Scenario: A link to a tab
- GIVEN an administrator opening `/settings/admin/dossiq#system`
- THEN the System tab is open
- WHEN they open the Mail tab
- THEN the address reads `#mail`, as a new history entry
- WHEN they go Back
- THEN the address reads `#system` and the System tab is open again

#### Scenario: An old address
- GIVEN an administrator opening `/settings/admin/dossiq?tab=advanced#section-term-definitions-all`
- THEN the address becomes `/settings/admin/dossiq#advanced`, the Advanced tab is open and the term definitions card is scrolled into view

### Requirement: The admin page is one delegated settings panel

dossiq SHALL register one admin settings panel. Its delegation SHALL hand a delegated administrator the configuration keys of the Mail tab's shared mailbox settings.

#### Scenario: Delegating the mailbox
- GIVEN the admin settings panel
- THEN `getAuthorizedAppConfig()` lists `email_mail_account_id` and `email_imap_folder` for dossiq
- AND `appinfo/info.xml` registers no second `<admin>` panel

### Requirement: No admin card promises what it does not do

An admin settings card SHALL NOT show text saying a later delivery will fill it, and SHALL NOT offer only settings that nothing reads.

#### Scenario: Mandate matrix settings
- GIVEN the Geavanceerd tab
- THEN there is no "Mandaatmatrix: systeeminstellingen" card, and no card reads "Dit paneel zal … bevatten"

### Requirement: An administrator edits the text of each resident notice (REQ-NTX-001)

The General tab of the admin settings SHALL show a card with one row per resident notice: the acknowledgement of
receipt, the status change, the reminder for missing information and the decision. Each row SHALL show the notice,
its subject, its text and the channels it goes out through. Editing a row SHALL open an inline editor with the subject,
the text and the keys the text may use, each named in words. Saving SHALL store the instance-wide wording that the next
notice of that kind uses. Restoring SHALL put the standard wording back. A preview SHALL show the text filled in for a
case number the administrator gives. Only an administrator SHALL read or change these texts.

#### Scenario: an administrator changes the status-change text

- **GIVEN** an administrator on the General tab
- **WHEN** they edit the status-change row, change its subject and save
- **THEN** the row shows the new subject
- **AND** the next instance-text status-change notice uses it

#### Scenario: restoring the standard text

- **GIVEN** a notice whose text was changed
- **WHEN** the administrator restores the standard text
- **THEN** the row shows the shipped wording again

#### Scenario: a preview with a case

- **GIVEN** the editor of a row is open
- **WHEN** the administrator previews it with case number 2026-0110
- **THEN** the subject and text show 2026-0110 where `{reference}` stands

#### Scenario: a non-administrator

- **WHEN** a user who is not an administrator asks for the texts
- **THEN** the request is refused

## Non-Functional Requirements

- **Performance**: Case type list MUST load within 1 second for up to 50 case types. Case type detail view (including all linked type definitions) MUST load within 2 seconds.
- **Accessibility**: All form fields MUST have associated labels. Drag-and-drop reordering MUST have a keyboard alternative (e.g., up/down arrow buttons). Error messages MUST be associated with their fields via `aria-describedby`. All content MUST meet WCAG AA standards.
- **Localization**: All labels, error messages, validation messages, and placeholder text MUST support English and Dutch localization via `t()` function.
- **Data integrity**: Deleting a case type or sub-entity MUST use soft-delete or referential integrity checks. The system MUST prevent orphaning active cases.
- **Responsiveness**: The admin settings page MUST be usable on desktop viewports (minimum 1024px width). Mobile responsiveness is not required for admin settings.

### Current Implementation Status

**Implemented:**
- Admin panel registration via `OCA\Dossiq\Settings\AdminSettings` (`lib/Settings/AdminSettings.php`) and `OCA\Dossiq\Sections\SettingsSection` (`lib/Sections/SettingsSection.php`) -- registers the "Dossiq" section in Nextcloud admin settings with icon support.
- Admin settings Vue root component (`src/views/settings/AdminRoot.vue`) renders the full admin page with two sections: Case Type Management and ZGW API Mapping.
- Case type list view (`src/views/settings/CaseTypeList.vue`) using `CnIndexPage` -- displays title, isDraft badge (Draft/Published), processing deadline, validity period. Supports set-as-default (star icon, published-only) and delete actions.
- Case type detail/edit view (`src/views/settings/CaseTypeDetail.vue`) with tabbed interface: General and Statuses tabs are implemented. Publish/unpublish buttons with validation errors. Save button in header.
- General tab (`src/views/settings/tabs/GeneralTab.vue`) with fields: title, description, purpose, trigger, subject, processing deadline, service target, extension allowed/period, suspension allowed, origin, confidentiality, publication required/text, valid from/until, draft/published status.
- Statuses tab (`src/views/settings/tabs/StatusesTab.vue`) with ordered list, drag-and-drop reorder, inline editing, add/delete, isFinal checkbox, notifyInitiator toggle with notification text field.
- Case type CRUD via OpenRegister object store (`src/store/modules/object.js` using `createObjectStore` from `@conduction/nextcloud-vue`).
- Settings controller (`lib/Controller/SettingsController.php`) with index/create/load endpoints.
- Register configuration auto-import from `dossiq_register.json` (`lib/Service/SettingsService.php::loadConfiguration`).
- Case type admin orchestrator component (`src/views/settings/CaseTypeAdmin.vue`) managing list/detail view switching.
- Duration formatting helpers (`src/utils/durationHelpers.js`).
- Case type validation utilities (`src/utils/caseTypeValidation.js`).
- ZGW API mapping settings (`src/views/settings/ZgwMappingSettings.vue`).

**Not yet implemented:**
- Results tab (V1) -- result type CRUD with archival rules.
- Roles tab (V1) -- role type CRUD with generic role mapping.
- Properties tab (V1) -- property definition CRUD with required-at-status linking.
- Documents tab (V1) -- document type CRUD with direction and required-at-status.
- Decisions tab (V1) -- decision type CRUD with publication rules.
- Publish validation: checking for at least one status type and validFrom date before publishing (partial -- UI has publish errors display but completeness checks may not cover all scenarios).
- Delete case type blocking when active cases exist (no backend enforcement found).
- Concurrent editing conflict detection.
- Keyboard alternative for drag-and-drop reorder.

### Standards & References

- **ZGW Catalogi API (VNG)**: The case type data model maps directly to ZaakType, StatusType, ResultaatType, RolType, EigenschapType, InformatieObjectType, BesluitType from the ZGW Catalogi API specification (VNG-Realisatie/catalogi-api).
- **CMMN 1.1**: Case type modeled after CaseDefinition concept; status types correspond to CMMN Milestone sequences.
- **Schema.org**: Properties use `schema:name`, `schema:description`, `schema:identifier` mappings.
- **ISO 8601**: Duration format for processing deadlines, extension periods, retention periods.
- **WCAG AA**: Spec requires accessible form labels, keyboard alternatives for drag-and-drop, `aria-describedby` for error messages.
- **GEMMA**: Dutch municipal architecture standards for zaakgericht werken.
- **Archiefwet**: Dutch archival law governing retention and destruction of government records. Result type archival rules directly implement selectielijst concepts.
- **Wet open overheid (WOO)**: Decision type publication requirements align with WOO transparency obligations.
- **Competitive reference**: Dimpact ZAC (per-zaaktype parameters, inrichtingscheck), xxllnc Zaken (case type versioning), Flowable (CMMN modeler), ArkCase (pipeline handlers per case type).

### Specificity Assessment

This spec is highly specific and implementation-ready. Requirements are well-structured with concrete scenarios, data tables, and validation rules.

**Strengths:** Detailed Gherkin scenarios covering happy paths and error cases. Clear feature tier separation (MVP vs V1). Explicit field definitions with types. Decisions tab added based on data model.

**Missing/Ambiguous:**
- No API endpoint definitions (REST paths, request/response schemas) -- relies on OpenRegister generic CRUD.
- Publish validation logic not fully specified at the backend level (controller vs service layer responsibility).
- Archival rules for result types reference `retentionDateSource` options but do not define their semantics in detail.
- No specification of how V1 tabs become available (feature flag, config, or automatic based on version).

**Open questions:**
1. Should the admin settings enforce backend validation (server-side) or is frontend validation sufficient for MVP?
2. How should the system handle case type versioning -- can a published case type be edited, or must it be unpublished first?
3. Should delete of status types cascade to status records on existing cases?

### Requirement: An administrator keeps the advisory bodies on the Advanced tab

The Advanced tab of dossiq's admin settings SHALL carry the card 'Advisory bodies' between 'Mandate matrix:
administration' and 'Archiving', as board DqAdminAdvanced draws it. The card SHALL list every `advisoryBody` object of
the dossiq register, active or not, five at a time, with Name, Kind, Contact group, E-mail address and Specialisations,
an empty cell read as a dash, and SHALL say under the table how many of how many it shows. A search on name or
specialisation SHALL put the bodies whose specialisation matches first, then those whose name matches, and SHALL leave
no body out. 'Add advisory body' and 'Edit' SHALL open one form that saves the object in OpenRegister; a body without a
name, or with an e-mail address that is not one, SHALL NOT be saved, and a refusal from OpenRegister SHALL be shown in
the form.

#### Scenario: A search on a specialisation brings its bodies up

- **GIVEN** 15 advisory bodies, three of which carry the specialisation 'brandveiligheid'
- **WHEN** the administrator searches 'brand'
- **THEN** those three are the first rows, and the card says the three are on top and all 15 stay to choose

#### Scenario: An administrator adds an outside body

- **GIVEN** the Advanced tab
- **WHEN** the administrator chooses 'Add advisory body', names it, leaves the kind on external organisation, gives an
  e-mail address and the specialisations 'milieu, bodem', and saves
- **THEN** an `advisoryBody` object is created with type `external`, the address and the specialisations `milieu` and
  `bodem`, and the card lists it

#### Scenario: A body without a name is not saved

- **WHEN** the form's name is empty
- **THEN** Save is not available and the form says the body needs a name

### Requirement: An administrator exports the filtered audit log (REQ-CRS-09)

An administrator SHALL be able to export the audit log as a file, holding the rows the current filters show. The export SHALL be refused to a user who may not read the audit log.

Rows: `10.5` (dossiq matrix).

#### Scenario: An export holds the filtered rows
@e2e exclude provided by OpenRegister's audit trail export, not a dossiq screen; verified live 2 Dec 2026 (tasks.md 1.2): filtered by user and dates, 403 for a non-administrator
- **GIVEN** an audit log filtered to one user and one week
- **WHEN** an administrator exports it
- **THEN** the file holds only that user's entries of that week

### Requirement: An administrator creates and edits an object type (REQ-CRS-12)

An administrator SHALL be able to create a new object type and change the properties of an existing one. A new object type SHALL be offered when a handler links an object to a case.

Rows: `11.17` (dossiq matrix).

#### Scenario: A new object type is offered on the case
@e2e tests/e2e/case-objects.spec.ts
- **GIVEN** an administrator who creates the object type "Tree"
- **WHEN** a handler links an object to a case
- **THEN** Tree is offered as the object type

### Requirement: An administrator edits the text of each notification (REQ-CRS-13)

The admin settings SHALL let an administrator change the text of each notification dossiq sends. Saving SHALL store the text, and the next notification of that kind SHALL carry it.

Rows: `11.24` (dossiq matrix).

#### Scenario: A changed assignment notice
@e2e exclude a notification has no stable browser surface on the e2e instance (it needs the notifications app and a second session); covered by tests/Unit/Notification/NotifierCustomTextTest.php and tests/vitest/notificationTextFields.spec.js
- **GIVEN** an administrator who changes the text of the case assigned notification
- **WHEN** a case is assigned to a handler
- **THEN** the handler's notification reads the new text

### Requirement: An administrator manages departments and assigns users to roles in the app (REQ-CRS-22)

The admin settings SHALL let an administrator create and edit departments and assign a Nextcloud user to a role within a department. An assignment SHALL take effect on that user's next request.

Rows: `11.19` (dossiq matrix).

#### Scenario: A user joins a department role
@e2e exclude adds a user to a role group, which changes rights the other suites rely on; the screens are src/manifest.d/68-departments.json with RoleTreeManager.vue and RoleAssignmentsTable.vue, the grants by role in tests/Unit/Service/CaseType/CaseTypeRightsByRoleTest.php
- **GIVEN** a department "Vergunningen" and the user bea
- **WHEN** an administrator assigns bea the role handler in Vergunningen
- **THEN** bea is listed under that role
