# La Frankendesk navigation draws board Sidebar

## Why
Board frankendesk/Sidebar, measured on 4 Dec (report frankendesk/20261204-1016), still differs from the live
navigation in its words, icons and counts: live shows Werkvoorraad, the caption Zaken, Contacten, Hulp en uitleg
and Geavanceerd where the board draws Werkvoorraad team, Gedeelde werkplekken, Personen, Hulp and Instellingen;
Zaaktypen has the outline icon instead of the filled book; My cases and the team queue show no count; and the
board pins two views under My views (Onboardings deze maand, Wacht op de organisatie) that the case list does not
offer.

The counts were lost by the overlay itself: an overlay entry is merged before the profile's entry, and
nextcloud-vue's menu merge keeps a later definition's label, icon and route but not its `count`.

## What changes
Configuration only, in the frankendesk example set's `menu_overlay` (`lib/Settings/example-sets/frankendesk.json`):
- `Queue` label Team work queue, `CasesCaption` label Shared workplaces, `CaseTypesMenu` icon Book, `Contacts`
  label Persons with the Account icon, `Documentation` label Help, `nav.settingsLabel` Settings.
- `WorkGroup` and `Queue` carry their own `count` (the reader's open cases, the team's open cases).
- Two default views on the Cases page, folded behind More default views: `onboardings-this-month` and
  `awaiting-organisation`. Pinning them under My views is per person; the demo seed writes Ines's.
- New English source strings with their Dutch: Team work queue, Persons, Help, Onboardings this month, Awaiting
  the organisation and the two view descriptions.

No code changes; the simple profile and every other example set are unchanged.
