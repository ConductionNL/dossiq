---
status: done
---

# Case Dashboard View Specification

## OR Capability Citations

This spec consumes the following OpenRegister capabilities (per
ADR-022, dossiq-adopt-or-abstractions):

- `aggregations-backend-native` — KPI cards on the case dashboard bind
  directly to the aggregations endpoint via
  `x-openregister-aggregations` annotations on the case schema; no
  custom dashboard service. See
  `openregister/openspec/changes/aggregations-backend-native/`.

## Purpose

The Case Dashboard View is the primary working screen for behandelaars. It combines all relevant information for a single case into one integrated view: timeline, documents, status, tasks, contactmomenten, besluiten, and linked objects. While the Case Management spec (`../case-management/spec.md`) defines the data model and individual panels (REQ-CM-06 through REQ-CM-13), this spec defines how those panels are composed into a cohesive working screen with interactions between them.

**Tender demand**: This is not a separately tendered capability but underpins the 83% (57/69) that require "zaakgericht werken." Every tender evaluation includes a demo of the case detail screen. Usability of this view is the #1 factor in user acceptance.
**Relationship to existing specs**: This spec COMPOSES elements from `case-management` (panels), `task-management` (task section), `roles-decisions` (participants, decisions), and `dashboard` (app-level overview). It adds layout, interactions, and cross-panel behaviors.
**Feature tier**: MVP (layout, panel composition, navigation), V1 (configurable layout, quick actions, keyboard shortcuts, contactmomenten, linked objects)

**Reconciled 11 Dec 2026 (cov-unit-7 NOTE 01:44:56Z):** REQ-CDV-01..12 were written for the 2025 wireframe below (Pinia panels, an isFinal dropdown, a Verwijderen dialog). The case page that ships is the manifest `CnDetailPage` of REQ-CDV-13..23. Each of REQ-CDV-02..12 now carries a note saying what was amended, superseded or not built, and each scenario either describes the shipped behaviour with its test or carries an `@e2e exclude` naming what replaced it.

**Competitive context**: Dimpact ZAC uses an Angular SPA with Material UI and a tabbed case detail view (zaak-view). Key features include: full audit trail in a history tab, WebSocket-driven real-time updates (screen events), BAG object linking, and betrokkenen management. The ZAC case view integrates with Solr for search and Flowable for process state. Dossiq uses the `CnDetailPage` layout from `@conduction/nextcloud-vue` with a sidebar model, providing a more Nextcloud-native feel.

## Layout

The 2025 wireframe, kept for history. The shipped layout is the board's (REQ-CDV-14, REQ-CDV-16).

```
+-------------------------------------------------------------+
| [<- Cases]  Bouwvergunning Keizersgracht 100  [2026-042]    |
| ============= Status Timeline ============================== |
| * Ontvangen -> * In behandeling -> o Besluitvorming -> o Afg |
+------------------------------+------------------------------+
| LEFT COLUMN (60%)            | RIGHT COLUMN (40%)           |
|                              |                              |
| +---------------------------+| +---------------------------+|
| | Activity Timeline         || | Case Info Panel           ||
| | (newest first)            || | Type, Priority, Handler   ||
| | - Task assigned...        || | Confidentiality           ||
| | - Status changed...       || +---------------------------+|
| | - Document uploaded...    || +---------------------------+|
| | - Note added...           || | Deadline Panel            ||
| | - Contactmoment...        || | 15 days remaining         ||
| |                           || | Started: Jan 15           ||
| +---------------------------+| | Deadline: Mar 12          ||
|                              | +---------------------------+|
| +---------------------------+| +---------------------------+|
| | Documents                 || | Participants              ||
| | 3/5 required docs         || | Handler: Jan de Vries     ||
| | - Bouwtekening [ok]       || | Aanvrager: Petra Jansen   ||
| | - Constructie... [ok]     || +---------------------------+|
| +---------------------------+| +---------------------------+|
|                              | | Tasks  3/5                ||
|                              | | [v] Ontvangstbevestiging  ||
|                              | | [>] Review docs           ||
|                              | | [ ] Leges berekenen       ||
|                              | +---------------------------+|
|                              | +---------------------------+|
|                              | | Custom Properties         ||
|                              | | Bouwkosten: EUR 180,000   ||
|                              | | Oppervlakte: 180 m2       ||
|                              | +---------------------------+|
|                              | +---------------------------+|
|                              | | Decisions                 ||
|                              | | (no decisions yet)        ||
|                              | +---------------------------+|
|                              | +---------------------------+|
|                              | | Linked Objects            ||
|                              | | BAG: Keizersgracht 100    ||
|                              | | BRP: Petra Jansen         ||
|                              | +---------------------------+|
+------------------------------+------------------------------+
```

## Requirements

---

### REQ-CDV-01: Integrated Case Working Screen

The system MUST provide a single integrated view that combines all case-related information and actions, using the `CnDetailPage` component from `@conduction/nextcloud-vue`.

**Feature tier**: MVP

#### Scenario CDV-01a: Load case dashboard
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN case "Bouwvergunning Keizersgracht 100" (identifier "2026-042")
- WHEN the behandelaar navigates to the case (from case list, My Work, or direct URL)
- THEN the system MUST display all panels in a single scrollable view: status timeline (top), activity timeline (left), case info + deadline + participants + tasks + properties + decisions + documents + linked objects (right)
- AND all data MUST load within 3 seconds (including all panel data)
- AND the URL MUST be bookmarkable: `/apps/dossiq/cases/2026-042`

#### Scenario CDV-01b: Load case from different entry points
@e2e exclude router-level: every entry point opens the same page by its address (CDV-01a); the trail goes to the Cases list (REQ-CDV-15), not back to the entry point, and the list keeps its place (REQ-CPL-01, case-page-and-list-as-a-place.spec.ts)

- GIVEN the case "2026-042" exists
- WHEN the behandelaar navigates from:
  - Case list: clicking the row in the case list
  - My Work: clicking a case item in the personal work queue
  - Werkvoorraad: clicking a case item in the team work queue
  - Direct URL: pasting `/apps/dossiq/cases/2026-042`
  - Notification: clicking a Nextcloud notification linking to the case
- THEN the same case dashboard MUST render in all cases
- AND the "Back" button MUST navigate to the entry point (not always the case list)

#### Scenario CDV-01c: Case not found
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN a user navigates to `/apps/dossiq/cases/nonexistent-id`
- THEN the system MUST display a 404 state: "Zaak niet gevonden"
- AND a "Terug naar overzicht" button MUST be available

#### Scenario CDV-01d: Loading state
@e2e exclude the loading state is nextcloud-vue CnDetailPage chrome, tested there; dossiq declares no skeleton of its own

- GIVEN case data is being fetched from OpenRegister
- WHEN the page renders before data arrives
- THEN skeleton placeholders MUST be shown for each panel card (not a single spinner)
- AND the status timeline, KPI cards, and panel headers MUST render immediately with skeleton content

---

### REQ-CDV-02: Cross-Panel Interactions

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** the case page is the manifest `CnDetailPage` with five tabs and Meer (REQ-CDV-16), not a set of Pinia panels. What carries over: a move on the lifecycle timeline, a completed task, a changed handler and a decision show on the page without a reload, and every write lands on the one History (REQ-CDV-17, REQ-CDV-20). There is no document checklist panel (see REQ-CDV-06).

Actions in one panel MUST immediately reflect in other panels without requiring a page reload, using Pinia store reactivity.

**Feature tier**: MVP

#### Scenario CDV-02a: Status change updates timeline
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- GIVEN a case on the case page
- WHEN the handler moves it to the next stage on the lifecycle timeline
- THEN the timeline marks the new step without a page reload
- AND the move is written to the case's History (REQ-CDV-17)

#### Scenario CDV-02b: Document upload updates checklist
@e2e exclude REQ-CDV-06 is superseded (no checklist panel); a missing required document refuses the move that needs it, case-required-document-blocks-status.spec.ts

- GIVEN the behandelaar uploads a document "Welstandsadvies" via the documents panel
- THEN the documents checklist MUST update: "Welstandsadvies" changes from missing to present (checkmark)
- AND the completion count MUST update: "4/5 complete"
- AND the activity timeline MUST show: "Document 'Welstandsadvies' toegevoegd door [user]"

#### Scenario CDV-02c: Task completion updates progress
@e2e tests/e2e/case-task-pane.spec.ts

- GIVEN an open task on the case
- WHEN the handler completes it from the case page
- THEN the task is confirmed by name, the page stays on the case and the next task is shown
- AND the last task completed leaves the empty text, and View all lists it as completed

#### Scenario CDV-02d: Participant change updates info panel
@e2e exclude the handler seat changes in place and is stored at once (CDV-03d, case-working-screen.spec.ts); the change lands on History through the audit trail (REQ-CDV-17); there is no separate info panel to update

- GIVEN the behandelaar changes the handler from "Jan" to "Maria" via the participants panel
- THEN the case info panel MUST immediately update the handler display to "Maria"
- AND the activity timeline MUST show: "Behandelaar gewijzigd van Jan naar Maria"

#### Scenario CDV-02e: Decision creation updates decisions panel
@e2e exclude decisions come from the lifecycle step's decision dialog, not a decisions panel (REQ-CM-12a/12b, Ruben 8 Dec #5390/#5373); the Decisions tab lists them, case-decisions-tab.spec.ts

- GIVEN the behandelaar creates a new besluit via the decisions panel
- THEN the decisions panel MUST immediately show the new besluit with: type, datum, toelichting
- AND the activity timeline MUST show: "Besluit vastgesteld: [besluit type]"
- AND if the besluit triggers a status change, the status timeline MUST update

---

### REQ-CDV-03: Quick Actions

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** the quick actions are the lifecycle timeline's stage buttons, the History tab's note field, the handler seat, the Tasks tab's New task and the Files tab's Add files and drop zone. A dialog opens where a form is needed (a result, a task); that is the board's design, not a regression.

The case dashboard MUST provide quick actions for the most common operations without opening modal dialogs.

**Feature tier**: MVP

#### Scenario CDV-03a: Quick status change on the lifecycle timeline
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- GIVEN the case page is open
- WHEN the handler looks at the lifecycle timeline
- THEN only the moves this user may make are offered, as stage buttons (no dropdown)
- AND a failed guard disables the button and names what is missing
- AND closing the case asks for a result, and its confirm button stays disabled until one is picked

#### Scenario CDV-03b: Quick note addition
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN the activity timeline panel
- WHEN the behandelaar types in the "Add note" input and presses Enter
- THEN the note MUST be saved to the case's activity array via `objectStore.saveObject()`
- AND the note MUST appear at the top of the timeline with timestamp and user
- AND the input MUST clear for the next note

#### Scenario CDV-03c: Quick task creation
@e2e tests/e2e/case-tasks-tab-with-tasks.spec.ts

- GIVEN the Tasks tab of a case
- WHEN the handler clicks New task
- THEN the task form opens for this case (also when the case has no tasks yet, case-tasks-card-empty.spec.ts)
- AND the tab shows how many tasks are open and done, each with its state, due date and handler
- AND clicking a task opens that task

#### Scenario CDV-03d: Quick handler assignment
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN the participants section shows no handler assigned
- WHEN the behandelaar types a username in the handler field
- THEN the system MUST autocomplete from Nextcloud users
- AND selecting a user MUST immediately persist the assignment via `objectStore.saveObject()`

#### Scenario CDV-03e: Quick document upload
@e2e tests/e2e/case-documents-on-the-case.spec.ts

- GIVEN the Files tab of a case
- WHEN the handler clicks Add files or drags files over the list
- THEN Add files is a button and a drag shows the drop state (REQ-CDV-22)
- AND a file in the case folder is a document with derived defaults

---

### REQ-CDV-04: Contactmomenten Integration

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** contact moments are listed on the case's Contact tab (Log contact, newest first), not interleaved in the History timeline. The 2025 channel-icon and click-through-to-Pipelinq wording is retired.

The case dashboard MUST display contactmomenten (contact moments) linked to the case, showing all interactions with the initiator/aanvrager.

**Feature tier**: V1

#### Scenario CDV-04a: Contact moments on the Contact tab
@e2e tests/e2e/case-communication.spec.ts

- GIVEN a case with logged contact moments
- WHEN the handler opens the Contact tab
- THEN the tab lists this case's contacts and not another case's
- AND the newest contact is the first row
- AND a call logged with Log contact carries the case and the signed-in user and shows up in the tab

#### Scenario CDV-04b: Contactmoment channel icons
@e2e exclude channel icons and the click-through to Pipelinq were the 2025 wireframe; the Log contact form asks for the channel and the Contact tab lists it per row, case-communication.spec.ts

- GIVEN contactmomenten with different channels
- THEN each channel MUST have a distinct icon: phone icon for telefoon, email icon for e-mail, person icon for balie, chat icon for chat
- AND the channel label MUST be shown as tooltip on hover

#### Scenario CDV-04c: No contactmomenten available
@e2e tests/e2e/case-communication.spec.ts

- GIVEN a case with no contact moments
- WHEN the handler opens the case page
- THEN the Contact tab is shown with its empty state
- AND History works as for any case

---

### REQ-CDV-05: Linked Cases and Objects

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** sub-cases are the Sub-cases section of the case page; linked objects (BAG and other object types) are the Objects tab, linked with Link object; persons are parties on the Parties tab (REQ-CM-08), not 'BRP Persoon' rows in an objects panel.

The case dashboard MUST display linked cases (parent/child, related) and linked objects (BAG addresses, BRP persons).

**Feature tier**: V1

#### Scenario CDV-05a: Display sub-cases
@e2e tests/e2e/case-sub-cases-on-the-page.spec.ts

- GIVEN a parent case with two sub-cases
- WHEN the handler views the parent's case page
- THEN both sub-cases are listed with status, assignee and deadline, and rolled up
- AND clicking one opens that sub-case

#### Scenario CDV-05b: Display linked objects
@e2e tests/e2e/case-objects.spec.ts

- GIVEN a case linked to an object (a building, an address, any object type)
- WHEN the handler opens the Objects tab
- THEN the tab lists this case's objects and not another case's
- AND the sidebar groups them by object type

#### Scenario CDV-05c: Display linked BRP person
@e2e exclude a person on a case is a party on the Parties tab (REQ-CM-08, board DqCaseParties), case-parties.spec.ts; there is no BRP row in an objects panel

- GIVEN a case linked to a BRP persoon BSN "999993653" (Suzanne Moulin)
- WHEN the behandelaar views the case dashboard
- THEN the "Gekoppelde objecten" panel MUST show: type "BRP Persoon", naam, BSN (partially masked: ***93653)
- AND clicking MUST open the person details (if authorized)

#### Scenario CDV-05d: Add linked object
@e2e tests/e2e/case-objects.spec.ts

- GIVEN the Objects tab of a case
- WHEN the handler uses Link object
- THEN the form asks for the object's fields and never for the case
- AND the linked object carries the case and shows up in the tab
- AND a link without an object type cannot be saved and the field is marked

#### Scenario CDV-05e: No linked objects
@e2e tests/e2e/case-objects.spec.ts

- GIVEN a case with no linked objects
- WHEN the handler opens the Objects tab
- THEN the tab shows its empty state and the way to link one

---

### REQ-CDV-06: Document Checklist Panel

**Superseded (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** the case page has no document checklist panel. Files is the case folder and nothing else (REQ-CDV-16, REQ-CDV-21, REQ-CDV-22); a required document that is missing refuses the status move that needs it and names it (case-required-document-blocks-status.spec.ts). The scenarios below describe the retired panel and are kept for history, not as the current contract.

The case dashboard MUST display a document checklist showing required and uploaded documents per case type.

**Feature tier**: V1

#### Scenario CDV-06a: Display required documents
@e2e exclude REQ-CDV-06 is superseded (no checklist panel); Files is the case folder (REQ-CDV-16), a missing required document refuses its move, case-required-document-blocks-status.spec.ts

- GIVEN a case type "Omgevingsvergunning Bouw" with required documents: bouwtekening, constructieberekening, situatietekening, welstandsadvies, foto's bestaande situatie
- AND 3 of 5 documents have been uploaded
- WHEN the behandelaar views the documents panel
- THEN each required document type MUST show: name, status (uploaded/missing), upload date (if uploaded)
- AND the completion count MUST show: "3/5 documenten compleet"
- AND missing documents MUST be visually distinct (greyed out or with warning icon)

#### Scenario CDV-06b: Upload document to checklist slot
@e2e exclude REQ-CDV-06 is superseded; files are added with Add files or a drop (REQ-CDV-22), case-documents-on-the-case.spec.ts

- GIVEN the "Welstandsadvies" slot is empty
- WHEN the behandelaar clicks the upload button next to "Welstandsadvies"
- THEN a file picker MUST open (Nextcloud file picker or drag-and-drop zone)
- AND the uploaded file MUST be stored in the case's document folder in Nextcloud Files
- AND a `caseDocument` record MUST be created linking the file to the document type

#### Scenario CDV-06c: Additional (non-required) documents
@e2e exclude REQ-CDV-06 is superseded; every file is a row of the Files tab, documents from another case are linked rows (REQ-CDV-21)

- GIVEN the case has 2 additional documents uploaded that don't match a required type
- WHEN viewing the documents panel
- THEN the additional documents MUST be listed separately under "Overige documenten"
- AND each document MUST show: filename, size, upload date, uploader

---

### REQ-CDV-07: Responsive Layout

**Superseded (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** the layout is the board's (identity row, five tabs and Meer, right column of case collections; REQ-CDV-14, REQ-CDV-16). How the strip behaves at 1024 px is the scenario 'The five tabs fit a laptop screen'. A print layout is not built. The scenarios below describe the 2025 wireframe and are kept for history.

The case dashboard MUST be usable on different screen sizes, following Nextcloud's responsive design patterns.

**Feature tier**: MVP

#### Scenario CDV-07a: Desktop layout (>1200px)
@e2e exclude REQ-CDV-07 is superseded; the layout is the board's, tested in case-detail-kpis-and-tabs.spec.ts and case-header.spec.ts

- GIVEN a desktop screen with width 1440px
- THEN the layout MUST use the two-column layout (60/40 split) as shown in the wireframe
- AND all panels MUST render side-by-side

#### Scenario CDV-07b: Tablet layout (768-1200px)
@e2e exclude REQ-CDV-07 is superseded; the strip at 1024 px is the scenario 'The five tabs fit a laptop screen' (REQ-CDV-16)

- GIVEN a tablet screen with width 1024px
- THEN the layout MUST stack panels in a single column: status timeline, case info, deadline, activity timeline, tasks, documents, participants, properties, decisions, linked objects
- AND touch targets MUST be at least 44x44px per WCAG AA

#### Scenario CDV-07c: Print view
@e2e exclude REQ-CDV-07 is superseded; no print layout is built

- GIVEN the behandelaar pressing Ctrl+P on the case dashboard
- THEN the print layout MUST show all case information in a clean, printable format
- AND the status timeline MUST be rendered as a text list (not interactive dots)
- AND action buttons (Save, Delete) MUST be hidden in print view
- AND the print output MUST include a header with case identifier, date printed, and Dossiq branding

---

### REQ-CDV-08: Keyboard Navigation

**Not built (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** the manifest case page has no keyboard shortcuts of its own; no change carries them. The scenarios stay as a V1 wish and carry an exclude so the coverage count does not read them as a gap in shipped work.

The case dashboard SHALL support keyboard shortcuts for power users, consistent with Nextcloud keyboard shortcut conventions.

**Feature tier**: V1

#### Scenario CDV-08a: Keyboard shortcuts
@e2e exclude not built: the manifest case page has no keyboard shortcuts (REQ-CDV-08 note)

- GIVEN the case dashboard is focused
- THEN the following shortcuts MUST work:
  - `N` -- focus the "Add note" input in the activity timeline
  - `T` -- focus the "Add task" input in the tasks panel
  - `S` -- open the status change dropdown
  - `D` -- open the document upload dialog
  - `Esc` -- close any open dropdown or dialog
  - `?` -- show keyboard shortcut help overlay

#### Scenario CDV-08b: Shortcut conflicts
@e2e exclude not built: no shortcuts, so nothing to conflict (REQ-CDV-08 note)

- GIVEN the user is typing in a text input (note, task title, etc.)
- WHEN pressing shortcut keys (N, T, S, D)
- THEN the shortcuts MUST NOT fire while a text input has focus
- AND only `Esc` MUST work to blur the input

#### Scenario CDV-08c: Shortcut help overlay
@e2e exclude not built: no shortcut help overlay (REQ-CDV-08 note)

- GIVEN the user presses `?`
- THEN a modal MUST display all available shortcuts with descriptions
- AND pressing `Esc` or `?` again MUST close the overlay

---

### REQ-CDV-09: Custom Properties Panel

**Superseded (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** case type questions (property definitions) are asked on the New case form and stored on the case (case-create-form.spec.ts); on the case page they are fields of the Data panel, not a separate Custom Properties panel.

The case dashboard MUST display case-specific custom properties defined by the case type's property definitions.

**Feature tier**: V1

#### Scenario CDV-09a: Display custom properties
@e2e exclude REQ-CDV-09 is superseded; case type questions are answered on New case and stored on the case, case-create-form.spec.ts

- GIVEN a case type "Omgevingsvergunning" with property definitions: bouwkosten (currency), oppervlakte (number + unit m2), aantal bouwlagen (integer)
- AND the case has values: bouwkosten = 180000, oppervlakte = 180, aantal bouwlagen = 3
- WHEN viewing the custom properties panel
- THEN each property MUST show: label, formatted value (EUR 180.000, 180 m2, 3)
- AND the formatting MUST respect the property definition type

#### Scenario CDV-09b: Edit custom properties
@e2e exclude REQ-CDV-09 is superseded; a stored answer is a field of the Data panel, edited in place like any field (CDV-10b)

- GIVEN the behandelaar has edit permissions and the case is not at final status
- WHEN clicking the edit icon on a property
- THEN an inline editor MUST appear matching the property type: number input for numbers, text input for text, date picker for dates
- AND saving MUST persist the value to the case_property schema in OpenRegister

#### Scenario CDV-09c: No custom properties defined
@e2e exclude REQ-CDV-09 is superseded; there is no Custom Properties panel to hide

- GIVEN a case type with no property definitions
- THEN the custom properties panel MUST NOT be rendered (hide completely)

---

### REQ-CDV-10: Save and Validation

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** fields are edited in place on the case page. An emptied required title is refused and the stored title stays; concurrent edits are kept apart by the edit lock (the first handler holds it, a second handler sees who), not by a version-conflict message after save.

The case dashboard MUST validate edits before saving and provide clear feedback on validation errors.

**Feature tier**: MVP

#### Scenario CDV-10a: Validate required fields
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN the handler empties the case title on the case page
- WHEN the edit is committed
- THEN the empty title is refused
- AND the stored title stays

#### Scenario CDV-10b: Successful save
@e2e tests/e2e/case-working-screen.spec.ts

- GIVEN the behandelaar edits the title and description and clicks Save
- THEN the system MUST persist via `objectStore.saveObject('case', updateData)`
- AND a success indication MUST appear (green checkmark or brief toast)
- AND the activity timeline MUST record: "Bijgewerkt: title, description"

#### Scenario CDV-10c: Concurrent edits are kept apart by the edit lock
@e2e tests/e2e/case-edit-lock.spec.ts

- GIVEN a handler is editing a case
- THEN the lock they take names them on the object
- AND a second handler sees the holder and is not the holder
- AND leaving releases the lock, so the case is free for the next handler
- AND an untouched case carries no lock

---

### REQ-CDV-11: Read-Only Mode

**Amended (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** 'read-only' means no inline editor and no page Edit, no lifecycle move, and the result named in the header (CaseDetail header chip on the result reference, dossiq#9504).

The case dashboard MUST render in read-only mode when the case is at a final status or the user lacks edit permissions.

**Feature tier**: MVP

#### Scenario CDV-11a: Final status read-only
@e2e tests/e2e/case-closed-is-read-only.spec.ts

- GIVEN a case at its final status
- WHEN the handler views the case page
- THEN it offers no inline editor and no page Edit, where an open case of the same type does
- AND the lifecycle timeline offers no move (case-lifecycle-on-the-page.spec.ts)
- AND the result is named in the header, on a chip labelled with the result's name (dossiq#9504, vitest)

#### Scenario CDV-11b: Reopened case becomes editable
@e2e tests/e2e/case-closed-is-read-only.spec.ts

- GIVEN a closed case is reopened
- THEN it is editable again: the title edits in place and is stored

---

### REQ-CDV-12: Delete Case

**Superseded (cases-are-archival-no-delete, Ruben 17 Nov 2026; REQ-CM-90) (reconciled 11 Dec 2026, cov-unit-7 NOTE 01:44:56Z):** a case is never deleted by anyone, through any door. The case schema declares `x-openregister-archival`; OpenRegister refuses a delete with 403 `SCHEMA_ARCHIVAL_IMMUTABLE` and dossiq's own delete route with 403 `cases_are_archival`. Destruction runs only through the destruction list. The delete-dialog scenarios are kept for history.

The case dashboard MUST support deleting a case with appropriate warnings.

**Feature tier**: MVP

#### Scenario CDV-12a: A case is not deleted
@e2e tests/e2e/case-delete-guard.spec.ts

- GIVEN any case, open or closed, held or not
- WHEN a client deletes it through OpenRegister's object API or dossiq's delete route
- THEN the delete is refused (403 `SCHEMA_ARCHIVAL_IMMUTABLE` / `cases_are_archival`)
- AND the case is still there afterwards

#### Scenario CDV-12b: Delete case without tasks
@e2e exclude REQ-CDV-12 is superseded (cases are archival, REQ-CM-90); there is no delete confirmation to show

- GIVEN a case with no linked tasks
- WHEN the behandelaar clicks "Verwijderen"
- THEN a simpler confirmation: "Weet u zeker dat u deze zaak wilt verwijderen?"
- AND confirming MUST delete and navigate to the case list

#### Scenario CDV-12c: Delete case at final status
@e2e exclude REQ-CDV-12 is superseded (cases are archival, REQ-CM-90); a closed case leaves only through the destruction list

- GIVEN a case at final status "Afgehandeld"
- THEN the Delete button MUST still be available (cases may need to be purged)
- BUT a stronger warning MUST be shown: "Deze zaak is afgehandeld. Verwijderen is onomkeerbaar."

### Requirement: The case names itself in the header (REQ-CDV-14)

You see which case you are on without reading the data widget. The page SHALL
carry the case number, the case type and the deadline on its first layout row,
with the hours card beside them at the head of the right column, and SHALL
carry each of them on a CONFIGURED library widget rather than on a component
this app writes: no tile on that row may span it. The number and the type are
`stat` tiles in object-field mode, reading the fact straight off the loaded
record and resolving the case type through the store to its name, never its
uuid. The deadline SHALL read as a countdown in days left, or days overdue,
banding at 14 days and at 5; a case without a deadline SHALL show no remaining
time and no band. The status and the assignee are not tiles: the status reads
on the stages widget beside the panels, which is also where a case is moved,
and both read in the Data tab, the open tab on load. A row of five tiles
carried two the page did not need, which is the layout laid out by hand in
Buildiq edit mode on 2026-09-12 and copied into the manifest. Loose cells
rather than one row widget, because one widget drawing the facts inside a
two-row cell clipped them and read as a single strip, and because a cell is
what Buildiq edit mode can move.

`CaseDetail` SHALL also set `config.subtitleField` to `identifier`. The key is
inert on a detail page in @conduction/nextcloud-vue 2.49, which reads it only
in `CnObjectRow`, `CnIndexPage` and `CnObjectList`, so the number reads on the
page because the first tile prints it. The declaration stays so the day the
library honours it is a deletion rather than a new idea.

#### Scenario: The number reads under the title
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** a case with identifier 2026-0015 and title Aanbouw Beethovenlaan 8
- **WHEN** the handler opens the case page
- **THEN** the page title SHALL read Aanbouw Beethovenlaan 8
- **AND** the subtitle SHALL read 2026-0015

#### Scenario: Status and deadline sit in the header row
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** a case in status In behandeling with a deadline 26 days ago
- **WHEN** the handler opens the case page
- **THEN** the Status field in the Data tab SHALL read In behandeling, and never the uuid
- **AND** the Deadline tile SHALL show 26 days overdue in the danger variant
- **AND** no tile labelled Time left SHALL render in the KPI row

#### Scenario: A case without a status or a deadline still has a header
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** a case with no status record and no deadline
- **WHEN** the handler opens the case page
- **THEN** the Status field in the Data tab SHALL render, with no uuid and no fabricated name
- **AND** the Deadline tile SHALL show no count of days

#### Scenario: The full subtitle line waits on nextcloud-vue
@e2e exclude The templated subtitle (identifier, case type, assignee) needs a `subtitle` template on `CnDetailPage`, which 2.40.0 does not have; the manifest unit test asserts the interim `subtitleField` and the tasks.md marker tracks the block.

- **GIVEN** nextcloud-vue ships a templated `subtitle` on the detail page
- **WHEN** `CaseDetail` sets it to identifier, case type and assignee
- **THEN** the subtitle SHALL read 2026-0015, Omgevingsvergunning, Jan de Vries

### Requirement: The case page names the list and the case number under its title (REQ-CDV-15)

The case page SHALL render, on the line under the case title, a trail of
"Alle zaken" (a link to the cases list) and the case number, as board DqCase
draws it: `Alle zaken / 2026-0110`. The trail's last crumb SHALL be the case
number, never the case title, so the trail never repeats the heading above it.
A sub-case SHALL carry its parent's case number between the two (deelzaak-support).

A trail of Cases followed by the case title was withdrawn earlier because its
last crumb repeated the title one line above it. The board keeps the trail and
ends it on the number, which the title does not show.

#### Scenario: The trail ends on the case number
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** case 2026-0110 titled Verlichting fietspad Lindelaan
- **WHEN** the handler opens the case page
- **THEN** the line under the title SHALL read "Alle zaken / 2026-0110"
- **AND** "Alle zaken" SHALL link to the cases list
- **AND** no crumb SHALL carry the case title

### Requirement: The case shows its step (REQ-CDV-13)

You see which step the case is in and how many steps remain, and you move the
case by clicking where you are moving it to. `CaseDetail` SHALL place a
CONFIGURED timeline widget over the case type's status types in their `order`,
with the current status marked as active and the statuses before it as done.
The list SHALL come from the case type's BLUEPRINT, so a type that derives its
lifecycle from a parent shows the statuses it inherited rather than none. The
stages SHALL be read from a declaration rather than from a component this app
writes, and the timeline SHALL take the place of the milestone progress tile.
Clicking a stage SHALL take the move that leads there, under the same guards
the engine applies to any other move.

#### Scenario: The current step is marked
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a case type with statuses Ontvangen, In behandeling, Aangehouden, Afgehandeld in that order
- **AND** a case in status In behandeling
- **WHEN** the handler opens the case page
- **THEN** the timeline SHALL show one stage per status, in that order
- **AND** Ontvangen SHALL be done, In behandeling active, the rest pending
- **AND** the stage the case is on SHALL be the one a screen reader is told about

#### Scenario: The stepper follows a transition
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** the same case
- **WHEN** the handler clicks the Afgehandeld stage and gives the result it asks for
- **THEN** the timeline SHALL mark Afgehandeld as active without a reload
- **AND** In behandeling SHALL read as done

#### Scenario: The progress tile is gone
@e2e tests/e2e/case-detail-kpis-and-tabs.spec.ts

- **WHEN** the handler opens any case page
- **THEN** no tile labelled Completed SHALL render in the KPI row
- **AND** the page SHALL make no request to `/milestones/progress`

### Requirement: The case keeps one history (REQ-CDV-17)

You read what happened on the case in one list, newest first, with who did
it. The `CaseDetail` sidebar SHALL carry exactly one history tab: the
`audit` tab labelled History, rendering `CnAuditTrailTab` over the case's
OpenRegister audit trail. The `version-history` tab
(`VersionHistoryLeafTab`) SHALL be absent from the `CaseDetail` sidebar.
Other detail pages keep their version history tab; this requirement
covers the case page only. Each row SHALL show the action, the user and
the time, and the list SHALL order newest first.

#### Scenario: One history tab in the sidebar
@e2e tests/e2e/case-timeline.spec.ts

- **GIVEN** a case with identifier 2026-0015
- **WHEN** the handler opens the case page and opens the sidebar
- **THEN** the sidebar SHALL offer a tab with id `audit`
- **AND** no tab with id `version-history` SHALL be present

#### Scenario: The newest write reads first, with its actor
@e2e tests/e2e/case-timeline.spec.ts

- **GIVEN** a case whose description admin changed one minute ago
- **WHEN** the handler opens the History tab
- **THEN** the first row SHALL read action update, user admin
- **AND** the row that created the case SHALL sit below it

#### Scenario: Other detail pages keep their version history
@e2e exclude The other 13 sidebars are `ncvue-w2-leaves-adoption`'s surface; the manifest unit test in `tests/vitest/manifestCaseTimeline.spec.js` asserts their tab counts are unchanged, and no journey opens them.

- **GIVEN** the `TaskDetail` page
- **WHEN** the handler opens its sidebar
- **THEN** the Version history tab SHALL still be there

### Requirement: The timeline shows writes, with reads on request (REQ-CDV-18)

You are not scrolling past your own reads to find a change. The History
tab SHALL open on writes (create, update, delete) and SHALL keep reads
behind the Action filter. Presetting the filter is a nextcloud-vue need:
`CnAuditTrailTab` holds `actionFilter` as internal state and the `audit`
sidebar widget declares no prop for it. Until it lands the tab opens
unfiltered and the Action and User filters the tab already renders SHALL
work, not sit on Loading.

#### Scenario: The Action filter narrows to updates
@e2e tests/e2e/case-timeline.spec.ts

- **GIVEN** a case with one create, one update and several reads on its trail
- **WHEN** the handler picks update in the Action filter
- **THEN** the list SHALL show the update row only
- **AND** the filter SHALL not read Loading

#### Scenario: The tab opens on writes
@e2e exclude The preset needs an `actions` (or equivalent) prop on the `audit` sidebar widget, placement section 3 row A05; the tasks.md marker tracks the block and the interim is the unfiltered tab with a working filter.

- **GIVEN** nextcloud-vue ships a preset for `actionFilter` on the `audit` sidebar widget
- **WHEN** the handler opens the History tab
- **THEN** no row with action read SHALL show until the handler widens the filter

### Requirement: The timeline can be exported (REQ-CDV-19)

You hand the history of a case to someone outside the system. The History
tab SHALL offer an Export action that downloads the rows under the current
filter as CSV with time, action, user and the changed fields. The action is
a nextcloud-vue need on `CnAuditTrailTab`; until it lands there is no
export and the tab says nothing about one.

#### Scenario: Export follows the filter
@e2e exclude `CnAuditTrailTab` has no export; placement section 3 row A05 files it against nextcloud-vue and the tasks.md marker tracks the block.

- **GIVEN** the History tab filtered to updates
- **WHEN** the handler clicks Export
- **THEN** a CSV SHALL download holding the update rows only

### Requirement: Documents, notes and mail land on the same timeline (REQ-CDV-20)

You see a document upload or a sent mail in the same list as a status
change. The History tab SHALL merge document, note and mail events for the
case with its audit rows, in one order by time. A merged feed per object
is the OpenRegister `activity` leaf, which does not exist yet:
`[blocked: openregister activity leaf]`. Interim: the audit trail over
writes only, as REQ-CDV-17 and REQ-CDV-18 describe.

#### Scenario: A document upload appears in the history
@e2e exclude The merged feed is the OpenRegister `activity` leaf (placement section 3, A05); until it ships the History tab holds audit rows only and the tasks.md marker tracks the block.

- **GIVEN** a case to which the handler uploaded bouwtekening.pdf after a status change
- **WHEN** the handler opens the History tab
- **THEN** the upload SHALL read above the status change, with the handler as actor

### Requirement: Five tabs and Meer hold every panel of the case (REQ-CDV-16)

You reach the panels you use every day from five tabs, and every other panel
from Meer, as boards DqCase and DqCaseMore draw it. The `case-panels` widget on
`CaseDetail` SHALL show five tabs, in the order Overzicht (`case-data-panel`),
Bestanden (`case-files`), Contact (`case-communication-panel`), Taken
(`case-work-panel`) and Historie (`case-timeline-panel`), each with its count
where the panel counts something ("Bestanden 7", "Taken 4"). The other eight
panels, Notes (`case-notes-panel`), People (`case-people-panel`), Email
(`case-email-panel`), Decisions (`case-decisions-panel`), Related
(`case-related-panel`), Custody (`case-custody-panel`), Archiving
(`case-archival-panel`) and Knowledge (`case-knowledge-panel`), SHALL be
reachable as the extra tabs under Meer. Where the case assistant is on, an
Assistent tab MAY follow Historie (board DqCaseAssistant). The strip SHALL sit
above the fold at 1024 pixels wide, and its tabs and Meer SHALL be visible
there without a scroll or a gesture.

Objects and locations is retired. Its objects are the last section of Related,
an object linked to a case being a relation like any other, and its locations
are the Locaties card on Overzicht (board DqCase): `case-location` already
carries latitude and longitude, so the list was a table of coordinates nobody
could picture.

A tab MAY hold more than one panel, as a `case-sections` widget whose sections
render stacked under their own headings. Files SHALL hold the case folder and
nothing else, as a files browser on the Files app's primitives, with its own
crumbs and no section heading over it (one title on the page, and the word is
files; the ZGW document list left the page on 2026-09-13, its API and register
stay); People SHALL hold the parties and the contact moments;
Work SHALL hold the tasks and the appointments; Related SHALL hold the related
cases, the sub-cases and the case objects.

A section SHALL be absent or non-empty, never a heading over a void.
`CnDetailWidgetHost` renders nothing, and logs nothing, for a widget type it
cannot resolve, so a section naming an unresolvable widget would leave its
heading as the only thing on screen. That is worse than the tab it replaced: as
a whole tab an unresolvable panel was merely an empty tab, and folding it under
a heading makes it look broken. Such a section SHALL withhold its heading, its
divider and its padding, so it reserves no space and reads as absent.

An empty state is content, and keeps its heading. A list that renders "no
documents yet" tells the handler the section exists and holds nothing, which is
the line of text the paragraph below is about. Only a section that renders
literally nothing goes silent.

No surface SHALL read in both the strip and the sidebar. One surface in two
places is duplication rather than coverage (REQ-CDV-17). Until 2026-09-13 that
rule was satisfied by keeping the sidebar copy and barring the strip tab; it is
satisfied the other way now, because the strip is where a handler works and the
sidebar is a shelf beside it. Notes, Email and Besluitvorming are tabs under
Meer, and the sidebar carries History, Terms, Access, Sharing, AVG and Tags,
none of which has a tab counterpart.

The strip's Historie tab is the timeline, and that is not the duplication this
rule bars. The History sidebar tab is the audit trail, one row per write on the
object. Historie on the strip is every note, call and message on the case in one
order, which the audit trail does not hold. Two surfaces over two sources is
coverage; the rule bars two surfaces over one.

A panel SHALL NOT be removed from the strip unless it is reachable elsewhere on
the page: folding it into a tab and deleting it look identical in a tab count.
The same holds for the sidebar, and it is the sharper risk in this direction,
because a sidebar tab removed without a strip tab to receive it leaves nothing
behind at all.

The strip SHALL NOT need `visibleIf` on a tab entry. That was wanted so a
collection holding nothing could be absent rather than empty; with tabs that
hold one or two collections each, an empty section is a line of text inside a
tab the handler opened deliberately.

> The strip counted thirteen tabs until 2026-11-03. Board DqCase draws five, and
> DqCaseMore draws the other eight under Meer (decision 130: the board is the UI
> canon). Nothing left the page: the eight panels moved from the strip to Meer.
> The count stays exact on purpose. A sixth everyday tab still reddens it, and
> whoever wants it says here what it answers that the five do not.

#### Scenario: The strip holds five tabs and Meer
@e2e tests/e2e/case-detail-kpis-and-tabs.spec.ts
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** a case with four tasks and seven files
- **WHEN** the handler opens the case page
- **THEN** the tab strip SHALL read Overzicht, Bestanden 7, Contact, Taken 4, Historie, in that order
- **AND** Meer SHALL offer the other eight panels as tabs
- **AND** the strip SHALL carry no tab named Documents, Mail, Contacts or Objects and locations

#### Scenario: The five tabs fit a laptop screen
@e2e tests/e2e/case-header.spec.ts

- **GIVEN** a viewport 1024 pixels wide
- **WHEN** the handler opens the case page
- **THEN** the tab strip SHALL sit above the fold, on one line
- **AND** every work tab SHALL be on the strip or under the strip's last tab, More, and none SHALL be clipped or end past the viewport
- **AND** the strip's own controls (the Meer panels and Actions) SHALL be visible without a scroll or a gesture

> Amended 2026-12-11 (cov-unit-7 NOTE): "every tab visible" described the strip before the board strip kept to one
> line (nextcloud-vue `board-tabs-fit-the-width`). Measured live on development (NC34, OpenRegister main) at 1024x768:
> the strip's bar is 688 pixels and its tabs need 675 side by side, beside a 114-pixel Meer button, so one line
> cannot hold them all. Since nextcloud-vue#3479 the Actions menu beside a full strip draws as its icon, which is the
> most room the chrome can give back; the rest go under More, the board's own answer (DqCase, design-system#1344).

> Measured 2026-09-09 at 1024 pixels: six tabs need 661 pixels on one line, and the strip's
> tab row has roughly 280. A full-width strip yields about 570, so one line is not reachable
> at this viewport with these labels. `CnTabs` wraps rather than scrolls on purpose, because a
> scrolling strip hides tabs behind an edge with nothing to say they are there. What the
> handler needs is that no tab is clipped or off-screen, and wrapping already gives that.
>
> More tabs do not change that answer, because one line was already out of reach and the
> promise is about clipping rather than about lines. Measured 2026-09-13 in the strip's own
> font (system-ui 700 15px): "Communication" is 131 pixels of text and about 173 as a tab box,
> the second widest label after "Objects and locations" was at 212. Each extra tab costs
> roughly one more wrapped row at a narrow viewport. The 661 figure is the six-tab number and
> is left as it was taken; the assertion that matters is the e2e one, which measures every tab
> box against the viewport rather than trusting a total.

#### Scenario: Every folded panel still renders, inside the tab it moved to
@e2e tests/e2e/case-detail-kpis-and-tabs.spec.ts

- **GIVEN** a case page with five tabs and eight more under Meer
- **WHEN** the handler opens each tab in turn
- **THEN** each `case-sections` tab SHALL render both of its sections
- **AND** each section SHALL carry its own heading

#### Scenario: A section whose widget does not resolve stays silent
@e2e exclude {library behaviour of the `sections` container: nextcloud-vue tests/components/CnSectionsWidget.spec.js 'hides the heading and the space of a section whose widget drew nothing' plants an unregistered widget type beside a resolving one; dossiq ships no unresolvable section to plant on a live case page}

- **GIVEN** a `case-sections` tab holding a section whose widget type the registry cannot resolve
- **WHEN** the handler opens that tab
- **THEN** that section SHALL render no heading
- **AND** it SHALL reserve no vertical space and draw no divider
- **AND** every section on the tab that did resolve SHALL keep its own heading

#### Scenario: Files is the case folder and nothing else
@e2e tests/e2e/case-detail-kpis-and-tabs.spec.ts

- **GIVEN** a case page
- **WHEN** the handler opens the Files tab
- **THEN** the case folder SHALL render as a files browser, with crumbs from the user's files root down to the case folder
- **AND** no section heading and no second list SHALL render in the tab

#### Scenario: A panel that leaves the strip is still on the page
@e2e exclude The three removed panels are sidebar tabs, and each already has its own e2e coverage on the sidebar; what needs guarding is that a LATER change cannot drop one body tab without the sidebar tab existing, which is a manifest shape rather than a rendered page. Asserted in tests/vitest/caseTabConsolidation.spec.js, which pairs each removed widget id with the sidebar tab id that carries it and fails when either half is missing.

- **GIVEN** the Notes, Mail and Decisions panels are gone from the strip
- **WHEN** the manifest is read
- **THEN** the sidebar SHALL declare a notes, an email and a besluitvorming tab

### Requirement: The Files tab edits a document's record and lists documents held elsewhere (REQ-CDV-21)

Every file in the case folder is a document of the case (`document-projection`),
and the Files tab is where its record is kept in step. Each file row SHALL offer
a Document properties action that opens the metadata dialog on the file's
`informatieobject`; a document joined to this case whose file lives in another
case's folder SHALL render as a linked row after the folder's own files, naming
the case that holds the file, with open and download only. The tab SHALL still
hold the case folder and nothing else: no section heading and no second list.

#### Scenario: A row edits its document's properties
@e2e tests/e2e/case-documents-on-the-case.spec.ts

- **GIVEN** a file in the case folder
- **WHEN** the handler opens the row's actions and chooses Document properties
- **THEN** the metadata dialog SHALL open on that file's `informatieobject` with title, type, confidentiality, author and status filled in
- **AND** saving SHALL update the record and leave the file untouched

#### Scenario: A document from another case is a linked row
@e2e tests/e2e/case-documents-on-the-case.spec.ts

- **GIVEN** a document whose file lives in case A's folder and is joined to case B
- **WHEN** the handler opens case B's Files tab
- **THEN** the document SHALL render as a linked row below the folder's files, naming case A as a link
- **AND** the row SHALL offer open and download and no rename, delete or move

### Requirement: Files are added with a button or by dropping them on the list (REQ-CDV-22)

The case Files tab SHALL offer adding files as a primary button labelled "Add files" ("Bestanden toevoegen") beside the New menu, as the board `DqCaseDocuments` draws it. Dragging files over the list SHALL show the drop state on the list itself, as `DqCaseDocumentsDrag` draws it: a dashed frame with "Drop to add" ("Laat los om toe te voegen") centred over it. Dropping SHALL upload the files through the same path as the button. A line "Or drag files onto this list." ("Of sleep bestanden op deze lijst.") SHALL stand under the list, and no separate drop zone SHALL render. The drop target SHALL NOT be the only way in: the button stays, and the drop state SHALL be announced to screen readers through a polite live region, which after a drop says how many files were added.

#### Scenario: Add files is a button
@e2e tests/e2e/case-documents-on-the-case.spec.ts
- **GIVEN** a case with a folder
- **WHEN** the handler opens the Files tab
- **THEN** a primary button "Add files" SHALL be shown beside the New menu
- **AND** the line "Or drag files onto this list." SHALL stand under the list

#### Scenario: Dragging files over the list shows the drop state
@e2e tests/e2e/case-documents-on-the-case.spec.ts
- **GIVEN** the Files tab is open
- **WHEN** files are dragged over the list
- **THEN** a dashed frame with "Drop to add" SHALL cover the list
- **AND** a polite live region SHALL say "Drop to add"
- **WHEN** the drag leaves the list
- **THEN** the frame SHALL go

#### Scenario: A drop uploads like the button
@e2e exclude Asserted in nextcloud-vue's CnFilesBrowser tests (the drop and the picker share `uploadFiles`, one DAV PUT per file); the e2e above leaves the case folder untouched by not dropping.
- **GIVEN** the Files tab is open
- **WHEN** two files are dropped on the list
- **THEN** both SHALL be uploaded into the case folder with the same request the button makes
- **AND** the live region SHALL say "2 files added"

### Requirement: The case page names every tab once (REQ-CDV-23)

The case page's tab strip and its sidebar SHALL NOT carry two tabs with the same
id or the same label in the reader's language. The history of the case is the
tab "Historie" in the strip; the sidebar tab over the audit trail SHALL be called
"Audit trail", as DqCaseHistory points to it ("Volledige audit trail in de zijbalk").

#### Scenario: One Historie tab
@e2e exclude {asserted for both structure profiles in tests/vitest/casePageLabelsHistoryAndTourFirst.spec.js and checked live on the tab list}

- **GIVEN** a reader whose language is Dutch
- **WHEN** they open a case
- **THEN** exactly one tab SHALL read "Historie"
- **AND** the sidebar SHALL offer the audit trail as "Audit trail"

### Requirement: The Add location dialog draws the board

The Add location dialog SHALL open at the wizard width, name its address field once, set the map beside a 200px layer
list, and draw the BAG and cadastre cards 12px rounded with a 17px title at 700 over rows 8px apart.

#### Scenario: DqCaseLocation
@e2e exclude {style read from the component in tests/vitest/caseLocationDialogBoardLook.spec.js: wizard width, 200px layer list, cards side by side at 17px/700}

- **WHEN** a handler opens Add location on a case
- **THEN** the dialog is 720px wide
- **AND** the BAG card is half the content width with "BAG" at 17px

### Requirement: The case page holds the assistant as a tab

The simple case page SHALL offer an "AI oversight" tab that holds the AI Chat Companion embedded (`ai-chat`), with
the case as its context, and SHALL say hermiq is not installed when it is absent. The tab SHALL wait under Acties and
SHALL take its place in the strip while it is open. The launcher hex and the Assistant sidebar tab SHALL stay.

#### Scenario: DqCaseAssistant: AI oversight opens from Acties

- **WHEN** a handler opens AI-toezicht from Acties on a case
- **THEN** the tab shows the assistant's window, open, with its agents, sessions and input

### Requirement: The AI oversight tab shows what the assistant did, the macros and the chat

The case page's AI oversight tab SHALL list hermiq's advisory decisions on the case, newest first, with the moment,
the user, the question or suggestion, the outcome and the model; SHALL offer the case schema's macros; and SHALL
show the assistant chat in the side column while it is open.

#### Scenario: DqCaseAssistant: decisions, macros and the chat

- **WHEN** a handler opens AI-toezicht on a case
- **THEN** "Wat de assistent op deze zaak deed" lists the decisions recorded for this case
- **AND** "Macro's" lists the macros the case schema declares, or says there are none
- **AND** the side column holds the Assistant chat

### Requirement: The AI oversight list reads through the case

The AI-toezicht list SHALL read the case's AI oversight records through hermiq's subject endpoint with the case as
subject, and SHALL name the outcomes used, adapted, not used and rejected.

#### Scenario: DqCaseAssistant: the list reads through the case

- **WHEN** a handler who may open the case opens AI-toezicht
- **THEN** the list shows the case's suggestions, a suggestion nobody acted on as "Niet gebruikt"

### Requirement: The AI oversight tab has the side column to the assistant

While the AI oversight tab is open, the four generic side cards SHALL stand aside, so the Assistant chat is the side
column's card. Beside every other tab they SHALL show as before.

#### Scenario: DqCaseAssistant: the side column holds the assistant

- **WHEN** a handler opens AI-toezicht on a case
- **THEN** the side column holds the Assistent card and not Termijn, Verzoeker, Behandeling or Werkinstructie

### Requirement: A case type chooses the macros its cases offer

A case type SHALL list the declared macros its cases offer, in order, and the Macro's card SHALL show only those. A case
type that lists none SHALL offer none.

#### Scenario: DqCaseAssistant: macros chosen per case type

- **WHEN** a handler opens AI-toezicht on a Woo request
- **THEN** the card offers "Woo-verzoek afronden" and "Opschorten voor aanvulling"
- **AND** on an objection it says no macros are set up for the case type

### Requirement: The case schema ships the board's two macros

The case schema SHALL declare the macros "Finish the Woo request" (status to Besluit, the Publiceren task) and "Suspend
for supplementary information" (the term suspended under the case type's rules, the handler asked to send the message
Aanvullende gegevens), each bound by name to a manual flow the schema declares. Every step that changes the case SHALL
carry a label written for people.

#### Scenario: DqCaseAssistant: two macros on the case schema

- **WHEN** a handler opens AI-toezicht on a case
- **THEN** the Macro's card lists "Woo-verzoek afronden" and "Opschorten voor aanvulling"
- **AND** after "Opschorten voor aanvulling" ran, the card says "2 wijzigingen: termijn opgeschort, bericht Aanvullende gegevens klaargezet"

## Dependencies

- **Case Management spec** (`../case-management/spec.md`): Defines all individual panels (REQ-CM-06 through REQ-CM-13).
- **Task Management spec** (`../task-management/spec.md`): Task panel data and interactions.
- **Roles & Decisions spec** (`../roles-decisions/spec.md`): Participants and decisions panels.
- **Dashboard spec** (`../dashboard/spec.md`): App-level dashboard (different from per-case view).
- **Pipelinq**: Contactmomenten come from Pipelinq CRM integration.
- **OpenRegister**: All case data queries, including mock BRP and BAG registers for linked objects.
- **Nextcloud Files**: Document storage via `IRootFolder`.
- **@conduction/nextcloud-vue**: `CnDetailPage`, `CnDetailCard` components.

### Current Implementation Status

**Substantially implemented (MVP).** The case detail view is functional with most MVP panels in place.

**Implemented:**
- Case detail page (`src/views/cases/CaseDetail.vue`) using `CnDetailPage` from `@conduction/nextcloud-vue` with sidebar support. Bookmarkable URL: `/apps/dossiq/cases/:id`.
- Status timeline component (`src/views/cases/components/StatusTimeline.vue`) displaying ordered status dots with passed/current/future states and dates.
- Status change dropdown (`NcSelect`) with status type options from case type configuration. Result prompt shown when final status is selected (with result type dropdown or free-text fallback).
- Deadline panel (`src/views/cases/components/DeadlinePanel.vue`) showing start date, deadline, processing time, days elapsed, countdown with overdue styling, extension info (allowed/already extended), and extension request button.
- Participants section (`src/views/cases/components/ParticipantsSection.vue`) with grouped role display, add participant button, and handler assignment.
- Add participant dialog (`src/views/cases/components/AddParticipantDialog.vue`).
- Activity timeline (`src/views/cases/components/ActivityTimeline.vue`) with add note input, chronological event display.
- Result section (`src/views/cases/components/ResultSection.vue`) for recording case results.
- Quick status dropdown from case list (`src/views/cases/components/QuickStatusDropdown.vue`).
- Case creation dialog (`src/views/cases/CaseCreateDialog.vue`).
- Save/delete actions in header with validation (`validateCaseUpdate()`).
- Back navigation to case list.
- Router: `/cases/:id` route with `caseId` prop (`src/router/index.js`).
- Tasks panel with table display, status badges, priority badges, overdue highlighting, and task count.
- Extension dialog with reason field and deadline recalculation via `calculateDeadline()`.
- Activity tracking: status changes, field updates, and notes are recorded in the case's `activity` array.

**Not yet implemented:**
- REQ-CDV-04: Contactmomenten integration (Pipelinq data not yet surfaced in case view).
- REQ-CDV-05: Linked cases and objects panel (sub-cases, BAG/BRP linked objects).
- REQ-CDV-06: Document checklist panel (document types exist in schema but no checklist UI in case detail).
- REQ-CDV-07b: Responsive tablet layout (single-column stacking).
- REQ-CDV-07c: Print view with text-based status timeline.
- REQ-CDV-08: Keyboard shortcuts (N for note, T for task, S for status, D for documents, Esc, ?).
- REQ-CDV-09: Custom properties panel (property definitions are in the schema but no case-level property editor is visible).
- REQ-CDV-10c: Concurrent edits are kept apart by the edit lock detection.
- Cross-panel reactive updates (partial -- status changes update the timeline via in-memory array push, but other users' changes are not reflected without page reload).

**Mock Registers (dependency):** This spec depends on mock BRP and BAG registers being available in OpenRegister for linked object display (REQ-CDV-05b/c). These registers are available as JSON files that can be loaded on demand from `openregister/lib/Settings/`. Production deployments should connect to the actual Haal Centraal BRP API and BAG API via OpenConnector.

### Using Mock Register Data

This spec depends on the **BRP** and **BAG** mock registers for displaying linked objects on the case dashboard (REQ-CDV-05b).

**Loading the registers:**
```bash
# Load BRP register (35 persons, register slug: "brp", schema: "ingeschreven-persoon")
docker exec -u www-data nextcloud php occ openregister:load-register /var/www/html/custom_apps/openregister/lib/Settings/brp_register.json

# Load BAG register (32 addresses + 21 objects + 21 buildings, register slug: "bag", schemas: "nummeraanduiding", "verblijfsobject", "pand")
docker exec -u www-data nextcloud php occ openregister:load-register /var/www/html/custom_apps/openregister/lib/Settings/bag_register.json
```

**Test data for this spec's use cases:**
- **Linked BRP-persoon**: BSN `999993653` (Suzanne Moulin, Rotterdam) -- link as initiator/aanvrager to a case, verify display in "Gekoppelde objecten"
- **Linked BAG-object**: Use BAG nummeraanduiding records from Amsterdam (municipality code `0363`) -- link an address to a bouwvergunning case
- **Cross-reference**: BRP persons include `verblijfplaats.adresseerbaarObjectIdentificatie` linking to BAG verblijfsobject records -- verify address resolution

### Standards & References

- **CMMN 1.1**: Case detail view follows the CasePlanModel concept with visual plan item lifecycle.
- **ZGW Zaken API (VNG)**: Case data model aligns with zaak endpoints (identificatie, omschrijving, status, resultaat, zaakobjecten).
- **WCAG 2.1 AA**: Keyboard navigation, screen reader support, contrast requirements, minimum touch target size (44x44px).
- **Schema.org**: Case uses `schema:Project` typing with `schema:name`, `schema:startDate`, `schema:endDate`.
- **Nextcloud Design System**: Uses `NcButton`, `NcSelect`, `NcLoadingIcon`, `NcTextField` from `@nextcloud/vue`.
- **@conduction/nextcloud-vue**: `CnDetailPage`, `CnDetailCard` for consistent detail page layout.

### Specificity Assessment

This spec is well-specified for MVP and V1 with clear layout wireframe, panel composition, cross-panel interaction scenarios, and concrete data examples. It is implementation-ready for most requirements.

**Strengths:** ASCII wireframe layout, concrete scenarios with data, clear panel hierarchy, responsive breakpoints defined, implementation references to existing components.

**Resolved ambiguities:**
- Sidebar is used via `CnDetailPage` sidebar prop (confirmed from implementation).
- Cross-panel reactivity uses Pinia store (`useObjectStore()`) and in-memory activity array updates.
- Loading states use skeleton placeholders per panel card (REQ-CDV-01d).
- Notes are persisted via the case's `activity` array in OpenRegister (confirmed from `CaseDetail.vue` `onAddNote()`).
- Contactmomenten are fetched via cross-register query to Pipelinq's register in OpenRegister (REQ-CDV-04a).
- Print view includes all panels in a clean format with action buttons hidden (REQ-CDV-07c).
