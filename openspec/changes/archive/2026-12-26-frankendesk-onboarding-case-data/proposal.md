# The La Frankendesk onboarding case carries the data board DqCase draws

## Why
Board frankendesk/DqCase (design-system main, screens-src/frankendesk) shows case 2026-0412, Onboarding Stadt
Freiburg, with three people (Aanvrager Mathilde Lefèvre, Behandelaar Inês Carvalho, Techniek Jonas Weber), four
documents (Aanvraagformulier, Verwerkersovereenkomst, Onboardingplan, Licentieoverzicht Euro-Office), an intake
checklist at "4 van 6 punten klaar" and Inês's note on the Keycloak coupling. The case page config (header actions,
primary action, step progress) already ships in the organisatie-onboarding package; the case itself carried none of
this data, so the page drew empty people, documents, tasks and notes.

## What changes
Data only, in Dossiq's part of the frankendesk example set, through the installer's existing generic rows:
- three `role` objects on the case, each on the role type the package ships;
- four `informatieobject` objects with a fictional file each in `example-sets/frankendesk/`, joined to the case by
  `zaakinformatieobject`, the type written as its name (the listing reads an unknown reference as written);
- one `tasks` row: the open Intake task for Inês with six checklist points, four checked;
- one `notes` row: Inês's note, yesterday 16:40.
No PHP or JS changes. Nothing is named after the demo outside the set.

## Not in this change
The activity list of the board is the case's own history and grows from real events; it is not seeded.
The linked items (Element room, OpenProject, XWiki) are integrations this instance does not run.
