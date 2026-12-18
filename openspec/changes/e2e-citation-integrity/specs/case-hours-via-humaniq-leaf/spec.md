## MODIFIED Requirements

### Requirement: REQ-HRS-001, the hours surface on a case is a leaf placement

The `case-kpis-hours` widget on the `CaseDetail` page in `src/manifest.json` MUST
be declared as `{"type": "integration", "integrationId": "humaniq-hours"}`. It
MUST NOT declare `content.entries`, a `register`, a `schema` or a `filter`, and
no part of `src/manifest.json` MAY name the `humaniq` register at all. The
`open-form` header action `log-hours` was the last one that did, and it goes with
the query: the leaf's own booking form writes the same time entry, seeded from
the same case, beside the week those hours land in.

#### Scenario: Hours render on a case with humaniq installed

- **GIVEN** hours booked against a case this week
- **WHEN** a caseworker opens that case's detail on an install where humaniq is enabled
- **THEN** the `humaniq-hours` leaf SHALL render in the widget's cell as the card
  board DqCase draws ("Uren registreren"): the week line with the hours booked on
  this case this week, one row per person with the hours they booked, and the
  booking form with the timer, as humaniq's `hours-leaf` spec defines the leaf
  since its week-per-person redesign
- **AND** the hours on the line and on each row SHALL be the hours booked, not
  another case's or another week's
- **AND** the card SHALL NOT list the bookings behind the hours, which stay one
  press away through View hours

#### Scenario: The surface is absent when humaniq is

- **WHEN** dossiq is installed and humaniq is not
- **THEN** no `humaniq-hours` leaf SHALL be registered, so the case detail SHALL
  render no hours surface at all
- **AND** it SHALL NOT render `0`, which is what a case with no hours booked
  renders (ADR-113)

#### Scenario: No cross-app register query survives

- **WHEN** `src/manifest.json` is searched for `"register": "humaniq"`
- **THEN** there SHALL be no match at all, in a widget or anywhere else
