---
kind: config
---

# Proposal: team-work-queue-view-by-config

## Why

The KvK board DqWorkQueue draws the werkvoorraad of the registration team: every case of the team, not only the cases nobody has claimed, with the columns Zaak, Onderneming, KVK-nummer, Stap (with its step bar), Status, Termijn and Behandelaar, and the tabs Open, Termijn deze week, Wacht op ondernemer and Afgesloten. Dossiq's Queue entry opens the unclaimed pool instead, and the cases list has no company or KVK number column.

Everything this needs already exists: a seeded saved view can carry its own title, columns and quick filters (`overrides`), the `caseAnswer` formatter shows one of a case's own answers, the `steps` cell draws the step bar, and the instance overlay (`menu_overlay`, change menu-overlay-app-config) can append a view to a page and point a menu entry at it. So this is configuration of the `kvk` example set. No code changes, nothing named after KvK in code.

## What changes

1. The `kvk` example set's `menu_overlay` appends a seeded view `werkvoorraad` to the Cases page (`configAppend.defaultSavedViews`): filter `assignedGroup: @myTeam`, title "Werkvoorraad Handelsregister", the board's seven columns (Onderneming and KVK-nummer through `caseAnswer` on `handelsnaam` and `kvkNummer`, Stap as the visible `steps` cell) and the board's four tabs, each counted.
2. The same overlay points the Queue entry at that view, labels it Werkvoorraad and counts the team's open cases (not only the unclaimed ones), as the Sidebar board's 42 does.
3. A vitest asserts the built navigation entry and the view.

Every instance without the overlay keeps its Queue and its cases list unchanged.

## Not in this change

The segmented Mijn zaken / Team registratie / Alles control and the Zaaktype / Stap / Behandelaar / Kanaal dropdowns of the board (library filter bar), and the board's typography (thematiq).

## Rollback

Revert the commit and reinstall the example set.
