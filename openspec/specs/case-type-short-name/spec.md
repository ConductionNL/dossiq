# case-type-short-name Specification

## Purpose
The case type's short name: a word or two shown where a line has no room for the full title, such as the week strip on Mijn werk, falling back to the title when it is empty. Created by change case-type-short-name (2026-10-30).

## Requirements

### Requirement: A case type can carry a short name

A case type SHALL be able to carry `shortName`, a text of at most 30 characters, and an administrator SHALL be
able to set it on the create form and the case type page. The shipped Woo request types SHALL set "Woo". The week
strip on Mijn werk SHALL show each deadline's case number followed by its case type's short name, or its title
when the short name is empty.

#### Scenario: A Woo request in the week strip
@e2e exclude a strip declaration and seed read; covered by tests/vitest/weekStripCaseTypeShortName.spec.js ('extends the case type and reads its short name, else its title', 'gives both Woo request types the short name Woo') (vitest)
- **GIVEN** Pieter's case 2026-4837 of the type Woo-verzoek (short name "Woo"), due this week
- **WHEN** he opens Mijn werk
- **THEN** its item in "Termijnen deze week" reads "2026-4837 · Woo"

#### Scenario: A case type without a short name
@e2e exclude covered by tests/vitest/weekStripCaseTypeShortName.spec.js::extends the case type and reads its short name, else its title (vitest)
- **GIVEN** case 2026-4836 of the type Bezwaar, which has no short name
- **WHEN** Pieter opens Mijn werk
- **THEN** its item reads "2026-4836 · Bezwaar"
