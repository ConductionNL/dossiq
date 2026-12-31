# friendly-case-create-form Specification

## Purpose
The New case dialog asks a case handler for the fields a case handler fills. The case schema states which of its properties a person deals with and which are engine plumbing, the New case action narrows to what somebody filing a case types, and a chosen case type contributes its own questions, whose answers are stored as `caseProperty` rows.

## Requirements

### Requirement: REQ-FCF-001 The New Case Dialog Is The Plain Form

The `new-case` header action SHALL open the plain schema-driven form, never the properties-and-JSON table. The action SHALL declare `includeFields` naming exactly the fields collected at create time: `caseType`, `title`, `requester`, `intakeChannel`, `description`, `plannedEndDate`, `assignee`, `confidentiality`, `impact`, `urgency`. The case detail page remains the surface for every other property. `startDate` SHALL NOT be asked: dossiq sets it when the case is created (REQ-TERM-042).

#### Scenario: The dialog carries no schema-inspection tabs
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a case handler is on the dossiq dashboard
- **WHEN** they press "New case"
- **THEN** the dialog SHALL show neither a "Properties" tab nor a "Data" tab
- **AND** it SHALL offer a "Create" button, disabled until the required fields are answered

#### Scenario: The dialog asks only for create-time fields
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** the New case dialog is open
- **THEN** it SHALL render a field for each of the ten declared `includeFields`
- **AND** it SHALL render no field for `startDate`, `result`, `workflowTemplate`, `archiveNomination`, `qualityScore`, `casePlanState`, `statusHistory` or `portalSubject`

### Requirement: REQ-FCF-002 The Schema States Which Properties A Person Deals With

The `case` schema SHALL carry an `order` on every property a handler reads or edits, and `visible: false` on every property written by an engine, computed by OpenRegister, or carried as a flow signal payload.

A property that carries an `order`, or that a manifest `include`/`columns` list names, SHALL NOT be `visible: false`. `fieldsFromSchema` evaluates visibility before the include whitelist, so a hidden property named by a widget renders a blank cell and reports nothing.

#### Scenario: A displayed property is never hidden

- **GIVEN** the case detail Process widget lists `workflowVersion`, `extensionCount` and `handoffSource` in its `include`
- **THEN** none of those properties SHALL be `visible: false`
- **AND** the case `description`, carrying `order: 3`, SHALL render on the create form, the detail data widget and the table

### Requirement: REQ-FCF-003 A Case Type Brings Its Own Questions

`case.caseType` SHALL declare `x-openregister-extends-form`, naming `propertyDefinition` as the definitions schema filtered by the chosen case type, and `caseProperty` as the values schema keyed `case` / `propertyDefinition` / `value`.

When a case type is chosen, the form SHALL render one field per property definition of that type, each with the widget its declared `propertyType` implies and its `defaultValue` seeded. A definition name that is identifier-shaped SHALL be rendered in sentence case, keeping acronyms whole; a name containing a space SHALL be shown exactly as it was typed. Changing the case type SHALL drop the previous type's answers. Answers SHALL be written into the case's own `properties` array, in the same write that creates the case, each entry naming the definition it answers, that definition's name and the value. An answer SHALL NOT be written as a dynamic key beside the case's declared properties, where OpenRegister drops an undeclared key with a 200 and no error anywhere.

This sentence used to require the opposite: `caseProperty` rows written AFTER the case exists, never on the case itself. `f7c9f87c` moved the declaration to `mode: array` once nextcloud-vue 2.35.0 shipped array mode, so the answers now save in the same write as the case instead of a second write that can be left behind. The `caseProperty` schema still exists and still holds the rows `FoldCasePropertiesOntoCase` projected, deliberately undeleted so the projection can be redone; nothing writes a new one. A case filed today SHALL therefore carry no `caseProperty` row.

The case type's questions SHALL follow a heading of their own across the form, "Details of the <case type>" ("Gegevens van het <zaaktype>"), with the line "These fields come from the case type. Another case type asks other fields." under it, as the board DqNieuweZaak draws them; choosing another case type SHALL rename the heading (dossiq#5326).

#### Scenario: The case type's questions have their own heading
@e2e exclude covered by tests/Unit/Settings/CaseFormStatusPickerTest.php::testTheCaseTypesQuestionsOpenASectionNamedAfterIt (phpunit)

- **GIVEN** a handler has opened the New case dialog
- **WHEN** they choose the case type Woo-verzoek
- **THEN** its questions SHALL follow the heading "Details of the Woo-verzoek" and the line saying they come from the case type

#### Scenario: Choosing a case type adds its questions
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** the case type "Cultuursubsidie 2026" has property definitions `plafond` (number, default 800000) and `interimReportFrequency` (enum)
- **WHEN** a handler chooses that case type in the New case dialog
- **THEN** the form SHALL gain a number field labelled "Plafond" holding 800000
- **AND** a dropdown labelled "Interim report frequency" offering that definition's enum values

#### Scenario: A definition name is shown as words
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a case type with a definition named `auditorsStatementThreshold` and
  another whose name contains a space
- **WHEN** a handler chooses that case type in the New case dialog
- **THEN** the identifier-shaped one SHALL be labelled `Auditors statement threshold`
- **AND** the one containing a space SHALL be shown exactly as it was typed

> **Added 2026-09-12.** REQ-FCF-003's prose has always carried this SHALL, and
> no scenario stated it, so the test proving it had nothing to cite and pointed
> at REQ-FCF-006's heading instead. That anchor resolves to no scenario at all,
> and REQ-FCF-006 is about two columns and a full-width widget, so anchoring
> there would have credited a layout rule to a labelling test.

#### Scenario: Answers are stored on the case, not as a dynamic key
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a handler has answered a case type question and pressed Create
- **THEN** the created case SHALL carry one entry in its own `properties` array naming the property definition, that definition's name and the answer
- **AND** the case SHALL carry no dynamic key of its own for that answer, neither the definition's name nor its uuid
- **AND** no `caseProperty` row SHALL exist for that case

### Requirement: REQ-FCF-004 The Properties Tab Writes What The Schema Declares

The case-type properties tab SHALL write only fields the `propertyDefinition` schema declares. It SHALL write the data type as `propertyType`, using that schema's own enum, and SHALL offer a Required toggle writing `isRequired`. `maxLength` and `requiredAtStatus` SHALL be declared on the schema; `requiredAtStatus` SHALL store a status reference and be resolved back to a name for display.

#### Scenario: A chosen type survives a save

- **GIVEN** a functional admin adds a property definition and chooses the type "Date"
- **WHEN** they save it and the list reloads
- **THEN** the definition SHALL read back as "Date", not as the default

### Requirement: REQ-FCF-005 the form answers what the case type already knows

`case.caseType` SHALL declare `x-openregister-prefill`, mapping the case's `title`, `status` and `assignee` to the chosen case type's `title`, `initialStatus` and `defaultAssignee`, and the case's `plannedEndDate` to the date the case type's `processingDeadline` lies after today (`{ from: processingDeadline, as: dateAfter }`; dossiq#5327).

Only an EMPTY target SHALL be written, so a value the person typed survives both the first choice and every later one. Prefill SHALL run in create mode only: in edit mode a blank field is a decision someone already made about an existing record. A source the chosen record leaves empty SHALL write nothing rather than blanking the target.

`status` SHALL be prefilled without being offered as a field, because a handler filing a case does not choose the status it starts in.

#### Scenario: The case type fills the title
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a handler has opened the New case dialog and typed nothing
- **WHEN** they choose a case type called "Subsidieaanvraag"
- **THEN** the title field SHALL read "Subsidieaanvraag"

#### Scenario: A typed title survives
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a handler has typed a title of their own
- **WHEN** they choose a case type
- **THEN** the title SHALL still read what they typed
- **AND** the fields they left empty SHALL still take the case type's answers

#### Scenario: The case type's term fills the planned end date
@e2e exclude covered by tests/Unit/Settings/CaseFormStatusPickerTest.php::testTheChosenCaseTypePlansTheEndOnItsTerm (phpunit)

- **GIVEN** a handler has opened the New case dialog on 8 December 2026 and left Planned end date empty
- **WHEN** they choose the case type Woo-verzoek, whose `processingDeadline` is P28D
- **THEN** Planned end date SHALL read 5 January 2027
- **AND** the handler SHALL still be able to change it

#### Scenario: The starting status is stored but never asked for
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a case type whose `initialStatus` is "Ontvangen"
- **WHEN** a handler files a case of that type
- **THEN** the New case dialog SHALL NOT show a status field
- **AND** the created case SHALL hold that status

### Requirement: REQ-FCF-006 the dialog reads as a form, not a schema

The New case action SHALL open a wide dialog laying its fields out in two columns. A multi-line widget (textarea, JSON or code) SHALL span both columns, and the layout SHALL collapse to a single column below 700px.

Two columns SHALL be opt-in per action, so that no other form in the fleet is reflowed.

#### Scenario: The create form uses two columns
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a handler opens the New case dialog
- **THEN** the single-line fields SHALL occupy two distinct columns
- **AND** the description textarea SHALL span the full width

Case type SHALL have the first row to itself, and Title and Requester SHALL share the second row, Title on the left, as the board DqNieuweZaak draws them (dossiq#5331).

A property definition a shipped case type declares as `object` or `json` SHALL NOT be asked on the New case form: it SHALL carry `hideOnCreate` and SHALL NOT be required there, so no handler is asked to type JSON (dossiq#5328). The social domain case types ask the special categories through the case's own `gdprClassification` and refuse a case without them (`requiresSpecialCategory`).

#### Scenario: Case type stands alone on the first row
@e2e exclude a form declaration read; covered by tests/vitest/newCaseFormRows.spec.js ('gives Case type the first row to itself', 'puts Title on the left and Requester on the right of the second row') (vitest)

- **GIVEN** a handler opens the New case dialog
- **THEN** Case type SHALL be the only field on the first row
- **AND** Title and Requester SHALL share the second row

#### Scenario: No JSON editor for a social domain case type
@e2e exclude covered by tests/Unit/Settings/NoJsonEditorOnTheCreateFormTest.php::testNoDefinitionAsksForJsonOnCreate and ::testTheSocialDomainStillRequiresTheCategories (phpunit)

- **GIVEN** a handler opens the New case dialog
- **WHEN** they choose the case type Wmo-melding
- **THEN** the form SHALL show no JSON editor
- **AND** it SHALL ask the special categories as the case's own choices

### Requirement: REQ-FCF-007 a field kept off the create form stays reachable on the case

A property the New case action does not ask for SHALL remain editable on the case detail page unless it is platform plumbing.

`parentCase` SHALL NOT appear on the New case form, because a case is not filed as somebody's sub-case, and SHALL appear on the case detail page, because a case becomes one later. `decisions` SHALL appear on neither: they are decidiq objects reached through the Besluitvorming widget, and a raw reference list is not an edit surface for them.

#### Scenario: Parent case is an edit-time field
@e2e tests/e2e/case-create-form.spec.ts

- **GIVEN** a handler opens the New case dialog
- **THEN** there SHALL be no parent case field
- **WHEN** they open an existing case
- **THEN** the core case data SHALL offer a parent case field

### Requirement: The create form warns about likely duplicates (REQ-FCF-10)

The `case` schema SHALL declare dedup rules (requester and type within 30
days; address and type; subject similarity). The New case form SHALL show
the platform's matches as a warning with links before save.
`caseType.duplicatePolicy` SHALL be `warn` or `block`; under `block` only
`dossiq-coordinators` may continue, with a reason recorded on the case.

#### Scenario: A likely duplicate is shown
@e2e tests/e2e/duplicate-warning.spec.ts

- **GIVEN** an open case for requester Jan of type Kapvergunning filed this week
- **WHEN** you start a new Kapvergunning for Jan
- **THEN** the form SHALL show the open case as a likely duplicate with a link

#### Scenario: Block stops a handler, not a coordinator
@e2e tests/e2e/duplicate-warning.spec.ts

- **GIVEN** the case type's policy is block and a match is shown
- **WHEN** a handler tries to save
- **THEN** Save SHALL be disabled
- **AND** a coordinator SHALL be offered Continue anyway with a reason

### Requirement: REQ-FCF-011 the same New case dialog from a mail

When OpenRegister's Mail panel offers "+ New case from this mail", it SHALL open dossiq's own New case dialog: the `new-case` open-form action of dossiq's pages, with the case type questions, the requester picker (person, organisation or contact) and the duplicate check, seeded with the values OpenRegister filled from the mail over the action's own seeds. Dossiq offers the dialog through OpenRegister's extension point for an app's own create dialog (`window.OCA.OpenRegister.mailCreateDialogs`, from a small script dossiq loads on Mail's page for a signed-in user); the dialog's code loads only when the button is pressed. The dialog resolves with the created case, which the panel then connects to the mail, or with null when it closes without a case. Without dossiq, the panel's generic form stays. The offered dialog SHALL carry the case schema's name in the reader's language as its `title`, which the panel uses to title the case section.

#### Scenario: New case from a mail opens dossiq's dialog
@e2e tests/e2e/mail-to-case.spec.ts
- **GIVEN** a signed-in user on Mail's page with dossiq installed
- **WHEN** they press "+ New case from this mail" in OpenRegister's panel
- **THEN** dossiq's New case dialog MUST open with the mail's title, description and channel filled in
- **AND** saving it MUST create the case through the same path as dossiq's own New case, and the panel MUST connect the mail to it

#### Scenario: The case type's questions are answered from the mail
@e2e exclude covered by tests/vitest/mailCreateDialog.spec.js ("fills a template the way the schema's mail template is filled, and keeps a placeholder the mail has no value for", "answers each question with a mail value under the key the form uses, and nothing else") (vitest)
- **GIVEN** a case type whose questions carry a `mailValue` template, such as `{{senderName}}`, `{{sender}}` or `{{subject}}`
- **WHEN** dossiq's dialog opens from a mail with that case type chosen
- **THEN** each such question MUST hold its template filled from the mail's values (the placeholders of a schema's `mailObjectTemplate`, which OpenRegister passes as `mail.values`), and the person MAY change it
- **AND** a question whose template stays empty or names a placeholder the mail has no value for MUST stay empty

#### Scenario: The dialog is closed without a case
@e2e exclude covered by tests/vitest/mailCreateDialogPrefetch.spec.js ('resolves with null when the dialog closes without a case') (vitest)
- **GIVEN** dossiq's dialog opened from a mail
- **WHEN** the person closes it without saving
- **THEN** nothing MUST be created or connected

#### Scenario: The case section reads in the reader's language
@e2e exclude covered by tests/vitest/mailCreateDialog.spec.js ("titles it through core's t(), so a Dutch Mail page reads Zaak") (vitest)
- **GIVEN** a person whose Nextcloud language is Dutch, on Mail's page with dossiq installed
- **WHEN** the person opens OpenRegister's panel on a mail
- **THEN** the case section MUST be titled "Zaak", not the case schema's stored English title

#### Scenario: Dossiq offers nothing on other pages
@e2e exclude covered by tests/Unit/Listener/MailCreateDialogListenerTest.php::testOnlyMailsPageForASignedInUser (phpunit)
- **GIVEN** a page of any app other than Mail, or Mail's page without a signed-in user
- **WHEN** the page renders
- **THEN** dossiq MUST NOT load its Mail-page script

### Requirement: REQ-FCF-012 a new case plans to end on its deadline

A case created without a planned end date SHALL store as `plannedEndDate` the date part of the deadline the save stores: the case type's processing term counted from the start date, or an anchored, inherited or statutory term's end where one decides the deadline. A planned end date given at create SHALL be kept. A case without a deadline SHALL keep an empty planned end date. An update SHALL NOT fill an empty planned end date (dossiq#5327).

#### Scenario: A Woo request plans on its term
@e2e exclude covered by tests/Unit/Listener/CasePlannedEndListenerTest.php::testANewCasePlansToEndOnItsDeadline and tests/Unit/Listener/CasePlannedEndListenerTest.php::testTheDeadlineTheSaveWillStoreIsUsed (phpunit)

- **GIVEN** the case type Woo-verzoek with `processingDeadline: P28D`
- **WHEN** a handler files a case on 8 December 2026 and leaves Planned end date empty
- **THEN** the case SHALL store `plannedEndDate` 2027-01-05

#### Scenario: A typed planned end is kept
@e2e exclude covered by tests/Unit/Listener/CasePlannedEndListenerTest.php::testATypedPlannedEndIsKept (phpunit)

- **GIVEN** a handler types 20 December 2026 as Planned end date
- **WHEN** they file the case
- **THEN** the case SHALL store `plannedEndDate` 2026-12-20

### Requirement: A multi-step form shows or skips a step by a condition (REQ-CRS-30)

A step of a multi-step form SHALL be able to carry a condition on earlier answers. The step SHALL be shown when the condition holds and skipped when it does not.

Rows: `3.12` (dossiq matrix).

#### Scenario: A skipped step
- **GIVEN** a form whose step "Company details" shows only when the requester is a company
- **WHEN** a person answers that they apply as a private person
- **THEN** the form goes on without showing Company details
