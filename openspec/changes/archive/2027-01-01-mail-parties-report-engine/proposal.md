# The mail parties report runs on the report engine

## Why

The mail parties report (REQ-WRR-004) is still computed by app code (`MailPartiesReport`).
The parties are register objects since dossiq#11266, so the engine can compute, export and
schedule the same figures like every other report.

Story: ConductionNL/dossiq#11267 (split from #10443).

## What changes

- A report template `mail-parties` ships in `lib/Settings/register.d/99-mail-parties-report-template.json`,
  over the `mailParty` schema, with the parameter `case`.
- Sections: mails collected (distinct documents), unreadable mails, senders, recipients and copied
  (distinct mails per address) and domains (distinct mails per domain).
- A parity test computes the template's figures on a fixture and compares them with the old code.

## Deliberate differences

- Addresses are lower-cased when the parties are stored (REQ-WRR-005), so `Ann@x.nl` and `ann@x.nl`
  count as one party. The old code counted them apart.
- An address that is both addressed and copied on one mail is one recipient of that mail, as stored.

- The template counts without a date window (`dateField: none`): a mail whose date could not be
  read is stored with an empty `sentAt` and must still count, as it did in the old code.
- The exports are the engine's files (csv, xlsx, ods, html, pdf) covering every section, and no
  longer the app's own one-table CSV.

## Second slice (dossiq#11268)

- `MailPartiesEngineReport` renders the template for the case, as JSON for the screen and in the
  engine's formats for an export. The route keeps the organisation switch and the case read check,
  then answers from the engine; `MailPartiesReport` and its test are gone.
- The screen (`CnCountTablesReport` over the same route) is unchanged, so it reads the engine.
- Schedules are the engine's: the template is schedulable there like every other report.

## Impact

The route `/api/cases/{id}/reports/mail-parties` stays, answering from the engine render.
