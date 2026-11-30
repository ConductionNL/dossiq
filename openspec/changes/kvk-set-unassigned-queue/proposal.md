# Proposal: kvk-set-unassigned-queue

## Summary

Three open cases of the KvK example set wait in the registration team's queue without a handler: Sem de Bruijn's
inschrijving (received yesterday), the uitschrijving of Groenwerk Van Dijk vof (received two days ago) and the
board change of Stichting Buurtkracht Oost (received yesterday). They are in status "Ontvangen", with the
registration group as `assignedGroup` and no `assignee`.

## Motivation

A local build of the KvK demo stack showed an empty Werkvoorraad (cases without a handler): every case of the set
had a handler, so the screen that shows how work comes in had nothing to show. Nothing changes in code; only the
example data.

## Scope

- `lib/Settings/example-sets/kvk.json`: the three cases lose `assignee`; the two that were "In behandeling" go back
  to "Ontvangen" with a received date of one or two days ago and a history of one step.
- `KvkLookupsFindOneRowTest` stays green (the dropped "In behandeling" lookups are no longer used).
- A unit test: at least three open cases wait unassigned in a group, in status "Ontvangen".
