## MODIFIED Requirements

### Requirement: A transition writes an object in a register

A transition's `automaticActions` SHALL accept the action type `writeObject`, whose config is OpenRegister's
object-write config (`register`, `schema`, `operation`, `match`, `fields` and its other keys). The action SHALL run
OpenRegister's `openregister.object-write` node on the case, with the case's answers available as `answers.<name>`,
as the user who made the move. An answer stored as JSON list or map text SHALL be available as that list or map.

#### Scenario: Answers are addressed by name

- **WHEN** the case's `properties` list holds `{"name": "handelsnamen", "value": ["A", "B"]}`
- **THEN** `{{answers.handelsnamen}}` SHALL resolve to the list `["A", "B"]`

#### Scenario: A multi-value answer stored as JSON text is a list

- **GIVEN** the edit form stored the trade names as `{"name": "handelsnamen", "value": "[\"Bakkerij De Gouden Korst\",\"De Gouden Korst Banket\"]"}`
- **WHEN** the transition's `writeObject` action runs
- **THEN** `{{answers.handelsnamen}}` SHALL resolve to the list `["Bakkerij De Gouden Korst", "De Gouden Korst Banket"]`

#### Scenario: Other text stays text

- **WHEN** an answer's value is `12`, `true`, `"x"` or `[let op] geen JSON`
- **THEN** `{{answers.<name>}}` SHALL resolve to that text unchanged
