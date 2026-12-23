---
status: done
---

# related-case-linking Specification

## Purpose

Typed peer relations between cases (RGBZ/ZRC `relevanteAndereZaken`): link a bezwaar to the
originating besluit-zaak (`onderwerp`), a WOO request to its bronzaken, a toezicht case to the
vergunning it follows (`vervolg`), an advies-deelproces contributing to a hoofdbehandeling
(`bijdrage`). Relations are stored on the existing `case.relatedCases` field as
`{caseId, aardRelatie, toelichting?}`, written symmetrically by `CaseRelationService`,
guarded against self/duplicate/hierarchy-overlap with OR-RBAC read access to both cases,
rendered on the case detail with RBAC-safe masking, and mapped bidirectionally to the ZRC
Zaak `relevanteAndereZaken` field. Hierarchy (hoofdzaak/deelzaak) stays `deelzaak-support`'s
concern and is explicitly not duplicated as a peer relation.

**Status note (2026-06-13):** Implemented. Backend (`CaseRelationService`, `CaseRelationController`,
ZRC mapping in `ZrcController`) + UI (the generic `case-related` panel on CaseDetail; the bespoke
`RelatedCasesSection` sidebar tab and `AddCaseRelationModal` were retired on 2026-09-03) +
i18n shipped. Covered by PHPUnit (service guards + two-sided invariants + controller status mapping),
vitest (presentation helpers), a Newman collection (`relevante-andere-zaken`, ZGW outbound/inbound/reject),
and Playwright spec-coverage for the UI. The `relatedCases` field is a JSON-encoded **string** (not an
array column), so the service stringifies/parses it and the ZGW `relevanteAndereZaken` array is
synthesised in `ZrcController` rather than via the declarative mapping config.

## Requirements

### Requirement: Case peer relations MUST be typed per RGBZ

The system SHALL store peer relations in the existing `case.relatedCases` array as `{caseId, aardRelatie, toelichting}` entries, where `aardRelatie` is one of the shipped relation types `vervolg`, `subject`, `bijdrage`, `samenhang` and `waitsOn` (`subject` is ZRC's `onderwerp`), and `toelichting` is an optional free-text clarification.

@e2e exclude Backend storage/typing contract — proven by CaseRelationService PHPUnit (typed entries, enum constraint) and the controller validation tests; no dedicated UI surface beyond the add-relation flow covered under the render requirement.

#### Scenario: Link a bezwaar to the original besluit-zaak

- **GIVEN** a bezwaar case and the case containing the contested besluit
- **WHEN** the handler links the besluit-zaak to the bezwaar with `aardRelatie = onderwerp` and a toelichting
- **THEN** the bezwaar's `relatedCases` MUST contain `{caseId: <besluit-zaak>, aardRelatie: onderwerp, toelichting}`

#### Scenario: Relation type is mandatory and constrained
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testInvalidAardRelatieRejected and tests/Unit/Service/CaseRelationServiceTest.php::testAMissingAardRelatieIsRejected (phpunit)

- **WHEN** a relation is submitted without an `aardRelatie`, or with a value outside the shipped relation types `vervolg`/`subject`/`bijdrage`/`samenhang`/`waitsOn`
- **THEN** the request MUST be rejected with the reason `invalid_aard_relatie`

### Requirement: Peer relations MUST be bidirectionally consistent

Adding a relation SHALL make it visible from both cases; removing it from either side SHALL remove it from both; deleting a case SHALL remove its entries from all counterpart cases, leaving no dangling references.

@e2e exclude Backend two-sided invariant — proven by CaseRelationService PHPUnit (testAddRelationIsTwoSided, testRemovalIsTwoSided, testCleanupForDeletedCaseRemovesCounterparts) and the Newman symmetric-inverse case; storage-level guarantee with no separate UI proof.

#### Scenario: Relation visible from both sides

- **GIVEN** the bezwaar→besluit-zaak relation above
- **WHEN** a user opens the besluit-zaak's detail
- **THEN** its related-cases section MUST show the bezwaar with the inverse presentation of the same relation type

#### Scenario: Removal is two-sided
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testRemovalIsTwoSided (phpunit)

- **WHEN** the handler removes the relation from the besluit-zaak's side
- **THEN** the entry MUST disappear from the `relatedCases` of both cases

#### Scenario: Case deletion cleans up counterpart entries
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testCleanupForDeletedCaseRemovesCounterparts (phpunit)

- **GIVEN** a case linked as `bijdrage` to three other cases
- **WHEN** that case is deleted
- **THEN** the corresponding entries MUST be removed from all three counterpart cases' `relatedCases`

### Requirement: Relation creation MUST be guarded

The system SHALL reject self-relations, duplicate `{caseId, aardRelatie}` pairs, and peer relations that duplicate an existing direct hoofdzaak/deelzaak hierarchy link, and SHALL require the linking user to have read access to both cases under OpenRegister RBAC.


#### Scenario: Self-relation rejected
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testSelfRelationRejected (phpunit)

- **WHEN** a user attempts to relate a case to itself
- **THEN** the request MUST be rejected with a validation error

#### Scenario: Duplicate relation rejected
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testDuplicatePairRejectedDifferentTypeAccepted (phpunit)

- **GIVEN** an existing `{caseId: X, aardRelatie: vervolg}` relation on a case
- **WHEN** the same pair is submitted again
- **THEN** the request MUST be rejected
- **AND** a relation to the same case X with a *different* `aardRelatie` MUST be accepted

#### Scenario: Hierarchy is not mirrored as a peer relation
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testHierarchyOverlapRejected (phpunit)

- **GIVEN** case A is the parent (hoofdzaak) of case B per deelzaak-support
- **WHEN** a user attempts to peer-link A and B
- **THEN** the request MUST be rejected with an error referencing the existing hierarchy link

#### Scenario: Linking requires read access to both cases
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testAccessDeniedWhenTargetUnreadable (phpunit)

- **GIVEN** a user who can read case A but not case B under OR RBAC
- **WHEN** they attempt to link A to B
- **THEN** the request MUST be denied

### Requirement: Related cases MUST be rendered on the case detail

The case detail SHALL list each peer relation on its "Related cases" panel, with the target's title and status and navigation to it.

AMENDED 2026-09-03. This requirement used to name a bespoke "Gerelateerde zaken"
section and require RBAC-safe masking and an in-page add-relation flow. The
case-detail rewrite replaced that surface with the generic `case-related` widget,
and the bespoke one was left orphaned rather than removed: measured on the
deployed build, the `Related cases` tab renders `widgetId: case-related`, while
`RelatedCasesSection.vue` was still registered in `src/registry.js` and reachable
from nothing. Its "Link case" control and `AddCaseRelationModal` went with it, so
the add-relation flow had no entry point in the running app.

Rather than restore a surface the rewrite deliberately replaced, that decision is
now recorded: the generic widget IS the related-cases surface, and both orphaned
components are deleted. What this costs is stated plainly rather than left
implied. Two guarantees are RETIRED at the UI level, and neither is replaced:

1. **Linking a related case from the UI.** The relation is still created through
   `CaseRelationController`, which keeps its guards, its two-sided invariant and
   its PHPUnit coverage, and the ZGW `relevanteAndereZaken` mapping is unchanged.
   What is gone is the in-app affordance to make one.
2. **RBAC-safe masking of an unreadable target.** The masking branch lived in
   `RelatedCasesSection.hydrate()`. The generic widget does its own rendering, so
   whether an unreadable target is masked there is a property of that widget and
   is not asserted here.

Reinstating either means giving the generic widget a link control and a masking
rule, not resurrecting the deleted component.

#### Scenario: Section lists relations with navigation

- **GIVEN** a case with a readable related case
- **WHEN** a handler opens the case detail and selects the Related cases panel
- **THEN** the panel MUST list the relation with the target's title and status

@e2e exclude NOT MET BY THE RUNNING APP, measured 2026-09-11. A relation made through `POST /api/cases/{id}/relations` is stored as `relatedCases: [{caseId, aardRelatie}]`, and that is where it stops: the case's `@self.relations` names caseType, deadline, startDate and identifier only, and `/uses` does not return the target. The generic `case-related` widget lists what OpenRegister resolves through `/uses` and `/used`, so the Related tab showed the case TYPE and never the related case. Listing the relation needs the widget to read `relatedCases`, or OpenRegister to extract it; until one of the two lands there is nothing a browser can assert here. The add-relation flow and the masking branch were retired with the bespoke component and are not coming back as scenarios.

### Requirement: A case can wait on another case (REQ-RCL-10)

`CaseRelationService` SHALL accept the relation type `waitsOn` and write
its inverse `blocks` on the other case. The Related tab SHALL show both
directions.

#### Scenario: Link a vergunning to the bezwaar it waits on
@e2e tests/e2e/dependent-term.spec.ts

- **GIVEN** a vergunning case and a bezwaar case
- **WHEN** you relate the vergunning to the bezwaar as waits on
- **THEN** the vergunning's Related tab SHALL show the bezwaar under Waits on
- **AND** the bezwaar's Related tab SHALL show the vergunning under Blocks

### Requirement: A moved term is offered to its dependents (REQ-RCL-11)

When a `deadlineEvent` of kind `verleng` or `pauze` is recorded on a case,
each case that waits on it SHALL receive an engine task for its handler
naming the source case and the days moved, with one action that extends the
dependent's active term by those days with the reason "follows <source>"
through `DeadlineExtensionService`. No term SHALL move without that action.

#### Scenario: The handler is offered the extension
@e2e tests/e2e/dependent-term.spec.ts

- **GIVEN** the vergunning waits on the bezwaar
- **WHEN** the bezwaar's term is extended by 14 days
- **THEN** the vergunning's handler SHALL have a task naming the bezwaar and 14 days
- **AND** the vergunning's term SHALL be unchanged

#### Scenario: Accepting extends with the reason
@e2e tests/e2e/dependent-term.spec.ts

- **GIVEN** that task
- **WHEN** the handler accepts it
- **THEN** the vergunning's `endDateCurrent` SHALL move by 14 days
- **AND** the `deadlineEvent` SHALL carry the reason "follows" and the bezwaar's id

#### Scenario: The ceiling still applies
@e2e exclude covered by DependentTermListenerTest over the extension service stub, refused branch

- **GIVEN** a dependent term at its extension ceiling
- **WHEN** the handler accepts
- **THEN** the extension SHALL be refused with the same status a manual one gets

### Requirement: A case link says what it is called from each side (REQ-RCL-12)

A typed peer relation SHALL be stored once, on the case that declares it, in
the property whose declared relation type names both halves of the pair. The
far side SHALL be read back rather than written, and each side SHALL read the
relation under the half of the pair that belongs to that side. The same type
declared from both cases SHALL be refused.

#### Scenario: the followed case reads its RGBZ type

- **GIVEN** case A related to case B as a vervolg
- **WHEN** B's Related cases tab is opened
- **THEN** A SHALL appear with "Relatie: vervolg (RGBZ)", under the group of the half of the pair that belongs to B

#### Scenario: the same type from both sides is refused

- **GIVEN** case A related to case B as a vervolg
- **WHEN** B is related to A as a vervolg
- **THEN** the request SHALL be refused as a duplicate
- @e2e exclude {dossiq ships no add-relation surface: the Related cases tab is the library's read-only widget, so the guard has no browser path; asserted in tests/Unit/Service/CaseRelationServiceTest.php::testTheSameTypeDeclaredFromBothSidesIsRefused}

#### Scenario: deleting a case clears the links declared towards it
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testCleanupForDeletedCaseRemovesCounterparts (phpunit)

- **GIVEN** three cases each declaring a bijdrage towards case X
- **WHEN** X is deleted
- **THEN** none of the three SHALL still link to X

#### Scenario: a link written straight onto the field still reads from both ends

- **GIVEN** a relation written directly onto `relatedCases` by the ZGW inbound mapping
- **WHEN** the case is normalised
- **THEN** the link SHALL be readable from the case it names, under the inverse label
- @e2e exclude {the ZGW inbound mapping has no browser path; asserted in tests/Unit/Service/CaseRelationServiceTest.php::testNormalisePromotesDirectWritesIntoTypedLinks}

### Requirement: A sub-case is derived from its parent (REQ-RCL-13)

Creating a sub-case SHALL apply the inheritance `case.parentCase` declares,
filling only the roles the parent actually carries and the child has not set
itself, and SHALL record what the child took. Inheritance SHALL happen once, at
creation. When the inheritance cannot be applied the answer SHALL say so rather
than report a sub-case that inherited nothing.

#### Scenario: a sub-case starts with the parent's confidentiality and handler
@e2e exclude covered by tests/Unit/Service/SubCase/SubCaseDeriverTest.php::testTheChildTakesTheParentsAccessValuesAndItIsRecorded (phpunit)

- **GIVEN** a confidential case with a handler
- **WHEN** a sub-case is created under it
- **THEN** the sub-case SHALL carry both values and the relation SHALL record that it inherited them

#### Scenario: a value the sub-case already carries is its own
@e2e exclude covered by tests/Unit/Service/SubCase/SubCaseDeriverTest.php::testAValueTheChildAlreadyCarriesIsNotOverwritten (phpunit)

- **GIVEN** that parent
- **WHEN** a sub-case is created with a confidentiality of its own
- **THEN** the sub-case SHALL keep its own value and SHALL record no inheritance of it

#### Scenario: an inheritance that could not be applied is reported
@e2e exclude covered by tests/Unit/Service/SubCase/SubCaseDeriverTest.php::testAnUnreachableRelationServiceIsReported (phpunit)

- **GIVEN** an instance where OpenRegister's relation service cannot be reached
- **WHEN** a sub-case is created
- **THEN** the sub-case SHALL be created carrying its parent, and the answer SHALL report that no inheritance was applied

### Requirement: The Related cases card lists only cases a handler can name

The Related cases card on a case SHALL list cases only: the typed case
relations, the parent case, and the planned follow-ups. It SHALL NOT list the
configuration objects a case refers to (its case type, status type, workflow
template) or any other object OpenRegister returns as used. A related case
whose title cannot be read SHALL be left out, never shown as its uuid. A click
on a related or parent case row SHALL open that case.

#### Scenario: A case with a case type, a status type and a workflow template
- **GIVEN** a case that refers to a case type, a status type and a workflow template and has no related cases
- **WHEN** a handler opens its Related tab
- **THEN** the Related cases card lists none of those objects and no uuid

#### Scenario: A legacy relation
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testALegacyRelationCarriesTheFarCaseTitle (phpunit)

- **GIVEN** a case whose stored relation names only the far case's uuid
- **WHEN** the card reads `/api/cases/{id}/relations`
- **THEN** the row carries the far case's title, and is left out when that case cannot be read

#### Scenario: The parent case
- **GIVEN** a sub-case whose parent case is titled "Omgevingsvergunning Kerkstraat"
- **WHEN** a handler opens its Related tab
- **THEN** the card shows "Parent case" with that title, and a click on it opens the parent

### Requirement: Typed relations are read under the case schema

Reading a case's typed relations SHALL ask OpenRegister under the configured register and case schema, whatever register or schema an earlier call in the same request set.

#### Scenario: A case that waits on another
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testACaseWaitsOnAnotherAndThatOtherBlocksIt and tests/Unit/Service/Relation/CaseRelationStoreTest.php::testAsksUnderTheCaseSchemaWhateverWasSetBefore and tests/Unit/Service/Relation/CaseRelationDetailsTest.php::testGroupsByTheLabelElseTheType (phpunit)
- GIVEN case 2026-0110 waits on "Advies verlichting fietspad"
- AND an earlier call in the request left another schema set on the object service
- WHEN the related cases card reads the case's relations
- THEN it lists the case under "Wacht op"

### Requirement: A link the RGBZ forbids is refused in a card notice

A case SHALL hang as the subject under one case only, and a subject chain SHALL NOT loop back. A link that breaks
either rule SHALL be refused with 409 and an error notice titled "Niet gekoppeld:" that names the cases.

#### Scenario: Subject already taken
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testASubjectHangsUnderOneCaseOnly (phpunit)

- **GIVEN** ZAAK-B hangs as the subject under ZAAK-C
- **WHEN** a handler links ZAAK-B as the subject of ZAAK-A
- **THEN** the answer is 409 with the text "ZAAK-B hangt al als onderwerp onder ZAAK-C. Een zaak kan maar onder één
  zaak als onderwerp hangen."
- **AND** nothing is written on ZAAK-A

#### Scenario: Loop
@e2e exclude covered by tests/Unit/Service/CaseRelationServiceTest.php::testASubjectChainMayNotLoop (phpunit)

- **GIVEN** ZAAK-A hangs under ZAAK-C and ZAAK-C under ZAAK-B
- **WHEN** a handler links ZAAK-B as the subject of ZAAK-A
- **THEN** the link is refused
