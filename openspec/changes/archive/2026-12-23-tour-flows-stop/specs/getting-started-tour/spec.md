## MODIFIED Requirements

### Requirement: The tour has the six steps of board DqTour

The `dossiq:getting-started` tour SHALL have six steps in this order: Welkom bij
Dossiq, Dashboard, Alle zaken, Taken, Zaaktypen and Dashboard. Steps 2 to 6 SHALL
be tasks that name a menu item and move on only when the person opens it; they
SHALL offer no Next button. Before the last step the tour SHALL have one optional
stop, Flows, that names the Flows menu item under Advanced, moves on when the person
opens it, and offers a Next button, because the administrator may hide Flows from a
person.

#### Scenario: Step 3 of the tour
- **GIVEN** the tour at step 3
- **WHEN** the popover opens
- **THEN** its title is "Alle zaken", its text "Open Alle zaken: de open zaken in uw teams, op termijn gesorteerd." and its task "Klik op Alle zaken in het menu"

#### Scenario: The person is on the dashboard at step 2
- **GIVEN** the tour starts on the dashboard
- **WHEN** the person clicks Dashboard in the menu at step 2
- **THEN** the tour moves to step 3, although the page does not change

#### Scenario: A person who cannot see Flows
@e2e exclude covered by tests/vitest/tourTellsTheTruth.spec.js ('lets the person skip only the optional Flows stop', "has the board's six steps, with the optional Flows stop before the last") (vitest)

- **GIVEN** the tour at the Flows stop
- **WHEN** the person has no Flows item in the menu
- **THEN** the stop offers Next, and Next goes on to the last step
