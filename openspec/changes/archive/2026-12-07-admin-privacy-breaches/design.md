# Design: admin-privacy-breaches

## D1. Where the card lives (decision 2026-12-07T05:35:51Z, option (a))

The in-app page `/settings/avg-incidents` (AvgIncidents) is the card. It keeps `permission: privacy` and the schema authorization in register.d/92 (read: admin, beheerders, dossiq-privacy, background service). The admin Advanced tab only links to it; it shows no breach data, so the admin page does not widen who reads a breach.

## D2. The number

`x-openregister-generated` with its own counter `avgIncident`, as the case (`case`) and the complaint (`complaint`) numbers do: issued under a lock in the create transaction, a supplied number is kept and pushes the counter, a gap is allowed, a repeat is not. Three digits after the year, as the board writes DL-2026-007; a year past 999 keeps counting.

## D3. Status words

The enum values are English (ADR-007), the labels come from `x-enum-labels` and the l10n catalogue: Being assessed (In beoordeling), Closed, no notification needed (Gesloten, geen melding nodig), Reported to the AP (Gemeld bij de AP). Existing rows without a status read as `assessing` (the default); `reportAp`/`reportDate`/`reportReference` stay as the record of the notification itself.

## D4. Export

The library's index export menu (CSV, Excel of the rows as filtered) needs `allowExport` on the page and `configuration.exportable` on the schema. The header button is labelled 'Export for the AP' as the board's 'Exporteren voor de AP'.
