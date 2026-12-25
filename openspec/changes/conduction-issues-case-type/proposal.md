# Conduction's own issues as a case type

## Why

Conduction tracked its work issues (bugs, change requests, questions from clients, tasks) in Jira. They belong in dossiq as cases. Procedures are configuration, so this is a case type package and an example set, with no issue-specific PHP or Vue.

## What changes

- Package `conduction-issues`: case type `conduction-issue` (Issue), statuses Nieuw, Refinement, Opgepakt, In behandeling, In review, Te deployen, Opgelost, Gesloten (Refinement and Te deployen added 20 Dec 2026: the Jira Scrum workflow has both, and imported issues sit in them), the Jira-like transitions as flow configuration, and the fields below.
- Four more case types in the same package (20 Dec 2026), for the Jira issue types that run a workflow of their own: Epic, Beheermelding (the BEHEER service desk types), Partnerbesluit and ISO-registratie (afwijking, kwaliteitsoverleg, risico). Issue gains `acceptatiecriteria`, `schatting` and `tshirt`, the fields the Jira Scrum workflow made required.
- Example set `conduction`: twelve issues over four apps (Dossiq, Pipelinq, OpenRegister, Launchpad) and three clients, in mixed statuses and priorities, ten assigned and six of those to `noor`.

## Fields

| Field | Type | Values |
|---|---|---|
| `type` | enum | bug, wens, vraag, taak |
| `prioriteit` | enum | laag, normaal, hoog, kritiek |
| `component` | string | the app or part |
| `klant` | string | the client's name; the case's requester is the client organisation, which carries a masterEntityRef Pipelinq can read |
| `melder` | string | who reported it |
| `behandelaar` | string | the handler's Nextcloud user |
| `sprint` | string | sprint or target date |
| `externeSleutel` | string | former Jira key such as WOO-589, kept as the case identifier too so it is searchable |

## Out of scope

A Jira import through Integriq (a source plus a mapping onto these fields, as configuration) is a follow-up.
