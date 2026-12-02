# Design: file-a-mail-on-an-existing-case

## Where filing hooks in

The Mail panel connects a mail with `POST /api/objects/{uuid}/_linked/mail {id: "<accountId>/<messageId>"}`. OpenRegister's `LinkedEntityService::addLink()` checks the caller may update the object, appends the id and saves through the magic mapper, which dispatches `ObjectUpdatedEvent` with the stored object as the old one. So a listener sees exactly which ids the save added: `new.mail - old.mail`.

Hooking there rather than adding a dossiq button to the panel keeps one entry point in Mail for every app that offers a schema (pipelinq's leads and tickets included), and the "New case from this mail" flow files through the same path because the panel connects the case it just created.

The panel also writes an `email_links` row (`POST .../emails`); that table carries no event and is not used for filing.

## Reading the message

`NextcloudMailGateway::connectedMessage(userId, accountId, messageId)`:

1. The account must belong to `userId` (`Account::getUserId()`); `AccountService::findById()` alone does not check that.
2. `MailManager::getMessage(userId, id)` only finds a message in that user's mailboxes.
3. Its folder (`getMailbox(userId, mailboxId)`) must belong to the account named.
4. The source comes from `getSource()` (through `MailSourceReader`, Mail 4 and 5), the attachments with their bytes from `getMailAttachments(Account, Mailbox, Message)`.

The headers (subject, from, to, date, Message-ID) are parsed from the source with `iconv_mime_decode_headers`, so nothing depends on the shape of Mail's entities beyond the getters above.

## Writing the documents

`CaseDocumentsService::uploadDocument()` is the one writer that makes a file, an informatieobject and the case join in one step, as the Documents tab does. It requires a document type: `E-mail` for the message and `Bijlage` for attachments, resolved against the case type catalogue by name (`DocumentTypeResolver`), and kept as the name when the catalogue has no such row (as `PaperLetter` does with `Brief`).

`EmailArchivalService::archiveLinkedEmail()`, which the intake calls, writes a `caseDocument` join without a `document`, which the schema refuses ("The required property (document) is missing"). It is not used here; fixing it for the intake is out of this change.

## What is not done

- A mail removed from a case keeps its filed documents: they are the case's record of what came in.
- Connecting the same mail again after removing it files it again.
- The panel's "Add to case" button on an attachment still adds that attachment as a plain file; with this change it is no longer needed for a connected mail.
