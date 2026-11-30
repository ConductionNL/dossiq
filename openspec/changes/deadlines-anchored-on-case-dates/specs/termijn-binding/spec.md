## ADDED Requirements

### Requirement: A case type can anchor its deadline on dates on the case (REQ-TERM-ANCHOR-01)

A case type MAY declare `deadlineRule` with a list of `terms`, each `{anchor, offset, label}`, and an optional `opensAt` of the same shape. On every create and update of a case of that type, the system SHALL set `deadline` to the earliest date over the terms whose anchor holds a date, where each date is the anchor's date plus its signed ISO 8601 offset. It SHALL set `deadlineOpensAt` to the `opensAt` date, and `deadlineBasis` to one row per declared edge and term naming its label, anchor, anchor date, offset, date and whether it decided. An anchor is a case field or the name of an answered case property.

#### Scenario: A window around the start of business
@e2e exclude a pre-persist listener with no screen of its own; covered by tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php

- **GIVEN** a case type with `opensAt` `{anchor: startdatumOnderneming, offset: -P7D}` and one term `{anchor: startdatumOnderneming, offset: P7D}`
- **WHEN** a case is created with answered property `startdatumOnderneming` = 2026-12-01
- **THEN** `deadlineOpensAt` SHALL be 2026-11-24
- **AND** `deadline` SHALL be 2026-12-08

#### Scenario: The earliest of two terms decides
@e2e exclude a pre-persist listener with no screen of its own; covered by tests/Unit/Service/Term/AnchoredDeadlineTest.php

- **GIVEN** a case type with terms `{anchor: vaststellingsdatum, offset: P8D}` and `{anchor: einddatumBoekjaar, offset: P12M}`
- **WHEN** a case carries `einddatumBoekjaar` 2025-12-31 and `vaststellingsdatum` 2026-10-31
- **THEN** `deadline` SHALL be 2026-11-08
- **AND** the basis row of the first term SHALL be marked as deciding, and the second SHALL read 2026-12-31

#### Scenario: A term whose anchor is empty waits
@e2e exclude covered by tests/Unit/Service/Term/AnchoredDeadlineTest.php

- **GIVEN** the same case type and a case that carries only `einddatumBoekjaar` 2025-12-31
- **WHEN** the case is saved
- **THEN** `deadline` SHALL be 2026-12-31
- **AND** the basis row of the first term SHALL carry an empty date

#### Scenario: Changing an anchor moves the deadline
@e2e exclude covered by tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php

- **GIVEN** a case due 2026-12-31 on the end of its financial year
- **WHEN** a handler fills in `vaststellingsdatum` 2026-10-31 and saves
- **THEN** `deadline` SHALL be 2026-11-08

#### Scenario: A case type without a rule is unchanged
@e2e exclude covered by tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php

- **GIVEN** a case type that declares no `deadlineRule`
- **WHEN** a case of it is saved
- **THEN** the listener SHALL write nothing, and `deadline` SHALL stay the start date plus the processing deadline

#### Scenario: A statutory term still wins
@e2e exclude listener order; covered by tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php

- **GIVEN** a case with a statutory term and a case type with a rule
- **WHEN** the case is updated
- **THEN** the anchored deadline listener SHALL run before the statutory term listener, so the term's end date is the deadline

### Requirement: The case page shows the window and the rule that produced the deadline (REQ-TERM-ANCHOR-02)

`GET /api/cases/{id}/terms` SHALL answer the case's `rule` as `{opensAt, deadline, basis}`, empty when its case type declares none. The Terms tab SHALL show the window from `opensAt` to `deadline` and one line per basis row with its label and date, the deciding row marked, and a row whose anchor is empty saying which date it waits for.

#### Scenario: The handler sees why the deadline is 8 November
@e2e exclude rendered by CaseTermsTab; covered by tests/vitest/caseDeadlineRule.spec.js

- **GIVEN** a case due 2026-11-08 on the eight-day term, with the twelve-month term on 2026-12-31
- **WHEN** the handler opens the Terms tab
- **THEN** it SHALL list both terms with their dates, the first marked as the one that sets the deadline
