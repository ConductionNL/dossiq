## MODIFIED Requirements

### Requirement: The unreachable close form is retired once this one works (REQ-TPL-08)

#### Scenario: the picker has one home, and it is reachable

- **WHEN** the retirement has landed
- **THEN** the close form a handler reaches (`CaseLifecycleMenuDialog`) SHALL offer the result template as a template input among the transition's fields
- **AND** no component in `src/` SHALL be left that mounts `TemplatePicker`, because none exists any more
