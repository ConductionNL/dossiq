## ADDED Requirements

### Requirement: Every clock on a case is a term instance (REQ-TERM-ONE-01)

A deadline a case runs against SHALL be a `deadlineInstance` bound from a `deadlineDefinition` of its case type and
measured by one OpenRegister FlowTimer armed by the term core. No procedure SHALL compute a case deadline or arm a
deadline timer of its own. A definition MAY declare `whenCase`, a map of case properties to required values; a
definition whose `whenCase` holds SHALL be preferred over one without it, and one whose `whenCase` does not hold SHALL
NOT be a candidate.

#### Scenario: A regular DSO application runs the eight-week term

- **GIVEN** the `vth` package with an 8-week definition and a 6-month definition with `whenCase.procedureType` `uitgebreide`
- **WHEN** a DSO intake creates a case with `procedureType` `reguliere`, submitted 2 March 2027
- **THEN** the case SHALL have one statutory term instance ending 28 April 2027 (the term counts from the day after receipt)
- **AND** no timer with subject `<case>:dso` SHALL exist

#### Scenario: An extended DSO application runs the six-month term

- **GIVEN** the same package
- **WHEN** a DSO intake creates a case with `procedureType` `uitgebreide`
- **THEN** the case's statutory term instance SHALL come from the 6-month definition
- **AND** the case page's term card SHALL name the condition that chose it

#### Scenario: An open DSO case from before is re-bound once

- **GIVEN** an open DSO case with a `deadlineDate` computed in working days and a running `<case>:dso` timer
- **WHEN** the repair step runs
- **THEN** the case SHALL have a statutory term instance and its DSO timer SHALL be cancelled
- **AND** when the date moved, a `termijnGebeurtenis` of type `rebound` SHALL record the old and the new date

### Requirement: What happens when a remedy term expires is declared (REQ-TERM-ONE-02)

A case type's remedy declaration MAY carry `onExpiry`, a list of acts from a closed set. When the remedy instance of a
decision breaches, the term core SHALL run the declared acts for that decision. An objection lodged within the term
SHALL complete the remedy instance, so no act runs.

#### Scenario: A decision nobody objected to is archived

- **GIVEN** a case type whose remedy declares `onExpiry: ["archiveDecision"]`
- **AND** a decision sent on 1 March 2027 with a six-week remedy term
- **WHEN** the term runs out without an objection
- **THEN** the decision SHALL move to `archived` through its lifecycle, the day after the term's last day

#### Scenario: An objection in time keeps the decision open

- **GIVEN** the same decision
- **WHEN** an objection is lodged on 2 April 2027
- **THEN** the remedy instance SHALL be completed and the decision SHALL NOT be archived

### Requirement: A transition can refuse once a term ran out (REQ-TERM-ONE-03)

A lifecycle transition MAY require `dossiq.termNotExceeded` with a term kind. The guard SHALL refuse the transition when
the case's running instance of that kind is `exceeded` and no extension was recorded after the breach, and SHALL allow
it otherwise.

#### Scenario: A late objection decision is refused

- **GIVEN** the `bezwaar-beroep` package declaring the guard on `beslissen` with kind `statutory`
- **AND** a bezwaar case whose statutory term is exceeded
- **WHEN** a handler decides it
- **THEN** the transition SHALL be refused with the guard's message

#### Scenario: An extension after the breach lets it through

- **GIVEN** the same case with a verdaging recorded after the breach
- **WHEN** a handler decides it
- **THEN** the transition SHALL be allowed
