# sign-phrases-translated Specification

## Purpose
A phrase a list column picks by the sign of a number (days overdue, due today, days remaining, days inactive) reads in the reader's language. The requirement was first written by the change `sign-phrases-are-translated` (archived 2026-12-07).

## Requirements

### Requirement: A phrase picked by the sign of a number is translated (REQ-SPT-01)

A column with the `conditionalPhrase` formatter SHALL show its `negative`, `zero` or `positive` phrase in the
reader's language, with `{n}` the absolute value. No value SHALL show nothing; a value that is no number, or a sign
without a phrase, SHALL show the value itself.

#### Scenario: Termijnsignalen for a Dutch reader
@e2e exclude covered by tests/vitest/conditionalPhraseTranslated.spec.js ("reads the phrase the sign picks in the reader's language, with the absolute value") (vitest)
- **GIVEN** a Dutch reader and a case 249 days past its deadline
- **WHEN** the deadline-signals list draws its Days left column
- **THEN** the cell reads "249 dagen te laat", not "249 days overdue"
