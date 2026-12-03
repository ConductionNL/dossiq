## MODIFIED Requirements

### Requirement: The kvk set's appointments carry the boards' place names

The `kvk` example set SHALL give each appointment the place the KvK boards print under it, in lower case:
"kamer 3.08", "balie 2", "telefonisch" or "online". Where the boards of the appointment's owner add a line after
the place, or print another line instead, the location SHALL carry that line.

#### Scenario: Sanne's agenda

- GIVEN the `kvk` example set is installed
- WHEN Sanne's appointments for today are read
- THEN their locations are "kamer 3.08 · Ruud Hofstede", "balie 2", "telefonisch" and "online", in that order

#### Scenario: Ruud's agenda

- GIVEN the `kvk` example set is installed
- WHEN Ruud's appointments for today are read
- THEN their locations are "kamer 3.08 · verdeling december", "deponeringen en de signalen aan het OM",
  "met Esmée Vos en Bas Wolters · terugbelverzoeken", "online · Iris Brouwer" and "met facilitair", in that order
- AND the last one is titled "Rooster balie zaterdag 5 december"
