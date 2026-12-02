# Proposal: file-a-mail-on-an-existing-case

## Why

CASE EMAIL FIRST (Ruben, 2 Dec 2026): a mail in Nextcloud Mail becomes part of a case, for the workspace-demo README. The minimum has two flows: (a) make a case from a mail and file the mail and its attachments to it, (b) file a mail to an existing case. This change is flow (b).

The entry point already exists. OpenRegister's Mail panel ("Connections", injected on Mail's page) offers every schema that lists `mail` among its linked types, and dossiq's `case` does. A handler opens the mail, searches the case by number or words and picks it; the panel writes `<accountId>/<messageId>` to the case's linked `mail` ids. The case's Mail tab then shows the mail.

What does not happen is the filing. The mail is a link to a message in somebody's mailbox: it is not in the case's dossier, its attachments are not documents of the case, and the case's record of what came in is incomplete. The "Add to case" button on each attachment adds one attachment by hand, as a plain file without a document record.

## What changes

- When a save adds a mail id to a case, dossiq files that mail on the case, after the save: the message itself (`<subject>.eml`, type `E-mail`) and each attachment (type `Bijlage`) become incoming documents of the case, through the same writer as an upload on the Documents tab (a file in the case's folder, a document record, its join to the case). The sender is the document's correspondent when a party of the case holds that address.
- The message is read as the person who connected it: Mail's own per-user lookup, an account that is theirs and a folder of that account. A reference naming somebody else's mail files nothing.
- Filing never blocks or undoes the connection. A file that cannot be written is logged and the rest are still filed.
- Flow (a) connects the new case the same way (the panel creates the case, then connects the mail), so it gets the same filing without code of its own.

## Impact

- `lib/Listener/CaseMailConnectedListener.php` (new), registered in `lib/Listener/Registrar/CaseLinkListenerRegistrar.php` on `ObjectUpdatedEvent`.
- `lib/Service/Email/ConnectedMailFiling.php` (new): one connected mail onto its case.
- `lib/Service/Email/ConnectedMessageReader.php` (new) and `MailGatewayInterface::connectedMessage()`: the message, its source and its attachments' bytes, read through `NextcloudMailGateway`, which stays the one file naming Mail (design D-1).
- No OpenRegister or nextcloud-vue change; pipelinq can file a mail on a lead or ticket the same way, on its own schema.
