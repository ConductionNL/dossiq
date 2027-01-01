# Outside-system clients reach their systems through integriq

## Why

Dossiq still builds its own HTTP client for a few outside systems: the BRK and WOZ adapters and their registrars, the PDOK Locatieserver search and the JCC, Qmatic and REST appointment backends. Every other connection already goes through integriq, where it is configured once. Keeping these clients in dossiq means a second place to configure endpoints and credentials, and code that the "procedures are configuration" change (task T04) asks to remove.

## What changes

- BRK and WOZ lookups read integriq's BRK and WOZ property sources (built in ConductionNL/integriq#5310). Dossiq validates the input and maps the records; it sends no request itself.
- The PDOK Locatieserver address search is reached through an integriq source.
- Appointments are booked, moved and cancelled through one appointment seam, with JCC, Qmatic and REST providers in integriq.
- Each step removes the matching dossiq HTTP client, and `IClientService` appears in none of the moved classes.

The work lands in the order above, one PR per step, tracked by ConductionNL/dossiq#10456.

## Impact

- Without integriq, a lookup answers `LOOKUP_ERROR` with the reason `integriq-not-installed`, never `NOT_FOUND`.
- The `log` tier (no outside call) stays as it is.
