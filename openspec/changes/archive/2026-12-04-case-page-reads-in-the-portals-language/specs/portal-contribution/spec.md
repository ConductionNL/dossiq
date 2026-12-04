## ADDED Requirements

### Requirement: The case page reads in the portal's language
The words dossiq writes on the citizen case page (the `tasks` block on the case, the `detail`
block, the `documents` block) and on its case collections (the collection label, the column
labels, the `fieldConfigs` labels and the turn's value words) MUST be translated with dossiq's
own translations by their English key, in the language portaliq forces for the call. In Dutch
they MUST read as written ("Uw taken bij deze zaak", "Gegevens", "Stukken", "Zaaknummer",
"Toelichting op de status", "Wacht op u"). Without translations (a unit test) they MUST read Dutch.

#### Scenario: Esther reads her case in English
@e2e exclude PHPUnit tests/Unit/Portal/PortalPagesTest.php::testTheCasePageReadsInTheLanguageOfTheCall reads the declaration
- **GIVEN** the MijnOverheid (voorbeeld) portal, which serves Dutch and English
- **WHEN** Esther opens one of her cases with the English language chosen
- **THEN** it reads "Your tasks on this case", "Details of your case", "Documents of your case", "Case number" and "Status explanation"
- **AND** with Dutch chosen it reads "Uw taken bij deze zaak", "Gegevens", "Stukken", "Zaaknummer" and "Toelichting op de status"