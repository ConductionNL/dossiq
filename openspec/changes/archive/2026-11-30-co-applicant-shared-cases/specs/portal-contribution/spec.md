## ADDED Requirements

### Requirement: A co-applicant reads the cases shared with them (REQ-PORTAL-031)

Dossiq MUST declare, for the `citizen` and `client` audiences, a collection `sharedCases` (label "Gedeelde zaken") on the `case` schema that is scoped by a one-hop `via` over the `role` schema: role rows whose `portalSubject` is the signed-in resident's subject and whose `genericRole` is `co_initiator`, joined to the case their `case` field names. The collection MUST NOT carry a `scopeField`, MUST NOT be of kind `cases`, and MUST project exactly the fields "Mijn zaken" projects to a resident. "Mijn zaken" MUST keep its `portalSubject` scope and MUST NOT read role rows (decision 2026-11-30T10:50Z, option c). The resident pages MUST include a page `sharedCases` with the collection and its detail and no action.

A role row's `genericRole` MUST be copied from its role type's `genericRole` in the same save, on every create and update of the row; a value the save carries MUST be replaced, and a row whose role type names no generic role, or cannot be read, MUST be saved without one. A role row's `portalSubject` is the pseudonymous portal subject reference of the resident the row seats, never a BSN.

#### Scenario: the co-applicant sees the shared case

- GIVEN case 2026-0042 of `subject-ref-anna`
- AND a role row on that case with role type "Mede-aanvrager" (generic role `co_initiator`) and `portalSubject` `subject-ref-bram`
- WHEN `subject-ref-bram` opens "Gedeelde zaken"
- THEN case 2026-0042 is listed with the fields "Mijn zaken" shows
- AND "Mijn zaken" of `subject-ref-bram` does not list it
- @e2e exclude needs two DigiD dev sessions; declaration pinned by PHPUnit `SharedCaseCollectionTest`, the join by portaliq's via reader tests

#### Scenario: another role on the case grants nothing

- GIVEN a role row on case 2026-0042 with role type "Belanghebbende" (generic role `stakeholder`) and `portalSubject` `subject-ref-carla`
- WHEN `subject-ref-carla` opens "Gedeelde zaken"
- THEN case 2026-0042 is not listed
- @e2e exclude covered by PHPUnit `SharedCaseCollectionTest` (the `when` condition) and `RoleGenericRoleStampListenerTest`

#### Scenario: a typed generic role is replaced

- GIVEN a role row saved with role type "Belanghebbende" and `genericRole` `co_initiator` in its payload
- WHEN the row is stored
- THEN it carries `genericRole` `stakeholder`
- @e2e exclude pre-persist hook, covered by PHPUnit `RoleGenericRoleStampListenerTest`

#### Scenario: an unreadable role type fails closed

- GIVEN the role type of a role row cannot be read
- WHEN the row is stored
- THEN it carries no `genericRole` and a warning is logged
- @e2e exclude pre-persist hook, covered by PHPUnit `RoleGenericRoleStampListenerTest`
