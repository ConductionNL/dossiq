---
status: done
status-note: Synced 2026-12-05 from the archived change document-clearance-declared-on-the-schema.
---
# document-clearance Specification

## Purpose

Who may read a case document is declared on the informatieobject schema as an OpenRegister classification rule; dossiq keeps no clearance guard of its own.

## Requirements

### Requirement: A document's clearance rule is declared on its schema (REQ-DCL-001)

The `informatieobject` schema SHALL declare `x-openregister-classification` with `property:
vertrouwelijkheidaanduiding`, the eight ZGW levels from `openbaar` to `zeer_geheim`, the tenant's group clearances
and default (from `dossier_clearance_group_map` and `dossier_default_clearance`, default `intern`), a `public`
ceiling at `vertrouwelijk` and a floor read from the document type. The tenant's clearances SHALL survive an upgrade.

#### Scenario: a cleared lawyer still reads a secret document after an upgrade

- **GIVEN** a tenant mapping `juristen` to `geheim` and a document labelled `geheim`
- **WHEN** dossiq is upgraded and a member of `juristen` opens the case's documents
- **THEN** the document is listed, through dossiq and through OpenRegister's object API

#### Scenario: a page of documents is not silently short

- **GIVEN** a case with forty documents of which twelve rank above the caller's clearance
- **WHEN** the caller lists the dossier with a page size of twenty
- **THEN** the page holds twenty documents and the total is twenty-eight

#### Scenario: a classified document cannot be shared publicly

- **GIVEN** a document labelled `vertrouwelijk`
- **WHEN** someone opens a public share link to it
- **THEN** the link is refused
