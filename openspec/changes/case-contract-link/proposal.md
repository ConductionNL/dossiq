# The case page shows where the case lives outside

## Why

A case synced from Jira or published to GitHub has its outside record somewhere else, and a
handler wants to open it from the case. The case must not store the key or the address: the
architecture rule is that core objects hold no external ids, and integriq's synchronization
contracts hold them (integriq#5295). Integriq now answers a case's outside links
(`GET /apps/integriq/api/contracts/links/{uuid}`, integriq#5297) and, for search, the cases an
outside key belongs to (`GET /apps/integriq/api/contracts/by-key/{key}`).

## What changes

- A mount-mode leaf `dossiq-contract-links`, registered only when integriq is installed, reads
  the case's contract links and reports one row per link with an address to the case page's
  Linked card: "Open in Jira Cloud (CON-1845)", linking to the issue. It reports no noun, so a
  case without a contract adds nothing to the card. The leaf is placed in the Linked card of
  both structure profiles.
- The Cases page gets a search handler, `caseOutsideKeySearch`: a term shaped like an issue key
  is looked up on integriq's contracts and the list is narrowed to the cases it belongs to, so a
  case stays findable by its Jira key once the key no longer lives in `identifier`.

The case page had no stored-URL link to remove.

Story: ConductionNL/integriq#5301.
