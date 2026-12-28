## Why
A synced case should open its Jira or GitHub issue without storing the URL on the case. The link already lives on the contract (integriq contract links endpoint).

## What changes
- A `case-contract-link` widget on the case detail page reads `GET /apps/integriq/api/contracts/links/{uuid}` and shows "Open in <source>".
- A case with no contract, or without integriq installed, shows nothing.
