# contact-address-display Specification

## Purpose
How contact and organisation pages write an address, including the postcode with a space between digits and letters.

## Requirements

### Requirement: An address writes its postcode with a space

An address on a contact or organisation page SHALL write a Dutch postcode with a space between the digits and the letters, whatever the stored form.

#### Scenario: DqContact
@e2e exclude a manifest declaration read (the library's postcode format writes the space); covered by tests/vitest/addressPostcodeFormat.spec.js ('is read through the postcode format wherever an address is written') (vitest)
- **GIVEN** Sanne de Vries, residence postcode stored as "2999AA"
- **THEN** the contact card reads "Lindelaan 14, 2999 AA Zuiddrecht" and Woonadres reads "2999 AA Zuiddrecht"
