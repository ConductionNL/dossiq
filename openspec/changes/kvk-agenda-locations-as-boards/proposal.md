# The kvk set's appointments name the place as the boards print it

## Why
Boards kvk/Dashboard, kvk/LpStart and kvk/LpTeamLead print the place of an agenda item in lower case and short:
"kamer 3.08", "balie 2", "telefonisch", "online". The kvk set seeded "Kamer 3.08", "KVK-kantoor Utrecht, balie 2",
"Telefonisch" and "Online", and the agenda cards print the location as the item's subline, so every row differed in
text from the board.

## What changes
Configuration only (example set `kvk`, no code): the location of the ten appointments becomes "kamer 3.08",
"balie 2", "telefonisch" or "online". Nothing generic changes; the agenda widgets read the location as before.
