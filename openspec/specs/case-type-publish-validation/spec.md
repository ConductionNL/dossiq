---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# case-type-publish-validation Specification

## Purpose
Enforces case-type publish and deletion prerequisites on the backend so the API cannot bypass frontend-only checks. Publishing a case type is blocked (HTTP 422) unless it has at least one status type, a final status type, and a validFrom date, with all validation errors returned together; deleting a case type with active cases is blocked (HTTP 409), and deletion of a type with only closed cases requires confirmation. The publish and deletion guards are pinned by unit tests covering both happy and error paths.

## Requirements

### Requirement: Backend MUST enforce publish prerequisites
The system MUST enforce publish prerequisites on the backend. Frontend-only
validation is insufficient as the API can bypass it. Server-side enforcement
prevents incomplete case types from reaching production.

#### Scenario: Publish blocked — no status types
@e2e exclude covered in part by tests/Unit/Service/CaseTypePublishServiceTest.php::testATypeWithNoStatusesIsRefused (the admin publish refuses a type with no status, with the line "Give the case type at least one status."); the ZGW publish route allows a type without status types (tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidatePublishAllowsNoStatusTypes, decision Q-dossiq-L11-6), so the 422 and its quoted error text are not asserted anywhere (phpunit)
- GIVEN a draft case type "Testtype" with no linked status types
- WHEN the API receives a PATCH/PUT setting `isDraft = false`
- THEN the server MUST return HTTP 422 with:
  `{ "errors": ["At least one status type must be defined before publishing"] }`
- AND the case type MUST remain in draft state
- AND the case type page MUST show the refusal in the reader's language, as the board `DqCaseTypeStatuses` draws it: "Publiceren geweigerd, versie 5 blijft concept. Minstens één status is nodig voor het publiceren."

#### Scenario: Publish blocked — no final status type
@e2e exclude covered by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidatePublishFailsWithNoFinalStatus (phpunit)
- GIVEN a draft case type with 2 linked status types, neither has `isFinal = true`
- WHEN the API attempts to publish
- THEN the server MUST return HTTP 422 with:
  `{ "errors": ["At least one status type must be marked as final"] }`
- AND the case type page MUST show the refusal in the reader's language, starting "Publiceren geweigerd", each missing condition on its own line

#### Scenario: Publish blocked — validFrom not set
@e2e exclude covered by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidatePublishFailsWithMissingValidFrom (phpunit)
- GIVEN a draft case type with valid status types but `validFrom` is null/empty
- WHEN the API attempts to publish
- THEN the server MUST return HTTP 422 with:
  `{ "errors": ["'Valid from' date must be set before publishing"] }`

#### Scenario: Publish succeeds with all prerequisites met
@e2e exclude covered by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidatePublishSucceedsWithAllPrerequisites (phpunit)
- GIVEN a draft case type with 3 status types (one `isFinal = true`),
  `validFrom = "2026-01-01"`, and all required fields filled
- WHEN the API sets `isDraft = false`
- THEN the server MUST return HTTP 200 with the updated case type
- AND `isDraft` MUST be `false` in the response

#### Scenario: Multiple validation errors returned together
@e2e exclude covered by tests/Unit/Service/ZgwBusinessRulesServicePublishEndpointTest.php::testAnIncompleteDraftZaaktypeIsRefused (phpunit)
- GIVEN a draft case type with no status types and no `validFrom`
- WHEN the API attempts to publish
- THEN the server MUST return HTTP 422 with BOTH errors in the `errors` array
- AND the admin UI MUST be able to display all errors simultaneously

### Requirement: Backend MUST block deletion of case types with active cases
The system MUST prevent deletion of a case type that has active (non-final) cases.
This protects live cases from losing their type reference.

#### Scenario: Deletion blocked — active cases exist
@e2e exclude covered by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidateDeletionBlockedWhenActiveCasesExist (phpunit)
- GIVEN a case type "Omgevingsvergunning" with 7 active cases (non-final status)
- WHEN the admin attempts to delete the case type (via UI or API)
- THEN the server MUST return HTTP 409 with:
  `{ "message": "Cannot delete case type 'Omgevingsvergunning': 7 active cases are using this type. Close or reassign all cases first." }`
- AND the case type MUST remain in OpenRegister

#### Scenario: Deletion warned — only closed cases exist
@e2e exclude covered by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidateDeletionRequiresConfirmationWhenOnlyClosedCases (phpunit)
- GIVEN a case type "Testtype" with 0 active cases and 3 closed cases
- WHEN the admin attempts to delete
- THEN the system MUST require a confirmation (`requiresConfirmation: true`)
  naming the 3 closed-case references
- AND if confirmed (`?confirm=true`), the deletion MUST proceed

#### Scenario: Deletion succeeds — no cases
@e2e exclude covered in part by tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidateDeletionAllowedWhenNoCasesExist (the guard neither blocks nor asks for confirmation); the delete itself runs in OpenRegister and is not asserted here (phpunit)
- GIVEN a case type "Ongebruikt Type" with no associated cases
- WHEN the admin deletes it and confirms
- THEN the case type MUST be deleted from OpenRegister

### Requirement: Backend validation MUST be unit-tested
The system SHALL pin the publish and deletion guard behaviour with unit tests
covering both happy and error paths.

#### Scenario: Unit tests cover publish and deletion paths
@e2e exclude a property of the test suite, not of a screen; tests/Unit/Service/ZgwZtcRulesServiceTest.php holds the publish tests testValidatePublishFailsWithNoFinalStatus, testValidatePublishFailsWithMissingValidFrom, testValidatePublishSucceedsWithAllPrerequisites and testValidatePublishReportsEveryUnmetPrecondition, and the deletion tests testValidateDeletionBlockedWhenActiveCasesExist and testValidateDeletionAllowedWhenNoCasesExist (phpunit)
- GIVEN the `ZgwZtcRulesServiceTest` suite
- WHEN `composer test` runs
- THEN it MUST include ≥4 `validatePublish()` tests (no status types, no final
  status, missing validFrom, all-prerequisites-met)
- AND ≥2 `validateDeletion()` tests (blocked-when-active, allowed-when-none)
- AND all tests MUST pass under `composer check:strict`

### Requirement: Publishing MUST refuse a move nothing can fire

The system MUST refuse to publish a case type whose active workflow
template holds a move that no reader can ever offer, and the refusal MUST
name that move.

A move cannot be offered when its `fromStatus` is empty, is the `*`
wildcard, or names a status this case type does not declare. Both readers
of a transition compare `fromStatus` to the status the case is in with a
strict equality, so all three spellings are moves that are authored,
stored and never offered.

A move whose `toStatus` names a status this case type does not declare
MUST be refused the same way.

#### Scenario: a wildcard move is refused by name
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testAWildcardMoveIsNamedAsUnfireable (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type whose template holds a move with `fromStatus` `*`
- **WHEN** an administrator publishes it
- **THEN** publication SHALL be refused
- **AND** the finding SHALL name that move
- **AND** the case type SHALL stay a draft

#### Scenario: a move from a status of another case type is refused by name
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testAMoveFromAForeignStatusIsNamed (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type whose template holds a move starting from a status it does not declare
- **WHEN** an administrator publishes it
- **THEN** the finding SHALL name that move
- **AND** SHALL say it starts from a status this case type does not have

#### Scenario: a sound lifecycle publishes
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testASoundLifecycleProducesNoFinding (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type whose moves run from its initial status to a final one
- **WHEN** an administrator publishes it
- **THEN** publication SHALL succeed
- **AND** no reachability finding SHALL be raised

### Requirement: Publishing MUST refuse a status nothing leads to

The system MUST refuse to publish a case type declaring a status that no
sound move leads to, and the refusal MUST name that status.

The status a new case starts in is exempt, because that is where a case
begins rather than somewhere it must be led to.

A status unreachable only because a move already reported under the
previous requirement is broken MUST NOT be reported a second time. One
root cause produces one finding.

#### Scenario: an orphaned status is refused by name
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testAnOrphanStatusIsNamed (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type declaring three statuses and one move that skips the middle one
- **WHEN** an administrator publishes it
- **THEN** publication SHALL be refused
- **AND** the finding SHALL name the status nothing leads to

#### Scenario: one broken move produces one finding
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testABrokenMoveIsNotAlsoReportedAsAnOrphan (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type whose only way into a status is a move nothing can fire
- **WHEN** an administrator publishes it
- **THEN** exactly one finding SHALL be raised
- **AND** it SHALL name the move, not the status

### Requirement: Publishing MUST refuse a lifecycle with no way to close

The system MUST refuse to publish a case type when no sequence of moves
leads from the status a new case starts in to a status that closes a case.
The refusal MUST name the status a new case starts in.

#### Scenario: a lifecycle that can never close is refused
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type whose moves loop between two open statuses
- **AND** a final status no move leads to
- **WHEN** an administrator publishes it
- **THEN** publication SHALL be refused
- **AND** a finding SHALL say a case of this type could never be finished

### Requirement: A case type with no moves MUST publish unchanged

The system MUST raise no reachability finding for a case type whose active
workflow template is absent or holds no moves. Those case types drive
their lifecycle from statuses alone and are the majority.

#### Scenario: a case type with no workflow template still publishes
@e2e exclude covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php::testACaseTypeWithNoMovesIsNotRefused (phpunit)
@e2e tests/e2e/publishing-refuses-an-unreachable-lifecycle.spec.ts

- **GIVEN** a draft case type with statuses and no workflow template
- **WHEN** an administrator publishes it
- **THEN** publication SHALL succeed

### Requirement: The reachability walk SHALL be unit-tested

The system SHALL pin the walk with unit tests pairing every refusal with
an acceptance, so a guard that refused every case type could not pass.

#### Scenario: unit tests cover every refusal and its control
@e2e exclude a statement about the unit suite, not a page; covered by tests/Unit/Service/CaseType/CaseTypeReachabilityTest.php, whose tests name the wildcard move, the empty and the foreign fromStatus, the foreign toStatus, the orphaned status, the de-duplication (testABrokenMoveIsNotAlsoReportedAsAnOrphan), the lifecycle that cannot close, the case type with no moves and the sound lifecycle (phpunit)

- **GIVEN** the `CaseTypeReachabilityTest` suite
- **WHEN** `composer test` runs
- **THEN** it SHALL cover the wildcard move, the empty `fromStatus`, the
  foreign `fromStatus`, the foreign `toStatus`, the orphaned status, the
  de-duplication, the lifecycle that cannot close, the case type with no
  moves, and a sound lifecycle that produces nothing

### Requirement: Publishing MUST refuse a case type with an empty required field (REQ-CTPV-REQ-1)

A case type MUST NOT be published while its title, purpose, trigger, subject,
processing deadline, origin, confidentiality or responsible unit is empty. Each
empty field MUST be its own finding, and a translatable field counts as filled
when any language holds text. A draft MAY be saved with these fields empty.

#### Scenario: a draft without a responsible unit
@e2e exclude covered by tests/Unit/Service/CaseTypePublishServiceTest.php::testAnEmptyRequiredFieldStopsThePublish (phpunit)
- GIVEN a draft case type with every other required field filled
- WHEN an administrator publishes it
- THEN publication is refused with the finding "Give the case type a responsible unit."
- AND nothing is written

#### Scenario: a purpose in English only
@e2e exclude covered by tests/Unit/Service/CaseTypePublishServiceTest.php::testATranslatableFieldIsReadAcrossLanguages (phpunit)
- GIVEN a draft whose purpose holds text in English and none in Dutch
- WHEN an administrator publishes it
- THEN the purpose produces no finding
