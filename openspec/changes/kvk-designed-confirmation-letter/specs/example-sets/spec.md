## MODIFIED Requirements

### Requirement: The KvK registration case carries a designed confirmation letter
The kvk example set SHALL attach a styled, Dutch-language confirmation letter to case HR-2026-0412.

#### Scenario: The handler opens the letter
- **GIVEN** the kvk example set is installed
- **WHEN** the handler opens 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx' on HR-2026-0412
- **THEN** the letter names mevrouw F. Roelofs, Broodmarkt 12, 3811 KX Amersfoort, HR-2026-0412 and both trade names
- **AND** its default language is nl-NL
