# An accepted inbound mail is filed on its case as the message itself

## Why
The shared-mailbox intake (`InboundEmailJob` -> `InboundMailIntake`) files every accepted message on its case through
`EmailArchivalService::archiveLinkedEmail()`. That writes a `caseDocument` row without a `document`, and the
`caseDocument` schema requires one, so OpenRegister refuses the save ("The required property (document) is missing").
The refusal is logged and swallowed: the intake reports the message as filed on the case, and the case holds nothing.
Found live while building `file-a-mail-on-an-existing-case` (CASE EMAIL work, 2 Dec 2026).

## What changes
- The intake hands the message's raw source to the archive together with its headers.
- `EmailArchivalService` first files that source on the case as an incoming `E-mail` document (`<subject>.eml`,
  `message/rfc822`, sender = the party holding the From address) through `CaseDocumentsService::uploadDocument()`, the
  writer the Documents tab uses, so the handler finds the message in the dossier. The `caseDocument` row then links that
  document, which the schema requires.
- A message without a source has nothing to link: no row is written (the schema would refuse it), a warning is logged
  and the archive answers `pdfStatus: skipped`.

Nothing changes for the PDF retry path (`markFailed`, `listFailedArchivals`): it reads the same rows.
