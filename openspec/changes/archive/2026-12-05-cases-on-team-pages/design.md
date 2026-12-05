# Design: cases-on-team-pages

## D-1. The handling team is the owning team
`assignedGroup` is the team a case is assigned to, and access already reads it. Declaring it keeps one team model
(one-team-model D-4) instead of adding an owner-team property.

## D-2. Only cases
Tasks, decisions and case types are reached through their case; listing them on a team page as well would repeat the
case. The default (out) holds for every other schema.
