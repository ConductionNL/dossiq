# zuiddrecht-example-set Specification

## Purpose
The Zuiddrecht example set gives its staff the group memberships their work needs, so the screens of the example cases read as drawn.

## Requirements

### Requirement: Pieter works with the social domain's sensitive data

The Zuiddrecht example set SHALL put Pieter Jansen in `dossiq-sensitive`, so the
household card of a social domain case he works on shows its rows.

#### Scenario: the Oosthaven household
- GIVEN the Zuiddrecht set installed
- WHEN Pieter opens the Melding Jeugdwet case of the Oosthaven family
- THEN "Andere zaken van dit huishouden" reads the household's cases rather than a refusal

### Requirement: Pieter is in the handling team of the Jeugdwet case type

The household endpoint asks for `dossiq-sensitive` AND read access to the case. The Oosthaven case falls to Fatma, so the Zuiddrecht example set SHALL also put Pieter (consulent werk en inkomen, social-domain work) in `dossiq-sociaal-domein`, the handling team of `melding-jeugdwet`, which lets him read the case without a per-object grant.

#### Scenario: Pieter reads the household on a case he does not handle


- GIVEN the Zuiddrecht set installed
- WHEN Pieter asks `GET /api/cases/{oosthaven}/household-cases`
- THEN the answer SHALL be 200, not 403 `household-not-allowed`

### Requirement: The team lead has open cases of her own

The Zuiddrecht example set SHALL assign four open cases to the team lead (the demo account `marieke`, Marieke Jansen; cast key `marieke` is another person), each with a deadline
given as a date offset and a non-final status, so a "My cases" card on her department page lists cases with a status
and a deadline.

#### Scenario: The department page lists the team lead's cases

- **GIVEN** the Zuiddrecht example set is installed
- **WHEN** the team lead opens her department page with the assigned-cases card
- **THEN** the card lists four open cases, deadline first, the first due today
- **AND** every case shows its status and its deadline

#### Scenario: The declared deadline agrees with the case type
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtTeamLeadOwnCasesTest.php::testFourOpenCasesOfTheTeamLead (phpunit)

- **GIVEN** a team lead case of the environmental permit case type (term 56 days)
- **WHEN** the set is checked
- **THEN** its deadline offset minus its start date offset is 56
