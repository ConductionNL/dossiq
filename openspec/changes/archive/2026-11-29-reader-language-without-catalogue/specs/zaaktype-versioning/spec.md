## ADDED Requirements

### Requirement: The reader's language is named without loading the catalogue

Resolving a translatable value to the reader's language SHALL NOT load the app's translation catalogue when the language factory is available; the language SHALL be the one Nextcloud's language factory finds for dossiq.

#### Scenario: An English reader's case type title
- **GIVEN** a case type titled `{"nl": "Kapvergunning", "en": "Felling permit"}` and a reader whose language is English
- **WHEN** the menu entry reads its title
- **THEN** it SHALL read "Felling permit"
- **AND** the translator's language code SHALL NOT be asked

@e2e exclude Asserted in tests/Unit/Service/Support/TranslatedTextReaderLanguageTest.php; the catalogue load was measured with excimer on the sandbox reference stack.
