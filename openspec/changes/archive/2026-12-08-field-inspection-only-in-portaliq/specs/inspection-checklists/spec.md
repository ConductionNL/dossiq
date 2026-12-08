# Delta: inspection-checklists

## MODIFIED Requirements

### Requirement: An inspector carries out an inspection without a connection (REQ-CRS-45)

An inspector SHALL be able to fill in a checklist and take photos without a connection. The answers and photos SHALL be kept on the device and sent when the connection returns. The inspector does this in Portaliq, through the `inspector` audience dossiq contributes (`InspectorPortalContribution`, `ChecklistTaskAction`); dossiq offers no in-app field inspection page (Ruben's decision on dossiq#6071, 8 Dec 2026).

Rows: `16.2` (dossiq matrix).

#### Scenario: No signal on site
@e2e exclude runs in Portaliq, not in dossiq: the in-app Field inspection page that switched keepOffline on (nextcloud-vue#2705, #2706) was removed by field-inspection-only-in-portaliq; the offline half is Portaliq's to prove
- **GIVEN** an inspector who loses the connection on site
- **WHEN** they finish the checklist and take two photos
- **THEN** the answers and photos reach the case once the connection returns
