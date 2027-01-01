# zuiddrecht-example-set Specification

## Purpose
The Zuiddrecht example set gives its staff the group memberships their work needs, so the screens of the example cases read as drawn.

## Requirements

### Requirement: Pieter works with the social domain's sensitive data

The Zuiddrecht example set SHALL put Pieter Jansen in `dossiq-sensitive`, so the
household card of a social domain case he works on shows its rows.

#### Scenario: the Oosthaven household
@e2e exclude covered in part by tests/Unit/Settings/ZuiddrechtPieterReadsTheHouseholdTest.php::testPieterIsInTheSensitiveGroup (Pieter is in `dossiq-sensitive`, the group the household card asks for) and testPieterIsInTheJeugdwetHandlingTeam (he can read the Jeugdwet case through its handling team) (phpunit); no test opens the Oosthaven case as Pieter and reads the household card's rows
- GIVEN the Zuiddrecht set installed
- WHEN Pieter opens the Melding Jeugdwet case of the Oosthaven family
- THEN "Andere zaken van dit huishouden" reads the household's cases rather than a refusal

### Requirement: Pieter is in the handling team of the Jeugdwet case type

The household endpoint asks for `dossiq-sensitive` AND read access to the case. The Oosthaven case falls to Fatma, so the Zuiddrecht example set SHALL also put Pieter (consulent werk en inkomen, social-domain work) in `dossiq-sociaal-domein`, the handling team of `melding-jeugdwet`, which lets him read the case without a per-object grant.

#### Scenario: Pieter reads the household on a case he does not handle
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtPieterReadsTheHouseholdTest.php::testPieterIsInTheSensitiveGroup and testPieterIsInTheJeugdwetHandlingTeam (Pieter is a member of `dossiq-sensitive` and of `dossiq-sociaal-domein`, the handling team of the Jeugdwet case type) and tests/Unit/Controller/HouseholdCasesControllerTest.php::testASensitiveReaderOfTheCaseGetsTheHouseholdNotA403 (a reader with sensitive access who may read the case gets a 200 household answer, not the 403 household-not-allowed) (phpunit)


- GIVEN the Zuiddrecht set installed
- WHEN Pieter asks `GET /api/cases/{oosthaven}/household-cases`
- THEN the answer SHALL be 200, not 403 `household-not-allowed`

### Requirement: The team lead has open cases of her own

The Zuiddrecht example set SHALL assign four open cases to the team lead (the demo account `marieke`, Marieke Jansen; cast key `marieke` is another person), each with a deadline
given as a date offset and a non-final status, so a "My cases" card on her department page lists cases with a status
and a deadline.

#### Scenario: The department page lists the team lead's cases
@e2e exclude covered in part by tests/Unit/Settings/ZuiddrechtTeamLeadOwnCasesTest.php::testFourOpenCasesOfTheTeamLead (the example set seeds four open cases assigned to the team lead, with deadlines due today, tomorrow, in 3 and in 16 days, none of them in a closed status) (phpunit); the department page and its assigned-cases card are not rendered, so the order and the status column are not asserted

- **GIVEN** the Zuiddrecht example set is installed
- **WHEN** the team lead opens her department page with the assigned-cases card
- **THEN** the card lists four open cases, deadline first, the first due today
- **AND** every case shows its status and its deadline

#### Scenario: The declared deadline agrees with the case type
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtTeamLeadOwnCasesTest.php::testFourOpenCasesOfTheTeamLead (phpunit)

- **GIVEN** a team lead case of the environmental permit case type (term 56 days)
- **WHEN** the set is checked
- **THEN** its deadline offset minus its start date offset is 56
