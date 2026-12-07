## ADDED Requirements

### Requirement: The case type page shows how a case of the type is handled (REQ-CTPT-01)

The Phases and tasks tab of the case type page SHALL show the case type's handling switches: the group a new case goes to, who it falls to, the messages that go out by themselves and the intake screen. The values SHALL be read through the one reader of the handling block, so a case type that still keeps a legacy default handler shows that handler.

#### Scenario: a case type with a handling group and no handler

- **GIVEN** case type Omgevingsvergunning regulier with handling group Toezicht and no default handler
- **WHEN** an administrator opens its Phases and tasks tab
- **THEN** the Handling card reads Handling group Toezicht
- **AND** Falls to reads "Nobody: the group picks it up from the queue"

#### Scenario: a legacy handler is shown

- **GIVEN** a case type with `defaultAssignee` pieter and no `handling.defaultHandler`
- **WHEN** `GET /api/case-types/{id}/handling` is called
- **THEN** `defaultHandler` is pieter

### Requirement: The case type page says how the portal reaches its cases (REQ-CTPT-02)

The Phases and tasks tab SHALL say who reaches cases of the type in the portal: with DigiD the applicant with the BSN on the case, with eHerkenning the organisation with the KvK number on the case, and with a case number and an e-mail address only when the type's `portalIdentityKind` holds `reference`.

#### Scenario: a type without reference access

- **GIVEN** a case type whose `portalIdentityKind` is empty
- **WHEN** an administrator opens its Phases and tasks tab
- **THEN** the row With a case number and an e-mail address reads "Available once the portal checks the address against the case."

### Requirement: The case type page lists its reusable steps with their users (REQ-CTPT-03)

The Phases and tasks tab SHALL list the reusable steps the case type references, each with its lead time and the case types that use it: one or two named, more counted, and the number of case types as a pill. `GET /api/case-types/{id}/reusable-steps` SHALL read the users of all listed steps in one pass over the case types, and SHALL answer 404 for a case type the caller may not read.

#### Scenario: a step used by two case types

- **GIVEN** reusable step Welstandsadvies vragen with lead time 10, referenced by Omgevingsvergunning regulier and Omgevingsvergunning uitgebreid
- **WHEN** the reusable steps of Omgevingsvergunning regulier are read
- **THEN** the step's line reads "Reusable · lead time 10 working days · used by Omgevingsvergunning regulier and Omgevingsvergunning uitgebreid"
- **AND** its pill reads "2 case types"

#### Scenario: an unreadable case type

- **GIVEN** a case type the caller may not read
- **WHEN** its reusable steps are asked for
- **THEN** the answer is 404, the same as for a missing case type

## MODIFIED Requirements

### Requirement: The case type page lists its messages

The Phases and tasks tab SHALL list the case type's active message templates as a table of moment, channel and
message, with a note that an opted-out applicant only receives what the law requires and that a failed send still
creates the case, the duty standing on the case as not met until it is sent or recorded otherwise. The template editor
SHALL stay reachable on a Message templates tab under the tab strip's Actions menu, opened by "Add a message".

#### Scenario: A permit case type

- **WHEN** an administrator opens Phases and tasks
- **THEN** "Berichten aan de aanvrager" reads Zaak ontvangen · Berichtenbox, anders e-mail · Ontvangstbevestiging, and so on
- @e2e exclude covered by `caseTypeMessagesTable.spec.js`
