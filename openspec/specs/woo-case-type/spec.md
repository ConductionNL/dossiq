---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# woo-case-type Specification

## Purpose
Provides a pre-configured WOO-verzoek zaaktype template that municipalities activate from a template library and customize, defining the eight statutory processing stages, a WOO-specific intake form, and 28-day deadline tracking with statutory extension. It supports document collection and inventory, per-document disclosure assessment with mandatory weigeringsgronden, Docudesk redaction, formal besluit recording, publication to a reading room and PLOOI, bezwaar-period tracking, and WOO reporting.

## Requirements

### Requirement: WOO zaaktype template activation
The system MUST provide a pre-configured zaaktype template for WOO verzoeken that can be activated from a template library and customized per municipality.

#### Scenario: Activate WOO zaaktype from template library
@e2e exclude covered in part by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testTheEightStagesComeInTheStatutoryOrder, ::testTheIntakeRequiresTheRequesterAndTheSubjectAndHidesTheReceiptDate and ::testEachActivationCreatesItsOwnIndependentSet (the library loads the WOO Verzoek template with its eight statuses and intake properties, and each activation saves its own case type and statuses) (phpunit); the document, role, result and decision types and the redirect to the new case type have no test
- **GIVEN** a Dossiq admin navigating to the case type settings at `CaseTypeAdmin.vue`
- **WHEN** they open the template library and select "WOO Verzoek"
- **THEN** the system MUST create a new zaaktype object in OpenRegister using the `caseType` schema
- **AND** populate it with pre-configured status types, property definitions, document types, role types, result types, and decision types
- **AND** redirect the admin to `CaseTypeDetail.vue` for the new zaaktype

#### Scenario: Customize template before activation
@e2e exclude covered in part by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testEachActivationCreatesItsOwnIndependentSet (activating the template leaves the template itself unchanged, so later activations start from the original) (phpunit); that a changed stage name or added property reaches the created case type has no test
- **GIVEN** an admin previewing the "WOO Verzoek" template
- **WHEN** they modify the template configuration (e.g., change a stage name, add a property)
- **THEN** the customizations MUST be applied to the created zaaktype
- **AND** the original template MUST remain unchanged for future activations

#### Scenario: Template includes version metadata
@e2e exclude covered by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testTheTemplateShipsAsAJsonFileTheLibraryLists (phpunit)
- **GIVEN** the WOO zaaktype template
- **THEN** it MUST include a version number (e.g., "1.0.0"), listed by the template library

#### Scenario: Template ships as JSON seed data
@e2e exclude covered by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testTheTemplateShipsAsAJsonFileTheLibraryLists (phpunit)
- **GIVEN** the Dossiq app installation
- **THEN** the WOO template MUST be stored as a JSON file in `lib/Settings/templates/woo-verzoek.json`
- **AND** the template library MUST list it from that directory, with no registration step
- **AND** the template MUST carry the case type, status types, property definitions and document types of the other zaaktype templates

#### Scenario: Multiple templates can coexist
@e2e exclude covered by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testEachActivationCreatesItsOwnIndependentSet (phpunit)
- **GIVEN** the template library contains "WOO Verzoek" and other zaaktype templates
- **WHEN** an admin activates "WOO Verzoek"
- **THEN** it MUST NOT interfere with other activated templates or manually created zaaktypes
- **AND** each activated template MUST create its own independent set of status types and property definitions

### Requirement: WOO lifecycle stages
The WOO zaaktype MUST define eight ordered stages reflecting the statutory WOO processing flow.

#### Scenario: Pre-configured stage order
@e2e exclude covered by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testTheEightStagesComeInTheStatutoryOrder (phpunit)
- **GIVEN** the activated WOO Verzoek zaaktype
- **THEN** the following status types MUST be created in the `statusType` schema in order:
  1. **Ontvangst** -- Request received, acknowledgement sent
  2. **Beoordeling ontvankelijkheid** -- Check formal requirements
  3. **Zoeken documenten** -- Search and collect relevant documents
  4. **Beoordelen documenten** -- Per-document disclosure assessment
  5. **Lakken / Anonimiseren** -- Redact sensitive information
  6. **Besluit** -- Formal decision on disclosure
  7. **Publicatie** -- Publish approved documents
  8. **Afgehandeld** -- Case closed (isFinal: true)

#### Scenario: Stage transitions enforce order
- **GIVEN** a WOO case in stage "Ontvangst"
- **WHEN** the case worker attempts to change the status
- **THEN** only "Beoordeling ontvankelijkheid" MUST be available as the next status
- **AND** skipping stages (e.g., going from "Ontvangst" directly to "Besluit") MUST be blocked unless the admin has configured skip-ahead for specific stages

#### Scenario: Stage-specific required actions
@e2e exclude covered in part by tests/Unit/Service/Transitions/DocumentAssessmentGuardGoldenTest.php::testAssessedNeedsDocumentsAndNoneOutstanding (phpunit: the documentAssessment guard with require assessed refuses while documents wait for an assessment, naming "2 of 3 documents are still waiting for an assessment", and passes when none is outstanding). Not asserted: that the Beoordelen to Lakken transition carries this guard
- **GIVEN** a WOO case in stage "Beoordelen documenten"
- **WHEN** the case worker attempts to advance to "Lakken / Anonimiseren"
- **THEN** the system MUST verify that all collected documents have been assessed (openbaar/deels openbaar/niet openbaar)
- **AND** block advancement if any document lacks an assessment

#### Scenario: Return to previous stage
- **GIVEN** a WOO case in stage "Besluit"
- **WHEN** the case worker determines that additional documents need assessment
- **THEN** they MUST be able to return the case to "Beoordelen documenten" with a mandatory reason
- **AND** the return MUST be logged in the audit trail via the `ActivityTimeline` component

#### Scenario: Initiator notification per stage
- **GIVEN** a WOO stage with `notifyInitiator: true` configured on the status type
- **WHEN** the case transitions to that stage
- **THEN** the system MUST send a notification to the verzoeker using the `notificationText` from the status type
- **AND** the notification MUST be recorded in the case timeline

### Requirement: WOO-specific intake form
The system MUST provide intake fields specific to WOO requests as property definitions on the zaaktype. The ontvangstdatum is not one the case worker fills: dossiq answers it when the case is created (REQ-TERM-042).

#### Scenario: Required intake fields
@e2e exclude covered by tests/Unit/Service/TemplateLibrary/WooVerzoekTemplateTest.php::testTheIntakeRequiresTheRequesterAndTheSubjectAndHidesTheReceiptDate (phpunit)

- **GIVEN** a new WOO Verzoek case being created via `CaseCreateDialog.vue`
- **WHEN** the case worker fills in the intake form
- **THEN** the form MUST include these property definitions:
  - **Verzoeker naam** (string, required)
  - **Verzoeker contactgegevens** (email, required)
  - **Verzoeker type** (enum: burger/journalist/organisatie, optional)
  - **Onderwerp** (text, required -- topic of the request)
  - **Periode van** / **Periode tot** (date range the request covers)
  - **Bestuurlijke aangelegenheid** (text -- administrative matter)
  - **Gewenste vorm** (enum: papier/digitaal/inzage, default: digitaal)
- **AND** **Ontvangstdatum** (date) MUST NOT be required: dossiq answers it on creation from the receipt, and keeps an answer an integration supplied
- **AND** the create form MUST NOT ask for the **Ontvangstdatum** (`hideOnCreate`, REQ-PDM-16)

#### Scenario: Intake form validation
- **GIVEN** a case worker submitting the WOO intake form
- **WHEN** required fields are missing
- **THEN** the system MUST highlight missing fields with validation errors
- **AND** block case creation until all required fields are filled

#### Scenario: Verzoeker linked to contact record
- **GIVEN** a WOO intake with verzoeker details
- **WHEN** the case is created
- **THEN** the verzoeker MUST be linked as a role (using the `role` schema with roleType "Verzoeker")
- **AND** if the verzoeker matches an existing contact in OpenRegister, the system MUST suggest linking to the existing record

#### Scenario: Intake auto-generates ontvangstbevestiging task
- **GIVEN** a WOO case is created
- **WHEN** the case enters the "Ontvangst" stage
- **THEN** a task MUST be auto-created: "Verstuur ontvangstbevestiging" with a 2-day deadline
- **AND** the task MUST reference the verzoeker's contact details

#### Scenario: Intake from external channel
- **GIVEN** a WOO request arrives via email, post, or a web form through OpenConnector
- **WHEN** the request is routed to Dossiq
- **THEN** the system MUST pre-fill the intake form with available data from the incoming message
- **AND** flag any missing required fields for manual completion

### Requirement: WOO deadline tracking and extension
The system MUST enforce WOO-mandated response deadlines with support for
statutory extension, through the generic term engine and not through a clock of
its own. A Woo request's statutory term MUST be a term instance bound through
the seeded definition `td-woo-verzoek` (28 days, Woo art. 4.4 lid 1, one
extension of 14 days under lid 2), starting at the case's `termStartsAt`
(REQ-OTE-02) and rolled by the Algemene termijnenwet. The case `deadline` MUST
follow that instance (REQ-OTE-01). The extension route MUST NOT write
`expectedResolution`, `deadlineVerlengd` or `verdagingReden` on the case.

#### Scenario: Calculate initial response deadline
@e2e exclude the bind runs in a create listener; covered by tests/Unit/Service/Term/CaseTypeTermTest.php

- **GIVEN** a WOO request received on "2026-03-16", a Monday and a working day
- **WHEN** the case is created
- **THEN** its statutory term instance MUST be bound through `td-woo-verzoek`
- **AND** the case deadline MUST be 28 calendar days later, "2026-04-13"
- **AND** display the deadline in the `DeadlinePanel.vue` component

#### Scenario: A Woo term ending on a holiday rolls

- **GIVEN** an organisation calendar that marks 2026-12-25 and 2026-12-26 as holidays
- **WHEN** a Woo request received on Friday 2026-11-27 is created
- **THEN** the case `deadline` MUST be Monday 2026-12-28

#### Scenario: Warning thresholds
@e2e exclude covered by tests/vitest/wooDeadlineWarning.spec.js ('reads on time two weeks out, due soon at five days, overdue only once the server says so', 'words the day of the deadline as due today and the day after as one day over') (vitest)

- **GIVEN** a WOO case with a statutory term ending "2026-04-13"
- **WHEN** more than 5 days remain, the case's term row MUST read on time
- **AND** when 5 days or fewer remain, the row MUST read due soon, in the warning colour (the server raises the warning itself as a notification)
- **AND** only when the server marks the term overdue, from the day after the deadline, MUST the row read overdue, worded "1 day over" the first day

#### Scenario: Request deadline extension (verdaging)

@e2e exclude covered by tests/Unit/Service/CaseLifecycleServiceTest.php::testAWooTermExtendsFromItsOriginalEndByFourteenDays (phpunit)

- **GIVEN** a WOO case whose term instance has `endDateCurrent` 2026-11-02, the original end of its four weeks, and `countExtensions` 0
- **WHEN** the case worker extends with the reason "Zienswijzen van derden"
- **THEN** the case's statutory instance MUST be extended to 2026-11-16, the original end plus 14 days, rolled
- **AND** the instance's `countExtensions` MUST be 1 and the case `deadline` MUST be 2026-11-16

#### Scenario: The extension counts from the original end, unrolled

- **GIVEN** a WOO request received on Saturday 2026-05-02, whose four weeks end on Saturday 2026-05-30 and roll to Monday 2026-06-01
- **WHEN** the case worker extends it
- **THEN** the 14 days MUST count from the original end as counted, Saturday 2026-05-30, not from the rolled Monday (Ruben, 2026-10-09)
- **AND** the requested end Saturday 2026-06-13 MUST then be rolled by the Algemene termijnenwet, to Monday 2026-06-15
- **AND** `endDateBeforeRoll` MUST read 2026-06-13
- **AND** the term's event list MUST hold a `verleng` event with that reason

#### Scenario: Only one extension allowed

- **GIVEN** a WOO case that has already been extended once
- **WHEN** the case worker extends again
- **THEN** the route MUST answer 409 naming the one-extension rule
- **AND** the cap MUST be read from the term instance, so it holds when the case schema drops undeclared keys

#### Scenario: Extension resets warning thresholds
@e2e exclude covered by tests/vitest/wooDeadlineWarning.spec.js ('counts down to the extended end, not the original one, once the case was extended') (vitest)

- **GIVEN** a WOO case with original deadline "2026-04-13" extended to "2026-04-27"
- **THEN** the warning thresholds MUST count down to "2026-04-27", the new case `deadline`

### Requirement: Document collection and inventory
The system MUST support searching, collecting, and inventorying documents relevant to a WOO request.

#### Scenario: Add documents to WOO dossier
- **GIVEN** a WOO case in stage "Zoeken documenten"
- **WHEN** the case worker searches Nextcloud files or external document systems
- **THEN** found documents MUST be linkable to the WOO case as case documents (using the `caseDocument` schema)
- **AND** each document MUST receive a sequential inventory number

#### Scenario: Document inventory list (inventarislijst)
- **GIVEN** a WOO case with 25 collected documents
- **WHEN** the case worker views the document inventory
- **THEN** the system MUST display a table with columns: volgnummer, documentnaam, datum, afzender, beoordeling, weigeringsgrond
- **AND** the inventory MUST be exportable as a PDF/CSV for inclusion in the WOO decision

#### Scenario: Bulk document upload
- **GIVEN** a WOO case in stage "Zoeken documenten"
- **WHEN** the case worker uploads multiple documents at once via drag-and-drop
- **THEN** all documents MUST be linked to the case with sequential inventory numbers
- **AND** duplicate detection MUST warn if a document with the same filename already exists in the dossier

#### Scenario: Document source tracking
- **GIVEN** a document added to a WOO dossier
- **THEN** the system MUST record the source system (Nextcloud Files, email, external DMS) and the search query or context that led to the document
- **AND** this metadata MUST be included in the inventarislijst

#### Scenario: Mark document collection complete
@e2e exclude covered in part by tests/Unit/Service/Transitions/DocumentAssessmentGuardGoldenTest.php::testGatheredNeedsDocumentsOnlyAndDoesNotAskForOutstanding and ::testAssessedNeedsDocumentsAndNoneOutstanding (phpunit: the documentAssessment guard with require gathered passes with at least one document and refuses a case with none). Not asserted: the case advancing to Beoordelen documenten
- **GIVEN** a WOO case in stage "Zoeken documenten"
- **WHEN** the case worker marks document collection as complete
- **THEN** the system MUST verify at least one document has been collected
- **AND** advance the case to "Beoordelen documenten"

### Requirement: Per-document disclosure assessment
Each document in a WOO case MUST be individually assessed for disclosure with mandatory legal basis for withheld documents.

#### Scenario: Three-way assessment per document
@e2e exclude Unchanged by woo-refusal-grounds-list; carried whole because the requirement is modified. No assessment screen renders the dropdown yet.
- **GIVEN** a WOO case in stage "Beoordelen documenten" with 15 collected documents
- **WHEN** the case worker opens the document assessment view
- **THEN** each document MUST have a dropdown with options:
  - **Openbaar** -- Full disclosure
  - **Deels openbaar** -- Partial disclosure (requires redaction)
  - **Niet openbaar** -- Withheld (requires weigeringsgrond)
- **AND** unassessed documents MUST be visually distinct (grey/pending state)

#### Scenario: Mandatory weigeringsgrond for withheld documents
@e2e exclude No assessment screen posts to the bulk route yet. Covered by `DocumentAssessmentsTest::testValidateRequiresWeigeringsgrondForNietOpenbaar`, `testAnOldCodeThatNoLongerExistsIsRefused` and `testAGroupNodeCannotBeCited`.
- **GIVEN** a document assessed as "Niet openbaar"
- **WHEN** the case worker saves the assessment
- **THEN** they MUST select one or more grounds from dossiq's list of Woo refusal grounds (`wooRefusalGround`, settled in woo-refusal-grounds-list design D-2)
- **AND** every selected ground MUST be an active, citable entry of that list
- **AND** the weigeringsgrond MUST be stored as metadata on the document assessment

#### Scenario: Weigeringsgrond for partially disclosed documents
@e2e exclude partly covered by tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testThePartlyDisclosedDocumentsGroundsAreInTheInventoryAndTheDecision (phpunit: the weigeringsgrond of a partly disclosed document is in the data of both the inventarislijst and the decision document). Not covered: that the case worker is made to select the grounds.
- **GIVEN** a document assessed as "Deels openbaar"
- **THEN** the case worker MUST also select the applicable weigeringsgrond(en) for the redacted portions
- **AND** these grounds MUST appear in the inventarislijst and decision document

#### Scenario: Assessment progress indicator
@e2e exclude Unchanged by woo-refusal-grounds-list; carried whole because the requirement is modified.
- **GIVEN** 15 documents in a WOO dossier with 10 assessed and 5 pending
- **THEN** the case detail MUST show a progress indicator: "10/15 documenten beoordeeld"
- **AND** the progress MUST be visible in both the case detail and the case list overview

#### Scenario: Bulk assessment for similar documents
@e2e exclude covered by tests/Unit/Review/DocumentAssessmentsTest.php::testABulkAssessmentGivesEverySelectedDocumentTheSameVerdict (phpunit); no assessment screen posts to the bulk route yet
- **GIVEN** multiple documents that share the same assessment (e.g., all internal meeting notes are "Niet openbaar" under 5.2.1)
- **WHEN** the case worker selects multiple documents and applies a bulk assessment
- **THEN** all selected documents MUST receive the same assessment and weigeringsgrond
- **AND** each individual document MUST still be editable afterwards

### Requirement: Redaction via Docudesk integration

Documents assessed as "Deels openbaar" MUST be redacted through filinq, with a named officer's check of the passages before any copy is written, or by uploading a version redacted elsewhere. The redaction step is the generic one of the document-redaction capability (REQ-DRD-001 to REQ-DRD-005); the Woo request configures it.


#### Scenario: Send document for redaction
@e2e exclude covered by tests/Unit/Service/Redaction/DocumentRedactionServiceTest.php::testTheRulesFloorSpansAreStoredWithFilinqsAndHermiqs and ::testAPublicDocumentIsNotRedacted (phpunit)

- **GIVEN** a document assessed as "Deels openbaar"
- **WHEN** the case worker starts its redaction
- **THEN** the document MUST be sent to filinq's entity detection
- **AND** filinq's entities, the rules floor and Hermiq's spans MUST be stored unchecked on the assessment

#### Scenario: Review AI-detected entities

- **GIVEN** a document assessed as "Deels openbaar"
- **WHEN** the case worker opens its redaction
- **THEN** each passage filinq and Hermiq found MUST be shown with its type and text
- **AND** the case worker MUST be able to accept, adjust or drop each one and add passages that were missed

#### Scenario: Store anonymized version
@e2e exclude covered by tests/Unit/Service/Redaction/DocumentRedactionServiceTest.php::testTheOriginalIsPreservedBesideTheCopy and ::testACheckedListIsRedactedAndTheCopyRecorded (phpunit)

- **GIVEN** the case worker checked the passages and asked for the redacted copy
- **WHEN** filinq wrote it
- **THEN** the copy MUST be stored as a document of the case
- **AND** the original MUST be preserved
- **AND** the assessment's `redactedDocumentRef` MUST name the copy, which is the only version the publication delivers

#### Scenario: Upload a redacted version
@e2e exclude covered by tests/Unit/Service/Redaction/DocumentRedactionServiceTest.php::testAnUploadedVersionIsRecordedAndReferenced (phpunit)

- **GIVEN** a document assessed as "Deels openbaar"
- **WHEN** the case worker uploads a version redacted elsewhere
- **THEN** it MUST be stored as a document of the case and named by `redactedDocumentRef`

#### Scenario: Batch redaction

- **GIVEN** 8 documents assessed as "Deels openbaar"
- **WHEN** the case worker selects "Batch anonimiseren"
- **THEN** all 8 documents MUST be sent to filinq simultaneously
- **AND** the system MUST track progress per document and notify when each is ready for review

#### Scenario: Complete redaction stage gate
@e2e exclude covered in part by tests/Unit/Service/Transitions/DocumentAssessmentGuardGoldenTest.php::testRedactedAsksForCopiesOnly (phpunit: the documentAssessment guard with require redacted refuses while partly public documents wait for a redacted version, naming how many). Not asserted: that the Lakken to Besluit transition carries this guard

- **GIVEN** a WOO case in stage "Lakken / Anonimiseren"
- **WHEN** the case worker attempts to advance to "Besluit"
- **THEN** the system MUST verify that ALL documents assessed as "Deels openbaar" have finalized anonymized versions
- **AND** block advancement if any document is still pending redaction

### Requirement: WOO decision (besluit)
The system MUST support formal WOO decision recording with per-document disposition.

#### Scenario: Record WOO decision
- **GIVEN** a WOO case in stage "Besluit"
- **WHEN** the case worker opens the decision form
- **THEN** the form MUST include:
  - **Besluitdatum** (date, defaults to today)
  - **Besluit samenvatting** (text summary of the decision)
  - **Per-document disposition list** (auto-populated from assessments)
- **AND** the decision MUST be stored using the `decision` schema with decisionType "WOO Besluit"

#### Scenario: Generate decision document (beschikking)
@e2e exclude partly covered by tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testTheWooDecisionIsDraftedFromItsCaseTypesTemplateAndFiled (phpunit: the decision is asked of filinq from the woo-besluit template with the decision per document, its weigeringsgrond, the subject and the reference, and the drafted document is filed on the case). Not covered: the letter's contents other than those (municipality header and logo, verzoeker details, legal basis, bezwaarclausule, inventarislijst as appendix) and the PDF format, as the draft is a docx.
- **GIVEN** a completed WOO decision
- **WHEN** the case worker clicks "Genereer beschikking"
- **THEN** the system MUST generate a PDF decision letter containing:
  - Municipality header and logo
  - Verzoeker details
  - Summary of the request (onderwerp, periode)
  - Decision per document (openbaar/deels openbaar/niet openbaar with weigeringsgrond)
  - Legal basis and bezwaarclausule
  - Inventarislijst as appendix
- **AND** the generated document MUST be stored as a case document

#### Scenario: Include bezwaarclausule
@e2e exclude covered by tests/Unit/Service/RemedyClauseDeclarationTest.php::testTheClauseCarriesTheDeclaredKindTermAndBody and tests/Unit/Service/RemedyTermBindingTest.php::testSendingBindsARemedyTermOfTheDeclaredLength (phpunit: the clause prints the declared bezwaar kind, term and body; sending binds a term of the declared length to the case)
- **GIVEN** a generated WOO beschikking
- **THEN** the document MUST include a standard bezwaarclausule informing the verzoeker of their right to object within 6 weeks
- **AND** the bezwaar deadline MUST be calculated and stored on the case for tracking

#### Scenario: Decision approval workflow
- **GIVEN** a WOO decision drafted by a case worker
- **WHEN** the case requires approval (configured per zaaktype)
- **THEN** the decision MUST be routed to an authorized approver (manager/bestuurder)
- **AND** the approver MUST be able to approve, reject with comments, or request changes
- **AND** only approved decisions can advance the case to "Publicatie"

#### Scenario: Decision notification to verzoeker
@e2e exclude covered by tests/Unit/Service/DecisionDocument/DecisionDocumentDeliveryTest.php::testItSendsTheDecisionNoticeForTheStoredCase and tests/Unit/Service/Notification/RequesterNoticeSenderTest.php::testEachStageNoticeIsStoredWithItsOwnResult (phpunit: the beschikking notice goes to the requester sender at the decision moment, and every notice is stored on the case with its own result)
- **GIVEN** an approved WOO decision
- **WHEN** the case worker sends the decision
- **THEN** the beschikking MUST be sent to the verzoeker via their preferred channel (email, post, or Mijn Overheid Berichtenbox)
- **AND** the sending MUST be recorded in the audit trail

### Requirement: Publication to reading room
The system MUST support publication of WOO documents to a publicly accessible reading room.

#### Scenario: Prepare publication package
@e2e exclude covered in part by tests/Unit/Service/WooPublicationServiceTest.php::testMixedAssessmentSetDisclosesOnlySafeDocuments (phpunit: of openbaar, niet-openbaar, redacted deels-openbaar and unredacted deels-openbaar documents only the openbaar one and the redacted copy are disclosed). Not asserted: the beschikking and the inventarislijst in the package
- **GIVEN** a completed WOO case with an approved decision
- **WHEN** the case worker triggers "Publicatie voorbereiden"
- **THEN** the system MUST assemble a publication package containing:
  - The decision document (beschikking)
  - The inventarislijst
  - All documents assessed as "Openbaar"
  - Anonymized versions of "Deels openbaar" documents
- **AND** the package MUST exclude all "Niet openbaar" documents and original (unredacted) versions

#### Scenario: Publish to public URL
- **GIVEN** a prepared publication package
- **WHEN** the case worker triggers "Publiceren"
- **THEN** the documents MUST be published to a publicly accessible URL (reading room)
- **AND** the URL MUST be shareable and not require authentication
- **AND** the publication MUST include a cover page with the case summary and inventarislijst

#### Scenario: Publish to PLOOI
- **GIVEN** PLOOI (Platform Open Overheidsinformatie) integration is configured
- **WHEN** the case worker triggers publication
- **THEN** the system MUST also push the publication package to PLOOI via its API
- **AND** store the PLOOI reference identifier on the case

#### Scenario: Publication audit trail
@e2e exclude partly covered by tests/Unit/Service/Publication/DecisionPublicationRecordTest.php::testThePublishedRecordReplacesTheOldOne and ::testTheWithdrawnMarkKeepsTheRecord (phpunit: a published decision records the publication id, the public URL, the category and the moment of publication, and a withdrawal keeps that record and adds its own moment). Not covered: the list of published documents and the user who triggered the publication, which the record does not hold.
- **GIVEN** a WOO publication
- **THEN** the audit trail MUST record: publication date, published documents list, public URL, and the user who triggered publication
- **AND** any subsequent corrections or retractions MUST also be logged

#### Scenario: Retract published document
- **GIVEN** a published WOO dossier
- **WHEN** a court ruling or new assessment requires retraction of a specific document
- **THEN** the case worker MUST be able to retract individual documents from the reading room
- **AND** the retraction MUST be logged with reason and the reading room MUST show "Ingetrokken" for that document

### Requirement: Bezwaar (objection) period tracking
The system MUST track the objection period after a WOO decision and handle incoming objections.

#### Scenario: Calculate bezwaar deadline
@e2e exclude covered by tests/Unit/Service/DecisionDocument/ObjectionTermDatesTest.php::testAWooDecisionSentMidAprilCanBeObjectedToUntilTheEndOfMay (phpunit)
- **GIVEN** a WOO decision sent on "2026-04-15"
- **THEN** the system MUST calculate the bezwaar deadline as 6 weeks: "2026-05-27"
- **AND** its reminder date one week earlier, "2026-05-20"

Sending the decision binds this term to the case (`DecisionObjectionTerm::start`),
so it shows among the case's terms; the case detail has no separate bezwaar
deadline field (amended 22 Dec 2026 to the shipped product).

#### Scenario: Register incoming bezwaar
@e2e exclude covered by tests/Unit/Service/Remedy/RemedyLodgingTest.php::testAnObjectionOpensItsOwnCase (phpunit: lodging an objection with its received date, channel and grounds opens a linked bezwaar case that carries the contesting party and that start date)
- **GIVEN** a WOO case in the bezwaar period
- **WHEN** an objection is received from the verzoeker
- **THEN** the case worker MUST be able to register the bezwaar with: ontvangstdatum, bezwaargronden (text), and the objecting party's details
- **AND** the case MUST be reopened or a linked bezwaar case MUST be created

#### Scenario: Bezwaar period expired without objection
- **GIVEN** a WOO case whose bezwaar deadline has passed with no objection registered
- **THEN** the system MUST mark the case as "Onherroepelijk" (irrevocable)
- **AND** the case MAY be automatically archived per the configured retention policy

#### Scenario: Bezwaar notification to case worker
- **GIVEN** a WOO case approaching the end of its bezwaar period (7 days remaining)
- **THEN** the system MUST notify the assigned case worker
- **AND** the notification MUST appear in the Nextcloud notification center

#### Scenario: Bezwaar extends case lifecycle
- **GIVEN** a bezwaar is registered on a WOO case
- **THEN** the case status MUST change to "Bezwaar in behandeling"
- **AND** new tasks MUST be created for the bezwaar handling workflow (hoorplicht, heroverweging, beslissing op bezwaar)

### Requirement: WOO reporting and statistics
The system MUST provide reporting on WOO case processing for management oversight and statutory reporting.

#### Scenario: WOO dashboard widget
- **GIVEN** the Dossiq dashboard
- **THEN** a "WOO Overzicht" widget MUST display:
  - Total active WOO cases
  - Cases approaching deadline (< 7 days)
  - Cases past deadline
  - Average processing time (completed cases)
  - Cases per stage distribution

#### Scenario: Annual WOO report data
- **GIVEN** the admin requests an annual WOO report for 2026
- **THEN** the system MUST export:
  - Total WOO requests received
  - Total processed within deadline vs. past deadline
  - Breakdown by assessment type (openbaar/deels openbaar/niet openbaar)
  - Most common weigeringsgronden
  - Average processing time

#### Scenario: Per-case statistics
- **GIVEN** a completed WOO case
- **THEN** the case detail MUST show:
  - Total processing time (days)
  - Number of documents assessed per category
  - Number of documents redacted
  - Whether deadline was met (ja/nee)
  - Whether extension was used (ja/nee)

### Requirement: A redaction refused for want of a detector says so

When filinq refuses to anonymise a document because no entity detector is live, dossiq MUST answer `detection-unavailable` with a sentence that says entity detection is switched off and that a redacted version can be uploaded instead, and MUST NOT set `redactedDocumentRef`. On a completed run dossiq MUST record the backend filinq names in its detection report, and MUST treat filinq's `nothing_found` as no redacted copy.


#### Scenario: Detection is switched off
@e2e exclude covered by tests/Unit/Service/Redaction/DocumentRedactionServiceTest.php::testNoLiveDetectorIsRefusedWithTheRepair (phpunit)

- **GIVEN** a Woo case with a checked, partly public document, and entity detection switched off
- **WHEN** the redacted copy is asked for
- **THEN** the answer MUST be `detection-unavailable`
- **AND** no redacted copy MUST be recorded

#### Scenario: Filinq names the detector that looked
@e2e exclude covered by tests/Unit/Service/Redaction/DocumentRedactionServiceTest.php::testACheckedListIsRedactedAndTheCopyRecorded (phpunit)

- **GIVEN** filinq anonymised a document with the regex detector
- **WHEN** the redaction is recorded
- **THEN** its detection backend MUST be `regex`

### Requirement: The Woo case screens follow the case they show (REQ-WCT-SCR-01)

The Woo request's screens MUST say where the case is in words and dates the reader reads. The delivered-sets list MUST show its dates in the reader's locale and its states as words. A status after the decision MUST NOT carry the role of the handling steps, so the what-now card does not send the case back to handling. The Dutch catalogue MUST mark an optional field with one wording, the library's "(niet verplicht)".

#### Scenario: The delivered sets read as dates and words
@e2e exclude covered in part by tests/vitest/manifestWooDeliveredSets.spec.js (vitest: the delivered-sets list formats the delivery and withdrawal dates as date-times and labels every state of the schema with a translated word). Not asserted: the Dutch wording "Aangeleverd en vastgelegd" itself

- **GIVEN** a published Woo request with one delivered set
- **WHEN** a Dutch reader opens the Aangeleverde sets section
- **THEN** the delivery date MUST be a date in their locale, not an ISO timestamp
- **AND** the state MUST read "Aangeleverd en vastgelegd", not `frozen`

#### Scenario: At Publicatie the card does not ask for handling

- **GIVEN** a Woo request whose decision is recorded, at the status Publicatie
- **WHEN** the handler opens the case
- **THEN** the what-now card MUST NOT read "Wat nu? Behandelen" or "Daarna: het besluit"

### Requirement: A handler searches the organisation's sources from a Woo case (REQ-WOO-012)
A Woo request case MUST offer Gather documents. It MUST search the sources the
instance has in one go: Nextcloud files through the platform's unified search,
documents on other cases through OpenRegister, and each source integriq
connects. Each source MUST answer with the searcher's own access. Results MUST
be listed per source with name, location, date and a snippet, and a source that
cannot answer MUST say why instead of showing no results.

#### Scenario: Search files and other cases at once
- **GIVEN** a Woo case in the status "Zoeken documenten" and files about the
  subject in two team folders the handler can read
- **WHEN** the handler opens Gather documents and searches on the subject
- **THEN** the dialog MUST list those files under Files
- **AND** matching documents on other cases MUST be listed under Cases

#### Scenario: A source that is not connected
- **GIVEN** an instance without a Microsoft Graph connection in integriq
- **WHEN** the handler opens Gather documents
- **THEN** SharePoint, Teams and mail MUST be shown as not connected, with the
  reason
- **AND** the other sources MUST still be searchable

### Requirement: Picked results become documents on the case (REQ-WOO-013)
The handler MUST be able to add picked results to the case. A file or a fetched
item MUST land in the case folder and so become a document on the case,
outstanding for assessment. A document of another case MUST be linked, not
copied. Each pick MUST succeed or be refused on its own, with the reason.

#### Scenario: Two files added, one refused
- **GIVEN** three picked results, one of them a file the handler may not read
- **WHEN** the handler presses Add selected
- **THEN** two documents MUST appear on the case and in the outstanding list
  for assessment
- **AND** the third MUST be reported as refused, naming why

### Requirement: Every gathered document records where it was found (REQ-WOO-014)
A document added through Gather documents MUST record its source, its location,
the search terms, when it was searched and by whom. The record MUST be written
once, at the add.

#### Scenario: Provenance is on the document
- **GIVEN** a document added from a SharePoint search on "bouwvergunning 2024"
- **WHEN** a colleague opens the document's properties on the case
- **THEN** they MUST see the source SharePoint, the site and folder, the terms
  and the date of the search

### Requirement: A search plan is recorded before collection (REQ-WRC-001)

A Woo case SHALL hold one `wooSearchPlan` with `custodians` (list of `{name, function, userId?}`),
`systems` (source ids as `GET /api/cases/{id}/woo/sources` names them), `periodFrom`, `periodTo`,
`terms`, `recordedBy` and `recordedAt`. POST `/api/cases/{id}/woo/sources/search` and POST
`/api/cases/{id}/woo/sources/add` SHALL refuse with 409 and the sentence "Record the search plan
before collecting" while the case has no plan. Every change to the plan SHALL be on OpenRegister's
audit trail, and the case page SHALL show the plan and its history.

#### Scenario: No plan, no collection
- **GIVEN** a Woo case in status "Zoeken documenten" without a search plan
- **WHEN** the handler searches the sources
- **THEN** the search SHALL be refused with 409 and the plan sentence

#### Scenario: The plan is held with the request

- **GIVEN** a handler records a plan with custodians "Wethouder Ruimte" and "Afdeling Vergunningen", systems files and sharepoint, period 2025-01-01 to 2025-12-31, and terms "Stationsweg"
- **WHEN** the case is read afterwards
- **THEN** the plan SHALL be on the case with those values, `recordedBy` and `recordedAt`

### Requirement: The collection is reported per custodian and system (REQ-WRC-002)

The add SHALL require a `custodian` (one of the plan's custodians) for every pick and SHALL record it
and the `sourceSystem` in the document's `provenance`, beside the REQ-WOO-014 fields. GET
`/api/cases/{id}/woo/collection` SHALL answer per custodian and per system: `documents`, `bytes`,
`excluded`, and the systems searched with zero results. A planned custodian with no documents SHALL
be listed with zero, not left out.

#### Scenario: Volumes per custodian
- **GIVEN** a plan with custodians A and B, and five documents added for A and none for B
- **WHEN** the collection report is read
- **THEN** A SHALL show 5 documents with their total bytes and B SHALL show 0

### Requirement: Every exclusion before review is kept with its reason (REQ-WRC-003)

A candidate set aside before review SHALL be stored as a `wooExclusion` with `case`, the candidate
(`documentRef` when it was on the case, otherwise `source`, `location` and `fileName`), `sha256`
when known, `reason` (`duplicate`, `out-of-period`, `out-of-scope`, `unreadable`), `note`,
`excludedBy` and `excludedAt`. The add SHALL compare the SHA-256 of each pick with the case's
documents and SHALL record a match as `duplicate` naming the document it duplicates, instead of
adding it. A document on the case that has no assessment yet SHALL be excludable with a reason,
and SHALL then leave the outstanding list. The collection report SHALL answer
`{arrived, assessed, excluded, outstanding}` with `arrived = assessed + excluded + outstanding`, and
SHALL list each exclusion.

#### Scenario: A duplicate is listed, not silently dropped
- **GIVEN** a document already on the case
- **WHEN** the handler adds the same bytes from another folder
- **THEN** no second document SHALL be added
- **AND** a `wooExclusion` with reason `duplicate` naming the first document SHALL exist

#### Scenario: What arrived reconciles with what was reviewed
- **GIVEN** 12 candidates arrived: 9 added, 2 duplicates, 1 unreadable; then 1 added document excluded as out of period and 6 assessed
- **WHEN** the collection report is read
- **THEN** it SHALL answer `arrived` 12, `excluded` 4, `assessed` 6 and `outstanding` 2

### Requirement: The selecting query is saved and can be re-run (REQ-WRC-004)

Every search run from a Woo case SHALL be stored as a `wooCollectionQuery` with `case`, `source`,
`terms`, `periodFrom`, `periodTo`, `filters`, `runBy`, `runAt` and `resultKeys` (a stable key per
row: file id, item id or object uuid). POST `/api/cases/{id}/woo/collection/queries/{queryId}/rerun`
SHALL run the same query with the caller's own access and SHALL answer the rows with `new: true`
for each key not in any earlier run of that query and not already on the case. The query SHALL be
readable by any user with read access to the case, so a colleague can re-run it.

#### Scenario: A colleague re-runs the query and sees what is new
- **GIVEN** a stored query on files for "Stationsweg" 2025 that returned 8 rows
- **WHEN** a colleague re-runs it after two new files were saved
- **THEN** the answer SHALL hold 10 rows, of which the 2 new ones carry `new: true`

### Requirement: A new request starts from the configuration of an earlier one (REQ-WRC-005)

A Woo case SHALL hold a `wooRequestConfiguration` with the plan's `custodians`, `systems` and
`terms` (not the period). Starting a Woo case with `startFrom` set to an earlier Woo case uuid, or
to a named template of the `wooRequestConfiguration` schema, SHALL copy that configuration into the
new case and into a new, unrecorded search plan that the handler completes and records. The new case
SHALL name its source in `wooRequestConfiguration.copiedFrom`. Other changes MAY add keys to the
configuration; every key present SHALL be copied.

A named template is an OpenRegister record template of the `wooRequestConfiguration` schema, read
through the generic reader (REQ-RTS-001 in `specs/record-template-start`). Until its plan is
recorded, the search plan dialog SHALL offer the templates the handler may use (REQ-RTS-002).
Choosing one SHALL fill whose files, the systems and the terms, never the period. Recording a plan
with `startedFrom` set to that template SHALL copy the template's other keys into the
configuration and SHALL name the template in `copiedFrom`; a `startedFrom` that names no template
the caller may use SHALL be refused with 400 `template_not_found`, and nothing SHALL be recorded.
GET `/api/cases/{id}/woo/plan` SHALL answer `templateSchema`, the schema id the templates are kept
under.

#### Scenario: Start from the last request

- **GIVEN** a closed Woo case with custodians A and B, systems files and sharepoint, and terms "Stationsweg"
- **WHEN** a handler starts a new Woo case from it
- **THEN** the new case's draft plan SHALL carry A, B, both systems and the terms, with no period
- **AND** `copiedFrom` SHALL name the closed case

#### Scenario: Start from a named template
@e2e exclude covered in part by tests/Unit/Disclosure/DisclosureSearchPlansTest.php::testANewRequestStartsFromANamedTemplate (phpunit: the draft carries the template's custodian, system and terms without a period and copiedFrom names the template). Not asserted: the handler giving the period in the dialog and recording the plan
- **GIVEN** a record template "Ruimtelijke verzoeken" with custodian "Wethouder Ruimte", system files and terms "Stationsweg"
- **WHEN** a handler picks it in the search plan dialog of a new Woo case, gives the period and records the plan
- **THEN** the plan SHALL carry the custodian, the system and the terms with the handler's period
- **AND** `copiedFrom` SHALL name the template

#### Scenario: A plan cannot claim a template nobody can read
@e2e exclude covered by tests/Unit/Disclosure/DisclosureSearchPlansTest.php::testAPlanNamingATemplateTheCallerCannotUseIsRefused (phpunit)
- **GIVEN** a plan sent with `startedFrom` naming a template the caller may not use
- **WHEN** it is recorded
- **THEN** the answer SHALL be 400 `template_not_found`
- **AND** no plan and no configuration SHALL be stored

### Requirement: Collected e-mails are grouped into the conversation they belong to (REQ-WRC-006)

When the add receives e-mail messages (`.eml` or `.msg`), it SHALL read `Message-ID`, `In-Reply-To`
and `References` and SHALL record the same `threadId` in the `provenance` of every message of one
conversation, also when the messages came from different custodians or systems. The collection
report SHALL count conversations next to documents. The collected documents list SHALL show a
conversation as one entry that opens to its messages in date order. A message without those headers
SHALL be its own conversation. A message that is byte for byte the same as one already on the case is
still handled by REQ-WRC-003 as a `duplicate`.

#### Scenario: A reply chain is one conversation
@e2e exclude covered by tests/Unit/Disclosure/DisclosureGatherAddTest.php::testAReplyChainFromTwoCustodiansIsOneConversation (phpunit)
- **GIVEN** three collected mails, where the second answers the first and the third answers the second, and the third came from another custodian
- **WHEN** the collection is read
- **THEN** the three mails SHALL carry the same `threadId`
- **AND** the collected documents list SHALL show one conversation holding the three mails in date order

#### Scenario: A mail without headers stands alone
@e2e exclude covered by tests/Unit/Service/CaseDocuments/CaseMailThreadsTest.php::testAHeaderlessMailStandsAlone (phpunit)
- **GIVEN** a collected `.msg` file without `Message-ID`, `In-Reply-To` or `References`
- **WHEN** the collection is read
- **THEN** it SHALL carry a `threadId` of its own and be counted as one conversation

### Requirement: A Woo case is assessed from the case page (REQ-WCS-001)

The Woo request case type SHALL configure the generic assess dialog (document-assessment
REQ-DAS-001 and REQ-DAS-002) as the `Assess documents` header action of the case page: the
outstanding list from `/api/cases/{id}/document-assessments/outstanding`, the post to
`/api/cases/{id}/woo/assessment`, the classifications `openbaar`, `deels_openbaar` and
`niet_openbaar` of which the last two need a ground, and the grounds from the `wooRefusalGround`
list (active and citable). The action SHALL NOT appear on any other case type, nor on an archived
case. No code names the procedure (decision 182): the dialog and the route are generic, and this
requirement is configuration.

A section on dossiq's case page listing every document with its assessment is not built here:
the per-document assessment of a Woo request is opencatalogi's screen (board
opencatalogi/OcWooBatch, decision 256), which supersedes the wait for a dossiq board (decision 162).
dossiq answers the list generic, as data (`GET /api/cases/{id}/document-assessments`,
document-assessment REQ-DAS-004), and its dialog lists what is outstanding.

#### Scenario: A handler assesses two documents
- **GIVEN** a Woo case in status "Beoordelen documenten" with three documents, none assessed
- **WHEN** the handler selects two, marks them `deels_openbaar` with ground 5.1.2.e, and saves
- **THEN** POST `/woo/assessment` SHALL be called once with both documents
- **AND** the dialog SHALL list the one document that is still outstanding

#### Scenario: A refused ground is shown, not swallowed
- **GIVEN** the endpoint refuses a ground as unknown
- **WHEN** the handler saves the assessment
- **THEN** the dialog SHALL show the server's sentence and the documents SHALL stay outstanding

#### Scenario: Not on other cases
- **GIVEN** an omgevingsvergunning case
- **WHEN** its page opens
- **THEN** the `Assess documents` action SHALL NOT be present

### Requirement: The Woo term is extended from the case page (REQ-WCS-002)

Amended per decision 182: extending a term is the generic Extend term act of the Next step dialog
(board DqNextStep), and its limit and its notice live in `specs/term-extension-limit/spec.md`
(REQ-TEL-001, REQ-TEL-002). There is no Woo-specific dialog and no `woo-extend` action. This
requirement is the configuration that makes the generic act serve the Wet open overheid (Woo).

The Woo request case type SHALL state `extensionAllowed` true, `extensionPeriod` P14D and
`maxExtensions` 1 (Woo art. 4.4 lid 2: one extension of two weeks, told to the requester with
reasons).

#### Scenario: Extend once, see the requester was not told
- **GIVEN** a Woo case with `deadline` 2026-11-02, no extension, and a requester with no reachable channel
- **WHEN** the handler extends with the reason "Zienswijzen van derden"
- **THEN** the term SHALL end on 2026-11-16
- **AND** the dialog SHALL say that the requester was not told, with the reason
- **AND** Extend term SHALL be greyed out on the case from then on

### Requirement: The Woo decision is made from the case page (REQ-WCS-003)

The Woo request case type SHALL configure the generic decision dialog (document-assessment
REQ-DAS-003) as the `Woo decision` header action: the outstanding list, the assessments counted
from `wooDocumentAssessment` by `caseRef`, the three classifications, and the post of
`{decision: {...}}` to POST `/api/cases/{id}/woo/decision`. The action SHALL be offered while the
case has no `wooPublicationStatus`, on the Woo request case type only and not on an archived case.
The decision route sets `wooPublicationStatus` to `ready`; the dialog asks the page to read the
case again, so the existing `Publish (Woo)` action, offered on `ready`, SHALL be reachable without
a reload and without any API call outside the page.

#### Scenario: From assessment to publish on screen
- **GIVEN** a Woo case whose documents are all assessed, and opencatalogi installed
- **WHEN** the handler makes the decision in the dialog and then presses `Publish (Woo)`
- **THEN** the decision SHALL be stored and the publication SHALL be created
- **AND** no step SHALL have needed a call the page does not make

#### Scenario: Outstanding documents block the decision

- **GIVEN** a Woo case with one document outstanding
- **WHEN** the handler opens the `Woo decision` dialog
- **THEN** the submit button SHALL be disabled and the dialog SHALL name the outstanding document
