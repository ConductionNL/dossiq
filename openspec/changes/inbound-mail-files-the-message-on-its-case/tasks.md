# Tasks: inbound-mail-files-the-message-on-its-case

### Task 1: The intake files the accepted message as a document
- **spec_ref**: `openspec/changes/inbound-mail-files-the-message-on-its-case/specs/case-email-integration/spec.md#requirement-an-accepted-inbound-mail-is-filed-on-its-case-as-the-message-itself`
- **files**: `lib/Service/Email/InboundMessageDocument.php`, `lib/Service/Email/MailDocumentNames.php` (shared with `ConnectedMailFiling`), `lib/Service/EmailArchivalService.php`, `lib/Service/Email/InboundMailIntake.php`
- [x] `InboundMessageDocument::file()` uploads the source as `<subject>.eml`, type `E-mail`, direction incoming, with the sender party; test `tests/Unit/Service/Email/InboundMessageDocumentTest.php`, `tests/Unit/Service/Email/MailDocumentNamesTest.php`
- [x] `EmailArchivalService::archiveLinkedEmail()` files the message first and links it as the row's `document` (its OpenRegister address, a URI ending in the id, `InformatieobjectAddress`, since the schema's `document` is `format: uri`); without a source it writes no row; tests `tests/Unit/Service/Email/InboundSenderIsAPartyTest.php`, `tests/Unit/BackgroundJob/InboundEmailJobServiceAccountTest.php`, `tests/Unit/Service/CaseDocuments/InformatieobjectAddressTest.php`
- [x] The intake passes the message source to the archive; test `tests/Unit/Service/Email/InboundMailIntakeTest.php::testTheArchiveReceivesTheMessageSource`

### Task 2: Live
- [x] Sandbox with GreenMail and Nextcloud Mail 5.13.4: a mail with `[<case number>]` in its subject in the intake mailbox; after `InboundEmailJob` runs, the case dossier lists `<subject>.eml` as an incoming E-mail document.
  - 2 Dec 2026: NC 34.0.6, PostgreSQL 16, OpenRegister main c7e43a03, Mail 5.13.4, GreenMail 2.1.5 standalone, `dossiq:demo:seed`, intake account `zaken@gemeente.nl`, service account `dossiq-bot`. Replies tagged `[ZAAK-2026-4832]`, `[ZAAK-2026-4833]` and `[ZAAK-2026-4854]` were filed by `InboundEmailJob` as incoming `E-mail` `.eml` documents joined to their cases, and the archive row links each by address; case 2026-4854's Files tab (Playwright) lists `Re [ZAAK-2026-4854] Aanvulling met foto's.eml`. Before the fix every one was refused ("required property (document) is missing", then "should match format 'uri'").
