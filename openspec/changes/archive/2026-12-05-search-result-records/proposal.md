# A decision, an organisation and a person say how they read in search

## Why
OpenRegister's one search provider (openregister platform-search-provider, or-12 NOTE 5 Dec 2026, 3.1) shows dossiq's
records under dossiq's own identity, read from the `deepLinks` claims in `src/manifest.json`, and a schema says in
`x-openregister-search-result` what a result shows. `search-result` (#8224) declared it for the case and the case type.
Three more schemas a person finds by name still get OpenRegister's guess.

## What changes
- The register fragment `lib/Settings/register.d/99-search-result-records.json` (ADR-037) declares the result on
  `decision` (title, ordered on the decision date), `kvkCompany` (trade name over the KvK number) and `brpPerson`
  (display name only). Each moves a version so existing instances re-import.
- Dossiq registers no new provider; the three are already claimed by deep links.
