## ADDED Requirements

### Requirement: The KvK set puts today's appointments in the staff's calendars

Dossiq's part of the `kvk` example set MUST declare Sanne Verhoeven's appointments of today at 09:30, 11:00, 14:00 and
15:30, each linked to the case it is about, so the start page's agenda is not empty.

#### Scenario: Sanne opens her start page

- GIVEN the `kvk` example set is installed with `--daily`
- WHEN Sanne Verhoeven opens her start page on any day
- THEN the agenda lists the weekstart at 09:30, Fenna Roelofs at 11:00, Sem de Bruijn at 14:00 and the UBO meeting at 15:30

### Requirement: The cases about a company have that company as requester

A case in the `kvk` set about Groenwerk Van Dijk B.V. MUST have the bv as `requester`, and its `initiatorDisplayName`
MUST be the bv's name, as Dossiq's requester projection writes it.

#### Scenario: the bv's company page

- GIVEN the `kvk` example set is installed
- WHEN a colleague who may read the cases opens Groenwerk Van Dijk B.V. in Dossiq
- THEN its cases list holds HR-2026-0378, HR-2026-0379 and HR-2026-0399
