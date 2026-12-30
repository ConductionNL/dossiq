# workplace Specification

## Purpose
Dossiq names the words of the top bar's search field.

## Requirements

### Requirement: Dossiq words the search field

Dossiq SHALL declare the app config key `search_placeholder` with the default "Search cases, documents or contacts",
translated in its catalogue, and SHALL leave every other app config key as it was.

#### Scenario: DqHeader
@e2e exclude covered by tests/Unit/AppInfo/ConfigLexiconTest.php::testDeclaresTheSearchFieldWords (phpunit); the field showing those words is thematiq's search field, which reads the declared key

- **WHEN** a Dutch user opens a dossiq page on an instance with thematiq's search field words
- **THEN** the search field reads "Zoek zaken, documenten of contacten"
