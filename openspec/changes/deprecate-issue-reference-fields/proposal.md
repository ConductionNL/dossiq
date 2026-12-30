# Deprecate the outside reference fields of the conduction-issues package

## Why

integriq no longer writes a case's outside key or link onto the case. Since ConductionNL/integriq#5298 and #5299 the Jira key and the GitHub issue link live on integriq's synchronisation contract for the case (`originKey`, `originUrl`), and `occ integriq:contracts:adopt-external-refs` (ConductionNL/integriq#5302) moves the values already stored there. The case page already shows that link from the contract (change `case-contract-link`).

The fields that held these values in the `conduction-issues` package still read as live fields. A case worker or an admin cannot tell that nothing fills them any more.

## What changes

- The fields `externeSleutel`, `repository`, `issueNummer` and `issueUrl` are marked deprecated on every case type of the package that declares them. Their description starts with `Verouderd:` and names where the value lives now, the same way `sprint`, `mijlpaal`, `schatting`, `tshirt` and `labels` were marked.
- The package's description says so, and its version goes from 1.3.0 to 1.4.0.
- The fields stay declared, so cases that still carry a value keep showing it until the cleanup has run. Removing them is a later change.

The case schema's own `externalReference`, `originSystem` and `originIdentifier` are not touched: they serve dossiq's connected systems in general, not only integriq.

## Out of scope

- Removing the fields, or renaming them to English. A field on its way out is not renamed.
- Running the cleanup on any live instance.

## Tracking

ConductionNL/integriq#5302 (task: schema PRs in dossiq and humaniq that mark the properties deprecated).
