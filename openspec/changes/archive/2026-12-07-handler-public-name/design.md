# Design: handler-public-name

## D-1 Opt-in per team, not per case type or per portal
Whether a name may be published is the team's decision (its staff agreed to be named), so it lives on `organisatieRol`. A portal still decides whether it shows the field.

## D-2 Written on save, not calculated
OpenRegister's calculations cannot read a Nextcloud user's display name. The opt-in is a calculation (same lookup as the public team name); the name is written by a pre-persist listener at priority -130, below OpenRegister's calculation listener (0), from `IUserManager::get(assignee)->getDisplayName()`. A rename of a user reaches a case on its next save.

## D-3 Not a detail field
The name is on `CITIZEN_CASE_FIELDS` only. Adding it to the detail fields would put a "Behandeld door" row into every portal's facts list that renders all detail fields; a portal places it in a note (portaliq blockNotes) instead.
