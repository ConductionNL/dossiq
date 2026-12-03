# Proposal: kvk-sanne-board-queue

## Summary

Board kvk/LpStart draws Sanne Verhoeven's "Mijn werkvoorraad" as HR-2026-0412 (Bakkerij De Gouden Korst), HR-2026-0380
(Stichting Buurtkracht Oost), HR-2026-0401 (uitschrijving Groenwerk Van Dijk & Zn. VOF) and HR-2026-0414 (inschrijving
eenmanszaak Sem de Bruijn, afspraak nog te plannen), seven cases in all. In the `kvk` example set HR-2026-0401 and
HR-2026-0414 waited unassigned in the team queue, so Sanne's list showed two other cases. They are now Sanne's; to keep
her at seven open cases and the team queue at four, HR-2026-0400 (Bloemenkiosk Neude) and HR-2026-0407 (Studio
Vlakglas), both just received, move to the queue.

## Scope

`lib/Settings/example-sets/kvk.json` (four assignee fields) and the queue unit test. No code.

## Out of scope

The order of the rows in the start page list (launchpad widget config) and the notification text of the seed.
