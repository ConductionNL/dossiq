# case-types Delta

## ADDED Requirements

### Requirement: A message template goes out on its moment

When a case reaches the `moment` of an active message template of its case type, the system SHALL send that template
to the applicant through the template's `channel`, once per case, template, moment and occurrence, and SHALL file the
sent message on the case. A template without a moment SHALL only be sent by hand. The moments case-received,
information-requested and term-extended SHALL keep their own statutory letter (the acknowledgement of receipt, the
request for information, the extension notice) and SHALL NOT send a template beside it. The channels email and
mailbox-then-email, and a template without a channel, SHALL go by e-mail; mailbox, portal and post SHALL NOT be sent
automatically until they have a transport. A template of message category case-update SHALL NOT reach an applicant
who opted out; besluit and statutory templates SHALL.

#### Scenario: A status change

- **GIVEN** a case type whose template "Status gewijzigd" has moment status-changed and channel email
- **AND** a case of that type with an applicant address
- **WHEN** the case moves to another status
- **THEN** the applicant is sent the template once for that status entry
- **AND** the case lists it as an outgoing message

#### Scenario: The close and a decision

- **GIVEN** templates on case-closed and decision-made
- **WHEN** the case moves onto a final status, or a decision is added to the case
- **THEN** the case-closed template goes out once, and the decision-made template once per decision

#### Scenario: A moment with its own letter

- **GIVEN** a template on case-received
- **WHEN** a case of that type is created
- **THEN** only the acknowledgement of receipt goes out, not the template beside it

#### Scenario: The shipped templates say what kind of mail they are

- **GIVEN** the shipped templates Ontvangstbevestiging, Informatieverzoek and Besluit
- **THEN** Ontvangstbevestiging and Informatieverzoek are of message category statutory and Besluit of besluit
- **AND** the Besluit template reaches an applicant who opted out, and goes out while the opt-out cannot be asked
