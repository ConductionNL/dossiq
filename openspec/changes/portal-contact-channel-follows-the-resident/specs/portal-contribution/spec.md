## ADDED Requirements

### Requirement: A resident's contact channel from the portal reaches their running cases (REQ-PORTAL-016)
When portaliq raises `PortalContactDetailsChangedEvent`, dossiq MUST set
`communicationChannel` on every case of that portal subject that has not
ended to the matching dossiq channel (`portal`, `email` or `post`), and MUST
record the change on each case's timeline. For `phone` it MUST leave the
channel unchanged and record the preference on the timeline. It MUST NOT
fail portaliq's request.

#### Scenario: A resident asks for letters by post
- **GIVEN** a resident with one running and one ended dossiq case
- **WHEN** they choose "By post" as their contact channel in the portal
- **THEN** the running case MUST carry `communicationChannel: post` and a timeline entry saying so
- **AND** the ended case MUST be unchanged

#### Scenario: A resident asks to be phoned
- **GIVEN** the same resident
- **WHEN** they choose "By phone"
- **THEN** the running case's channel MUST stay as it was and the handler MUST see "The applicant prefers to be phoned." on its timeline

### Requirement: A case's communication channel is a slug, mapped at every boundary (REQ-PORTAL-017)

`case.communicationChannel` MUST hold one of the slugs `email`, `portal`, `post`, `website`, `zgw-api`, or nothing. Every writer that receives another value MUST map it before the write: the ZGW Zaken API maps a `communicatiekanaal` URL to the slug an administrator configured for that URL, else `zgw-api`, so no zaak is refused for its channel; channel intake maps known words to their slug and writes no channel for a word that names none. The value the case arrived as MUST be kept in `communicationChannelSource`, and a zaak read MUST answer with that URL. A repair step MUST convert every stored value outside the slugs the same way, once, and name each converted case in the log.

#### Scenario: A zaak with a channel URL is accepted

- **GIVEN** a ZGW client creating a zaak with `communicatiekanaal` `https://referentielijsten.example/api/v1/communicatiekanalen/1`, a URL no administrator mapped
- **WHEN** dossiq writes the case
- **THEN** the case holds `communicationChannel: zgw-api` and `communicationChannelSource` holds the URL
- **AND** reading the zaak back answers with that same URL
- @e2e exclude ZGW API boundary, covered by PHPUnit `ZgwCommunicationChannelBoundaryTest` and `CommunicationChannelTest`

#### Scenario: Stored values are converted once

- **GIVEN** a case holding `Brief` and a case holding a ZGW URL from before the enum
- **WHEN** the upgrade runs
- **THEN** the first holds `post` and the second `zgw-api`, each with its old value in `communicationChannelSource`, and the step does not run again
- @e2e exclude repair step, covered by PHPUnit `NormaliseCommunicationChannelValuesTest`

### Requirement: A notice to a requester who asked for post becomes a print-and-post task (REQ-PORTAL-018)

When a requester notice is sent for a case whose `communicationChannel` is `post`, dossiq MUST try paper before every other channel: it MUST render the notice as a letter PDF through Filinq, file that letter in the case dossier as an outgoing document, and write a print-and-post task on the case for its handler (the case's assignee and team), naming the letter in the task. The notice's record on the case MUST name the channel `post` and the task (`print-task:<task id>`). Dossiq MUST NOT call an external system to post the letter (decision 28 Nov 2026, 'By post' contact channel, option a). A letter that cannot be made, or a task that cannot be written, MUST be recorded as that channel's refusal and the notice MUST fall through to the next channel. A notice sent twice with the same dedupe key MUST NOT write a second task.

#### Scenario: The acknowledgement of a resident who chose post

- **GIVEN** a running case with `communicationChannel: post`
- **WHEN** its acknowledgement of receipt is sent
- **THEN** a letter PDF of the acknowledgement is filed on the case and the handler has an open task "Print and post: <subject>" on the case
- **AND** the case's outbound communications record the acknowledgement as sent through `post` with that task's id
- @e2e exclude transport wiring, covered by PHPUnit `PaperPostChannelTest` and `RequesterNoticeSenderPaperPostTest`

#### Scenario: Without Filinq the notice still reaches the requester

- **GIVEN** the same case on an instance without Filinq
- **WHEN** the acknowledgement is sent
- **THEN** the `post` channel is recorded as tried with reason code `paper-post-no-letter`
- **AND** the acknowledgement goes out through the next channel that takes it
- @e2e exclude transport wiring, covered by PHPUnit `RequesterNoticeSenderPaperPostTest`
