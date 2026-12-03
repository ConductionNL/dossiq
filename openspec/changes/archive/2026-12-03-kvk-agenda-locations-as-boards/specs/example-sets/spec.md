## ADDED Requirements

### Requirement: The kvk set's appointments carry the boards' place names

The `kvk` example set SHALL give each appointment the place the KvK boards print under it, in lower case:
"kamer 3.08", "balie 2", "telefonisch" or "online".

#### Scenario: Sanne's agenda
- GIVEN the `kvk` example set is installed
- WHEN Sanne's appointments for today are read
- THEN their locations are "kamer 3.08", "balie 2", "telefonisch" and "online", in that order
