# Tasks

- [x] `fileMailOnCase.js`: read the message from Mail's API, download its `.eml` export and each attachment, upload them in one multipart call to OpenRegister's `files-multipart` for the case.
- [x] `openNewCaseDialog.js`: file the mail on the created case before resolving; a failure warns and keeps the case.
- [x] Vitest: file name, case target, the files sent, and the warning on failure.
- [x] Dutch translation of the warning.
- [ ] Live: GreenMail inbox with a mail with an attachment, Nextcloud Mail 5.13.4, OpenRegister panel: New case from this mail creates the case and the case's folder holds the `.eml` and the attachment (Playwright proof).
