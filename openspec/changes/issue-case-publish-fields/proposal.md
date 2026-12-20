# The Issue case type carries the fields for publishing a case as a new issue

## Why

Ruben, 20 Dec 2026: all of Jira first loads into a local instance as Issue cases. Ruben decides there where each issue goes, and integriq publishes the case as a new GitHub issue (integriq change `case-publish-to-github`, REQ-ITS-010, ConductionNL/integriq#4934). Every published text first passes integriq's outbound content guard; a hit sends the case to review with a redacted proposal. The case needs somewhere to keep where it goes, where it stands, and the proposal a reviewer approves.

## What changes

- Package `conduction-issues`: four new fields on case type `conduction-issue`.

| Field | Type | Values |
|---|---|---|
| `publishTarget` | string | `<owner>/<repo>`, `private:<repo>`, or `archive` (never publish) |
| `publicatieStatus` | enum | nog-niet, klaar, review-nodig, gepubliceerd |
| `publicatieVoorstel` | json | the guard's redacted title and body, for review |
| `publicatieGoedgekeurd` | boolean | a reviewer approved the proposal; only then is it published |

- Publishing is a separate track from the case's own statuses (Nieuw … Gesloten): an issue can be in progress and already published, so it is a field, not a workflow status.
- Ids are uuid5 values in the package namespace (`scripts/packages/seed-to-package.py`), so a reinstall stays idempotent.
- The "Publish to GitHub" action and a filter view "klaar / review-nodig" follow in their own PR once integriq's publish endpoint exists.

## Impact

Configuration only. An installed package gains the fields on reinstall (`occ dossiq:package:install conduction-issues`). Existing cases keep their values.
