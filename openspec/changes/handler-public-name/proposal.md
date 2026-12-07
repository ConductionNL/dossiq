---
kind: code
---

# Proposal: handler-public-name

## Why

A resident's case page can say who handles the case only as a team (`assignedGroupPublicName`). Some organisations want the resident to read the person: the board kvk/PtStatus draws "Behandeld door: Sanne Verhoeven, team Registratie" in the case page's side column. Dossiq keeps the handler internal on purpose, and that stays the default.

## What changes

- `organisatieRol` gains `publishesHandlerName` (boolean, default false): the team lets a resident read the name of the colleague who handles the case.
- The case gains `assignedGroupPublishesHandlerName`, a materialised calculation over the team's opt-in, found by `ncGroupId` as `assignedGroupPublicName` is.
- The case gains `assigneePublicName`, written by `HandlerPublicNameListener` on every create and update: the assignee's Nextcloud display name when the team opts in, empty otherwise.
- `assigneePublicName` joins the citizen case fields (not the detail fields), so a portal can place it in a note of its own.
- The kvk example set's team Registratie opts in.

## Impact

Every team that does not opt in: unchanged, its cases carry an empty `assigneePublicName`. Zuiddrecht's example set sets no opt-in. Schemas: case 1.55.0, organisatieRol 1.5.0.
