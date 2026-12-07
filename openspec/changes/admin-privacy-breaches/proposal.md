---
kind: code
depends_on: []
---

# Proposal: admin-privacy-breaches

The board DqAdminAdvanced draws a 'Privacy: datalekken' card: the data breach register with the columns Nummer (DL-2026-007), Gemeld op, Wat, Betrokkenen (a count), Status (In beoordeling / Gesloten, geen melding nodig / Gemeld bij de AP) and Openen, and the buttons Datalek melden and Exporteren voor de AP. The live pass (live-dossiq-3, 7 Dec 2026, pixel/dossiq-2026-12-07-live-dossiq-3.md, APP RED (2)) found no such card.

Decided (FINISH-ORDER DECISIONS / COORDINATOR-QUEUE 2026-12-07T05:35:51Z, coordinator under Ruben's delegation, option (a)): build the board's card on the in-app Data breach register page (route AvgIncidents, `permission: privacy`, as today), extend `avgIncident` with an identifier `DL-<year>-<seq>`, `affectedCount` and `status`; the admin Advanced tab gets a one-line link; the board's placement is amended.

## Why

A breach record names how personal data escaped, so it is itself a disclosure: who reads it stays the privacy role, admin and beheerders (admin-data-access), and the Nextcloud admin settings page opens for administrators only. `avgIncident` 1.1.1 has no number, no count of the people affected (that sits in the free text `gegevensImpact`) and no closed state, so three of the board's six columns have no field.

## What changes

1. **Schema** `avgIncident` 1.2.0: `identifier` issued by OpenRegister from its own counter (`x-openregister-generated`, `DL-{year}-{seq:3}`, reset each year, read-only), `affectedCount` (integer, at least 0), `status` (`assessing` default, `closed-no-notification`, `reported-to-ap`, labelled in words); the schema is exportable.
2. **Register page** AvgIncidents: columns number, date, cause, people affected, status, the view action; header buttons 'Export for the AP' (the export menu, CSV or Excel) and 'Report a data breach' (add).
3. **Admin Advanced tab**: a section 'Privacy: data breaches' with one line and a link to the register.

## Out of scope

- 'Verwerkingen (FG)': the same pattern (decision 05:35:51Z), but dossiq has no processing register page or schema yet; it is its own change.
- The board amendment (the card drawn on the register page, the admin tab drawing the link) is design-system work, queued for a design lane.
