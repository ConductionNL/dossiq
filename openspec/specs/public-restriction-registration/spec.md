# public-restriction-registration Specification

## Purpose
A case type can declare that its decisions register a public-law restriction on the property the case is about (WKPB). dossiq declares it and hands it over; integriq's `wkpb` gateway checks the property reference and sends it. dossiq keeps no registry client (dossiq#3189).

## Requirements

### Requirement: REQ-PRR-001 A decision on a case type that declares a restriction is handed to integriq's gateway

A case type MAY carry `publicRestrictionType`, the kind of restriction its decisions register.
When a decision is created on a case whose case type carries one, dossiq SHALL dispatch
integriq's `GatewayDeliveryRequestedEvent` with gateway `wkpb`, once per distinct BAG address
(`addressDesignationId`) among the case's locations. The request SHALL be
`{propertyReference, restriction: {restrictionType, decisionDate, decisionReference}}`, where
`decisionReference` is the decision's id. dossiq SHALL NOT dial a registry itself, and SHALL
NOT decide whether anything is sent: integriq's gateway refuses an incomplete request or an
unresolvable property. A case type without `publicRestrictionType`, a case without a BAG
address, or an instance without integriq SHALL hand nothing over; a refusal or a missing
answer SHALL be logged and SHALL NOT block the decision's save.

#### Scenario: A decision on a restriction-declaring case type is handed over
@e2e exclude The WKPB register has no test instance and integriq's gateway is mocked; PublicRestrictionRegistrationListenerTest covers it.
- GIVEN a case type with `publicRestrictionType: "Last onder dwangsom"`
- AND a case of that type with a location whose `addressDesignationId` is `0363200000123456`
- WHEN a decision with `decisionDate` 2026-12-08 is created on that case
- THEN integriq receives a `wkpb` delivery request with `propertyReference` `0363200000123456`
- AND the restriction names `Last onder dwangsom`, the decision date and the decision's id

#### Scenario: A case type without a restriction hands nothing over
@e2e exclude covered by tests/Unit/Listener/PublicRestrictionRegistrationListenerTest.php::testACaseTypeWithoutARestrictionHandsNothingOver (phpunit)
- GIVEN a case type without `publicRestrictionType`
- WHEN a decision is created on one of its cases
- THEN no delivery request is dispatched
