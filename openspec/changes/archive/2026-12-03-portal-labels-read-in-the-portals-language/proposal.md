# Proposal: portal-labels-read-in-the-portals-language

## Why

Live on Mijn KVK in English (3 Dec 2026, portaliq#3476): the overview's heading "Lopende zaken van
uw bedrijf" stayed Dutch. `OverviewWords` asks dossiq's translations for the overview's own words,
but the page labels and menu groups dossiq gives its portal pages (`CITIZEN_PAGE_LABELS`,
`BUSINESS_PAGE_LABELS`, `BUSINESS_GROUP`, `CITIZEN_GROUP`, the default case, permit and shared-case
labels) are written in Dutch and were passed on as written.

## What changes

- `OverviewWords` knows those labels by name with their English key, and `sayWritten()` turns a label
  written in Dutch into the language of the call; a label it has no word for stays as written.
- `PortalPages::forResident()` and the citizen/business manifest's menu group use it.
- `en` and `nl` catalogues carry the seven new keys; the Dutch is the text the labels had.
