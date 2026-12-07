# portal-contribution

## ADDED Requirements

### Requirement: A case hands the portal the appointments marked for the resident

The case collection MUST declare `appointments` with provider `caseAppointments`. The provider MUST
answer, for a case the portal proved is the resident's, the calendar events linked to that case that
carry public words, as `{title, location, start, end}` earliest first, in those public words. An event
without public words MUST NOT be answered. Without OpenRegister's reader, or when the read fails, the
answer MUST be empty.

#### Scenario: a public appointment

- GIVEN a case with a linked event whose public summary is "Identiteitscontrole"
- WHEN the portal asks `caseAppointments` for that case
- THEN it gets one appointment titled "Identiteitscontrole" with its start, end and public location

#### Scenario: an internal appointment

- GIVEN a case with a linked event without public words
- WHEN the portal asks `caseAppointments`
- THEN the answer is empty
