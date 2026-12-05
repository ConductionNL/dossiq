# The shared ZGW service is split by concern

## Why
`method-decomposition` (archived 2026-12-05) removed every method-level complexity suppression from the ZGW surface and
every class-level one from the eleven other files it targeted. One file is left: `lib/Service/ZgwService.php`
still carries five class-level suppressions (measured 5 Dec 2026 on `development`: 1,339 lines of code
against 1,000, 53 methods against 25, 31 public methods against 10, overall complexity 96 against 50,
coupling 39 against 13). Those are not method problems. Its slices 8fx to 8zg7 already moved the work
out to `Service/Zgw/*`; what is left is a 38-method public interface (`ZgwServiceInterface`) that 63
files in `lib/` depend on. Shrinking that is a class split by concern, with its own risk, so it is its
own change instead of the last task of a method change.

## What changes
- `ZgwServiceInterface` is split into narrow interfaces by what a caller needs: reading the request
  (body, path uuid, base url), the consumer and its scopes (JWT, scope, authorisaties), mapping
  (inbound, outbound, query translation), the resource operations (index, create, show, update,
  destroy, audit trail) and the parent-state answers.
- Each controller asks for the interfaces it uses. `ZgwService` stays as a facade only as long as a
  caller still needs it, then goes.
- The five `@SuppressWarnings(PHPMD.*)` on `ZgwService` go; `.debt-baseline.json` drops with them.

## Not in scope
No change to any ZGW route, request or response. The Newman ZGW collections and the existing unit
suites (`tests/Unit/Service/ZgwService*`, `tests/Unit/Controller/{Zrc,Ztc,Brc,Drc,Ac}*`) are the
safety net and must stay green unchanged.
