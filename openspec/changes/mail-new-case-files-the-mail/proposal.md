# A case made from a mail keeps the mail and its attachments

## Why

Ruben (2 Dec 2026, CASE EMAIL FIRST, for the workspace-demo README): a mail in Nextcloud Mail becomes a case, and the mail and its attachments are filed on it. Today OpenRegister's Mail panel opens dossiq's own New case dialog (friendly-case-create-form REQ-FCF-011) and then connects the mail to the case, but the case holds only that link: the message and its attachments stay in the mailbox. When the mailbox is cleaned up or the handler leaves, the case has lost its source.

## What changes

- When dossiq's New case dialog, opened from a mail, creates a case, dossiq files the mail on it before handing the case back to the panel: the message itself as an `.eml` named after its subject, and each attachment under its own name.
- The files go through OpenRegister's file upload for the case object, the same route the Mail panel uses for a dropped attachment, so they land in the case's folder and show as the case's documents.
- Everything is read from Mail's own API as the signed-in user (`/apps/mail/api/messages/{id}` and its `export`), so nothing is filed that the person could not open.
- When filing fails the case stays, the panel still connects the mail, and the person is told the mail could not be saved on the case.

## Not in this change

- Filing a mail on an EXISTING case from the Mail panel (flow b of CASE EMAIL FIRST): the panel's link action does not call dossiq today; that is its own change.

## Impact

- `src/mailCreateDialog/fileMailOnCase.js` (new), `src/mailCreateDialog/openNewCaseDialog.js`.
- Delta on `case-email-integration`.
