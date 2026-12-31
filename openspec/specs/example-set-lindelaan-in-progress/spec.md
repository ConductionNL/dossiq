# example-set-lindelaan-in-progress Specification

## Purpose
What dossiq does for example set lindelaan in progress. The requirements were first written by the change `example-set-lindelaan-in-progress` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-example-set-lindelaan-in-progress/`) and cover: The example Woo case is in progress with its contact moments; The example Woo case holds seven documents, four assessed, and no decision yet; The premature notice of default sits on Kapvergunning Molenweg 4; A closed Woo case is ready to archive; and 2 more.

## Requirements

### Requirement: The example Woo case is in progress with its contact moments

The Zuiddrecht example set SHALL seed the Woo case "Verlichting fietspad Lindelaan" in a Woo status whose role is
in-progress, without `wooPublicationStatus`, and SHALL seed four contact moments on it, after it: an inbound telephone
call, an outbound and an inbound message through the portal (`webformulier`), and an inbound e-mail. Every channel,
direction and nature SHALL be a value the contact moment schema allows.

#### Scenario: The installed set has the Woo case in progress with its contact moments

- **GIVEN** the Zuiddrecht example set installed
- **THEN** the case "Verlichting fietspad Lindelaan" shows the "Wat nu?" card of its in-progress stage
- **AND** its Contact tab counts 4 contact moments

### Requirement: The example Woo case holds seven documents, four assessed, and no decision yet

The case SHALL hold seven documents as `informatieobject` rows linked by `zaakinformatieobject` (the way a case's
documents are found), four of them assessed (two public, one in part, one not), as DqCaseDocuments draws "4 van 7
beoordeeld". The set SHALL seed no recorded decision and no notice of default on it: DqCaseDecisions draws the decision
as a concept still to sign, and DqDeadlines draws its notices on other cases.

#### Scenario: The installed set has seven documents, four assessed

- **GIVEN** the Zuiddrecht example set installed
- **THEN** the case's documents read "4 van 7 beoordeeld" and the case has no decision

### Requirement: The premature notice of default sits on Kapvergunning Molenweg 4

The set SHALL seed the case "Kapvergunning Molenweg 4" (omgevingsvergunning, in behandeling) with a running statutory
term, and on that term the set's only premature notice of default (`validityStatus: premaat`), received while the term
runs, as DqDeadlines draws "Te vroeg: termijn loopt nog".

#### Scenario: The installed set has the premature notice of default on Molenweg 4

- **GIVEN** the Zuiddrecht example set installed
- **THEN** the deadline monitoring page lists the Molenweg 4 notice as premature, with no penalty

### Requirement: A closed Woo case is ready to archive

The set SHALL seed a closed Woo case ("Aanbesteding van het zaaksysteem", Afgehandeld) that meets the archive
readiness items DqArchive draws: ended by finishing (`endingAct: finish`), its result and its decision recorded on
the case (`result`, `decisions`), and the case type's retention facts (`archiveNomination: vernietigen`, an
`archiveActionDate` five years after the decision, `archiveStatus: nog_te_archiveren`). It SHALL hold seven final documents linked by `zaakinformatieobject`, the five the decision rules on assessed
with the decision's tally, and it SHALL carry every case field the archive dialog's facts name. It SHALL NOT be archived.

#### Scenario: The installed set has a closed Woo case ready to archive
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtWooReadyToArchiveTest.php::testTheCaseIsClosedWithItsRetentionFacts and tests/Unit/Settings/ZuiddrechtWooReadyToArchiveTest.php::testTheResultAndDecisionAreRecordedOnTheCase and tests/Unit/Settings/ZuiddrechtWooReadyToArchiveTest.php::testSevenFinalDocumentsAndTheDecisionsTally (phpunit)

- **GIVEN** the Zuiddrecht example set installed
- **WHEN** a handler opens "Zaak archiveren" on that case
- **THEN** the dialog lists "Case ended", "Result recorded", "Decision made" and "Documents final: 7 of 7" as met, with
  nomination "vernietigen"

### Requirement: The in-progress case carries its advice, its status dates and its archive status

The Lindelaan case SHALL carry its status history with the day each status was reached (receipt, then the in-progress
status a day later, which `currentStatusEnteredAt` repeats), two advice requests (`adviceRequestRecord`: Mobiliteit en
verkeer still open with its answer due, Juridische zaken received), and `archiveStatus: nog_te_archiveren` without an
archive nomination, action date or ending act, as an open case has none yet.

#### Scenario: The installed set has the advice, status dates and archive status

- **GIVEN** the Zuiddrecht example set installed
- **THEN** the case's advice card lists the open request to Mobiliteit en verkeer and the received legal review
- **AND** the case data reads archive status "nog te archiveren"

### Requirement: The in-progress case carries its tasks

The Lindelaan case SHALL carry the four tasks DqCaseTasks draws, as example-set `tasks` (OpenRegister
`example-set-tasks`): "Documenten beoordelen" open with its handler, high priority and a deadline ahead, and three done
with when they were done. A task SHALL use only the fields an example-set task takes.

#### Scenario: The installed set has the in-progress case tasks

- **GIVEN** the Zuiddrecht example set installed on an OpenRegister with example-set tasks
- **THEN** the case's task list shows one open task and three done
