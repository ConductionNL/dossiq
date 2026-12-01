# Design: kvk-agenda-and-company-cases

- Appointments start at `{{datetime:0 HH:MM}}`: today. The demo installs the set with `--daily`, so the loader writes
  them again on the day the demo is viewed and the agenda is never empty.
- An appointment needs an object. Each one sits on the case it is about: Fenna's on HR-2026-0412, Sem's on
  HR-2026-0414, the UBO meeting on HR-2026-0399 and the weekstart on the unassigned HR-2026-0401, the new work the team
  divides. The case page's Afspraken card then lists them too.
- Invitees are written as attendees; the loader does not deliver invitations, so a colleague who must see the meeting
  in their own calendar gets their own row (Ruud's weekstart, Iris's UBO meeting).
