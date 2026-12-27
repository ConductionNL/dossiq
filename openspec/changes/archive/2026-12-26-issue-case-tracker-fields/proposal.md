# The Issue case type carries the fields an issue-tracker sync fills

## Why

integriq change `issue-tracker-sync` (ConductionNL/integriq#4914) keeps GitHub issues and Issue cases in sync in both directions. The case needs somewhere to keep what the issue says: its repository, its number and link, its state in the tracker, its labels, who it is assigned to and its milestone. Procedures are configuration, so these are fields of the case type in package `conduction-issues`, with no new code.

## What changes

- Package `conduction-issues`: seven new fields on case type `conduction-issue`.

| Field | Type | Values |
|---|---|---|
| `repository` | string | the issue's repository, owner/name |
| `issueNummer` | integer | the issue's number in the repository |
| `issueUrl` | string | the link to the issue |
| `trackerStatus` | enum | open, gesloten |
| `labels` | array | the issue's labels |
| `toegewezen` | array | the assignees, as Nextcloud users or tracker logins |
| `mijlpaal` | string | the issue's milestone |

- `externeSleutel` stays the external key; the sync writes the issue URL into it, so search finds the case by its issue.
- Ids are uuid5 values in the package namespace (`scripts/packages/seed-to-package.py`), so a reinstall stays idempotent.

## Impact

Configuration only. An installed package gains the fields on reinstall (`occ dossiq:package:install conduction-issues`). Existing cases keep their values.
