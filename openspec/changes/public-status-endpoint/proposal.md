# One public endpoint answers a case's status

## Why

The public status page (`PublicStatusPage.vue`) tries two OpenRegister sources in the browser, then fetches the merged-case survivor, and maps each answer itself. A page declared as a public detail page in the manifest reads one endpoint. Today there is none: the old `/api/public/status/*` routes were removed when the page moved to the shares leaf.

## What changes

- A read-only `GET /api/public/status/{token}` answers a case's status for an OpenRegister access link and for a case token minted before access links.
- When the case was merged into another case, the answer is the surviving case and names the merged one.
- Every failure answers one 404.

## Out of scope

Switching the manifest page to `entitySource: "endpoint"` and removing `src/utils/publicStatusSource.js`; both follow once this endpoint is merged.

## Impact

`lib/Controller/PublicStatusController.php`, `lib/Service/Cases/PublicSurvivorView.php`, `appinfo/routes.php`, `openapi.json`. Tracking issue: ConductionNL/dossiq#11366.
