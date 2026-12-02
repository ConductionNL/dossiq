## ADDED Requirements

### Requirement: An accepted inbound mail is filed on its case as the message itself

When the shared-mailbox intake accepts a message for a case, the system SHALL file the message's raw source on that
case as an incoming document of type `E-mail` named after its subject (`<subject>.eml`, format `message/rfc822`), with
the party holding the From address as its sender, through the same writer the Documents tab uses. The `caseDocument`
row the archive keeps SHALL link that document. A message without a source SHALL write no `caseDocument` row.

@e2e exclude The intake is a headless background job reading a live IMAP mailbox; covered by PHPUnit and the live
task of this change.

#### Scenario: a reply naming its case lands in the dossier
- GIVEN a case `2026-000142` and a message in the intake mailbox with subject `Re: [ZAAK-2026-000142] Aanvulling`
- WHEN `InboundEmailJob` runs and accepts the message for that case
- THEN the case's dossier lists `Re [ZAAK-2026-000142] Aanvulling.eml` as an incoming `E-mail` document
- AND the archive's `caseDocument` row for the message names that document

#### Scenario: a message without its source writes nothing the schema refuses
- GIVEN the Mail app returns no source for an accepted message
- WHEN the archive files it
- THEN no `caseDocument` row is written, a warning is logged and the archive answers `pdfStatus: skipped`
