# Tasks: inbound-mail-files-the-message-on-its-case

### Task 1: The intake files the accepted message as a document
- **spec_ref**: `openspec/changes/inbound-mail-files-the-message-on-its-case/specs/case-email-integration/spec.md#requirement-an-accepted-inbound-mail-is-filed-on-its-case-as-the-message-itself`
- **files**: `lib/Service/Email/InboundMessageDocument.php`, `lib/Service/Email/MailDocumentNames.php` (shared with `ConnectedMailFiling`), `lib/Service/EmailArchivalService.php`, `lib/Service/Email/InboundMailIntake.php`
- [x] `InboundMessageDocument::file()` uploads the source as `<subject>.eml`, type `E-mail`, direction incoming, with the sender party; test `tests/Unit/Service/Email/InboundMessageDocumentTest.php`, `tests/Unit/Service/Email/MailDocumentNamesTest.php`
- [x] `EmailArchivalService::archiveLinkedEmail()` files the message first and links it as the row's `document`; without a source it writes no row; tests `tests/Unit/Service/Email/InboundSenderIsAPartyTest.php`, `tests/Unit/BackgroundJob/InboundEmailJobServiceAccountTest.php`
- [x] The intake passes the message source to the archive; test `tests/Unit/Service/Email/InboundMailIntakeTest.php::testTheArchiveReceivesTheMessageSource`

### Task 2: Live
- [ ] Sandbox with GreenMail and Nextcloud Mail 5.13.4: a mail with `[<case number>]` in its subject in the intake mailbox; after `InboundEmailJob` runs, the case dossier lists `<subject>.eml` as an incoming E-mail document.
