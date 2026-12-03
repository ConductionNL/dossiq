## ADDED Requirements

### Requirement: Dossiq's page labels and menu groups read in the portal's language (REQ-PLL-001)

The labels and menu groups dossiq gives its portal pages are written in Dutch ("Lopende zaken van uw
bedrijf", "Uw zaak", "Uw bedrijf", "Mijn zaken en verzoeken"). Dossiq SHALL serve each in the language
of the contribution call, asked of its own translations by its English key, and SHALL serve a label
it has no word for as written. Without translations (a unit test) the labels SHALL read Dutch.

#### Scenario: A company reads its overview in English
- **GIVEN** Mijn KVK, audience `business`
- **WHEN** Fenna reads her overview in English
- **THEN** the cases block is headed "Open cases of your company" and the company's pages sit in the group "Your company"
- **AND** in Dutch they read "Lopende zaken van uw bedrijf" and "Uw bedrijf"
