# Mijn zaken and the team queue show their counts in the menu

## Why

A case worker wants to see how much work waits without opening a list. The menu showed no counts. Tracked in ConductionNL/dossiq#10351.

## What changes

- A menu entry Mijn zaken (nl) / My cases directly under Dashboard, with the count of the reader's open cases. It points at the MyCases page.
- The team queue entry carries the count of the unclaimed team queue (Werkvoorraad team).
- A caption heads the team items. It is the fixed text Team: the library draws a caption label as written, so the reader's own team name cannot head it yet.
- Configuration only, in `src/manifest.d/91-my-cases-menu.json`.
