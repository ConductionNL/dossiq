# Case leaf

## ADDED Requirements

### Requirement: An organisation without a Dutch registry entry can be a party
Dossiq SHALL ship a party set `unregisteredOrganisation` that needs no registry number, provides ns#Requester and
carries a masterEntityRef, and SHALL read it wherever it reads the registry party sets by master entity, after them.

#### Scenario: a host app reads the cases of a foreign organisation
- GIVEN an `unregisteredOrganisation` row with masterEntityRef M and no KVK number
- AND a case whose requester is that row
- WHEN a host app asks for the cases of master entity M
- THEN the case is in the answer

#### Scenario: the case list names the requester
- GIVEN a case whose requester is an `unregisteredOrganisation` row named Stadt Freiburg
- WHEN the requester projection runs
- THEN initiatorType is company, initiatorSourceId is empty and initiatorDisplayName is Stadt Freiburg

#### Scenario: the requester picker finds a foreign organisation
- GIVEN an `unregisteredOrganisation` row named Stadt Freiburg with country Duitsland
- WHEN a case handler types "Freiburg" in the initiator picker of the case create flow
- THEN Stadt Freiburg is offered as an organisation with Duitsland as its second line
- AND choosing it writes requester (the row's uuid), initiatorType company, an empty initiatorSourceId and initiatorDisplayName Stadt Freiburg
