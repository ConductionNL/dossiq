# Tasks: file-a-mail-on-an-existing-case

### Task 1: A mail connected to a case is filed on it
- **spec_ref**: `openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md#requirement-a-mail-connected-to-a-case-from-nextcloud-mail-is-filed-on-it`
- **files**: `lib/Listener/CaseMailConnectedListener.php`, `lib/Listener/Registrar/CaseLinkListenerRegistrar.php`, `lib/Service/Email/ConnectedMailFiling.php`
- [x] A listener on `ObjectUpdatedEvent` files each mail id the save added to a case, as the signed-in user; test `tests/Unit/Listener/CaseMailConnectedListenerTest.php`
- [x] The message (`.eml`, type `E-mail`) and each attachment (type `Bijlage`) become incoming documents through `CaseDocumentsService::uploadDocument()`; test `tests/Unit/Service/Email/ConnectedMailFilingTest.php`

### Task 2: The message is read as the person who connected it
- **spec_ref**: `openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md#requirement-a-mail-connected-to-a-case-from-nextcloud-mail-is-filed-on-it`
- **files**: `lib/Service/Email/MailGatewayInterface.php`, `lib/Service/Email/NextcloudMailGateway.php`, `lib/Service/Email/ConnectedMessageReader.php`, `tests/Support/FakeMailGateway.php`
- [x] `connectedMessage()` reads the source and the attachments' bytes only for the person's own account, message and folder; test `tests/Unit/Service/Email/ConnectedMailFilingTest.php::testTheReaderReadsOnlyThePersonsOwnMail`

### Task 3: Live
- [x] Sandbox (NC 34.0.6, PostgreSQL 16, php -S, OpenRegister main e0d6bfc1, Nextcloud Mail 5.13.4, GreenMail 2.1.5 standalone, `dossiq:demo:seed`): in Mail, the mail "Aanvulling op mijn vergunningaanvraag" (attachment bouwtekening.pdf) is connected to case 2026-4836 from the Connections panel by searching "geluidsoverlast"; the case dossier then lists `E-mail: Aanvulling op mijn vergunningaanvraag.eml (incoming)` and `Bijlage: bouwtekening.pdf (incoming)` (Playwright, 2 Dec 2026).
