# The La Frankendesk case list holds the cases board DqCases draws

## Why
Board frankendesk/DqCases (design-system main, screens-src/frankendesk) lists nine cases under Mijn zaken:
2026-0398 SLA-wijziging (Région Occitanie, deadline today), 2026-0412 Onboarding organisatie (Stadt Freiburg),
2026-0405 Gedeelde werkplek (Ministério da Mobilidade, waiting on the organisation), 2026-0377 Toegangsaudit (Joint
Office), 2026-0401 Uitbreiding licenties (Stadt Freiburg), 2026-0388 Onboarding organisatie (Comune di Trento, Piotr
Rutkowski), 2026-0391 Beëindiging werkplek (Gemeente Westervoorde, Nadia Amrani) and two closed cases, 2026-0380 and
2026-0352. Its count line reads 5 open cases, 1 with a deadline today, 1 waiting on the organisation. Board
PqOrganisation adds 2026-0420 Gedeelde werkplek of Stadt Freiburg, just in. Dossiq's frankendesk fragment seeded only
2026-0412, so the list showed one row and no case type besides onboarding existed.

## What changes
- A generic case type package `werkplek-beheer` (install on request) with five case types for the life of an
  organisation on any shared environment after onboarding: SLA-wijziging, Gedeelde werkplek, Toegangsaudit,
  Uitbreiding licenties and Beëindiging werkplek. Each starts at Aanvraag ontvangen, has its own working steps, ends at
  Afgerond and shows step progress; two can wait on the organisation. Nothing in it names a demo.
- Dossiq's part of the frankendesk example set: nine more cases with offset dates, startDate chosen so the computed
  deadline falls on the board's date where the norm allows it; an open request (aanvullingsverzoek) plus the waiting
  flag on 2026-0405, as zuiddrecht's waiting case does it.
- The handlers Piotr Rutkowski, Nadia Amrani and Anneli Koskinen come from the cast in OpenRegister
  (openregister feat/frankendesk-case-handlers), which must be installed first.

No PHP or JS changes besides a unit test.

## Not in this change
The organisation page reads a client's cases by master entity; linking these cases to the Stadt Freiburg client is a
separate change. 2026-0388 uses the onboarding norm (P14D), so its deadline is two weeks out, not the board's 15 jan.
