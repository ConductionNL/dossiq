# The kvk team closed cases last month, so the lead time per case type has figures

## Why
With `breakdownClosedWithin=1m` (dossiq#7721, launchpad#3032), the kvk team lead's "Doorlooptijd per zaaktype" counts
only cases closed in the past month. The kvk set had two of them (HR-2026-0378, 0379), so the chart showed two bars.
Board kvk/LpTeamLead shows seven case types at 1,2 to 6,5 working days.

## What changes
`lib/Settings/example-sets/kvk.json` only. It gets 13 closed cases of team registratie Utrecht (HR-2026-0350 to 0364),
each ending 5 to 21 days before install. There are two each of Inschrijving eenmanszaak, Wijziging
ondernemingsgegevens, Uitschrijving, Functionaris, UBO-opgave and Inschrijving buitenlandse rechtspersoon, plus one
more Inschrijving bv of nv. Their lengths give averages of about 1 to 7 working days, slowest for the foreign legal
entity. All companies are fictional (KVK numbers 99xxxxxx), and the dates are date offsets.
Open cases, the queue, the cases at risk and the caseload per person do not change, because closed cases carry an
`endDate`.

`tests/vitest/kvkDeadlinesAtRisk.spec.js` now skips cases that have an `endDate`, as the app does. Its list of final
statuses did not include Uitgeschreven.
