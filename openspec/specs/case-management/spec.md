---
status: done
retrofit_extensions:
  - REQ-101
  - REQ-102
  - REQ-103
  - REQ-104
  - REQ-105
---

# Case Management Specification

## Purpose

Case management is the core capability of Dossiq. A case represents a coherent body of work with a defined lifecycle, initiation, and result. Cases are governed by configurable **case types** that control behavior: allowed statuses, required fields, processing deadlines, retention rules, and more. Cases follow CMMN 1.1 concepts (CasePlanModel) and are semantically typed as `schema:Project`.

**Standards**: CMMN 1.1 (CasePlanModel), Schema.org (`Project`), ZGW (`Zaak`), OIO Sag og Dokument (Denmark)
**Feature tier**: MVP (core case CRUD, list, detail, status, deadline), V1 (sub-cases, confidentiality, result types, document checklist, suspension)

## Consolidated Lifecycle (dossiq-adopt-or-abstractions)

Dossiq case lifecycle is expressed as an OR `x-openregister-lifecycle`
annotation on the case schema. **This spec is the canonical home;
previously sibling specs (`parafering-actions`, `parafering-audit-trail`,
`parafeerroute-engine`, `voorstel-management`) are retired and their
requirements live here.**

### OR Capabilities Consumed

Per ADR-022 and the `dossiq-adopt-or-abstractions` change, this spec
consumes:

- `object-lifecycle` — six lifecycle states (`concept`,
  `in_parafering`, `teruggestuurd`, `geparafeerd`, `aangeboden`,
  `besloten`) with guarded transitions, role-based authorization
  (ADR-023), and `requires` guards encoding skip-step / ad-hoc-step
  rules previously in `parafeerroute-engine`.
- `audit-trail-immutable` — replaces custom parafeeractie versioning
  from `parafering-audit-trail`; transition events capture `actorType`,
  `onBehalfOf`, `comment`, transition action, from/to state, timestamp.
- `notificatie-engine` — three per-transition notifications previously
  in `ParaferingNotificationService.php` are declared via
  `x-openregister-notifications` annotations on the case schema.
- `register-i18n` — state and transition labels, notification subjects
  and bodies flow through OR's i18n source of truth (ADR-025);
  Dutch + English minimum per `feedback_i18n-requirement.md`.
- `aggregations-backend-native` — count-by-status queries for
  parafering / case dashboards via `x-openregister-aggregations`.
- `register-resolver-service` (forthcoming) — replaces direct
  `IAppConfig::getValueString(APP_ID, 'foo_register', '')` lookups
  with `RegisterResolver::resolve('case')`. See ADR-022.

### Lifecycle States

| Lifecycle state | STATUS_* constant | i18n key |
|-----------------|-------------------|----------|
| `concept` | `STATUS_CONCEPT` | `case.status.concept` |
| `in_parafering` | `STATUS_IN_PARAFERING` | `case.status.in_parafering` |
| `teruggestuurd` | `STATUS_TERUGGESTUURD` | `case.status.teruggestuurd` |
| `geparafeerd` | `STATUS_GEPARAFEERD` | `case.status.geparafeerd` |
| `aangeboden` | `STATUS_AANGEBODEN` | `case.status.aangeboden` |
| `besloten` | `STATUS_BESLOTEN` | `case.status.besloten` |

### Migration Map (retired specs → consolidated home)

| Retired spec | New home in this spec |
|--------------|------------------------|
| `parafering-actions/spec.md` | Lifecycle transitions with `roles` array (advies, parafering, accordering). |
| `parafering-audit-trail/spec.md` | OR `audit-trail-immutable` capability; delegation captured as audit context. |
| `parafeerroute-engine/spec.md` | Lifecycle transitions with `requires` guards (skip-step / ad-hoc-step semantics). |
| `voorstel-management/spec.md` | Voorstel entity is the case itself across the `concept`..`besloten` lifecycle; create-flow → REQ-CM-01, status lifecycle → REQ-CM-14, detail view → REQ-CM-06, multi-voorstel-per-case → REQ-CM-18 (deelzaak). |

### ZGW Notificaties API boundary preserved

`lib/Service/NotificatieService.php` remains **app-local**. It dispatches
messages to the VNG ZGW Notificaties API per Dutch government protocol
and is NOT subsumed by OR's `AnnotationNotificationDispatcher`.
Lifecycle notifications to NC users flow through schema annotations;
ZGW protocol notifications flow through `NotificatieService`.

### Manifest (ADR-024)

Dossiq declares itself **Tier 2** (ramps to 3 once full lifecycle
adoption code change lands) with
`dependencies: ["openregister", "openconnector"]`. See follow-up code
change `dossiq-implement-or-lifecycle`.

### Follow-up code changes

This spec consolidation is spec-only. The corresponding implementation
refactor is tracked separately and will:

1. Replace `ParaferingService.php:43-353` guarded transitions with calls
   to OR's lifecycle engine.
2. Delete `ParaferingNotificationService.php` (subsumed by
   `AnnotationNotificationDispatcher`).
3. Move `ShareMaintenanceJob::REMINDER_DAYS`,
   `MetricsController::CACHE_TTL_*` to admin-config; move
   `CaseEmailService::setSubject()` PHP-built copy to schema-declared
   notification copy.
4. Fix the `ZgwDocumentService::getUserFolder('admin')` fallback to
   throw on missing user rather than silently fall back to admin.

## Data Model

### Case Entity

| Property | Type | CMMN/Schema.org | ZGW Mapping | Required |
|----------|------|----------------|-------------|----------|
| `title` | string | `schema:name` | `omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `identifier` | string | `schema:identifier` | `identificatie` | Auto |
| `caseType` | reference | CMMN CaseDefinition | `zaaktype` | Yes |
| `status` | reference | CMMN PlanItem lifecycle | `status` | Yes |
| `result` | reference | CMMN case outcome | `resultaat` | No |
| `startDate` | date | `schema:startDate` | `startdatum` | Yes |
| `endDate` | date | `schema:endDate` | `einddatum` | No |
| `plannedEndDate` | date | -- | `einddatumGepland` | No |
| `deadline` | date | -- | `uiterlijkeEinddatumAfdoening` | Auto (from caseType) |
| `confidentiality` | enum | -- | `vertrouwelijkheidaanduiding` | No (default from caseType) |
| `assignee` | string | CMMN HumanTask.assignee | -- | No |
| `priority` | enum | `schema:priority` | -- | No |
| `parentCase` | reference | CMMN CaseTask | `hoofdzaak` | No |
| `relatedCases` | array | -- | `relevanteAndereZaken` | No |
| `geometry` | GeoJSON | `schema:geo` | `zaakgeometrie` | No |

### Case Type Behavioral Controls on Cases

- `deadline` is auto-calculated: `startDate` + `caseType.processingDeadline`
- `confidentiality` defaults from `caseType.confidentiality`
- `status` MUST reference a status type linked to the case's case type
- Only role types linked to the case type are allowed for participant assignment
- Property definitions linked to the case type MUST be satisfied before reaching required statuses
- Document types linked to the case type define which documents are expected at each status

### Confidentiality Levels

| Level | ZGW Dutch | Description |
|-------|-----------|-------------|
| `public` | openbaar | Publicly accessible |
| `restricted` | beperkt_openbaar | Restricted public access |
| `internal` | intern | Internal use only |
| `case_sensitive` | zaakvertrouwelijk | Case-confidential |
| `confidential` | vertrouwelijk | Confidential |
| `highly_confidential` | confidentieel | Highly confidential |
| `secret` | geheim | Secret |
| `top_secret` | zeer_geheim | Top secret |

## Requirements

---

### REQ-CM-01: Case Creation

The system MUST support creating new cases. Each case MUST be linked to a published, valid case type. The case type controls initial defaults and behavioral constraints. When creating a sub-case, the `parentCase` field MUST be set and the case type MUST be restricted to the parent case type's `subCaseTypes`.

**Feature tier**: MVP (base), V1 (sub-case creation)

#### Scenario CM-01a: Create a case with case type selection

- GIVEN a user with case management access
- AND a published case type "Omgevingsvergunning" with `processingDeadline = "P56D"`, `confidentiality = "internal"`, and status types ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the user opens the "New Case" form and selects case type "Omgevingsvergunning"
- AND enters title "Bouwvergunning Keizersgracht 100"
- AND submits the form
- THEN the system MUST create an OpenRegister object in the `dossiq` register with the `case` schema
- AND the `identifier` MUST be auto-generated (format: `YYYY-NNN`, e.g., "2026-042")
- AND the `startDate` MUST default to the current date
- AND the `deadline` MUST be auto-calculated as `startDate + P56D` (e.g., 2026-01-15 + 56 days = 2026-03-12)
- AND the `confidentiality` MUST default to "internal" (inherited from case type)
- AND the `status` MUST be set to "Ontvangen" (the first status type by `order`)
- AND a unique `identifier` MUST be auto-generated

#### Scenario CM-01b: Case type is required at creation

- GIVEN a user opening the "New Case" form
- WHEN the user attempts to submit without selecting a case type
- THEN the system MUST reject the submission
- AND the system MUST display a validation error: "Case type is required"

#### Scenario CM-01c: Title is required at creation

- GIVEN a user opening the "New Case" form with case type "Klacht behandeling" selected
- WHEN the user attempts to submit without entering a title
- THEN the system MUST reject the submission
- AND the system MUST display a validation error: "Title is required"

#### Scenario CM-01d: Cannot create case with draft case type

- GIVEN a case type "Bezwaarschrift" with `isDraft = true`
- WHEN a user attempts to create a case of type "Bezwaarschrift"
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with a draft case type. The case type must be published first."

#### Scenario CM-01e: Cannot create case with expired case type

- GIVEN a case type "Bouwvergunning Oud" with `validUntil = "2025-12-31"`
- AND today is "2026-02-25"
- WHEN a user attempts to create a case of this type
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with an expired case type. The case type was valid until 2025-12-31."

#### Scenario CM-01f: Cannot create case with case type not yet valid

- GIVEN a case type "Nieuwe Subsidie" with `validFrom = "2027-01-01"`
- AND today is "2026-02-25"
- WHEN a user attempts to create a case of this type
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with a case type that is not yet valid. The case type is valid from 2027-01-01."

#### Scenario CM-01g: Default case type pre-selected

- GIVEN a case type "Omgevingsvergunning" is marked as the default case type in admin settings
- WHEN a user opens the "New Case" form
- THEN the case type dropdown MUST pre-select "Omgevingsvergunning"
- AND the user MAY change the selection to another published, valid case type

#### Scenario CM-01h: Create sub-case with parentCase context

- GIVEN a user viewing case "Omgevingsvergunning Keizersgracht 100" (UUID: `abc-123`)
- AND the case type "Omgevingsvergunning" has `subCaseTypes` containing "Bouwvergunning"
- WHEN the user clicks "Create Sub-case" and selects case type "Bouwvergunning"
- AND enters title "Bouwtoets Keizersgracht 100"
- AND submits the form
- THEN the system MUST create a case with `parentCase = "abc-123"`
- AND all other case creation rules (identifier, startDate, deadline, status) MUST apply normally

---

### REQ-CM-02: Case Update

The system MUST support updating case properties. Changes MUST be recorded in the audit trail.

**Feature tier**: MVP

#### Scenario CM-02a: Update case description

- GIVEN an existing case "Bouwvergunning Keizersgracht 100" with identifier "2026-042"
- WHEN the user updates the description to "Verbouwing woonhuis, 3 bouwlagen, 180 m2"
- THEN the system MUST update the OpenRegister object
- AND the audit trail MUST record: user, timestamp, field changed, old value, new value

#### Scenario CM-02b: Update case priority

- GIVEN an existing case with priority "normal"
- WHEN the handler changes the priority to "high"
- THEN the system MUST update the `priority` field
- AND the audit trail MUST record the change

#### Scenario CM-02c: Reassign case handler

- GIVEN a case assigned to "Jan de Vries"
- WHEN an authorized user reassigns the case to "Maria van den Berg"
- THEN the `assignee` field MUST be updated to "Maria van den Berg"
- AND the audit trail MUST record: "Handler changed from Jan de Vries to Maria van den Berg"

---

### REQ-CM-03: Case Deletion

The system MUST support deleting cases. Deletion SHOULD be restricted to cases without a final status.

**Feature tier**: MVP

#### Scenario CM-03a: Delete a case in initial status

- GIVEN a case "Testmelding" with status "Ontvangen" and no linked tasks, decisions, or sub-cases
- WHEN an authorized user deletes the case
- THEN the system MUST remove the OpenRegister object
- AND the system MUST display a confirmation dialog before deletion

#### Scenario CM-03b: Warn before deleting case with linked objects

- GIVEN a case with 3 linked tasks and 1 linked decision
- WHEN an authorized user attempts to delete the case
- THEN the system MUST display a warning: "This case has 3 tasks and 1 decision. Deleting the case will also remove these linked objects."
- AND the user MUST confirm before proceeding

---

### REQ-CM-04: Case List View

The system MUST provide a list view of all cases with search, sort, filter, and pagination capabilities. Cases with sub-cases MUST display a sub-case count indicator. See wireframe 3.2 (Case List View) in DESIGN-REFERENCES.md.

**Feature tier**: MVP (base), V1 (sub-case count)

#### Scenario CM-04a: Default case list

- GIVEN 24 open cases in the system
- WHEN the user navigates to the Cases page
- THEN the system MUST display a table with columns: ID, Title, Type, Status, Deadline, Handler
- AND the list MUST be paginated at 20 items per page by default
- AND overdue cases MUST be visually highlighted (red indicator)

#### Scenario CM-04b: Filter by case type

- GIVEN cases of types "Omgevingsvergunning" (10), "Subsidieaanvraag" (7), "Klacht" (4), "Melding" (3)
- WHEN the user selects filter "Type: Omgevingsvergunning"
- THEN only the 10 cases of type "Omgevingsvergunning" MUST be shown

#### Scenario CM-04c: Filter by status

- GIVEN cases in statuses "Ontvangen" (8), "In behandeling" (6), "Besluitvorming" (5), "Afgehandeld" (5)
- WHEN the user selects filter "Status: In behandeling"
- THEN only the 6 cases with status "In behandeling" MUST be shown

#### Scenario CM-04d: Filter by handler

- GIVEN cases assigned to "Jan de Vries" (8), "Maria van den Berg" (6), unassigned (10)
- WHEN the user selects filter "Handler: Jan de Vries"
- THEN only Jan's 8 cases MUST be shown

#### Scenario CM-04e: Filter by priority

- GIVEN cases with priorities "high" (4), "normal" (16), "low" (4)
- WHEN the user selects filter "Priority: high"
- THEN only the 4 high-priority cases MUST be shown

#### Scenario CM-04f: Filter overdue cases

- GIVEN 3 cases past their deadline
- WHEN the user selects filter "Overdue: Yes"
- THEN only the 3 overdue cases MUST be shown

#### Scenario CM-04g: Search cases by keyword

- GIVEN cases with titles "Bouwvergunning Keizersgracht 100", "Bouwvergunning Prinsengracht 50", "Subsidie innovatie"
- WHEN the user searches for "Keizersgracht"
- THEN only "Bouwvergunning Keizersgracht 100" MUST be shown
- AND search MUST match against `title` and `description` fields

#### Scenario CM-04h: Sort by deadline ascending

- GIVEN multiple cases with different deadlines
- WHEN the user sorts by "Deadline" ascending
- THEN cases MUST be ordered with the nearest deadline first

#### Scenario CM-04i: Paginate case list

- GIVEN 24 cases matching the current filters
- AND page size is 20
- WHEN the user views the case list
- THEN page 1 MUST show cases 1-20
- AND the system MUST display "Showing 20 of 24 cases -- Page 1 of 2"
- AND a "Next" button MUST navigate to page 2 (cases 21-24)

#### Scenario CM-04j: Case list shows sub-case count badge

- GIVEN the case list contains case "Omgevingsvergunning Keizersgracht 100" with 3 sub-cases
- WHEN the user views the case list
- THEN the case row MUST display a sub-case count badge showing "3 sub-cases"
- AND cases with zero sub-cases MUST NOT display a sub-case badge

---

### REQ-CM-05: Quick Status Change from List

The system MUST support changing a case's status directly from the case list view without opening the detail page. See wireframe 3.2 in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CM-05a: Quick status change via dropdown

- GIVEN a case "Bouwvergunning Keizersgracht 100" with status "Ontvangen" in the case list
- AND the case type defines statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the user clicks the status cell/dropdown for this case
- THEN a dropdown MUST appear showing only the statuses defined by the case type
- AND the current status MUST be visually indicated (e.g., checked or highlighted)

#### Scenario CM-05b: Quick status change succeeds

- GIVEN the status dropdown is open for case "2026-042"
- WHEN the user selects "In behandeling"
- THEN the case status MUST be updated to "In behandeling"
- AND the list row MUST update without a full page reload
- AND the audit trail MUST record the status change

#### Scenario CM-05c: Quick status change blocked by missing properties

- GIVEN a case type "Omgevingsvergunning" with property "Kadastraal nummer" required at status "In behandeling"
- AND the case has not filled "Kadastraal nummer"
- WHEN the user attempts a quick status change to "In behandeling"
- THEN the system MUST reject the change
- AND display a message: "Cannot advance to 'In behandeling': required property 'Kadastraal nummer' is missing. Open the case to complete the required fields."

---

### REQ-CM-06: Case Detail View

The system MUST provide a comprehensive detail view for each case. See wireframe 3.3 (Case Detail View) in DESIGN-REFERENCES.md. The detail view MUST include: status timeline, case info panel, deadline and timing panel, participants panel, custom properties panel, required documents checklist, tasks section, decisions section, activity timeline, and sub-cases section. For parent cases, it MUST also show a sub-cases section with progress roll-up. For sub-cases, it MUST show a breadcrumb link to the parent case.

**Feature tier**: MVP (base), V1 (sub-cases section, breadcrumb)

#### Scenario CM-06a: Case info panel

- GIVEN a case "Bouwvergunning Keizersgracht 100" of type "Omgevingsvergunning"
- WHEN the user navigates to the case detail view
- THEN the case info panel MUST display: title, type, priority, confidentiality level, identifier, and creation date
- AND a "Change Status" dropdown MUST be available

#### Scenario CM-06b: Deadline and timing panel

- GIVEN a case with `startDate = "2026-01-15"`, `deadline = "2026-03-12"`, `processingDeadline = "P56D"` (from case type)
- AND today is "2026-02-25" (15 days remaining)
- WHEN the user views the case detail
- THEN the deadline panel MUST display: "Started: Jan 15, 2026", "Deadline: Mar 12, 2026"
- AND the system MUST display "15 days remaining"
- AND the processing deadline MUST show "56 days"
- AND the days elapsed MUST show "41"

#### Scenario CM-06c: Deadline countdown -- overdue

- GIVEN a case with `deadline = "2026-02-20"`
- AND today is "2026-02-25"
- THEN the system MUST display "5 DAYS OVERDUE" with a red visual indicator
- AND the deadline text MUST be styled in red/error state

#### Scenario CM-06d: Deadline countdown -- on track

- GIVEN a case with `deadline = "2026-03-15"`
- AND today is "2026-02-25"
- THEN the system MUST display "18 days remaining" with a neutral/green indicator

#### Scenario CM-06e: Extension button visibility

- GIVEN a case type with `extensionAllowed = true` and `extensionPeriod = "P28D"`
- WHEN the user views the deadline panel
- THEN an "Extend" button MUST be visible
- AND the panel MUST show "Extension: allowed (+28 days)"
- AND the panel reads both from the case, which carries its case type's `extensionAllowed` and `extensionPeriod` from every save (a complaint keeps its own Deferral row instead)

#### Scenario CM-06f: Extension button hidden when not allowed

- GIVEN a case type with `extensionAllowed = false`
- WHEN the user views the deadline panel
- THEN no "Extend" button MUST be displayed
- AND the panel MUST show "Extension: not allowed"

#### Scenario CM-06g: Case detail shows sub-cases section

- GIVEN a case "Omgevingsvergunning Keizersgracht 100" with 3 sub-cases
- AND the case type has `subCaseTypes` configured
- WHEN the user opens the case detail
- THEN the case detail MUST include a "Sub-cases" section after the existing sections
- AND the section MUST list sub-cases with title, status, assignee, and deadline columns
- AND the section header MUST display a roll-up indicator (e.g., "Sub-cases (2/3 completed)")

#### Scenario CM-06h: Sub-case detail shows parent breadcrumb

- GIVEN sub-case "Bouwtoets Keizersgracht 100" with `parentCase` pointing to "Omgevingsvergunning Keizersgracht 100"
- WHEN the user opens the sub-case detail
- THEN a breadcrumb MUST be displayed above the case title linking to the parent case
- AND top-level cases (null `parentCase`) MUST NOT display a breadcrumb

---

### REQ-CM-07: Status Timeline Visualization

The case detail view MUST display a visual status timeline showing all statuses defined by the case type. Passed statuses are filled, the current status is highlighted, and future statuses are greyed out. See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CM-07a: Status timeline with current status

- GIVEN a case of type "Omgevingsvergunning" with ordered statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- AND the case is currently at "In behandeling"
- WHEN the user views the case detail
- THEN the status timeline MUST display 4 dots/nodes in order
- AND "Ontvangen" MUST appear as passed (filled dot with date)
- AND "In behandeling" MUST appear as current (highlighted/active dot)
- AND "Besluitvorming" and "Afgehandeld" MUST appear as future (greyed dots)

#### Scenario CM-07b: Status timeline with dates

- GIVEN a case that transitioned from "Ontvangen" (Jan 15) to "In behandeling" (Feb 1)
- WHEN the user views the status timeline
- THEN the date "Jan 15" MUST appear beneath the "Ontvangen" node
- AND the date "Feb 1" MUST appear beneath the "In behandeling" node
- AND future statuses MUST NOT show dates

#### Scenario CM-07c: Status timeline at final status

- GIVEN a case at status "Afgehandeld" (which has `isFinal = true`)
- WHEN the user views the status timeline
- THEN all dots MUST appear as passed/completed (filled)
- AND the timeline MUST visually indicate the case is complete

---

### REQ-CM-08: Participants Panel

The case detail view MUST display assigned participants with their roles. See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: MVP (handler assignment), V1 (full role types)

#### Scenario CM-08a: Display participants

- GIVEN a case with roles: Handler = "Jan de Vries", Initiator = "Petra Jansen (Acme Corp)", Advisor = "Dr. K. Bakker"
- WHEN the user views the participants panel (the Parties tab, board DqCaseParties)
- THEN each participant MUST be shown with their role label and name (the role codes `behandelaar`, `initiator` and `adviseur` read "Handler", "Initiator" and "Advisor", never the bare code)
- AND the handler MUST be shown in the Seats card beside the team, where a handler with the right changes it in place (that is the reassign; the list's bulk "Other case handler" reassigns many at once)
- AND an "Add party" button MUST be displayed

Amended 10 Dec 2026 to the board and the shipped Parties tab (dossiq-a5): the board draws the handler as a seat beside the team, not as a participant row with its own "Reassign" button, and names the button "Partij toevoegen".

#### Scenario CM-08b: Add participant with role type restriction (V1)

- GIVEN a case of type "Omgevingsvergunning" with allowed role types ["Aanvrager", "Behandelaar", "Technisch adviseur", "Beslisser"]
- WHEN the user clicks "Add Participant"
- THEN the role selection MUST only show roles defined by the case type
- AND the user MUST NOT be able to assign a role type not in the case type's list

---

### REQ-CM-09: Custom Properties Panel

The case detail view MUST display custom properties defined by the case type. See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CM-09a: Display custom properties

- GIVEN a case of type "Omgevingsvergunning" with property definitions ["Kadastraal nummer" (text), "Bouwkosten" (number), "Oppervlakte" (number), "Bouwlagen" (number)]
- AND the case has values: Kadastraal nummer = "AMS04-A-1234", Bouwkosten = 250000, Oppervlakte = 180, Bouwlagen = 3
- WHEN the user views the custom properties panel
- THEN all 4 properties MUST be displayed with their values
- AND an "Edit Properties" button MUST be available

#### Scenario CM-09b: Empty custom properties

- GIVEN a case of type "Omgevingsvergunning" with 4 property definitions
- AND no property values have been filled
- WHEN the user views the custom properties panel
- THEN all 4 properties MUST be displayed with empty/placeholder values
- AND the panel SHOULD indicate "0 of 4 properties filled"

---

### REQ-CM-10: Required Documents Checklist

The case detail view MUST display a checklist of required documents defined by the case type, showing which are present and which are missing. See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: V1

#### Scenario CM-10a: Document checklist with mixed completion

- GIVEN a case of type "Omgevingsvergunning" with required document types:
  - "Bouwtekening" (incoming, required at "In behandeling")
  - "Constructieberekening" (incoming, required at "In behandeling")
  - "Situatietekening" (incoming, required at "In behandeling")
  - "Welstandsadvies" (internal, required at "Besluitvorming")
  - "Vergunningsbesluit" (outgoing, required at "Afgehandeld")
- AND files uploaded: Bouwtekening (Jan 16), Constructieberekening (Jan 20), Situatietekening (Jan 22)
- WHEN the user views the documents panel
- THEN the header MUST show "3/5 complete"
- AND Bouwtekening, Constructieberekening, Situatietekening MUST show a checkmark with upload date
- AND Welstandsadvies MUST show a missing indicator with "required at: Besluitvorming"
- AND Vergunningsbesluit MUST show a missing indicator with "required at: Afgehandeld"

#### Scenario CM-10b: All documents present

- GIVEN a case where all 5 required documents have been uploaded
- WHEN the user views the documents panel
- THEN the header MUST show "5/5 complete"
- AND all items MUST show a checkmark

#### Scenario CM-10c: No required documents defined

- GIVEN a case type "Melding" with no document types defined
- WHEN the user views the case detail
- THEN the documents panel SHOULD either be hidden or show "No required documents for this case type"

---

### REQ-CM-11: Tasks Section

The case detail view MUST display tasks linked to the case. See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CM-11a: Display tasks with completion count

- GIVEN a case with 5 tasks: 2 completed, 1 active, 2 available
- WHEN the user views the tasks section
- THEN the header MUST show "TASKS 3/5" (or similar completion indicator)
- AND each task MUST show: title, status icon, due date (if set), assignee (if set)
- AND completed tasks MUST show a checkmark
- AND the active task MUST be visually distinct (e.g., spinner icon)
- AND an "Add Task" button MUST be available

#### Scenario CM-11b: No tasks

- GIVEN a case with no linked tasks
- WHEN the user views the tasks section
- THEN the section MUST show "No tasks" or an empty state
- AND the "Add Task" button MUST still be available

---

### REQ-CM-12: Decisions Section

The case detail view MUST display decisions linked to the case.

**Feature tier**: V1

#### Scenario CM-12a: Display decisions

- GIVEN a case with 1 decision: "Vergunning verleend" decided on Feb 20 by "Jan de Vries"
- WHEN the user views the decisions section
- THEN the decision MUST show: title, decided date, decided by
- AND the section MUST NOT offer its own "Add Decision" button: a decision is taken from the case's lifecycle step (the lifecycle menu's decision dialog, Ruben's decision #5390/#5373 of 8 Dec 2026), so the list only shows what that step recorded

#### Scenario CM-12b: No decisions

- GIVEN a case with no decisions
- WHEN the user views the decisions section
- THEN the section MUST show "(no decisions yet)"
- AND the way to record one is the lifecycle menu's decision dialog, not a button in this section

---

### REQ-CM-13: Activity Timeline

The case detail view MUST display an activity timeline showing all events related to the case in chronological order (newest first). See wireframe 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CM-13a: Activity timeline entries

- GIVEN a case "2026-042" with the following events:
  - Feb 25: Task "Review docs" assigned to Jan de Vries
  - Feb 20: Deadline passed (case is now overdue)
  - Feb 1: Status changed to "In behandeling" by Jan de Vries
  - Jan 22: Document "Situatietekening" uploaded by Petra Jansen
  - Jan 15: Case created
- WHEN the user views the activity timeline
- THEN all events MUST be displayed in reverse chronological order
- AND each entry MUST show: date, event description, actor (if applicable)
- AND deadline-passed events MUST be visually distinct (warning style)

#### Scenario CM-13b: Add note to activity

- GIVEN a case detail view with an activity timeline
- WHEN the user clicks "Add note" and enters "Wachten op welstandsadvies van externe partij"
- THEN the note MUST appear in the timeline with the current date and the user's name
- AND the note MUST be stored via Nextcloud's ICommentsManager

---

### REQ-CM-14: Status Change

The system MUST support changing a case's status. Status changes MUST respect case type constraints: only statuses defined by the case type are allowed, required properties MUST be satisfied, and required documents MUST be present.

**Feature tier**: MVP

#### Scenario CM-14a: Valid status change

- GIVEN a case of type "Omgevingsvergunning" currently at "Ontvangen"
- AND the case type defines statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the handler changes the status to "In behandeling"
- THEN the status MUST be updated
- AND the audit trail MUST record: who (handler name), when (timestamp), from "Ontvangen" to "In behandeling"

#### Scenario CM-14b: Reject status not in case type

- GIVEN a case of type "Omgevingsvergunning" with statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN an API request attempts to set status to "Bezwaar" (not in this case type's list)
- THEN the system MUST reject the change
- AND return an error: "Status 'Bezwaar' is not defined for case type 'Omgevingsvergunning'"

#### Scenario CM-14c: Status change blocked by required properties (V1)

- GIVEN a case of type "Omgevingsvergunning"
- AND property "Kadastraal nummer" has `requiredAtStatus` pointing to "In behandeling"
- AND the case has not filled "Kadastraal nummer"
- WHEN the user attempts to change status to "In behandeling"
- THEN the system MUST reject the change
- AND display: "Cannot advance to 'In behandeling': required properties missing: Kadastraal nummer"

#### Scenario CM-14d: Status change blocked by required documents (V1)

- GIVEN a case of type "Omgevingsvergunning"
- AND document type "Welstandsadvies" has `requiredAtStatus` pointing to "Besluitvorming"
- AND no file of type "Welstandsadvies" has been uploaded
- WHEN the user attempts to change status to "Besluitvorming"
- THEN the system MUST reject the change
- AND display: "Cannot advance to 'Besluitvorming': required documents missing: Welstandsadvies"

#### Scenario CM-14e: Status change triggers initiator notification

- GIVEN a case with an initiator "Petra Jansen"
- AND the target status type "In behandeling" has `notifyInitiator = true` and `notificationText = "Uw zaak is in behandeling genomen"`
- WHEN the handler changes the case to "In behandeling"
- THEN the system MUST send a notification to the initiator
- AND the notification MUST contain the text "Uw zaak is in behandeling genomen"

#### Scenario CM-14f: Status change to final status sets endDate

- GIVEN a case currently at "Besluitvorming"
- AND "Afgehandeld" is the final status (`isFinal = true`)
- WHEN the handler changes the status to "Afgehandeld"
- THEN the case `endDate` MUST be set to the current date
- AND the case MUST be marked as closed
- AND no further status changes SHOULD be allowed without explicit reopening

---

### REQ-CM-15: Case Result Recording

The system MUST support recording a result when closing a case.

**Feature tier**: MVP (basic result), V1 (result types from case type)

#### Scenario CM-15a: Record result from case type's allowed results (V1)

- GIVEN a case of type "Omgevingsvergunning" with result types ["Vergunning verleend", "Vergunning geweigerd", "Ingetrokken"]
- WHEN the handler closes the case and selects result "Vergunning verleend"
- THEN a Result object MUST be created and linked to the case
- AND the result MUST reference the "Vergunning verleend" result type
- AND the result type's archival rules MUST be recorded: `archiveAction = "retain"`, `retentionPeriod = "P20Y"`

#### Scenario CM-15b: Result required at final status

- GIVEN a case type "Omgevingsvergunning" where the final status "Afgehandeld" requires a result
- WHEN the handler attempts to set status to "Afgehandeld" without selecting a result
- THEN the system MUST prompt for a result selection
- AND the result dropdown MUST only show result types defined by the case type

#### Scenario CM-15c: Result triggers archival rules (V1)

- GIVEN a result type "Vergunning geweigerd" with `archiveAction = "destroy"` and `retentionPeriod = "P10Y"` and `retentionDateSource = "case_completed"`
- WHEN a case is closed with this result
- THEN the system MUST record: archive action = destroy, retention until = endDate + 10 years
- AND the audit trail MUST record the archival determination

---

### REQ-CM-16: Case Deadline Extension

The system MUST support extending a case's deadline when the case type allows it.

**Feature tier**: MVP

#### Scenario CM-16a: Extend deadline when allowed

- GIVEN a case of type "Omgevingsvergunning" with `extensionAllowed = true` and `extensionPeriod = "P28D"`
- AND the case has `deadline = "2026-03-12"`
- WHEN the handler requests an extension
- THEN the deadline MUST be extended to "2026-04-09" (original + 28 days)
- AND the audit trail MUST record: "Deadline extended from 2026-03-12 to 2026-04-09 by [handler name]"
- AND the extension reason SHOULD be captured

#### Scenario CM-16b: Reject extension when not allowed

- GIVEN a case of type "Klacht behandeling" with `extensionAllowed = false`
- WHEN the handler attempts to extend the deadline
- THEN the system MUST reject the request
- AND display: "Deadline extension is not allowed for case type 'Klacht behandeling'"

#### Scenario CM-16c: Extension limit (single extension)

- GIVEN a case that has already been extended once
- WHEN the handler attempts a second extension
- THEN the system SHOULD reject the request (default: one extension allowed)
- AND display: "This case has already been extended"

---

### REQ-CM-17: Case Suspension

The system SHOULD support suspending a case when the case type allows it. When suspension is supported, suspension MUST pause the deadline countdown.

**Feature tier**: V1

#### Scenario CM-17a: Suspend a case

- GIVEN a case of type "Omgevingsvergunning" with `suspensionAllowed = true`
- AND the case has `deadline = "2026-03-12"` and 15 days remaining
- WHEN the handler suspends the case with reason "Wachten op aanvullende gegevens van aanvrager"
- THEN the case MUST enter a suspended state
- AND the deadline countdown MUST pause (remaining days frozen at 15)
- AND the audit trail MUST record: suspension start, reason, who suspended

#### Scenario CM-17b: Resume a suspended case

- GIVEN a case suspended for 10 days with 15 days remaining at suspension
- WHEN the handler resumes the case
- THEN the deadline MUST be recalculated: new deadline = today + 15 remaining days
- AND the audit trail MUST record: suspension end, total suspended duration (10 days), who resumed

#### Scenario CM-17c: Reject suspension when not allowed

- GIVEN a case of type "Melding" with `suspensionAllowed = false`
- WHEN the handler attempts to suspend the case
- THEN the system MUST reject the request
- AND display: "Suspension is not allowed for case type 'Melding'"

---

### REQ-CM-18: Sub-Cases

The system SHOULD support parent/child case hierarchies. A sub-case MUST be a full case linked to a parent case.

**Feature tier**: V1

#### Scenario CM-18a: Create a sub-case

- GIVEN an existing case "Bouwproject Centrum" (identifier "2026-042")
- WHEN the user clicks "Create Sub-case" and selects case type "Omgevingsvergunning" with title "Vergunning fundering"
- THEN a new case MUST be created with `parentCase` referencing "2026-042"
- AND the sub-case MUST have its own lifecycle, deadline, and status independent of the parent

#### Scenario CM-18b: Sub-cases displayed on parent

- GIVEN a parent case "2026-042" with 2 sub-cases: "Vergunning fundering" (active) and "Vergunning gevel" (completed)
- WHEN the user views the parent case detail
- THEN the sub-cases section MUST list both sub-cases with their status and deadline
- AND each sub-case MUST be clickable to navigate to its detail view

#### Scenario CM-18c: Navigate from sub-case to parent

- GIVEN a sub-case "Vergunning fundering" with parent "Bouwproject Centrum"
- WHEN the user views the sub-case detail
- THEN a breadcrumb or link MUST be displayed: "Parent case: Bouwproject Centrum (2026-042)"
- AND clicking it MUST navigate to the parent case detail

#### Scenario CM-18d: Sub-case type restrictions (V1)

- GIVEN a parent case type "Bouwproject" with `subCaseTypes` referencing ["Omgevingsvergunning", "Sloopvergunning"]
- WHEN the user creates a sub-case
- THEN the case type selection MUST only show "Omgevingsvergunning" and "Sloopvergunning"
- AND the user MUST NOT be able to select a case type not in the parent's `subCaseTypes` list

---

### Requirement: REQ-CM-19: Confidentiality Levels

The system SHOULD support confidentiality levels on cases, defaulting from the case type. Cases MUST default their confidentiality from the case type.

**Feature tier**: V1

#### Scenario CM-19a: Inherit confidentiality from case type

- GIVEN a case type "Omgevingsvergunning" with `confidentiality = "internal"`
- WHEN a new case is created
- THEN the case `confidentiality` MUST default to "internal"

#### Scenario CM-19b: Override confidentiality on case

- GIVEN a case with default confidentiality "internal"
- WHEN the handler changes the confidentiality to "confidential"
- THEN the case `confidentiality` MUST be updated to "confidential"
- AND the audit trail MUST record the change

#### Scenario CM-19c: Confidentiality level options

- GIVEN the confidentiality enum with 8 levels (public through top_secret)
- WHEN the user views the confidentiality dropdown on a case
- THEN all 8 levels MUST be available for selection
- AND the levels MUST be ordered from least to most restrictive

---

### REQ-CM-20: Case Validation Rules

The system MUST enforce validation rules when creating or modifying cases.

**Feature tier**: MVP

#### Scenario CM-20a: Title is required

- GIVEN a case creation or update form
- WHEN the user submits with an empty title
- THEN the system MUST reject the submission with error: "Title is required"

#### Scenario CM-20b: Case type is required

- GIVEN a case creation form
- WHEN the user submits without selecting a case type
- THEN the system MUST reject the submission with error: "Case type is required"

#### Scenario CM-20c: Case type must be published

- GIVEN a case type "Bezwaarschrift" with `isDraft = true`
- WHEN a user submits a case creation with this type
- THEN the system MUST reject with error: "Case type 'Bezwaarschrift' is a draft and cannot be used to create cases"

#### Scenario CM-20d: Case type must be within validity window

- GIVEN a case type with `validFrom = "2026-06-01"` and today is "2026-02-25"
- WHEN a user submits a case creation with this type
- THEN the system MUST reject with error: "Case type is not yet valid (valid from 2026-06-01)"

#### Scenario CM-20e: Start date must not be in the future

- GIVEN a case creation form
- WHEN the user sets startDate to a date in the future
- THEN the system SHOULD warn but MAY allow (some jurisdictions allow future-dated cases)

---

### REQ-CM-21: Case Deadline Countdown Display

The system MUST display deadline countdowns on cases across all views (list, detail, My Work). See wireframes 3.2 and 3.3 in DESIGN-REFERENCES.md.

**Feature tier**: MVP

#### Scenario CM-21a: Days remaining display

- GIVEN a case with `deadline = "2026-03-15"` and today is "2026-02-25"
- WHEN displayed in the case list or detail view
- THEN the system MUST show "18 days" (or "18 days remaining")
- AND the indicator MUST use a neutral/positive style (e.g., no color or green)

#### Scenario CM-21b: Due tomorrow

- GIVEN a case with deadline = tomorrow
- WHEN displayed in any view
- THEN the system MUST show "1 day" (or "Due tomorrow")
- AND the indicator MUST use a warning style (e.g., yellow/amber)

#### Scenario CM-21c: Overdue display

- GIVEN a case with `deadline = "2026-02-20"` and today is "2026-02-25"
- WHEN displayed in any view
- THEN the system MUST show "5 days overdue" (or "5d overdue")
- AND the indicator MUST use an error/danger style (e.g., red)

#### Scenario CM-21d: Due today

- GIVEN a case with deadline = today
- WHEN displayed in any view
- THEN the system MUST show "Due today"
- AND the indicator MUST use a warning style

---

### REQ-CM-22: Audit Trail

The system MUST maintain a complete audit trail for all case modifications. The audit trail is published via Nextcloud's Activity system (`OCP\Activity\IManager`).

**Feature tier**: MVP

#### Scenario CM-22a: Status change audit entry

- GIVEN a case "2026-042"
- WHEN the handler changes status from "Ontvangen" to "In behandeling"
- THEN the audit trail MUST record: event type "case_status_change", user "Jan de Vries", timestamp, from status "Ontvangen", to status "In behandeling"

#### Scenario CM-22b: Property change audit entry

- GIVEN a case "2026-042"
- WHEN the user changes description from "Verbouwing" to "Verbouwing woonhuis, 3 bouwlagen"
- THEN the audit trail MUST record: event type "case_update", user, timestamp, field "description", old value, new value

#### Scenario CM-22c: Deadline extension audit entry

- GIVEN a case "2026-042"
- WHEN the handler extends the deadline
- THEN the audit trail MUST record: event type "case_extension", user, timestamp, old deadline, new deadline, reason

#### Scenario CM-22d: Case creation audit entry

- GIVEN a user creating a new case
- WHEN the case is successfully created
- THEN the audit trail MUST record: event type "case_created", user, timestamp, case type, initial status, calculated deadline

---

<!-- BEGIN retrofit-2026-05-24-case-management -->

### Requirement: Every new case gets a number (REQ-CM-25)

Every new case gets a number like 2026-0042 without you typing it. The `case`
schema SHALL declare `identifier` as a generated identifier through
`x-openregister-generated`: sequence `case`, format `{year}-{seq:4}`,
`resetOn: year`, so OpenRegister takes the number under a lock inside the
create transaction. The field SHALL be read-only on every form and SHALL NOT
appear on the New case form. A case that already holds an identifier SHALL
keep it, and the counter SHALL advance past the number it holds. A change to
the number SHALL be refused, and the refusal SHALL read in OpenRegister's own
words.

The year SHALL be the year the case was filed. The retired
`x-openregister-calculations` expression read the start date instead; see
design D-2.

**Feature tier**: MVP

#### Scenario: A case filed from the form gets the next number
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** the last case of this year is numbered 2026-0041
- **WHEN** you file a case from New case on the Dashboard
- **THEN** the case page SHALL show the number 2026-0042
- **AND** the New case form SHALL NOT have offered a number field

#### Scenario: A case posted to the API gets a number too
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** a case posted to the case endpoint without an identifier
- **WHEN** the answer arrives
- **THEN** its identifier SHALL match `YYYY-NNNN`
- **AND** the year SHALL be the year it was filed

#### Scenario: An existing number stays
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** a case that holds the identifier BZW-2025-17
- **WHEN** you edit and save its title
- **THEN** its identifier SHALL still be BZW-2025-17

#### Scenario: Two cases filed at once get two numbers
@e2e exclude {the lock lives in OpenRegister's SequenceService and is proven by its own concurrency test; dossiq declares the annotation and can only assert that}

- **GIVEN** the `case` schema declaring sequence `case`
- **WHEN** two cases are filed in the same second
- **THEN** they SHALL hold two different numbers

#### Scenario: A number you supply is kept and pushes the counter on
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case imported with the identifier 2026-0120
- **WHEN** the next case is filed without one
- **THEN** the imported case SHALL still read 2026-0120
- **AND** the new case SHALL NOT be given a number below it

#### Scenario: Changing the number is refused in OpenRegister's words
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case numbered 2026-0042
- **WHEN** you send an update that changes the identifier to 2026-0099
- **THEN** the write SHALL be refused
- **AND** the message SHALL name the number that was issued
- **AND** the case SHALL still read 2026-0042

### Requirement: You tag a case and filter on tags (REQ-CM-26)

You tag a case and filter the list on tags. The `case` schema SHALL carry
`tags`, a list of free words. `CaseDetail` SHALL show the tags in a sidebar
tab where you add and remove them. The Cases index SHALL offer a Tags filter
that lists cases carrying the chosen tag.

**Feature tier**: MVP

#### Scenario: You add a tag on the case
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** a case without tags
- **WHEN** you open the Tags tab and add spoed
- **THEN** the tag SHALL show on the case after a reload

#### Scenario: You filter the list on a tag
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** two cases tagged wijk-noord and ten without
- **WHEN** you filter the Cases index on wijk-noord
- **THEN** the list SHALL hold the two tagged cases only

### Requirement: The case shows its lead time, archive and payment data (REQ-CM-27)

You read the case's legal lead time, archive nomination and destruction date
on the case. `CaseDetail` SHALL show a Terms and payment block with the type's
processing deadline, the case's legal basis, payment indication and last
payment date, and an Archiving block with the nomination, retention period,
archive action date, archive status, its basis and source, and any legal
hold. The `case` schema SHALL carry `legalBasis` as text.

The two blocks are split by where the answer comes from, not by topic. The
statutory and payment fields are the case's own schema properties. The
archival ones SHALL be read from the resolved `@self._retention` decision
rather than from this app's field names, so that the same surface answers for
any object; the case still writes `archiveNomination` and its siblings for its
ZGW consumers, and the resolver reads them from there.

**Feature tier**: MVP

#### Scenario: The blocks read the type and the case
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** a case of a type with a processing deadline of 8 weeks
- **AND** the case carries archive nomination blijvend bewaren and legal basis Awb 4:13
- **WHEN** you open the case page
- **THEN** Terms and payment SHALL show 8 weeks as the statutory lead time
- **AND** SHALL show Awb 4:13
- **AND** Archiving SHALL name the nomination as the phrase it stands for, not the stored code

#### Scenario: An archival fact the case does not carry stays visible
@e2e tests/e2e/case-identity.spec.ts

- **GIVEN** a case whose archival decision leaves a fact unset, such as its record state
- **WHEN** you open the case page and read the object metadata panel
- **THEN** the Archiving section SHALL show that fact as an empty row, not hide it

An absent archival fact is itself what a records officer came to read, so a
hidden row and a blank row say different things.

This scenario used to name the archive action date, and it could not be
satisfied as written. Measured 2026-09-11: `case` declares
`x-openregister-archival` with a retention default of P10Y, so OpenRegister
resolves `@self._retention.disposalDate` to the start date plus ten years
whenever a case carries no `archiveActionDate`. No case in this register
therefore lacks a disposal date, and the row was never blank. The guarantee was
right; the field it named was the one field that is always populated. It now
stands over any archival fact, and the test reads the record state, which does
resolve to nothing until something happens to the record.

The widget side was the other half, and it is fixed:
[nextcloud-vue#1084](https://github.com/ConductionNL/nextcloud-vue/pull/1084)
keeps the four core archival rows whenever a decision exists and marks a blank
one with `cn-detail-grid__value--empty`. On 2.46.0 the Archiving section had 13
rows and no record state row at all; on 2.47.0 it has 14, the last one blank.

### Requirement: The case page lists its objects (REQ-CM-28)

You see what the case is about on the case. `CaseDetail` SHALL show an
Objects tab in `case-panels` that lists the `caseObject` records whose
`case` is the open case, with the columns object type, identification,
description and link. A case without objects SHALL show the tab with an
empty state, not hide it. The rows SHALL NOT open a detail page: a case
object is a link row, not a record of its own.

**Feature tier**: MVP

#### Scenario: The tab lists the case's objects
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** a case with a building object and a vehicle object
- **AND** another case with one object of its own
- **WHEN** you open the first case's Objects tab
- **THEN** the list SHALL show two rows with their object type, identification, description and link
- **AND** SHALL NOT show the other case's object

#### Scenario: An empty case shows the tab
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** a case without objects
- **WHEN** you open its page
- **THEN** the Objects tab SHALL be present
- **AND** SHALL read No objects linked to this case yet

### Requirement: You link an object from the case (REQ-CM-29)

You link a building, a vehicle or any other object without leaving the
case. `CaseDetail` SHALL offer a header action Link object that opens a form
over `caseObject` asking for the object type, the identification, the link
and a description, with the open case passed as the value of `case`. After
saving, the new object SHALL appear in the Objects tab.

**Feature tier**: MVP

#### Scenario: A linked object shows up in the tab
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** a case with no objects
- **WHEN** you choose Link object, enter object type building, identification 0363100012345678, description The shed at the back and save
- **THEN** the Objects tab SHALL show one row with that object type, identification and description
- **AND** the saved object SHALL hold the case's id in `case`

#### Scenario: A link without an object type is refused
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** the Link object form is open
- **WHEN** you fill the identification and leave the object type empty and try to save
- **THEN** the form SHALL not save
- **AND** SHALL mark the object type as required

#### Scenario: The case is prefilled once nextcloud-vue passes initial data
@e2e exclude The prefill waits on nextcloud-vue create-with-initial-data (placement.md, triage #6); until then the saved object is asserted, not the field.

- **GIVEN** the Link object form opened from a case
- **WHEN** the form renders
- **THEN** the `case` field SHALL already hold the open case

### Requirement: You find every case on an object (REQ-CM-30)

You start from the object and find its cases. The app SHALL offer an
Objects index over `caseObject`, reached from the Cases menu group, whose
sidebar groups the rows by object type and whose search matches the
identification. Each row SHALL name its case and SHALL offer a View case
action that opens that case. `caseObject.objectType` SHALL be a facet so the
sidebar can group on it.

**Feature tier**: MVP

#### Scenario: One building, two cases
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** two cases that each link the building 0363100012345678
- **AND** a third case that links a vehicle
- **WHEN** you open the Objects index and search for 0363100012345678
- **THEN** the list SHALL show two rows, one per case
- **AND** SHALL NOT show the vehicle

#### Scenario: A row opens its case
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** the Objects index showing a row on a case
- **WHEN** you choose View case on that row
- **THEN** the case page of that case SHALL open

#### Scenario: The sidebar groups by object type
@e2e tests/e2e/case-objects.spec.ts

- **GIVEN** objects of type building and of type vehicle
- **WHEN** you pick building in the sidebar
- **THEN** the list SHALL show only the building rows
- **AND** All objects SHALL bring every row back

### Requirement: You copy a case from its page (REQ-CM-24)

You copy a case with its type, requester and properties into a new case. The
Actions menu of `CaseDetail` SHALL offer Copy case. Confirming SHALL create a
new case of the same type in the type's initial status, carrying the source's
requester, confidentiality, priority, intake channel and properties, with the
source listed under related cases. The number, deadline, result, status
history, decisions and publications SHALL NOT be copied. When you tick Include
documents, the source's open documents SHALL be linked to the new case, not
duplicated.

**Feature tier**: V1

#### Scenario: A handler copies a case
@e2e tests/e2e/case-actions-menu.spec.ts

- **GIVEN** a case of type Melding openbare ruimte with a requester and two filled properties
- **WHEN** the handler chooses Copy case and confirms with the proposed title
- **THEN** a new case SHALL open with the same type, requester and property values
- **AND** its status SHALL be the type's initial status
- **AND** its number SHALL differ from the source's number
- **AND** the source SHALL be listed under its related cases

#### Scenario: Documents come along as links
@e2e tests/e2e/case-actions-menu.spec.ts

- **GIVEN** a case with one document
- **WHEN** the handler copies it with Include documents ticked
- **THEN** the new case's Documents tab SHALL list that document
- **AND** the file SHALL exist once in storage

#### Scenario: A reader cannot copy
@e2e exclude Playwright signs in as admin and cannot take a lesser role; PHPUnit covers the refusal in CaseActionsControllerTest, which asserts the guard is asked before the service and that no case is created

- **GIVEN** a user who may read the case but not write cases
- **WHEN** they post to the copy endpoint
- **THEN** the answer SHALL be 403
- **AND** no case SHALL be created

### Requirement: REQ-CASE-LTA-001 The Cases index MUST offer a Due this week lens

You see the week ahead without reading every deadline. The `Cases` page SHALL
carry a Due this week chip after Overdue, filtering
`deadline[gte] = "@today"`, `deadline[lt] = "@today+7d"` and
`isFinalStatus = false`.

The window is half-open on both sides. Without the near edge the chip would
list every overdue case as well and still read as a plausible list, which is
the failure mode a reader cannot see.

The chip SHALL NOT carry a `statusHiddenInLists` condition, matching its
sibling Overdue rather than All.

#### Scenario: Due this week shows the case due in three days and neither neighbour
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case due in three days, an open case due in thirty days and an open case that was due two days ago
- **WHEN** you choose the chip Due this week
- **THEN** the list SHALL show the case due in three days
- **AND** the list SHALL NOT show the case due in thirty days
- **AND** the list SHALL NOT show the case that was due two days ago

### Requirement: The case task is namespaced (REQ-CM-070)

This requirement is obsolete. dossiq owns no task schema, so there is no slug
left to namespace. A task schema proposed for dossiq SHALL use the slug
`caseTask`, never the bare `task`. It is kept rather than deleted because the collision it
settled was real, and the next person to propose a task schema would otherwise
re-litigate it.

**What it settled.** Three apps modelled a task at the same time, and register
slugs are global on an instance. planninq keeps the bare slug `task`, pipelinq
uses `crmTask`, and dossiq took `caseTask`. The three shapes shared
`description`, `priority` and `status` alone, so renaming them apart cost less
than folding three claims onto one owner.

**What replaced it.** The change `remove-casetask` deleted the `caseTask`
schema from `lib/Settings/dossiq_register.json` and
`lib/Settings/dossiq_mock_register.json`. A dossiq task is an OpenRegister
engine task now, behind `/api/flow-tasks`, and the engine keeps its tasks in
its own table rather than as objects of a schema. The collision is gone
because the concept moved, not because the slug won.

**What the move left behind.** `KpiAggregationService::ids()` carries a
register and a `case` schema only, and its two task tiles ask
`EngineTaskInbox::countOpenForAssignee()`. `DemoCaseloadGateway::schemaIds()`
omits the task id on purpose, because the method throws on a missing id and
would otherwise have taken the whole demo caseload down with the schema.
`tests/e2e/ci-seed.sh` names the slug only to say it must not come back.

The one clause that still holds is the exclusion. `task` as a row or item type
label is not a slug, and nothing renamed it: `WorkQueueService`'s `itemType`,
and the `type` key in `CaseReassignmentService`, `BulkReassignModal`,
`taskApi` and `dashboardHelpers`.

The two scenarios below are false as written, and they are left byte-identical
on purpose. Gate 19 asks every modified scenario for a Playwright citation and
this change ships no test, so correcting them belongs to the change that can
cite one.

#### Scenario: The KPI counts still resolve their schema

- **WHEN** the dashboard KPIs are computed
- **THEN** the task count resolves a schema id rather than null.

#### Scenario: The demo caseload still seeds its tasks

- **WHEN** the demo caseload is seeded
- **THEN** each task is created against a resolved schema id.

### Requirement: REQ-CM-31 Open work by default, closed work on request

Your work list shows open cases only unless you ask for closed ones. On the
`Cases` page the chips Mine and Unclaimed MUST carry `isFinalStatus = false`
and the chip Closed MUST carry `isFinalStatus = true`, so a closed case
appears under Closed and under All and nowhere else. `isFinalStatus` is a
stored boolean on every case row, so plain equality reaches it and no
derived filter is needed.

#### Scenario: A closed case leaves Mine
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** a case assigned to the signed-in user whose status is final
- **WHEN** you open the Cases page with the chip Mine active
- **THEN** the list SHALL NOT show the closed case

#### Scenario: Closed shows the closed case
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** a case whose status is final and an open case
- **WHEN** you choose the chip Closed
- **THEN** the list SHALL show the closed case and SHALL NOT show the open one

### Requirement: REQ-CM-32 Deadline before in the sidebar

You narrow the case list on a deadline. The `Cases` page sidebar MUST offer
a filter Deadline before, a date input that adds `deadline lt <date>` to the
active query.

**[blocked: the index sidebar has no manifest-declared filter and no
operator]** `CnIndexSidebar` builds its Filters section entirely from the
SCHEMA — `filtersFromSchema` walks the properties marked `facetable: true`
and renders each as a checkbox (booleans) or a values select (everything
else), whose `filter-change` event carries `{ key, values }`. There is no
manifest key for a sidebar filter, no date input among the widget types and
no operator anywhere in that path: a facet can only say `field = one of
these values`, never `field < this date`. Nothing in `@conduction/nextcloud-vue`
2.41 can express this requirement, so no configuration in this repo
satisfies it.

Interim, the state is reachable but not offerable: `resolveQueryFilters`
passes any non-underscore route query through to the fetch, so
`/cases?deadline[lt]=2026-10-01` narrows the list exactly as this
requirement describes, and that is the path the Overdue dashboard tiles
take. What is missing is a control a reader can operate. Unblocking it is a
nextcloud-vue change: a `sidebar.filters[]` array of
`{ field, operator, label, type }` on `CnIndexPage`, rendered beside the
schema facets and merged into the fetch the way the facets already are. It MUST combine with the active chip rather than replace it,
so Mine plus Deadline before shows your cases due before that date. The
Requester text filter on `initiatorDisplayName` sits in the same sidebar and
is specified by `requester-on-the-case` (`initiator-display` REQ-ID-2); this
requirement does not restate it.

#### Scenario: Deadline before narrows the list
@e2e exclude The control does not exist to drive: nextcloud-vue 2.41's index sidebar derives its filters from schema `facetable` properties as value lists, with no date input and no operator, so there is no Deadline before field for a spec to fill. The narrowing itself is covered where it IS reachable, by the Overdue tile's View all in tests/e2e/case-list-lenses.spec.ts, which sends `deadline[lt]` through the route query.

- **GIVEN** two open cases assigned to the signed-in user, one due in 3 days and one due in 30 days
- **WHEN** you set Deadline before to 10 days from today
- **THEN** the list SHALL show the case due in 3 days and SHALL NOT show the case due in 30 days
- **AND** the chip Mine SHALL still be active

### Requirement: An admin inspects a case from its page (REQ-CM-36)

`#CaseDetail` SHALL offer Inspect raw data and Inspect flow runs to
administrators only. Inspect raw data SHALL show the case exactly as Open
Register stored it, and Inspect flow runs SHALL open Open Register's runs page
filtered to the case.

Both are affordances and not controls: Open Register answers the read either
way, and it is the one that refuses.

#### Scenario: Raw data shows the stored case
@e2e tests/e2e/admin-inspect.spec.ts

- **GIVEN** you are an admin on a case page
- **WHEN** you press Inspect raw data
- **THEN** a dialog SHALL show the case object as Open Register stored it

#### Scenario: Handlers do not see Inspect
@e2e tests/e2e/admin-inspect.spec.ts

- **GIVEN** you are a handler on a case page
- **WHEN** you open the header actions
- **THEN** neither Inspect entry SHALL be offered

### Requirement: You claim an unassigned case with one click (REQ-CM-33)

`#CaseDetail` SHALL offer Claim on an open case. Claim SHALL set `assignee` to
the signed-in user and SHALL record nothing beyond the audit row the field
change already carries. A claim on a case that already has a handler SHALL be
refused with a status naming the rule, and SHALL leave the assignee unchanged.
`#Queue` and `#Cases` SHALL offer Claim as a row action.

#### Scenario: Claim from the case page
@e2e tests/e2e/case-claim.spec.ts

- **GIVEN** an open case without an assignee
- **WHEN** you press Claim
- **THEN** the case SHALL have you as assignee
- **AND** a second claim SHALL be refused, naming that you already hold it

#### Scenario: Claim from the queue
@e2e tests/e2e/case-claim.spec.ts

- **GIVEN** the Queue lists an unassigned case
- **WHEN** you press Claim on its row
- **THEN** the row SHALL leave the Queue
- **AND** the case SHALL appear under Mine on Cases

### Requirement: You release a case you hold (REQ-CM-34)

`#CaseDetail` SHALL offer Release on an open case. Release SHALL clear
`assignee`. A release by anyone who is not the assignee SHALL be refused with a
status naming the rule, SHALL show that refusal, and SHALL change nothing.

#### Scenario: Release returns the case to the queue
@e2e tests/e2e/case-claim.spec.ts

- **GIVEN** a case assigned to you
- **WHEN** you press Release
- **THEN** the case SHALL have no assignee
- **AND** it SHALL be listed on the Queue

### Requirement: An edit takes the platform lock and names its holder (REQ-CM-39)

Opening the case edit form SHALL take OpenRegister's object lock and
closing it SHALL release it. While another user holds the lock, the case
header SHALL show the holder and the time, and Edit SHALL be disabled with
that message. A write refused by the lock SHALL show the holder's name and
keep the input.

#### Scenario: Two handlers, one lock
@e2e tests/e2e/case-edit-lock.spec.ts

- **GIVEN** Anna has the edit form of a case open
- **WHEN** you open the same case
- **THEN** the header SHALL read "Being edited by Anna since <time>"
- **AND** Edit SHALL be disabled

#### Scenario: Leaving releases
@e2e tests/e2e/case-edit-lock.spec.ts

- **GIVEN** Anna leaves the page without saving
- **WHEN** you reload the case
- **THEN** Edit SHALL be enabled

### Requirement: No case delete succeeds, and a refusal says why (REQ-CM-35)

No user-driven delete of a `case` SHALL succeed (REQ-CM-90): the `case`
schema declares `x-openregister-archival`, so OpenRegister's object API SHALL
refuse every such delete with **403** `SCHEMA_ARCHIVAL_IMMUTABLE`, held or
not, and the case SHALL be unchanged. On the path that still removes a case
(the archival destruction list), a delete SHALL be refused while any of these
hold: an open statutory term (`deadlineInstance` in `lopend`, `verlengd` or
`paused`), a case naming it as `parentCase`, an active legal hold, or a closed
case still inside its retention period; that refusal SHALL name every rule
that holds in one message.

#### Scenario: An open term blocks the delete
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** an open case with a running beslistermijn
- **WHEN** you delete the case through the object API
- **THEN** the delete SHALL be refused with status 403
- **AND** the case SHALL still be there

#### Scenario: Two rules are named together
@e2e exclude covered by CaseDeleteGuardListenerTest over the store stub; no user door reaches the listener since the case schema is archival

- **GIVEN** a case with a sub-case and a running term
- **WHEN** the delete event fires
- **THEN** the event SHALL be stopped
- **AND** the message SHALL name both the sub-case and the term

#### Scenario: A free case is not deleted either
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** a closed case past its retention with no sub-cases and no hold
- **WHEN** you delete it through the object API
- **THEN** the delete SHALL be refused with status 403
- **AND** the case SHALL still be there; it leaves only through a destruction list

### Requirement: A case is never deleted; it is withdrawn or closed (REQ-CM-90)

A case SHALL NOT be deleted by any role. `POST /api/case/{caseId}/delete`
SHALL answer **403** with the code `cases_are_archival` and SHALL NOT ask
OpenRegister to delete, soft-delete or move the case. A case SHALL end through
the lifecycle's ending acts, withdraw (`abort`) or close (`finish`), and SHALL
leave the register only through an archival destruction list once its
retention has run out. The case pages SHALL offer withdraw and close and SHALL
NOT offer a delete.

#### Scenario: A handler tries to delete a case
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** a handler who may change the case
- **WHEN** they send a delete for the case
- **THEN** the answer SHALL be 403 with code `cases_are_archival`
- **AND** the case SHALL be unchanged

#### Scenario: An administrator tries to delete a case

- **GIVEN** an administrator
- **WHEN** they send a delete for any case
- **THEN** the answer SHALL be 403 with code `cases_are_archival`

#### Scenario: A case started by mistake is withdrawn

- **GIVEN** an open case the requester no longer wants
- **WHEN** the handler opens the case's lifecycle menu
- **THEN** the menu SHALL offer to withdraw and to close the case
- **AND** SHALL NOT offer to delete it

#### Scenario: There is no deleted cases page

- **GIVEN** the app's manifest and menu layouts
- **WHEN** they are read
- **THEN** no page SHALL read `/api/cases/deleted` and no menu entry SHALL lead to one

### Requirement: You follow a case you do not own (REQ-CM-40)

`#CaseDetail` SHALL offer one Follow control, creating the platform's follow of the signed-in user on the case, and Unfollow. While you follow, the control SHALL offer a notifications switch that turns the notifications of your follow on or off and keeps the follow. A new follow SHALL notify. Every case list SHALL offer a Follow row action. `#Cases` SHALL carry a lens Following and `#MyWorkHome` a tile Cases you follow, both over the platform's followed-by-me query, quiet follows included. The People tab SHALL list the followers. When a case is assigned to a user, that user SHALL follow it with notifications on. There SHALL be no separate star.

#### Scenario: Follow a colleague's case
@e2e tests/e2e/case-followers.spec.ts

- **GIVEN** a case assigned to Anna
- **WHEN** you press Follow
- **THEN** the case SHALL appear under Following on Cases
- **AND** you SHALL be listed under Followers on the People tab

#### Scenario: A follower hears
@e2e tests/e2e/case-followers.spec.ts

- **GIVEN** you follow the case with notifications on
- **WHEN** Anna changes its status
- **THEN** you SHALL receive the platform's notification for it

#### Scenario: Unfollow
@e2e tests/e2e/case-followers.spec.ts

- **GIVEN** you follow the case
- **WHEN** you press Unfollow
- **THEN** it SHALL leave the Following lens

#### Scenario: A quiet follow from the case page
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case page with no star on it
- **WHEN** you press Follow and then the bell beside it
- **THEN** the case SHALL stay followed after a reload
- **AND** the bell SHALL read notifications off

#### Scenario: Following leaves the case untouched
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case with a known version
- **WHEN** you follow it and read it back
- **THEN** the case SHALL carry the same version

#### Scenario: You follow a case from a list row
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** the Cases list
- **WHEN** you use Follow or stop following on a row
- **THEN** that case SHALL appear under the Following lens

#### Scenario: The assignee follows the case
@e2e exclude {the follow is written by OpenRegister's AssigneeFollowListener on save; asserted in openregister tests/Unit/Listener/AssigneeFollowListenerTest.php, dossiq only declares x-openregister-role on the property}

- **GIVEN** a case
- **WHEN** it is assigned to Anna
- **THEN** Anna SHALL follow it with notifications on

### Requirement: Two cases merge into one through the platform (REQ-CM-37)

The `case` schema SHALL declare its `mdm-merge` rule (relinked parts, kept
fields, reversal window). `#CaseDetail` SHALL offer Merge into, which picks
a survivor and hands the merge to OpenRegister. The merged case SHALL end
with result `merged` and `mergedInto` set, and its active term SHALL be
completed with reason merged. A reversal inside the window SHALL reopen
the case and re-arm its term.

#### Scenario: A duplicate is merged
@e2e tests/e2e/case-merge.spec.ts

- **GIVEN** two open cases for the same applicant, each with a task
- **WHEN** you merge the second into the first
- **THEN** the first SHALL carry both tasks
- **AND** the second SHALL read result merged with a link to the first

#### Scenario: The merged term is closed, the survivor's counts
@e2e exclude covered by tests/Unit/Service/CaseMergeServiceTest.php::testTheMergedTermIsCompletedAndTheSurvivorsIsUntouched

- **GIVEN** the merge above with a running term on each case
- **WHEN** the merge event is handled
- **THEN** the second case's instance SHALL be completed with reason merged
- **AND** the first case's instance SHALL be unchanged

### Requirement: The old number still finds the case (REQ-CM-38)

A mail or a portal message addressed to a merged case SHALL be routed to
the survivor, and the merged case's public status page SHALL show the
survivor's status.

#### Scenario: A reply to the old number
@e2e exclude the inbound path runs in the mail intake; covered by tests/Unit/Service/CaseEmailMatchServiceTest.php::testMergedResolvesToSurvivor

- **GIVEN** a mail quoting the merged case's number
- **WHEN** it is matched
- **THEN** it SHALL be filed on the survivor

#### Scenario: The old public link
@e2e tests/e2e/case-merge.spec.ts

- **GIVEN** the merged case's public status link
- **WHEN** an applicant opens it
- **THEN** the survivor's status SHALL be shown

### Requirement: A closed case is archived and comes back (REQ-CM-41)

`#CaseDetail` SHALL offer Archive on a case in a final status, writing the
platform's archive state, and SHALL offer Restore on an archived case.
Archiving SHALL also set `case.archiveStatus` to `gearchiveerd` and
restoring SHALL set it back, with the platform's marker as the state that
is read. The ZGW delete guard SHALL be unchanged.

#### Scenario: archive a closed case
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** a case in a final status
- **WHEN** a handler presses Archive
- **THEN** the case SHALL be archived
- **AND** `case.archiveStatus` SHALL read `gearchiveerd`

#### Scenario: archive is not offered on a running case
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** a case in a status that is not final
- **WHEN** a handler opens the actions menu
- **THEN** Archive SHALL NOT be offered

#### Scenario: restore in one action
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** an archived case
- **WHEN** a handler presses Restore
- **THEN** the case SHALL be back in the working lenses
- **AND** `case.archiveStatus` SHALL read its previous value

### Requirement: Archived cases leave the working lenses and keep one of their own (REQ-CM-42)

`#Cases` and `#Queue` SHALL exclude archived cases from every lens except
an Archived lens, and `#MyWorkHome` tiles and the case search SHALL take
the same default. The Archived lens SHALL add no navigation entry.

#### Scenario: the archived case is gone from Cases
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** ten cases of which three are archived
- **WHEN** a handler opens Cases
- **THEN** seven SHALL be listed

#### Scenario: the Archived lens finds them
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** the same ten cases
- **WHEN** the handler opens the Archived lens
- **THEN** the three archived cases SHALL be listed

#### Scenario: search does not return an archived case
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** an archived case whose title contains a distinctive word
- **WHEN** a handler searches for that word
- **THEN** the archived case SHALL NOT be in the results

#### Scenario: a tile and its list agree
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** the same ten cases
- **WHEN** the handler reads the My work tile counting them
- **THEN** the tile SHALL count seven

### Requirement: An archived case is read-only and says so (REQ-CM-43)

An archived case SHALL render without edit affordances. A write attempted
on it anyway SHALL show the platform's refusal message rather than
failing silently.

#### Scenario: the fields cannot be edited
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** an archived case
- **WHEN** a handler opens it
- **THEN** no field SHALL be editable and no status transition SHALL be offered

#### Scenario: a write shows the reason
@e2e tests/e2e/archived-cases-leave-the-lenses.spec.ts

- **GIVEN** an archived case and a handler who reaches a write another way
- **WHEN** the write is attempted
- **THEN** the platform's refusal message SHALL be shown, naming the archive

### Requirement: Every date on a case is written through one path (REQ-CM-45)

Every write path that sets a date or a moment on a case, or on an object
linked to a case, SHALL normalise it through `CaseDateNormaliser`. A
calendar date SHALL be stored as `Y-m-d`. A moment SHALL be stored as
ATOM with an explicit offset. No other class in `lib/` SHALL parse or
format a date.

An unreadable value SHALL be refused at the write path. It SHALL NOT be
stored raw, and it SHALL NOT be replaced by today.

#### Scenario: the same date through every write path stores one value
@e2e tests/e2e/one-date-write-path.spec.ts

- **GIVEN** a tenant whose time zone is `Europe/Amsterdam`
- **WHEN** `2028-01-31` is submitted through each of the nine write paths that set a case date
- **THEN** every stored value SHALL be the same string
- **AND** each SHALL carry the offset the tenant zone gives that date

#### Scenario: an unreadable date is refused, not guessed
@e2e tests/e2e/one-date-write-path.spec.ts

- **GIVEN** an advice request with `deadline` set to `31-01-2028`
- **WHEN** it is submitted
- **THEN** the write SHALL be refused with a message naming the field
- **AND** no advice request SHALL be created
- **AND** the deadline SHALL NOT default to today

#### Scenario: a date written yesterday still reads the same today

- **GIVEN** a case whose `endDate` was written before this change
- **WHEN** the case is read
- **THEN** the stored value SHALL be returned unchanged

### Requirement: The time zone is administered and read once (REQ-CM-46)

The zone in which a case date is interpreted SHALL come from the
administered setting. `CaseDateNormaliser` SHALL be the only class that
resolves it. It SHALL read the engine calendar's zone when openregister
`calendar-time-zone` is available, and `tenantConfiguration.timezone`
otherwise. No class in `lib/` SHALL name an IANA zone as a literal.

#### Scenario: a Belgian tenant gets Belgian timestamps
@e2e tests/e2e/one-date-write-path.spec.ts

- **GIVEN** a tenant whose `tenantConfiguration.timezone` is `Europe/Brussels`
- **WHEN** a case is created and a StUF message is built for it
- **THEN** both SHALL carry the offset for `Europe/Brussels`

#### Scenario: the engine calendar wins over the tenant setting

- **GIVEN** a working calendar declaring `Europe/Amsterdam` and a tenant declaring `UTC`
- **WHEN** a case date is normalised
- **THEN** the calendar's zone SHALL be used

#### Scenario: no calendar falls back to the tenant

- **GIVEN** an instance with no working calendar configured
- **WHEN** a case date is normalised
- **THEN** the tenant zone SHALL be used
- **AND** the fallback SHALL be recorded in the log once per request, not per date

### Requirement: A second date path cannot be added unnoticed (REQ-CM-47)

A structural test SHALL fail when a class in `lib/` other than
`CaseDateNormaliser` parses or formats a date, and when a private method
in `lib/` normalises one. The failure SHALL name `CaseDateNormaliser` and
the method the author should call instead.

#### Scenario: a new private normaliser fails the build

- **GIVEN** a new private method in a service that parses a date string
- **WHEN** the structural test runs
- **THEN** it SHALL fail
- **AND** the message SHALL name the file, the method and `CaseDateNormaliser`

#### Scenario: a hard-coded zone fails the build

- **GIVEN** a new `new DateTimeZone('Europe/Amsterdam')` anywhere in `lib/`
- **WHEN** the structural test runs
- **THEN** it SHALL fail

#### Scenario: the normaliser itself is allowed

- **GIVEN** `lib/Service/CaseDateNormaliser.php` parsing and formatting dates
- **WHEN** the structural test runs
- **THEN** it SHALL pass

### Requirement: A bulk act is handed to a job and reports per row (REQ-BLK-01)

dossiq SHALL hand every bulk act on cases to openregister's bulk job and
SHALL NOT iterate in the browser. dossiq SHALL render the job's progress
and its per-row outcome, including a list of the rows it skipped and the
reason for each. dossiq SHALL NOT implement a job runner, a retry or a
cancellation.

#### Scenario: four hundred cases, twelve skipped, and the twelve are named
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a bulk status transition over four hundred cases where twelve refuse
- **WHEN** the job finishes
- **THEN** the handler SHALL see the twelve, each with its reason

#### Scenario: closing the tab does not stop the act
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a running bulk act
- **WHEN** the handler closes the page and returns
- **THEN** the job SHALL still be running or finished
- **AND** its outcome SHALL be readable

#### Scenario: dossiq runs no job of its own

- **GIVEN** the dossiq tree
- **WHEN** it is read for a bulk iteration over cases
- **THEN** none SHALL exist outside the hand-off to the job

### Requirement: A bulk distribution needs a written justification (REQ-BLK-02)

Reassigning cases in bulk SHALL require a written justification before the
job is handed over. The justification SHALL be stored with the act and
SHALL be readable afterwards. An empty justification SHALL refuse the act.

#### Scenario: a coordinator explains a mass reassignment
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a coordinator reassigning four hundred cases
- **WHEN** they submit without a justification
- **THEN** the act SHALL be refused

#### Scenario: the reason survives the act
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a completed bulk reassignment
- **WHEN** the act is read afterwards
- **THEN** the justification SHALL be shown with it

### Requirement: A bulk attribute change is refused across case type versions (REQ-BLK-03)

A bulk change to a case-type attribute SHALL be refused when the selection
spans more than one version of a case type. The refusal SHALL happen at
selection time, before any simulation, and SHALL name the versions in the
selection.

#### Scenario: a selection spanning two versions is stopped early
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a selection holding cases on two versions of one case type
- **WHEN** a handler asks for a bulk attribute change
- **THEN** it SHALL be refused, naming both versions
- **AND** no simulation SHALL run

### Requirement: Select-all says which all it means (REQ-BLK-04)

When a handler selects every row, dossiq SHALL state in words whether the
selection is the current page or every row matching the search, and SHALL
state the number. Moving from the page to the whole result SHALL be a
separate, deliberate act.

#### Scenario: a handler knows whether they have 25 or 400
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a search matching four hundred cases, showing twenty-five
- **WHEN** the handler selects all on the page
- **THEN** the product SHALL say twenty-five on this page
- **AND** SHALL offer to select all four hundred as a separate act

### Requirement: A departed handler's caseload is released through the same job (REQ-BLK-05)

Releasing the caseload of a handler who left or is absent SHALL build a
selection and hand it to the same bulk job, with the same justification
requirement. `SubstitutionController` SHALL NOT iterate over cases itself.

#### Scenario: a handler leaves and their work is released
@e2e tests/e2e/bulk-actions-report-progress.spec.ts

- **GIVEN** a handler with forty open cases who has left
- **WHEN** a coordinator releases their caseload with a justification
- **THEN** the release SHALL run as a job reporting per row

### Requirement: A case shows who holds which right, and where the grant came from (REQ-CGP-01)

A case SHALL be able to show who holds which right on it and the source of
each grant, read from openregister's provenance. dossiq SHALL NOT compute
an effective permission, SHALL NOT store a copy of a grant, and SHALL NOT
summarise the provenance into a value of its own.

#### Scenario: an auditor asks who could open this dossier
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a case whose grants come from a role, a group and a share
- **WHEN** an authorised reader opens its access panel
- **THEN** each holder SHALL be listed with the source of their grant

#### Scenario: dossiq computes nothing
@e2e exclude a structural scan of lib/, not a journey: the class whose existence it forbids has no page to open. tests/Unit/Architecture/NoSecondPermissionEvaluatorTest.php

- **GIVEN** the dossiq tree
- **WHEN** it is read for an effective-permission evaluator
- **THEN** none SHALL exist

### Requirement: A refusal names the rule that refused (REQ-CGP-02)

When an act on a case is refused, dossiq SHALL show the rule that refused
it, and SHALL NOT show only a status code. `CaseActionProvider` SHALL keep
answering which actions the calling user may take, and SHALL read
openregister's effective grants as well as its own guards.

#### Scenario: a handler is told why, not just no
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a handler without the right to close a case
- **WHEN** they try to close it
- **THEN** the refusal SHALL name the rule that refused

#### Scenario: the action list still answers up front
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a handler opening a case
- **WHEN** the case is returned
- **THEN** the actions they may take SHALL be returned with it
- **AND** an action they may not take SHALL NOT be offered

### Requirement: Case-type rights are declared per department, role and confidentiality (REQ-CGP-03)

A case type SHALL declare its rights as a matrix of department by role,
separately per confidentiality level. Confidentiality SHALL be a dimension
of the declaration and SHALL NOT be folded into a role name.

#### Scenario: a department may see the ordinary cases and not the confidential ones
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a case type granting a department read at the ordinary level only
- **WHEN** a member of that department lists cases of that type
- **THEN** the confidential ones SHALL NOT be listed

#### Scenario: no role name carries a confidentiality level
@e2e exclude the declared role vocabulary is read from the shipped register definitions, which no browser reaches. tests/Unit/Settings/CaseTypeRightsMatrixTest.php

- **GIVEN** the declared roles
- **WHEN** their names are read
- **THEN** none SHALL encode a confidentiality level

### Requirement: A group of case types is granted once (REQ-CGP-04)

Case types SHALL be groupable, and a right SHALL be grantable on the group
so that every type in it inherits the grant. Inheritance SHALL be
openregister's, and dossiq SHALL NOT re-apply a group grant to each type.

#### Scenario: a samenwerkingsverband grants once
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a group holding thirty case types and one grant on the group
- **WHEN** a member opens a case of any of them
- **THEN** the grant SHALL apply

#### Scenario: adding a case type to the group needs no second grant
@e2e tests/e2e/case-grants-name-their-source.spec.ts

- **GIVEN** a granted group
- **WHEN** a new case type joins it
- **THEN** the grant SHALL apply to the new type without a further act

### Requirement: Every row of the access panel names the rule behind it (REQ-CGP-05)

The access panel SHALL read the permission set openregister publishes for
the case itself, and SHALL show each holder with the verbs they hold and
the rule behind each one: the level the rule is written at, the role it
arrived through, and whether the verb is in the published catalogue.

A verb the catalogue does not publish SHALL be shown as undeclared rather
than dropped. dossiq SHALL NOT subtract a deny from a grant, and SHALL NOT
fill in a rule openregister did not report.

A caller who may read the case but may not review its access SHALL be told
so, and that refusal SHALL NOT be rendered as a case with no rules on it.

#### Scenario: an auditor sees the rule, not only the holder
@e2e tests/e2e/case-grants-history-and-scope.spec.ts

- **GIVEN** a case whose read is granted through a role written at the schema level
- **WHEN** an authorised reader opens its access panel
- **THEN** the row SHALL name the role and the level the rule is written at

#### Scenario: a verb outside the catalogue is shown as undeclared
@e2e exclude the catalogue is read by the shaping function, and an undeclared verb needs a register that ships one. tests/vitest/caseAccessPanel.spec.js

- **GIVEN** a grant naming a verb the catalogue does not publish
- **WHEN** the panel lists it
- **THEN** the row SHALL say the verb is not declared

#### Scenario: a reader without the right to review access is told so
@e2e tests/e2e/case-grants-history-and-scope.spec.ts

- **GIVEN** a reader who may open the case but holds no manage right on it
- **WHEN** they open its access panel
- **THEN** the panel SHALL say they may not review access here
- **AND** the panel SHALL NOT report that no rule holds on the case

### Requirement: The panel answers who held a right on a past date (REQ-CGP-06)

A reader SHALL be able to ask the access panel for the set as it stood at a
named moment, read from openregister's history of the object. The answer
SHALL name who set the grant and which change took it away afterwards.

A moment openregister cannot answer for SHALL be reported as unanswered.
It SHALL NOT be shown as a moment at which nobody held anything.

#### Scenario: an auditor asks who could open this dossier in March
@e2e tests/e2e/case-grants-history-and-scope.spec.ts

- **GIVEN** a case whose grants changed since March
- **WHEN** a reader asks the panel for the set as it stood in March
- **THEN** the holders of that date SHALL be listed with who set them

#### Scenario: a date the trail does not reach says so
@e2e exclude a trail shorter than the question needs a register seeded months back, which no run has. tests/vitest/caseAccessPanel.spec.js

- **GIVEN** a case whose audit trail starts after the date asked about
- **WHEN** the panel reports that date
- **THEN** it SHALL say the set is unanswered for that moment

### Requirement: A grant that ends, or that reaches one area, says so (REQ-CGP-07)

A grant carrying an end SHALL be shown with the moment it ends, and a
grant confined to named registers or schemas SHALL be shown with the area
it reaches. dossiq SHALL read both from the rule openregister reported and
SHALL NOT decide whether such a grant still answers.

#### Scenario: a grant that runs out names its last day
@e2e tests/e2e/case-grants-history-and-scope.spec.ts

- **GIVEN** a grant written to end on a named date
- **WHEN** the panel lists it
- **THEN** the row SHALL name that date

#### Scenario: a delegated administrator's area is on the row
@e2e exclude the area is a property of the rule the panel renders, asserted on the shaping function. tests/vitest/caseAccessPanel.spec.js

- **GIVEN** a manage grant confined to one register
- **WHEN** the panel lists it
- **THEN** the row SHALL name that register

### Requirement: A case type may say when a right it grants ends (REQ-CGP-08)

A row of a case type's rights matrix MAY declare when the grant it
produces ends, written in the key and the format openregister reads, so
that no translation stands between the declaration and the rule.

The declaration SHALL be optional, and a row without it SHALL grant
without an end.

#### Scenario: a waarnemer is granted until the holiday ends
@e2e exclude the declared vocabulary is read from the shipped register definitions, which no browser reaches. tests/Unit/Settings/CaseTypeRightsMatrixTest.php

- **GIVEN** a rights row declaring the date its grant ends
- **WHEN** the case type is saved
- **THEN** the declaration SHALL be kept in openregister's own spelling

#### Scenario: a row without an end grants without one
@e2e exclude the same declaration read, with nothing on screen to open. tests/Unit/Settings/CaseTypeRightsMatrixTest.php

- **GIVEN** a rights row that declares no end
- **WHEN** the case type is saved
- **THEN** the row SHALL remain valid

### Requirement: The lawful-purpose clock and the archive clock are kept apart (REQ-CRW-03)

A case SHALL carry a lawful-purpose end date and an archive retention date
as two separate, labelled values. Neither SHALL be derived from the other,
and dossiq SHALL NOT apply one rule to both.

#### Scenario: a case whose purpose ended is still archived
@e2e exclude {retired 25 Nov 2026 (cases-are-archival-no-delete 4.2): cases are archival, a delete answers 403 and the deleted lens is gone; this requirement leaves with that change}

- **GIVEN** a case whose lawful purpose has ended and whose retention runs to 2034
- **WHEN** the case is read
- **THEN** both dates SHALL be shown, labelled and different

#### Scenario: one rule does not set both dates

- **GIVEN** a case type's retention configuration
- **WHEN** the lawful-purpose date is set
- **THEN** the archive retention date SHALL be unchanged

### Requirement: A split divides a case rather than duplicating it (REQ-CM-50)

Splitting a case SHALL open a second, separately numbered case and SHALL
move the documents, parties and tasks the handler chose. A moved item SHALL
leave a reference in the original case, so the original file still reads as
a whole. Splitting SHALL NOT copy the whole file to both cases.

#### Scenario: A document goes to one half and not the other
@e2e tests/e2e/case-split-from-the-page.spec.ts

- **GIVEN** a case with four documents and two parties
- **WHEN** a handler splits it, choosing two documents and one party for the new case
- **THEN** the new case SHALL hold those two documents and that party
- **AND** the original SHALL hold the other two documents and the other party
- **AND** the original SHALL show a reference to what moved

#### Scenario: A party relevant to both halves stays on both
@e2e exclude unit; CaseSplitServiceTest

- **GIVEN** a case with a party the handler marks as relevant to both halves
- **WHEN** the case is split
- **THEN** the party SHALL be present on both cases with its role intact

### Requirement: The split is related in both directions (REQ-CM-51)

A split SHALL write a typed relation on both cases, so each names the other
without a query. The relation SHALL be one of the types dossiq already
stores; a split SHALL NOT invent a private link.

#### Scenario: Both cases name each other
@e2e tests/e2e/splitting-a-case-and-its-incidents.spec.ts

- **GIVEN** a case split in two
- **WHEN** either case is opened
- **THEN** its Related tab SHALL name the other case and say the relation came from a split

### Requirement: A case type declares what a split may divide (REQ-CM-52)

A case type SHALL declare whether documents, parties and tasks may be
divided, defaulting to all three. A split of something the case type does
not allow SHALL be refused, and the refusal SHALL name the rule that refused
it.

#### Scenario: A case type that forbids dividing documents
@e2e tests/e2e/splitting-a-case-and-its-incidents.spec.ts

- **GIVEN** a case type declaring that documents may not be divided
- **WHEN** a handler tries to move a document to the new case
- **THEN** the attempt SHALL be refused
- **AND** the refusal SHALL name the case-type rule

### Requirement: A case holds several dated incidents (REQ-CM-53)

A case SHALL be able to hold several `caseIncident` records. Each SHALL carry
the date of the event, the moment it was recorded, the reporter, a
description, an owner, a state and an outcome. An incident SHALL NOT carry a
term or a decision of its own.

#### Scenario: Three reports on one address
@e2e tests/e2e/splitting-a-case-and-its-incidents.spec.ts

- **GIVEN** a case about one address
- **WHEN** three reports are recorded with dates in March, June and September
- **THEN** the case SHALL list three incidents in that order
- **AND** each SHALL show its own reporter and outcome

#### Scenario: A late recording shows its delay
@e2e exclude unit; IncidentServiceTest

- **GIVEN** an incident whose event date is three weeks before the day it was recorded
- **WHEN** the incidents are listed
- **THEN** it SHALL be ordered by the event date
- **AND** the recording delay SHALL be visible

### Requirement: An incident carries its own hand-off (REQ-CM-54)

An incident SHALL carry its own assignee, and reassigning it SHALL NOT
change who holds the case. Open incidents SHALL be countable and filterable
on the work list.

#### Scenario: One report moves to an inspector
@e2e tests/e2e/splitting-a-case-and-its-incidents.spec.ts

- **GIVEN** a case held by an area handler with two open incidents
- **WHEN** one incident is assigned to an inspector
- **THEN** that incident SHALL name the inspector
- **AND** the case SHALL still be held by the area handler

#### Scenario: The work list counts open incidents
@e2e exclude unit over the queue reader; IncidentQueueCountTest

- **GIVEN** five cases holding nine open incidents between them
- **WHEN** the work list is read with the open-incident filter
- **THEN** it SHALL return the five cases
- **AND** the open-incident count SHALL be nine

### Requirement: An attention flag is raised and cleared with a written reason (REQ-MRK-01)

A case SHALL carry an attention flag that is raised with a written reason
and cleared with a written reason. Each act SHALL record who performed it
and when. Neither act SHALL be possible without a reason, and clearing SHALL
NOT delete the raising.

#### Scenario: Clearing without a reason is refused
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** a case flagged as needing attention
- **WHEN** a user clears the flag without writing a reason
- **THEN** the clearing SHALL be refused
- **AND** the flag SHALL still be raised

#### Scenario: Both acts are attributed and kept
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** a case flagged by one handler and cleared by another, both with reasons
- **WHEN** the case is read
- **THEN** both acts SHALL be readable with their reasons, names and moments

#### Scenario: A case flagged four times shows four raisings
@e2e exclude unit; CaseAttentionFlagTest

- **GIVEN** a case raised and cleared four times over a year
- **WHEN** its flag history is read
- **THEN** four raisings and four clearings SHALL be returned
- **AND** no earlier reason SHALL have been overwritten

#### Scenario: The work list filters on the flag
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** three flagged cases among twenty
- **WHEN** the work list is filtered on needing attention
- **THEN** exactly the three SHALL be listed

### Requirement: The case carries an assessed risk level behind its own permission (REQ-MRK-02)

A case SHALL be able to carry a `riskAssessment` with a level, the ground it
rests on, the assessor, the assessment date and a review date. Reading it
SHALL require a permission beyond the permission to read the case, declared
in the platform's field-level vocabulary rather than checked in dossiq code.
The assessment SHALL be available to every domain, not to VTH alone.

#### Scenario: Reading the case does not reveal the level
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** a case with a risk assessment
- **WHEN** a handler without the extra permission opens it
- **THEN** the case SHALL be readable
- **AND** the level, the ground and the assessor SHALL NOT be returned

#### Scenario: The permitted reader sees the assessment and its ground
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** the same case
- **WHEN** a handler with the extra permission opens it
- **THEN** the level, the ground, the assessor and the dates SHALL be readable

#### Scenario: A stale assessment says so

- **GIVEN** an assessment whose review date has passed
- **WHEN** it is read
- **THEN** it SHALL be marked as due for review

#### Scenario: The level feeds impact, not a new priority word

- **GIVEN** a case type whose matrix reads impact from the risk assessment
- **WHEN** the assessed level rises
- **THEN** the derived priority SHALL be recomputed through REQ-PRI-02
- **AND** no priority value outside `low`, `normal`, `high`, `urgent` SHALL be written

### Requirement: The system raises attention markers against a named tab (REQ-MRK-03)

A marker SHALL declare the tab it points at, the condition that raises it
and the condition that clears it. A marker SHALL be raised by the system,
SHALL NOT be per user, and SHALL NOT clear because somebody opened the tab.
It SHALL clear when the condition behind it stops being true.

#### Scenario: A failed scan marks the documents tab
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** a case whose document failed a virus scan
- **WHEN** the case is opened
- **THEN** the Documents tab SHALL carry an attention marker naming the reason

#### Scenario: Opening the tab does not clear the marker
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** the same case
- **WHEN** the handler opens the Documents tab and leaves again
- **THEN** the marker SHALL still be there
- **AND** the per-user unread badge SHALL have cleared, being a different fact

#### Scenario: Handling the work clears the marker
@e2e tests/e2e/markers-and-assessments-on-the-case.spec.ts

- **GIVEN** the same case
- **WHEN** the failed document is removed or replaced
- **THEN** the marker SHALL clear on its own
- **AND** no person SHALL have had to dismiss it

#### Scenario: A marker without a clearing condition is refused
@e2e exclude structural, over the shipped declarations; CaseAttentionMarkerTest

- **GIVEN** a marker declared with a raise condition and no clear condition
- **WHEN** the declarations are validated
- **THEN** the validation SHALL fail naming the marker

### Requirement: A system-raised attention reason is in the reader's language

The reason a system-raised attention marker carries MUST be translated with the app's l10n when the marker is raised,
so a case saved under a Dutch instance or user reads its reason in Dutch. Without l10n the reason MUST stay the English
text.

#### Scenario: Term exceeded on a Dutch instance
@e2e exclude unit; CaseAttentionConditionServiceTest

- GIVEN a case whose deadline has passed and whose status is not final
- AND the app's l10n is Dutch
- WHEN its attention markers are evaluated
- THEN the term-exceeded reason MUST be "De datum waarop over deze zaak besloten moest zijn, is voorbij."

#### Scenario: Several overdue advice requests
@e2e exclude unit; CaseAttentionConditionServiceTest

- GIVEN a case with two advice requests past their date
- WHEN its attention markers are evaluated
- THEN the reason MUST use the plural form for two requests, never "(s)"

### Requirement: A live conversation runs from any case (REQ-LIVE-01)

A handler SHALL be able to start a live conversation from any case, in
Nextcloud Talk, through the same broker the hearing already uses. The
bezwaar hoorzitting SHALL become one configured use of it rather than the
only one. dossiq SHALL ship no calling, no recorder and no signalling of
its own.

#### Scenario: a conversation starts from an ordinary case
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a vergunning case
- **WHEN** a handler starts a conversation from it
- **THEN** a Talk room SHALL be created and linked to the case

#### Scenario: the hoorzitting still works as it did
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a bezwaar with a scheduled video hearing
- **WHEN** the hearing is opened
- **THEN** it SHALL behave as before
- **AND** it SHALL use the same conversation mechanism

#### Scenario: no Talk, no affordance
@e2e tests/e2e/live-conversation-without-talk.spec.ts

- **GIVEN** an instance without the Talk app
- **WHEN** a handler opens a case
- **THEN** no conversation affordance SHALL be offered
- **AND** the case SHALL say why

### Requirement: The conversation is recorded on the case (REQ-LIVE-02)

A conversation SHALL be recorded on the case with the moment it started,
who joined, and how long it lasted. What it produces, a recording, a
transcript or minutes, SHALL become a document on the case. What the
citizen may see of it SHALL be decided by the case type's visibility
declaration, and SHALL NOT be readable in the portal by default.

#### Scenario: who was heard, and when
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a conversation two people joined
- **WHEN** it ends
- **THEN** the case SHALL record the moment, both participants and the duration

#### Scenario: a held conversation reads as the board draws it
@e2e exclude {display only: tests/vitest/conversationRecordLine.spec.js and caseConversationsPanelHostProps.spec.js assert the line, the pill and the footnote}

- **GIVEN** a conversation held on 4 October from 10:30 to 10:42 by Pieter Jansen and Sanne de Vries
- **WHEN** a Dutch handler opens the case's Live conversation card
- **THEN** its row SHALL read "4 okt, 10:30 tot 10:42 · Pieter Jansen en Sanne de Vries · 12 minuten" under the subject
- **AND** the row SHALL carry the status pill "Afgelopen"
- **AND** the card SHALL say under the list what it holds: when each conversation was held, who joined and how long it lasted

#### Scenario: a recording becomes a case document
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a recorded conversation
- **WHEN** it ends
- **THEN** the recording SHALL be a document on the case

#### Scenario: the citizen does not get it by default

- **GIVEN** a recording on a case type that does not declare it visible
- **WHEN** the citizen opens the case in the portal
- **THEN** the recording SHALL NOT be listed

### Requirement: A voice note or a capture attaches to a case or a task (REQ-LIVE-03)

A person SHALL be able to attach a voice note or a screen capture to a case
or to a task, where the platform provides a recorder. It SHALL land as a
case document under the same visibility rules as a conversation recording.
Where the platform provides no recorder, the affordance SHALL be absent
and dossiq SHALL NOT provide one.

#### Scenario: a constatering ter plaatse is a photo and a voice note
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a toezichtzaak
- **WHEN** an inspector attaches a voice note
- **THEN** it SHALL be a document on the case

#### Scenario: a capture on a task follows the task
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** an open task with a capture attached
- **WHEN** the task completes
- **THEN** the capture SHALL be a document on the case

#### Scenario: no recorder, no affordance

- **GIVEN** a platform with no recorder
- **WHEN** a handler opens the case
- **THEN** no capture affordance SHALL be offered

### Requirement: A major case opens one channel with named responders (REQ-LIVE-04)

A case SHALL be declarable major by a permissioned act. Declaring it SHALL
open exactly one working channel and SHALL notify the responders the case
type names, over the notification dialect. The declaration SHALL record who
made it, when, and who was pulled in. A case type whose responders cannot
be resolved SHALL refuse the declaration rather than open an empty
channel.

#### Scenario: a calamiteit is stood up in one act
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a case type naming four responders
- **WHEN** a coordinator declares the case major
- **THEN** one channel SHALL open
- **AND** the four SHALL be notified and recorded

#### Scenario: one channel, not two
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a case already declared major
- **WHEN** a second person declares it major
- **THEN** no second channel SHALL open
- **AND** they SHALL be taken to the existing one

#### Scenario: unresolvable responders refuse the declaration

- **GIVEN** a case type naming a responder group that does not resolve
- **WHEN** a coordinator declares the case major
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the group

#### Scenario: the channel closes with the case and its content stays
@e2e tests/e2e/live-conversation-on-the-case.spec.ts

- **GIVEN** a major case with an open channel
- **WHEN** the case is closed
- **THEN** the channel SHALL close
- **AND** what was said SHALL be filed on the case

### Requirement: A case is handed to another team as a recorded act (REQ-HAND-01)

A case SHALL be handed to another team inside the organisation as a
first-class act, writing the same transfer record the federated transfer
writes, with the team in place of the target organisation. The case SHALL
keep its number, its history, its documents and its running terms. The act
SHALL carry a reason and SHALL record who performed it. A handover to a
team that cannot be resolved SHALL be refused rather than leaving the case
unowned.

#### Scenario: Vergunningen hands a case to Toezicht
@e2e tests/e2e/case-hand-over-from-the-page.spec.ts

- **GIVEN** an open case owned by Vergunningen
- **WHEN** a handler hands it to Toezicht with a reason
- **THEN** the case SHALL be owned by Toezicht
- **AND** its number, history and terms SHALL be unchanged

#### Scenario: the handover joins the custody trail
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a case handed internally and previously transferred from another organisation
- **WHEN** its custody trail is read
- **THEN** both moves SHALL be on the one trail

#### Scenario: an unresolvable team refuses the handover

- **GIVEN** a handover naming a team that does not exist
- **WHEN** it is performed
- **THEN** it SHALL be refused
- **AND** the case SHALL keep its current owner

### Requirement: The receiving team can refuse a handover back (REQ-HAND-02)

A receiving team SHALL be able to refuse a handover with a reason, which
SHALL return the case to the sending team and SHALL be recorded on the
custody trail. A handover nobody has accepted SHALL stay visible to the
sending team as outstanding.

#### Scenario: the wrong team sends it back
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a case handed to Toezicht
- **WHEN** Toezicht refuses it with a reason
- **THEN** the case SHALL return to the sending team
- **AND** the reason SHALL be on the custody trail
- **AND** the transfer record SHALL name who refused it in `rejectedBy` and leave `acceptedBy` empty

#### Scenario: an unaccepted handover does not vanish
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a handover nobody has accepted
- **WHEN** the sending team reads its cases
- **THEN** the case SHALL be listed as an outstanding handover

### Requirement: A doorzending tells the applicant where the case went (REQ-HAND-03)

A handover SHALL declare whether it is a doorzending under Awb 2:3. Where
it is, the applicant SHALL be told that the case moved and to whom,
through the case type's declared automatic moments. Where it is an
internal move within the same bestuursorgaan, no message SHALL be sent to
the applicant.

#### Scenario: the sender is told, per Awb 2:3
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a case handed on as a doorzending
- **WHEN** the handover completes
- **THEN** the applicant SHALL be told the case moved and to whom

#### Scenario: an internal move is not announced
@e2e tests/e2e/case-hand-over-from-the-page.spec.ts

- **GIVEN** a case handed from one internal team to another, not marked a doorzending
- **WHEN** the handover completes
- **THEN** no message SHALL be sent to the applicant

### Requirement: A case may be homed in another application (REQ-HAND-04)

A case SHALL be able to declare that it is homed in another application,
naming the application, the identifier there and a link to it. Such a case
SHALL still carry its type, status, terms and parties, and SHALL appear in
the central list beside the cases dossiq handles. The case page SHALL show
the field "Elders behandeld" in the case's details, reading "Nee" for a case
dossiq handles and the application and the identifier there for an externally
homed case, as the board `DqCase` draws "Elders behandeld: Nee". dossiq SHALL
NOT offer to perform work on an externally homed case.

#### Scenario: one list answers for both kinds
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a generic case and a case homed in a specialist application
- **WHEN** a teamleider reads the case list
- **THEN** both SHALL be listed with their type, status and term

#### Scenario: the externally homed case points at its home
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** an externally homed case
- **WHEN** a handler opens it
- **THEN** the field "Elders behandeld" SHALL name the application and the identifier there
- **AND** it SHALL offer the link

#### Scenario: dossiq does not pretend to hold the work

- **GIVEN** an externally homed case
- **WHEN** a handler opens the lifecycle menu
- **THEN** the acts that perform the work SHALL be disabled
- **AND** the disabled acts SHALL name the application in "Elders behandeld" as the reason

### Requirement: One menu holds every lifecycle act (REQ-LIFE-10)

Every lifecycle act on a case SHALL be reached from one menu on the case
page, drawn from the acts the lifecycle provider publishes. An act the
handler may not perform or the case does not allow SHALL be shown and
disabled with the reason, and SHALL NOT be hidden. The menu SHALL ask the
server before it posts.

#### Scenario: a handler sees what they may do in one place
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case in an open status
- **WHEN** a handler opens the lifecycle menu
- **THEN** it SHALL list every act the provider publishes for that case

#### Scenario: a refused act says why
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case whose guard refuses closing
- **WHEN** a handler opens the menu
- **THEN** Close SHALL be shown and disabled
- **AND** it SHALL carry the guard's own sentence

#### Scenario: an act a handler may not perform is not simply missing
@e2e tests/e2e/case-act-refused-by-role-is-shown.spec.ts

- **GIVEN** a handler without the archiving role
- **WHEN** they open the menu
- **THEN** Archive SHALL be shown and disabled
- **AND** it SHALL say which role is needed

### Requirement: Finish, abort, archive and reopen are four acts (REQ-LIFE-11)

Ending a case SHALL be four separate acts, each with its own permission,
its own recorded reason, and its own archival consequence. Finishing SHALL
require a result. Aborting SHALL record a result that is not a besluit.
Archiving SHALL write the retention rule from the result type. Reopening
SHALL keep the record that the case was ended, with who ended it and when.

#### Scenario: an intrekking is not a granted vergunning
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** an open aanvraag
- **WHEN** a handler aborts it as withdrawn
- **THEN** the case SHALL record an abort with its reason
- **AND** it SHALL NOT record a besluit

#### Scenario: archiving writes the retention rule
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a finished case with a result type carrying an archival period
- **WHEN** a handler archives it
- **THEN** the retention rule SHALL be written from that result type

#### Scenario: reopening keeps the ending in the record
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case finished last month
- **WHEN** a handler reopens it
- **THEN** the case SHALL be open
- **AND** the record SHALL still name who finished it and when

#### Scenario: finishing without a result is refused

- **GIVEN** an open case with no result chosen
- **WHEN** a handler finishes it
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the missing result

### Requirement: A case closes before its phases are complete (REQ-LIFE-12)

A handler SHALL be able to close a case before its phases are complete,
recording the result and which phases were skipped. Every guard protecting
the result SHALL still run. An early close whose result cannot be named
SHALL be refused. A close with a preset outcome SHALL still record its
reason.

#### Scenario: a niet-ontvankelijkverklaring arrives in phase two
@e2e tests/e2e/case-early-close-from-the-menu.spec.ts

- **GIVEN** a case in phase two of five
- **WHEN** a handler closes it as niet-ontvankelijk
- **THEN** the case SHALL close with that result
- **AND** the skipped phases SHALL be recorded

#### Scenario: the guards still run

- **GIVEN** a case whose result guard refuses
- **WHEN** a handler closes it early
- **THEN** it SHALL be refused with the guard's sentence

#### Scenario: a preset outcome still records a reason
@e2e tests/e2e/case-early-close-from-the-menu.spec.ts

- **GIVEN** a quick close with a preset outcome
- **WHEN** a handler uses it
- **THEN** the case SHALL close with that outcome
- **AND** a reason SHALL be recorded

### Requirement: Incompleteness is recorded, not blocked and not hidden (REQ-LIFE-13)

A case SHALL be creatable with required fields knowingly left empty. The
case SHALL then record that it is incomplete and SHALL name which fields
are missing. It SHALL NOT report itself complete, and intake SHALL NOT be
refused. Acts that need the missing data SHALL be refused, naming the
field.

#### Scenario: a phone intake is not lost
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case type with three required fields
- **WHEN** a handler creates a case with one of them empty and confirms
- **THEN** the case SHALL be created
- **AND** it SHALL read incomplete, naming that field

#### Scenario: the incompleteness travels to the list
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** an incomplete case
- **WHEN** the working list is read
- **THEN** the case SHALL be marked incomplete

#### Scenario: an act that needs the field is refused
@e2e tests/e2e/case-early-close-from-the-menu.spec.ts

- **GIVEN** an incomplete case missing the applicant's address
- **WHEN** a handler sends the besluit
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the address

### Requirement: A draft case is private, unclocked and promoted once (REQ-LIFE-14)

A case SHALL be creatable as a draft. A draft SHALL bind no term, SHALL
appear in no working list, count or report, and SHALL be visible only to
its author. Promoting SHALL be one act that binds the term and makes the
case visible. The moment the draft was created SHALL be kept on the case.

#### Scenario: a concept-zaak is not already overdue
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case type with a statutory term
- **WHEN** a handler begins a draft
- **THEN** no term SHALL be bound
- **AND** the draft SHALL NOT be in the working list

#### Scenario: a draft is private to its author
@e2e tests/e2e/case-draft-is-private-to-its-author.spec.ts

- **GIVEN** a draft created by one handler
- **WHEN** another handler searches for it
- **THEN** it SHALL NOT be found

#### Scenario: promoting binds the clock
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a draft case
- **WHEN** its author promotes it
- **THEN** the statutory term SHALL be bound
- **AND** the case SHALL carry the moment the draft was created

### Requirement: A case is held with a reason and a wake date (REQ-LIFE-15)

A handler SHALL be able to put a case on hold, recording a reason and a
date on which it returns. A held case SHALL be marked as held wherever it
is listed and SHALL return to the working queue on its date. A hold SHALL
NOT stop any statutory term.

#### Scenario: a case is parked until a date
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** an open case
- **WHEN** a handler holds it until 1 March with a reason
- **THEN** the case SHALL read held
- **AND** the reason and the date SHALL be recorded

#### Scenario: a hold does not stop the clock
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case with a running statutory term
- **WHEN** it is held
- **THEN** the term SHALL keep running

#### Scenario: it comes back on its date
@e2e tests/e2e/case-hold-comes-back-on-its-date.spec.ts

- **GIVEN** a case held until yesterday
- **WHEN** the working queue is read
- **THEN** the case SHALL be in it

### Requirement: A linked object's title and status are read, never copied (REQ-HINGE-01)

The `caseObject` schema SHALL declare, under `x-openregister-lenses`, a
lens onto the linked object's title and a lens onto its status, both
looking through the property that holds the link. Neither SHALL be a
stored property of the schema. The Objects tab on the case page SHALL
show both.

#### Scenario: the object is renamed in its own register
@e2e tests/e2e/case-objects-hinge.spec.ts

- **GIVEN** a case linked to an object
- **WHEN** the object's title changes in its own register
- **THEN** the Objects tab on the case SHALL show the new title
- **AND** nothing on the case record SHALL have been written

#### Scenario: a lens is refused on write
@e2e tests/e2e/case-objects-hinge.spec.ts

- **GIVEN** a case object read back with its lens properties
- **WHEN** a client sends it back unchanged
- **THEN** the write SHALL be refused with a message naming the lens property

### Requirement: An unreadable lens value says so (REQ-HINGE-02)

Where the reader may not open the linked object, a lens column SHALL
render the value as withheld, in words. It SHALL NOT render it blank, and
it SHALL NOT render the marker object. The reason SHALL be available to a
reader who asks for it.

#### Scenario: a handler without access to the object register

- **GIVEN** a case linked to an object in a register the handler may not read
- **WHEN** the handler opens the Objects tab
- **THEN** the Object column SHALL say that the value is withheld
- **AND** it SHALL NOT be empty

#### Scenario: a case linked to nothing
@e2e tests/e2e/case-objects-linked-to-nothing.spec.ts

- **GIVEN** a case object whose link resolves to no record
- **WHEN** the handler opens the Objects tab
- **THEN** the Object column SHALL be empty
- **AND** it SHALL NOT say the value is withheld

### Requirement: The case-object schema declares how it lists (REQ-HINGE-03)

The `caseObject` schema SHALL declare, under `x-openregister-list`, the
columns a list of case objects shows and the fields it searches. Every
declared column and search field SHALL name a property the schema
declares. The Objects index SHALL show the declared columns, in the
declared order, before any column of its own.

#### Scenario: a generic list over the schema

- **GIVEN** a surface with no page written for case objects
- **WHEN** it reads the schema's list presentation
- **THEN** it SHALL receive the declared columns and search fields
- **AND** `declared` SHALL be true

### Requirement: An object's own page names the cases it carries (REQ-HINGE-04)

A `caseObject` record SHALL be named after the case it belongs to, so the
reverse view on the linked object lists the cases by name. The name SHALL
be taken from the case reference itself rather than from a stored copy of
the case's title, and SHALL be written by the same save that creates the
record. It SHALL fall back to the object identification and then to the
object type, so a record is never unnamed.

#### Scenario: a building with three cases on it
@e2e tests/e2e/case-objects-hinge.spec.ts

- **GIVEN** a building linked to three cases
- **WHEN** a handler opens the building's Referenced by tab
- **THEN** it SHALL list three records
- **AND** each one SHALL carry the title of its case

#### Scenario: the first save names the record
@e2e tests/e2e/case-objects-hinge.spec.ts

- **GIVEN** a case object that has been created and never edited since
- **WHEN** the reverse view on its object is read
- **THEN** the record SHALL already carry its case's title

#### Scenario: a case with no title

- **GIVEN** a case object whose case carries no title
- **WHEN** the record is saved
- **THEN** its name SHALL be the object identification, or the object type

### Requirement: A case location inherits the object's geometry (REQ-HINGE-05)

The `case-location` schema SHALL declare, under
`x-openregister-geo-inheritance`, the reference property it inherits map
features through, and SHALL declare that property. An inherited feature
SHALL name the relation it arrived through and the record it came from. A
location's own feature SHALL outrank an inherited one for the same
purpose, and the inherited one SHALL be marked rather than dropped.

#### Scenario: a case about an address shows the address point
@e2e tests/e2e/case-objects-hinge.spec.ts

- **GIVEN** a case location pointing at a BAG object that holds a point
- **WHEN** the case's map is drawn
- **THEN** it SHALL show that point
- **AND** the point SHALL be marked as inherited, naming the object it came from

#### Scenario: a location that carries its own geometry

- **GIVEN** a case location with its own geometry and an inherited one for the same purpose
- **WHEN** the features are collected
- **THEN** the location's own feature SHALL be returned first
- **AND** the inherited one SHALL be returned marked superseded

### Requirement: The channels a case arrives through are objects (REQ-HINGE-06)

The channels dossiq handles, mail, the portal, the API, the contact
centre and the DSO, SHALL be declared as objects in the `intake-sources`
register. Each SHALL carry a stable slug, a title, a description and the
transport it arrives over. Every channel SHALL be created switched off.

#### Scenario: a fresh install

- **GIVEN** an install with the intake-sources register present
- **WHEN** the repair step runs
- **THEN** five intake sources SHALL exist
- **AND** every one of them SHALL be disabled

#### Scenario: the register is not there yet

- **GIVEN** an install whose OpenRegister has not seeded the intake-sources register
- **WHEN** the repair step runs
- **THEN** it SHALL report that no channel was seeded
- **AND** it SHALL NOT fail the upgrade

### Requirement: An upgrade never switches a channel back on (REQ-HINGE-07)

Where an intake source already exists, the seed SHALL refresh its title,
description, transport and target, and SHALL leave its enabled flag, its
connection, its location, its state and its settings exactly as they are.

#### Scenario: an administrator switched a channel off

- **GIVEN** an intake source an administrator disabled
- **WHEN** the app is upgraded
- **THEN** the source SHALL still be disabled
- **AND** its connection SHALL be unchanged

### Requirement: A complaint number comes from the same counter mechanism (REQ-CNUM-01)

A klachtnummer SHALL be issued by the platform and not counted in dossiq. The
`complaint` schema, kept as the source of the carry-over onto
`klacht-behandeling` cases, SHALL declare `complaintNumber` through
`x-openregister-generated` with its own sequence `complaint`, format
`KL-{year}-{seq:4}` and `resetOn: year`. No dossiq class SHALL count existing
rows to produce one; a complaint filed today is a case and carries the case
number.

**Feature tier**: MVP

#### Scenario: A complaint is filed and carries a KL number
@e2e exclude {no surface files a complaint record any more; the schema declaration is asserted in tests/Unit/Settings/CaseIdentitySchemaTest.php}

- **GIVEN** a complaint record saved to the `complaint` schema
- **WHEN** it is saved
- **THEN** its complaintNumber SHALL match `KL-YYYY-NNNN`

#### Scenario: Deleting a complaint does not hand its number out again
@e2e exclude {the platform counter is the platform's; the declaration is asserted in tests/Unit/Settings/CaseIdentitySchemaTest.php}

- **GIVEN** this year's last complaint is KL-2026-0007
- **WHEN** it is deleted and another complaint is filed
- **THEN** the new complaint SHALL NOT be numbered KL-2026-0007

### Requirement: The picker says what may be divided before the handler chooses (REQ-CM-49)

The split picker SHALL ask the server which parts the case type allows before
it draws, and SHALL offer a part only when the case type allows it. It SHALL
NOT carry a copy of the rule. A case type that allows nothing and a case that
holds nothing of what it allows SHALL read as two different sentences.

#### Scenario: A case type that forbids dividing documents offers no documents

- **GIVEN** a case type whose `splittableParts` names parties and tasks
- **WHEN** the picker is opened on a case of that type
- **THEN** the answer SHALL name parties and tasks and SHALL NOT name documents
- @e2e exclude the offer is computed server-side; asserted in tests/Unit/Service/Cases/CaseSplitDivisiblePartsTest.php::testAForbiddenPartIsNotOffered

#### Scenario: A case type that declares nothing offers all three

- **GIVEN** a case type with no `splittableParts` declaration
- **WHEN** the picker is opened
- **THEN** all three parts SHALL be offered
- @e2e exclude asserted in tests/Unit/Service/Cases/CaseSplitDivisiblePartsTest.php::testACaseTypeThatDeclaresNothingOffersAllThree

#### Scenario: An unreadable case type does not invent a restriction

- **GIVEN** a case whose case type cannot be read
- **WHEN** the picker is opened
- **THEN** all three parts SHALL be offered rather than none
- @e2e exclude a broken reference cannot be staged from a browser; asserted in tests/Unit/Service/Cases/CaseSplitDivisiblePartsTest.php::testAnUnreadableCaseTypeOffersAllThree

#### Scenario: An empty case is not told its case type is the problem

- **GIVEN** a case type that allows all three parts and a case holding none of them
- **WHEN** the picker is opened
- **THEN** it SHALL say the case holds nothing to divide
- **AND** it SHALL NOT say the case type forbids dividing anything
- @e2e exclude two rendered sentences over one manifest-mounted dialog; asserted in tests/vitest/caseSplitPicker.spec.js

### Requirement: dossiq's notification settings are the shared screen

dossiq's notification settings SHALL render `CnNotificationMatrix` rather
than a second implementation of the same screen, so that a handler sees which
of their preferences an administrator has overridden and why.

#### Scenario: an administrator has forced a channel

- **GIVEN** a handler has switched a notice off for themselves
- **AND** an administrator has forced that notice on
- **WHEN** the handler opens their notification settings
- **THEN** the row SHALL be locked
- **AND** it SHALL name who forced it and the reason they gave
- **AND** it SHALL NOT read as a setting the handler made

#### Scenario: an administrator has forced a channel off

- **GIVEN** an administrator has forced a notice OFF
- **WHEN** the handler opens their notification settings
- **THEN** the row SHALL render as off and locked
- **AND** it SHALL NOT be switched on, because a forced row read as "always on"
  would switch on a channel an administrator forbade

#### Scenario: the platform refuses a channel for this recipient

- **GIVEN** the platform refuses a notice for this recipient with a reason
- **WHEN** the handler opens their notification settings
- **THEN** the row SHALL state the rule
- **AND** it SHALL NOT read as a channel the instance has not configured, which
  would send somebody to change a configuration that is not the cause

#### Scenario: a layer nobody answered for

- **GIVEN** the platform returns an effective value and the source that decided it
- **AND** the source is the handler's own override
- **WHEN** the screen renders
- **THEN** the shipped default underneath SHALL NOT be inferred from the
  effective value, because a made-up value would render on a layer the screen
  displays as fact

#### Scenario: the platform has no channel axis

- **GIVEN** the platform answers with one value per notification and no channels
- **WHEN** the screen renders
- **THEN** it SHALL render exactly one column, named for what it is
- **AND** it SHALL NOT fabricate a column per channel, because a handler's
  click would be collapsed onto the single value that exists

#### Scenario: a write the platform refuses

- **GIVEN** a handler changes a setting
- **AND** the platform refuses the write
- **WHEN** the refusal comes back
- **THEN** the screen SHALL say so
- **AND** it SHALL re-read, so the switch shows what the platform stored rather
  than where the click put it

### Requirement: The write actions show on a case that is not archived (REQ-CM-73)
The seven header actions that write to a case (Add party, Link object, Log
contact, Generate document, Record receipt confirmed, Plan follow-up and Remind)
MUST show on a case that carries no archive marker, whether the marker is absent
or null. They MUST stay hidden on an archived case.

#### Scenario: A working case offers its write actions
@e2e exclude The gate is evaluated with the library's own evaluator in archivedGateEvaluates.spec.js, against the `@self` block a live case answered; the coordinator checks the live case page after merge.
- **GIVEN** a case whose `@self` block has no `archived` key
- **WHEN** a case handler opens the case
- **THEN** all seven write actions MUST be offered

#### Scenario: An archived case does not
@e2e exclude Same evaluator test; archived-cases-leave-the-lenses.spec.ts covers the archived page in a browser.
- **GIVEN** a case whose `@self.archived` holds the archive marker
- **WHEN** a case handler opens the case
- **THEN** none of the seven write actions may be offered
- **AND** the Lifecycle menu MUST still be offered, because Restore lives in it

### Requirement: The case carries the role of its status (REQ-CM-74)
The case MUST carry `statusRole`, the role of the status type it sits in,
computed by OpenRegister. A status type without a role MUST leave it empty.

#### Scenario: A case in a status with a role
@e2e exclude A declaration in the register, asserted in simpleCasePage.spec.js; OpenRegister's calculation engine fills it, and the coordinator checks it on a live instance after rematerialising.
- **GIVEN** a Woo request in the status Besluit, whose role is `review`
- **WHEN** the case is saved
- **THEN** `statusRole` MUST read `review`

#### Scenario: A case in a status without a role
@e2e exclude Same declaration test; the expression has no default.
- **GIVEN** a case whose status type declares no role
- **WHEN** the case is saved
- **THEN** `statusRole` MUST be empty

### Requirement: Existing cases get the role of their status (REQ-CM-77)
A repair step MUST give `statusRole` (and, through the same base, `caseTypeIdentifier`) to every existing case whose referred row carries a value the case lacks or holds stale. Because the case schema declares these fields `readOnly`, the step MUST NOT supply the value in its write: it MUST re-save the case unchanged and let OpenRegister's save-time calculation materialise it. It MUST write in system context, MUST write nothing else, MUST be safe to run again, and MUST NOT fail the upgrade when one case refuses.

#### Scenario: An instance with cases from before the field
@e2e exclude A repair step, asserted in BackfillCaseStatusRoleTest against a store fake; the coordinator runs it on a live instance.
- **GIVEN** a case saved before `statusRole` existed, in a status whose role is `intake`
- **WHEN** the repair step runs
- **THEN** the case MUST carry `statusRole` `intake`
- **AND** a second run MUST write nothing

#### Scenario: The materialised field is readOnly
@e2e exclude A repair step, asserted in BackfillCaseTypeIdentifierTest against a store that refuses a changed readOnly value and materialises on save, as OpenRegister does.
- **GIVEN** a Woo case without `caseTypeIdentifier`, and a store that refuses "Cannot modify readOnly property: caseTypeIdentifier" when a write changes it
- **WHEN** the repair step runs
- **THEN** the write MUST NOT carry `caseTypeIdentifier`
- **AND** the case MUST carry `caseTypeIdentifier` `woo-verzoek` and count as filled

#### Scenario: One case refuses
@e2e exclude Asserted in BackfillCaseStatusRoleTest.
- **GIVEN** two cases to fill, one of which the store refuses
- **WHEN** the repair step runs
- **THEN** the other case MUST be filled
- **AND** the output MUST count one filled and one failed

### Requirement: The simple case page puts its actions on four levels (REQ-CM-75)
In the simple structure the case page MUST show one next-step button that
follows `statusRole`, three quick actions, and a More menu grouped as Case,
Publication and Dossier with the admin actions last and for administrators
only. Refresh and the help links MUST NOT be in that menu. Every one of the 25
header actions MUST stay reachable. The full structure MUST keep the page
unchanged.

#### Scenario: A Woo request in handling
@e2e exclude Needs a live instance on library 2.60.0 with rematerialised cases; the overlay, the stage logic and the grouping are asserted in simpleCasePage.spec.js with the library's own resolvers.
- **GIVEN** the simple structure and a Woo request whose status role is `in-progress`
- **WHEN** a handler opens the case
- **THEN** the page MUST show the card "What now? Handle the case" with its checklist
- **AND** the button Next step MUST open the Lifecycle dialog
- **AND** Send digital post, Generate document and Log contact MUST be visible buttons

#### Scenario: A case in intake that already has a handler
@e2e exclude Found on the live check of 5 October 2026 and asserted in simpleCasePage.spec.js: every stage with a card has a button without a condition a working case can fail.
- **GIVEN** the simple structure and a case in a status with role `intake` that has a handler
- **WHEN** the handler opens the case
- **THEN** the what-now card MUST show the button Next step

#### Scenario: A case whose status has no role
@e2e exclude Asserted in simpleCasePage.spec.js with the library's stage resolver.
- **GIVEN** the simple structure and a case with an empty `statusRole`
- **WHEN** a handler opens the case
- **THEN** the page MUST show no what-now card and no stage button
- **AND** Lifecycle MUST be the first entry of the More menu

#### Scenario: A handler does not see admin actions
@e2e exclude Asserted in simpleCasePage.spec.js with the library's grouping function.
- **GIVEN** the simple structure and a handler who is not an administrator
- **WHEN** they open More on a case
- **THEN** Inspect raw data and Inspect flow runs MUST NOT be listed
- **AND** Change type or version MUST be listed when the permission endpoint
  answers `mayRebind`, exactly as in the full structure

#### Scenario: The full structure
@e2e exclude An equality between the built page and the manifest, asserted in simpleCasePage.spec.js.
- **GIVEN** the full structure
- **WHEN** the case page is built
- **THEN** its config MUST equal the manifest's

### Requirement: The simple case page shows five tabs and More (REQ-CM-76)
In the simple structure the tab strip MUST show Overview, Documents, Contact,
Tasks and History, and MUST keep every other tab under More.

#### Scenario: Thirteen tabs become five and More
@e2e exclude Asserted in simpleCasePage.spec.js; the strip's rendering is library behaviour.
- **GIVEN** the simple structure
- **WHEN** a handler opens a case
- **THEN** the strip MUST show the five tabs in that order
- **AND** More MUST list the other eight
<!-- Folded 2026-10-10 from archive 2026-09-20-columns-follow-the-case-type, whose archive step folded nothing. -->

### Requirement: The case list shows the columns of the type you picked (REQ-CM-70)

You pick a case type in the sidebar and the list shows what that type needs.
`#Cases` SHALL let each `caseType` scope of its `folderSidebar` declare
`columns`, and SHALL render those columns while that scope is selected. A
scope that declares no `columns` SHALL inherit the page's columns, and the
All types folder SHALL always show the page's columns.

The declaration SHALL live on the case type RECORD, in its `x-index` block,
and not in `src/manifest.json`. dossiq's folder sidebar is
`source: "register"` over `caseType`, so it has no manifest folder entries to
declare on; for a register-derived folder list the library reads the same
three keys off each row. `x-index` SHALL therefore be a declared property of
the `caseType` schema, because OpenRegister's magic mapper is a whitelist by
omission: an undeclared key is answered 200 and stored nowhere, which reads
on screen as a case type that simply has no columns of its own.

A scope SHALL only select from the columns the page declares. The page
decides which columns exist; the scope decides which of them it shows and in
what order. A column a scope names that the page does not carry is dropped by
the library rather than rendered empty, so the page SHALL declare every
column any case type asks for.

#### Scenario: A permit shows its expiry date
@e2e tests/e2e/columns-follow-the-case-type.spec.ts

- **GIVEN** the Cases page with a case type scope declaring the columns case
  number, title, decision date and expiry date
- **WHEN** you pick that case type in the folder sidebar
- **THEN** the list header SHALL show those four columns
- **AND** it SHALL NOT show the page's default columns

#### Scenario: All types returns to the page columns
@e2e tests/e2e/columns-follow-the-case-type.spec.ts

- **GIVEN** a case type scope with its own columns is selected
- **WHEN** you pick All types
- **THEN** the list header SHALL show the page's columns again

#### Scenario: A silent scope inherits
@e2e exclude Manifest resolution, covered by vitest.

- **GIVEN** a case type scope that declares no `columns`
- **WHEN** you pick it
- **THEN** the list SHALL show the page's columns

### Requirement: A scope may order and search on its own fields (REQ-CM-71)

A `caseType` scope MAY declare `defaultSort` and `searchFields` beside its
`columns`. While that scope is selected the list SHALL order by the scope's
`defaultSort` and SHALL search the scope's `searchFields`. Both SHALL fall
back to the page's when the scope is silent. The key is `defaultSort`, which
is what `resolveScopeLayout` reads; a scope spelling it `sort` is a scope
that declares no order, silently.

#### Scenario: A handhavingszaak orders by its decision date
@e2e tests/e2e/columns-follow-the-case-type.spec.ts

- **GIVEN** a handhaving scope declaring `defaultSort` on `besluitdatum`,
  descending
- **WHEN** you pick it
- **THEN** the first row SHALL be the case decided most recently

### Requirement: A column names a property the case type carries (REQ-CM-72)

A scope column SHALL name a property declared on that case type. A manifest
declaring a column no case type property answers to SHALL fail the manifest
test, so an empty column cannot reach a page.

#### Scenario: An unknown column fails the test, not the page
@e2e exclude Manifest validation, covered by vitest.

- **GIVEN** a scope declaring a column named `vervaldatum` on a case type with
  no such property
- **WHEN** the manifest test runs
- **THEN** it SHALL fail naming the scope and the column

### Requirement: A case detail page locks the case it shows

When a person opens a case detail page, the page SHALL send its lock request
to OpenRegister with the real register, schema slug and case id in the URL.
It SHALL send no lock request before all three are known.

#### Scenario: Opening a case

- **GIVEN** a case in the dossiq register
- **WHEN** the person opens its detail page
- **THEN** the lock request goes to `/apps/openregister/api/objects/<register>/<schema>/<case id>/lock`
- **AND** the URL holds no function text and OpenRegister does not answer 404

#### Scenario: The page passes getters

- **GIVEN** the detail page passes the register, schema and id as getter functions
- **WHEN** the lock is acquired
- **THEN** the URL holds the values the getters return, not their source

### Requirement: Case ownership is a dated chain of holdings (REQ-CUS-01)

A case SHALL carry a `caseCustody` record for every period it was held. Each
holding SHALL name the organisation unit, the handler where there is one,
the moment it began, the moment it ended, the reason for the move and who
made it. A case SHALL have exactly one open holding at any moment.

#### Scenario: A transfer closes one holding and opens the next
@e2e tests/e2e/custody-and-handover-of-a-case.spec.ts

- **GIVEN** a case held by unit A since 3 March
- **WHEN** it is transferred to unit B on 12 April
- **THEN** the holding by unit A SHALL be closed on 12 April
- **AND** an open holding by unit B SHALL begin on the same moment
- **AND** the reason and the person who moved it SHALL be recorded on the new holding

#### Scenario: Who held the case in March is a query
@e2e exclude unit over the reader; CaseCustodyQueryTest

- **GIVEN** a case transferred three times in a year
- **WHEN** the custody is read for 15 March
- **THEN** exactly one unit SHALL be returned
- **AND** the answer SHALL come from the custody record, not from the audit diff

#### Scenario: A case is never held by nobody
@e2e exclude unit; CaseCustodyChainTest

- **GIVEN** any case in the system
- **WHEN** its holdings are read
- **THEN** exactly one SHALL be open
- **AND** the holdings SHALL cover the case's life without a gap

### Requirement: A colleague may ask the holder for a case (REQ-CUS-02)

A user SHALL be able to request a case from the person or unit holding it,
with a reason. The request SHALL reach the holder as a task. The holder
SHALL accept or refuse, and a refusal SHALL carry a reason. Both answers
SHALL be recorded on the case.

Who may answer for a unit SHALL be decided per case: whoever has mutation
access on the case may accept or refuse, and asking needs read access
(decision 168). There is no separate action registry for this answer.

#### Scenario: Only someone who may change the case answers the request

- **GIVEN** a takeover request on a case
- **WHEN** a user with read access but no mutation access tries to accept it
- **THEN** the answer SHALL be refused with HTTP 403
- **AND** the case SHALL stay where it is

#### Scenario: The holder refuses with a reason
@e2e tests/e2e/custody-and-handover-of-a-case.spec.ts

- **GIVEN** a case held by a handler
- **WHEN** a colleague requests it and the holder refuses, giving a reason
- **THEN** the case SHALL stay with the holder
- **AND** the refusal and its reason SHALL be readable on the case

#### Scenario: Accepting moves the case and writes the next holding
@e2e tests/e2e/custody-and-handover-of-a-case.spec.ts

- **GIVEN** the same request
- **WHEN** the holder accepts
- **THEN** the case SHALL move to the asker through the ordinary transfer path
- **AND** a new holding SHALL open naming the asker

#### Scenario: An unanswered request escalates to the unit
@e2e exclude time-dependent; unit over the timer-fired listener, CaseTakeoverEscalationTest

- **GIVEN** a takeover request older than the period the case type declares
- **WHEN** the period passes with no answer
- **THEN** the request SHALL go to the unit holding the case
- **AND** it SHALL NOT expire unanswered

### Requirement: A recorded decision is listed on its case (REQ-CM-81)

When a decision is recorded for a case from its document assessments, the case's `decisions` SHALL list it, once, alongside any decision listed before. Failing to update the case SHALL NOT undo the decision.

#### Scenario: The checklist ticks after the decision
@e2e exclude {asserted in tests/Unit/Service/DecisionDocument/AssessedDecisionTest.php against an in-memory register; the checklist reads the field it fills}

- **GIVEN** a case in its decision stage with every document assessed
- **WHEN** the handler records the decision
- **THEN** the case's `decisions` SHALL contain the new decision
- **AND** the next-step item "Record the decision" SHALL read done

### Requirement: A read or write with nobody signed in runs as the system (REQ-CM-83)

When dossiq reads a case type or writes a timeline entry with nobody signed in (an install, an import, an occ command, cron), it SHALL do so as the system. A request with a signed-in user SHALL run with that user's rights.

#### Scenario: The example set installs without anonymous refusals
@e2e exclude {occ-time behaviour; asserted in tests/Unit/Service/Support/BackgroundReadsRunAsSystemTest.php and CaseTimelineTest with an object service that refuses anonymous reads}

- **GIVEN** an instance installing an example set through occ
- **WHEN** a case is created and its case type and timeline are read
- **THEN** no "User 'Anonymous' does not have permission" line SHALL be logged by dossiq

#### Scenario: A handler is never elevated
- **GIVEN** a signed-in handler
- **WHEN** the same read runs in their request
- **THEN** it SHALL run with the handler's own rights

### Requirement: The case page shows labels and names, not codes (REQ-CM-82)

The case page SHALL show every enum value of the case it displays through a label in the reader's language, SHALL read a configured widget text through the app catalogue, and the Files tab SHALL show each file's name.

#### Scenario: A Dutch reader reads the derived priority
@e2e exclude {a register declaration; asserted in tests/Unit/Settings/CaseEnumLabelsTest.php}

- **GIVEN** a case whose `priorityDerived` is `normal`, on an nl_NL instance
- **WHEN** the handler opens the case
- **THEN** the field SHALL read "Normaal"

#### Scenario: The Files tab names its files
@e2e exclude {asserted against the library's own column normaliser in tests/vitest/filesTabColumns.spec.js}

- **GIVEN** a case with two documents in its folder
- **WHEN** the handler opens the Files tab
- **THEN** each row SHALL show the file's name

### Requirement: The case page shows words, not raw values

The case page SHALL show the initiator type as a translated label, and SHALL NOT count days overdue on a case in its final status.

#### Scenario: A company initiator
- **GIVEN** a case with `initiatorType: company`
- **WHEN** a Dutch handler opens the case page
- **THEN** the initiator type SHALL read "Bedrijf"

#### Scenario: A closed case past its deadline
- **GIVEN** a case with `isFinalStatus: true` whose deadline passed 24 days ago
- **WHEN** a Dutch handler opens the case page
- **THEN** the deadline tile SHALL read "Afgehandeld" and SHALL NOT read "24 dagen te laat"

@e2e exclude Configuration over library widgets; tests/vitest/caseSettledAndInitiatorLabels.spec.js checks the declarations and the Dutch labels, and nextcloud-vue's own tests cover the rendering.

### Requirement: A case's payment state reads as words

Every value of a case's `paymentState` SHALL carry a label with a Dutch translation.

#### Scenario: a case type without fees
- **GIVEN** a case whose payment state is `notRequired`
- **THEN** Termijn en betaling reads "Betaalstatus: Geen leges voor dit zaaktype"

### Requirement: The term row reads in words with the extension the case type allows

A case SHALL carry its type's extension period (`statutoryExtension`). The Termijn en betaling card SHALL label the term "Wettelijke termijn" and read it in words with that extension, and SHALL label the payment check "Laatst gecontroleerd".

#### Scenario: a Woo case
- **GIVEN** a Woo case whose type has a term of P28D and an extension of P14D
- **THEN** the card reads "Wettelijke termijn: 4 weken, te verdagen met 2"

### Requirement: A case type lists the fields its request card shows

A case type MAY list `requestFields`, the facts entries the request card on a case's Overview shows. When the list is empty the card SHALL show the case description.

#### Scenario: a Woo request
- **GIVEN** the Woo type lists the request's scope, its period and the kinds of document
- **THEN** the request card reads "Alle adviezen en mails …" with the pills "Periode 2025 tot en met 2026" and "Correspondentie, Rapporten"

#### Scenario: a case type without request fields
- **THEN** the request card shows the case description

### Requirement: A view on my own cases reads "Mijn zaken"

The Cases page SHALL name the assignee value `@me` "My cases" on its own in a saved view's summary.

#### Scenario: Termijn deze week
- THEN its summary reads "Mijn zaken, termijn binnen 7 dagen"

### Requirement: Finishing or aborting a case picks its result from the case type (REQ-CM-80)

The Finish and Abort acts SHALL offer the results a case of this case type can close with, including those a parent case type contributes, as a picker. The lifecycle dialog SHALL NOT ask for a result as free text. A close that names a result which is not one of the case type's results SHALL be refused with HTTP 422 and a sentence in the reader's language, before the case or a result row is written.

#### Scenario: Finish offers the case type's results
@e2e exclude {the picker is asserted in tests/vitest/finishingPicksAResult.spec.js and was checked on the rehearsal instance; no e2e fixture case type carries results}

- **GIVEN** a case whose case type (or its parent) declares the results "Toegewezen" and "Deels toegewezen"
- **WHEN** the handler opens Volgende stap and chooses Afronden
- **THEN** the form SHALL offer "Toegewezen" and "Deels toegewezen" in a picker
- **AND** the form SHALL NOT offer a free text field for the result

#### Scenario: An unknown result is refused, not failed
@e2e exclude {a server refusal asserted in tests/Unit/Service/Transitions/CaseResultWriterTest.php}

- **GIVEN** a case type with results
- **WHEN** a client posts finish with `resultTypeId` "Deels toegewezen"
- **THEN** the server SHALL answer 422 with error `result-type-unknown`
- **AND** the message SHALL be in the reader's language
- **AND** no result row SHALL be written

### Requirement: The hand-over list reads a team's description from its organisation role

An organisation role SHALL be able to carry a short description, and the hand-over dialog SHALL show it under the team
whose Nextcloud group the role names.

#### Scenario: DqHandOver

- **WHEN** the organisation role for group "Juridische zaken" carries "bezwaar, beroep en Woo-advies"
- **THEN** the team reads that line, after its member count where the viewer may read it

### Requirement: The lifecycle dialog's acts start and end on the dialog body's padding

The lifecycle dialog's list of acts SHALL add no padding of its own.

#### Scenario: next step dialog
- **THEN** the first act starts 22px under the subtitle and the footer 20px under the last act

### Requirement: The lifecycle dialog's title stays clear of its close button (REQ-CM-78)

The dialog that lists what a handler can do with a case SHALL be wide enough that
its title does not run under the dialog's close button.

#### Scenario: The title clears the close button
@e2e exclude {a geometry check between two library-drawn elements; the size is asserted in tests/vitest/caseTransitionOutcome.spec.js and the result is checked on the live instance with a screenshot}

- **GIVEN** a case page
- **WHEN** the handler opens Meer and then Levensloop
- **THEN** the dialog title SHALL not overlap the close button

### Requirement: A person can switch e-mail on per notification

dossiq's per-person notifications SHALL declare e-mail as an opt-in channel. The personal notification settings SHALL draw one column per channel the platform names for the notifications, e-mail unchecked until the person checks it, and a change SHALL write the row's full channel set.

#### Scenario: Switch e-mail on
- GIVEN "A case is assigned to me" with Nextcloud on and e-mail off
- WHEN the person checks its "Per e-mail" cell
- THEN the preference stored is enabled with channels nc-notification and email

### Requirement: Following and recently opened are lenses and tiles (REQ-FAV-03)

The Cases index SHALL offer a Following chip and a Recently opened chip, each narrowing the list through OpenRegister's own lens rather than a dossiq query. The Dashboard SHALL carry a Cases you follow tile and a Recently opened tile over the same two lenses, each linking through to the matching chip. There SHALL be no Favourites chip and no favourites tile.

**Feature tier**: MVP

#### Scenario: The Following chip lists what you follow, quiet follows included
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case you follow with notifications off and a case you stopped following
- **WHEN** you pick the Following chip on Cases
- **THEN** the list SHALL hold the first case and not the second

#### Scenario: The Recently opened chip leads with the last case you read
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** three cases you opened, the last of them case C
- **WHEN** you pick the Recently opened chip on Cases
- **THEN** case C SHALL be the first row

#### Scenario: The dashboard tiles show the same two lists
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case you follow and a case you opened
- **WHEN** you open the Dashboard
- **THEN** the Cases you follow tile SHALL show
- **AND** the Recently opened tile SHALL show

### Requirement: The case page shows one Follow control (REQ-CM-40a)

`#CaseDetail` SHALL show exactly one Follow control: the platform's follow toggle
beside the case title, with its notifications switch while you follow. The banner
row SHALL NOT carry a second Follow control. The Follow row action on the case
lists and the Followers section on the People tab SHALL stay.

#### Scenario: The case page shows one Follow control
@e2e tests/e2e/case-followers.spec.ts

- **GIVEN** a case you do not follow
- **WHEN** you open the case page
- **THEN** there SHALL be one Follow control, beside the case title
- **AND** the banner row SHALL show no Follow control

#### Scenario: The bell belongs to the one control
@e2e tests/e2e/case-number-and-favourites.spec.ts

- **GIVEN** a case you follow
- **WHEN** you press the bell beside the Follow control and reload
- **THEN** the case SHALL still be followed
- **AND** the bell SHALL read notifications off

### Requirement: An action on the case page answers with a card notice

An action endpoint a case page card calls SHALL answer its result as a `notice` `{ variant, role, title, text }`
the card shows in place of a toast: `role` is `alert` for an error and `status` otherwise, and the texts are in the
reader's language. A task is cancelled through the task engine only, behind the write guard on the task's own case.

#### Scenario: Task completed

- **WHEN** a handler completes the task "Documenten beoordelen"
- **THEN** the answer carries a success notice titled "Taak Documenten beoordelen afgerond."

#### Scenario: Cancel refused by the engine

- **WHEN** a handler cancels a task the engine will not cancel
- **THEN** the answer is 409 with an error notice titled "Annuleren geweigerd voor <task>:" and the engine's reason as
  its text
- **AND** the task stays open

#### Scenario: Cancel without write access

- **WHEN** a signed-in user without write access on the task's case cancels it
- **THEN** the answer is 403 and the engine is not asked

### Requirement: A reader who is not the handler can claim the case to edit it

The case page SHALL read the record rights, so its edit controls are off while `@self.can.update` is false. While
`@self.can.update` is false and `@self.can.claim` is true, the banner row SHALL show "Voeg jezelf toe als
behandelaar om te kunnen bewerken" with one button that runs the declared action `claim` on the case and
reads the page again.

#### Scenario: A group member opens a case they do not handle
@e2e tests/e2e/case-claim-banner.spec.ts

- **GIVEN** a case whose `@self.can` is `{ update: false, claim: true }` for the reader
- **WHEN** the reader opens the case
- **THEN** the edit controls are off and the banner offers "Voeg mij toe als behandelaar"
- **AND** pressing it runs `claim` on the case, after which the page follows the new rights

#### Scenario: The handler opens the case
@e2e tests/e2e/case-claim-banner.spec.ts

- **GIVEN** a case whose `@self.can.update` is true for the reader
- **THEN** the banner does not show and every edit control is there

### Requirement: Objects is reached from the Cases menu

The simple profile SHALL list Objects in the Cases part of the menu, at `/objects`. Each row SHALL be one case on an object: the object first, then its type, the case and the status of that case.

#### Scenario: A handler starts at the object
@e2e exclude a menu entry and columns declared in the manifest; objectsIndexLook reads them

- **GIVEN** a building linked to two cases
- **WHEN** a handler opens Objecten under Zaken
- **THEN** the list shows two rows for that building, each with its case, the case number and the status
- **AND** View case opens that row's case

### Requirement: The custody chain reads as rows with the current holder marked

The Archiving tab SHALL draw each holding as a row with the unit's initials, the unit, its period (both ends for a closed holding) and a pill saying whether the unit holds the case now or handed it over.

#### Scenario: a case handed from the KCC to the Woo team
@e2e exclude covered by tests/vitest/caseCustodyPanel.spec.js; the live chain needs example holdings

- **GIVEN** a case held by the KCC from 3 okt 14:10 to 14:18 and since then by Team Woo en informatie
- **WHEN** the handler opens the Archiving tab
- **THEN** the KCC row SHALL read "Van 3 okt 14:10 tot 3 okt 14:18" with the pill "Overgedragen"
- **AND** the Woo row SHALL read "In handen sinds 3 okt" with the pill "Houder nu"
- **AND** the "Overgedragen" pill and the initials SHALL use the soft ink, and a request's "Overdragen" SHALL be a secondary button next to "Houden, met reden"

### Requirement: Drafts stay out of the staff lists until a handler asks for them (REQ-CM-79)

No staff list SHALL show a colleague's draft by default; a reader's own drafts stay in their lists, as OpenRegister keeps them. The exclusion is OpenRegister's: a list, a count and a search leave out every object in the status draft unless the query carries `_drafts`. dossiq SHALL spell that exclusion out on no page and in no lens, so that a list and the count beside it cannot disagree.

The Cases page SHALL carry exactly one chip that asks for drafts, With drafts. Its filter SHALL be the open cases (`isFinalStatus: false`, `statusHiddenInLists: false`) with `_drafts: "any"`, which shows drafts beside the rest. It SHALL NOT be the default chip and SHALL sit behind the overflow chip, beside My drafts.

The chip SHALL change what the list shows and never what the reader may read: a draft the reader has no access to stays out of the list with the chip on.

#### Scenario: A colleague's draft is not in the work list
- **GIVEN** a case in the status draft that a colleague saved and the handler may read
- **WHEN** the handler opens Cases under All
- **THEN** the draft is not in the list and not in its count
- e2e: `tests/e2e/cases-with-drafts.spec.ts` "a draft shows under With drafts only"

#### Scenario: The handler asks for drafts
<!-- @e2e exclude Second half of the e2e above, which picks the chip and reads the same list; the query parameter itself is asserted by caseListLenses.spec.js. -->
- **GIVEN** the same draft
- **WHEN** the handler picks With drafts
- **THEN** the list shows the open cases and the draft among them

#### Scenario: The handler's own draft
<!-- @e2e exclude OpenRegister keeps the caller's own drafts in every list (form-destination, "The owner still sees their own drafts"); proven there. dossiq adds no condition to it. -->
- **GIVEN** a draft the handler saved themselves
- **WHEN** the handler opens Cases under All
- **THEN** their own draft is in the list, with or without the chip

#### Scenario: Somebody else's private draft
<!-- @e2e exclude Access rule of OpenRegister (DraftStatusPolicy), not of this chip; proven there. The chip sends one query parameter, asserted by caseListLenses.spec.js. -->
- **GIVEN** a draft the handler may not read
- **WHEN** the handler picks With drafts
- **THEN** that draft is not in the list

### Requirement: A case that changes hands leaves every list showing it at once (REQ-CM-CLAIM-02)

After a claim, a reassignment, a bulk transition, a read-state change, a follow change or an attention change succeeds, dossiq SHALL announce it as `cn:objects-changed` for register `dossiq` and schema `case` and on the `cn:page:refresh` bus channel, so the index pages and the dashboard lists on screen read their cases again. A refused gesture SHALL announce nothing.

#### Scenario: A claimed case leaves the queue
@e2e exclude mutates a shared instance: claiming rewrites demo data other suites read; covered by caseClaimAction.spec.js
- **GIVEN** an unclaimed case on the Queue page
- **WHEN** a handler claims it from its row
- **THEN** the Queue reads its cases again and no longer shows it

### Requirement: A case carries a per-user read state (REQ-URS-01)

dossiq SHALL render openregister's per-user read state on `#Cases` and
`#Queue`, and SHALL offer mark as read and mark as unread on a case and on
a single message. dossiq SHALL NOT store a read state of its own.

#### Scenario: what moved overnight is visible from the list
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a queue of cases, three of which changed since the handler last looked
- **WHEN** they open the queue
- **THEN** those three SHALL read unread

#### Scenario: a handler puts a case back to unread
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a case the handler has opened
- **WHEN** they mark it unread
- **THEN** it SHALL read unread in the list again

#### Scenario: dossiq stores no read state

- **GIVEN** the dossiq tree
- **WHEN** it is read for a per-user read marker
- **THEN** none SHALL exist

### Requirement: The case page says which of its panels holds the unread thing (REQ-URS-02)

A case SHALL show which of its panels hold something unread, so a handler
sees where to look rather than only that something changed, and reading a
panel SHALL clear that panel's count without clearing the others.

The count is rendered beside the panels rather than on the tab itself.
`CnTabsWidget` draws a label and an icon per tab, takes no badge and does
not emit its tab change, so an app cannot decorate a tab and cannot learn
that one was opened. That affordance belongs in `nextcloud-vue`, where
every list and detail page in the fleet gets it; until it lands, the
gesture that clears a panel is the strip's own, and it makes the same
write opening the tab will make.

#### Scenario: a document waiting on a case is visible from its header
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a case with a newly added document
- **WHEN** a handler opens the case
- **THEN** the case page SHALL name its files as holding something unread

#### Scenario: opening the case does not clear where the unread thing is
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a case whose files hold something unread
- **WHEN** the handler opens the case
- **THEN** the case SHALL read read
- **AND** its files SHALL still read unread

#### Scenario: reading a panel clears its own count and nothing else
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a case whose files read unread
- **WHEN** the handler reads them
- **THEN** the files SHALL no longer read unread

### Requirement: A notification clears when its subject is opened (REQ-URS-03)

When a handler opens the thing a notification was about, that notification
SHALL clear without a separate dismissal.

#### Scenario: doing the work empties the bell
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a notification about a case
- **WHEN** the handler opens that case
- **THEN** the notification SHALL clear
- **AND** no separate dismissal SHALL be asked for

#### Scenario: reading one panel clears only the notices about that panel
@e2e exclude a notice is cleared by the same write that records the read, inside OpenRegister's NotificationClearingService; a browser can drive the write but cannot seed a notice for another user to see cleared. openregister's NotificationClearingServiceTest names both sides.

- **GIVEN** notices about two panels of one case
- **WHEN** the handler reads one of them
- **THEN** only that panel's notices SHALL clear

### Requirement: What makes a case unread is declared per case type (REQ-URS-04)

A case type SHALL declare which changes make a case unread, defaulting to
a status change, a new document and a new message. A change the case type
does not name SHALL NOT make a case unread.

The declaration is enforced where OpenRegister reads it, which is the
`case` schema's `x-openregister-read-state` block: its evaluator resolves
the annotation per schema, never per object. So the block carries the
whole vocabulary a case type may name, and the case type's own list is
the authoring surface over it. Narrowing per case type needs a per-object
hook OpenRegister does not have, and that ask is recorded in this
change's tasks.

#### Scenario: a bulk correction does not light up four hundred rows
@e2e tests/e2e/unread-state-on-the-case.spec.ts

- **GIVEN** a field that is not among the declared unread changes
- **WHEN** that field is changed in bulk
- **THEN** no case SHALL read unread because of it

#### Scenario: a status change is among the declared unread changes
@e2e exclude the write invalidates every read state EXCEPT the actor's, so a browser signed in as one user cannot see its own row dropped; proving it needs two users, which is openregister's ReadStateServiceTest.

- **GIVEN** a case type with the default declaration
- **WHEN** a case's status changes
- **THEN** it SHALL read unread for the handlers who have seen it before

#### Scenario: a case type names a change nobody recognises

- **GIVEN** the vocabulary of changes a case type may name
- **WHEN** a case type is saved naming a change outside it
- **THEN** the save SHALL be refused on that field rather than the name being dropped in silence
- **AND** no case type SHALL be stored that reads as configured while behaving as the default

A name can only reach a stored case type past that refusal if the
vocabulary narrows after it was saved. Publication then warns about it
(`UnreadTriggerService::publicationWarnings()`, unit-tested), and the
case type behaves as the default until it is corrected.

### Requirement: A notification preference says which layer decided it (REQ-URS-05)

Every notification preference a person reads SHALL name the layer that
decided it, and how narrowly that layer was pinned. dossiq SHALL compute
no preference of its own: where the platform routes, the platform's
answer is the one every reader gets, the background job included.

A preference MAY be pinned to a notification domain. The domains offered
SHALL be exactly the ones the shipped rules declare, so a stored
preference can never be one the dispatcher has no rule to match.

#### Scenario: a person sees why they are not being told
@e2e tests/e2e/notifications-route-by-role-and-domain.spec.ts

- **GIVEN** a notification a team default switched off
- **WHEN** the person opens their notification settings
- **THEN** the value SHALL show as off
- **AND** the deciding layer SHALL be named beside it as the group default

#### Scenario: a person overrules the team default
@e2e tests/e2e/notifications-route-by-role-and-domain.spec.ts

- **GIVEN** the same notification
- **WHEN** the person switches it back on for themselves
- **THEN** the deciding layer SHALL be named as their own value
- **AND** the team default SHALL stay visible underneath it

#### Scenario: a domain nothing declares is never offered

- **GIVEN** the case type editor's notification domain field
- **WHEN** a person opens it
- **THEN** it SHALL offer only domains a shipped rule declares
- @e2e exclude {an enum with no free-text path, asserted in tests/Unit/Settings/NotificationRoutingFragmentTest.php}

### Requirement: The daily digest switch is a notification preference (REQ-URS-06)

Switching the daily work digest off SHALL be a notification preference
rather than a dossiq setting, so that a team lead may set the team's
default and a person may still decide for themselves.

An instance whose platform does not route notifications SHALL keep the
behaviour it had, from the value dossiq stores itself.

#### Scenario: a team lead quiets the digest for the team

- **GIVEN** a group whose default for the digest is off
- **WHEN** a member of that group is due a digest
- **THEN** no digest SHALL be sent
- @e2e exclude {a background job's decision, asserted in tests/Unit/Service/Queue/DigestPreferencesRoutingTest.php}

#### Scenario: a person still decides for themselves
@e2e tests/e2e/notifications-route-by-role-and-domain.spec.ts

- **GIVEN** the same group default
- **WHEN** a member switches their own digest back on
- **THEN** they SHALL be sent one

### Requirement: dossiq fills the platform's Dutch template gaps (REQ-URS-07)

dossiq SHALL write Dutch text only for platform events the platform
reports as having none. A template that already carries text, shipped or
edited by an administrator, SHALL be left exactly as it is.

The template store serves every app on the instance, so overwriting a
template another app uses would relabel that app's notices with no sign
that it happened.

#### Scenario: a gap is filled once

- **GIVEN** a platform event the gap list names
- **WHEN** the repair step runs twice
- **THEN** the event SHALL be written once
- **AND** the second run SHALL report nothing written
- @e2e exclude {an install-time step, asserted in tests/Unit/Repair/DeclareNotificationTemplatesTest.php}

#### Scenario: an administrator's wording survives an upgrade

- **GIVEN** a template an administrator edited
- **WHEN** the repair step runs
- **THEN** the administrator's wording SHALL be left in place
- @e2e exclude {an install-time step, asserted in tests/Unit/Repair/DeclareNotificationTemplatesTest.php}

### Requirement: A synchronized case shows where it came from

`CaseDetail` SHALL carry a tab "Synced from" that reads `GET /apps/integriq/api/provenance` for the case and shows the source, the source record, the last synchronization, the owner of the fields and the latest log entries, with a link to the synchronization in Integriq. The tab SHALL show only while that endpoint answers `synced: true`.

#### Scenario: a case from the case system

@e2e exclude needs integriq and a synchronization run into dossiq; covered by tests/vitest/caseSyncedFromTab.spec.js.

- **GIVEN** a case that integriq's synchronization "Zaken naar register" wrote from ZAAK-2026-0082
- **WHEN** a case handler opens the case
- **THEN** a "Synced from" tab names the source and ZAAK-2026-0082 and lists the latest log entries

### Requirement: Suspending asks when the case comes back

The Opschorten form SHALL show "De zaak komt terug op" as an optional date, prefilled with today plus the days given.
Changing the date SHALL change the days the suspend act posts.

#### Scenario: a later return day
- **GIVEN** the Opschorten form with 14 days, on 7 Oct
- **WHEN** the handler sets the date to 27 Oct
- **THEN** the act posts 20 days

### Requirement: The Recently opened tile says when you opened each case (REQ-FAV-02)

The Dashboard's Recently opened tile SHALL show, per case, when the reader last
opened it, as a relative date read from OpenRegister's `@self.viewedAt`. The
chips and tiles themselves are REQ-FAV-03's: a Following chip and a Cases you
follow tile, and no Favourites chip or favourites tile, because a favourite is
a follow with notifications off (one-follow-control).

**Feature tier**: MVP

#### Scenario: The Recently opened tile says when you opened each case
@e2e exclude the moment comes from OpenRegister's read history, which the e2e instance does not log yet; the column binding and formatter are asserted in tests/vitest/recentTileViewedAt.spec.js

- **GIVEN** a case you opened today and a case you opened three days ago
- **WHEN** you open the Dashboard
- **THEN** each row of the Recently opened tile SHALL show the relative date of your last opening, read from `@self.viewedAt`
- **AND** the case opened today SHALL read "today" ("vandaag" in Dutch), and the case opened three days ago "3 days ago" ("3 dagen geleden")

#### Scenario: The Recently opened tile says why it is empty when reads are not logged
@e2e exclude depends on the instance's audit trail setting and on nextcloud-vue#1421; the reason texts and their Dutch translations are asserted in tests/vitest/recentTileViewedAt.spec.js

- **GIVEN** an instance whose audit trail is off, so OpenRegister reports `@self.lenses.recent.available` false with reason `audit-trail-disabled`
- **WHEN** you open the Dashboard
- **THEN** the Recently opened tile SHALL hold no rows
- **AND** it SHALL say "This server does not keep track of which cases you open." in place of its empty text
- **AND** for reason `anonymous` it SHALL say "Sign in to see the cases you opened recently."
- **AND** for reason `read-history-unavailable` it SHALL say "Your recent cases are not available right now."

### Requirement: The Objects index MUST read like the All cases index

The Objects page SHALL be an `index` page over the case object schema with the All cases page's parts: search, the object-type folder list, saved views, the sidebar's count line, export and a fixed add label.

#### Scenario: The schema cannot be read
@e2e tests/e2e/case-objects-add-label-without-schema.spec.ts

- **GIVEN** OpenRegister does not answer the schema request
- **WHEN** a user opens Objects
- **THEN** the add button reads "Add case object" and not the generic "Add Item"

### Requirement: A case opens as its own page, and the list it came from keeps its position (REQ-CPL-01)

A case opened from `#Cases` or `#Queue` SHALL open as its own page, as the
boards DqWachtrij and DqCase draw it (round 6, 9 Oct 2026). Going back to the
list, by the browser's Back or the breadcrumb, SHALL bring the list back at
its scroll position and with its selection. No dossiq page SHALL declare a
split view, and dossiq SHALL ship no split view component.

#### Scenario: the queue does not scroll back to the top
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a handler scrolled to the fortieth case in the queue
- **WHEN** they open that case
- **THEN** the case SHALL open as its own page
- **WHEN** they go back to the queue
- **THEN** the list SHALL still be at the fortieth case

#### Scenario: closing the case leaves the list where it was
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a case opened from a scrolled list
- **WHEN** the handler goes back to the list
- **THEN** the list SHALL be unchanged

#### Scenario: no page declares a side-by-side case
@e2e exclude a manifest key no page carries cannot be observed in a browser; asserted in tests/vitest/caseListPlace.spec.js, "declares a split view on no page"

- **GIVEN** the app's manifest
- **WHEN** its pages are read
- **THEN** no page SHALL declare a split view

### Requirement: Next and previous walk the list the handler came from (REQ-CPL-02)

`#Cases` and `#Queue` SHALL declare next and previous within the list. The
step SHALL follow the filters and the ordering that were applied, and
SHALL NOT step through an unfiltered list.

#### Scenario: a handler walks a filtered queue
@e2e tests/e2e/case-list-next-and-previous.spec.ts

- **GIVEN** a queue filtered to one case type
- **WHEN** a handler steps to the next case
- **THEN** the next case SHALL be of that case type

#### Scenario: the last case has no next
@e2e tests/e2e/case-list-next-and-previous.spec.ts

- **GIVEN** the last case of a filtered list
- **WHEN** the handler looks for the next
- **THEN** no next SHALL be offered

### Requirement: A reference shows its summary in place (REQ-CPL-03)

`#CaseDetail` SHALL declare that a reference to another case or to a
catalogued object offers a summary without navigation. The summary SHALL
show only what the reader may see.

#### Scenario: a related case is read without leaving
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a case referencing another case
- **WHEN** a handler asks for the reference's summary
- **THEN** the summary SHALL appear without navigating away

#### Scenario: a summary respects what the reader may see
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a reference to a case the reader may not open
- **WHEN** the summary is requested
- **THEN** it SHALL NOT disclose that case's content

### Requirement: Each person sets their own interface options in one place (REQ-CPL-04)

dossiq SHALL declare its per-person options in `src/personalSettings.js`,
so they sit in the Nextcloud personal settings a user already uses. dossiq
SHALL NOT offer a second place to set a personal preference.

#### Scenario: a handler finds dossiq's options where every other app's are
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a signed-in handler
- **WHEN** they open their personal settings
- **THEN** dossiq's options SHALL be there

#### Scenario: there is no second settings screen
@e2e exclude the absence of a screen is a property of the tree, not of a page; asserted in tests/vitest/personalSettings.spec.js, "offers no second place to set a per-person preference"

- **GIVEN** the dossiq tree
- **WHEN** it is read for a per-person preference screen of its own
- **THEN** none SHALL exist

### Requirement: A handler may hold their own order on a case list (REQ-CPL-05)

`#Cases` SHALL declare that a handler may place cases in an order of their
own. The held order SHALL be that person's alone, SHALL NOT change what
anyone else sees, and SHALL NOT be the default. A list with no held order
SHALL sort as it does today.

#### Scenario: one person's order is not everyone's
@e2e tests/e2e/case-list-held-order-is-personal.spec.ts

- **GIVEN** a handler who has ordered a list by hand
- **WHEN** a colleague opens the same list
- **THEN** the colleague SHALL see the unchanged order

#### Scenario: a fresh list sorts as it does today
@e2e tests/e2e/case-page-and-list-as-a-place.spec.ts

- **GIVEN** a handler with no held order
- **WHEN** they open the case list
- **THEN** it SHALL sort as it does today

### Requirement: A page added in buildiq opens in dossiq

A page an administrator adds to dossiq in buildiq edit mode SHALL get a route once the saved edits have loaded, with the same permission check as a bundled page. A link to that page opened before the edits have loaded SHALL wait for them and then open the page, not the dashboard. Without buildiq, or when the edits fail to load, dossiq SHALL keep the routes of its bundled pages.

#### Scenario: A deep link to an added page
@e2e exclude needs buildiq and a released nextcloud-vue with syncManifestRoutes; covered by tests/vitest/buildiqPagesGetRoutes.spec.js and the library's router tests

- **GIVEN** an administrator added a page "Bedrijven in behandeling" at `/company-queue` in buildiq edit mode
- **WHEN** a handler opens `/apps/dossiq/company-queue` in a new tab
- **THEN** that page opens, not the dashboard

#### Scenario: An added admin page keeps its permission
@e2e exclude covered by tests/vitest/buildiqPagesGetRoutes.spec.js

- **GIVEN** the added page declares `permission: admin`
- **WHEN** a handler who is not an administrator opens its address
- **THEN** `permissionGuard` sends them to the dashboard, as for a bundled admin page

### Requirement: A starting document can follow the organisation's house style

A document type with a starting file MAY declare what the file carries of its organisation's house style
(`startingFileStyle`: `organisation`, `texts`, `colours` by role, `logo` part). When the app setting
`starting_documents_follow_house_style` is on, a document made from that starting file SHALL carry Nextcloud theming's
name, primary colour and PNG logo in place of the declared ones. What theming leaves unset SHALL stay as the file has
it. With the setting off, or without a declaration, the document SHALL be the shipped file, byte for byte.

#### Scenario: An advice in another organisation's house style

- **GIVEN** the Collegeadvies declares organisation "Gemeente Zuiddrecht", its palette and `word/media/image1.png`
- **AND** the setting is on, theming's name is "Gemeente Baarn", its primary colour #1A7ABF and its logo a PNG
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document names Gemeente Baarn and nowhere Zuiddrecht
- **AND** its declared colours are #1A7ABF and the steps derived from it
- **AND** its header shows the Baarn logo within the old logo's box
- **AND** it carries no preview image of the old style

#### Scenario: The setting is off

- **GIVEN** the setting is not set
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document is the shipped Collegeadvies, byte for byte

#### Scenario: Theming names the file's own organisation

- **GIVEN** the setting is on and theming's name is "Gemeente Zuiddrecht" with no colour and no logo set
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document is the shipped Collegeadvies

### Requirement: The public status page opens without a session (REQ-CM-84)

The citizen's "track your case" page (`/public/status/:token`) SHALL be declared public in dossiq's manifest (`config.mode: "public"` under a `/public/` route), so OpenRegister's AppHost serves it through `dashboard#publicPage` to a visitor with no account; every other dossiq page SHALL keep its login. The page SHALL read the case through an OpenRegister access link (`GET /apps/openregister/api/public/links/{anchor}`), and a case token minted before access links SHALL keep resolving through `GET /apps/openregister/api/public/case-tokens/{token}`. Origin: openregister `public-pages-open-without-a-session` 6.1.

#### Scenario: A citizen with a link and no account reads the status
@e2e tests/e2e/public-status-page-without-a-session.spec.ts
- **GIVEN** an access link to a case
- **WHEN** a visitor with no session opens `/apps/dossiq/public/status/{anchor}`
- **THEN** the dossiq page is served, not the login, and it shows the case's public status read through the access link

#### Scenario: An older case token keeps its page
- **GIVEN** a case token minted before access links
- **WHEN** the page is opened with it
- **THEN** the access link read misses and the case-token read answers the status

#### Scenario: Other pages keep the login
@e2e tests/e2e/public-status-page-without-a-session.spec.ts
- **WHEN** a visitor with no session opens `/apps/dossiq/public/anything-else`
- **THEN** they are sent to the login page

## Sharing, Transfer, Email & Public Access (retrofit)

### REQ-101: Dossiq SHALL expose case-sharing endpoints via CaseSharingController

@e2e exclude Backend PHP controller spec; case sharing endpoints covered by PHPUnit.

`OCA\Dossiq\Controller\CaseSharingController` SHALL provide REST endpoints to create, revoke, list and inspect case shares — both token-based (anonymous URL with secret) and partner-based (named Nextcloud user/group). Endpoints SHALL delegate state changes to `CaseSharingService` and SHALL enforce that the calling user has write authority on the case being shared.

#### Scenario: Create token-based share
- **WHEN** a behandelaar POSTs `/api/case-shares` with `{caseId, type: 'token', permissions: ['read', 'comment'], expiresAt}`
- **THEN** the controller SHALL call `CaseSharingService::createTokenShare(...)`, which SHALL generate a cryptographically-random token via `generateToken()` and persist a Share record
- **AND** the response SHALL include the share URL with the token embedded

### REQ-102: CaseTransferService SHALL implement the case-transfer workflow

@e2e exclude Backend PHP service spec; transfer workflow covered by PHPUnit.

`OCA\Dossiq\Service\CaseTransferService` SHALL manage the explicit case-handover workflow: a behandelaar initiates a transfer to another user, the target user accepts or rejects, and on accept the case ownership is reassigned. Rejected transfers SHALL preserve the original owner and SHALL be recorded in the case audit trail with the rejection reason.

#### Scenario: Target user accepts a transfer
- **GIVEN** behandelaar A has called `initiateTransfer($caseId, userB, 'Going on leave')` creating transfer T
- **WHEN** user B calls `acceptTransfer(T.id)`
- **THEN** the case behandelaar SHALL be set to userB, the transfer record SHALL be marked accepted, and an audit-trail entry SHALL record both timestamps and the reason

#### Scenario: Target user rejects a transfer
- **WHEN** user B calls `rejectTransfer(T.id, 'Out of scope')`
- **THEN** the case behandelaar SHALL remain userA and the transfer record SHALL store the rejection reason

### REQ-103: Dossiq SHALL render and dispatch case emails via CaseEmailService

@e2e exclude Backend email service spec; email rendering and dispatch covered by PHPUnit.

`OCA\Dossiq\Service\CaseEmailService` SHALL be the single entry point for sending case-context emails. It SHALL accept either a raw subject+body pair or a template id (resolving via the templates register), substitute case-payload variables via `resolveVariables()`, render the result, and dispatch via the underlying mail subsystem. Sent emails SHALL be persisted as an email record attached to the case so they appear in the case timeline.

The `OCA\Dossiq\Controller\EmailController` SHALL expose the HTTP surface: `POST /api/cases/{id}/email/send`, `POST /api/cases/{id}/email/sendFromTemplate`, and `GET /api/cases/{id}/email/preview` (which renders without sending so the user can review).

#### Scenario: Preview before send
- **WHEN** a behandelaar calls `EmailController::preview($caseId)` with `{templateId, recipient}`
- **THEN** the response SHALL contain the fully-rendered subject + body without any side effects

### REQ-103a: CaseEmailService SHALL reject any recipient that is not on the allow-list

@e2e exclude Backend recipient policy; the reject path is covered by PHPUnit and has no dossiq UI surface that can exercise it without a configured mail transport.

`CaseEmailService::sendEmail()` SHALL send only to a recipient that matches the allow-list resolved by `OCA\Dossiq\Service\Email\RecipientAllowlist`, or that is a contact registered on the case. Every other recipient SHALL be rejected before the message reaches the mailer, and the rejection SHALL be logged.

The allow-list SHALL never be empty on an instance that can send at all. When the operator has configured no entries, it SHALL default to the domain of `email_from_address`, which `resolveFromAddress()` already requires. An entry of `*` SHALL allow every recipient, so opening the relay stays possible but stays an explicit operator decision.

An empty address list SHALL NOT be read as "no restriction". This requirement exists because it was: the guard was handed `loadCaseVariables()`'s six-key projection, which carries none of the contact fields the reader inspects, so the list was empty on every call and the guard passed every address it ever saw.

The `case` schema declares no contact address field today, so the case-contact source contributes nothing and the allow-list carries the whole policy. Any future contact field SHALL be read from the raw case record, never from the variable projection.

#### Scenario: A recipient outside a populated allow-list is rejected
- **GIVEN** `email_recipient_allowlist` is `@gemeente.nl` and a readable case
- **WHEN** a behandelaar calls `sendEmail()` with `attacker@evil.example`
- **THEN** the call SHALL throw, the mailer SHALL NOT be handed a message, and a warning SHALL be logged

#### Scenario: No configured allow-list still restricts to the sender's own domain
- **GIVEN** `email_recipient_allowlist` is unset and `email_from_address` is `zaken@gemeente.nl`
- **WHEN** a behandelaar calls `sendEmail()` with `iemand@gemeente.nl`
- **THEN** the mail SHALL be sent
- **AND** the same call with `iemand@elders.example` SHALL be rejected

#### Scenario: The operator can open the relay deliberately
- **GIVEN** `email_recipient_allowlist` is `*`
- **WHEN** a behandelaar calls `sendEmail()` with any valid address
- **THEN** the mail SHALL be sent

### REQ-104: PublicShareController SHALL enforce token-scoped access to case data

@e2e exclude Backend public share controller spec; token-scoped access covered by PHPUnit.

`OCA\Dossiq\Controller\PublicShareController` SHALL serve unauthenticated callers identifying themselves by share-token only. Each endpoint SHALL: (a) resolve the token via `CaseSharingService`, (b) reject if the share is expired or revoked, (c) restrict the operation to the permissions encoded on the share record (`read`, `comment`, `viewStatus`), and (d) NOT expose any case data outside the configured permissions.

#### Scenario: Read-only share cannot add a comment
- **GIVEN** an active share with permissions `['read']`
- **WHEN** the holder calls `addComment(token)`
- **THEN** the controller SHALL respond `403 Forbidden`

#### Scenario: Expired share is rejected
- **GIVEN** a share whose `expiresAt` is in the past
- **WHEN** any `PublicShareController` endpoint is called with its token
- **THEN** the controller SHALL respond `410 Gone` and the share SHALL NOT be auto-renewed

### REQ-105: ShareMaintenanceJob SHALL expire and prune stale shares

@e2e exclude Background job spec; job execution covered by PHPUnit, not Playwright.

`OCA\Dossiq\BackgroundJob\ShareMaintenanceJob` SHALL run on the Nextcloud BackgroundJob schedule and: (a) mark token shares whose `expiresAt` is past as expired, (b) hard-delete shares older than the configured retention window, (c) close transfer records that have been pending past the configured timeout, returning the case ownership to the original behandelaar. The job SHALL be idempotent — re-running over a clean dataset SHALL be a no-op.

#### Scenario: Expire a token share
- **GIVEN** a Share with `expiresAt = now() - 1 hour` and status `active`
- **WHEN** `ShareMaintenanceJob::run()` executes
- **THEN** the Share SHALL be updated to status `expired`

<!-- END retrofit-2026-05-24-case-management -->

## Case List Page Render (UI surface)

### REQ-CM-UI-01: The Cases index page SHALL render its list shell on navigation

The Cases index page (`CnIndexPage`, route `/cases`) SHALL mount and render its
stable list shell — the Cards/Table view toggle, the "Add Case" create button,
the per-row "Actions" control, and an empty-state message when no cases are
visible — independently of whether the OpenRegister `case` collection returns
rows. Data-dependent list behaviours (filtering, sorting, pagination, row badges
in REQ-CM-04) remain covered by their own scenarios; this scenario asserts only
the browser-verifiable rendered shell.

#### Scenario: Cases index page renders list shell
- **GIVEN** an authenticated user on the Dossiq app
- **WHEN** they navigate to the Cases page
- **THEN** the Cards/Table view-mode toggle MUST be visible
- **AND** an "Add" create button MUST be visible
- **AND** an "Actions" control MUST be present
- **AND** the page MUST NOT show an Internal Server Error

### REQ-CM-UI-02: The Voorstellen page SHALL render its shell on navigation

The Voorstellen page (route `/voorstellen`, the consolidated B&W-voorstel surface
folded into the case lifecycle per ADR-022) SHALL mount and render its page shell —
the page heading and a create entry point — independently of whether any voorstel
cases exist. Voorstel lifecycle transitions and per-row data remain covered by the
case lifecycle scenarios; this scenario asserts only the browser-verifiable
rendered shell.

#### Scenario: Voorstellen page renders heading and create control
- **GIVEN** an authenticated user on the Dossiq app
- **WHEN** they navigate to the Voorstellen page
- **THEN** the main content MUST render a page heading
- **AND** a create / "Nieuw voorstel" entry point MUST be present
- **AND** the page MUST NOT show an Internal Server Error

---

## UI References

- **Case List View**: See wireframe 3.2 in DESIGN-REFERENCES.md
- **Case Detail View**: See wireframe 3.3 in DESIGN-REFERENCES.md (status timeline, info panel, deadline panel, participants, custom properties, document checklist, tasks, decisions, activity timeline, sub-cases)
- **My Work View**: See wireframe 3.5 in DESIGN-REFERENCES.md (overdue / due this week / upcoming sections)
- **Dashboard**: See wireframe 3.1 in DESIGN-REFERENCES.md (case count widgets, status distribution, overdue list)

## Dependencies

- **Case Types spec** (`../case-types/spec.md`): Case type MUST be published and valid to create cases. Case type controls statuses, deadlines, confidentiality defaults, document types, property definitions, result types, and role types.
- **OpenRegister**: All case data is stored as OpenRegister objects in the `dossiq` register under the `case` schema.
- **Nextcloud Activity**: Audit trail events are published via `OCP\Activity\IManager`.
- **Nextcloud Comments**: Case notes use `OCP\Comments\ICommentsManager`.
- **Nextcloud Files**: Document uploads reference Nextcloud file IDs via `OCP\Files\IRootFolder`.

### Current Implementation Status

**Substantially implemented (MVP).** Core case management functionality is in place.

**Implemented:**
- Case CRUD via OpenRegister object store (`src/store/modules/object.js` using `createObjectStore` with filesPlugin, auditTrailsPlugin, relationsPlugin).
- Case list and detail are rendered by the CnAppRoot manifest shell (no `src/views/cases/CaseList.vue` / `CaseDetail.vue` SPA view files exist). The case components below (StatusTimeline, QuickStatusDropdown, DeadlinePanel, ParticipantsSection, ResultSection, etc.) are real and mounted within that manifest-driven layout.
- Case creation dialog (`src/views/cases/CaseCreateDialog.vue`) with case type selection.
- Status timeline visualization (`src/views/cases/components/StatusTimeline.vue`) showing passed/current/future status dots with dates.
- Quick status change from list (`src/views/cases/components/QuickStatusDropdown.vue`).
- Deadline panel (`src/views/cases/components/DeadlinePanel.vue`) with countdown, overdue display, extension info and request button.
- Participants panel (`src/views/cases/components/ParticipantsSection.vue`) with role groups, add participant dialog, handler assignment.
- Activity timeline (`src/views/cases/components/ActivityTimeline.vue`) with add note, chronological events.
- Result section (`src/views/cases/components/ResultSection.vue`).
- Case validation utilities (`src/utils/caseValidation.js`).
- Case helper utilities (`src/utils/caseHelpers.js`) with `formatDeadlineCountdown`, `isCaseOverdue`, `formatDateShort`.
- Duration helpers (`src/utils/durationHelpers.js`) for ISO 8601 duration display.
- ZGW Zaken API compatibility via `ZrcController` (`lib/Controller/ZrcController.php`) and `ZgwZrcRulesService` (`lib/Service/ZgwZrcRulesService.php`) handling zaken, statussen, resultaten, rollen, zaakeigenschappen, zaakinformatieobjecten, zaakobjecten, klantcontacten.
- ZGW business rules enforcement (`lib/Service/ZgwBusinessRulesService.php`, `lib/Service/ZgwRulesBase.php`).
- OpenRegister schemas for case (`case_schema`), status (`status_schema`), statusRecord (`status_record_schema`), role (`role_schema`), result (`result_schema`), caseProperty (`case_property_schema`), caseDocument (`case_document_schema`), caseObject (`case_object_schema`).
- Router with case routes: `/cases` (list), `/cases/:id` (detail).
- Overdue case visual highlighting in case list (via `getRowClass` and `getDeadlineClass`).

**Not yet implemented or partial:**
- REQ-CM-09: Custom properties panel in case detail (schema exists but no property editor UI in case detail).
- REQ-CM-10: Required documents checklist (document types exist but no checklist UI matching uploaded files against requirements).
- REQ-CM-14c/d: Status change blocking by required properties or documents (V1).
- REQ-CM-14e: Status change triggering initiator notification (schema supports it but notification delivery not confirmed).
- REQ-CM-17: Case suspension with deadline pause/resume (V1).
- REQ-CM-18: Sub-cases / parent-child relationships (V1).
- REQ-CM-19: Confidentiality level enforcement (field exists in schema but no access control enforcement).
- REQ-CM-22: Audit trail via Nextcloud Activity (`OCP\Activity\IManager`) -- not confirmed as implemented; audit trails plugin exists in object store but integration with Nextcloud Activity system unclear.
- Case search (keyword search against title and description).
- Filter by priority, handler, overdue status in case list.

### Standards & References

- **ZGW Zaken API (VNG)**: Full compatibility layer via `ZrcController` and `ZgwZrcRulesService` implementing VNG Zaken API patterns (zaken, statussen, resultaten, rollen, zaakeigenschappen, zaakinformatieobjecten).
- **CMMN 1.1**: Case modeled as CasePlanModel with HumanTask, Milestone, and case lifecycle concepts.
- **Schema.org**: Case typed as `schema:Project` with `schema:name`, `schema:identifier`, `schema:startDate`, `schema:endDate`.
- **ISO 8601**: Duration format for processing deadlines, extension periods.
- **WCAG AA**: Accessible case list and detail views required.
- **GEMMA**: Zaakgericht werken reference architecture compliance.
- **Archiefwet**: Case result types with archival rules (retain/destroy, retention period).
- **Awb**: Administrative law requirements for case handling deadlines and notifications.

### Specificity Assessment

This is the most detailed spec in the set -- highly implementation-ready with concrete data models, field mappings, and exhaustive scenarios.

**Strengths:** Complete data model with CMMN/Schema.org/ZGW triple mapping. 22 requirements with detailed Gherkin scenarios. Clear feature tier separation. Explicit validation rules.

**Missing/Ambiguous:**
- No specification of case identifier format generation logic (the spec says `YYYY-NNN` but the implementation may use OpenRegister auto-generation).
- No specification of how case deletion handles cascade (documents, tasks, decisions, roles).
- No specification of the "reopen" mechanism after a case reaches final status.
- Audit trail integration with Nextcloud Activity system needs implementation detail.

**Open questions:**
1. Is the audit trail stored via Nextcloud Activity (`IManager`) or via OpenRegister's audit trail plugin -- or both?
2. Should case search use OpenRegister's built-in search or Nextcloud's full-text search?
3. How are case identifiers guaranteed unique across multiple Nextcloud instances?
# Case Management Specification

## Purpose

Case management is the core capability of Dossiq. A case represents a coherent body of work with a defined lifecycle, initiation, and result. Cases are governed by configurable **case types** that control behavior: allowed statuses, required fields, processing deadlines, retention rules, and more. Cases follow CMMN 1.1 concepts (CasePlanModel) and are semantically typed as `schema:Project`.

**Standards**: CMMN 1.1 (CasePlanModel), Schema.org (`Project`), ZGW (`Zaak`)
**Feature tier**: MVP (core case CRUD, list, detail, status, deadline), V1 (sub-cases, confidentiality, result types, document checklist, suspension)

## Data Model

### Case Entity

| Property | Type | CMMN/Schema.org | ZGW Mapping | Required |
|----------|------|----------------|-------------|----------|
| `title` | string | `schema:name` | `omschrijving` | Yes |
| `description` | string | `schema:description` | `toelichting` | No |
| `identifier` | string | `schema:identifier` | `identificatie` | Auto |
| `caseType` | reference | CMMN CaseDefinition | `zaaktype` | Yes |
| `status` | reference | CMMN PlanItem lifecycle | `status` | Yes |
| `result` | reference | CMMN case outcome | `resultaat` | No |
| `startDate` | date | `schema:startDate` | `startdatum` | Yes |
| `endDate` | date | `schema:endDate` | `einddatum` | No |
| `plannedEndDate` | date | -- | `einddatumGepland` | No |
| `deadline` | date | -- | `uiterlijkeEinddatumAfdoening` | Auto (from caseType) |
| `confidentiality` | enum | -- | `vertrouwelijkheidaanduiding` | No (default from caseType) |
| `assignee` | string | CMMN HumanTask.assignee | -- | No |
| `priority` | enum | `schema:priority` | -- | No |
| `parentCase` | reference | CMMN CaseTask | `hoofdzaak` | No |
| `relatedCases` | array | -- | `relevanteAndereZaken` | No |
| `geometry` | GeoJSON | `schema:geo` | `zaakgeometrie` | No |

### Case Type Behavioral Controls on Cases

- `deadline` is auto-calculated: `startDate` + `caseType.processingDeadline`
- `confidentiality` defaults from `caseType.confidentiality`
- `status` MUST reference a status type linked to the case's case type
- Only role types linked to the case type are allowed for participant assignment
- Property definitions linked to the case type MUST be satisfied before reaching required statuses
- Document types linked to the case type define which documents are expected at each status

### Confidentiality Levels

| Level | ZGW Dutch | Description |
|-------|-----------|-------------|
| `public` | openbaar | Publicly accessible |
| `restricted` | beperkt_openbaar | Restricted public access |
| `internal` | intern | Internal use only |
| `case_sensitive` | zaakvertrouwelijk | Case-confidential |
| `confidential` | vertrouwelijk | Confidential |
| `highly_confidential` | confidentieel | Highly confidential |
| `secret` | geheim | Secret |
| `top_secret` | zeer_geheim | Top secret |

## Requirements

---

### REQ-CM-01: Case Creation

The system MUST support creating new cases. Each case MUST be linked to a published, valid case type. The case type controls initial defaults and behavioral constraints.

**Feature tier**: MVP

#### Scenario CM-01a: Create a case with case type selection

- GIVEN a user with case management access
- AND a published case type "Omgevingsvergunning" with `processingDeadline = "P56D"`, `confidentiality = "internal"`, and status types ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the user opens the "New Case" form and selects case type "Omgevingsvergunning"
- AND enters title "Bouwvergunning Keizersgracht 100"
- AND submits the form
- THEN the system MUST create an OpenRegister object in the `dossiq` register with the `case` schema
- AND the `identifier` MUST be auto-generated (format: `YYYY-NNN`, e.g., "2026-042")
- AND the `startDate` MUST default to the current date
- AND the `deadline` MUST be auto-calculated as `startDate + P56D` (e.g., 2026-01-15 + 56 days = 2026-03-12)
- AND the `confidentiality` MUST default to "internal" (inherited from case type)
- AND the `status` MUST be set to "Ontvangen" (the first status type by `order`)

#### Scenario CM-01b: Case type is required at creation

- GIVEN a user opening the "New Case" form
- WHEN the user attempts to submit without selecting a case type
- THEN the system MUST reject the submission
- AND the system MUST display a validation error: "Case type is required"

#### Scenario CM-01c: Title is required at creation

- GIVEN a user opening the "New Case" form with case type "Klacht behandeling" selected
- WHEN the user attempts to submit without entering a title
- THEN the system MUST reject the submission
- AND the system MUST display a validation error: "Title is required"

#### Scenario CM-01d: Cannot create case with draft case type

- GIVEN a case type "Bezwaarschrift" with `isDraft = true`
- WHEN a user attempts to create a case of type "Bezwaarschrift"
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with a draft case type. The case type must be published first."

#### Scenario CM-01e: Cannot create case with expired case type

- GIVEN a case type "Bouwvergunning Oud" with `validUntil = "2025-12-31"`
- AND today is "2026-02-25"
- WHEN a user attempts to create a case of this type
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with an expired case type. The case type was valid until 2025-12-31."

#### Scenario CM-01f: Cannot create case with case type not yet valid

- GIVEN a case type "Nieuwe Subsidie" with `validFrom = "2027-01-01"`
- AND today is "2026-02-25"
- WHEN a user attempts to create a case of this type
- THEN the system MUST reject the creation
- AND the system MUST display an error: "Cannot create a case with a case type that is not yet valid. The case type is valid from 2027-01-01."

#### Scenario CM-01g: Default case type pre-selected

- GIVEN a case type "Omgevingsvergunning" is marked as the default case type in admin settings
- WHEN a user opens the "New Case" form
- THEN the case type dropdown MUST pre-select "Omgevingsvergunning"
- AND the user MAY change the selection to another published, valid case type

---

### REQ-CM-02: Case Update

The system MUST support updating case properties. Changes MUST be recorded in the audit trail.

**Feature tier**: MVP

#### Scenario CM-02a: Update case description

- GIVEN an existing case "Bouwvergunning Keizersgracht 100" with identifier "2026-042"
- WHEN the user updates the description to "Verbouwing woonhuis, 3 bouwlagen, 180 m2"
- THEN the system MUST update the OpenRegister object
- AND the audit trail MUST record: user, timestamp, field changed, old value, new value

#### Scenario CM-02b: Update case priority

- GIVEN an existing case with priority "normal"
- WHEN the handler changes the priority to "high"
- THEN the system MUST update the `priority` field
- AND the audit trail MUST record the change

#### Scenario CM-02c: Reassign case handler

- GIVEN a case assigned to "Jan de Vries"
- WHEN an authorized user reassigns the case to "Maria van den Berg"
- THEN the `assignee` field MUST be updated to "Maria van den Berg"
- AND the audit trail MUST record: "Handler changed from Jan de Vries to Maria van den Berg"

#### Scenario CM-02d: Update deadline manually

- GIVEN a case with deadline "2026-03-12"
- WHEN an admin adjusts the deadline to "2026-04-15" with reason "Wachten op externe partij"
- THEN the `deadline` MUST be updated to "2026-04-15"
- AND the audit trail MUST record the old deadline, new deadline, reason, and user

#### Scenario CM-02e: Concurrent edit conflict

- GIVEN user Jan is editing case "2026-042" description
- AND user Maria simultaneously edits the same case's priority
- WHEN both save their changes
- THEN the system MUST handle concurrent edits without data loss
- AND both changes MUST be recorded in the audit trail with their respective timestamps

---

### REQ-CM-03: Case Deletion

The system MUST support deleting cases. Deletion SHOULD be restricted to cases without a final status.

**Feature tier**: MVP

#### Scenario CM-03a: Delete a case in initial status

- GIVEN a case "Testmelding" with status "Ontvangen" and no linked tasks, decisions, or sub-cases
- WHEN an authorized user deletes the case
- THEN the system MUST remove the OpenRegister object
- AND the system MUST display a confirmation dialog before deletion

#### Scenario CM-03b: Warn before deleting case with linked objects

- GIVEN a case with 3 linked tasks and 1 linked decision
- WHEN an authorized user attempts to delete the case
- THEN the system MUST display a warning: "This case has 3 tasks and 1 decision. Deleting the case will also remove these linked objects."
- AND the user MUST confirm before proceeding

#### Scenario CM-03c: Delete case in final status

- GIVEN a case with status "Afgehandeld" (isFinal = true) and a result recorded
- WHEN an authorized user attempts to delete the case
- THEN the system SHOULD warn: "This case has been completed. Deletion may violate archival requirements."
- AND the system MUST require admin-level permission to proceed

---

### REQ-CM-04: Case List View

The system MUST provide a list view of all cases with search, sort, filter, and pagination capabilities.

**Feature tier**: MVP

#### Scenario CM-04a: Default case list

- GIVEN 24 open cases in the system
- WHEN the user navigates to the Cases page
- THEN the system MUST display a table with columns: ID, Title, Type, Status, Deadline, Handler
- AND the list MUST be paginated at 20 items per page by default
- AND overdue cases MUST be visually highlighted (red indicator)

#### Scenario CM-04b: Filter by case type

- GIVEN cases of types "Omgevingsvergunning" (10), "Subsidieaanvraag" (7), "Klacht" (4), "Melding" (3)
- WHEN the user selects filter "Type: Omgevingsvergunning"
- THEN only the 10 cases of type "Omgevingsvergunning" MUST be shown

#### Scenario CM-04c: Filter by status

- GIVEN cases in statuses "Ontvangen" (8), "In behandeling" (6), "Besluitvorming" (5), "Afgehandeld" (5)
- WHEN the user selects filter "Status: In behandeling"
- THEN only the 6 cases with status "In behandeling" MUST be shown

#### Scenario CM-04d: Filter by handler

- GIVEN cases assigned to "Jan de Vries" (8), "Maria van den Berg" (6), unassigned (10)
- WHEN the user selects filter "Handler: Jan de Vries"
- THEN only Jan's 8 cases MUST be shown

#### Scenario CM-04e: Filter by priority

- GIVEN cases with priorities "high" (4), "normal" (16), "low" (4)
- WHEN the user selects filter "Priority: high"
- THEN only the 4 high-priority cases MUST be shown

#### Scenario CM-04f: Filter overdue cases

- GIVEN 3 cases past their deadline
- WHEN the user selects filter "Overdue: Yes"
- THEN only the 3 overdue cases MUST be shown

#### Scenario CM-04g: Search cases by keyword

- GIVEN cases with titles "Bouwvergunning Keizersgracht 100", "Bouwvergunning Prinsengracht 50", "Subsidie innovatie"
- WHEN the user searches for "Keizersgracht"
- THEN only "Bouwvergunning Keizersgracht 100" MUST be shown
- AND search MUST match against `title` and `description` fields

#### Scenario CM-04h: Sort by deadline ascending

- GIVEN multiple cases with different deadlines
- WHEN the user sorts by "Deadline" ascending
- THEN cases MUST be ordered with the nearest deadline first

#### Scenario CM-04i: Paginate case list

- GIVEN 24 cases matching the current filters
- AND page size is 20
- WHEN the user views the case list
- THEN page 1 MUST show cases 1-20
- AND the system MUST display "Showing 20 of 24 cases -- Page 1 of 2"
- AND a "Next" button MUST navigate to page 2 (cases 21-24)

---

### REQ-CM-05: Quick Status Change from List

The system MUST support changing a case's status directly from the case list view without opening the detail page.

**Feature tier**: MVP

#### Scenario CM-05a: Quick status change via dropdown

- GIVEN a case "Bouwvergunning Keizersgracht 100" with status "Ontvangen" in the case list
- AND the case type defines statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the user clicks the status cell/dropdown for this case
- THEN a dropdown MUST appear showing only the statuses defined by the case type
- AND the current status MUST be visually indicated (e.g., checked or highlighted)

#### Scenario CM-05b: Quick status change succeeds

- GIVEN the status dropdown is open for case "2026-042"
- WHEN the user selects "In behandeling"
- THEN the case status MUST be updated to "In behandeling"
- AND the list row MUST update without a full page reload
- AND the audit trail MUST record the status change

#### Scenario CM-05c: Quick status change blocked by missing properties

- GIVEN a case type "Omgevingsvergunning" with property "Kadastraal nummer" required at status "In behandeling"
- AND the case has not filled "Kadastraal nummer"
- WHEN the user attempts a quick status change to "In behandeling"
- THEN the system MUST reject the change
- AND display a message: "Cannot advance to 'In behandeling': required property 'Kadastraal nummer' is missing. Open the case to complete the required fields."

#### Scenario CM-05d: Quick status change to final status prompts for result

- GIVEN a case at status "Besluitvorming"
- AND the case type requires a result at the final status "Afgehandeld"
- WHEN the user attempts a quick status change to "Afgehandeld"
- THEN the system MUST prompt for a result selection before completing the status change
- AND the result dropdown MUST show only result types defined by the case type

---

### REQ-CM-06: Case Detail View

The system MUST provide a comprehensive detail view for each case. The detail view MUST include: status timeline, case info panel, deadline and timing panel, participants panel, custom properties panel, required documents checklist, tasks section, decisions section, activity timeline, and sub-cases section.

**Feature tier**: MVP

#### Scenario CM-06a: Case info panel

- GIVEN a case "Bouwvergunning Keizersgracht 100" of type "Omgevingsvergunning"
- WHEN the user navigates to the case detail view
- THEN the case info panel MUST display: title, type, priority, confidentiality level, identifier, and creation date
- AND a "Change Status" dropdown MUST be available

#### Scenario CM-06b: Deadline and timing panel

- GIVEN a case with `startDate = "2026-01-15"`, `deadline = "2026-03-12"`, `processingDeadline = "P56D"` (from case type)
- AND today is "2026-02-25" (15 days remaining)
- WHEN the user views the case detail
- THEN the deadline panel MUST display: "Started: Jan 15, 2026", "Deadline: Mar 12, 2026"
- AND the system MUST display "15 days remaining"
- AND the processing deadline MUST show "56 days"
- AND the days elapsed MUST show "41"

#### Scenario CM-06c: Deadline countdown -- overdue

- GIVEN a case with `deadline = "2026-02-20"`
- AND today is "2026-02-25"
- THEN the system MUST display "5 DAYS OVERDUE" with a red visual indicator
- AND the deadline text MUST be styled in red/error state

#### Scenario CM-06d: Deadline countdown -- on track

- GIVEN a case with `deadline = "2026-03-15"`
- AND today is "2026-02-25"
- THEN the system MUST display "18 days remaining" with a neutral/green indicator

#### Scenario CM-06e: Extension button visibility

- GIVEN a case type with `extensionAllowed = true` and `extensionPeriod = "P28D"`
- WHEN the user views the deadline panel
- THEN an "Extend" button MUST be visible
- AND the panel MUST show "Extension: allowed (+28 days)"
- AND the panel reads both from the case, which carries its case type's `extensionAllowed` and `extensionPeriod` from every save (a complaint keeps its own Deferral row instead)

#### Scenario CM-06f: Extension button hidden when not allowed

- GIVEN a case type with `extensionAllowed = false`
- WHEN the user views the deadline panel
- THEN no "Extend" button MUST be displayed
- AND the panel MUST show "Extension: not allowed"

---

### REQ-CM-07: Status Timeline Visualization

The case detail view MUST display a visual status timeline showing all statuses defined by the case type. Passed statuses are filled, the current status is highlighted, and future statuses are greyed out.

**Feature tier**: MVP

#### Scenario CM-07a: Status timeline with current status

- GIVEN a case of type "Omgevingsvergunning" with ordered statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- AND the case is currently at "In behandeling"
- WHEN the user views the case detail
- THEN the status timeline MUST display 4 dots/nodes in order
- AND "Ontvangen" MUST appear as passed (filled dot with date)
- AND "In behandeling" MUST appear as current (highlighted/active dot)
- AND "Besluitvorming" and "Afgehandeld" MUST appear as future (greyed dots)

#### Scenario CM-07b: Status timeline with dates

- GIVEN a case that transitioned from "Ontvangen" (Jan 15) to "In behandeling" (Feb 1)
- WHEN the user views the status timeline
- THEN the date "Jan 15" MUST appear beneath the "Ontvangen" node
- AND the date "Feb 1" MUST appear beneath the "In behandeling" node
- AND future statuses MUST NOT show dates

#### Scenario CM-07c: Status timeline at final status

- GIVEN a case at status "Afgehandeld" (which has `isFinal = true`)
- WHEN the user views the status timeline
- THEN all dots MUST appear as passed/completed (filled)
- AND the timeline MUST visually indicate the case is complete

#### Scenario CM-07d: Status timeline clickable for status change

- GIVEN a case at "In behandeling"
- WHEN the user clicks on the "Besluitvorming" dot in the timeline
- THEN the system SHOULD trigger a status change to "Besluitvorming" (subject to validation)
- OR the system SHOULD open a confirmation dialog before changing status

---

### REQ-CM-08: Participants Panel

The case detail view MUST display assigned participants with their roles.

**Feature tier**: MVP (handler assignment), V1 (full role types)

#### Scenario CM-08a: Display participants

- GIVEN a case with roles: Handler = "Jan de Vries", Initiator = "Petra Jansen (Acme Corp)", Advisor = "Dr. K. Bakker"
- WHEN the user views the participants panel (the Parties tab, board DqCaseParties)
- THEN each participant MUST be shown with their role label and name (the role codes `behandelaar`, `initiator` and `adviseur` read "Handler", "Initiator" and "Advisor", never the bare code)
- AND the handler MUST be shown in the Seats card beside the team, where a handler with the right changes it in place (that is the reassign; the list's bulk "Other case handler" reassigns many at once)
- AND an "Add party" button MUST be displayed

Amended 10 Dec 2026 to the board and the shipped Parties tab (dossiq-a5): the board draws the handler as a seat beside the team, not as a participant row with its own "Reassign" button, and names the button "Partij toevoegen".

#### Scenario CM-08b: Add participant with role type restriction (V1)

- GIVEN a case of type "Omgevingsvergunning" with allowed role types ["Aanvrager", "Behandelaar", "Technisch adviseur", "Beslisser"]
- WHEN the user clicks "Add Participant"
- THEN the role selection MUST only show roles defined by the case type
- AND the user MUST NOT be able to assign a role type not in the case type's list

#### Scenario CM-08c: Participant from BRP register

- GIVEN a case with an initiator linked to BRP person BSN "999993653"
- WHEN the user views the participants panel
- THEN the initiator MUST show the person's name from BRP (e.g., "Jan Albert de Vries")
- AND clicking the participant SHOULD show BRP details (address, BSN masked)

---

### REQ-CM-09: Custom Properties Panel

The case detail view MUST display custom properties defined by the case type.

**Feature tier**: V1

#### Scenario CM-09a: Display custom properties

- GIVEN a case of type "Omgevingsvergunning" with property definitions ["Kadastraal nummer" (text), "Bouwkosten" (number), "Oppervlakte" (number), "Bouwlagen" (number)]
- AND the case has values: Kadastraal nummer = "AMS04-A-1234", Bouwkosten = 250000, Oppervlakte = 180, Bouwlagen = 3
- WHEN the user views the custom properties panel
- THEN all 4 properties MUST be displayed with their values
- AND an "Edit Properties" button MUST be available

#### Scenario CM-09b: Empty custom properties

- GIVEN a case of type "Omgevingsvergunning" with 4 property definitions
- AND no property values have been filled
- WHEN the user views the custom properties panel
- THEN all 4 properties MUST be displayed with empty/placeholder values
- AND the panel SHOULD indicate "0 of 4 properties filled"

#### Scenario CM-09c: Property validation on edit

- GIVEN a property "Bouwkosten" of type number with min=0
- WHEN the user enters "-5000" as the value
- THEN the system MUST reject the value with error: "Bouwkosten must be 0 or greater"

---

### REQ-CM-10: Required Documents Checklist

The case detail view MUST display a checklist of required documents defined by the case type, showing which are present and which are missing.

**Feature tier**: V1

#### Scenario CM-10a: Document checklist with mixed completion

- GIVEN a case of type "Omgevingsvergunning" with required document types:
  - "Bouwtekening" (incoming, required at "In behandeling")
  - "Constructieberekening" (incoming, required at "In behandeling")
  - "Situatietekening" (incoming, required at "In behandeling")
  - "Welstandsadvies" (internal, required at "Besluitvorming")
  - "Vergunningsbesluit" (outgoing, required at "Afgehandeld")
- AND files uploaded: Bouwtekening (Jan 16), Constructieberekening (Jan 20), Situatietekening (Jan 22)
- WHEN the user views the documents panel
- THEN the header MUST show "3/5 complete"
- AND Bouwtekening, Constructieberekening, Situatietekening MUST show a checkmark with upload date
- AND Welstandsadvies MUST show a missing indicator with "required at: Besluitvorming"
- AND Vergunningsbesluit MUST show a missing indicator with "required at: Afgehandeld"

#### Scenario CM-10b: All documents present

- GIVEN a case where all 5 required documents have been uploaded
- WHEN the user views the documents panel
- THEN the header MUST show "5/5 complete"
- AND all items MUST show a checkmark

#### Scenario CM-10c: No required documents defined

- GIVEN a case type "Melding" with no document types defined
- WHEN the user views the case detail
- THEN the documents panel SHOULD either be hidden or show "No required documents for this case type"

#### Scenario CM-10d: Upload document from checklist

- GIVEN a missing document "Welstandsadvies" in the checklist
- WHEN the user clicks the upload button next to "Welstandsadvies"
- THEN the system MUST open a file upload dialog
- AND the uploaded file MUST be linked to the case with the document type "Welstandsadvies"
- AND the checklist MUST update to show the document as present

---

### REQ-CM-11: Tasks Section

The case detail view MUST display tasks linked to the case.

**Feature tier**: MVP

#### Scenario CM-11a: Display tasks with completion count

- GIVEN a case with 5 tasks: 2 completed, 1 active, 2 available
- WHEN the user views the tasks section
- THEN the header MUST show "TASKS 3/5" (or similar completion indicator)
- AND each task MUST show: title, status icon, due date (if set), assignee (if set)
- AND completed tasks MUST show a checkmark
- AND the active task MUST be visually distinct (e.g., spinner icon)
- AND an "Add Task" button MUST be available

#### Scenario CM-11b: No tasks

- GIVEN a case with no linked tasks
- WHEN the user views the tasks section
- THEN the section MUST show "No tasks" or an empty state
- AND the "Add Task" button MUST still be available

#### Scenario CM-11c: Task click navigates to task detail

- GIVEN a task "Review docs" in the tasks section
- WHEN the user clicks on the task
- THEN the system MUST navigate to the task detail view

---

### REQ-CM-12: Decisions Section

The case detail view MUST display decisions linked to the case.

**Feature tier**: V1

#### Scenario CM-12a: Display decisions

- GIVEN a case with 1 decision: "Vergunning verleend" decided on Feb 20 by "Jan de Vries"
- WHEN the user views the decisions section
- THEN the decision MUST show: title, decided date, decided by
- AND the section MUST NOT offer its own "Add Decision" button: a decision is taken from the case's lifecycle step (the lifecycle menu's decision dialog, Ruben's decision #5390/#5373 of 8 Dec 2026), so the list only shows what that step recorded

#### Scenario CM-12b: No decisions

- GIVEN a case with no decisions
- WHEN the user views the decisions section
- THEN the section MUST show "(no decisions yet)"
- AND the way to record one is the lifecycle menu's decision dialog, not a button in this section

#### Scenario CM-12c: Decision with archival rules

- GIVEN a decision "Vergunning verleend" with archiveAction "retain" and retentionPeriod "P20Y"
- WHEN the user views the decision detail
- THEN the system MUST display: "Archive: retain for 20 years"
- AND the retention end date MUST be calculated and shown

---

### REQ-CM-13: Activity Timeline

The case detail view MUST display an activity timeline showing all events related to the case in chronological order (newest first).

**Feature tier**: MVP

#### Scenario CM-13a: Activity timeline entries

- GIVEN a case "2026-042" with the following events:
  - Feb 25: Task "Review docs" assigned to Jan de Vries
  - Feb 20: Deadline passed (case is now overdue)
  - Feb 1: Status changed to "In behandeling" by Jan de Vries
  - Jan 22: Document "Situatietekening" uploaded by Petra Jansen
  - Jan 15: Case created
- WHEN the user views the activity timeline
- THEN all events MUST be displayed in reverse chronological order
- AND each entry MUST show: date, event description, actor (if applicable)
- AND deadline-passed events MUST be visually distinct (warning style)

#### Scenario CM-13b: Add note to activity

- GIVEN a case detail view with an activity timeline
- WHEN the user clicks "Add note" and enters "Wachten op welstandsadvies van externe partij"
- THEN the note MUST appear in the timeline with the current date and the user's name
- AND the note MUST be stored via Nextcloud's ICommentsManager

#### Scenario CM-13c: Activity timeline pagination

- GIVEN a case with 50 activity events
- WHEN the user views the activity timeline
- THEN the timeline MUST show the most recent 20 events by default
- AND a "Load more" button MUST be available to fetch older events

---

### REQ-CM-14: Status Change

The system MUST support changing a case's status. Status changes MUST respect case type constraints: only statuses defined by the case type are allowed, required properties MUST be satisfied, and required documents MUST be present.

**Feature tier**: MVP

#### Scenario CM-14a: Valid status change

- GIVEN a case of type "Omgevingsvergunning" currently at "Ontvangen"
- AND the case type defines statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN the handler changes the status to "In behandeling"
- THEN the status MUST be updated
- AND the audit trail MUST record: who (handler name), when (timestamp), from "Ontvangen" to "In behandeling"

#### Scenario CM-14b: Reject status not in case type

- GIVEN a case of type "Omgevingsvergunning" with statuses ["Ontvangen", "In behandeling", "Besluitvorming", "Afgehandeld"]
- WHEN an API request attempts to set status to "Bezwaar" (not in this case type's list)
- THEN the system MUST reject the change
- AND return an error: "Status 'Bezwaar' is not defined for case type 'Omgevingsvergunning'"

#### Scenario CM-14c: Status change blocked by required properties (V1)

- GIVEN a case of type "Omgevingsvergunning"
- AND property "Kadastraal nummer" has `requiredAtStatus` pointing to "In behandeling"
- AND the case has not filled "Kadastraal nummer"
- WHEN the user attempts to change status to "In behandeling"
- THEN the system MUST reject the change
- AND display: "Cannot advance to 'In behandeling': required properties missing: Kadastraal nummer"

#### Scenario CM-14d: Status change blocked by required documents (V1)

- GIVEN a case of type "Omgevingsvergunning"
- AND document type "Welstandsadvies" has `requiredAtStatus` pointing to "Besluitvorming"
- AND no file of type "Welstandsadvies" has been uploaded
- WHEN the user attempts to change status to "Besluitvorming"
- THEN the system MUST reject the change
- AND display: "Cannot advance to 'Besluitvorming': required documents missing: Welstandsadvies"

#### Scenario CM-14e: Status change triggers initiator notification

- GIVEN a case with an initiator "Petra Jansen"
- AND the target status type "In behandeling" has `notifyInitiator = true` and `notificationText = "Uw zaak is in behandeling genomen"`
- WHEN the handler changes the case to "In behandeling"
- THEN the system MUST send a notification to the initiator
- AND the notification MUST contain the text "Uw zaak is in behandeling genomen"

#### Scenario CM-14f: Status change to final status sets endDate

- GIVEN a case currently at "Besluitvorming"
- AND "Afgehandeld" is the final status (`isFinal = true`)
- WHEN the handler changes the status to "Afgehandeld"
- THEN the case `endDate` MUST be set to the current date
- AND the case MUST be marked as closed
- AND no further status changes SHOULD be allowed without explicit reopening

---

### REQ-CM-15: Case Result Recording

The system MUST support recording a result when closing a case.

**Feature tier**: MVP (basic result), V1 (result types from case type)

#### Scenario CM-15a: Record result from case type's allowed results (V1)

- GIVEN a case of type "Omgevingsvergunning" with result types ["Vergunning verleend", "Vergunning geweigerd", "Ingetrokken"]
- WHEN the handler closes the case and selects result "Vergunning verleend"
- THEN a Result object MUST be created and linked to the case
- AND the result MUST reference the "Vergunning verleend" result type
- AND the result type's archival rules MUST be recorded: `archiveAction = "retain"`, `retentionPeriod = "P20Y"`

#### Scenario CM-15b: Result required at final status

- GIVEN a case type "Omgevingsvergunning" where the final status "Afgehandeld" requires a result
- WHEN the handler attempts to set status to "Afgehandeld" without selecting a result
- THEN the system MUST prompt for a result selection
- AND the result dropdown MUST only show result types defined by the case type

#### Scenario CM-15c: Result triggers archival rules (V1)

- GIVEN a result type "Vergunning geweigerd" with `archiveAction = "destroy"` and `retentionPeriod = "P10Y"` and `retentionDateSource = "case_completed"`
- WHEN a case is closed with this result
- THEN the system MUST record: archive action = destroy, retention until = endDate + 10 years
- AND the audit trail MUST record the archival determination

---

### REQ-CM-16: Case Deadline Extension

The system MUST support extending a case's deadline when the case type allows it.

**Feature tier**: MVP

#### Scenario CM-16a: Extend deadline when allowed

- GIVEN a case of type "Omgevingsvergunning" with `extensionAllowed = true` and `extensionPeriod = "P28D"`
- AND the case has `deadline = "2026-03-12"`
- WHEN the handler requests an extension
- THEN the deadline MUST be extended to "2026-04-09" (original + 28 days)
- AND the audit trail MUST record: "Deadline extended from 2026-03-12 to 2026-04-09 by [handler name]"
- AND the extension reason SHOULD be captured

#### Scenario CM-16b: Reject extension when not allowed

- GIVEN a case of type "Klacht behandeling" with `extensionAllowed = false`
- WHEN the handler attempts to extend the deadline
- THEN the system MUST reject the request
- AND display: "Deadline extension is not allowed for case type 'Klacht behandeling'"

#### Scenario CM-16c: Extension limit (single extension)

- GIVEN a case that has already been extended once
- WHEN the handler attempts a second extension
- THEN the system SHOULD reject the request (default: one extension allowed)
- AND display: "This case has already been extended"

---

### REQ-CM-17: Case Suspension

The system SHALL support suspending a case when the case type allows it. Suspension pauses the deadline countdown.

**Feature tier**: V1

#### Scenario CM-17a: Suspend a case

- GIVEN a case of type "Omgevingsvergunning" with `suspensionAllowed = true`
- AND the case has `deadline = "2026-03-12"` and 15 days remaining
- WHEN the handler suspends the case with reason "Wachten op aanvullende gegevens van aanvrager"
- THEN the case MUST enter a suspended state
- AND the deadline countdown MUST pause (remaining days frozen at 15)
- AND the audit trail MUST record: suspension start, reason, who suspended

#### Scenario CM-17b: Resume a suspended case

- GIVEN a case suspended for 10 days with 15 days remaining at suspension
- WHEN the handler resumes the case
- THEN the deadline MUST be recalculated: new deadline = today + 15 remaining days
- AND the audit trail MUST record: suspension end, total suspended duration (10 days), who resumed

#### Scenario CM-17c: Reject suspension when not allowed

- GIVEN a case of type "Melding" with `suspensionAllowed = false`
- WHEN the handler attempts to suspend the case
- THEN the system MUST reject the request
- AND display: "Suspension is not allowed for case type 'Melding'"

#### Scenario CM-17d: Suspension visibility in dashboard

- GIVEN 2 suspended cases
- WHEN the user views the dashboard
- THEN suspended cases MUST NOT count toward the overdue KPI
- AND the dashboard MAY show a separate "Suspended" indicator

---

### REQ-CM-18: Sub-Cases

The system SHALL support parent/child case hierarchies. A sub-case is a full case linked to a parent case.

**Feature tier**: V1

#### Scenario CM-18a: Create a sub-case

- GIVEN an existing case "Bouwproject Centrum" (identifier "2026-042")
- WHEN the user clicks "Create Sub-case" and selects case type "Omgevingsvergunning" with title "Vergunning fundering"
- THEN a new case MUST be created with `parentCase` referencing "2026-042"
- AND the sub-case MUST have its own lifecycle, deadline, and status independent of the parent

#### Scenario CM-18b: Sub-cases displayed on parent

- GIVEN a parent case "2026-042" with 2 sub-cases: "Vergunning fundering" (active) and "Vergunning gevel" (completed)
- WHEN the user views the parent case detail
- THEN the sub-cases section MUST list both sub-cases with their status and deadline
- AND each sub-case MUST be clickable to navigate to its detail view

#### Scenario CM-18c: Navigate from sub-case to parent

- GIVEN a sub-case "Vergunning fundering" with parent "Bouwproject Centrum"
- WHEN the user views the sub-case detail
- THEN a breadcrumb or link MUST be displayed: "Parent case: Bouwproject Centrum (2026-042)"
- AND clicking it MUST navigate to the parent case detail

#### Scenario CM-18d: Sub-case type restrictions (V1)

- GIVEN a parent case type "Bouwproject" with `subCaseTypes` referencing ["Omgevingsvergunning", "Sloopvergunning"]
- WHEN the user creates a sub-case
- THEN the case type selection MUST only show "Omgevingsvergunning" and "Sloopvergunning"
- AND the user MUST NOT be able to select a case type not in the parent's `subCaseTypes` list

---

### REQ-CM-19: Confidentiality Levels

The system SHALL support confidentiality levels on cases, defaulting from the case type.

**Feature tier**: V1

#### Scenario CM-19a: Inherit confidentiality from case type

- GIVEN a case type "Omgevingsvergunning" with `confidentiality = "internal"`
- WHEN a new case is created
- THEN the case `confidentiality` MUST default to "internal"

#### Scenario CM-19b: Override confidentiality on case

- GIVEN a case with default confidentiality "internal"
- WHEN the handler changes the confidentiality to "confidential"
- THEN the case `confidentiality` MUST be updated to "confidential"
- AND the audit trail MUST record the change

#### Scenario CM-19c: Confidentiality level options

- GIVEN the confidentiality enum with 8 levels (public through top_secret)
- WHEN the user views the confidentiality dropdown on a case
- THEN all 8 levels MUST be available for selection
- AND the levels MUST be ordered from least to most restrictive

---

### REQ-CM-20: Case Validation Rules

The system MUST enforce validation rules when creating or modifying cases.

**Feature tier**: MVP

#### Scenario CM-20a: Title is required

- GIVEN a case creation or update form
- WHEN the user submits with an empty title
- THEN the system MUST reject the submission with error: "Title is required"

#### Scenario CM-20b: Case type is required

- GIVEN a case creation form
- WHEN the user submits without selecting a case type
- THEN the system MUST reject the submission with error: "Case type is required"

#### Scenario CM-20c: Case type must be published

- GIVEN a case type "Bezwaarschrift" with `isDraft = true`
- WHEN a user submits a case creation with this type
- THEN the system MUST reject with error: "Case type 'Bezwaarschrift' is a draft and cannot be used to create cases"

#### Scenario CM-20d: Case type must be within validity window

- GIVEN a case type with `validFrom = "2026-06-01"` and today is "2026-02-25"
- WHEN a user submits a case creation with this type
- THEN the system MUST reject with error: "Case type is not yet valid (valid from 2026-06-01)"

#### Scenario CM-20e: Start date must not be in the future

- GIVEN a case creation form
- WHEN the user sets startDate to a date in the future
- THEN the system SHOULD warn but MAY allow (some jurisdictions allow future-dated cases)

---

### REQ-CM-21: Case Deadline Countdown Display

The system MUST display deadline countdowns on cases across all views (list, detail, My Work).

**Feature tier**: MVP

#### Scenario CM-21a: Days remaining display

- GIVEN a case with `deadline = "2026-03-15"` and today is "2026-02-25"
- WHEN displayed in the case list or detail view
- THEN the system MUST show "18 days" (or "18 days remaining")
- AND the indicator MUST use a neutral/positive style (e.g., no color or green)

#### Scenario CM-21b: Due tomorrow

- GIVEN a case with deadline = tomorrow
- WHEN displayed in any view
- THEN the system MUST show "1 day" (or "Due tomorrow")
- AND the indicator MUST use a warning style (e.g., yellow/amber)

#### Scenario CM-21c: Overdue display

- GIVEN a case with `deadline = "2026-02-20"` and today is "2026-02-25"
- WHEN displayed in any view
- THEN the system MUST show "5 days overdue" (or "5d overdue")
- AND the indicator MUST use an error/danger style (e.g., red)

#### Scenario CM-21d: Due today

- GIVEN a case with deadline = today
- WHEN displayed in any view
- THEN the system MUST show "Due today"
- AND the indicator MUST use a warning style

---

### REQ-CM-22: Audit Trail

The system MUST maintain a complete audit trail for all case modifications. The audit trail is published via Nextcloud's Activity system (`OCP\Activity\IManager`).

**Feature tier**: MVP

#### Scenario CM-22a: Status change audit entry

- GIVEN a case "2026-042"
- WHEN the handler changes status from "Ontvangen" to "In behandeling"
- THEN the audit trail MUST record: event type "case_status_change", user "Jan de Vries", timestamp, from status "Ontvangen", to status "In behandeling"

#### Scenario CM-22b: Property change audit entry

- GIVEN a case "2026-042"
- WHEN the user changes description from "Verbouwing" to "Verbouwing woonhuis, 3 bouwlagen"
- THEN the audit trail MUST record: event type "case_update", user, timestamp, field "description", old value, new value

#### Scenario CM-22c: Deadline extension audit entry

- GIVEN a case "2026-042"
- WHEN the handler extends the deadline
- THEN the audit trail MUST record: event type "case_extension", user, timestamp, old deadline, new deadline, reason

#### Scenario CM-22d: Case creation audit entry

- GIVEN a user creating a new case
- WHEN the case is successfully created
- THEN the audit trail MUST record: event type "case_created", user, timestamp, case type, initial status, calculated deadline

#### Scenario CM-22e: Audit trail immutability

- GIVEN an audit trail entry for a status change
- WHEN any user (including admin) attempts to modify or delete the entry
- THEN the system MUST reject the modification
- AND the audit trail MUST remain immutable

---

### REQ-CM-23: Case Search

The system MUST provide full-text search across cases matching against title, description, identifier, and custom property values.

**Feature tier**: MVP

#### Scenario CM-23a: Search by identifier

- GIVEN a case with identifier "2026-042"
- WHEN the user searches for "2026-042"
- THEN the case MUST appear in results
- AND the search MUST be an exact or prefix match on the identifier field

#### Scenario CM-23b: Search by title keyword

- GIVEN cases with titles "Bouwvergunning Keizersgracht 100" and "Bouwvergunning Prinsengracht 50"
- WHEN the user searches for "Prinsengracht"
- THEN only "Bouwvergunning Prinsengracht 50" MUST appear
- AND the search MUST be case-insensitive

#### Scenario CM-23c: Search by description content

- GIVEN a case with description "Verbouwing woonhuis, 3 bouwlagen, 180 m2"
- WHEN the user searches for "bouwlagen"
- THEN the case MUST appear in results

#### Scenario CM-23d: Search with no results

- GIVEN no cases match the search term "nonexistent"
- WHEN the user searches
- THEN the system MUST display "No cases found matching 'nonexistent'"
- AND the system MUST NOT show an error

---

## UI References

- **Case List View**: See wireframe 3.2 in DESIGN-REFERENCES.md
- **Case Detail View**: See wireframe 3.3 in DESIGN-REFERENCES.md (status timeline, info panel, deadline panel, participants, custom properties, document checklist, tasks, decisions, activity timeline, sub-cases)
- **My Work View**: See wireframe 3.5 in DESIGN-REFERENCES.md (overdue / due this week / upcoming sections)
- **Dashboard**: See wireframe 3.1 in DESIGN-REFERENCES.md (case count widgets, status distribution, overdue list)

## Dependencies

- **Case Types spec** (`../case-types/spec.md`): Case type MUST be published and valid to create cases. Case type controls statuses, deadlines, confidentiality defaults, document types, property definitions, result types, and role types.
- **OpenRegister**: All case data is stored as OpenRegister objects in the `dossiq` register under the `case` schema.
- **Nextcloud Activity**: Audit trail events are published via `OCP\Activity\IManager`.
- **Nextcloud Comments**: Case notes use `OCP\Comments\ICommentsManager`.
- **Nextcloud Files**: Document uploads reference Nextcloud file IDs via `OCP\Files\IRootFolder`.

### Current Implementation Status

**Substantially implemented (MVP).** Core case management functionality is in place.

**Implemented:**
- Case CRUD via OpenRegister object store (`src/store/modules/object.js` using `createObjectStore` with filesPlugin, auditTrailsPlugin, relationsPlugin).
- Case list and detail are rendered by the CnAppRoot manifest shell (no `src/views/cases/CaseList.vue` / `CaseDetail.vue` SPA view files exist). The case components below (StatusTimeline, QuickStatusDropdown, DeadlinePanel, ParticipantsSection, ResultSection, etc.) are real and mounted within that manifest-driven layout.
- Case creation dialog (`src/views/cases/CaseCreateDialog.vue`) with case type selection.
- Status timeline visualization (`src/views/cases/components/StatusTimeline.vue`) showing passed/current/future status dots with dates.
- Quick status change from list (`src/views/cases/components/QuickStatusDropdown.vue`).
- Deadline panel (`src/views/cases/components/DeadlinePanel.vue`) with countdown, overdue display, extension info and request button.
- Participants panel (`src/views/cases/components/ParticipantsSection.vue`) with role groups, add participant dialog, handler assignment.
- Activity timeline (`src/views/cases/components/ActivityTimeline.vue`) with add note, chronological events.
- Result section (`src/views/cases/components/ResultSection.vue`).
- Case validation utilities (`src/utils/caseValidation.js`).
- Case helper utilities (`src/utils/caseHelpers.js`) with `formatDeadlineCountdown`, `isCaseOverdue`, `formatDateShort`.
- Duration helpers (`src/utils/durationHelpers.js`) for ISO 8601 duration display.
- ZGW Zaken API compatibility via `ZrcController` (`lib/Controller/ZrcController.php`) and `ZgwZrcRulesService` (`lib/Service/ZgwZrcRulesService.php`) handling zaken, statussen, resultaten, rollen, zaakeigenschappen, zaakinformatieobjecten, zaakobjecten, klantcontacten.
- ZGW business rules enforcement (`lib/Service/ZgwBusinessRulesService.php`, `lib/Service/ZgwRulesBase.php`).
- OpenRegister schemas for case (`case_schema`), status (`status_schema`), statusRecord (`status_record_schema`), role (`role_schema`), result (`result_schema`), caseProperty (`case_property_schema`), caseDocument (`case_document_schema`), caseObject (`case_object_schema`).
- Router with case routes: `/cases` (list), `/cases/:id` (detail).
- Overdue case visual highlighting in case list (via `getRowClass` and `getDeadlineClass`).

**Not yet implemented or partial:**
- REQ-CM-09: Custom properties panel in case detail (schema exists but no property editor UI in case detail).
- REQ-CM-10: Required documents checklist (document types exist but no checklist UI matching uploaded files against requirements).
- REQ-CM-14c/d: Status change blocking by required properties or documents (V1).
- REQ-CM-14e: Status change triggering initiator notification (schema supports it but notification delivery not confirmed).
- REQ-CM-17: Case suspension with deadline pause/resume (V1).
- REQ-CM-18: Sub-cases / parent-child relationships (V1).
- REQ-CM-19: Confidentiality level enforcement (field exists in schema but no access control enforcement).
- REQ-CM-22: Audit trail via Nextcloud Activity (`OCP\Activity\IManager`) -- not confirmed as implemented; audit trails plugin exists in object store but integration with Nextcloud Activity system unclear.
- REQ-CM-23: Case search (keyword search against title and description) -- partial, relies on OpenRegister _search parameter.
- Filter by priority, handler, overdue status in case list.

### Standards & References

- **ZGW Zaken API (VNG)**: Full compatibility layer via `ZrcController` and `ZgwZrcRulesService` implementing VNG Zaken API patterns (zaken, statussen, resultaten, rollen, zaakeigenschappen, zaakinformatieobjecten).
- **CMMN 1.1**: Case modeled as CasePlanModel with HumanTask, Milestone, and case lifecycle concepts.
- **Schema.org**: Case typed as `schema:Project` with `schema:name`, `schema:identifier`, `schema:startDate`, `schema:endDate`.
- **ISO 8601**: Duration format for processing deadlines, extension periods.
- **WCAG AA**: Accessible case list and detail views required.
- **GEMMA**: Zaakgericht werken reference architecture compliance.
- **Archiefwet**: Case result types with archival rules (retain/destroy, retention period).
- **Awb**: Administrative law requirements for case handling deadlines and notifications.
- **Competitor reference**: Dimpact ZAC uses Flowable CMMN engine for case lifecycle, Solr for case search, and OPA for authorization. CaseFabric provides visual CMMN case modeling. Flowable Platform has native CMMN case plan execution with milestone tracking.

### Requirement: A handler links an object to a case from its page (REQ-CRS-26)

The Objects tab of a case SHALL offer Link object. It SHALL ask the object type, the identification and a description, and SHALL save a caseObject on the open case.

Rows: `2.15` (dossiq matrix).

#### Scenario: A building is linked
@e2e tests/e2e/case-objects.spec.ts
- **GIVEN** a case without objects
- **WHEN** a handler links the building 0363100012345678
- **THEN** the Objects tab lists that building

### Requirement: An admin reads a case's flow variables and run log (REQ-CRS-27)

An administrator inspecting a case SHALL be able to read, per flow run on that case, the variables the run holds and the log of the steps it took. A handler SHALL NOT be offered this view.

Rows: `2.22` (dossiq matrix).

#### Scenario: A run's variables and steps
@e2e exclude needs a finished flow run on a case, which the e2e seed does not make; covered by tests/vitest/caseFlowRunsDialog.spec.js and tests/vitest/caseActionsMenu.spec.js
- **GIVEN** a case with one finished flow run
- **WHEN** an administrator inspects its flow runs
- **THEN** the run shows its variables and each step it took

### Requirement: A handler looks up an address object and links it to the case (REQ-CRS-32)

A handler SHALL be able to search an address, pick the address object the registry answers, and link it to the case. The link SHALL carry the registry identification of the object.

Rows: `5.10` (dossiq matrix).

#### Scenario: An address is linked
@e2e exclude needs PDOK's address lookup, which the e2e instance cannot reach; covered by tests/vitest/caseLocationDialog.spec.js and tests/Unit/Service/Registry/BagObjectReaderTest.php
- **GIVEN** a handler on a case
- **WHEN** they search "Molenweg 4" and pick the answer
- **THEN** the case is linked to that address object with its registry identification

### Requirement: An approved destruction list destroys its cases (REQ-CRS-44)

Once a destruction list is approved, every case on it SHALL be destroyed together with its documents and process data. The record SHALL name who approved the list, and a case under a legal hold SHALL be left out.

Rows: `13.10` (dossiq matrix).

#### Scenario: A held case stays
@e2e exclude not ticked: task 1.23 waits on openregister#11629; destroys cases, which the e2e instance cannot do safely
- **GIVEN** an approved destruction list of three cases, one under a legal hold
- **WHEN** the destruction runs
- **THEN** two cases are gone and the held case remains

### Requirement: Next step links to the decision dialog

"Next step" SHALL keep opening the lifecycle menu (board DqVolgendeStap). A page MAY configure the menu with `dialogLinks` (`[{ action: <header action id>, label }]`); the menu SHALL show each link only once the case is read, only where that header action's `visibleWhen` holds for the case, and only when the page can open it, and pressing it SHALL close the menu and open that dialog. The decide stage's Next step and the lifecycle menu SHALL link "Record the decision" to the Woo decision dialog (`assessment-decide`) (Ruben's decision on dossiq#5390, 8 Dec 2026).

#### Scenario: Recording the decision from Next step

- **GIVEN** a Woo request at the decide stage
- **WHEN** the handler presses Next step
- **THEN** the lifecycle menu opens and offers "Record the decision"
- **AND** pressing it closes the menu and opens the Woo decision dialog

#### Scenario: Another case type

- **GIVEN** a case that is not a Woo request
- **WHEN** the handler opens the lifecycle menu
- **THEN** it offers no "Record the decision" link
