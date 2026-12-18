# Only the case snapshot crosses to another instance

## Why
OpenRegister main now refuses a federated share of a schema that does not declare `configuration.federatable`
(openregister platform-cloud-federation-provider 1.5, handed back by or-06 on 5 Dec 2026 as 3.1). Dossiq's federated
case share points at a `caseFederatedShare` snapshot, which declared nothing, so every federated case share is refused
on OpenRegister main. A share also declares what crosses (`crosses`), defaulting to `data`.

## What changes
- `lib/Settings/register.d/99-case-share-federatable.json` declares `caseFederatedShare` federatable (schema 1.1.0, so
  instances re-import it). The live `case` and every other schema stay undeclared.
- `FederatedCaseShareService` names the payload itself: `crosses: ["data"]`.
- No cloud federation provider of dossiq's own.
