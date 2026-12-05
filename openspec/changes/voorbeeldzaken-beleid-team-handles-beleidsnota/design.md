# Design

Same mechanism as `zuiddrecht.d/67-woo-handling-team.json`: an example-set `change` with
`where: {identifier: beleidsnota}` and `append: {handling.teams: "{{cast:beleid.gid}}"}`. The case-type save
re-projects the handling team entries (`{group, match: {caseType: {$in: [...]}}}`) into the case schema's
`read`, `update`, `readFiles`, `addFiles` and `deleteFiles` lists.

Alternatives not taken: making Wouter the assignee again (undoes Ruben's 5 Dec choice that the director
holds the note at the paraaf step); a role-based right for Opsteller (no such mechanism exists, and this is
seed data, not a new capability).
