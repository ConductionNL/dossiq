# Tasks

- [x] `fileMailOnCase.js`: read the message from Mail's API, download its `.eml` export and each attachment, upload them in one multipart call to OpenRegister's `files-multipart` for the case.
- [x] `openNewCaseDialog.js`: file the mail on the created case before resolving; a failure warns and keeps the case.
- [x] Vitest: file name, case target, the files sent, and the warning on failure.
- [x] Dutch translation of the warning.
- [x] Live: GreenMail inbox with a mail with an attachment, Nextcloud Mail 5.13.4, OpenRegister panel: New case from this mail creates the case and the case's folder holds the `.eml` and the attachment (Playwright proof).
  - `tests/e2e/mail-to-case.spec.ts` 2/2, three runs in a row (4 Dec 2026): NC 34.0.6 + PostgreSQL 16, OpenRegister main 32461c75, dossiq development, Mail 5.13.4, GreenMail 2.1.5. Flow (a) finds exactly one `.eml` and one `bouwtekening` attachment in the new case's dossier, so the server-side filing and this change's client-side filing do not both land.
