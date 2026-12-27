# drop-renamed-alias-routes

## Why

The change ui-facing-names-are-generic gave every procedure-named address the UI called a generic address, and kept
the old one routed as an alias "until the next major release". Ruben decided on 10 Dec 2026 (RUBEN-DECISIONS 13,
option a) that there is no 1.0 date yet, so the aliases stay for now; they cost nothing meanwhile. This change holds
the removal so it is not forgotten when dossiq 1.0 is planned.

**Status: blocked until a dossiq 1.0 release is planned.** Do not build it before then.

## What changes

- Every `*LegacyPath` route in `appinfo/routes.php` is removed, with the delegate it calls, except
  `payoutCallback#callbackLegacyPath`: the payment callback's old address is configured at the payment provider and
  stays permanently.
- Before removing `/api/vth/cases/{id}/inspection-result(s)`, check that no offline client still queues replays to the
  old address.
- The release note lists each removed address with its generic replacement.

## Impact

Callers of an old address get 404 from 1.0 on. The UI already calls only the generic addresses.
