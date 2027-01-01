# semantic-case-intake Specification

**Status:** done
**Scope:** dossiq (consume-side of the `ns#Case` handoff)
**Depends on:** hydra change `semantic-object-handoff` (ADR-051) — `x-openregister-handoff` dialect; OpenRegister `SemanticTypeResolver` + Handoff engine (MERGED on origin/development); ADR-048 semantic references; ADR-031 notification dialect
**Backs:** README "Pipelinq Bridge" feature claim
**OpenSpec changes**: [semantic-case-intake](../../changes/archive/2026-07-06-semantic-case-intake/) _(archived 2026-07-06)_

## Purpose

Dossiq provides the semantic kind `https://openregister.app/ns#Case`: pipelinq requests handed
off to that kind are created as dossiq cases with faithful field mapping and navigable
provenance, surfaced in the intake Werkvoorraad, and announced via declarative notifications.

## Requirements

### Requirement: The zaak schema MUST implement the canonical Case kind

Dossiq's `case` schema SHALL declare `implements: ["https://openregister.app/ns#Case"]` so
OpenRegister's `SemanticTypeResolver` resolves dossiq as a `ns#Case` provider. Discovery SHALL
degrade gracefully per ADR-048: when dossiq is not installed, the handoff resolves to no provider
and pipelinq keeps functioning standalone.

#### Scenario: Resolver discovers dossiq as Case provider
@e2e exclude partly covered by tests/Unit/Settings/SemanticCaseIntakeTest.php::testCaseImplementsTheSemanticKind (phpunit: the case schema declares `implements` ns#Case). Resolving providers is OpenRegister's SemanticTypeResolver, tested in openregister.


- **GIVEN** dossiq is installed and its register configuration is imported
- **WHEN** OpenRegister resolves providers for `https://openregister.app/ns#Case`
- **THEN** dossiq's case schema MUST be returned as a provider

#### Scenario: Absent provider degrades gracefully
@e2e exclude the resolution without a provider is OpenRegister's SemanticTypeResolver (ADR-048) and runs where dossiq is not installed, so no dossiq test can assert it; it is tested in openregister.


- **GIVEN** dossiq is not installed
- **WHEN** pipelinq initiates a handoff to `ns#Case`
- **THEN** resolution MUST report no provider without error cascade in pipelinq (ADR-048 semantics)

### Requirement: Handoff-created cases MUST map the contract faithfully

A case created via the `x-openregister-handoff` dialect SHALL bind the REAL OpenRegister ns#Case
contract (per `HandoffKindContracts`: mandatory `title`, `summary`, `channel`, `source`; optional
`requester`, `priority`) through the case schema's `handoffContract` block: contract `title` →
`title`, `summary` → `description`, `channel` → `intakeChannel`, `priority` → `priority`,
`requester` → the ADR-048 `requester` semantic reference on the case (single write path shared with
the initiator display fields from `brp-kvk-register-sets`), and the mandatory `source` provenance
field → the `handoffSource` semantic reference back to the originating request. (DC02 correction:
the landed contract names the provenance field `source` and makes it mandatory; the 2026-07-05
brief's `provenance` is that `source` field.) Dossiq SHALL NOT expose an app-local creation
endpoint for the handoff (creation flows through OpenRegister).

#### Scenario: Pipelinq request becomes a dossiq case
@e2e exclude partly covered by tests/Unit/Settings/SemanticCaseIntakeTest.php::testHandoffBindingIsCompleteAndValid (phpunit: every mandatory contract field is bound to an existing case property) and ::testRequesterAndProvenanceAreSemanticReferences (phpunit: requester and handoffSource are semantic references). The handoff that creates the case is OpenRegister's handoff engine and needs pipelinq.


- **GIVEN** a pipelinq request with title, summary, requester, channel, and priority
- **WHEN** it is handed off to `ns#Case` and dossiq is the resolved provider
- **THEN** a dossiq case MUST exist with the mapped title, description, intakeChannel, and priority
- **AND** the case's requester MUST be a semantic reference resolving to the original requester object
- **AND** the case MUST carry a provenance reference to the source pipelinq request

#### Scenario: Provenance is navigable both ways
@e2e exclude partly covered by tests/Unit/Settings/SemanticCaseIntakeTest.php::testRequesterAndProvenanceAreSemanticReferences (phpunit: handoffSource is a semantic reference to the source). Following it needs OpenRegister and pipelinq on a running stack.


- **GIVEN** a handoff-created case
- **WHEN** a user follows the case's provenance reference
- **THEN** it MUST resolve to the originating pipelinq request (when pipelinq is installed)
- **AND** the relation MUST be UUID-based per OR relation rules

### Requirement: Handoff intake MUST be visible with provenance in the Werkvoorraad

Handoff-created cases SHALL appear in the intake Werkvoorraad (`src/views/Werkvoorraad.vue`) like
any new case, and their intake card / case detail SHALL show provenance: origin app, link to the
source request, and handoff timestamp. Notification of the new intake SHALL be declared via the
`x-openregister-notifications` dialect on the case schema (ADR-031); dossiq SHALL NOT dispatch
imperative object notifications for it.

#### Scenario: Behandelaar sees the handoff case with origin
@e2e exclude not built: no file under src/ reads `handoffSource`, and `src/views/Werkvoorraad.vue` named by the requirement no longer exists, so origin and handoff timestamp are not shown on an intake card or case detail. The requirement needs a decision on where provenance appears before a test can assert it.

- **GIVEN** a case was just created via handoff
- **WHEN** a behandelaar opens the Werkvoorraad
- **THEN** the case MUST be listed in intake
- **AND** its provenance (origin "pipelinq", source link, handoff timestamp) MUST be visible on the intake card or case detail

#### Scenario: Intake notification is declarative

@e2e exclude The notification fires from OpenRegister's AnnotationNotificationDispatcher reading the schema's x-openregister-notifications rule (created + notIn filter on handoffSource); PHPUnit proves the declaration is present and that lib/ contains no imperative handoff-intake dispatch. No dossiq UI to drive.

- **WHEN** a handoff-created case lands
- **THEN** the notification MUST originate from the schema's `x-openregister-notifications` declaration
- **AND** no dossiq PHP code MUST imperatively dispatch the intake notification

### Requirement: A case type declares what must be answered before a case exists (REQ-TRIAGE-01)

A case type SHALL declare which fields must be answered before a case can
be created, separately from the fields required before a case is
complete. The communication channel and the confidentiality SHALL be on
the first list by default for a new case type. Creating a case without a
field on that list SHALL be refused with a 4xx carrying `{message, error}`
naming the field.

#### Scenario: a case cannot be created without its channel
@e2e tests/e2e/intake-triage-and-refusal.spec.ts

- **GIVEN** a case type with the default declaration
- **WHEN** a handler creates a case with no communication channel
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the channel

#### Scenario: the confidentiality is asked for at creation
@e2e tests/e2e/intake-triage-and-refusal.spec.ts

- **GIVEN** the create-case form for that case type
- **WHEN** a handler opens it
- **THEN** the confidentiality SHALL be asked for

#### Scenario: an internal case type may ask for neither
@e2e exclude covered by tests/Unit/Service/IntakeRequirementsTest.php::testAnInternalCaseTypeCreatesWithoutEitherField (phpunit)

- **GIVEN** a case type declaring neither field required before creation
- **WHEN** a handler creates a case without them
- **THEN** it SHALL be created

#### Scenario: required before complete is not required before creation
@e2e exclude covered by tests/Unit/Service/IntakeRequirementsTest.php::testAFieldRequiredBeforeCompletionDoesNotRefuseTheCreation (phpunit)

- **GIVEN** a case type requiring the applicant's address before completion
- **WHEN** a handler creates a case without it
- **THEN** the case SHALL be created and read incomplete

### Requirement: A classification that is an access rule is required before the case exists (REQ-TRIAGE-02)

A case type SHALL be able to declare a classification, a sensitivity, an
action facet and an insight level, and SHALL be able to mark the
classification as an access rule. Where it is an access rule, a case SHALL
NOT be created without it. Where the classification scheme cannot be
resolved, creation SHALL be refused rather than an unreachable case being
created.

#### Scenario: an unclassified case is not created
@e2e tests/e2e/intake-triage-and-refusal.spec.ts

- **GIVEN** a case type whose classification is an access rule
- **WHEN** a handler creates a case without choosing one
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the classification

#### Scenario: the classification decides who can reach the case
@e2e tests/e2e/intake-triage-and-refusal.spec.ts

- **GIVEN** a case created with a restricted classification
- **WHEN** a handler outside that classification searches for it
- **THEN** it SHALL NOT be found

#### Scenario: an unresolvable scheme fails closed
@e2e exclude covered by tests/Unit/Service/CaseClassificationTest.php::testAnUnresolvableSchemeRefusesAndNamesTheScheme (phpunit)

- **GIVEN** a case type naming a classification scheme that does not resolve
- **WHEN** a case is created
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the scheme

#### Scenario: the four facets are recorded when declared
@e2e tests/e2e/intake-triage-and-refusal.spec.ts

- **GIVEN** a case type declaring all four facets
- **WHEN** a case is created with them
- **THEN** the case SHALL carry the classification, the sensitivity, the action facet and the insight level

### Requirement: A case answers how complete its application is

A case type MAY declare the items an application must hold (`intakeRequirements.completenessItems`). The system
SHALL answer, for a reader who may read the case, each item as present or missing with its evidence, the counts and
a verdict `complete` or `incomplete`. A document the reader may not read SHALL count as present without its name. A
case type without a list SHALL answer an empty list.

#### Scenario: Two of five present
@e2e exclude covered by tests/Unit/Service/Intake/CaseCompletenessTest.php::testTwoOfFivePresentReadsIncomplete (phpunit)

- **GIVEN** the Woo request case type with five items and a case holding `verzoek-2026-0110.pdf` and the requester's
  e-mail address
- **WHEN** a handler reads `/api/cases/{caseId}/completeness`
- **THEN** the answer lists five items, two present, with `verzoek-2026-0110.pdf` as the first item's evidence
- **AND** `present` is 2, `missing` is 3 and `verdict` is `incomplete`

#### Scenario: A reader who may not read the case
@e2e exclude covered by tests/Unit/Controller/CaseCompletenessControllerTest.php::testACallerWhoMayNotReadTheCaseIsRefusedBeforeAnyRead (phpunit)

- **WHEN** a signed-in user without read access on the case asks for its completeness
- **THEN** the answer is 403 and nothing about the case is read

#### Scenario: No list
@e2e exclude covered by tests/Unit/Controller/CaseCompletenessControllerTest.php::testACaseTypeWithoutAListAnswersEmpty (phpunit)

- **GIVEN** a case type without `completenessItems`
- **THEN** the answer is `{ items: [] }` and the card stays hidden
