# case-email-integration Delta: file-a-mail-on-an-existing-case

**Status**: proposed
**Scope**: dossiq
**OpenSpec changes**:

- [file-a-mail-on-an-existing-case](../../)

## ADDED Requirements

### Requirement: A mail connected to a case from Nextcloud Mail is filed on it

When a save adds a mail to a case's linked mail ids (OpenRegister's Mail panel
connects a mail as `<accountId>/<messageId>`), dossiq SHALL file that mail on
the case after the save: the message itself as an `.eml` document of type
`E-mail` and each attachment as a document of type `Bijlage`, both incoming,
each with its file in the case's folder and its join to the case. The sender
SHALL be the documents' correspondent when a party of the case holds that
address. The message SHALL be read as the person who connected it, from their
own account, message and folder only. Filing SHALL NOT block or undo the
connection, and a mail the case already had SHALL NOT be filed again.

#### Scenario: A handler files a mail with its attachment on an existing case
@e2e exclude needs Nextcloud Mail and an IMAP server; proven by the sandbox Playwright run in tasks.md Task 3 and by tests/Unit/Service/Email/ConnectedMailFilingTest.php

- **GIVEN** a mail "Aanvulling op mijn vergunningaanvraag" with the attachment bouwtekening.pdf in the handler's own Mail account
- **AND** case 2026-4836 the handler may update
- **WHEN** the handler connects the mail to the case from the Mail panel
- **THEN** the case's dossier SHALL list "Aanvulling op mijn vergunningaanvraag.eml" as an incoming `E-mail`
- **AND** it SHALL list "bouwtekening.pdf" as an incoming `Bijlage`

#### Scenario: Somebody else's mail files nothing
@e2e exclude an authorization branch below the UI; covered by ConnectedMailFilingTest::testAMailThePersonMayNotReadFilesNothing and ::testTheReaderReadsOnlyThePersonsOwnMail

- **GIVEN** a reference naming a mail account or message that is not the signed-in person's
- **WHEN** it is connected to a case
- **THEN** no document SHALL be written on the case

#### Scenario: A mail already on the case is not filed again
@e2e exclude a save-diff branch; covered by CaseMailConnectedListenerTest::testNothingElseIsFiled

- **GIVEN** a case that already carries mail `7/42`
- **WHEN** the case is saved again with the same mail ids
- **THEN** nothing SHALL be filed
