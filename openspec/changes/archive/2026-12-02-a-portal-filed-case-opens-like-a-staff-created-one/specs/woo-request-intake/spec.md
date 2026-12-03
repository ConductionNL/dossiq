# woo-request-intake Delta: a-portal-filed-case-opens-like-a-staff-created-one

**Status**: draft
**Scope**: a case the system writes for a resident, through `SystemCaseStore`.

## ADDED Requirements

### Requirement: A case the system writes opens as a staff-created case does (REQ-WRI-005)

A case written by the system for a resident SHALL take every empty opening field from its case type (first status, handler, handling group, confidentiality, the moment it entered its first status), and SHALL be announced as created once, so every listener that answers a new case runs for it. A value the writer set SHALL be kept.

#### Scenario: A Woo request filed through the portal is acknowledged

- **GIVEN** the shipped Woo request case type
- **WHEN** a resident files a Woo request through the portal
- **THEN** the case is announced as created exactly once
- **AND** an acknowledgement of receipt is queued for it

#### Scenario: The filed case carries its case type's opening fields

- **GIVEN** a case type with handling group `behandelaars` and confidentiality `intern`
- **WHEN** a resident files a case of that type through the portal
- **THEN** the case's handling group is `behandelaars`, its confidentiality is `intern`, its status is the case type's first status, and it records when it entered that status
- **AND** a case type that names no handler leaves the case without one

### Requirement: Only portaliq may file a case for a resident without a signed-in user (REQ-WRI-006)

The case schema's create rule SHALL name the app principal `app:portaliq`, so a portal submit onto a destination closed to the public can create the case inside OpenRegister's organisation scope for that app, without the system scope. The grant SHALL be for create only: it SHALL NOT appear in the case's read, update or delete rules, and no other app SHALL be named. Staff and the background service SHALL keep their own create entries.

#### Scenario: The shipped case schema lets portaliq create a case and nothing more
@e2e exclude a schema rule is not observable in a browser; asserted in tests/Unit/Settings/CaseCreateByPortaliqRuleTest.php

- **GIVEN** the case schema as the import ships it
- **WHEN** its authorization block is read
- **THEN** its create rule names `app:portaliq` beside `dossiq-medewerkers` and `dossiq-background-service`
- **AND** its read, update and delete rules name no `app:` principal
