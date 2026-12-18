# A case and a case type read the same in OpenRegister's search

## Why
OpenRegister now has one search provider that shows each app's objects under that app's identity, read from its
deep link claims, and reads a result's title, subline and ordering date from the schema (openregister
platform-search-provider, handed over by or-12 on 5 Dec 2026 as 3.1). Without the declaration it guesses the first
string property, so a case could read as its description.

## What changes
- `case` declares `x-openregister-search-result` {title, identifier, startDate} and `caseType`
  {title, identifier, versionDate} in `lib/Settings/register.d/99-search-result.json`; case at 1.83.0, caseType at
  1.69.0. Both schemas are already claimed in `src/manifest.json` deepLinks.

## Not in this change, and why
The handover also says to register no search provider of dossiq's own. `CaseSearchProvider` stays: Nextcloud lists
OpenRegister's single `openregister_objects` provider, and the per-app identity reaches a client only through
OpenRegister's `providers` capability, whose top-bar check (openregister platform-search-provider 2.1) is still open.
Removing it now would move cases under OpenRegister's heading. Queued back to the OpenRegister lane.
