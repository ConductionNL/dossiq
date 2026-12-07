## ADDED Requirements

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

- **GIVEN** a team lead case of the environmental permit case type (term 56 days)
- **WHEN** the set is checked
- **THEN** its deadline offset minus its start date offset is 56
