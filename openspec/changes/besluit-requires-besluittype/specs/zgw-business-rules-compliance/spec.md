## MODIFIED Requirements

### Requirement: ZgwBrcRulesService SHALL enforce BRC besluit validation rules

#### Scenario: Reject besluit Create without required besluittype
- **WHEN** `rulesBesluitenCreate()` receives a body whose `besluittype` is missing or empty
- **THEN** it SHALL return an `invalidParams` entry with `code: required` and `name: besluittype`, and the API SHALL answer 400
