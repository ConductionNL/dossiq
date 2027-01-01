## Why

The mail intake log was a hand-written page (`MailIntakeLogView`), declared `type: custom` because the intake-role check lives in `MailIntakeController`. The manifest's `endpoint` index source reads an app's own endpoint and shows a 403 as a refusal, so the role check is kept and the page can be manifest config over the shared index page.

## What changes

- `MailIntakeLog` in `src/manifest.d/37-mail-intake.json` becomes a `type: index` page over `/apps/dossiq/api/mail-intake/log`.
- Search by sender and the outcome filter go to the endpoint as query parameters. The filter order is the page's note. A 403 shows the refusal text.
- The four sender checks are badge columns. Release, Not junk and Link to case are row actions; Link to case opens the existing `LinkToCaseDialog`.
- `MailIntakeLogView`, `MailIntakeFileOnCaseDialog` and their specs are deleted, and the page leaves the recorded custom-page exceptions (ADR 0003).

## Out of scope

- Other pages that are still `type: custom`.
