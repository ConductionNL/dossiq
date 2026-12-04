# case-types Delta

## ADDED Requirements

### Requirement: A message template goes out on its moment

When a case reaches the `moment` of an active message template of its case type, the system SHALL send that template
to the applicant through the template's `channel`, once per case and moment, and SHALL file the sent message on the
case. A template without a moment SHALL only be sent by hand.

#### Scenario: The acknowledgement on creation

- **GIVEN** a case type whose template "Ontvangstbevestiging" has moment case-received and channel email
- **WHEN** a case of that type is created with an applicant e-mail address
- **THEN** the applicant is sent the acknowledgement once
- **AND** the case lists it as an outgoing message
