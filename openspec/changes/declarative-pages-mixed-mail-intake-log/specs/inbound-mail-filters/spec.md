## ADDED Requirements

### Requirement: The intake log is a manifest index page over the intake-log endpoint

The intake log page SHALL be declared as an index page in the manifest, reading the intake-log endpoint of the app and not the generic object endpoint, so that the intake-role check of that endpoint still decides who reads the originals of received mail.

#### Scenario: a reader without the intake role sees a refusal, not an empty log

- **GIVEN** a signed-in user who is not in the intake group
- **WHEN** they open the mail intake log
- **THEN** the endpoint answers 403 and the page shows that they do not have the intake role, and no row

#### Scenario: a held message is released from its row

- **GIVEN** an entry whose outcome is quarantined
- **WHEN** the reader looks at its row
- **THEN** Release is offered there and on no entry with another outcome

#### Scenario: a wrong junk verdict is corrected from its row

- **GIVEN** an entry that a junk rule decided
- **WHEN** the reader chooses Not junk
- **THEN** the message goes back through the pipeline

#### Scenario: a message is linked to a case from any entry

- **GIVEN** any entry of the log
- **WHEN** the reader chooses Link to case
- **THEN** the link dialog opens for that entry
