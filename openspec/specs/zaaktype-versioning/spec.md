---
status: done
---

## Purpose

A case type and its workflow are versioned: a published version is fixed, a running case stays on the version it started on, and a coordinator can rebind one deliberately.

## Requirements

### Requirement: Workflow Template Versioning

The system SHALL support versioning of workflow templates so that changes to a zaaktype's workflow do not affect running cases. Each published version is immutable; editing creates a new draft version.

**Feature tier**: V1

#### Scenario: Publish a workflow creates a version

@e2e exclude covered in part by tests/Unit/Service/Workflow/WorkflowPublishWritesTest.php::testPublishingActivatesTheDraftAndDeprecatesThePreviousActiveVersion (phpunit): publishing writes the draft as published, active and not a draft and deprecates the previously active version; the validation of the template (status, final status, orphaned nodes) is the guard's and is tested in its own tests

- **WHEN** an administrator clicks "Publiceren" on a draft workflow template
- **THEN** the template SHALL be validated (at least one status, one final status, no orphaned nodes)
- **AND** the template `isDraft` SHALL be set to `false` and `isActive` set to `true`
- **AND** any previously active version SHALL have `isActive` set to `false`

#### Scenario: Running cases retain their workflow version

- **WHEN** zaaktype "Omgevingsvergunning" has workflow version 2 active
- **AND** there are 5 running cases using version 2
- **AND** the administrator publishes version 3
- **THEN** the 5 running cases SHALL continue using version 2's steps and transitions
- **AND** new cases SHALL use version 3

#### Scenario: Edit published workflow creates new draft

- **WHEN** an administrator clicks "Bewerken" on the active workflow (version 2)
- **THEN** the system SHALL create a new draft version (version 3) as a copy of version 2
- **AND** the administrator SHALL edit version 3 while version 2 remains active for running cases

#### Scenario: View version history

- **WHEN** an administrator opens the version history of a workflow template
- **THEN** the system SHALL display all versions with: version number, publish date, published by, status (active/archived/draft)
- **AND** the administrator SHALL be able to view (read-only) any historical version

### Requirement: Case-to-Workflow-Version Binding

The system SHALL store the workflow template version reference on each case so that the case always knows which version of the workflow governs it.

**Feature tier**: V1

#### Scenario: New case binds to active workflow version

- **WHEN** a new case of type "Omgevingsvergunning" is created
- **AND** the active workflow version is version 3
- **THEN** the case SHALL store `workflowVersion: 3` and a reference to the workflow template UUID + version
- **AND** all status transitions and steps SHALL be computed from version 3

@e2e exclude covered by tests/Unit/Listener/CaseFlowPinListenerTest.php::testANewCaseIsPinnedToTheDefinitionItResolvesTo (a new case stores workflowTemplate and workflowVersion of the definition it resolves to), tests/Unit/Service/WorkflowTemplateLoaderRegressionTest.php::testGetActiveTemplateUsesSearchObjectsWithSelfBlock (an unpinned case resolves to the case type's active template) and tests/Unit/Service/WorkflowTemplateLoaderVariantTest.php::testAPinnedCaseRunsItsOwnRouteAndNotTheDefault (a pinned case's transitions come from its own version) (phpunit); a listener and a loader with no screen of their own

#### Scenario: Case with outdated workflow version

- **WHEN** a case is bound to workflow version 2 but version 3 is now active
- **THEN** the case detail view SHALL display an informational notice: "Dit dossier gebruikt werkstroomversie 2. Huidige versie is 3."
- **AND** the case SHALL continue to follow version 2's workflow rules

### Requirement: You publish a draft after a validation check and a change note (REQ-ZV-01)

You publish a draft case type after a validation check and a change note.
The case type page SHALL offer Publish, which SHALL run the validation and
refuse with the finding list when it is not empty, and otherwise SHALL ask
for a change note, clear the draft flag and mark the active workflow
template published. A Versions tab SHALL list the type's workflow templates
with version, lifecycle status and change note.

**Feature tier**: MVP

#### Scenario: A valid draft is published
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** a draft type whose validation finds nothing
- **WHEN** you choose Publish and enter the change note Eerste versie
- **THEN** the type SHALL no longer be a draft
- **AND** the Versions tab SHALL show one row marked published with Eerste versie

#### Scenario: A draft with findings is not published
@e2e tests/e2e/case-type-authoring-extras.spec.ts

- **GIVEN** a draft type without an initial status
- **WHEN** you choose Publish
- **THEN** the page SHALL list the finding and the type SHALL stay a draft

### Requirement: A case type is versioned, and a running case stays on its version (REQ-ZV-02)

You change a published case type by making a new version of it, not by editing
it. A published case type SHALL offer New version, which SHALL create a draft
carrying the same title and the same identifier, one version number higher,
linked back through `previousVersion`, with its own copy of every status,
result, role, property, document type and decision type. The version being
succeeded SHALL NOT be written to. Publishing the new version SHALL write
`supersededBy` onto the version it replaces. A superseded version SHALL keep
its cases running and SHALL NOT be offered for new cases.

A case SHALL stay on the version it started under, and SHALL NOT be migrated to
a newer one. No property is added to the case: `caseType` already names one
specific version.

**Feature tier**: V1

#### Scenario: A new version leaves the running cases alone
@e2e exclude covered by tests/Unit/Service/CaseTypeCopyServiceTest.php::testNewVersionKeepsIdentityAndChainsBack + ::testNewVersionLeavesTheRunningVersionUntouched (phpunit)

- **GIVEN** a published case type Vergunning at version 2 with five running cases
- **WHEN** the administrator chooses New version
- **THEN** a draft version 3 SHALL exist, linked back to version 2
- **AND** version 2 SHALL be unchanged, including its statuses and its initial status
- **AND** the five cases SHALL still resolve their type, statuses and deadline through version 2

#### Scenario: Publishing a version closes the one it replaces
@e2e exclude covered by tests/Unit/Service/CaseTypePublishServiceTest.php::testPublishingClosesThePreviousVersion (phpunit)

- **GIVEN** draft version 3 linked back to published version 2
- **WHEN** the administrator publishes version 3 with a change note
- **THEN** version 2 SHALL carry `supersededBy` naming version 3
- **AND** version 2 SHALL still not be a draft, because its cases still run on it

#### Scenario: Only the current version is offered for a new case

- **GIVEN** version 2 superseded by version 3, both published and both valid today
- **WHEN** somebody starts a new case
- **THEN** only version 3 SHALL be offered
- **AND** asking for version 2 by id SHALL be refused with a sentence naming the replacement, not one about drafts or expiry

#### Scenario: A duplicate is not a version
@e2e exclude covered by tests/Unit/Service/CaseTypeCopyServiceTest.php::testCopyDeepCopiesCaseTypeAndChildren (phpunit)

- **GIVEN** a published case type
- **WHEN** the administrator chooses Duplicate
- **THEN** the copy SHALL carry a new identifier, a "Copy of" title and version 1
- **AND** it SHALL carry no `previousVersion`, because it is a second case type rather than the same one later on

### Requirement: A copied case type starts its own cases in its own status (REQ-ZV-03)

Copying or versioning a case type SHALL repoint the new type's `initialStatus`
at its own copy of that status. A new type whose initial status names a status
owned by another type files cases into a lifecycle it cannot move them out of.

**Feature tier**: V1

#### Scenario: The initial status follows the copy
@e2e exclude covered by tests/Unit/Service/CaseTypeCopyServiceTest.php::testCopyDeepCopiesCaseTypeAndChildren, tests/Unit/Service/CaseTypeCopyServiceTest.php::testAChildThatFailsToCopyDoesNotAbortTheRest and tests/Unit/Service/CaseTypeCopyServiceTest.php::testAnExpandedInitialStatusReferenceStillRepoints (phpunit)

- **GIVEN** a case type whose initial status is its own status Ontvangen
- **WHEN** it is duplicated or versioned
- **THEN** the new type's initial status SHALL be the new type's own copy of Ontvangen
- **AND** publish validation SHALL NOT ask for a status the administrator already picked

### Requirement: A coordinator may rebind a running case with a mapping and a reason (REQ-ZV-07)

REQ-ZV-02 stays the default. `#CaseDetail` SHALL offer Change type or
version to `dossiq-coordinators` only. The rebind SHALL require a target
type or version, a mapped status and a reason; SHALL ask for every
property the target requires at that status that the case lacks; SHALL
migrate the engine run through `migrate-run-between-versions`; SHALL
write `caseType`, `workflowTemplate`, `workflowVersion` and `status` with
a status record naming the reason and the old binding; and SHALL re-arm
each active term against the target's definition keeping its start date.
The case number and its files SHALL NOT change.

Before anything is written, the preview SHALL show the property impact in
three groups, computed once on the server for the dialog and every API
caller alike:

- **dropped**: every answer on the case that the target type has no
  compatible field for, with its current value;
- **ported**: every answer that carries over, naming the source field, the
  target field, the value it lands with and whether it was converted;
- **required**: every target field that is required (`isRequired`, or
  `requiredAtStatus` equal to the landing status) and has no value after
  porting, with its definition and whether the given answer is valid.

Answers are matched by field name, case-insensitively. A same-named answer
whose value does not fit the target field's type SHALL be dropped, not
converted silently. The coordinator MAY move a dropped answer onto another
target field whose type accepts the value. The rebind SHALL apply exactly
the impact the preview computes, in the single case write, and SHALL be
refused unless the request confirms the same list of dropped names the
preview showed. Dropped values SHALL be recorded on the case's journal
entry for the rebind.

#### Scenario: Refile a case under the right type
@e2e tests/e2e/case-type-rebind.spec.ts

- **GIVEN** a running Kapvergunning case that should be an Omgevingsvergunning
- **WHEN** a coordinator rebinds it, maps In behandeling to Toetsing, fills the two missing properties and gives a reason
- **THEN** the case SHALL carry the new type and status with the same number
- **AND** the History tab SHALL show the rebind with the reason and the old type

#### Scenario: The term keeps its start
@e2e exclude covered by tests/Unit/Service/TermijnRearmTest.php::testTheSuccessorKeepsTheStartAndCarriesTheExtension (phpunit)

- **GIVEN** a 56-day term started 1 June, extended once by 14 days, rebound on 20 June to an 84-day definition
- **WHEN** the terms are re-armed
- **THEN** the new instance SHALL start 1 June and end 1 June plus 98 days

#### Scenario: A handler is refused
@e2e tests/e2e/case-type-rebind.spec.ts

- **GIVEN** a handler outside `dossiq-coordinators`
- **WHEN** they call the rebind endpoint
- **THEN** the response SHALL be 403 naming the rule

#### Scenario: The engine's refusal stops the rebind
@e2e exclude covered by CaseRebindServiceTest over an engine stub that refuses the migration

- **GIVEN** the engine refuses to migrate the run
- **WHEN** the rebind is attempted
- **THEN** no field SHALL change
- **AND** the response SHALL carry the engine's reason

#### Scenario: The preview shows what is dropped, ported and required
@e2e exclude covered by tests/Unit/Service/CaseRebindServiceTest.php::testThePreviewReadsTheListShapeAndGroupsTheImpact (phpunit)

- **GIVEN** a case answering `boomsoort` = eik and `oppervlakte` = 120, rebound onto a type with `oppervlakte` as a number and `bouwjaar` required at Toetsing
- **WHEN** the coordinator picks the type and Toetsing
- **THEN** `boomsoort` SHALL be listed as dropped with the value eik
- **AND** `oppervlakte -> oppervlakte` SHALL be listed as ported with 120
- **AND** `bouwjaar` SHALL be listed as required, and confirm SHALL stay disabled until it holds a valid year

#### Scenario: A value that does not fit is dropped, not converted
@e2e exclude covered by tests/Unit/Service/Cases/CaseRebindImpactTest.php::testAValueThatDoesNotFitIsDroppedNotConverted (phpunit)

- **GIVEN** a case answering `oppervlakte` = "groot" as text, and a target whose `oppervlakte` is a number
- **WHEN** the impact is computed
- **THEN** `oppervlakte` SHALL be listed as dropped with the reason that its value does not fit

#### Scenario: A dropped answer is moved onto another field
@e2e exclude covered by tests/Unit/Service/CaseRebindServiceTest.php::testARemappedAnswerIsWrittenOntoTheChosenField (phpunit)

- **GIVEN** `boomsoort` is dropped and the target has a text field `soort`
- **WHEN** the coordinator moves `boomsoort` onto `soort`
- **THEN** the impact SHALL list `boomsoort -> soort` as ported, remapped
- **AND** the rebind SHALL write eik under `soort`

#### Scenario: An unconfirmed drop is refused
@e2e exclude covered by tests/Unit/Service/CaseRebindServiceTest.php::testAnUnconfirmedDropIsRefusedWithNothingWritten (phpunit)

- **GIVEN** the impact drops `boomsoort`
- **WHEN** the rebind is posted without confirming that drop
- **THEN** it SHALL be refused with `rebind-drop-not-confirmed`
- **AND** nothing SHALL be written

### Requirement: The case type page shows its version chain (REQ-ZV-04)

You see every version of a case type on its page. `#CaseTypeDetail` SHALL
carry a Version chain panel listing every `caseType` row with the same
`identifier`, newest version first, with version, draft or published, valid
from and valid until.

#### Scenario: Two versions are listed
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a case type with a published version 1 and a draft version 2
- **WHEN** you open the page of version 1
- **THEN** the Version chain panel SHALL list version 2 above version 1
- **AND** version 2 SHALL read as draft

### Requirement: New version and Deprecate are actions on the page (REQ-ZV-05)

You start the next version from the page. `#CaseTypeDetail` SHALL offer New
version, which calls `POST /api/case-definitions/{id}/new-version` and opens
the created draft, and Deprecate, which sets `validUntil` to today and is
offered only on a published version that has a successor.

#### Scenario: New version opens the draft
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a published case type
- **WHEN** you press New version
- **THEN** the page of the new draft SHALL open
- **AND** its `previousVersion` SHALL reference the version you came from

#### Scenario: Deprecate is refused on the only version
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a published case type without a successor
- **WHEN** you open the header actions
- **THEN** Deprecate SHALL NOT be offered

### Requirement: The index shows the current version (REQ-ZV-06)

`#CaseTypes` SHALL list one row per identifier, the version without a
successor, and SHALL offer a chip All versions that lists every version.

#### Scenario: Superseded versions are hidden by default
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a case type with versions 1 and 2, version 2 current
- **WHEN** you open the Case types index
- **THEN** only version 2 SHALL be listed
- **AND** pressing All versions SHALL list both

### Requirement: A new version carries the workflow of the version it succeeds (REQ-ZV-07)

A new version of a case type SHALL carry the workflow templates of the version
it succeeds, and its `workflowDefinition` SHALL name its own copy of the pinned
template. When there is no copy to name, `workflowDefinition` SHALL be empty
rather than name another version's template.

#### Scenario: The next version keeps the process
@e2e exclude covered by tests/Unit/Service/CaseTypeCopyServiceTest.php::testANewVersionCarriesTheWorkflowAndRepointsThePin (phpunit)

- **GIVEN** a published case type with a pinned workflow
- **WHEN** you start a new version
- **THEN** the draft SHALL carry a copy of that workflow
- **AND** its `workflowDefinition` SHALL name the copy, not the original

### Requirement: Publishing closes the version it replaces (REQ-ZV-08)

Publishing a version SHALL write `supersededBy` on the version it replaces AND
close that version's `validUntil` on the day the new version takes effect. A
`validUntil` already set SHALL NOT be moved.

#### Scenario: The replaced version stops being open ended
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeVersionWindowOpenCloseTest.php::testClosePreviousLinksAndClosesOnTheEffectiveDay (phpunit)
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a published version 1 and a draft version 2
- **WHEN** you publish version 2
- **THEN** version 1 SHALL carry `supersededBy` naming version 2
- **AND** version 1 SHALL carry a `validUntil`
- **AND** version 1 SHALL stay published, because its cases still run on it

### Requirement: A running case moves to another version only as a named act (REQ-ZV-09)

A running case SHALL stay on the version it was filed under unless somebody
moves it deliberately. `#CaseDetail` SHALL offer Move to another version, which
SHALL show, before anything is written, the status the case lands in, the
statuses and fields the target version adds and drops, and which of the dropped
fields this case has answered. The act SHALL require a reason and SHALL record
both versions, the reason and the actor on the case.

The act SHALL refuse, naming the status, when the target version carries no
status by the name the case is currently in. The act SHALL refuse a target that
is not another version of the case's own case type.

#### Scenario: The preview says where the case lands
@e2e exclude covered by tests/Unit/Service/CaseType/CaseVersionMoveTest.php::testThePreviewNamesTheLandingStatusAndTheDifferences (phpunit)
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a case running on version 1 of a case type with a published version 2
- **WHEN** you ask what moving it to version 2 would change
- **THEN** the answer SHALL name the status it lands in
- **AND** that status SHALL be version 2's own row, not version 1's

#### Scenario: A status the target version dropped refuses the move
@e2e exclude covered by tests/Unit/Service/CaseType/CaseVersionMoveTest.php::testARefusedMoveLeavesTheCaseOnItsVersion and tests/Unit/Service/CaseType/CaseVersionMoveTest.php::testAnUnmappableStatusRefusesTheMoveAndNamesIt (phpunit)
@e2e tests/e2e/case-type-version-chain.spec.ts

- **GIVEN** a case in a status the target version does not carry
- **WHEN** you move it to that version
- **THEN** the move SHALL be refused
- **AND** the refusal SHALL name that status
- **AND** the case SHALL stay on the version it was on

#### Scenario: The same act runs over a selection
@e2e exclude a bulk job over a seeded caseload is a background run, and watching it finish means polling the job; the action's rehearsal, its refusal and its commit are asserted in tests/Unit/BulkAction/CaseBulkActionsTest.php against the same service the single-case act calls

- **GIVEN** a selection of cases on one version of a case type
- **WHEN** you run the bulk move onto another version
- **THEN** the rehearsal SHALL report each case that has nowhere to land
- **AND** it SHALL name the status for each of them

### Requirement: Translatable case type and status labels read as text in the reader's language (REQ-ZV-11)

Wherever the change case type dialog, the version move dialog or the
rebind journal names a case type or a status, it SHALL resolve a
translatable value stored as a language map to one string: the reader's
language first (a regional code also accepts its base language), then
Dutch, then the first non-empty text in the map. There SHALL be one
implementation of that reading, received by the classes that need it.
Rows of a case type SHALL be told apart by that text, read the same way
for every reader, so two statuses with different names SHALL never merge
into one. The literal "Array" SHALL never be shown.

#### Scenario: Status options are separate and readable
@e2e exclude covered in part by tests/Unit/Service/CaseRebindServiceTest.php::testLanguageMapsReadAsTextInTheReadersLanguage (phpunit: the rebind preview lists each status of the target case type as its own option named in plain text from its language map, never "Array"). The test uses two statuses where the scenario has three

- GIVEN a case type whose statuses are stored as `{"nl": "Ontvangen"}`,
  `{"nl": "In behandeling"}` and `{"nl": "Afgehandeld"}`
- WHEN a coordinator previews a rebind onto that case type
- THEN the dialog offers three statuses named "Ontvangen",
  "In behandeling" and "Afgehandeld"

#### Scenario: The reader's language wins
@e2e exclude covered by tests/Unit/Service/Support/LanguageMapTextTest.php::testTheReadersLanguageWins and tests/Unit/Service/Support/LanguageMapTextTest.php::testDutchThenTheFirstText, the one reading the dialogs receive, and tests/Unit/Service/CaseRebindServiceTest.php::testLanguageMapsReadAsTextInTheReadersLanguage over the rebind dialog's options and preview (phpunit)

- GIVEN a target case type titled `{"nl": "Omgevingsvergunning", "en": "Environmental permit"}`
- WHEN a coordinator whose language is English opens the dialog
- THEN the target reads "Environmental permit"
- AND for a coordinator whose language is Dutch it reads "Omgevingsvergunning"

#### Scenario: A map without the reader's language falls back
@e2e exclude covered by tests/Unit/Service/CaseRebindServiceTest.php::testLanguageMapsReadAsTextInTheReadersLanguage (a status stored as {"de": "In Bearbeitung"} reads so for an English and a Dutch reader) and tests/Unit/Service/Support/LanguageMapTextTest.php::testDutchThenTheFirstText (phpunit)

- GIVEN a status stored as `{"de": "In Bearbeitung"}` only
- WHEN an English or Dutch reader previews the rebind
- THEN the status reads "In Bearbeitung"

#### Scenario: The resolver and the dialog read the map the same way

- GIVEN a case type whose statuses are stored as `{"nl": "Ontvangen"}` and `{"nl": "Afgehandeld"}`
- WHEN the resolver merges the statuses and the dialog lists them
- THEN there are two statuses, named "Ontvangen" and "Afgehandeld"

### Requirement: A version move reads the answers in the register's list shape (REQ-ZV-12)

The version move preview SHALL report as answered every dropped field the
case holds a non-empty value for, reading `case.properties` as the
register stores it: a list of `{propertyDefinition, name, value}` entries.
A legacy name-keyed map SHALL still be read.

#### Scenario: An answered field that the next version drops is named
@e2e exclude covered by tests/Unit/Service/CaseType/CaseVersionMoveTest.php::testThePreviewSeparatesTheAnswersAboutToBeLost (phpunit)

- GIVEN a case whose `properties` list holds `oppervlakte` with value 42
- AND the next version of its case type has no field `oppervlakte`
- WHEN the handler previews the version move
- THEN `oppervlakte` is listed among the answers about to be lost

### Requirement: A rebind re-arms the case's terms under the target case type (REQ-ZV-13)

When a case is rebound, its running terms SHALL be re-armed under the
target case type's slug. A case type uuid SHALL be turned into its slug
first, because term definitions are keyed by slug and a uuid matches none.

#### Scenario: The uuid becomes the slug
@e2e exclude covered by tests/Unit/Service/Cases/CaseRebindTermsTest.php::testTheTermsAreReArmedUnderTheTargetsSlug (phpunit)

- GIVEN a rebind onto the case type with uuid `6f1c2a0e-uuid-of-kapvergunning` and slug `kapvergunning`
- WHEN the terms are re-armed
- THEN the re-arm is asked for the definitions of `kapvergunning`

### Requirement: The New case picker declares the current-version rule (REQ-ZV-14)

The `case.caseType` property SHALL scope its picker through
`x-relation-filter` to case types that are not drafts and carry no
`supersededBy`, so the New case form offers only the current version of a
versioned case type, whatever its name.

#### Scenario: Evenementenvergunning is offered once
@e2e exclude covered by tests/Unit/Settings/CaseTypePickerOffersCurrentVersionTest.php::testEvenementenvergunningIsOfferedOnce and tests/Unit/Settings/CaseTypePickerOffersCurrentVersionTest.php::testThePickerDeclaresTheCurrentVersionRule (phpunit)

- **GIVEN** Evenementenvergunning version 1 carrying `supersededBy` naming version 2
- **WHEN** somebody opens the New case form
- **THEN** the case type picker SHALL offer version 2
- **AND** it SHALL NOT offer version 1

### Requirement: The reader's language is named without loading the catalogue

Resolving a translatable value to the reader's language SHALL NOT load the app's translation catalogue when the language factory is available; the language SHALL be the one Nextcloud's language factory finds for dossiq.

#### Scenario: An English reader's case type title
@e2e exclude covered by tests/Unit/Service/Support/TranslatedTextReaderLanguageTest.php::testTheLanguageFactoryNamesTheLanguageAndTheTranslatorIsNotAsked (phpunit)
- **GIVEN** a case type titled `{"nl": "Kapvergunning", "en": "Felling permit"}` and a reader whose language is English
- **WHEN** the menu entry reads its title
- **THEN** it SHALL read "Felling permit"
- **AND** the translator's language code SHALL NOT be asked


### Requirement: A duplicate is a new draft case type with the original's parts and none of its links (REQ-ZV-15)

`POST /api/case-definitions/{id}/copy` (admin only) SHALL make a second case type from an existing one, leaving the source untouched. The copy SHALL be a draft with a new id and identifier, version 1 with no previous or next version, and SHALL carry its own copies of the source's status types, result types, role types, property definitions, document types and decision types, each pointing at the copy. It SHALL NOT carry the source's publication setting and text, its workflow definition or workflow templates, its related and sub case types, or the package that shipped it. A child that fails to copy SHALL NOT stop the others. A source that does not resolve SHALL be answered with 404 and nothing created. Duplicating differs from a new version (REQ-ZV-02): a version keeps the identifier and the workflow, a duplicate starts its own chain.

**Feature tier**: V1

#### Scenario: A duplicate carries the parts and starts its own chain
@e2e exclude covered by tests/Unit/Service/CaseTypeCopyServiceTest.php::testCopyDeepCopiesCaseTypeAndChildren and tests/Unit/Service/CaseTypeCopyServiceTest.php::testADuplicateStillCarriesNoWorkflow (phpunit)

- **GIVEN** a published case type at version 3 with three status types, two property definitions, a workflow definition and a related case type
- **WHEN** an administrator duplicates it
- **THEN** a new case type SHALL exist as a draft at version 1 with a new identifier
- **AND** it SHALL have its own three status types and two property definitions
- **AND** its workflow definition, related case types and sub case types SHALL be empty
- **AND** the source case type and its children SHALL be unchanged
- @unit tests/Unit/Service/CaseTypeCopyServiceTest.php

#### Scenario: Duplicating a case type that does not exist
@e2e exclude covered by tests/Unit/Controller/CaseDefinitionControllerTest.php::testCopyReturns404WhenSourceMissing and tests/Unit/Service/CaseTypeCopyServiceTest.php::testCopyReturnsNullWhenSourceMissing (phpunit)

- **GIVEN** no case type with the id `does-not-exist`
- **WHEN** an administrator duplicates `does-not-exist`
- **THEN** the answer SHALL be 404 and no object SHALL be created
- @unit tests/Unit/Service/CaseTypeCopyServiceTest.php
