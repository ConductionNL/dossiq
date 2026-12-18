# The resident sees the appointments marked for them on their case

## Why

Board kvk/PtStatus shows, beside the case, the appointment the applicant has with the organisation
(aside "Afspraak": date tile, "Identiteitscontrole en KVK-nummer", "30 november, 11.00 uur · KVK-kantoor
Utrecht, balie 2", badge "Geweest"). The appointment exists as a calendar event linked to the case, but
nothing hands it to the portal, and the staff's own summary ("Afspraak Fenna Roelofs") is not what the
resident should read.

## What changes

- The case collection "Mijn zaken" declares `appointments: {label, provider: caseAppointments}`, read
  per case like `steps`.
- `PortalContributionProvider::caseAppointments(caseId)` answers `{title, location, start, end}` per
  appointment, earliest first, from OpenRegister's `PublicLinkedEvents` (openregister#13807): only
  events that carry public words. Without that reader, or when the read fails, the case has none.

## Impact

Generic: any portal can show the appointments an organisation marks for the resident; a portal draws
them only where its own layout asks (portaliq note display `date`). No event is public by default, so
Zuiddrecht and every other portal are unchanged. KvK marks its appointment public in its example set.
