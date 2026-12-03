# party-pages Delta

## MODIFIED Requirements

### Requirement: An organisation's contact persons have their own tab

The organisation page SHALL show the board's six tabs in its strip: Overview, Cases, Contact moments, Contact persons,
Files and Record history. The main contact card's link SHALL open the Contact persons tab.

#### Scenario: DqOrganisation

- **GIVEN** Buurtvereniging Oost with two contact persons
- **THEN** the strip reads Overzicht, Zaken, Contactmomenten, Contactpersonen, Bestanden, Historie
- **AND** "Alle 2 contactpersonen" opens the Contact persons tab
