# Field inspection only in Portaliq

## Why

The in-app page `FieldInspection` (`/field-inspection`, board DqInspection,
built by `screens-round12-field-inspection`) could only be opened by typing its
address: no menu entry, case, task list or other page linked to it, except the
"Inspections in the field" link on the supervision plan's category card
(dossiq#6071). Two earlier decisions disagreed about it: on 7 July 2026
(move-portals-to-portaliq, ADR-046) the in-app field-inspection page was retired
in favour of the Portaliq portal's `inspector` audience, while the October
round 12 built a new in-app page.

Ruben decided on 8 December 2026: field inspection is done only in Portaliq;
the in-app page is removed.

## What changes

- The manifest fragment `src/manifest.d/72-field-inspection.json` (the page
  and its device-frames, day, checklist-run, outbox and conflict widgets) is
  removed.
- The supervision plan's category card no longer links to it.
- The `field-inspection` capability's requirements are removed; the
  `mobiel-inspectie-offline` status note records the removal.
- REQ-CRS-45 (an inspector works without a connection) names Portaliq's
  inspector audience as the place it happens; capability row 16.2 drops to
  `partial` until the offline half is shown on the portal.

## What stays

The inspection records and their schemas (`fieldInspection`,
`inspectionChecklistRun`, `syncQueue`, `conflictRecord`), the Zuiddrecht
example data, the field evidence and conflict-resolve endpoints, the offline
`field-inspection` integration leaf registration and the portal contribution
(`InspectorPortalContribution`, `ChecklistTaskAction`), which Portaliq reads.
The board DqInspection stays in the design gallery as the phone design.
