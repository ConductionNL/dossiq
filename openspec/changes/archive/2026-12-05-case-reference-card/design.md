# Design: case-reference-card

## D-1. Readable rows only
OpenRegister labels a summary row with the property name (first letter capitalised) and prints the stored value. So
the summary names properties whose name reads as a label and whose value is text: `identifier`, `deadline`,
`assignee`. Status, case type, result and requester hold uuids and would print as such; they stay off the card.

## D-2. Only cases, schema icon
Tasks, decisions and case types are reached through their case and keep OpenRegister's default card. The card's icon
is left to the schema's own (`FolderAccountOutline`).
