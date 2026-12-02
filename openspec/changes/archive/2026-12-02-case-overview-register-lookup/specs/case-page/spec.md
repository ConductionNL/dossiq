# case-page Delta: case-overview-register-lookup

## ADDED Requirements

### Requirement: An overview card can look the case up in another register

A case type's overview section SHALL be able to declare a `lookup` naming a register, a schema and a `match` of filter
keys to case properties. The case page SHALL read the objects of that register and schema that match the case's values
and draw one row per found object from the section's `label` and `value` templates. When nothing matches it SHALL show
the `notFoundPill` and `notFound` texts; when the case lacks a matched value, or the read fails, it SHALL show the
`unknown` text and SHALL NOT read.

#### Scenario: The address exists

- **GIVEN** a case with postcode 3811KX and house number 12
- **AND** a section whose lookup matches bag/nummeraanduiding on `postcode` and `huisnummer`
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show the address found with its `found` pill

#### Scenario: Other objects reference the same value in an array

- **GIVEN** a section whose lookup matches kvk/vestiging on `_element[adressen][postcode]` and `_element[adressen][huisnummer]`
- **AND** three branches registered at that address
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL list the three branches

#### Scenario: Nothing matches

- **GIVEN** a case whose address is in no object of the looked-up schema
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show its `notFoundPill` and `notFound` texts and no rows

#### Scenario: The case lacks the data

- **GIVEN** a case without a house number
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show its `unknown` text and SHALL NOT read the other register

### Requirement: The sole proprietorship registration checks its visiting address

The shipped sole proprietorship registration case type SHALL carry the visiting address (street, house number, postcode,
place) and SHALL declare two lookup cards: the address in the BAG (bag/nummeraanduiding) and the other registrations at
that address (kvk/vestiging). The KVK example set SHALL fill the address of its counter case.

#### Scenario: The counter case shows the bakery's address and its neighbours

- **GIVEN** the KVK example set with the BAG addresses installed
- **WHEN** the clerk opens HR-2026-0412
- **THEN** "Adres in de BAG" SHALL show Broodmarkt 12, 3811KX Amersfoort as existing
- **AND** "Andere inschrijvingen op dit adres" SHALL list the three businesses registered at Broodmarkt 12
