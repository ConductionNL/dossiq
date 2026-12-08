# Delta: field-inspection

## REMOVED Requirements

### Requirement: An inspector's day, checklist and outbox are on one page (REQ-FI-1)

**Reason**: Ruben's decision on dossiq#6071 (8 Dec 2026): field inspection is done only in Portaliq; the in-app page is removed.
**Migration**: field inspectors use Portaliq's `inspector` audience (REQ-PORTAL-003); the records stay.

### Requirement: The inspector's day names each inspection by its place

**Reason**: as above; the day list was part of the removed page.
**Migration**: none in dossiq; the example data stays for the portal.

### Requirement: The outbox says what each waiting change holds

**Reason**: as above; the outbox frame was part of the removed page.
**Migration**: none in dossiq; the `syncQueue` records stay.
