# A dossiq record reads as itself in the Nextcloud search bar

## Why
OpenRegister's one search provider is on main (openregister platform-search-provider, handed over by or-12 on 5 Dec
2026 as 3.1): every app that claims a (register, schema) pair through its deep links gets its own identity in the search
bar, over the one query path, and a schema says in `x-openregister-search-result` which property is a result's title,
which its subline and which date orders it. Without that declaration the provider guesses, and a guess reads as a bug
in dossiq.

## What changes
- dossiq's claim is already made: `src/manifest.json` `deepLinks` claims every dossiq schema a person opens, so search
  shows dossiq's records under dossiq's own name. Dossiq registers no search provider, writes no query and holds no index.
- The register fragment `lib/Settings/register.d/99-search-result.json` (ADR-037) declares the result on five schemas:
  `case` (title; ordered on its start date; the subline stays the card summary of number, deadline and handler),
  `caseType` (title, identifier, version date), `decision` (title, decision date), `kvkCompany` (trade name, KvK
  number) and `brpPerson` (display name only). Each schema's version moves so existing instances re-import.
