# example-set-pieters-work Specification

## Purpose
What dossiq does for example set pieters work. The requirements were first written by the change `example-set-pieters-work` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-example-set-pieters-work/`) and cover: The example data carries the cases and tasks the work boards draw.

## Requirements

### Requirement: The example data carries the cases and tasks the work boards draw

The Zuiddrecht example set SHALL hold the cases "Bezwaar parkeerboete Havenstraat" (Bezwaar), "Parkeervergunningen binnenstad" and "Woo-verzoek vergunningen evenementen" (Woo-verzoek) and "Kapvergunning essen Parkweg" (omgevingsvergunning). It SHALL hold six tasks on them: "Hoorzitting inplannen" on the objection, and tasks covering the priorities low, normal, high and urgent, one completed task and one task offered to a group without an assignee.

#### Scenario: Pieter opens his task list
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtPietersWorkTest.php::testTheTaskListHasEveryPriorityAndState (phpunit); the set's data is what is proven, the page drawing it is a manifest page over that data
- **GIVEN** the set is installed
- **WHEN** Pieter opens Tasks
- **THEN** the list SHALL show his tasks with an urgent one overdue, the hearing due today, and one task done
