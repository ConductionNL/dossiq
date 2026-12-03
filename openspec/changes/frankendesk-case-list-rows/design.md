# Design

## One package, five case types
`caseType` may be a list (bezwaar-beroep, vth and the Handelsregister packages do this), so the five related case
types ship as one package `werkplek-beheer` with fixed uuid5 ids, so a second install recognises every row. The step
the case list shows is the status name, so each case type's statuses are the board's step names (Beoordelen wijziging,
Offerte, Rapport, Bestellen, Afsluiten, Verlenging).

## Dates
Deadlines are computed (`startDate + processingDeadline`); a seed never writes one. Norms are chosen so every open
case of Inês starts in the past and lands on the board's date: SLA-wijziging P30D (start -30, due today),
Gedeelde werkplek P42D (start -25, due +17), Toegangsaudit P42D (start -23, due +19), Uitbreiding licenties P56D
(start -18, due +38), Beëindiging werkplek P90D (start -38, due +52). The board's today is 1 December 2026, the day
the frankendesk cast dates from.

## Waiting on the organisation
The case list's tab filters on `waitingOnApplicant`, a readOnly field Dossiq sets when a request is open. The set
seeds the open request and sets the flag through a `changes` row, as zuiddrecht.d/61-parkeervergunningen-waits.json does.
