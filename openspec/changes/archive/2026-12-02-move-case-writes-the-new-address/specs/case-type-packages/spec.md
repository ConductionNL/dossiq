# Delta: case-type-packages

## ADDED Requirements

### Requirement: a move case writes the new address into the organisation register

The `handelsregister-mutaties` package SHALL ship a case type `kvk-verhuizing` whose answers hold the new address as
structured fields, and whose done transition SHALL update the organisation object matched by the case's KVK number
with that address through the generic `writeObject` action.

#### Scenario: finishing a move updates the address

- GIVEN a `kvk-verhuizing` case with `kvkNummer` 90000001, `nieuweStraatnaam` Korenmolenstraat, `nieuwHuisnummer` 8,
  `nieuwePostcode` 3812PL, `nieuwePlaats` Amersfoort and a `datumIngang`
- AND a `dossiq/kvkCompany` object with `kvkNumber` 90000001
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the case moves to Afgehandeld
- AND that object's `address` is {Korenmolenstraat, 8, 3812PL, Amersfoort} and its other fields are unchanged

#### Scenario: the address must be complete

- GIVEN a `kvk-verhuizing` case without `nieuwePostcode`
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the move is refused by the requiredField guard on `nieuwePostcode`

#### Scenario: no organisation with that number

- GIVEN a `kvk-verhuizing` case whose `kvkNummer` matches no `kvkCompany`
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the case moves to Afgehandeld and the writeObject action row reports the failed write
