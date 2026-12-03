## ADDED Requirements

### Requirement: The kvk set's closed cases give the board's processing times on any install day

The `kvk` example set SHALL contain closed cases whose working days, counted from start to end, average per case type
to board kvk/LpTeamLead's values, and whose calendar days, averaged over the past 12 months, give 3,4. The values SHALL
NOT depend on the weekday of the install day.

#### Scenario: the processing-time chart of the team page
- GIVEN the `kvk` example set is installed on any day
- WHEN the team lead's page asks Dossiq's processing-time metrics with `breakdownClosedWithin` 1m
- THEN the breakdown holds seven case types with average working days 1,2 (Inschrijving eenmanszaak), 2,0 (Wijziging
  gegevens), 2,3 (Uitschrijving), 3,1 (Functionaris), 3,8 (Inschrijving bv/nv), 4,1 (UBO-opgave) and 6,5
  (Buitenlandse rechtspersoon)

#### Scenario: the processing-time figure
- GIVEN the `kvk` example set is installed
- WHEN the summary's `avgDays` is read
- THEN it is 3,4
