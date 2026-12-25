## MODIFIED Requirements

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
