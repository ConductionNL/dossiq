## MODIFIED Requirements

### Requirement: The kvk set's appointments carry the boards' place names

The `kvk` example set SHALL give each appointment the place the KvK boards print under it, in lower case:
"kamer 3.08", "balie 2", "telefonisch" or "online". Where the boards of the appointment's owner add a line after
the place, or print another line instead, the location SHALL carry that line.

#### Scenario: Sanne's work instruction session

- GIVEN the `kvk` example set is installed
- WHEN Sanne's appointment "Werkinstructie UBO-opgave 2.3" is read
- THEN its description is "geldt vanaf 1 december · online sessie van Iris Brouwer", the meta line kvk/LpStart
  prints under it in "Vandaag eerst"
