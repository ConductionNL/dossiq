# Bug, Wens, Vraag and Taak as case types

## Why

Conduction's issues came from Jira and GitHub as one case type, Issue, with the kind of issue in a field `type`. Ruben decided on 28 Dec 2026 that each kind is a case type of its own, so the case list shows bugs, wishes, questions and tasks apart, and integriq maps a Jira or GitHub issue type straight onto a case type. In the same decision: an issue's fields are zaakeigenschappen (`propertyDefinition` rows), `component` is a typed choice, the triage fields are filters, the sections a GitHub story issue carries get a field, and the planning fields stay until planninq takes them over. Story: ConductionNL/dossiq#10856.

## What changes

- Package `conduction-issues` 1.3.0 ships case types Taak (`conduction-taak`), Bug (`conduction-bug`), Wens (`conduction-wens`) and Vraag (`conduction-vraag`). Each has the statuses, results, roles, flow and fields of Issue, written out per type: dossiq's `parentCaseType` shares statuses and results, but the workflow engine reads a type's own flow and the case form and the list filters read a type's own fields, so a child type would run without moves or fields.
- Ids follow the package scheme (uuid5 in the package namespace of `scripts/packages/seed-to-package.py`, `conduction-issues/<kind>/<type>/<name>`):

| Case type | Identifier | Id |
|---|---|---|
| Taak | `conduction-taak` | `d38663fc-6869-5748-95ed-b0ba11d79186` |
| Bug | `conduction-bug` | `8e7b10a0-a178-599c-a996-dc27f51958d3` |
| Wens | `conduction-wens` | `4e67e4da-2c88-5260-8211-4cb03f438648` |
| Vraag | `conduction-vraag` | `3ded704c-3a9b-5a22-b963-0934cf4c404e` |

- Issue (`conduction-issue`) stays for the cases that already use it, and Epic stays the parent type. Issue keeps `type`: nothing reads it, but the existing cases carry it and integriq's `jira-issue-to-case` still writes it. It is marked deprecated and is a filter until those cases move. The four new types do not have it.
- `component` becomes an enum of Conduction's app ids (the swept apps of `fleet-apps.json`, plus `nextcloud-vue` and `overig`) on Issue, the four new types, Epic and Beheermelding. `component`, `prioriteit` and `trackerStatus` get `filterable: true`.
- New fields on Issue and the four new types, the ones integriq's `github-story-to-case` writes (`storySections`, `storyTasksProperty`): `definitionOfDone` (string), `specificatie` (string, since a story's Spec section is a path or Markdown link rather than a bare URL), `branch` (string) and `taken` (json).
- `sprint`, `mijlpaal`, `schatting`, `tshirt` and `labels` stay, with a description that starts with "Verouderd:" and names where each goes (planninq iteration, release and task estimate; the case's tags). The `propertyDefinition` schema has no deprecated flag, so the description carries it.
- `x-index` on Issue and the four new types: identifier, title, status, assignee, days in status and deadline, ordered by deadline.

## Impact

Configuration only, no code. A reinstall (`occ dossiq:package:install conduction-issues`) adds the four case types and changes the fields in place. Existing Issue cases keep their values; a component that is not one of the app ids stays stored but is not one of the choices until integriq maps Jira's component names onto app ids. integriq names the new ids in a separate story (Jira issue type to case type, and the property definition ids per case type, since each type has its own field rows).
