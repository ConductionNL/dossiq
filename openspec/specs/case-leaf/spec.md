# case-leaf Specification

## Purpose
What dossiq does for case leaf. The requirements were first written by the change `case-leaf-by-master-entity` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-case-leaf-by-master-entity/`) and cover: A host app reads a party's cases by master entity.

## Requirements

### Requirement: A host app reads a party's cases by master entity

Dossiq SHALL answer the cases whose requester is a brpPerson or kvkCompany carrying a given master entity, read with the calling user's rights, with the status filter open, closed or all. Open cases SHALL come first by deadline, closed cases after them newest first. Each row SHALL carry the identifier, title, case type title, status name and colour, whether the status is final, the deadline, the end date, the handler's uid and name, and the link to the case page.

#### Scenario: Buurtvereniging Oost's cases in pipelinq

- **GIVEN** the kvkCompany Buurtvereniging Oost carries master entity M and requested one open and two closed cases
- **WHEN** a host app reads master entity M
- **THEN** it gets the open case first, then the closed cases newest first
- **AND** a case the user may not read is not among them

#### Scenario: An unknown master entity
@e2e exclude covered by tests/Unit/Integration/CaseLeafProviderTest.php::testAnUnknownMasterEntityHasNoCases (phpunit)

- **WHEN** a host app reads an empty or unknown master entity
- **THEN** it gets no cases and no case is read

### Requirement: An organisation without a Dutch registry entry can be a party
Dossiq SHALL ship a party set `unregisteredOrganisation` that needs no registry number, provides ns#Requester and
carries a masterEntityRef, and SHALL read it wherever it reads the registry party sets by master entity, after them.

#### Scenario: a host app reads the cases of a foreign organisation

- **GIVEN** an `unregisteredOrganisation` row with masterEntityRef M and no KVK number
- **AND** a case whose requester is that row
- **WHEN** a host app asks for the cases of master entity M
- **THEN** the case is in the answer

#### Scenario: the case list names the requester

- **GIVEN** a case whose requester is an `unregisteredOrganisation` row named Stadt Freiburg
- **WHEN** the requester projection runs
- **THEN** initiatorType is company, initiatorSourceId is empty and initiatorDisplayName is Stadt Freiburg

#### Scenario: the requester picker finds a foreign organisation

- **GIVEN** an `unregisteredOrganisation` row named Stadt Freiburg with country Duitsland
- **WHEN** a case handler types "Freiburg" in the initiator picker of the case create flow
- **THEN** Stadt Freiburg is offered as an organisation with Duitsland as its second line
- **AND** choosing it writes requester (the row's uuid), initiatorType company, an empty initiatorSourceId and initiatorDisplayName Stadt Freiburg
